<?php

namespace App\Console\Commands;

use App\Models\SaleEarning;
use App\Services\CreatorSettlementDocumentService;
use App\Services\MarketplacePaymentSettings;
use Illuminate\Console\Command;

class GenerateCreatorSettlementDocuments extends Command
{
    protected $signature = 'creator-settlements:generate
        {--environment= : Restrict generation to test or live records}
        {--seller= : Restrict generation to a seller public ID}
        {--limit=500 : Maximum earnings to inspect}';

    protected $description = 'Generate missing creator tax invoices and settlement statements from eligible earnings';

    public function handle(CreatorSettlementDocumentService $documents, MarketplacePaymentSettings $payments): int
    {
        $environment = (string) ($this->option('environment') ?: $payments->environment());
        if (! in_array($environment, ['test', 'live'], true)) {
            $this->error('Environment must be test or live.');

            return self::INVALID;
        }

        $sellerPublicId = trim((string) $this->option('seller'));
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $earnings = SaleEarning::query()
            ->where('payment_environment', $environment)
            ->whereNotIn('status', ['refunded', 'reversed', 'held'])
            ->whereNotNull('available_at')
            ->where('available_at', '<=', now())
            ->whereDoesntHave('settlementDocumentItem')
            ->when($sellerPublicId !== '', fn ($query) => $query->whereHas('seller', fn ($seller) => $seller->where('public_id', $sellerPublicId)))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($earnings->isEmpty()) {
            $this->info('No eligible earnings require settlement documents.');

            return self::SUCCESS;
        }

        $generated = 0;
        $failed = 0;
        $bar = $this->output->createProgressBar($earnings->count());
        foreach ($earnings as $earning) {
            try {
                $documents->generateForEarning($earning);
                $generated++;
            } catch (\Throwable $exception) {
                $failed++;
                $this->newLine();
                $this->warn("{$earning->public_id}: {$exception->getMessage()}");
            } finally {
                $bar->advance();
            }
        }
        $bar->finish();
        $this->newLine(2);
        $this->info("Processed {$generated} earning(s); {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
