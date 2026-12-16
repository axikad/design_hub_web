<?php

namespace App\Services;

use App\Models\ReferralReward;
use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ReferralRewardService
{
    public function __construct(private readonly MarketplacePaymentSettings $settings) {}

    public function createForSaleEarning(SaleEarning $earning, string $purchasePublicId): void
    {
        $snapshottedSides = data_get($earning->calculation_snapshot, 'principal_reseller.referrals.sides');
        $candidates = is_array($snapshottedSides)
            ? collect($snapshottedSides)->map(fn (array $side): array => [
                'side' => (string) $side['side'],
                'referredUser' => User::query()->find((int) $side['referredUserId']),
                'referrer' => User::query()->find((int) $side['referrerId']),
                'basisPoints' => (int) $side['basisPoints'],
                'amountPaise' => (int) $side['amountPaise'],
            ])->filter(fn (array $candidate): bool => $candidate['referredUser'] !== null
                && $candidate['referrer'] !== null
                && $candidate['basisPoints'] > 0
            )
            : $this->legacyCandidates($earning);

        if ($candidates->isEmpty()) {
            return;
        }

        if ($candidates->sum('basisPoints') > $earning->commission_basis_points) {
            Log::warning('Referral rewards exceed the platform commission; rewards were skipped.', [
                'sale_earning_id' => $earning->public_id,
                'commission_basis_points' => $earning->commission_basis_points,
                'referral_basis_points' => $candidates->sum('basisPoints'),
            ]);

            return;
        }

        foreach ($candidates as $candidate) {
            $amountPaise = (int) ($candidate['amountPaise']
                ?? round($earning->taxable_amount_paise * $candidate['basisPoints'] / 10000));
            if ($amountPaise <= 0) {
                continue;
            }

            $reward = ReferralReward::query()->firstOrCreate(
                [
                    'sale_earning_id' => $earning->id,
                    'side' => $candidate['side'],
                ],
                [
                    'referrer_id' => $candidate['referrer']->id,
                    'referred_user_id' => $candidate['referredUser']->id,
                    'basis_points' => $candidate['basisPoints'],
                    'amount_paise' => $amountPaise,
                    'currency' => $earning->currency,
                    'payment_environment' => $earning->payment_environment,
                    'status' => 'pending',
                    'available_at' => $earning->available_at,
                    'calculation_snapshot' => [
                        'side' => $candidate['side'],
                        'taxable_amount_paise' => $earning->taxable_amount_paise,
                        'basis_points' => $candidate['basisPoints'],
                        'amount_paise' => $amountPaise,
                        'sale_earning_id' => $earning->public_id,
                        'purchase_public_id' => $purchasePublicId,
                    ],
                ],
            );

            SellerLedgerEntry::query()->firstOrCreate(
                ['idempotency_key' => 'referral_reward:'.$reward->public_id.':pending'],
                [
                    'seller_id' => $reward->referrer_id,
                    'sale_earning_id' => $earning->id,
                    'referral_reward_id' => $reward->id,
                    'entry_type' => 'referral_reward_pending',
                    'balance_bucket' => 'pending',
                    'amount_paise' => $reward->amount_paise,
                    'currency' => $reward->currency,
                    'payment_environment' => $reward->payment_environment,
                    'metadata' => [
                        'side' => $reward->side,
                        'referred_user_id' => $candidate['referredUser']->public_id,
                        'purchase_public_id' => $purchasePublicId,
                    ],
                ],
            );
        }
    }

    private function legacyCandidates(SaleEarning $earning): Collection
    {
        if (! $this->settings->referralProgramEnabled()) {
            return collect();
        }

        $buyer = User::query()->with('referrer')->find($earning->buyer_id);
        $seller = User::query()->with('referrer')->find($earning->seller_id);

        return collect([
            [
                'side' => 'buyer',
                'referredUser' => $buyer,
                'referrer' => $buyer?->referrer,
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
        );
    }
}
