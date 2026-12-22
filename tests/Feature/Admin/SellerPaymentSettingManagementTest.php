<?php

namespace Tests\Feature\Admin;

use App\Models\CreatorSettlementDocument;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use App\Models\SellerPayoutAccount;
use App\Models\SellerProfile;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerPaymentSettingManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_seller_payment_settings(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.seller-payments.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/seller-payments')
                ->where('paymentEnvironment', 'test')
                ->where('settings.creatorSharePercent', '80.00')
                ->where('settings.tdhMarginPercent', '20.00')
                ->where('settings.referralProgramEnabled', false)
                ->where('settings.buyerReferralPercent', '2.50')
                ->where('settings.sellerReferralPercent', '2.50')
                ->where('settings.earningHoldDays', 7)
                ->where('settings.minimumWithdrawalRupees', '500.00')
                ->where('settings.sellerPayoutsEnabled', false)
                ->where('canResetTestTransactions', true));
    }

    public function test_super_admin_can_update_seller_payment_settings_in_integer_units(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.seller-payments.update'), $this->validPayload([
                'sellerPayoutsEnabled' => true,
                'creatorSharePercent' => '75.50',
                'tdhMarginPercent' => '24.50',
                'earningHoldDays' => 10,
                'minimumWithdrawalRupees' => '750.25',
                'referralProgramEnabled' => true,
                'buyerReferralPercent' => '1.25',
                'sellerReferralPercent' => '2.75',
                'creatorGstPercent' => '18.00',
                'creatorSupplySac' => '997333',
            ]))
            ->assertRedirect(route('admin.settings.seller-payments.edit'))
            ->assertSessionHas('success');

        $settings = SiteSetting::query()->firstOrFail()->fresh();

        $this->assertTrue($settings->seller_payouts_enabled);
        $this->assertSame(7550, $settings->creator_share_basis_points);
        $this->assertSame(2450, $settings->tdh_margin_basis_points);
        $this->assertSame(2450, $settings->platform_commission_basis_points);
        $this->assertSame(2450, $settings->gst_seller_commission_basis_points);
        $this->assertSame(2450, $settings->non_gst_seller_commission_basis_points);
        $this->assertSame(10, $settings->earning_hold_days);
        $this->assertSame(75025, $settings->minimum_withdrawal_paise);
        $this->assertTrue($settings->referral_program_enabled);
        $this->assertSame(125, $settings->buyer_referral_basis_points);
        $this->assertSame(275, $settings->seller_referral_basis_points);
        $this->assertSame(0, $settings->buyer_gst_basis_points);
        $this->assertTrue($settings->creator_gst_enabled);
        $this->assertSame(1800, $settings->creator_gst_basis_points);
        $this->assertSame('997333', $settings->creator_supply_sac);
        $this->assertSame('Textile Design Hub Private Limited', $settings->tdh_legal_name);
        $this->assertSame('24AAAAA0000A1Z8', $settings->tdh_gstin);
        $this->assertSame('997333', $settings->tdh_supply_sac);
        $this->assertSame('accounts@designshub.org', $settings->tdh_invoice_email);
        $this->assertSame('Dhaval G', $settings->tdh_authorized_signatory);
    }

    public function test_read_only_finance_admin_cannot_update_settings(): void
    {
        $role = Role::query()->create(['name' => 'Finance Viewer', 'slug' => 'finance_viewer']);
        $role->permissions()->attach(Permission::query()
            ->whereIn('slug', ['dashboard.read', 'seller_payments.read'])
            ->pluck('id'));
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->actingAs($user)
            ->get(route('admin.settings.seller-payments.edit'))
            ->assertOk();

        $this->actingAs($user)
            ->put(route('admin.settings.seller-payments.update'), $this->validPayload())
            ->assertForbidden();
    }

    public function test_admin_without_finance_permission_cannot_view_settings(): void
    {
        $role = Role::query()->create(['name' => 'Catalog Admin', 'slug' => 'catalog_admin']);
        $role->permissions()->attach(Permission::query()->where('slug', 'dashboard.read')->value('id'));
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->actingAs($user)
            ->get(route('admin.settings.seller-payments.edit'))
            ->assertForbidden();
    }

    public function test_payment_setting_validation_rejects_invalid_financial_values(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.seller-payments.edit'))
            ->put(route('admin.settings.seller-payments.update'), $this->validPayload([
                'tdhMarginPercent' => '-1',
                'earningHoldDays' => -1,
                'minimumWithdrawalRupees' => '0',
            ]))
            ->assertRedirect(route('admin.settings.seller-payments.edit'))
            ->assertSessionHasErrors([
                'tdhMarginPercent',
                'earningHoldDays',
                'minimumWithdrawalRupees',
            ]);
    }

    public function test_settlement_cycles_must_cover_the_month_without_gaps(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->put(route('admin.settings.seller-payments.update'), $this->validPayload([
            'settlementCycles' => [
                ['startDay' => 1, 'endDay' => 4, 'settlementDay' => 6],
                ['startDay' => 6, 'endDay' => 31, 'settlementDay' => 3],
            ],
        ]))->assertSessionHasErrors('settlementCycles.1.startDay');

        $this->actingAs($admin)->put(route('admin.settings.seller-payments.update'), $this->validPayload([
            'settlementCycles' => [
                ['startDay' => 1, 'endDay' => 4, 'settlementDay' => 6],
                ['startDay' => 5, 'endDay' => 31, 'settlementDay' => 3],
            ],
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settlement_cycles', ['start_day' => 1, 'end_day' => 4, 'settlement_day' => 6]);
        $this->assertDatabaseHas('settlement_cycles', ['start_day' => 5, 'end_day' => 31, 'settlement_day' => 3]);
    }

    public function test_creator_share_is_derived_from_the_tdh_margin(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.seller-payments.update'), $this->validPayload([
                'tdhMarginPercent' => '15.00',
            ]))
            ->assertSessionHasNoErrors();

        $settings = SiteSetting::current()->fresh();

        $this->assertSame(8500, $settings->creator_share_basis_points);
        $this->assertSame(1500, $settings->tdh_margin_basis_points);
    }

    public function test_referral_rewards_cannot_exceed_the_tdh_margin(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.seller-payments.update'), $this->validPayload([
                'referralProgramEnabled' => true,
                'creatorSharePercent' => '90.00',
                'tdhMarginPercent' => '10.00',
                'buyerReferralPercent' => '6.00',
                'sellerReferralPercent' => '5.00',
            ]))
            ->assertSessionHasErrors(['buyerReferralPercent', 'sellerReferralPercent']);
    }

    public function test_admin_can_review_the_cycle_and_scheduled_time_for_each_earning(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create(['name' => 'Cycle Seller', 'seller_settlement_mode' => 'manual']);
        $earning = $this->createPendingEarning($seller);
        $earning->update(['calculation_snapshot' => ['settlement' => [
            'type' => 'monthly_cycle', 'start_day' => 5, 'end_day' => 10, 'settlement_day' => 12, 'timezone' => 'Asia/Kolkata',
        ]]]);

        $this->actingAs($admin)
            ->get(route('admin.settlement-earnings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settlement-earnings/index')
                ->where('marketplaceTimezone', 'Asia/Kolkata')
                ->where('earnings.data.0.id', $earning->public_id)
                ->where('earnings.data.0.seller.name', 'Cycle Seller')
                ->where('earnings.data.0.seller.settlementMode', 'manual')
                ->where('earnings.data.0.cycle.type', 'monthly_cycle')
                ->where('earnings.data.0.cycle.startDay', 5)
                ->where('earnings.data.0.cycle.endDay', 10)
                ->where('earnings.data.0.cycle.settlementDay', 12)
                ->where('earnings.data.0.canProcessNow', true));
    }

    public function test_admin_can_filter_settlement_earnings_by_applied_cycle(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $matching = $this->createPendingEarning($seller);
        $matching->update(['calculation_snapshot' => ['settlement' => [
            'type' => 'monthly_cycle', 'start_day' => 5, 'end_day' => 10, 'settlement_day' => 12, 'timezone' => 'Asia/Kolkata',
        ]]]);
        $legacy = $this->createPendingEarning($seller);
        $legacy->update(['calculation_snapshot' => ['settlement' => ['type' => 'legacy_hold', 'earning_hold_days' => 7]]]);

        $this->actingAs($admin)
            ->get(route('admin.settlement-earnings.index', ['cycle' => '5-10-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.cycle', '5-10-12')
                ->has('earnings.data', 1)
                ->where('earnings.data.0.id', $matching->public_id));

        $this->actingAs($admin)
            ->get(route('admin.settlement-earnings.index', ['cycle' => 'legacy']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.cycle', 'legacy')
                ->has('earnings.data', 1)
                ->where('earnings.data.0.id', $legacy->public_id));
    }

    public function test_super_admin_can_process_an_automatic_test_settlement_now(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create(['seller_settlement_mode' => 'automatic']);
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'kyc_status' => 'verified',
            'kyc_verified_at' => now(),
        ]);
        SellerPayoutAccount::query()->create([
            'seller_profile_id' => $profile->id,
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);
        $earning = $this->createPendingEarning($seller);
        $secondEarning = $this->createPendingEarning($seller);
        SiteSetting::current()->update(['seller_payouts_enabled' => true]);
        SiteSetting::forgetCache();

        $this->actingAs($admin)
            ->from(route('admin.settings.seller-payments.edit'))
            ->post(route('admin.settings.seller-payments.earnings.process-now', $earning->public_id), [
                'earningIds' => [$earning->public_id, $secondEarning->public_id],
            ])
            ->assertRedirect(route('admin.settings.seller-payments.edit'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('sale_earnings', ['id' => $earning->id, 'status' => 'available']);
        $this->assertDatabaseHas('sale_earnings', ['id' => $secondEarning->id, 'status' => 'available']);
        $this->assertDatabaseHas('withdrawals', [
            'seller_id' => $seller->id,
            'amount_paise' => 15000,
            'request_source' => 'automatic',
            'payout_mode' => 'simulated',
            'status' => 'requested',
        ]);
        $this->assertSame(0, (int) SellerLedgerEntry::query()->where('seller_id', $seller->id)->where('balance_bucket', 'available')->sum('amount_paise'));
        $this->assertSame(15000, (int) SellerLedgerEntry::query()->where('seller_id', $seller->id)->where('balance_bucket', 'reserved')->sum('amount_paise'));
        $this->assertSame(0, (int) SellerLedgerEntry::query()->where('seller_id', $seller->id)->where('balance_bucket', 'paid')->sum('amount_paise'));
        $this->assertDatabaseCount('creator_settlement_documents', 1);
        $this->assertDatabaseCount('creator_settlement_document_items', 2);
    }

    public function test_process_now_is_never_available_in_live_mode(): void
    {
        config()->set('designhub.payment_environment', 'live');
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create(['seller_settlement_mode' => 'automatic']);
        $earning = $this->createPendingEarning($seller, 'live');

        $this->actingAs($admin)
            ->post(route('admin.settings.seller-payments.earnings.process-now', $earning->public_id), [
                'earningIds' => [$earning->public_id],
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('sale_earnings', ['id' => $earning->id, 'status' => 'pending']);
        $this->assertDatabaseCount('withdrawals', 0);
    }

    public function test_super_admin_can_bulk_process_all_pending_test_settlements(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $firstSeller = User::factory()->create(['seller_settlement_mode' => 'manual']);
        $secondSeller = User::factory()->create(['seller_settlement_mode' => 'manual']);
        SellerProfile::query()->create(['user_id' => $firstSeller->id, 'kyc_status' => 'verified', 'gst_registered' => false]);
        SellerProfile::query()->create(['user_id' => $secondSeller->id, 'kyc_status' => 'verified', 'gst_registered' => false]);
        $first = $this->createPendingEarning($firstSeller);
        $second = $this->createPendingEarning($secondSeller);

        $this->actingAs($admin)
            ->post(route('admin.settings.seller-payments.earnings.process-all-now'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('sale_earnings', ['id' => $first->id, 'status' => 'available']);
        $this->assertDatabaseHas('sale_earnings', ['id' => $second->id, 'status' => 'available']);
        $this->assertDatabaseCount('creator_settlement_documents', 2);
        $this->assertDatabaseCount('creator_settlement_document_items', 2);
    }

    public function test_bulk_processing_respects_the_selected_cycle(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create(['seller_settlement_mode' => 'manual']);
        SellerProfile::query()->create(['user_id' => $seller->id, 'kyc_status' => 'verified', 'gst_registered' => false]);
        $first = $this->createPendingEarning($seller);
        $second = $this->createPendingEarning($seller);
        $timezone = config('designhub.marketplace_timezone', 'Asia/Kolkata');

        $first->timestamps = false;
        $first->created_at = now($timezone)->day(5)->setTime(12, 0)->utc();
        $first->calculation_snapshot = ['settlement' => ['type' => 'monthly_cycle', 'start_day' => 5, 'end_day' => 10, 'settlement_day' => 12]];
        $first->saveQuietly();

        $second->timestamps = false;
        $second->created_at = now($timezone)->day(15)->setTime(12, 0)->utc();
        $second->calculation_snapshot = ['settlement' => ['type' => 'monthly_cycle', 'start_day' => 11, 'end_day' => 20, 'settlement_day' => 22]];
        $second->saveQuietly();

        $this->actingAs($admin)
            ->post(route('admin.settings.seller-payments.earnings.process-all-now'), ['cycle' => '5-10-12'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('sale_earnings', ['id' => $first->id, 'status' => 'available']);
        $this->assertDatabaseHas('sale_earnings', ['id' => $second->id, 'status' => 'pending']);
        $this->assertDatabaseCount('creator_settlement_documents', 1);
    }

    public function test_super_admin_can_reset_only_test_financial_records_with_exact_confirmation(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $seller = User::factory()->create();
        $testEarning = $this->createPendingEarning($seller, 'test');
        $liveEarning = $this->createPendingEarning($seller, 'live');
        $pdfPath = 'creator-settlements/2026-27/reset-test.pdf';
        Storage::disk('local')->put($pdfPath, 'test settlement PDF');
        $settlementDocument = CreatorSettlementDocument::query()->create([
            'seller_id' => $seller->id,
            'document_type' => 'creator_settlement_statement',
            'document_number' => 'TDH/RESET/2026-27/000001',
            'financial_year' => '2026-27',
            'period_start' => now()->startOfMonth(),
            'period_end' => now()->endOfMonth(),
            'currency' => 'INR',
            'payment_environment' => 'test',
            'issuer_snapshot_encrypted' => ['name' => $seller->name],
            'recipient_snapshot_encrypted' => ['name' => 'Textile Design Hub'],
            'tax_snapshot' => [],
            'subtotal_paise' => 7500,
            'total_paise' => 7500,
            'status' => 'pending_review',
            'pdf_disk' => 'local',
            'pdf_path' => $pdfPath,
            'pdf_sha256' => hash('sha256', 'test settlement PDF'),
            'generated_at' => now(),
        ]);
        $settlementDocument->items()->create([
            'sale_earning_id' => $testEarning->id,
            'item_type' => 'design',
            'item_public_id' => $testEarning->item_public_id,
            'item_name' => $testEarning->item_name,
            'supply_paise' => 7500,
            'total_paise' => 7500,
            'earning_snapshot' => [],
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.seller-payments.test-transactions.destroy'), [
                'confirmation' => 'RESET TEST TRANSACTIONS',
            ])
            ->assertRedirect(route('admin.settings.seller-payments.edit'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sale_earnings', ['id' => $testEarning->id]);
        $this->assertDatabaseMissing('creator_settlement_documents', ['id' => $settlementDocument->id]);
        $this->assertDatabaseMissing('creator_settlement_document_items', ['sale_earning_id' => $testEarning->id]);
        Storage::disk('local')->assertMissing($pdfPath);
        $this->assertDatabaseMissing('seller_ledger_entries', ['sale_earning_id' => $testEarning->id]);
        $this->assertDatabaseHas('sale_earnings', ['id' => $liveEarning->id, 'payment_environment' => 'live']);
        $this->assertDatabaseHas('seller_ledger_entries', ['sale_earning_id' => $liveEarning->id, 'payment_environment' => 'live']);
        $this->assertDatabaseHas('users', ['id' => $seller->id]);
    }

    public function test_test_financial_reset_requires_exact_confirmation(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $earning = $this->createPendingEarning(User::factory()->create(), 'test');

        $this->actingAs($admin)
            ->delete(route('admin.settings.seller-payments.test-transactions.destroy'), [
                'confirmation' => 'reset',
            ])
            ->assertSessionHasErrors('confirmation');

        $this->assertDatabaseHas('sale_earnings', ['id' => $earning->id]);
    }

    public function test_test_financial_reset_is_forbidden_in_live_mode(): void
    {
        config()->set('designhub.payment_environment', 'live');
        $admin = User::factory()->superAdmin()->create();
        $earning = $this->createPendingEarning(User::factory()->create(), 'test');

        $this->actingAs($admin)
            ->delete(route('admin.settings.seller-payments.test-transactions.destroy'), [
                'confirmation' => 'RESET TEST TRANSACTIONS',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('sale_earnings', ['id' => $earning->id]);
    }

    private function createPendingEarning(User $seller, string $environment = 'test'): SaleEarning
    {
        $buyer = User::factory()->create();
        $saleDay = now(config('designhub.marketplace_timezone', 'Asia/Kolkata'))->day;
        $earning = SaleEarning::query()->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'item_type' => 'design',
            'item_id' => 1001,
            'item_public_id' => 'design_cycle_admin_test',
            'item_name' => 'Cycle Admin Test',
            'currency' => 'INR',
            'payment_environment' => $environment,
            'taxable_amount_paise' => 10000,
            'buyer_gst_paise' => 0,
            'buyer_paid_paise' => 10000,
            'commission_basis_points' => 2500,
            'commission_paise' => 2500,
            'seller_gross_paise' => 7500,
            'creator_supply_paise' => 7500,
            'creator_gst_registered' => false,
            'creator_gst_paise' => 0,
            'commission_gst_paise' => 0,
            'tds_paise' => 0,
            'gst_tcs_paise' => 0,
            'provider_fee_paise' => 0,
            'refund_paise' => 0,
            'seller_net_paise' => 7500,
            'status' => 'pending',
            'available_at' => now()->addWeek(),
            'calculation_snapshot' => [
                'settlement' => [
                    'type' => 'monthly_cycle',
                    'start_day' => $saleDay,
                    'end_day' => $saleDay,
                    'settlement_day' => min($saleDay + 1, now()->daysInMonth),
                    'timezone' => 'Asia/Kolkata',
                ],
            ],
        ]);

        SellerLedgerEntry::query()->create([
            'seller_id' => $seller->id,
            'sale_earning_id' => $earning->id,
            'entry_type' => 'sale_earning_pending',
            'balance_bucket' => 'pending',
            'amount_paise' => 7500,
            'currency' => 'INR',
            'payment_environment' => $environment,
            'idempotency_key' => 'admin-cycle-test-'.$earning->public_id,
        ]);

        return $earning;
    }

    /** @param array<string, mixed> $overrides */
    private function validPayload(array $overrides = []): array
    {
        return [
            'sellerPayoutsEnabled' => false,
            'creatorSharePercent' => '80.00',
            'tdhMarginPercent' => '20.00',
            'referralProgramEnabled' => false,
            'buyerReferralPercent' => '2.50',
            'sellerReferralPercent' => '2.50',
            'earningHoldDays' => 7,
            'minimumWithdrawalRupees' => '500.00',
            'buyerGstEnabled' => false,
            'buyerGstPercent' => '0.00',
            'creatorGstEnabled' => true,
            'creatorGstPercent' => '18.00',
            'creatorSupplySac' => '997333',
            'tdhLegalName' => 'Textile Design Hub Private Limited',
            'tdhTradeName' => 'Textile Design Hub',
            'tdhGstin' => '24AAAAA0000A1Z8',
            'tdhTaxStateCode' => '24',
            'tdhTaxAddressLine1' => '100 Textile Market',
            'tdhTaxAddressLine2' => '',
            'tdhTaxCity' => 'Surat',
            'tdhTaxPostalCode' => '395010',
            'tdhSupplySac' => '997333',
            'tdhInvoiceEmail' => 'accounts@designshub.org',
            'tdhInvoiceWebsite' => 'https://designshub.org',
            'tdhCin' => 'U12345GJ2026PTC123456',
            'tdhUdyamNumber' => 'UDYAM-GJ-00-1234567',
            'tdhAuthorizedSignatory' => 'Dhaval G',
            'tdhInvoiceFooterNote' => 'Thank you for purchasing from Textile Design Hub.',
            'commissionGstEnabled' => false,
            'commissionGstPercent' => '0.00',
            ...$overrides,
        ];
    }
}
