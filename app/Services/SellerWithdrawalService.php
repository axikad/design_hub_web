<?php

namespace App\Services;

use App\Models\CreatorSettlementDocument;
use App\Models\SellerLedgerEntry;
use App\Models\User;
use App\Models\Withdrawal;
use App\Models\WithdrawalStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellerWithdrawalService
{
    public function __construct(
        private readonly MarketplacePaymentSettings $settings,
        private readonly SellerKycService $kyc,
        private readonly NotificationService $notifications,
    ) {}

    /** @return array{withdrawal: Withdrawal, created: bool} */
    public function create(User $seller, int $amountPaise, string $idempotencyKey): array
    {
        $this->kyc->ensureCanWithdraw($seller->loadMissing('sellerProfile.payoutAccount'));

        return DB::transaction(function () use ($seller, $amountPaise, $idempotencyKey) {
            User::query()->whereKey($seller->id)->lockForUpdate()->firstOrFail();

            $environment = $this->settings->environment();
            $existing = Withdrawal::query()
                ->where('seller_id', $seller->id)
                ->where('payment_environment', $environment)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if ($existing->amount_paise !== $amountPaise) {
                    throw ValidationException::withMessages([
                        'idempotencyKey' => ['This idempotency key was already used with a different amount.'],
                    ]);
                }

                return ['withdrawal' => $existing, 'created' => false];
            }

            if ($seller->usesAutomaticSettlement()) {
                throw ValidationException::withMessages([
                    'withdrawal' => ['This account uses automatic settlement; manual withdrawal requests are unavailable.'],
                ]);
            }

            if (! $this->settings->sellerPayoutsEnabled()) {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Seller withdrawal requests are currently disabled.'],
                ]);
            }

            $minimum = $this->settings->minimumWithdrawalPaise();
            if ($amountPaise < $minimum) {
                throw ValidationException::withMessages([
                    'amountPaise' => ["The minimum withdrawal amount is {$minimum} paise."],
                ]);
            }

            $hasOpenRequest = Withdrawal::query()
                ->where('seller_id', $seller->id)
                ->where('payment_environment', $environment)
                ->whereIn('status', Withdrawal::OPEN_STATUSES)
                ->exists();

            if ($hasOpenRequest) {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Complete or cancel the existing withdrawal request before creating another one.'],
                ]);
            }

            $entries = SellerLedgerEntry::query()
                ->where('seller_id', $seller->id)
                ->where('payment_environment', $environment)
                ->lockForUpdate()
                ->get(['balance_bucket', 'amount_paise']);
            $available = (int) $entries
                ->where('balance_bucket', 'available')
                ->sum('amount_paise');

            if ($amountPaise > $available) {
                throw ValidationException::withMessages([
                    'amountPaise' => ['The withdrawal amount exceeds the available balance.'],
                ]);
            }

            $withdrawal = Withdrawal::query()->create([
                'seller_id' => $seller->id,
                'amount_paise' => $amountPaise,
                'fee_paise' => 0,
                'net_transfer_paise' => $amountPaise,
                'currency' => 'INR',
                'payment_environment' => $environment,
                'payout_mode' => $environment === 'test' ? 'simulated' : 'manual',
                'request_source' => 'seller',
                'status' => 'requested',
                'idempotency_key' => $idempotencyKey,
                'requested_at' => now(),
            ]);

            $this->ledger($withdrawal, 'withdrawal_reserve_available_debit', 'available', -$amountPaise);
            $this->ledger($withdrawal, 'withdrawal_reserve_reserved_credit', 'reserved', $amountPaise);
            $this->history($withdrawal, null, 'requested', $seller, 'Withdrawal requested by seller.');
            $this->attachSettlementDocuments($withdrawal);

            return ['withdrawal' => $withdrawal, 'created' => true];
        }, 3);
    }

    public function createAutomatic(User $seller, string $settlementKey): ?Withdrawal
    {
        if (! $this->kyc->capabilities($seller->loadMissing('sellerProfile.payoutAccount'))['canWithdraw']) {
            return null;
        }

        return DB::transaction(function () use ($seller, $settlementKey): ?Withdrawal {
            $seller = User::query()->whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if (! $seller->usesAutomaticSettlement() || ! $this->settings->sellerPayoutsEnabled()) {
                return null;
            }

            $environment = $this->settings->environment();
            $idempotencyKey = 'auto-'.$settlementKey;
            $existing = Withdrawal::query()
                ->where('seller_id', $seller->id)
                ->where('payment_environment', $environment)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            if (Withdrawal::query()->where('seller_id', $seller->id)
                ->where('payment_environment', $environment)
                ->whereIn('status', Withdrawal::OPEN_STATUSES)->exists()) {
                return null;
            }

            $entries = SellerLedgerEntry::query()
                ->where('seller_id', $seller->id)
                ->where('payment_environment', $environment)
                ->lockForUpdate()
                ->get(['balance_bucket', 'amount_paise']);
            $amountPaise = (int) $entries->where('balance_bucket', 'available')->sum('amount_paise');
            if ($amountPaise <= 0) {
                return null;
            }

            $isTest = $environment === 'test';
            $withdrawal = Withdrawal::query()->create([
                'seller_id' => $seller->id,
                'amount_paise' => $amountPaise,
                'fee_paise' => 0,
                'net_transfer_paise' => $amountPaise,
                'currency' => 'INR',
                'payment_environment' => $environment,
                'payout_mode' => $isTest ? 'simulated' : 'automatic',
                'request_source' => 'automatic',
                'status' => 'requested',
                'idempotency_key' => $idempotencyKey,
                'requested_at' => now(),
                'payout_snapshot' => ['automatic' => true, 'settlementKey' => $settlementKey],
            ]);

            $this->ledger($withdrawal, 'withdrawal_reserve_available_debit', 'available', -$amountPaise);
            $this->ledger($withdrawal, 'withdrawal_reserve_reserved_credit', 'reserved', $amountPaise);
            $this->history($withdrawal, null, 'requested', null, 'Automatic withdrawal request created by the scheduler.');
            $this->attachSettlementDocuments($withdrawal);

            return $withdrawal->fresh();
        }, 3);
    }

    public function cancel(Withdrawal $withdrawal, User $seller): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $seller) {
            User::query()->whereKey($seller->id)->lockForUpdate()->firstOrFail();
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->seller_id !== $seller->id
                || $locked->payment_environment !== $this->settings->environment()) {
                abort(404);
            }

            if ($locked->request_source === 'automatic') {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Automatic settlements cannot be cancelled by the seller.'],
                ]);
            }

            if ($locked->status === 'cancelled') {
                return $locked;
            }

            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Only a requested withdrawal can be cancelled.'],
                ]);
            }

            $this->ledger($locked, 'withdrawal_cancel_reserved_debit', 'reserved', -$locked->amount_paise);
            $this->ledger($locked, 'withdrawal_cancel_available_credit', 'available', $locked->amount_paise);

            $fromStatus = $locked->status;
            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);
            $this->history($locked, $fromStatus, 'cancelled', $seller, 'Withdrawal cancelled by seller.');

            return $locked->fresh();
        }, 3);
    }

    public function approve(Withdrawal $withdrawal, User $admin, string $note): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $admin, $note) {
            User::query()->whereKey($withdrawal->seller_id)->lockForUpdate()->firstOrFail();
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'approved') {
                return $locked;
            }

            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Only a requested withdrawal can be approved.'],
                ]);
            }

            if ($locked->settlementDocuments()->whereNotIn('status', ['issued', 'approved'])->exists()) {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Resolve every failed creator settlement document before approving this payout.'],
                ]);
            }

            $fromStatus = $locked->status;
            $locked->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $admin->id,
            ]);
            $this->history($locked, $fromStatus, 'approved', $admin, $note);

            return $locked->fresh();
        }, 3);
    }

    public function reject(Withdrawal $withdrawal, User $admin, string $reason): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $admin, $reason) {
            User::query()->whereKey($withdrawal->seller_id)->lockForUpdate()->firstOrFail();
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'rejected') {
                return $locked;
            }

            if (! in_array($locked->status, ['requested', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Only a requested or approved withdrawal can be rejected.'],
                ]);
            }

            $this->ledger($locked, 'withdrawal_reject_reserved_debit', 'reserved', -$locked->amount_paise);
            $this->ledger($locked, 'withdrawal_reject_available_credit', 'available', $locked->amount_paise);

            $fromStatus = $locked->status;
            $locked->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'processed_at' => now(),
            ]);
            $this->history($locked, $fromStatus, 'rejected', $admin, $reason);

            return $locked->fresh();
        }, 3);
    }

    public function completeSimulated(Withdrawal $withdrawal, User $admin, string $note): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $admin, $note) {
            User::query()->whereKey($withdrawal->seller_id)->lockForUpdate()->firstOrFail();
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                return $locked;
            }

            if ($locked->payment_environment !== 'test' || $locked->payout_mode !== 'simulated') {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Simulated completion is available only for test-mode withdrawals.'],
                ]);
            }

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages([
                    'withdrawal' => ['Approve the withdrawal before completing its simulated payout.'],
                ]);
            }

            $this->ledger($locked, 'withdrawal_paid_reserved_debit', 'reserved', -$locked->amount_paise);
            $this->ledger($locked, 'withdrawal_paid_credit', 'paid', $locked->amount_paise);

            $fromStatus = $locked->status;
            $processedAt = now();
            $locked->update([
                'status' => 'paid',
                'processed_at' => $processedAt,
                'provider' => 'internal_simulator',
                'provider_transfer_id' => "simulated_{$locked->public_id}",
                'provider_status' => 'simulated_paid',
                'payout_snapshot' => [
                    'completedBy' => $admin->id,
                    'completedAt' => $processedAt->toIso8601String(),
                    'mode' => 'simulated',
                ],
            ]);
            $this->history($locked, $fromStatus, 'paid', $admin, $note);

            return $locked->fresh();
        }, 3);
    }

    private function ledger(Withdrawal $withdrawal, string $type, string $bucket, int $amount): void
    {
        SellerLedgerEntry::query()->firstOrCreate(
            ['idempotency_key' => "withdrawal:{$withdrawal->id}:{$type}"],
            [
                'seller_id' => $withdrawal->seller_id,
                'withdrawal_id' => $withdrawal->id,
                'entry_type' => $type,
                'balance_bucket' => $bucket,
                'amount_paise' => $amount,
                'currency' => $withdrawal->currency,
                'payment_environment' => $withdrawal->payment_environment,
                'metadata' => ['withdrawalId' => $withdrawal->public_id],
            ],
        );
    }

    private function attachSettlementDocuments(Withdrawal $withdrawal): void
    {
        $documents = CreatorSettlementDocument::query()
            ->where('seller_id', $withdrawal->seller_id)
            ->where('payment_environment', $withdrawal->payment_environment)
            ->whereNull('withdrawal_id')
            ->whereIn('status', ['issued', 'pending_review', 'approved', 'failed'])
            ->orderBy('period_end')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($documents->isEmpty() || (int) $documents->sum('total_paise') > $withdrawal->amount_paise) {
            return;
        }

        CreatorSettlementDocument::query()
            ->whereKey($documents->modelKeys())
            ->update(['withdrawal_id' => $withdrawal->id, 'updated_at' => now()]);
    }

    private function history(
        Withdrawal $withdrawal,
        ?string $fromStatus,
        string $toStatus,
        ?User $actor,
        string $note,
    ): void {
        WithdrawalStatusHistory::query()->create([
            'withdrawal_id' => $withdrawal->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actor?->id,
            'note' => $note,
        ]);
        if (in_array($toStatus, ['approved', 'rejected', 'paid'], true)) {
            $this->notifications->afterCommit($withdrawal->seller, 'withdrawal_'.$toStatus, [
                'userName' => $withdrawal->seller?->name,
                'amount' => NotificationService::money($withdrawal->amount_paise),
                'withdrawalId' => $withdrawal->public_id,
                'reviewNote' => $note,
            ], [
                'withdrawalId' => $withdrawal->public_id,
                'paymentEnvironment' => $withdrawal->payment_environment,
            ]);
        }
    }
}
