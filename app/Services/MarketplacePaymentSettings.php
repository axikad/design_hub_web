<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\User;
use RuntimeException;

class MarketplacePaymentSettings
{
    public function __construct(private readonly RazorpaySettings $razorpay) {}

    public function environment(): string
    {
        $environment = $this->razorpay->mode();

        if (! in_array($environment, ['test', 'live'], true)) {
            throw new RuntimeException('PAYMENT_MODE must be either test or live.');
        }

        return $environment;
    }

    public function isRealMoney(): bool
    {
        return $this->environment() === 'live';
    }

    public function razorpayCredentials(?string $mode = null): array
    {
        return $this->razorpay->credentials($mode ?? $this->environment());
    }

    public function assertRazorpayKeyMatchesEnvironment(?string $mode = null): void
    {
        $mode ??= $this->environment();
        $keyId = trim($this->razorpayCredentials($mode)['keyId']);
        if ($keyId === '') {
            throw new RuntimeException('Razorpay credentials are not configured for the active payment environment.');
        }
        $expectedPrefix = $mode === 'live' ? 'rzp_live_' : 'rzp_test_';
        if (! str_starts_with($keyId, $expectedPrefix)) {
            throw new RuntimeException("The active Razorpay key must start with {$expectedPrefix}.");
        }
    }

    public function commissionBasisPoints(?User $seller = null): int
    {
        return $this->tdhMarginBasisPoints();
    }

    public function creatorShareBasisPoints(): int
    {
        return 10000 - $this->tdhMarginBasisPoints();
    }

    public function tdhMarginBasisPoints(): int
    {
        return (int) (SiteSetting::current()->tdh_margin_basis_points ?? 2000);
    }

    public function buyerGstEnabled(): bool
    {
        return (bool) (SiteSetting::current()->buyer_gst_enabled ?? false);
    }

    public function buyerGstBasisPoints(): int
    {
        return (int) (SiteSetting::current()->buyer_gst_basis_points ?? 0);
    }

    public function creatorGstEnabled(): bool
    {
        return (bool) (SiteSetting::current()->creator_gst_enabled ?? true);
    }

    public function creatorGstBasisPoints(): int
    {
        return (int) (SiteSetting::current()->creator_gst_basis_points ?? 1800);
    }

    public function creatorSupplySac(): string
    {
        return (string) (SiteSetting::current()->creator_supply_sac ?? '997333');
    }

    public function tdhTaxStateCode(): string
    {
        return (string) (SiteSetting::current()->tdh_tax_state_code ?? '24');
    }

    public function commissionGstEnabled(): bool
    {
        return (bool) (SiteSetting::current()->commission_gst_enabled ?? false);
    }

    public function commissionGstBasisPoints(): int
    {
        return (int) (SiteSetting::current()->commission_gst_basis_points ?? 0);
    }

    public function earningHoldDays(): int
    {
        return (int) (SiteSetting::current()->earning_hold_days ?? 7);
    }

    public function minimumWithdrawalPaise(): int
    {
        return (int) (SiteSetting::current()->minimum_withdrawal_paise ?? 50000);
    }

    public function sellerPayoutsEnabled(): bool
    {
        return (bool) (SiteSetting::current()->seller_payouts_enabled ?? false);
    }

    public function referralProgramEnabled(): bool
    {
        return (bool) (SiteSetting::current()->referral_program_enabled ?? false);
    }

    public function buyerReferralBasisPoints(): int
    {
        return (int) (SiteSetting::current()->buyer_referral_basis_points ?? 250);
    }

    public function sellerReferralBasisPoints(): int
    {
        return (int) (SiteSetting::current()->seller_referral_basis_points ?? 250);
    }
}
