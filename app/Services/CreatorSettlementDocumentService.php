<?php

namespace App\Services;

use App\Models\CreatorInvoiceAuthorization;
use App\Models\CreatorSettlementDocument;
use App\Models\SaleEarning;
use App\Models\SiteSetting;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CreatorSettlementDocumentService
{
    public function __construct(private readonly InvoiceNumberService $numbers) {}

    public function generateForEarning(SaleEarning $earning): CreatorSettlementDocument
    {
        $earning->loadMissing('seller.sellerProfile.currentInvoiceAuthorization');
        [$periodStart, $periodEnd] = $this->period($earning);
        $documentType = $earning->creator_gst_registered ? 'creator_tax_invoice' : 'creator_settlement_statement';

        $earnings = $this->eligibleEarnings($earning, $periodStart, $periodEnd, $documentType);
        if ($earnings->isEmpty()) {
            $existing = $earning->settlementDocumentItem?->document;
            if ($existing !== null) {
                return $existing;
            }

            throw ValidationException::withMessages(['earnings' => 'No unprocessed creator earnings were found for this settlement period.']);
        }

        return $this->generateForEarnings($earnings);
    }

    /** @param Collection<int, SaleEarning> $earnings */
    public function generateForEarnings(Collection $earnings): CreatorSettlementDocument
    {
        if ($earnings->isEmpty()) {
            throw ValidationException::withMessages(['earnings' => 'Select at least one released creator earning.']);
        }

        $earnings->each->loadMissing('seller.sellerProfile.currentInvoiceAuthorization');
        $earning = $earnings->first();
        $groupKey = $this->groupKey($earning);
        if ($earnings->contains(fn (SaleEarning $item) => $this->groupKey($item) !== $groupKey)) {
            throw ValidationException::withMessages(['earnings' => 'Selected earnings must belong to the same creator and settlement cycle.']);
        }

        $earnings = SaleEarning::query()
            ->whereKey($earnings->pluck('id'))
            ->whereNotIn('status', ['pending', 'refunded', 'reversed', 'held'])
            ->whereDoesntHave('settlementDocumentItem')
            ->orderBy('id')
            ->get();
        if ($earnings->isEmpty()) {
            throw ValidationException::withMessages(['earnings' => 'The selected earnings were already added to a settlement document.']);
        }

        $earning = $earnings->first()->loadMissing('seller.sellerProfile.currentInvoiceAuthorization');
        [$periodStart, $periodEnd] = $this->period($earning);
        $documentType = $earning->creator_gst_registered ? 'creator_tax_invoice' : 'creator_settlement_statement';

        $authorization = $documentType === 'creator_tax_invoice'
            ? $this->authorizationFor($earnings->first())
            : null;
        $settings = SiteSetting::current();

        $document = DB::transaction(function () use ($earning, $earnings, $authorization, $settings, $documentType, $periodStart, $periodEnd): CreatorSettlementDocument {
            $scope = CreatorSettlementDocument::query()
                ->where('seller_id', $earning->seller_id)
                ->where('payment_environment', $earning->payment_environment)
                ->where('document_type', $documentType)
                ->whereDate('period_start', $periodStart)
                ->whereDate('period_end', $periodEnd)
                ->lockForUpdate();
            $batchNumber = ((int) $scope->get(['batch_number'])->max('batch_number')) + 1;

            $number = $this->numbers->next(
                $documentType,
                'creator',
                $earning->seller_id,
                $earning->payment_environment,
                $periodEnd,
            );
            $subtotal = (int) $earnings->sum('creator_supply_paise');
            $cgst = (int) $earnings->sum('creator_cgst_paise');
            $sgst = (int) $earnings->sum('creator_sgst_paise');
            $igst = (int) $earnings->sum('creator_igst_paise');

            $document = CreatorSettlementDocument::query()->create([
                'seller_id' => $earning->seller_id,
                'creator_invoice_authorization_id' => $authorization?->id,
                'document_type' => $documentType,
                'document_number' => $number['number'],
                'financial_year' => $number['financialYear'],
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'batch_number' => $batchNumber,
                'currency' => $earning->currency,
                'payment_environment' => $earning->payment_environment,
                'issuer_snapshot_encrypted' => $this->creatorSnapshot($earning->seller, $authorization),
                'recipient_snapshot_encrypted' => $this->tdhSnapshot($settings),
                'tax_snapshot' => [
                    'supplyType' => $earning->creator_gst_supply_type,
                    'gstBasisPoints' => (int) $earning->creator_gst_basis_points,
                    'creatorStateCode' => $earning->creator_state_code,
                    'tdhStateCode' => $earning->tdh_state_code,
                    'sac' => $earning->creator_supply_sac,
                    'authorizationId' => $authorization?->public_id,
                    'authorizationAgreementVersion' => $authorization?->agreement_version,
                    'authorizationAgreementSha256' => $authorization?->agreement_sha256,
                    'signatureSha256' => $authorization?->signature_sha256,
                ],
                'subtotal_paise' => $subtotal,
                'cgst_paise' => $cgst,
                'sgst_paise' => $sgst,
                'igst_paise' => $igst,
                'total_paise' => $subtotal + $cgst + $sgst + $igst,
                'status' => 'generating',
            ]);

            foreach ($earnings as $item) {
                $document->items()->create([
                    'sale_earning_id' => $item->id,
                    'item_type' => $item->item_type,
                    'item_public_id' => $item->item_public_id,
                    'item_name' => $item->item_name,
                    'sac' => $item->creator_supply_sac,
                    'supply_paise' => $item->creator_supply_paise,
                    'cgst_paise' => $item->creator_cgst_paise,
                    'sgst_paise' => $item->creator_sgst_paise,
                    'igst_paise' => $item->creator_igst_paise,
                    'total_paise' => $item->creator_invoice_total_paise,
                    'earning_snapshot' => [
                        'earningId' => $item->public_id,
                        'availableAt' => $item->available_at?->toIso8601String(),
                        'pricingModelVersion' => data_get($item->calculation_snapshot, 'pricing_model_version'),
                        'creatorTax' => data_get($item->calculation_snapshot, 'creator_tax'),
                    ],
                ]);
            }

            return $document;
        });

        return $this->render($document);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function settlementPeriod(SaleEarning $earning): array
    {
        return $this->period($earning);
    }

    public function groupKey(SaleEarning $earning): string
    {
        [$start, $end] = $this->period($earning);

        return implode(':', [
            $earning->seller_id,
            $earning->payment_environment,
            $earning->creator_gst_registered ? 'gst' : 'non-gst',
            $start->toDateString(),
            $end->toDateString(),
        ]);
    }

    public function render(CreatorSettlementDocument $document): CreatorSettlementDocument
    {
        try {
            $document->loadMissing(['items', 'authorization']);
            $signatureDataUri = $this->signatureDataUri($document->authorization);
            $binary = Pdf::loadView('pdf.creator-settlement-document', [
                'document' => $document,
                'signatureDataUri' => $signatureDataUri,
            ])->setPaper('a4')->output();
            $disk = 'local';
            $path = sprintf(
                'creator-settlements/%s/%s/%s.pdf',
                $document->payment_environment,
                $document->financial_year,
                str_replace(['/', '\\'], '-', $document->document_number),
            );
            if (! Storage::disk($disk)->put($path, $binary)) {
                throw new \RuntimeException('The creator settlement PDF could not be written to private storage.');
            }
            $document->update([
                'status' => 'issued',
                'pdf_disk' => $disk,
                'pdf_path' => $path,
                'pdf_sha256' => hash('sha256', $binary),
                'generation_error' => null,
                'generated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $document->update([
                'status' => 'failed',
                'generation_error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);
            Log::error('Creator settlement document generation failed.', [
                'document_id' => $document->public_id,
                'seller_id' => $document->seller_id,
                'exception' => $exception,
            ]);
        }

        return $document->refresh();
    }

    public function approve(CreatorSettlementDocument $document, User $admin, string $note): CreatorSettlementDocument
    {
        if (in_array($document->status, ['issued', 'approved'], true)) {
            return $document;
        }
        if ($document->status !== 'pending_review' || ! $document->isDownloadable()) {
            throw ValidationException::withMessages(['document' => 'Generate a valid settlement PDF before approving it.']);
        }
        $document->update([
            'status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $admin->id,
            'review_note' => $note,
        ]);

        return $document->refresh();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(SaleEarning $earning): array
    {
        $timezone = (string) config('designhub.marketplace_timezone', 'Asia/Kolkata');
        $soldAt = $earning->created_at->copy()->setTimezone($timezone);
        $settlement = data_get($earning->calculation_snapshot, 'settlement', []);
        if (data_get($settlement, 'type') !== 'monthly_cycle') {
            return [$soldAt->copy()->startOfDay(), $soldAt->copy()->endOfDay()];
        }
        $startDay = max(1, (int) data_get($settlement, 'start_day', $soldAt->day));
        $endDay = max($startDay, (int) data_get($settlement, 'end_day', $soldAt->day));
        $start = $soldAt->copy()->day(min($startDay, $soldAt->daysInMonth))->startOfDay();
        $end = $soldAt->copy()->day(min($endDay, $soldAt->daysInMonth))->endOfDay();

        return [$start, $end];
    }

    /** @return Collection<int, SaleEarning> */
    private function eligibleEarnings(SaleEarning $earning, Carbon $start, Carbon $end, string $documentType): Collection
    {
        $gstRegistered = $documentType === 'creator_tax_invoice';

        return SaleEarning::query()
            ->where('seller_id', $earning->seller_id)
            ->where('payment_environment', $earning->payment_environment)
            ->where('creator_gst_registered', $gstRegistered)
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->whereNotIn('status', ['refunded', 'reversed', 'held'])
            ->whereNotNull('available_at')
            ->where('available_at', '<=', now())
            ->whereDoesntHave('settlementDocumentItem')
            ->orderBy('id')
            ->get();
    }

    private function authorizationFor(SaleEarning $earning): CreatorInvoiceAuthorization
    {
        $authorizationId = data_get($earning->calculation_snapshot, 'creator_tax.authorizationId');
        $authorization = CreatorInvoiceAuthorization::query()
            ->where('public_id', $authorizationId)
            ->whereHas('sellerProfile', fn ($query) => $query->where('user_id', $earning->seller_id))
            ->first();
        if ($authorization === null || $authorization->status !== 'approved' || ! $authorization->hasSignature()) {
            throw ValidationException::withMessages([
                'authorization' => 'An approved creator invoice authorization with signature is required.',
            ]);
        }

        return $authorization;
    }

    /** @return array<string, mixed> */
    private function creatorSnapshot(User $seller, ?CreatorInvoiceAuthorization $authorization): array
    {
        $seller->loadMissing('sellerProfile');
        $profile = $seller->sellerProfile;
        $address = $profile?->address_encrypted ?? [];
        $gst = $authorization?->gst_snapshot_encrypted ?? [];

        return [
            'id' => $seller->public_id,
            'name' => $gst['legalName'] ?? $profile?->legal_name ?? $seller->name,
            'tradeName' => $gst['businessName'] ?? $profile?->business_name,
            'gstRegistered' => $authorization !== null,
            'gstin' => $gst['gstin'] ?? null,
            'stateCode' => $gst['taxStateCode'] ?? $profile?->tax_state_code,
            'addressLine1' => $address['addressLine1'] ?? null,
            'addressLine2' => $address['addressLine2'] ?? null,
            'city' => $address['city'] ?? null,
            'postalCode' => $address['postalCode'] ?? null,
            'mobile' => $seller->phone_key,
            'email' => $seller->email,
        ];
    }

    /** @return array<string, mixed> */
    private function tdhSnapshot(SiteSetting $settings): array
    {
        return [
            'id' => 'textile-design-hub',
            'name' => $settings->tdh_legal_name ?: ($settings->name ?: 'Textile Design Hub'),
            'tradeName' => $settings->tdh_trade_name ?: ($settings->name ?: 'Textile Design Hub'),
            'gstin' => $settings->tdh_gstin,
            'stateCode' => $settings->tdh_tax_state_code,
            'addressLine1' => $settings->tdh_tax_address_line_1,
            'addressLine2' => $settings->tdh_tax_address_line_2,
            'city' => $settings->tdh_tax_city,
            'postalCode' => $settings->tdh_tax_postal_code,
            'email' => $settings->tdh_invoice_email,
        ];
    }

    private function signatureDataUri(?CreatorInvoiceAuthorization $authorization): ?string
    {
        if ($authorization === null || ! $authorization->hasSignature()) {
            return null;
        }
        abort_unless(Storage::disk($authorization->signature_disk)->exists($authorization->signature_path), 404);
        $encrypted = Storage::disk($authorization->signature_disk)->get($authorization->signature_path);
        $binary = base64_decode(Crypt::decryptString($encrypted), true);
        if ($binary === false || ! hash_equals((string) $authorization->signature_sha256, hash('sha256', $binary))) {
            throw new \RuntimeException('Creator signature integrity verification failed.');
        }

        return 'data:'.$authorization->signature_mime_type.';base64,'.base64_encode($binary);
    }
}
