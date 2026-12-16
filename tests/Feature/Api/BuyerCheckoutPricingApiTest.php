<?php

namespace Tests\Feature\Api;

use App\Models\Design;
use App\Models\Folder;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BuyerCheckoutPricingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_gst_applies_when_creator_is_not_gst_registered(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs($buyer);

        $this->getJson('/api/v1/payments/checkout-preview?designId='.$design->public_id)
            ->assertOk()
            ->assertJsonPath('message', 'Buyer checkout breakdown calculated successfully.')
            ->assertJsonPath('data.currency', 'INR')
            ->assertJsonPath('data.paymentEnvironment', 'test')
            ->assertJsonPath('data.isTestMode', true)
            ->assertJsonPath('data.item.type', 'design')
            ->assertJsonPath('data.item.id', $design->public_id)
            ->assertJsonPath('data.item.name', 'Buyer Preview Design')
            ->assertJsonPath('data.itemPricePaise', 10000)
            ->assertJsonPath('data.taxes.enabled', true)
            ->assertJsonPath('data.taxes.supplierType', 'platform')
            ->assertJsonPath('data.taxes.supplierName', 'Textile Design Hub')
            ->assertJsonPath('data.taxes.supplierStateCode', '24')
            ->assertJsonPath('data.taxes.totalPaise', 1800)
            ->assertJsonPath('data.taxes.lines.0.type', 'cgst')
            ->assertJsonPath('data.taxes.lines.0.amountPaise', 900)
            ->assertJsonPath('data.taxes.lines.1.type', 'sgst')
            ->assertJsonPath('data.taxes.lines.1.amountPaise', 900)
            ->assertJsonPath('data.buyerFee.enabled', false)
            ->assertJsonPath('data.buyerFee.amountPaise', 0)
            ->assertJsonPath('data.totalPayablePaise', 11800);
    }

    public function test_buyer_can_preview_folder_checkout_without_payment_provider_keys(): void
    {
        config([
            'designhub.razorpay_key_id' => null,
            'designhub.razorpay_key_secret' => null,
        ]);

        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $folder = $this->folderOwnedBy($seller, 29900);
        Sanctum::actingAs($buyer);

        $this->getJson('/api/v1/payments/checkout-preview?folderId='.$folder->public_id)
            ->assertOk()
            ->assertJsonPath('data.item.type', 'folder')
            ->assertJsonPath('data.item.id', $folder->public_id)
            ->assertJsonPath('data.item.name', 'Buyer Preview Folder')
            ->assertJsonPath('data.itemPricePaise', 29900)
            ->assertJsonPath('data.totalPayablePaise', 35282);
    }

    public function test_same_state_checkout_splits_india_gst_into_cgst_and_sgst(): void
    {
        $this->enableBuyerGst();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs($buyer);

        $this->getJson('/api/v1/payments/checkout-preview?designId='.$design->public_id.'&buyerStateCode=24')
            ->assertOk()
            ->assertJsonPath('data.itemPricePaise', 10000)
            ->assertJsonPath('data.taxes.enabled', true)
            ->assertJsonPath('data.taxes.supplyType', 'intra_state')
            ->assertJsonPath('data.taxes.totalPaise', 1800)
            ->assertJsonPath('data.taxes.lines.0.type', 'cgst')
            ->assertJsonPath('data.taxes.lines.0.amountPaise', 900)
            ->assertJsonPath('data.taxes.lines.1.type', 'sgst')
            ->assertJsonPath('data.taxes.lines.1.amountPaise', 900)
            ->assertJsonPath('data.totalPayablePaise', 11800);
    }

    public function test_interstate_checkout_uses_igst(): void
    {
        $this->enableBuyerGst();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $buyer = User::factory()->create();
        $folder = $this->folderOwnedBy($seller, 10000);
        Sanctum::actingAs($buyer);

        $this->getJson('/api/v1/payments/checkout-preview?folderId='.$folder->public_id.'&buyerStateCode=27')
            ->assertOk()
            ->assertJsonPath('data.taxes.supplyType', 'inter_state')
            ->assertJsonCount(1, 'data.taxes.lines')
            ->assertJsonPath('data.taxes.lines.0.type', 'igst')
            ->assertJsonPath('data.taxes.lines.0.amountPaise', 1800)
            ->assertJsonPath('data.totalPayablePaise', 11800);
    }

    public function test_taxable_checkout_without_billing_details_uses_tdh_state_fallback(): void
    {
        $this->enableBuyerGst();
        $seller = User::factory()->create(['tax_state_code' => '27', 'gst_registered' => false]);
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/payments/checkout-preview?designId='.$design->public_id)
            ->assertOk()
            ->assertJsonPath('data.billingDetails.hasGstin', false)
            ->assertJsonPath('data.billingDetails.stateCode', '24')
            ->assertJsonPath('data.taxes.enabled', true)
            ->assertJsonPath('data.taxes.supplyType', 'intra_state')
            ->assertJsonPath('data.taxes.supplierStateCode', '24')
            ->assertJsonPath('data.taxes.totalPaise', 1800)
            ->assertJsonPath('data.totalPayablePaise', 11800);
    }

    public function test_checkout_preview_accepts_explicit_gstin_off_without_billing_fields(): void
    {
        $this->enableBuyerGst();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/payments/checkout-preview?'.http_build_query([
            'designId' => $design->public_id,
            'billingDetails' => ['hasGstin' => false],
        ]))->assertOk()
            ->assertJsonPath('data.billingDetails.hasGstin', false)
            ->assertJsonPath('data.billingDetails.stateCode', '24')
            ->assertJsonPath('data.taxes.totalPaise', 1800)
            ->assertJsonPath('data.totalPayablePaise', 11800);
    }

    public function test_checkout_preview_requires_exactly_one_item_identifier(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/payments/checkout-preview')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error');

        $this->getJson('/api/v1/payments/checkout-preview?designId=design_one&folderId=folder_one')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors('folderId');
    }

    public function test_checkout_preview_rejects_an_owner_and_an_unavailable_folder(): void
    {
        $owner = User::factory()->create();
        $design = $this->designOwnedBy($owner, 10000);
        $folder = $this->folderOwnedBy($owner, 0);
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/payments/checkout-preview?designId='.$design->public_id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('designId');

        $this->getJson('/api/v1/payments/checkout-preview?folderId='.$folder->public_id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('folderId');
    }

    public function test_checkout_preview_requires_authentication(): void
    {
        $this->getJson('/api/v1/payments/checkout-preview?designId=design_example')
            ->assertUnauthorized();
    }

    public function test_checkout_preview_accepts_optional_gstin_billing_details(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs($buyer);

        $query = http_build_query([
            'designId' => $design->public_id,
            'billingDetails' => [
                'stateCode' => '27',
                'hasGstin' => true,
                'gstin' => '27AAPFU0939F1ZV',
                'legalName' => 'Example Textiles Private Limited',
                'tradeName' => 'Example Textiles',
                'addressLine1' => 'Ring Road',
                'city' => 'Surat',
                'postalCode' => '395002',
            ],
        ]);

        $this->getJson('/api/v1/payments/checkout-preview?'.$query)
            ->assertOk()
            ->assertJsonPath('data.billingDetails.stateCode', '27')
            ->assertJsonPath('data.billingDetails.stateName', 'Maharashtra')
            ->assertJsonPath('data.billingDetails.hasGstin', true)
            ->assertJsonPath('data.billingDetails.gstin', '27AAPFU0939F1ZV')
            ->assertJsonPath('data.billingDetails.gstinVerificationStatus', 'unverified')
            ->assertJsonPath('data.billingDetails.legalName', 'Example Textiles Private Limited');
    }

    public function test_checkout_preview_rejects_invalid_or_mismatched_gstin(): void
    {
        $seller = User::factory()->create();
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs(User::factory()->create());

        $query = http_build_query([
            'designId' => $design->public_id,
            'billingDetails' => [
                'stateCode' => '24',
                'hasGstin' => true,
                'gstin' => '27AAPFU0939F1ZV',
                'legalName' => 'Example Textiles',
                'addressLine1' => 'Market Road',
                'city' => 'Mumbai',
                'postalCode' => '400001',
            ],
        ]);

        $this->getJson('/api/v1/payments/checkout-preview?'.$query)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('billingDetails.gstin');
    }

    public function test_checkout_preview_returns_field_errors_when_gstin_billing_fields_are_missing(): void
    {
        $seller = User::factory()->create();
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs(User::factory()->create());

        $query = http_build_query([
            'designId' => $design->public_id,
            'billingDetails' => ['hasGstin' => true],
        ]);

        $this->getJson('/api/v1/payments/checkout-preview?'.$query)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'billingDetails.stateCode',
                'billingDetails.gstin',
                'billingDetails.legalName',
                'billingDetails.addressLine1',
                'billingDetails.city',
                'billingDetails.postalCode',
            ]);
    }

    private function designOwnedBy(User $owner, int $pricePaise): Design
    {
        return Design::query()->create([
            'user_id' => $owner->id,
            'title' => 'Buyer Preview Design',
            'price_paise' => $pricePaise,
            'size' => '6 x 6',
            'color' => 'Gold',
        ]);
    }

    private function folderOwnedBy(User $owner, int $pricePaise): Folder
    {
        return Folder::query()->create([
            'user_id' => $owner->id,
            'name' => 'Buyer Preview Folder',
            'price_paise' => $pricePaise,
            'zip_name' => 'buyer-preview.zip',
            'zip_path' => 'folders/buyer-preview/archive/source.zip',
            'file_count' => 2,
            'total_size' => 120,
        ]);
    }

    private function enableBuyerGst(): void
    {
        SiteSetting::current()->update([
            'buyer_gst_enabled' => true,
            'buyer_gst_basis_points' => 1800,
        ]);
        SiteSetting::forgetCache();
    }
}
