<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CreatorSettlementDocument;
use App\Services\MarketplacePaymentSettings;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreatorSettlementDocumentController extends Controller
{
    public function __construct(private readonly MarketplacePaymentSettings $paymentSettings) {}

    public function index(Request $request)
    {
        $documents = CreatorSettlementDocument::query()
            ->where('seller_id', $request->user()->id)
            ->where('payment_environment', $this->paymentSettings->environment())
            ->whereIn('status', ['issued', 'approved'])
            ->latest('period_end')
            ->latest('id')
            ->paginate(Pagination::perPage($request));

        return ApiResponse::paginated(
            $documents,
            $documents->getCollection()->map(fn (CreatorSettlementDocument $document) => $this->summary($document))->values(),
            'Creator settlement documents retrieved successfully.',
        );
    }

    public function show(Request $request, string $documentId)
    {
        $document = $this->owned($request, $documentId)->load('items');

        return ApiResponse::data([
            ...$this->summary($document),
            'items' => $document->items->map(fn ($item) => [
                'earningId' => data_get($item->earning_snapshot, 'earningId'),
                'itemType' => $item->item_type,
                'itemId' => $item->item_public_id,
                'itemName' => $item->item_name,
                'sac' => $item->sac,
                'supplyPaise' => $item->supply_paise,
                'cgstPaise' => $item->cgst_paise,
                'sgstPaise' => $item->sgst_paise,
                'igstPaise' => $item->igst_paise,
                'totalPaise' => $item->total_paise,
            ])->values(),
        ], message: 'Creator settlement document retrieved successfully.');
    }

    public function download(Request $request, string $documentId)
    {
        $document = $this->owned($request, $documentId);
        abort_unless($document->isDownloadable(), 409, 'Settlement document is not ready for download.');
        abort_unless(Storage::disk($document->pdf_disk)->exists($document->pdf_path), 404, 'Settlement document file is unavailable.');

        return ApiResponse::data([
            'url' => URL::temporarySignedRoute(
                'api.v1.files.creator-settlements',
                now()->addMinutes(5),
                ['document' => $document->public_id],
            ),
            'expiresAt' => now()->addMinutes(5)->utc()->toIso8601String(),
        ], message: 'Secure settlement-document link created successfully.');
    }

    public function stream(string $document): StreamedResponse
    {
        $model = CreatorSettlementDocument::query()
            ->where('public_id', $document)
            ->where('payment_environment', $this->paymentSettings->environment())
            ->whereIn('status', ['issued', 'approved'])
            ->firstOrFail();
        abort_unless($model->isDownloadable(), 404);
        $binary = Storage::disk($model->pdf_disk)->get($model->pdf_path);
        abort_unless(hash_equals((string) $model->pdf_sha256, hash('sha256', $binary)), 409, 'Settlement document integrity check failed.');

        return response()->streamDownload(
            static fn () => print $binary,
            str_replace(['/', '\\'], '-', $model->document_number).'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
        );
    }

    private function owned(Request $request, string $documentId): CreatorSettlementDocument
    {
        return CreatorSettlementDocument::query()
            ->where('public_id', $documentId)
            ->where('seller_id', $request->user()->id)
            ->where('payment_environment', $this->paymentSettings->environment())
            ->whereIn('status', ['issued', 'approved'])
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function summary(CreatorSettlementDocument $document): array
    {
        return [
            'id' => $document->public_id,
            'type' => $document->document_type,
            'number' => $document->document_number,
            'financialYear' => $document->financial_year,
            'periodStart' => $document->period_start?->format('Y-m-d'),
            'periodEnd' => $document->period_end?->format('Y-m-d'),
            'batchNumber' => $document->batch_number,
            'currency' => $document->currency,
            'paymentEnvironment' => $document->payment_environment,
            'subtotalPaise' => $document->subtotal_paise,
            'cgstPaise' => $document->cgst_paise,
            'sgstPaise' => $document->sgst_paise,
            'igstPaise' => $document->igst_paise,
            'totalPaise' => $document->total_paise,
            'status' => $document->status,
            'approvedAt' => $document->approved_at?->toIso8601String(),
            'downloadAvailable' => $document->isDownloadable(),
        ];
    }
}
