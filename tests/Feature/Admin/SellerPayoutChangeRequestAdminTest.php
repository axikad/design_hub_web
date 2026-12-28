<?php

namespace Tests\Feature\Admin;

use App\Models\SellerKycDocument;
use App\Models\SellerPayoutAccount;
use App\Models\SellerPayoutChangeRequest;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerPayoutChangeRequestAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_approval_replaces_the_verified_payout_account(): void
    {
        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        [$profile, $account, $change] = $this->pendingChange();
        $oldPath = $profile->documents()->sole()->encrypted_path;
        Storage::disk('local')->put($oldPath, Crypt::encryptString(base64_encode('old')));

        $this->actingAs($admin)
            ->put(route('admin.payout-change-requests.approve', $change), ['note' => 'Bank proof verified.'])
            ->assertRedirect();

        $this->assertSame('approved', $change->refresh()->status);
        $previous = $change->previous_payout_record;
        $this->assertSame('123456789012', $previous['account']['account_number_encrypted']);
        $this->assertSame('current@upi', $previous['account']['upi_id_encrypted']);
        $this->assertSame($oldPath, $previous['bank_proof']['encrypted_path']);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertNotSame($oldPath, $profile->documents()->sole()->encrypted_path);
        $this->assertArrayNotHasKey('previous_payout_record', $change->toArray());
        $this->assertStringNotContainsString('123456789012', $change->getRawOriginal('previous_payout_record'));
        $this->assertSame('payout_change_approved', $profile->user->appNotifications()->sole()->event_key);
        $this->assertSame($admin->id, $change->reviewed_by);
        $this->assertSame('987654321012', $account->refresh()->account_number_encrypted);
        $this->assertSame('HDFC0001234', $account->ifsc_encrypted);
        $this->assertSame('new@upi', $account->upi_id_encrypted);
        $this->assertSame('verified', $account->verification_status);
        $this->assertDatabaseHas('seller_kyc_documents', [
            'seller_profile_id' => $profile->id,
            'document_type' => 'bank_proof',
            'verification_status' => 'verified',
        ]);
        $this->assertSame('approved', $profile->refresh()->kyc_section_reviews['bank']['status']);
        $this->get(route('admin.seller-kyc.show', $profile))
            ->assertInertia(fn ($page) => $page
                ->where('profile.payoutChangeRequest', null)
                ->where('profile.payoutHistory.0.bankName', 'Current Bank')
                ->where('profile.payoutHistory.0.lastFour', '9012')
                ->missing('profile.payoutHistory.0.account_number_encrypted'));
    }

    public function test_admin_rejection_keeps_the_existing_payout_account(): void
    {
        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        [$profile, $account, $change] = $this->pendingChange();

        $this->actingAs($admin)
            ->put(route('admin.payout-change-requests.reject', $change), ['note' => 'Bank proof is unclear.'])
            ->assertRedirect();

        $this->assertSame('rejected', $change->refresh()->status);
        $this->assertSame('payout_change_needs_correction', $profile->user->appNotifications()->sole()->event_key);
        $this->assertSame('Bank proof is unclear.', $change->review_note);
        $this->assertSame('123456789012', $account->refresh()->account_number_encrypted);
    }

    public function test_admin_can_preview_the_pending_bank_proof(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        [, , $change] = $this->pendingChange();

        $this->actingAs($admin)
            ->get(route('admin.payout-change-requests.proof', $change))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertContent('new-bank-proof');
    }

    public function test_pending_payout_change_is_visible_in_admin_kyc_pages(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        [$profile, , $change] = $this->pendingChange();

        $this->actingAs($admin)
            ->get(route('admin.seller-kyc.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/seller-kyc/index')
                ->where('profiles.data.0.hasPendingPayoutChange', true));

        $this->actingAs($admin)
            ->get(route('admin.seller-kyc.show', $profile))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/seller-kyc/show')
                ->where('profile.payoutChangeRequest.id', $change->public_id)
                ->where('profile.payoutChangeRequest.status', 'pending')
                ->where('profile.payoutChangeRequest.accountNumber', '987654321012')
                ->where('profile.payoutChangeRequest.upiId', 'new@upi'));
    }

    private function pendingChange(): array
    {
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'kyc_status' => 'verified',
            'kyc_verified_at' => now(),
            'kyc_section_reviews' => ['bank' => ['status' => 'approved']],
        ]);
        $account = SellerPayoutAccount::query()->create([
            'seller_profile_id' => $profile->id,
            'account_holder_name' => 'Current Holder',
            'account_number_encrypted' => '123456789012',
            'account_number_last_four' => '9012',
            'ifsc_encrypted' => 'SBIN0001234',
            'bank_name' => 'Current Bank',
            'upi_id_encrypted' => 'current@upi',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);
        $contents = 'new-bank-proof';
        $path = 'seller-payout-changes/test/new-proof.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($contents)));
        $change = SellerPayoutChangeRequest::query()->create([
            'seller_profile_id' => $profile->id,
            'account_holder_name' => 'New Holder',
            'account_number_encrypted' => '987654321012',
            'account_number_last_four' => '1012',
            'ifsc_encrypted' => 'HDFC0001234',
            'bank_name' => 'New Bank',
            'upi_id_encrypted' => 'new@upi',
            'private_disk' => 'local',
            'encrypted_path' => $path,
            'original_name' => 'new-proof.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        SellerKycDocument::query()->create([
            'seller_profile_id' => $profile->id,
            'document_type' => 'bank_proof',
            'private_disk' => 'local',
            'encrypted_path' => 'seller-kyc/test/old-bank-proof.enc',
            'original_name' => 'old-proof.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 3,
            'sha256' => hash('sha256', 'old'),
            'verification_status' => 'verified',
            'uploaded_at' => now(),
        ]);

        return [$profile, $account, $change];
    }
}
