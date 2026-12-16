<?php

namespace App\Services;

use App\Models\User;
use App\Support\IndiaGstState;
use InvalidArgumentException;

class PrincipalResellerPricingService
{
    public const MODEL = 'principal_reseller';

    public const VERSION = 'principal_reseller_v1';

    public function __construct(
        private readonly MarketplacePaymentSettings $settings,
    ) {}

    /** @return array<string, int|string> */
    public function calculate(int $marketplacePricePaise): array
    {
        if ($marketplacePricePaise < 0) {
            throw new InvalidArgumentException('Marketplace price cannot be negative.');
        }

        $tdhMarginBasisPoints = $this->settings->tdhMarginBasisPoints();
        $creatorShareBasisPoints = 10000 - $tdhMarginBasisPoints;
        $tdhMarginPaise = $this->percentage($marketplacePricePaise, $tdhMarginBasisPoints);
        $creatorSharePaise = $marketplacePricePaise - $tdhMarginPaise;

        return [
            'pricingModel' => self::MODEL,
            'pricingModelVersion' => self::VERSION,
            'currency' => 'INR',
            'marketplacePricePaise' => $marketplacePricePaise,
            'creatorShareBasisPoints' => $creatorShareBasisPoints,
            'creatorSharePaise' => $creatorSharePaise,
            'tdhMarginBasisPoints' => $tdhMarginBasisPoints,
            'tdhMarginPaise' => $tdhMarginPaise,
        ];
    }

    /**
     * @param  array<string, mixed>  $checkoutPricing
     * @return array<string, mixed>
     */
    public function snapshot(
        int $marketplacePricePaise,
        array $checkoutPricing,
        User $buyer,
        ?User $seller,
    ): array {
        $split = $this->calculate($marketplacePricePaise);
        $referralSides = $this->referralSides($marketplacePricePaise, $buyer, $seller);
        $referralTotalPaise = (int) collect($referralSides)->sum('amountPaise');
        $creatorTax = $this->creatorTax((int) $split['creatorSharePaise'], $seller);

        if ($referralTotalPaise > (int) $split['tdhMarginPaise']) {
            throw new InvalidArgumentException('Referral rewards cannot exceed the TDH margin.');
        }

        return [
            ...$split,
            'buyerGstPaise' => (int) ($checkoutPricing['taxes']['totalPaise'] ?? 0),
            'buyerPayablePaise' => (int) ($checkoutPricing['totalPayablePaise'] ?? $marketplacePricePaise),
            'buyerTax' => $checkoutPricing['taxes'] ?? null,
            'creatorTax' => $creatorTax,
            'referrals' => [
                'enabled' => $this->settings->referralProgramEnabled(),
                'sides' => $referralSides,
                'totalBasisPoints' => (int) collect($referralSides)->sum('basisPoints'),
                'totalPaise' => $referralTotalPaise,
            ],
            'tdhNetMarginPaise' => (int) $split['tdhMarginPaise'] - $referralTotalPaise,
        ];
    }

    /** @return array<string, int|string|bool|null> */
    public function creatorTax(int $creatorSupplyPaise, ?User $seller): array
    {
        $seller?->loadMissing('sellerProfile.currentInvoiceAuthorization');
        $profile = $seller?->sellerProfile;
        $authorization = $profile?->currentInvoiceAuthorization;
        $creatorStateCode = $profile?->tax_state_code;
        $tdhStateCode = $this->settings->tdhTaxStateCode();
        $registered = $profile?->gst_registered === true
            && $profile->kyc_status === 'verified'
            && $profile->gstin_verification_status === 'verified'
            && filled($profile->gstin);
        $applies = $this->settings->creatorGstEnabled()
            && $registered
            && $authorization?->status === 'approved'
            && $authorization?->accepted_at !== null
            && $authorization?->revoked_at === null
            && in_array($creatorStateCode, IndiaGstState::codes(), true)
            && in_array($tdhStateCode, IndiaGstState::codes(), true);
        $basisPoints = $applies ? $this->settings->creatorGstBasisPoints() : 0;
        $gstPaise = $applies ? $this->percentage($creatorSupplyPaise, $basisPoints) : 0;
        $sameState = $applies && $creatorStateCode === $tdhStateCode;
        $cgstPaise = $sameState ? intdiv($gstPaise, 2) : 0;
        $sgstPaise = $sameState ? $gstPaise - $cgstPaise : 0;
        $igstPaise = $applies && ! $sameState ? $gstPaise : 0;

        return [
            'registered' => $registered,
            'applies' => $applies,
            'basisPoints' => $basisPoints,
            'percent' => $basisPoints / 100,
            'sac' => $this->settings->creatorSupplySac(),
            'taxableValuePaise' => $creatorSupplyPaise,
            'amountPaise' => $gstPaise,
            'cgstPaise' => $cgstPaise,
            'sgstPaise' => $sgstPaise,
            'igstPaise' => $igstPaise,
            'invoiceTotalPaise' => $creatorSupplyPaise + $gstPaise,
            'supplyType' => $applies ? ($sameState ? 'intra_state' : 'inter_state') : 'none',
            'creatorStateCode' => $creatorStateCode,
            'tdhStateCode' => $tdhStateCode,
            'gstinLastFour' => $registered ? substr((string) $profile?->gstin, -4) : null,
            'authorizationId' => $applies ? $authorization?->public_id : null,
        ];
    }

    /** @return array<int, array<string, int|string>> */
    private function referralSides(int $marketplacePricePaise, User $buyer, ?User $seller): array
    {
        if (! $this->settings->referralProgramEnabled()) {
            return [];
        }

        $buyer->loadMissing('referrer');
        $seller?->loadMissing('referrer');

        return collect([
            [
                'side' => 'buyer',
                'referredUser' => $buyer,
                'referrer' => $buyer->referrer,
                'basisPoints' => $this->settings->buyerReferralBasisPoints(),
            ],
            [
                'side' => 'seller',
                'referredUser' => $seller,
                'referrer' => $seller?->referrer,
                'basisPoints' => $this->settings->sellerReferralBasisPoints(),
            ],
        ])->filter(fn (array $candidate): bool => $candidate['referredUser'] !== null
            && $candidate['referrer'] !== null
            && $candidate['referrer']->status === 'active'
            && $candidate['basisPoints'] > 0
        )->map(fn (array $candidate): array => [
            'side' => $candidate['side'],
            'referredUserId' => (int) $candidate['referredUser']->id,
            'referrerId' => (int) $candidate['referrer']->id,
            'basisPoints' => (int) $candidate['basisPoints'],
            'amountPaise' => $this->percentage($marketplacePricePaise, (int) $candidate['basisPoints']),
        ])->values()->all();
    }

    private function percentage(int $amountPaise, int $basisPoints): int
    {
        if ($basisPoints < 0 || $basisPoints > 10000) {
            throw new InvalidArgumentException('TDH margin must be between 0 and 10000 basis points.');
        }

        return intdiv(($amountPaise * $basisPoints) + 5000, 10000);
    }
}
