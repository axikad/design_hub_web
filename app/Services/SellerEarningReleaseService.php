<?php

namespace App\Services;

use App\Models\ReferralReward;
use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SellerEarningReleaseService
{
    public function __construct(
        private readonly SellerWithdrawalService $withdrawals,
        private readonly CreatorSettlementDocumentService $settlementDocuments,
    ) {}

    public function releaseEligible(string $environment, int $limit = 500): int
    {
        $earningIds = SaleEarning::query()
            ->where('payment_environment', $environment)
            ->where('status', 'pending')
            ->whereNotNull('available_at')
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $released = 0;

        foreach ($earningIds as $earningId) {
            if ($this->release((int) $earningId, $environment)) {
                $released++;
                $earning = SaleEarning::query()->find($earningId);
                $seller = $earning === null ? null : User::query()->find($earning->seller_id);
                if ($seller?->usesAutomaticSettlement()) {
                    $this->withdrawals->createAutomatic(
                        $seller,
                        $earning->public_id,
                    );
                }
            }
        }

        if ($environment === app(MarketplacePaymentSettings::class)->environment()) {
            User::query()
                ->where('seller_settlement_mode', 'automatic')
                ->whereHas('sellerLedgerEntries', fn ($query) => $query->where('payment_environment', $environment))
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->each(function (User $seller) use ($environment): void {
                    $lastLedgerId = SellerLedgerEntry::query()
                        ->where('seller_id', $seller->id)
                        ->where('payment_environment', $environment)
                        ->max('id');
                    $this->withdrawals->createAutomatic($seller, 'ledger-'.$lastLedgerId);
                });
        }

        return $released;
    }

    public function release(int $earningId, string $environment): bool
    {
        $released = DB::transaction(function () use ($earningId, $environment): bool {
            $earning = SaleEarning::query()
                ->whereKey($earningId)
                ->where('payment_environment', $environment)
                ->lockForUpdate()
                ->first();

            if (
                $earning === null
                || $earning->status !== 'pending'
                || $earning->available_at === null
                || $earning->available_at->isFuture()
            ) {
                return false;
            }

            $metadata = [
                'earning_id' => $earning->public_id,
                'item_type' => $earning->item_type,
                'item_public_id' => $earning->item_public_id,
                'released_at' => now()->toIso8601String(),
            ];

            $creatorGstPaise = (int) $earning->creator_gst_paise;
            $creatorEarningPaise = (int) $earning->seller_net_paise - $creatorGstPaise;

            SellerLedgerEntry::query()->firstOrCreate(
                ['idempotency_key' => 'sale_earning:'.$earning->public_id.':release:pending'],
                [
                    'seller_id' => $earning->seller_id,
                    'sale_earning_id' => $earning->id,
                    'entry_type' => 'earning_release_pending_debit',
                    'balance_bucket' => 'pending',
                    'amount_paise' => -$creatorEarningPaise,
                    'currency' => $earning->currency,
                    'payment_environment' => $earning->payment_environment,
                    'metadata' => [...$metadata, 'component' => 'creator_earning'],
                ],
            );

            SellerLedgerEntry::query()->firstOrCreate(
                ['idempotency_key' => 'sale_earning:'.$earning->public_id.':release:available'],
                [
                    'seller_id' => $earning->seller_id,
                    'sale_earning_id' => $earning->id,
                    'entry_type' => 'earning_release_available_credit',
                    'balance_bucket' => 'available',
                    'amount_paise' => $creatorEarningPaise,
                    'currency' => $earning->currency,
                    'payment_environment' => $earning->payment_environment,
                    'metadata' => [...$metadata, 'component' => 'creator_earning'],
                ],
            );

            if ($creatorGstPaise > 0) {
                SellerLedgerEntry::query()->firstOrCreate(
                    ['idempotency_key' => 'sale_earning:'.$earning->public_id.':creator_gst:release:pending'],
                    [
                        'seller_id' => $earning->seller_id,
                        'sale_earning_id' => $earning->id,
                        'entry_type' => 'creator_gst_release_pending_debit',
                        'balance_bucket' => 'pending',
                        'amount_paise' => -$creatorGstPaise,
                        'currency' => $earning->currency,
                        'payment_environment' => $earning->payment_environment,
                        'metadata' => [...$metadata, 'component' => 'creator_gst'],
                    ],
                );

                SellerLedgerEntry::query()->firstOrCreate(
                    ['idempotency_key' => 'sale_earning:'.$earning->public_id.':creator_gst:release:available'],
                    [
                        'seller_id' => $earning->seller_id,
                        'sale_earning_id' => $earning->id,
                        'entry_type' => 'creator_gst_release_available_credit',
                        'balance_bucket' => 'available',
                        'amount_paise' => $creatorGstPaise,
                        'currency' => $earning->currency,
                        'payment_environment' => $earning->payment_environment,
                        'metadata' => [...$metadata, 'component' => 'creator_gst'],
                    ],
                );
            }

            ReferralReward::query()
                ->where('sale_earning_id', $earning->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get()
                ->each(function (ReferralReward $reward) use ($earning): void {
                    $metadata = [
                        'referral_reward_id' => $reward->public_id,
                        'earning_id' => $earning->public_id,
                        'side' => $reward->side,
                        'released_at' => now()->toIso8601String(),
                    ];

                    SellerLedgerEntry::query()->firstOrCreate(
                        ['idempotency_key' => 'referral_reward:'.$reward->public_id.':release:pending'],
                        [
                            'seller_id' => $reward->referrer_id,
                            'sale_earning_id' => $earning->id,
                            'referral_reward_id' => $reward->id,
                            'entry_type' => 'referral_reward_pending_debit',
                            'balance_bucket' => 'pending',
                            'amount_paise' => -$reward->amount_paise,
                            'currency' => $reward->currency,
                            'payment_environment' => $reward->payment_environment,
                            'metadata' => $metadata,
                        ],
                    );

                    SellerLedgerEntry::query()->firstOrCreate(
                        ['idempotency_key' => 'referral_reward:'.$reward->public_id.':release:available'],
                        [
                            'seller_id' => $reward->referrer_id,
                            'sale_earning_id' => $earning->id,
                            'referral_reward_id' => $reward->id,
                            'entry_type' => 'referral_reward_available_credit',
                            'balance_bucket' => 'available',
                            'amount_paise' => $reward->amount_paise,
                            'currency' => $reward->currency,
                            'payment_environment' => $reward->payment_environment,
                            'metadata' => $metadata,
                        ],
                    );

                    $reward->update(['status' => 'available']);
                });

            $earning->update(['status' => 'available']);

            return true;
        });

        if ($released) {
            try {
                $earning = SaleEarning::query()->find($earningId);
                if ($earning !== null) {
                    $this->settlementDocuments->generateForEarning($earning);
                }
            } catch (\Throwable $exception) {
                Log::warning('Creator settlement document was not generated after earning release.', [
                    'sale_earning_id' => $earningId,
                    'exception' => $exception,
                ]);
            }
        }

        return $released;
    }
}
