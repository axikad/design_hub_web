<?php

namespace Tests\Feature\Api;

use App\Models\SellerKycDocument;
use App\Models\SellerPayoutAccount;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SellerKycApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_can_upload_aadhaar_front_and_back_documents(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);

        foreach (['aadhaar_front', 'aadhaar_back'] as $type) {
            $response = $this->post('/api/v1/seller/kyc/documents', [
                'documentType' => $type,
                'file' => UploadedFile::fake()->image("{$type}.jpg"),
            ])->assertCreated()
                ->assertJsonPath('data.type', $type);

            $document = SellerKycDocument::query()->where('document_type', $type)->firstOrFail();
            $response->assertJsonPath('data.previewUrl', url('/api/v1/seller/kyc/documents/'.$document->public_id.'/preview'));

            $this->get($response->json('data.previewUrl'))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg');
        }

        $this->assertSame(2, SellerKycDocument::query()->whereIn('document_type', ['aadhaar_front', 'aadhaar_back'])->count());
    }

    public function test_kyc_response_contains_ordered_accordion_sections_and_statuses(): void
    {
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);

        $this->getJson('/api/v1/seller/kyc')
            ->assertOk()
            ->assertJsonPath('data.activeSection', 'identity')
            ->assertJsonPath('data.sections.0.key', 'identity')
            ->assertJsonPath('data.sections.0.title', 'Identity verification')
            ->assertJsonPath('data.sections.0.status', 'incomplete')
            ->assertJsonPath('data.sections.0.documents.0.type', 'pan_card')
            ->assertJsonPath('data.sections.1.key', 'address')
            ->assertJsonPath('data.sections.1.documents.0.type', 'aadhaar_front')
            ->assertJsonPath('data.sections.1.documents.1.type', 'aadhaar_back')
            ->assertJsonPath('data.sections.2.key', 'bank')
            ->assertJsonPath('data.sections.2.documents.0.type', 'bank_proof')
            ->assertJsonPath('data.sections.3.key', 'gst')
            ->assertJsonPath('data.sections.3.documents.0.type', 'gst_certificate')
            ->assertJsonPath('data.sections.4.key', 'declaration')
            ->assertJsonPath('data.sections.4.status', 'incomplete');
    }

    public function test_seller_can_complete_identity_section_and_receive_the_next_section(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);

        $this->post('/api/v1/seller/kyc/documents', [
            'documentType' => 'pan_card',
            'file' => UploadedFile::fake()->image('pan-card.jpg'),
        ])->assertCreated()->assertJsonPath('data.section', 'identity');

        $this->putJson('/api/v1/seller/kyc/sections/identity', [
            'sellerType' => 'individual',
            'legalName' => 'Test Seller',
            'businessName' => null,
            'pan' => 'ABCDE1234F',
            'birthOrIncorporationDate' => '2000-01-01',
        ])->assertOk()
            ->assertJsonPath('data.savedSection', 'identity')
            ->assertJsonPath('data.nextSection', 'address')
            ->assertJsonPath('data.activeSection', 'address')
            ->assertJsonPath('data.sections.0.status', 'completed')
            ->assertJsonPath('data.sections.0.isComplete', true);
    }

    public function test_gst_certificate_is_required_only_for_a_gst_registered_seller(): void
    {
        $seller = User::factory()->create(['tax_state_code' => '24']);
        Sanctum::actingAs($seller);

        $this->putJson('/api/v1/seller/kyc/sections/gst', [
            'gstRegistered' => true,
            'gstin' => '24ABCDE1234F1Z5',
            'agreementAccepted' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('gst_certificate');

        $this->putJson('/api/v1/seller/kyc/sections/gst', [
            'gstRegistered' => false,
            'gstin' => null,
            'agreementAccepted' => true,
        ])->assertOk()
            ->assertJsonPath('data.savedSection', 'gst')
            ->assertJsonPath('data.nextSection', 'declaration')
            ->assertJsonPath('data.sections.3.status', 'completed')
            ->assertJsonPath('data.sections.3.documents.0.required', false);
    }

    public function test_verified_sellers_can_sign_without_reopening_kyc(): void
    {
        Storage::fake('local');
        foreach ([true, false] as $gst) {
            $seller = User::factory()->create();
            $profile = $seller->sellerProfile()->create(['kyc_status' => 'verified', 'gst_registered' => $gst]);
            $profile->payoutAccount()->create(['verification_status' => 'verified']);
            Sanctum::actingAs($seller);
            $this->getJson('/api/v1/seller/kyc')->assertOk()
                ->assertJsonPath('data.activeSection', 'declaration')
                ->assertJsonPath('data.capabilities.nextAction', 'sign_declaration')
                ->assertJsonPath('data.capabilities.canAddDesign', false)
                ->assertJsonPath('data.capabilities.canWithdraw', true)
                ->assertJsonPath('data.sections.4.isEditable', true);
            $this->post('/api/v1/seller/kyc/declaration', [
                'source' => 'drawn', 'file' => UploadedFile::fake()->image('signature.png'),
            ])->assertUnprocessable()->assertJsonValidationErrors('accepted');
            $this->post('/api/v1/seller/kyc/declaration', [
                'accepted' => true, 'source' => 'drawn', 'file' => UploadedFile::fake()->image('signature.png'),
            ])->assertOk()
                ->assertJsonPath('data.status', 'verified')
                ->assertJsonPath('data.declaration.signed', true)
                ->assertJsonPath('data.capabilities.canAddDesign', true)
                ->assertJsonPath('data.sections.4.status', 'approved')
                ->assertJsonMissingPath('data.declaration.path');
            $this->get('/api/v1/seller/kyc/declaration/signature/preview')->assertOk();
            $this->assertSame('verified', $profile->refresh()->kyc_status);
            $this->assertStringNotContainsString('acceptedAt', $profile->getRawOriginal('seller_declaration'));
        }
        Sanctum::actingAs(User::factory()->create());
        $this->get('/api/v1/seller/kyc/declaration/signature/preview')->assertNotFound();
    }

    public function test_gst_seller_can_sign_once_after_accepting_invoice_terms(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);
        $this->post('/api/v1/seller/kyc/documents', [
            'documentType' => 'gst_certificate',
            'file' => UploadedFile::fake()->image('gst.jpg'),
        ])->assertCreated();
        $this->putJson('/api/v1/seller/kyc/sections/gst', [
            'gstRegistered' => true, 'gstin' => '24ABCDE1234F1Z5',
            'agreementAccepted' => true, 'invoiceAuthorizationAccepted' => true,
        ])->assertOk()->assertJsonPath('data.nextSection', 'declaration');
        $this->post('/api/v1/seller/kyc/declaration', [
            'accepted' => true, 'source' => 'uploaded', 'file' => UploadedFile::fake()->image('signature.png'),
        ])->assertOk()->assertJsonPath('data.sections.4.status', 'completed')
            ->assertJsonPath('data.invoiceAuthorization.signature.source', 'uploaded');
        $profile = $seller->sellerProfile()->firstOrFail();
        $invoice = $profile->currentInvoiceAuthorization;
        $this->assertSame($profile->seller_declaration['sha256'], $invoice->signature_sha256);
        $this->assertNotSame($profile->seller_declaration['path'], $invoice->signature_path);
    }

    public function test_gst_seller_can_accept_creator_invoice_authorization_with_a_private_signature(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create(['tax_state_code' => '24']);
        Sanctum::actingAs($seller);

        $signature = $this->post('/api/v1/seller/kyc/invoice-authorization/signature', [
            'source' => 'drawn',
            'file' => UploadedFile::fake()->image('signature.png', 480, 180),
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.signature.source', 'drawn');

        $this->get($signature->json('data.signature.previewUrl'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->post('/api/v1/seller/kyc/documents', [
            'documentType' => 'gst_certificate',
            'file' => UploadedFile::fake()->image('gst-certificate.jpg'),
        ])->assertCreated();

        $this->putJson('/api/v1/seller/kyc/sections/gst', [
            'gstRegistered' => true,
            'gstin' => '24ABCDE1234F1Z5',
            'agreementAccepted' => true,
            'invoiceAuthorizationAccepted' => true,
        ])->assertOk()
            ->assertJsonPath('data.invoiceAuthorization.required', true)
            ->assertJsonPath('data.invoiceAuthorization.accepted', true)
            ->assertJsonPath('data.sections.3.status', 'completed');

        $authorization = $seller->sellerProfile->currentInvoiceAuthorization()->firstOrFail();
        $this->assertNotNull($authorization->accepted_at);
        $this->assertSame('24ABCDE1234F1Z5', $authorization->gst_snapshot_encrypted['gstin']);
        $this->assertStringNotContainsString('PNG', Storage::disk('local')->get($authorization->signature_path));
    }

    public function test_seller_cannot_preview_another_sellers_invoice_signature(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);
        $this->post('/api/v1/seller/kyc/invoice-authorization/signature', [
            'source' => 'uploaded',
            'file' => UploadedFile::fake()->image('signature.jpg'),
        ])->assertCreated();

        Sanctum::actingAs(User::factory()->create());
        $this->get('/api/v1/seller/kyc/invoice-authorization/signature/preview')->assertNotFound();
    }

    public function test_approved_section_cannot_be_edited(): void
    {
        $seller = User::factory()->create();
        SellerProfile::query()->create([
            'user_id' => $seller->id,
            'kyc_status' => 'needs_action',
            'kyc_section_reviews' => [
                'identity' => ['status' => 'approved', 'note' => null],
            ],
        ]);
        Sanctum::actingAs($seller);

        $this->putJson('/api/v1/seller/kyc/sections/identity', [
            'sellerType' => 'individual',
            'legalName' => 'Updated Seller',
            'pan' => 'ABCDE1234F',
            'birthOrIncorporationDate' => '2000-01-01',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('section');
    }

    public function test_bank_section_confirms_account_number_and_saves_optional_upi_id(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);

        $this->post('/api/v1/seller/kyc/documents', [
            'documentType' => 'bank_proof',
            'file' => UploadedFile::fake()->image('bank-proof.jpg'),
        ])->assertCreated();

        $payload = [
            'accountHolderName' => 'Test Seller',
            'accountNumber' => '123456789012',
            'confirmAccountNumber' => '123456789099',
            'ifsc' => 'SBIN0001234',
            'bankName' => 'State Bank',
            'upiId' => 'seller@upi',
        ];

        $this->putJson('/api/v1/seller/kyc/sections/bank', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('confirmAccountNumber');

        $payload['confirmAccountNumber'] = $payload['accountNumber'];
        $this->putJson('/api/v1/seller/kyc/sections/bank', $payload)
            ->assertOk()
            ->assertJsonPath('data.sections.2.fields.upiId', 'seller@upi')
            ->assertJsonPath('data.bank.upiId', 'seller@upi');

        $account = SellerPayoutAccount::query()->firstOrFail();
        $this->assertSame('seller@upi', $account->upi_id_encrypted);
        $this->assertDatabaseMissing('seller_payout_accounts', ['upi_id_encrypted' => 'seller@upi']);
    }
}
