<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SaleEarning;
use App\Models\SettlementCycle;
use App\Models\SiteSetting;
use App\Services\BuyerBillingService;
use App\Services\MarketplacePaymentSettings;
use App\Services\RazorpaySettings;
use App\Services\SellerEarningReleaseService;
use App\Services\TestFinancialResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SellerPaymentSettingController extends Controller
{
    public function edit(Request $request, MarketplacePaymentSettings $paymentSettings): Response
    {
        $settings = SiteSetting::current();
        $timezone = (string) config('designhub.marketplace_timezone', 'Asia/Kolkata');
        $paymentEnvironment = $paymentSettings->environment();

        return Inertia::render('admin/settings/seller-payments', [
            'settings' => [
                'sellerPayoutsEnabled' => (bool) ($settings->seller_payouts_enabled ?? false),
                'creatorSharePercent' => $this->basisPointsToPercent((int) ($settings->creator_share_basis_points ?? 8000)),
                'tdhMarginPercent' => $this->basisPointsToPercent((int) ($settings->tdh_margin_basis_points ?? 2000)),
                'referralProgramEnabled' => (bool) ($settings->referral_program_enabled ?? false),
                'buyerReferralPercent' => $this->basisPointsToPercent((int) ($settings->buyer_referral_basis_points ?? 250)),
                'sellerReferralPercent' => $this->basisPointsToPercent((int) ($settings->seller_referral_basis_points ?? 250)),
                'earningHoldDays' => (int) ($settings->earning_hold_days ?? 7),
                'minimumWithdrawalRupees' => $this->paiseToRupees((int) ($settings->minimum_withdrawal_paise ?? 50000)),
                'buyerGstEnabled' => (bool) ($settings->buyer_gst_enabled ?? true),
                'buyerGstPercent' => $this->basisPointsToPercent((int) ($settings->buyer_gst_basis_points ?? 1800)),
                'creatorGstEnabled' => (bool) ($settings->creator_gst_enabled ?? true),
                'creatorGstPercent' => $this->basisPointsToPercent((int) ($settings->creator_gst_basis_points ?? 1800)),
                'creatorSupplySac' => (string) ($settings->creator_supply_sac ?? '997333'),
                'tdhLegalName' => (string) ($settings->tdh_legal_name ?? $settings->name ?? 'Textile Design Hub'),
                'tdhTradeName' => (string) ($settings->tdh_trade_name ?? $settings->name ?? 'Textile Design Hub'),
                'tdhGstin' => (string) ($settings->tdh_gstin ?? ''),
                'tdhTaxStateCode' => (string) ($settings->tdh_tax_state_code ?? '24'),
                'tdhTaxAddressLine1' => (string) ($settings->tdh_tax_address_line_1 ?? ''),
                'tdhTaxAddressLine2' => (string) ($settings->tdh_tax_address_line_2 ?? ''),
                'tdhTaxCity' => (string) ($settings->tdh_tax_city ?? ''),
                'tdhTaxPostalCode' => (string) ($settings->tdh_tax_postal_code ?? ''),
                'tdhSupplySac' => (string) ($settings->tdh_supply_sac ?? '997333'),
                'tdhInvoiceEmail' => (string) ($settings->tdh_invoice_email ?? ''),
                'tdhInvoiceWebsite' => (string) ($settings->tdh_invoice_website ?? ''),
                'tdhCin' => (string) ($settings->tdh_cin ?? ''),
                'tdhUdyamNumber' => (string) ($settings->tdh_udyam_number ?? ''),
                'tdhAuthorizedSignatory' => (string) ($settings->tdh_authorized_signatory ?? ''),
                'tdhInvoiceFooterNote' => (string) ($settings->tdh_invoice_footer_note ?? ''),
                'commissionGstEnabled' => (bool) ($settings->commission_gst_enabled ?? false),
                'commissionGstPercent' => $this->basisPointsToPercent((int) ($settings->commission_gst_basis_points ?? 0)),
                'settlementCycles' => SettlementCycle::query()
                    ->orderBy('sort_order')
                    ->orderBy('start_day')
                    ->get()
                    ->map(fn (SettlementCycle $cycle) => [
                        'startDay' => $cycle->start_day,
                        'endDay' => $cycle->end_day,
                        'settlementDay' => $cycle->settlement_day,
                    ])->values()->all(),
            ],
            'paymentEnvironment' => $paymentEnvironment,
            'razorpay' => $request->user()->isSuperAdmin() ? app(RazorpaySettings::class)->adminSummary() : null,
            'marketplaceTimezone' => $timezone,
            'serverTime' => now()->setTimezone($timezone)->toIso8601String(),
            'canResetTestTransactions' => $request->user()->isSuperAdmin() && $paymentEnvironment === 'test',
        ]);
    }

    public function update(Request $request, BuyerBillingService $billingService): RedirectResponse
    {
        $validated = $request->validate([
            'sellerPayoutsEnabled' => ['required', 'boolean'],
            'tdhMarginPercent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'referralProgramEnabled' => ['required', 'boolean'],
            'buyerReferralPercent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'sellerReferralPercent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'earningHoldDays' => ['required', 'integer', 'between:0,365'],
            'minimumWithdrawalRupees' => ['required', 'numeric', 'between:1,10000000', 'decimal:0,2'],
            'buyerGstEnabled' => ['required', 'boolean'],
            'buyerGstPercent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'creatorGstEnabled' => ['required', 'boolean'],
            'creatorGstPercent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'creatorSupplySac' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
            'tdhLegalName' => ['required', 'string', 'max:255'],
            'tdhTradeName' => ['nullable', 'string', 'max:255'],
            'tdhGstin' => ['required', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]Z[0-9A-Z]$/'],
            'tdhTaxStateCode' => ['required', 'string', 'regex:/^(0[1-9]|[1-3][0-9]|[4-8][0-9]|9[0-7])$/'],
            'tdhTaxAddressLine1' => ['required', 'string', 'max:255'],
            'tdhTaxAddressLine2' => ['nullable', 'string', 'max:255'],
            'tdhTaxCity' => ['required', 'string', 'max:120'],
            'tdhTaxPostalCode' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'tdhSupplySac' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
            'tdhInvoiceEmail' => ['nullable', 'email:rfc', 'max:255'],
            'tdhInvoiceWebsite' => ['nullable', 'url:http,https', 'max:255'],
            'tdhCin' => ['nullable', 'string', 'max:40'],
            'tdhUdyamNumber' => ['nullable', 'string', 'max:40'],
            'tdhAuthorizedSignatory' => ['nullable', 'string', 'max:255'],
            'tdhInvoiceFooterNote' => ['nullable', 'string', 'max:2000'],
            'commissionGstEnabled' => ['required', 'boolean'],
            'commissionGstPercent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'settlementCycles' => ['sometimes', 'array', 'max:31'],
            'settlementCycles.*.startDay' => ['required', 'integer', 'between:1,31'],
            'settlementCycles.*.endDay' => ['required', 'integer', 'between:1,31'],
            'settlementCycles.*.settlementDay' => ['required', 'integer', 'between:1,31'],
        ]);

        $tdhGstin = strtoupper((string) preg_replace('/\s+/', '', $validated['tdhGstin']));
        if (! $billingService->isValidGstin($tdhGstin)) {
            throw ValidationException::withMessages([
                'tdhGstin' => 'Enter a valid GSTIN with the correct checksum.',
            ]);
        }
        if (! str_starts_with($tdhGstin, $validated['tdhTaxStateCode'])) {
            throw ValidationException::withMessages([
                'tdhGstin' => 'GSTIN must begin with the selected two-digit TDH state code.',
            ]);
        }

        $tdhMarginBasisPoints = $this->percentToBasisPoints($validated['tdhMarginPercent']);
        $creatorShareBasisPoints = 10000 - $tdhMarginBasisPoints;

        $totalReferralPercent = (float) $validated['buyerReferralPercent'] + (float) $validated['sellerReferralPercent'];
        if ($validated['referralProgramEnabled'] && $totalReferralPercent > (float) $validated['tdhMarginPercent']) {
            throw ValidationException::withMessages([
                'buyerReferralPercent' => 'Buyer and seller referral rewards together cannot exceed the TDH margin.',
                'sellerReferralPercent' => 'Reduce the referral rewards or increase the TDH margin.',
            ]);
        }

        $submittedCycles = $validated['settlementCycles'] ?? SettlementCycle::query()
            ->orderBy('sort_order')->get()->map(fn (SettlementCycle $cycle) => [
                'startDay' => $cycle->start_day,
                'endDay' => $cycle->end_day,
                'settlementDay' => $cycle->settlement_day,
            ])->all();
        $cycles = collect($submittedCycles)->sortBy('startDay')->values();
        if ($cycles->isNotEmpty()) {
            $expectedStart = 1;
            foreach ($cycles as $index => $cycle) {
                if ($cycle['startDay'] !== $expectedStart || $cycle['endDay'] < $cycle['startDay']) {
                    throw ValidationException::withMessages([
                        "settlementCycles.{$index}.startDay" => 'Settlement cycles must cover days 1 through 31 continuously without gaps or overlaps.',
                    ]);
                }
                $expectedStart = $cycle['endDay'] + 1;
            }
            if ($expectedStart !== 32) {
                throw ValidationException::withMessages([
                    'settlementCycles' => 'Settlement cycles must cover every day from 1 through 31.',
                ]);
            }
        }

        DB::transaction(function () use ($validated, $cycles, $creatorShareBasisPoints, $tdhMarginBasisPoints, $tdhGstin): void {
            SiteSetting::current()->update([
                'seller_payouts_enabled' => $validated['sellerPayoutsEnabled'],
                'creator_share_basis_points' => $creatorShareBasisPoints,
                'tdh_margin_basis_points' => $tdhMarginBasisPoints,
                'platform_commission_basis_points' => $tdhMarginBasisPoints,
                'gst_seller_commission_basis_points' => $tdhMarginBasisPoints,
                'non_gst_seller_commission_basis_points' => $tdhMarginBasisPoints,
                'referral_program_enabled' => $validated['referralProgramEnabled'],
                'buyer_referral_basis_points' => $this->percentToBasisPoints($validated['buyerReferralPercent']),
                'seller_referral_basis_points' => $this->percentToBasisPoints($validated['sellerReferralPercent']),
                'earning_hold_days' => $validated['earningHoldDays'],
                'minimum_withdrawal_paise' => $this->rupeesToPaise($validated['minimumWithdrawalRupees']),
                'buyer_gst_enabled' => $validated['buyerGstEnabled'],
                'buyer_gst_basis_points' => $this->percentToBasisPoints($validated['buyerGstPercent']),
                'creator_gst_enabled' => $validated['creatorGstEnabled'],
                'creator_gst_basis_points' => $this->percentToBasisPoints($validated['creatorGstPercent']),
                'creator_supply_sac' => $validated['creatorSupplySac'],
                'tdh_legal_name' => $validated['tdhLegalName'],
                'tdh_trade_name' => $validated['tdhTradeName'] ?: null,
                'tdh_gstin' => $tdhGstin,
                'tdh_tax_state_code' => $validated['tdhTaxStateCode'],
                'tdh_tax_address_line_1' => $validated['tdhTaxAddressLine1'],
                'tdh_tax_address_line_2' => $validated['tdhTaxAddressLine2'] ?: null,
                'tdh_tax_city' => $validated['tdhTaxCity'],
                'tdh_tax_postal_code' => $validated['tdhTaxPostalCode'],
                'tdh_supply_sac' => $validated['tdhSupplySac'],
                'tdh_invoice_email' => $validated['tdhInvoiceEmail'] ?? null,
                'tdh_invoice_website' => $validated['tdhInvoiceWebsite'] ?? null,
                'tdh_cin' => $validated['tdhCin'] ?? null,
                'tdh_udyam_number' => $validated['tdhUdyamNumber'] ?? null,
                'tdh_authorized_signatory' => $validated['tdhAuthorizedSignatory'] ?? null,
                'tdh_invoice_footer_note' => $validated['tdhInvoiceFooterNote'] ?? null,
                'commission_gst_enabled' => $validated['commissionGstEnabled'],
                'commission_gst_basis_points' => $this->percentToBasisPoints($validated['commissionGstPercent']),
            ]);

            SettlementCycle::query()->delete();
            foreach ($cycles as $index => $cycle) {
                SettlementCycle::query()->create([
                    'start_day' => $cycle['startDay'],
                    'end_day' => $cycle['endDay'],
                    'settlement_day' => $cycle['settlementDay'],
                    'sort_order' => $index + 1,
                ]);
            }
        });
        SiteSetting::forgetCache();

        return redirect()
            ->route('admin.settings.seller-payments.edit')
            ->with('success', 'Seller payment settings saved. New values apply only to future transactions.');
    }

    public function processNow(
        Request $request,
        SaleEarning $earning,
        MarketplacePaymentSettings $paymentSettings,
        SellerEarningReleaseService $releaseService,
    ): RedirectResponse {
        $environment = $paymentSettings->environment();

        abort_if($environment !== 'test' || $earning->payment_environment !== 'test', 403, 'Process now is available only in test mode.');

        if ($earning->status !== 'pending') {
            return back()->with('warning', 'This earning is no longer waiting for settlement.');
        }

        $validated = $request->validate([
            'earningIds' => ['required', 'array', 'min:1', 'max:500'],
            'earningIds.*' => ['required', 'string', 'distinct'],
        ]);

        $result = $releaseService->releaseSettlementGroup($earning, 'test', true, $validated['earningIds']);

        if ($result['releasedCount'] === 0) {
            return back()->with('warning', 'No waiting earnings were found in this creator settlement cycle.');
        }

        $documentMessage = $result['documentStatus'] === 'issued'
            ? 'One settlement document was issued automatically.'
            : 'The settlement document needs attention in Creator settlement documents.';
        $message = "{$result['releasedCount']} test earning(s) in this creator cycle were released. {$documentMessage}";
        if ($result['withdrawalCreated']) {
            $message .= ' One combined automatic withdrawal request was created.';
        }

        return back()->with('success', $message);
    }

    public function processAllNow(
        Request $request,
        MarketplacePaymentSettings $paymentSettings,
        SellerEarningReleaseService $releaseService,
    ): RedirectResponse {
        abort_if($paymentSettings->environment() !== 'test', 403, 'Bulk settlement processing is available only in test mode.');

        $validated = $request->validate([
            'cycle' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $cycle = $validated['cycle'] ?? 'all';
        $summary = $releaseService->releaseAllTestSettlements($cycle, trim($validated['search'] ?? ''));
        if ($summary['releasedCount'] === 0) {
            return back()->with('warning', 'No pending test settlements matched the selected cycle and filters.');
        }

        $message = "Released {$summary['releasedCount']} earning(s) across {$summary['groupCount']} creator settlement group(s). Issued {$summary['issuedCount']} document(s)";
        if ($summary['withdrawalCount'] > 0) {
            $message .= " and created {$summary['withdrawalCount']} automatic withdrawal request(s)";
        }
        $message .= '.';
        if ($summary['failedCount'] > 0) {
            $message .= " {$summary['failedCount']} group(s) need attention in Creator settlement documents.";
        }

        return back()->with($summary['failedCount'] > 0 ? 'warning' : 'success', $message);
    }

    public function resetTestTransactions(
        Request $request,
        MarketplacePaymentSettings $paymentSettings,
        TestFinancialResetService $resetService,
    ): RedirectResponse {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a super administrator can reset test transactions.');
        abort_if($paymentSettings->environment() !== 'test', 403, 'Test transactions can only be reset in test payment mode.');

        $request->validate([
            'confirmation' => ['required', 'string', 'in:'.TestFinancialResetService::CONFIRMATION_PHRASE],
        ], [
            'confirmation.in' => 'Type the confirmation phrase exactly as shown.',
        ]);

        $counts = $resetService->reset();
        $removed = array_sum($counts);

        return redirect()
            ->route('admin.settings.seller-payments.edit')
            ->with('success', "Test financial data reset completed. {$removed} records were removed; users, designs, KYC and settings were kept.");
    }

    private function basisPointsToPercent(int $basisPoints): string
    {
        return number_format($basisPoints / 100, 2, '.', '');
    }

    private function percentToBasisPoints(int|float|string $percent): int
    {
        return (int) round(((float) $percent) * 100);
    }

    private function paiseToRupees(int $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }

    private function rupeesToPaise(int|float|string $rupees): int
    {
        return (int) round(((float) $rupees) * 100);
    }
}
