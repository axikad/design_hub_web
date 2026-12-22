<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreatorSettlementDocument;
use App\Services\CreatorSettlementDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreatorSettlementDocumentAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $status = (string) $request->string('status');
        $environment = (string) $request->string('environment');
        $documents = CreatorSettlementDocument::query()
            ->with('seller:id,public_id,name,mobile_number,country_code')
            ->withCount('items')
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                $nested->where('document_number', 'like', "%{$search}%")
                    ->orWhere('public_id', 'like', "%{$search}%")
                    ->orWhereHas('seller', fn ($seller) => $seller->where('name', 'like', "%{$search}%"));
            }))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($environment !== '', fn ($query) => $query->where('payment_environment', $environment))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (CreatorSettlementDocument $document) => $this->summary($document));

        return Inertia::render('admin/creator-settlements/index', [
            'documents' => $documents,
            'filters' => compact('search', 'status', 'environment'),
            'statusOptions' => ['generating', 'issued', 'pending_review', 'approved', 'failed'],
        ]);
    }

    public function show(CreatorSettlementDocument $document): Response
    {
        $document->load(['seller:id,public_id,name,mobile_number,country_code,email', 'items', 'approver:id,public_id,name']);

        return Inertia::render('admin/creator-settlements/show', [
            'document' => [
                ...$this->summary($document),
                'issuer' => $document->issuer_snapshot_encrypted,
                'recipient' => $document->recipient_snapshot_encrypted,
                'tax' => $document->tax_snapshot,
                'generationError' => $document->generation_error,
                'reviewNote' => $document->review_note,
                'generatedAt' => $document->generated_at?->toIso8601String(),
                'approvedAt' => $document->approved_at?->toIso8601String(),
                'approvedBy' => $document->approver?->name,
                'downloadAvailable' => $document->isDownloadable(),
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
            ],
        ]);
    }

    public function approve(Request $request, CreatorSettlementDocument $document, CreatorSettlementDocumentService $service): RedirectResponse
    {
        $validated = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']]);
        $service->approve($document, $request->user(), $validated['note']);

        return back()->with('success', 'Creator settlement document approved.');
    }

    public function retry(CreatorSettlementDocument $document, CreatorSettlementDocumentService $service): RedirectResponse
    {
        $service->render($document);

        return back()->with('success', 'Settlement document generation retried without changing its number or snapshots.');
    }

    public function download(CreatorSettlementDocument $document): StreamedResponse
    {
        abort_unless($document->isDownloadable(), 409, 'Settlement document is not ready.');
        abort_unless(Storage::disk($document->pdf_disk)->exists($document->pdf_path), 404);
        $binary = Storage::disk($document->pdf_disk)->get($document->pdf_path);
        abort_unless(hash_equals((string) $document->pdf_sha256, hash('sha256', $binary)), 409, 'Settlement document integrity check failed.');

        return response()->streamDownload(
            static fn () => print $binary,
            str_replace(['/', '\\'], '-', $document->document_number).'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
        );
    }

    /** @return array<string, mixed> */
    private function summary(CreatorSettlementDocument $document): array
    {
        return [
            'id' => $document->public_id,
            'number' => $document->document_number,
            'type' => $document->document_type,
            'seller' => $document->seller ? [
                'id' => $document->seller->public_id,
                'name' => $document->seller->name,
                'mobile' => $document->seller->country_code.$document->seller->mobile_number,
            ] : null,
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
            'itemsCount' => $document->items_count ?? $document->items->count(),
        ];
    }
}
