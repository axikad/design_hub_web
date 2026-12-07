<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TestFinancialResetService
{
    public const CONFIRMATION_PHRASE = 'RESET TEST TRANSACTIONS';

    public function __construct(private readonly MarketplacePaymentSettings $paymentSettings) {}

    /** @return array<string, int> */
    public function reset(): array
    {
        if ($this->paymentSettings->environment() !== 'test') {
            throw new RuntimeException('Test transactions can only be reset while the server is in test payment mode.');
        }

        [$counts, $storedDocuments] = DB::transaction(function (): array {
            $purchaseIds = [
                'design' => DB::table('purchases')->where('payment_environment', 'test')->pluck('id'),
                'folder' => DB::table('folder_purchases')->where('payment_environment', 'test')->pluck('id'),
                'catalog' => DB::table('catalog_purchases')->where('payment_environment', 'test')->pluck('id'),
            ];
            $earningIds = DB::table('sale_earnings')->where('payment_environment', 'test')->pluck('id');
            $withdrawalIds = DB::table('withdrawals')->where('payment_environment', 'test')->pluck('id');
            $referralRewardIds = DB::table('referral_rewards')
                ->where('payment_environment', 'test')
                ->when($earningIds->isNotEmpty(), fn ($query) => $query->orWhereIn('sale_earning_id', $earningIds))
                ->pluck('id');

            $testDocuments = DB::table('tax_documents')
                ->where(function ($query) use ($purchaseIds): void {
                    $query->whereRaw('1 = 0');
                    foreach ($purchaseIds as $purchaseType => $ids) {
                        if ($ids->isEmpty()) {
                            continue;
                        }

                        $query->orWhere(function ($typedQuery) use ($purchaseType, $ids): void {
                            $typedQuery->where('purchase_type', $purchaseType)->whereIn('purchase_id', $ids);
                        });
                    }
                })
                ->get(['id', 'pdf_disk', 'pdf_path']);

            $counts = [];
            $counts['ledgerEntries'] = DB::table('seller_ledger_entries')
                ->where(function ($query) use ($earningIds, $referralRewardIds, $withdrawalIds): void {
                    $query->where('payment_environment', 'test');
                    if ($earningIds->isNotEmpty()) {
                        $query->orWhereIn('sale_earning_id', $earningIds);
                    }
                    if ($referralRewardIds->isNotEmpty()) {
                        $query->orWhereIn('referral_reward_id', $referralRewardIds);
                    }
                    if ($withdrawalIds->isNotEmpty()) {
                        $query->orWhereIn('withdrawal_id', $withdrawalIds);
                    }
                })
                ->delete();
            $counts['referralRewards'] = $referralRewardIds->isEmpty()
                ? 0
                : DB::table('referral_rewards')->whereIn('id', $referralRewardIds)->delete();
            $counts['withdrawalHistories'] = $withdrawalIds->isEmpty()
                ? 0
                : DB::table('withdrawal_status_histories')->whereIn('withdrawal_id', $withdrawalIds)->delete();
            $counts['earnings'] = $earningIds->isEmpty()
                ? 0
                : DB::table('sale_earnings')->whereIn('id', $earningIds)->delete();
            $counts['withdrawals'] = $withdrawalIds->isEmpty()
                ? 0
                : DB::table('withdrawals')->whereIn('id', $withdrawalIds)->delete();
            $counts['taxDocuments'] = $testDocuments->isEmpty()
                ? 0
                : DB::table('tax_documents')->whereIn('id', $testDocuments->pluck('id'))->delete();
            $counts['purchases'] = $this->deleteByIds('purchases', $purchaseIds['design'])
                + $this->deleteByIds('folder_purchases', $purchaseIds['folder'])
                + $this->deleteByIds('catalog_purchases', $purchaseIds['catalog']);
            $counts['paymentOrders'] = DB::table('payment_orders')->where('payment_environment', 'test')->delete()
                + DB::table('folder_payment_orders')->where('payment_environment', 'test')->delete()
                + DB::table('catalog_payment_orders')->where('payment_environment', 'test')->delete();

            return [$counts, $testDocuments];
        });

        foreach ($storedDocuments as $document) {
            if (! filled($document->pdf_disk) || ! filled($document->pdf_path)) {
                continue;
            }

            try {
                Storage::disk($document->pdf_disk)->delete($document->pdf_path);
            } catch (\Throwable $exception) {
                Log::warning('A test invoice record was reset, but its stored PDF could not be deleted.', [
                    'disk' => $document->pdf_disk,
                    'path' => $document->pdf_path,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $counts;
    }

    /** @param Collection<int, int> $ids */
    private function deleteByIds(string $table, Collection $ids): int
    {
        return $ids->isEmpty() ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
    }
}
