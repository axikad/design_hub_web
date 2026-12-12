<?php

namespace Tests\Feature\Api;

use App\Models\SellerPayoutAccount;
use App\Models\SellerPayoutChangeRequest;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SellerPayoutChangeRequestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_seller_can_request_and_cancel_a_payout_account_change(): void
    {
        Storage::fake('local');
        [$seller, $profile, $account] = $this->verifiedSeller();
        Sanctum::actingAs($seller);

        $this->post('/api/v1/seller/payout-account/change-request', [
            'accountHolderName' => 'New Account Holder',
            'accountNumber' => '987654321012',
            'confirmAccountNumber' => '987654321012',
            'ifsc' => 'HDFC0001234',
            'bankName' => 'New Bank',
            'upiId' => 'seller@upi',
            'bankProof' => UploadedFile::fake()->image('new-bank-proof.jpg'),
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.accountNumberMasked', 'XXXX1012')
            ->assertJsonPath('data.upiId', 'seller@upi');

        $this->assertSame('123456789012', $account->refresh()->account_number_encrypted);
        $this->assertDatabaseHas('seller_payout_change_requests', [
            'seller_profile_id' => $profile->id,
            'status' => 'pending',
            'account_number_last_four' => '1012',
        ]);

        $this->getJson('/api/v1/seller/payout-account')
            ->assertOk()
            ->assertJsonPath('data.currentAccount.accountNumberMasked', 'XXXX9012')
            ->assertJsonPath('data.changeRequest.status', 'pending')
            ->assertJsonPath('data.canRequestChange', false);

        $this->deleteJson('/api/v1/seller/payout-account/change-request')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->getJson('/api/v1/seller/payout-account')
            ->assertOk()
            ->assertJsonPath('data.changeRequest', null)
            ->assertJsonPath('data.canRequestChange', true);
    }

    public function test_seller_cannot_create_two_pending_payout_change_requests(): void
    {
        Storage::fake('local');
        [$seller, $profile] = $this->verifiedSeller();
        SellerPayoutChangeRequest::query()->create([
            'seller_profile_id' => $profile->id,
            'account_holder_name' => 'Pending Holder',
            'account_number_encrypted' => '111122223333',
            'account_number_last_four' => '3333',
            'ifsc_encrypted' => 'SBIN0001234',
            'private_disk' => 'local',
            'encrypted_path' => 'pending.enc',
            'original_name' => 'proof.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 10,
            'sha256' => hash('sha256', 'proof'),
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        Sanctum::actingAs($seller);

        $this->post('/api/v1/seller/payout-account/change-request', [
            'accountHolderName' => 'Another Holder',
            'accountNumber' => '444455556666',
            'confirmAccountNumber' => '444455556666',
            'ifsc' => 'HDFC0001234',
            'bankProof' => UploadedFile::fake()->image('another-proof.jpg'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('payoutAccount');

        $this->assertSame(1, SellerPayoutChangeRequest::query()->count());
    }

    public function test_unverified_seller_cannot_request_a_payout_account_change(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        SellerProfile::query()->create(['user_id' => $seller->id, 'kyc_status' => 'draft']);
        Sanctum::actingAs($seller);

        $this->post('/api/v1/seller/payout-account/change-request', [
            'accountHolderName' => 'Holder',
            'accountNumber' => '123456789012',
            'confirmAccountNumber' => '123456789012',
            'ifsc' => 'SBIN0001234',
            'bankProof' => UploadedFile::fake()->image('proof.jpg'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('payoutAccount');
    }

    public function test_payout_change_rejects_a_mismatched_confirmation(): void
    {
        Storage::fake('local');
        [$seller] = $this->verifiedSeller();
        Sanctum::actingAs($seller);

        $this->post('/api/v1/seller/payout-account/change-request', [
            'accountHolderName' => 'New Account Holder',
            'accountNumber' => '987654321012',
            'confirmAccountNumber' => '987654321099',
            'ifsc' => 'HDFC0001234',
            'bankProof' => UploadedFile::fake()->image('new-bank-proof.jpg'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('confirmAccountNumber');
    }

    private function verifiedSeller(): array
    {
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'kyc_status' => 'verified',
            'kyc_verified_at' => now(),
        ]);
        $account = SellerPayoutAccount::query()->create([
            'seller_profile_id' => $profile->id,
            'account_holder_name' => 'Current Account Holder',
            'account_number_encrypted' => '123456789012',
            'account_number_last_four' => '9012',
            'ifsc_encrypted' => 'SBIN0001234',
            'bank_name' => 'Current Bank',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        return [$seller, $profile, $account];
    }
}
