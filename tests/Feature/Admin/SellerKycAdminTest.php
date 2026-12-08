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
}
