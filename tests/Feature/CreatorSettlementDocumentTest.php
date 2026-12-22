<?php

namespace Tests\Feature;

use App\Models\CreatorInvoiceAuthorization;
use App\Models\CreatorSettlementDocument;
use App\Models\SaleEarning;
use App\Models\SellerProfile;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\CreatorSettlementDocumentService;
use App\Services\SellerWithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreatorSettlementDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_gst_creator_receives_a_private_settlement_statement(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create(['name' => 'Non GST Creator']);
        SellerProfile::query()->create([
            'user_id' => $seller->id,
            'legal_name' => 'Non GST Creator',
            'gst_registered' => false,
            'kyc_status' => 'verified',
            'tax_state_code' => '24',
            'address_encrypted' => ['addressLine1' => 'Utran', 'city' => 'Surat', 'postalCode' => '394105'],
        ]);
        $earning = $this->earning($seller, false);

        $document = app(CreatorSettlementDocumentService::class)->generateForEarning($earning);

        $this->assertSame('creator_settlement_statement', $document->document_type);
        $this->assertSame('issued', $document->status);
        $this->assertStringStartsWith('TEST/TDH/', $document->document_number);
        $this->assertStringStartsWith('creator-settlements/test/', $document->pdf_path);
        $this->assertStringContainsString(
            'TEST DOCUMENT — NOT FOR TAX OR ACCOUNTING USE',
            view('pdf.creator-settlement-document', [
                'document' => $document->load('items'),
                'signatureDataUri' => null,
            ])->render(),
        );
        $this->assertSame(8000, $document->subtotal_paise);
        $this->assertSame(8000, $document->total_paise);
        $this->assertCount(1, $document->items);
        Storage::disk('local')->assertExists($document->pdf_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($document->pdf_path)), $document->pdf_sha256);
    }

    public function test_same_period_earnings_are_grouped_and_regeneration_keeps_the_document_number(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create(['name' => 'Grouped Creator']);
        SellerProfile::query()->create([
            'user_id' => $seller->id,
            'legal_name' => 'Grouped Creator',
            'gst_registered' => false,
            'kyc_status' => 'verified',
            'tax_state_code' => '24',
        ]);
        $first = $this->earning($seller, false);
        $second = $this->earning($seller, false);
        $service = app(CreatorSettlementDocumentService::class);

        $document = $service->generateForEarning($first);
        $regenerated = $service->generateForEarning($second);

        $this->assertSame($document->id, $regenerated->id);
        $this->assertSame($document->document_number, $regenerated->document_number);
        $this->assertSame(16000, $document->subtotal_paise);
        $this->assertCount(2, $document->items);
        $this->assertSame(1, CreatorSettlementDocument::query()->count());
    }

    public function test_selected_earnings_can_be_issued_as_separate_batches_in_the_same_period(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create(['name' => 'Selected Batch Creator']);
        SellerProfile::query()->create([
            'user_id' => $seller->id,
            'legal_name' => 'Selected Batch Creator',
            'gst_registered' => false,
            'kyc_status' => 'verified',
        ]);
        $first = $this->earning($seller, false);
        $second = $this->earning($seller, false);
        $service = app(CreatorSettlementDocumentService::class);

        $firstDocument = $service->generateForEarnings(collect([$first]));
        $secondDocument = $service->generateForEarnings(collect([$second]));

        $this->assertNotSame($firstDocument->id, $secondDocument->id);
        $this->assertSame(1, $firstDocument->batch_number);
        $this->assertSame(2, $secondDocument->batch_number);
        $this->assertCount(1, $firstDocument->items);
        $this->assertCount(1, $secondDocument->items);
        $this->assertSame(2, CreatorSettlementDocument::query()->count());
    }

    public function test_gst_creator_invoice_uses_the_approved_authorization_and_signature(): void
    {
        Storage::fake('local');
        $this->tdhSettings();
        $seller = User::factory()->create(['name' => 'GST Creator']);
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'legal_name' => 'GST Creator Legal Name',
            'business_name' => 'GST Creator Studio',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
            'gstin_verification_status' => 'verified',
            'kyc_status' => 'verified',
            'tax_state_code' => '24',
            'address_encrypted' => ['addressLine1' => 'Utran', 'city' => 'Surat', 'postalCode' => '394105'],
        ]);
        $signature = 'creator-signature-binary';
        $signaturePath = 'seller-kyc/test/signature.enc';
        Storage::disk('local')->put($signaturePath, Crypt::encryptString(base64_encode($signature)));
        $authorization = CreatorInvoiceAuthorization::query()->create([
            'seller_profile_id' => $profile->id,
            'status' => 'approved',
            'agreement_version' => 'v1',
            'agreement_text_snapshot' => 'Creator authorizes TDH to generate invoices.',
            'agreement_sha256' => hash('sha256', 'Creator authorizes TDH to generate invoices.'),
            'gst_snapshot_encrypted' => ['gstin' => '24AAAAA0000A1Z5', 'legalName' => 'GST Creator Legal Name', 'businessName' => 'GST Creator Studio', 'taxStateCode' => '24'],
            'signature_disk' => 'local',
            'signature_path' => $signaturePath,
            'signature_original_name' => 'signature.png',
            'signature_mime_type' => 'image/png',
            'signature_size_bytes' => strlen($signature),
            'signature_sha256' => hash('sha256', $signature),
            'signature_source' => 'drawn',
            'accepted_at' => now()->subDay(),
            'approved_at' => now()->subDay(),
        ]);
        $earning = $this->earning($seller, true, $authorization);

        $document = app(CreatorSettlementDocumentService::class)->generateForEarning($earning);

        $this->assertSame('creator_tax_invoice', $document->document_type);
        $this->assertSame($authorization->id, $document->creator_invoice_authorization_id);
        $this->assertSame(8000, $document->subtotal_paise);
        $this->assertSame(720, $document->cgst_paise);
        $this->assertSame(720, $document->sgst_paise);
        $this->assertSame(9440, $document->total_paise);
        $this->assertSame('issued', $document->status);
        Storage::disk('local')->assertExists($document->pdf_path);
    }

    public function test_only_the_owner_can_list_an_approved_settlement_document(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        $other = User::factory()->create();
        SellerProfile::query()->create(['user_id' => $seller->id, 'gst_registered' => false, 'kyc_status' => 'verified']);
        $document = app(CreatorSettlementDocumentService::class)->generateForEarning($this->earning($seller, false));
        $document->update(['status' => 'approved', 'approved_at' => now()]);

        $this->actingAs($seller, 'sanctum')->getJson('/api/v1/seller/settlement-documents')
            ->assertOk()->assertJsonPath('data.0.id', $document->public_id);
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/seller/settlement-documents/'.$document->public_id)
            ->assertNotFound();
    }

    public function test_issued_document_needs_no_separate_approval_but_a_failed_document_blocks_payout(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        $admin = User::factory()->create();
        SellerProfile::query()->create(['user_id' => $seller->id, 'gst_registered' => false, 'kyc_status' => 'verified']);
        $document = app(CreatorSettlementDocumentService::class)->generateForEarning($this->earning($seller, false));
        $withdrawal = Withdrawal::query()->create([
            'seller_id' => $seller->id,
            'amount_paise' => $document->total_paise,
            'fee_paise' => 0,
            'net_transfer_paise' => $document->total_paise,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'payout_mode' => 'simulated',
            'request_source' => 'automatic',
            'status' => 'requested',
            'idempotency_key' => 'settlement-document-approval-test',
            'requested_at' => now(),
        ]);
        $document->update(['withdrawal_id' => $withdrawal->id]);

        $approved = app(SellerWithdrawalService::class)->approve($withdrawal, $admin, 'Payout approved.');
        $this->assertSame('approved', $approved->status);

        $secondWithdrawal = $withdrawal->replicate(['public_id', 'approved_at', 'approved_by']);
        $secondWithdrawal->status = 'requested';
        $secondWithdrawal->idempotency_key = 'failed-settlement-document-test';
        $secondWithdrawal->save();
        $document->update(['withdrawal_id' => $secondWithdrawal->id, 'status' => 'failed']);

        try {
            app(SellerWithdrawalService::class)->approve($secondWithdrawal, $admin, 'Reviewed.');
            $this->fail('A failed settlement document should block withdrawal approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('withdrawal', $exception->errors());
        }
    }

    private function earning(User $seller, bool $gst, ?CreatorInvoiceAuthorization $authorization = null): SaleEarning
    {
        return SaleEarning::query()->create([
            'seller_id' => $seller->id,
            'buyer_id' => User::factory()->create()->id,
            'item_type' => 'design',
            'item_id' => fake()->unique()->numberBetween(1, 999999),
            'item_public_id' => 'design_'.fake()->unique()->numerify('########'),
            'item_name' => 'Settlement Test Design',
            'currency' => 'INR',
            'payment_environment' => 'test',
            'taxable_amount_paise' => 10000,
            'buyer_gst_paise' => 1800,
            'buyer_paid_paise' => 11800,
            'commission_basis_points' => 2000,
            'commission_paise' => 2000,
            'seller_gross_paise' => 8000,
            'creator_supply_paise' => 8000,
            'creator_gst_registered' => $gst,
            'creator_gst_basis_points' => $gst ? 1800 : 0,
            'creator_gst_paise' => $gst ? 1440 : 0,
            'creator_invoice_total_paise' => $gst ? 9440 : 8000,
            'creator_cgst_paise' => $gst ? 720 : 0,
            'creator_sgst_paise' => $gst ? 720 : 0,
            'creator_igst_paise' => 0,
            'creator_gst_supply_type' => $gst ? 'intra_state' : 'none',
            'creator_state_code' => '24',
            'tdh_state_code' => '24',
            'creator_supply_sac' => '997333',
            'commission_gst_paise' => 0,
            'tds_paise' => 0,
            'gst_tcs_paise' => 0,
            'provider_fee_paise' => 0,
            'refund_paise' => 0,
            'seller_net_paise' => $gst ? 9440 : 8000,
            'status' => 'available',
            'available_at' => now()->subMinute(),
            'calculation_snapshot' => [
                'pricing_model_version' => 'principal_reseller_v1',
                'creator_tax' => ['authorizationId' => $authorization?->public_id],
                'settlement' => ['type' => 'monthly_cycle', 'start_day' => 1, 'end_day' => 31, 'settlement_day' => 1],
            ],
        ]);
    }

    private function tdhSettings(): void
    {
        SiteSetting::current()->update([
            'tdh_legal_name' => 'Textile Design Hub Private Limited',
            'tdh_trade_name' => 'Textile Design Hub',
            'tdh_gstin' => '24BBBBB0000B1Z5',
            'tdh_tax_state_code' => '24',
            'tdh_tax_address_line_1' => 'Surat',
            'tdh_tax_city' => 'Surat',
            'tdh_tax_postal_code' => '395010',
        ]);
    }
}
