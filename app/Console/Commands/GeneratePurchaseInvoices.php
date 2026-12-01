<?php

namespace App\Console\Commands;

use App\Models\CatalogPurchase;
use App\Models\FolderPurchase;
use App\Models\Purchase;
use App\Models\TaxDocument;
use App\Services\TaxDocumentService;
use Illuminate\Console\Command;

class GeneratePurchaseInvoices extends Command
{
    protected $signature = 'invoices:generate
        {--purchase= : Exact purchase public ID}
        {--all : Generate missing or failed invoices for every paid purchase}';

    protected $description = 'Generate immutable invoices for verified paid purchases';

    public function handle(TaxDocumentService $documents): int
    {
        $purchaseId = trim((string) $this->option('purchase'));
        if ($purchaseId === '' && ! $this->option('all')) {
            $this->error('Use --purchase=PUBLIC_ID or --all.');

            return self::INVALID;
        }

        $purchases = $purchaseId !== ''
            ? collect([$this->findPurchase($purchaseId)])->filter()
            : $this->paidPurchases();

        if ($purchases->isEmpty()) {
            $this->warn('No paid purchases were found to invoice.');

            return self::SUCCESS;
        }

        $failed = 0;
        $bar = $this->output->createProgressBar($purchases->count());
        foreach ($purchases as $purchase) {
            $document = $documents->generateForPurchase($purchase);
            if ($document->status !== 'issued') {
                $failed++;
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine(2);

        if ($failed > 0) {
            $this->error("{$failed} invoice(s) could not be generated. Check the application log.");

            return self::FAILURE;
        }

        $this->info('Purchase invoices generated successfully.');

        return self::SUCCESS;
    }

    private function findPurchase(string $publicId): Purchase|FolderPurchase|CatalogPurchase|null
    {
        return Purchase::query()->where('public_id', $publicId)->where('status', 'paid')->first()
            ?? FolderPurchase::query()->where('public_id', $publicId)->where('status', 'paid')->first()
            ?? CatalogPurchase::query()->where('public_id', $publicId)->where('status', 'paid')->first();
    }

    private function paidPurchases()
    {
        $alreadyIssued = TaxDocument::query()
            ->whereIn('status', ['generating', 'issued'])
            ->get(['purchase_type', 'purchase_id'])
            ->groupBy('purchase_type')
            ->map(fn ($rows) => $rows->pluck('purchase_id')->all());

        return Purchase::query()->where('status', 'paid')
            ->whereNotIn('id', $alreadyIssued->get('design', []))->get()
            ->concat(FolderPurchase::query()->where('status', 'paid')
                ->whereNotIn('id', $alreadyIssued->get('folder', []))->get())
            ->concat(CatalogPurchase::query()->where('status', 'paid')
                ->whereNotIn('id', $alreadyIssued->get('catalog', []))->get());
    }
}
