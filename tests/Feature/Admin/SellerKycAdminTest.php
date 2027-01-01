<?php

namespace Tests\Feature\Admin;

use App\Models\CreatorInvoiceAuthorization;
use App\Models\SellerKycDocument;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SellerKycAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_corrections_preserve_review_status_and_log_the_admin(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $profile = SellerProfile::query()->create([
            'user_id' => User::factory()->create()->id, 'kyc_status' => 'under_review', 'gst_registered' => true,
        ]);
        $identity = [
            'sellerType' => 'individual', 'legalName' => 'Test Seller', 'pan' => 'ABCDE1234F',
            'birthOrIncorporationDate' => '1990-01-01',
        ];
        $this->actingAs($admin);
        $url = route('admin.seller-kyc.sections.correct', [$profile, 'identity']);
        $this->patch($url, ['pan' => 'ABCDE1234'] + $identity)->assertSessionHasErrors('pan');
        $this->patch($url, $identity)->assertSessionHasNoErrors();
        $this->assertSame('234F', $profile->refresh()->pan_last_four);
        $this->assertSame($identity['pan'], $profile->pan_encrypted);
        $this->assertNotSame($identity['pan'], $profile->getRawOriginal('pan_encrypted'));
        $this->assertSame('under_review', $profile->kyc_status);
        $this->assertSame($admin->id, $profile->events()->firstOrFail()->actor_id);
        $this->assertNull($profile->events()->firstOrFail()->note);
        $this->put(route('admin.seller-kyc.sections.review', [$profile, 'identity']), ['status' => 'approved']);
        $this->patch($url, $identity)->assertSessionHasErrors('section');
        $this->patch(route('admin.seller-kyc.sections.correct', [$profile, 'address']), [
            'addressLine1' => 'Main Road', 'city' => 'Surat', 'taxStateCode' => '24', 'postalCode' => '395001',
        ])->assertSessionHasNoErrors();
        $this->patch(route('admin.seller-kyc.sections.correct', [$profile, 'bank']), [
            'accountHolderName' => 'Test Seller', 'accountNumber' => '00123456', 'confirmAccountNumber' => '00123456',
            'ifsc' => 'ABCD0123456',
        ])->assertSessionHasNoErrors();
        $this->patch(route('admin.seller-kyc.sections.correct', [$profile, 'gst']), ['gstin' => '24ABCDE1234F1Z5'])
            ->assertSessionHasNoErrors();
        $this->assertSame('3456', $profile->payoutAccount->account_number_last_four);
        $this->assertSame('24', $profile->user->tax_state_code);
        $this->assertSame('24ABCDE1234F1Z5', $profile->user->gstin);
        $this->assertSame('approved', $profile->refresh()->kyc_section_reviews['identity']['status']);
    }

    public function test_repeated_kyc_decisions_only_notify_on_status_changes(): void
    {
        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create(['user_id' => $seller->id, 'kyc_status' => 'under_review']);
        $this->actingAs(User::factory()->superAdmin()->create());
        foreach (['needs_action', 'needs_action', 'rejected', 'suspended'] as $status) {
            $this->put(route('admin.seller-kyc.review', $profile), ['status' => $status, 'note' => 'Check your documents.'])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(['kyc_needs_correction', 'kyc_rejected', 'kyc_suspended'], $seller->appNotifications()->orderBy('id')->pluck('event_key')->all());
    }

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

    public function test_admin_can_preview_and_approve_a_creator_invoice_authorization(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create(['user_id' => $seller->id, 'kyc_status' => 'under_review', 'gst_registered' => true]);
        $contents = 'private-signature-image';
        $path = 'seller-kyc/test/creator-signature.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($contents)));
        $authorization = CreatorInvoiceAuthorization::query()->create([
            'seller_profile_id' => $profile->id,
            'status' => 'under_review',
            'agreement_version' => '2026-12-16',
            'agreement_text_snapshot' => 'Authorization terms',
            'agreement_sha256' => hash('sha256', 'Authorization terms'),
            'signature_disk' => 'local',
            'signature_path' => $path,
            'signature_original_name' => 'signature.png',
            'signature_mime_type' => 'image/png',
            'signature_size_bytes' => strlen($contents),
            'signature_sha256' => hash('sha256', $contents),
            'signature_source' => 'drawn',
            'accepted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.seller-kyc.invoice-authorization.signature', $profile))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent($contents);

        $this->actingAs($admin)
            ->put(route('admin.seller-kyc.sections.review', [$profile, 'gst']), ['status' => 'approved'])
            ->assertRedirect();

        $authorization->refresh();
        $this->assertSame('approved', $authorization->status);
        $this->assertSame($admin->id, $authorization->approved_by);
        $this->assertNotNull($authorization->approved_at);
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

    public function test_admin_can_reset_only_the_current_verified_seller_declaration(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $profile = $seller->sellerProfile()->create([
            'kyc_status' => 'verified',
            'gst_registered' => true,
            'kyc_section_reviews' => ['gst' => ['status' => 'approved'], 'declaration' => ['status' => 'approved']],
            'seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'declaration.enc'],
        ]);
        $profile->payoutAccount()->create(['verification_status' => 'verified']);
        $invoice = $profile->invoiceAuthorizations()->create([
            'status' => 'approved',
            'agreement_version' => '1',
            'agreement_text_snapshot' => 'Terms',
            'agreement_sha256' => hash('sha256', 'Terms'),
            'signature_path' => 'invoice.enc',
            'accepted_at' => now(),
        ]);
        $page = route('admin.seller-kyc.show', $profile);
        $token = $this->actingAs($admin)->get($page)->assertOk()->inertiaProps('profile.declaration.resetToken');
        $this->assertNotEmpty($token);
        $url = route('admin.seller-kyc.declaration.reset', $profile);
        $this->actingAs($seller)->post($url, ['resetToken' => $token])->assertForbidden();
        $this->actingAs($admin)->post($url, ['resetToken' => $token])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertInertia(fn ($page) => $page
            ->where('profile.declaration.resetToken', null)
            ->where('profile.declaration.signed', false)
            ->where('profile.declaration.previewUrl', null));
        $profile->refresh();
        $this->assertSame('verified', $profile->kyc_status);
        $this->assertNull($profile->seller_declaration);
        $this->assertSame(['gst' => ['status' => 'approved']], $profile->kyc_section_reviews);
        $this->assertSame('invoice.enc', $invoice->refresh()->signature_path);
        $this->assertSame('approved', $invoice->status);
        $this->assertDatabaseHas('seller_kyc_events', [
            'seller_profile_id' => $profile->id, 'actor_id' => $admin->id, 'event_type' => 'declaration_reset',
        ]);
        $this->actingAs($seller, 'sanctum')->getJson('/api/v1/seller/kyc')
            ->assertJsonPath('data.capabilities.canWithdraw', true)
            ->assertJsonPath('data.capabilities.canAddDesign', false)
            ->assertJsonPath('data.capabilities.nextAction', 'sign_declaration');
        $this->post('/api/v1/seller/kyc/declaration', [
            'accepted' => true, 'source' => 'drawn', 'file' => UploadedFile::fake()->image('signature.png'),
        ])->assertOk()->assertJsonPath('data.capabilities.canAddDesign', true);
        $this->actingAs($admin)->post($url, ['resetToken' => $token])->assertSessionHasErrors('resetToken');
        $this->assertTrue($profile->refresh()->hasSignedDeclaration());
    }

    public function test_admin_reviews_the_declaration_before_approving_new_kyc(): void
    {
        Storage::fake('local');
        $profile = User::factory()->create()->sellerProfile()->create([
            'kyc_status' => 'under_review',
            'kyc_section_reviews' => array_fill_keys(['identity', 'address', 'bank', 'gst'], ['status' => 'approved']),
        ]);
        $this->actingAs(User::factory()->superAdmin()->create());
        $review = route('admin.seller-kyc.sections.review', [$profile, 'declaration']);
        $this->put($review, ['status' => 'approved'])->assertSessionHasErrors('declaration');
        $this->put(route('admin.seller-kyc.review', $profile), ['status' => 'verified'])->assertSessionHasErrors('status');
        $profile->update(['seller_declaration' => [
            'acceptedAt' => now()->toIso8601String(), 'path' => 'signature.enc',
            'mimeType' => 'image/png', 'sha256' => hash('sha256', 'signature'),
        ]]);
        Storage::disk('local')->put('signature.enc', Crypt::encryptString(base64_encode('signature')));
        $this->get(route('admin.seller-kyc.declaration.signature', $profile))->assertOk()->assertContent('signature');
        $this->put($review, ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->put(route('admin.seller-kyc.review', $profile), ['status' => 'verified'])->assertSessionHasNoErrors();
        $this->assertSame('verified', $profile->refresh()->kyc_status);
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
