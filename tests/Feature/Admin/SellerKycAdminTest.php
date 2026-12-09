<?php

namespace Tests\Feature\Admin;

use App\Models\SellerKycDocument;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SellerKycAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_securely_preview_a_kyc_image(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create(['user_id' => $seller->id]);
        $contents = 'private-image-contents';
        $path = 'seller-kyc/test/pan-card.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($contents)));
        $document = SellerKycDocument::query()->create([
            'seller_profile_id' => $profile->id,
            'document_type' => 'pan_card',
            'private_disk' => 'local',
            'encrypted_path' => $path,
            'original_name' => 'pan-card.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'verification_status' => 'pending',
            'uploaded_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.seller-kyc.documents.preview', $document))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertContent($contents);
    }

    public function test_super_admin_can_approve_an_individual_kyc_section(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create(['user_id' => $seller->id, 'kyc_status' => 'under_review']);

        $this->actingAs($admin)
            ->put(route('admin.seller-kyc.sections.review', [$profile, 'identity']), [
                'status' => 'approved',
                'note' => null,
            ])
            ->assertRedirect();

        $profile->refresh();
        $this->assertSame('approved', $profile->kyc_section_reviews['identity']['status']);
        $this->assertSame($admin->id, $profile->kyc_section_reviews['identity']['reviewedBy']);
    }

    public function test_address_review_updates_aadhaar_documents_but_not_legacy_address_proof(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create(['user_id' => $seller->id, 'kyc_status' => 'under_review']);

        foreach (['aadhaar_front', 'aadhaar_back', 'address_proof'] as $type) {
            SellerKycDocument::query()->create([
                'seller_profile_id' => $profile->id,
                'document_type' => $type,
                'private_disk' => 'local',
                'encrypted_path' => "seller-kyc/test/{$type}.enc",
                'original_name' => "{$type}.png",
                'mime_type' => 'image/png',
                'size_bytes' => 10,
                'sha256' => hash('sha256', $type),
                'verification_status' => 'pending',
                'uploaded_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->put(route('admin.seller-kyc.sections.review', [$profile, 'address']), [
                'status' => 'approved',
                'note' => null,
            ])
            ->assertRedirect();

        $this->assertSame(2, $profile->documents()->whereIn('document_type', ['aadhaar_front', 'aadhaar_back'])->where('verification_status', 'verified')->count());
        $this->assertSame('pending', $profile->documents()->where('document_type', 'address_proof')->value('verification_status'));
    }

    public function test_overall_kyc_cannot_be_verified_until_every_section_is_approved(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'kyc_status' => 'under_review',
            'kyc_section_reviews' => [
                'identity' => ['status' => 'approved'],
                'address' => ['status' => 'pending'],
                'bank' => ['status' => 'approved'],
                'gst' => ['status' => 'approved'],
            ],
        ]);

        $this->actingAs($admin)
            ->from(route('admin.seller-kyc.show', $profile))
            ->put(route('admin.seller-kyc.review', $profile), ['status' => 'verified', 'note' => null])
            ->assertRedirect(route('admin.seller-kyc.show', $profile))
            ->assertSessionHasErrors('status');

        $this->assertSame('under_review', $profile->refresh()->kyc_status);
    }
}
