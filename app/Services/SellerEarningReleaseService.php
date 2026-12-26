<?php

namespace App\Services;

use App\Models\ReferralReward;
use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SellerEarningReleaseService
{
    public function __construct(
        private readonly SellerWithdrawalService $withdrawals,
        private readonly CreatorSettlementDocumentService $settlementDocuments,
        private readonly NotificationService $notifications,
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
        SaleEarning::query()
            ->whereKey($earningIds)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (SaleEarning $earning) => $this->settlementDocuments->groupKey($earning))
            ->each(function (Collection $earnings) use ($environment, &$released): void {
                $result = $this->releaseSettlementGroup($earnings->first(), $environment);
                $released += $result['releasedCount'];
            });

        if ($environment === app(MarketplacePaymentSettings::class)->environment()) {
            User::query()
                ->where('seller_settlement_mode', 'automatic')
                ->whereHas('sellerLedgerEntries', fn ($query) => $query->where('payment_environment', $environment))
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->each(function (User $seller) use ($environment): void {
                    $hasUnissuedCreatorEarning = SaleEarning::query()
                        ->where('seller_id', $seller->id)
                        ->where('payment_environment', $environment)
                        ->where('status', 'available')
                        ->whereDoesntHave('settlementDocumentItem.document', fn ($query) => $query->whereIn('status', ['issued', 'approved']))
                        ->exists();
                    if ($hasUnissuedCreatorEarning) {
                        return;
                    }

                    $lastLedgerId = SellerLedgerEntry::query()
                        ->where('seller_id', $seller->id)
                        ->where('payment_environment', $environment)
                        ->max('id');
                    $this->withdrawals->createAutomatic($seller, 'ledger-'.$lastLedgerId);
                });
        }

        return $released;
    }

    /** @return array{groupCount: int, releasedCount: int, issuedCount: int, withdrawalCount: int, failedCount: int} */
    public function releaseAllTestSettlements(string $cycle = 'all', string $search = ''): array
    {
        $query = SaleEarning::query()
            ->where('payment_environment', 'test')
            ->where('status', 'pending');

        if ($search !== '') {
            $query->where(function ($nested) use ($search): void {
                $nested->where('public_id', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%")
                    ->orWhereHas('seller', fn ($seller) => $seller->where('name', 'like', "%{$search}%"));
            });
        }

        if ($cycle === 'legacy') {
            $query->where(function ($legacy): void {
                $legacy->whereNull('calculation_snapshot->settlement->type')
                    ->orWhere('calculation_snapshot->settlement->type', '!=', 'monthly_cycle');
            });
        } elseif (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{1,2})$/', $cycle, $matches) === 1) {
            $query->where('calculation_snapshot->settlement->type', 'monthly_cycle')
                ->where('calculation_snapshot->settlement->start_day', (int) $matches[1])
                ->where('calculation_snapshot->settlement->end_day', (int) $matches[2])
                ->where('calculation_snapshot->settlement->settlement_day', (int) $matches[3]);
        }

        $groups = $query
            ->orderBy('id')
            ->get()
            ->groupBy(fn (SaleEarning $earning) => $this->settlementDocuments->groupKey($earning));

        $summary = [
            'groupCount' => 0,
            'releasedCount' => 0,
            'issuedCount' => 0,
            'withdrawalCount' => 0,
            'failedCount' => 0,
        ];

        foreach ($groups as $earnings) {
            try {
                $result = $this->releaseSettlementGroup($earnings->first(), 'test', true);
                if ($result['releasedCount'] === 0) {
                    continue;
                }

                $summary['groupCount']++;
                $summary['releasedCount'] += $result['releasedCount'];
                $summary['issuedCount'] += $result['documentStatus'] === 'issued' ? 1 : 0;
                $summary['withdrawalCount'] += $result['withdrawalCreated'] ? 1 : 0;
                $summary['failedCount'] += $result['documentStatus'] === 'issued' ? 0 : 1;
            } catch (\Throwable $exception) {
                $summary['failedCount']++;
                Log::error('Bulk test settlement group failed.', [
                    'group_key' => $earnings->isEmpty() ? null : $this->settlementDocuments->groupKey($earnings->first()),
                    'exception' => $exception,
                ]);
            }
        }

        return $summary;
    }

    /** @return array{releasedCount: int, documentStatus: string|null, withdrawalCreated: bool} */
    /** @param array<int, string>|null $selectedEarningIds */
    public function releaseSettlementGroup(
        SaleEarning $seed,
        string $environment,
        bool $bypassSchedule = false,
        ?array $selectedEarningIds = null,
    ): array {
        [$periodStart, $periodEnd] = $this->settlementDocuments->settlementPeriod($seed);
        $query = SaleEarning::query()
            ->where('seller_id', $seed->seller_id)
            ->where('payment_environment', $environment)
            ->where('creator_gst_registered', (bool) $seed->creator_gst_registered)
            ->where('status', 'pending')
            ->whereBetween('created_at', [$periodStart->copy()->utc(), $periodEnd->copy()->utc()]);

        if ($selectedEarningIds !== null) {
            $query->whereIn('public_id', $selectedEarningIds);
        }

        if (! $bypassSchedule) {
            $query->whereNotNull('available_at')->where('available_at', '<=', now());
        }

        $earnings = $query->orderBy('id')->get();
        if ($earnings->isEmpty()) {
            return ['releasedCount' => 0, 'documentStatus' => null, 'withdrawalCreated' => false];
        }

        if ($bypassSchedule) {
            SaleEarning::query()->whereKey($earnings->modelKeys())->update(['available_at' => now()]);
        }

        $released = 0;
        $releasedIds = [];
        foreach ($earnings as $earning) {
            if ($this->release($earning->id, $environment, false)) {
                $released++;
                $releasedIds[] = $earning->id;
            }
        }

        if ($released === 0) {
            return ['releasedCount' => 0, 'documentStatus' => null, 'withdrawalCreated' => false];
        }

        $releasedEarnings = SaleEarning::query()->whereKey($releasedIds)->orderBy('id')->get();
        $document = null;
        try {
            $document = $this->settlementDocuments->generateForEarnings($releasedEarnings);
        } catch (\Throwable $exception) {
            Log::error('Creator settlement document could not be generated for a released group.', [
                'earning_ids' => $releasedIds,
                'exception' => $exception,
            ]);

            return [
                'releasedCount' => $released,
                'documentStatus' => 'failed',
                'withdrawalCreated' => false,
            ];
        } finally {
            $this->notifyAvailable($seed, $releasedEarnings->sum('seller_net_paise'), $document?->public_id);
        }
        $withdrawalCreated = false;
        $seller = User::query()->find($seed->seller_id);
        if ($document->status === 'issued' && $seller?->usesAutomaticSettlement()) {
            $withdrawalCreated = $this->withdrawals->createAutomatic($seller, 'settlement-'.$document->public_id) !== null;
        }

        return [
            'releasedCount' => $released,
            'documentStatus' => $document->status,
            'withdrawalCreated' => $withdrawalCreated,
        ];
    }

    public function release(int $earningId, string $environment, bool $generateDocument = true): bool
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
                    $purchase = $earning->designPurchase ?? $earning->folderPurchase ?? $earning->catalogPurchase;
                    $this->notifications->afterCommit($reward->referrer, 'referral_earning', [
                        'userName' => $reward->referrer?->name,
                        'referredUserName' => $reward->referredUser?->name ?: 'a referred user',
                        'amount' => NotificationService::money($reward->amount_paise),
                        'orderId' => $purchase?->paymentOrder?->public_id,
                    ], ['rewardId' => $reward->public_id, 'paymentEnvironment' => $reward->payment_environment]);
                });

            $earning->update(['status' => 'available']);

            return true;
        });

        if ($released && $generateDocument) {
            $document = null;
            $earning = SaleEarning::query()->find($earningId);
            try {
                if ($earning !== null) {
                    $document = $this->settlementDocuments->generateForEarning($earning);
                }
            } catch (\Throwable $exception) {
                Log::warning('Creator settlement document was not generated after earning release.', [
                    'sale_earning_id' => $earningId,
                    'exception' => $exception,
                ]);
            }
            if ($earning !== null) {
                $this->notifyAvailable($earning, $earning->seller_net_paise, $document?->public_id);
            }
        }

        return $released;
    }

    private function notifyAvailable(SaleEarning $earning, int $amountPaise, ?string $settlementId): void
    {
        $this->notifications->afterCommit($earning->seller, 'earnings_available', [
            'userName' => $earning->seller?->name,
            'amount' => NotificationService::money($amountPaise),
            'settlementId' => $settlementId,
        ], ['settlementId' => $settlementId, 'paymentEnvironment' => $earning->payment_environment]);
    }
}
