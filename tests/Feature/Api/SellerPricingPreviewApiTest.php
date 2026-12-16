<?php

namespace Tests\Feature\Api;

use App\Models\SellerProfile;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SellerPricingPreviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_seller_can_preview_commission_without_tax_rows(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
            'buyer_gst_enabled' => false,
            'commission_gst_enabled' => false,
            'tds_enabled' => false,
            'gst_tcs_enabled' => false,
        ]);
        SiteSetting::forgetCache();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => 10000])
            ->assertOk()
            ->assertJsonPath('data.itemPricePaise', 10000)
            ->assertJsonPath('data.buyerPayablePaise', 10000)
            ->assertJsonPath('data.pricingModelVersion', 'principal_reseller_v1')
            ->assertJsonPath('data.platformCommission.basisPoints', 2000)
            ->assertJsonPath('data.platformCommission.percent', 20)
            ->assertJsonPath('data.platformCommission.amountPaise', 2000)
            ->assertJsonPath('data.creatorShare.amountPaise', 8000)
            ->assertJsonPath('data.estimatedSellerEarningPaise', 8000)
            ->assertJsonPath('data.taxes.buyerGst.enabled', false)
            ->assertJsonPath('data.taxes.commissionGst.enabled', false)
            ->assertJsonPath('data.taxes.tds.enabled', false)
            ->assertJsonPath('data.taxes.gstTcs.enabled', false);
    }

    public function test_preview_uses_current_commission_and_validates_integer_paise(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
        ]);
        SiteSetting::forgetCache();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => 9999])
            ->assertOk()
            ->assertJsonPath('data.platformCommission.amountPaise', 2000)
            ->assertJsonPath('data.estimatedSellerEarningPaise', 7999);

        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => '99.99'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pricePaise');
    }

    public function test_pricing_preview_requires_authentication(): void
    {
        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => 10000])
            ->assertUnauthorized();
    }

    public function test_preview_keeps_buyer_gst_separate_from_creator_share_for_registered_seller(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
            'buyer_gst_enabled' => true,
            'buyer_gst_basis_points' => 1800,
            'commission_gst_enabled' => true,
            'commission_gst_basis_points' => 1800,
            'creator_gst_enabled' => true,
            'creator_gst_basis_points' => 1800,
        ]);
        SiteSetting::forgetCache();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $this->verifyGstCreator($seller);
        Sanctum::actingAs($seller);

        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => 10000])
            ->assertOk()
            ->assertJsonPath('data.itemPricePaise', 10000)
            ->assertJsonPath('data.buyerPayablePaise', 11800)
            ->assertJsonPath('data.platformCommission.amountPaise', 2000)
            ->assertJsonPath('data.sellerGrossPaise', 8000)
            ->assertJsonPath('data.taxes.buyerGst.amountPaise', 1800)
            ->assertJsonPath('data.taxes.creatorGst.amountPaise', 1440)
            ->assertJsonPath('data.taxes.creatorGst.invoiceTotalPaise', 9440)
            ->assertJsonPath('data.taxes.commissionGst.amountPaise', 0)
            ->assertJsonPath('data.sellerDeductionsPaise', 0)
            ->assertJsonPath('data.estimatedSellerEarningPaise', 8000)
            ->assertJsonPath('data.estimatedCreatorPayoutPaise', 9440);
    }

    public function test_preview_uses_the_same_principal_reseller_split_for_gst_and_non_gst_sellers(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
            'buyer_gst_enabled' => true,
            'buyer_gst_basis_points' => 1800,
            'commission_gst_enabled' => true,
            'commission_gst_basis_points' => 1800,
        ]);
        SiteSetting::forgetCache();

        $nonGstSeller = User::factory()->create(['gst_registered' => false]);
        Sanctum::actingAs($nonGstSeller);

        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => 10000])
            ->assertOk()
            ->assertJsonPath('data.buyerPayablePaise', 11800)
            ->assertJsonPath('data.platformCommission.basisPoints', 2000)
            ->assertJsonPath('data.platformCommission.amountPaise', 2000)
            ->assertJsonPath('data.taxes.buyerGst.amountPaise', 1800)
            ->assertJsonPath('data.taxes.commissionGst.amountPaise', 0)
            ->assertJsonPath('data.estimatedSellerEarningPaise', 8000);

        $gstSeller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $this->verifyGstCreator($gstSeller);
        Sanctum::actingAs($gstSeller);

        $this->postJson('/api/v1/seller/pricing-preview', ['pricePaise' => 10000])
            ->assertOk()
            ->assertJsonPath('data.buyerPayablePaise', 11800)
            ->assertJsonPath('data.platformCommission.basisPoints', 2000)
            ->assertJsonPath('data.platformCommission.amountPaise', 2000)
            ->assertJsonPath('data.taxes.commissionGst.amountPaise', 0)
            ->assertJsonPath('data.estimatedSellerEarningPaise', 8000)
            ->assertJsonPath('data.taxes.creatorGst.amountPaise', 1440)
            ->assertJsonPath('data.estimatedCreatorPayoutPaise', 9440);
    }

    public function test_admin_web_session_can_request_a_pricing_preview(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/seller/pricing-preview?pricePaise=10000')
            ->assertOk()
            ->assertJsonPath('data.itemPricePaise', 10000);
    }

    public function test_super_admin_can_preview_pricing_for_the_selected_registered_seller(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
            'buyer_gst_enabled' => true,
            'buyer_gst_basis_points' => 1800,
            'commission_gst_enabled' => true,
            'commission_gst_basis_points' => 1800,
        ]);
        SiteSetting::forgetCache();

        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $this->verifyGstCreator($seller);

        $this->actingAs($admin)
            ->getJson('/api/v1/seller/pricing-preview?pricePaise=10000&sellerId='.$seller->public_id)
            ->assertOk()
            ->assertJsonPath('data.buyerPayablePaise', 11800)
            ->assertJsonPath('data.taxes.buyerGst.amountPaise', 1800)
            ->assertJsonPath('data.taxes.commissionGst.amountPaise', 0)
            ->assertJsonPath('data.estimatedSellerEarningPaise', 8000)
            ->assertJsonPath('data.taxes.creatorGst.amountPaise', 1440);
    }

    public function test_seller_cannot_preview_pricing_for_another_seller(): void
    {
        $seller = User::factory()->create();
        $otherSeller = User::factory()->create();

        $this->actingAs($seller)
            ->getJson('/api/v1/seller/pricing-preview?pricePaise=10000&sellerId='.$otherSeller->public_id)
            ->assertForbidden();
    }

    private function verifyGstCreator(User $seller): SellerProfile
    {
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
            'gstin_verification_status' => 'verified',
            'kyc_status' => 'verified',
            'kyc_verified_at' => now(),
        ]);
        $profile->invoiceAuthorizations()->create([
            'status' => 'approved',
            'agreement_version' => 'creator-invoice-authorization-v1',
            'agreement_text_snapshot' => 'Approved creator invoice authorization.',
            'agreement_sha256' => hash('sha256', 'Approved creator invoice authorization.'),
            'accepted_at' => now(),
            'approved_at' => now(),
        ]);

        return $profile;
    }
}
