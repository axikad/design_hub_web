<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\PaymentOrder;
use App\Models\Purchase;
use App\Models\SiteSetting;
use App\Models\TaxDocument;
use App\Models\User;
use App\Services\InvoiceNumberService;
use App\Services\MarketplacePaymentSettings;
use App\Services\TaxDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaxDocumentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_purchase_generates_a_platform_tax_invoice_with_immutable_tdh_snapshot(): void
    {
        Storage::fake('local');
        $this->configureTdhInvoiceProfile();
        [$purchase] = $this->purchaseFixture();

        $document = app(TaxDocumentService::class)->generateForPurchase($purchase);

        $this->assertSame('platform', $document->issuer_type);
        $this->assertSame('invoice', $document->document_type);
        $this->assertNull($document->issuer_user_id);
        $this->assertSame('Textile Design Hub Private Limited', $document->issuer_snapshot['name']);
        $this->assertSame('24AAAAA0000A1Z8', $document->issuer_snapshot['gstin']);
        $this->assertSame('997333', $document->item_snapshot['sac']);
        $this->assertSame('principal_reseller_v1', $document->payment_snapshot['pricingModelVersion']);
        $this->assertSame('intra_state', $document->tax_snapshot['supplyType']);
        $this->assertSame(10000, $document->subtotal_paise);
        $this->assertSame(900, $document->cgst_paise);
        $this->assertSame(900, $document->sgst_paise);
        $this->assertSame(0, $document->igst_paise);
        $this->assertSame(11800, $document->total_paise);
        $this->assertSame('issued', $document->status);
        $this->assertSame('test', $document->payment_environment);
        $this->assertMatchesRegularExpression('#^TEST/TDH/INV/\d{4}-\d{2}/\d{6}$#', $document->document_number);
        $this->assertStringStartsWith('tax-documents/test/', $document->pdf_path);
        $this->assertStringContainsString(
            'TEST DOCUMENT — NOT FOR TAX OR ACCOUNTING USE',
            view('pdf.tax-document', ['document' => $document, 'issuedAt' => $document->issued_at])->render(),
        );
        Storage::disk('local')->assertExists($document->pdf_path);
    }

    public function test_test_and_live_invoice_sequences_are_independent(): void
    {
        $numbers = app(InvoiceNumberService::class);
        $test = $numbers->next('invoice', 'platform', null, 'test', now());
        $live = $numbers->next('invoice', 'platform', null, 'live', now());

        $this->assertMatchesRegularExpression('#^TEST/TDH/INV/\d{4}-\d{2}/000001$#', $test['number']);
        $this->assertMatchesRegularExpression('#^TDH/INV/\d{4}-\d{2}/000001$#', $live['number']);
        $this->assertDatabaseCount('tax_document_sequences', 2);
    }

    public function test_same_buyer_can_purchase_the_same_design_once_per_environment(): void
    {
        [$testPurchase] = $this->purchaseFixture();

        $livePurchase = Purchase::query()->create([
            'buyer_id' => $testPurchase->buyer_id,
            'design_id' => $testPurchase->design_id,
            'razorpay_payment_id' => 'pay_live_environment_test',
            'amount_paise' => 11800,
            'currency' => 'INR',
            'payment_environment' => 'live',
            'status' => 'paid',
            'purchased_at' => now(),
        ]);

        $this->assertSame('test', $testPurchase->payment_environment);
        $this->assertSame('live', $livePurchase->payment_environment);
        $this->assertDatabaseCount('purchases', 2);
    }

    public function test_razorpay_key_must_match_the_active_environment(): void
    {
        config()->set('designhub.payment_environment', 'live');
        config()->set('designhub.razorpay_key_id', 'rzp_test_wrong_environment');

        $this->expectException(\RuntimeException::class);
        app(MarketplacePaymentSettings::class)->assertRazorpayKeyMatchesEnvironment();
    }

    public function test_incomplete_profile_marks_invoice_failed_and_can_be_retried_after_configuration(): void
    {
        Storage::fake('local');
        [$purchase] = $this->purchaseFixture();

        $failed = app(TaxDocumentService::class)->generateForPurchase($purchase);

        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('complete TDH GST invoice profile', (string) $failed->generation_error);

        $this->configureTdhInvoiceProfile();
        $issued = app(TaxDocumentService::class)->generateForPurchase($purchase->fresh());

        $this->assertSame($failed->id, $issued->id);
        $this->assertSame('issued', $issued->status);
        $this->assertSame('24AAAAA0000A1Z8', $issued->issuer_snapshot['gstin']);
    }

    public function test_existing_historical_seller_invoice_is_preserved(): void
    {
        Storage::fake('local');
        $this->configureTdhInvoiceProfile();
        [$purchase, $seller, $buyer] = $this->purchaseFixture();
        Storage::disk('local')->put('tax-documents/history.pdf', 'historical');
        $historical = TaxDocument::query()->create([
            'document_type' => 'bill_of_supply',
            'issuer_type' => 'seller',
            'document_number' => 'TDH/1/BOS/2026-27/000001',
            'financial_year' => '2026-27',
            'payment_environment' => 'test',
            'purchase_type' => 'design',
            'purchase_id' => $purchase->id,
            'payment_order_id' => $purchase->payment_order_id,
            'buyer_id' => $buyer->id,
            'issuer_user_id' => $seller->id,
            'currency' => 'INR',
            'issuer_snapshot' => ['type' => 'seller', 'name' => $seller->name],
            'recipient_snapshot' => ['name' => $buyer->name],
            'item_snapshot' => ['type' => 'design'],
            'tax_snapshot' => [],
            'payment_snapshot' => [],
            'subtotal_paise' => 10000,
            'total_paise' => 11800,
            'status' => 'issued',
            'pdf_disk' => 'local',
            'pdf_path' => 'tax-documents/history.pdf',
            'pdf_sha256' => hash('sha256', 'historical'),
            'issued_at' => now(),
        ]);

        $result = app(TaxDocumentService::class)->generateForPurchase($purchase);

        $this->assertSame($historical->id, $result->id);
        $this->assertSame('seller', $result->issuer_type);
        $this->assertDatabaseCount('tax_documents', 1);
    }

    private function configureTdhInvoiceProfile(): void
    {
        SiteSetting::current()->update([
            'tdh_legal_name' => 'Textile Design Hub Private Limited',
            'tdh_trade_name' => 'Textile Design Hub',
            'tdh_gstin' => '24AAAAA0000A1Z8',
            'tdh_tax_state_code' => '24',
            'tdh_tax_address_line_1' => '100 Textile Market',
            'tdh_tax_city' => 'Surat',
            'tdh_tax_postal_code' => '395010',
            'tdh_supply_sac' => '997333',
            'tdh_invoice_email' => 'accounts@designshub.org',
            'tdh_invoice_website' => 'https://designshub.org',
            'tdh_cin' => 'U12345GJ2026PTC123456',
            'tdh_udyam_number' => 'UDYAM-GJ-00-1234567',
            'tdh_authorized_signatory' => 'Dhaval G',
            'tdh_invoice_footer_note' => 'Thank you for purchasing from Textile Design Hub.',
        ]);
        SiteSetting::forgetCache();
    }

    /** @return array{Purchase, User, User} */
    private function purchaseFixture(): array
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $design = Design::query()->create([
            'user_id' => $seller->id,
            'title' => 'Platform Invoice Design',
            'price_paise' => 10000,
            'size' => '6 x 6',
            'color' => 'Gold',
        ]);
        $order = PaymentOrder::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'razorpay_order_id' => 'order_platform_invoice_'.str()->random(8),
            'amount_paise' => 11800,
            'taxable_amount_paise' => 10000,
            'buyer_gst_basis_points' => 1800,
            'buyer_gst_paise' => 1800,
            'cgst_paise' => 900,
            'sgst_paise' => 900,
            'igst_paise' => 0,
            'gst_supply_type' => 'intra_state',
            'seller_state_code' => '24',
            'buyer_state_code' => '24',
            'currency' => 'INR',
            'payment_environment' => 'test',
            'pricing_model_version' => 'principal_reseller_v1',
            'pricing_snapshot' => ['pricingModel' => 'principal_reseller'],
            'tax_snapshot' => ['supplyType' => 'intra_state'],
            'buyer_billing_snapshot' => ['legalName' => 'Test Buyer', 'stateCode' => '24'],
            'status' => 'paid',
        ]);
        $purchase = Purchase::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'payment_order_id' => $order->id,
            'razorpay_payment_id' => 'pay_platform_invoice_'.str()->random(8),
            'amount_paise' => 11800,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'status' => 'paid',
            'purchased_at' => now(),
        ]);

        return [$purchase, $seller, $buyer];
    }
}
