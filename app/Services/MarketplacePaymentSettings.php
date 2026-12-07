<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\User;
use RuntimeException;

class MarketplacePaymentSettings
{
    public function environment(): string
    {
        $environment = strtolower((string) config('designhub.payment_environment', 'test'));

        if (! in_array($environment, ['test', 'live'], true)) {
            throw new RuntimeException('PAYMENT_MODE must be either test or live.');
        }

        return $environment;
    }

    public function isRealMoney(): bool
    {
        return $this->environment() === 'live';
    }

    public function commissionBasisPoints(?User $seller = null): int
    {
        $settings = SiteSetting::current();

        if ($seller === null) {
            return (int) ($settings->platform_commission_basis_points ?? 2000);
        }

        return $seller->gst_registered
            ? (int) ($settings->gst_seller_commission_basis_points ?? $settings->platform_commission_basis_points ?? 2000)
            : (int) ($settings->non_gst_seller_commission_basis_points ?? $settings->platform_commission_basis_points ?? 1500);
    }

    public function buyerGstEnabled(): bool
    {
        return (bool) (SiteSetting::current()->buyer_gst_enabled ?? false);
    }

    public function buyerGstBasisPoints(): int
    {
        return (int) (SiteSetting::current()->buyer_gst_basis_points ?? 0);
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
