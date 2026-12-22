<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TaxDocumentResource;
use App\Models\TaxDocument;
use App\Services\MarketplacePaymentSettings;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxDocumentController extends Controller
{
    public function __construct(private readonly MarketplacePaymentSettings $paymentSettings) {}

    public function index(Request $request)
    {
        $documents = TaxDocument::query()
            ->where('buyer_id', $request->user()->id)
            ->where('payment_environment', $this->paymentSettings->environment())
            ->whereIn('status', ['generating', 'issued', 'failed'])
            ->latest('issued_at')
            ->latest('id')
            ->paginate(Pagination::perPage($request))
            ->withQueryString();

        return ApiResponse::paginated(
            $documents,
            $documents->getCollection()->map(
                fn (TaxDocument $document) => (new TaxDocumentResource($document))->resolve($request)
            )->values(),
            'Invoices retrieved successfully.',
        );
    }

    public function show(Request $request, string $documentId)
    {
        $document = $this->owned($request, $documentId);
        $data = (new TaxDocumentResource($document))->resolve($request);
        $data['issuer'] = $document->issuer_snapshot;
        $data['recipient'] = $document->recipient_snapshot;
        $data['taxes'] = $document->tax_snapshot;
        $data['payment'] = $document->payment_snapshot;

        return ApiResponse::data($data, message: 'Invoice retrieved successfully.');
    }

    public function download(Request $request, string $documentId)
    {
        $document = $this->owned($request, $documentId);
        abort_unless($document->status === 'issued' && filled($document->pdf_path), 409, 'Invoice is not ready for download.');
        abort_unless(Storage::disk($document->pdf_disk)->exists($document->pdf_path), 404, 'Invoice file is unavailable.');

        return ApiResponse::data([
            'url' => URL::temporarySignedRoute(
                'api.v1.files.invoices',
                now()->addMinutes(5),
                ['document' => $document->public_id],
            ),
            'expiresAt' => now()->addMinutes(5)->utc()->toIso8601String(),
        ], message: 'Secure invoice download link created successfully.');
    }

    public function stream(string $document): StreamedResponse
    {
        $invoice = TaxDocument::query()
            ->where('public_id', $document)
            ->where('payment_environment', $this->paymentSettings->environment())
            ->where('status', 'issued')
            ->firstOrFail();
        abort_unless(filled($invoice->pdf_disk) && filled($invoice->pdf_path), 404);
        abort_unless(Storage::disk($invoice->pdf_disk)->exists($invoice->pdf_path), 404);

        $binary = Storage::disk($invoice->pdf_disk)->get($invoice->pdf_path);
        abort_unless(hash_equals((string) $invoice->pdf_sha256, hash('sha256', $binary)), 409, 'Invoice integrity check failed.');

        return response()->streamDownload(
            static fn () => print $binary,
            str_replace(['/', '\\'], '-', $invoice->document_number).'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
        );
    }

    private function owned(Request $request, string $documentId): TaxDocument
    {
        return TaxDocument::query()
            ->where('public_id', $documentId)
            ->where('buyer_id', $request->user()->id)
            ->where('payment_environment', $this->paymentSettings->environment())
            ->firstOrFail();
    }
}
