<?php

namespace App\Services;

use App\Models\CatalogPurchase;
use App\Models\FolderPurchase;
use App\Models\Purchase;
use App\Models\TaxDocument;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TaxDocumentService
{
    public function __construct(private readonly InvoiceNumberService $numbers) {}

    public function generateForPurchase(Purchase|FolderPurchase|CatalogPurchase $purchase): TaxDocument
    {
        [$purchaseType, $item, $paymentOrder] = $this->context($purchase);
        $owner = $item->owner;
        $documentType = $owner?->gst_registered ? 'invoice' : 'bill_of_supply';

        $document = DB::transaction(function () use ($purchase, $purchaseType, $item, $paymentOrder, $owner, $documentType): TaxDocument {
            $existing = TaxDocument::query()
                ->where('issuer_type', 'seller')
                ->where('purchase_type', $purchaseType)
                ->where('purchase_id', $purchase->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $number = $this->numbers->next($documentType, 'seller', $owner?->id, $purchase->purchased_at);
            $buyerBilling = $paymentOrder?->buyer_billing_snapshot ?? [];

            return TaxDocument::query()->create([
                'document_type' => $documentType,
                'issuer_type' => 'seller',
                'document_number' => $number['number'],
                'financial_year' => $number['financialYear'],
                'purchase_type' => $purchaseType,
                'purchase_id' => $purchase->id,
                'payment_order_id' => $paymentOrder?->id,
                'buyer_id' => $purchase->buyer_id,
                'issuer_user_id' => $owner?->id,
                'currency' => $purchase->currency,
                'issuer_snapshot' => $this->issuerSnapshot($owner),
                'recipient_snapshot' => $this->recipientSnapshot($purchase->buyer, $buyerBilling),
                'item_snapshot' => [
                    'type' => $purchaseType,
                    'id' => $item->public_id,
                    'name' => $purchaseType === 'design' ? $item->display_name : $item->name,
                    'quantity' => 1,
                ],
                'tax_snapshot' => $this->taxSnapshot($paymentOrder),
                'payment_snapshot' => [
                    'purchaseId' => $purchase->public_id,
                    'paymentOrderId' => $paymentOrder?->public_id,
                    'razorpayOrderId' => $paymentOrder?->razorpay_order_id,
                    'razorpayPaymentId' => $purchase->razorpay_payment_id,
                    'environment' => $purchase->payment_environment,
                    'paidAt' => $purchase->purchased_at?->toIso8601String(),
                ],
                'subtotal_paise' => (int) ($paymentOrder?->taxable_amount_paise ?? $purchase->amount_paise),
                'cgst_paise' => (int) ($paymentOrder?->cgst_paise ?? 0),
                'sgst_paise' => (int) ($paymentOrder?->sgst_paise ?? 0),
                'igst_paise' => (int) ($paymentOrder?->igst_paise ?? 0),
                'total_paise' => (int) $purchase->amount_paise,
                'status' => 'generating',
            ]);
        });

        if ($document->status === 'issued' && $this->storedPdfExists($document)) {
            return $document;
        }

        return $this->render($document);
    }

    public function render(TaxDocument $document): TaxDocument
    {
        try {
            $binary = Pdf::loadView('pdf.tax-document', ['document' => $document])
                ->setPaper('a4')
                ->output();
            $disk = 'local';
            $path = sprintf(
                'tax-documents/%s/%s.pdf',
                $document->financial_year,
                str_replace(['/', '\\'], '-', $document->document_number),
            );

            if (! Storage::disk($disk)->put($path, $binary)) {
                throw new \RuntimeException('The invoice PDF could not be written to private storage.');
            }

            $document->update([
                'status' => 'issued',
                'pdf_disk' => $disk,
                'pdf_path' => $path,
                'pdf_sha256' => hash('sha256', $binary),
                'generation_error' => null,
                'issued_at' => $document->issued_at ?? now(),
            ]);
        } catch (\Throwable $exception) {
            $document->update([
                'status' => 'failed',
                'generation_error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);
            Log::error('Tax document generation failed.', [
                'tax_document_id' => $document->public_id,
                'purchase_type' => $document->purchase_type,
                'purchase_id' => $document->purchase_id,
                'exception' => $exception,
            ]);
        }

        return $document->refresh();
    }

    private function context(Purchase|FolderPurchase|CatalogPurchase $purchase): array
    {
        return match (true) {
            $purchase instanceof FolderPurchase => [
                'folder',
                $purchase->loadMissing(['folder.owner', 'buyer', 'paymentOrder'])->folder,
                $purchase->paymentOrder,
            ],
            $purchase instanceof CatalogPurchase => [
                'catalog',
                $purchase->loadMissing(['catalog.owner', 'buyer', 'paymentOrder'])->catalog,
                $purchase->paymentOrder,
            ],
            default => [
                'design',
                $purchase->loadMissing(['design.owner', 'buyer', 'paymentOrder'])->design,
                $purchase->paymentOrder,
            ],
        };
    }

    /** @return array<string, mixed> */
    private function issuerSnapshot(?User $owner): array
    {
        return [
            'type' => 'seller',
            'id' => $owner?->public_id,
            'name' => $owner?->name ?? 'Marketplace seller',
            'countryCode' => 'IN',
            'stateCode' => $owner?->tax_state_code,
            'gstRegistered' => (bool) $owner?->gst_registered,
            'gstin' => $owner?->gst_registered ? $owner?->gstin : null,
            'generatedBy' => 'Textile Design Hub on behalf of the seller',
        ];
    }

    /** @param array<string, mixed> $billing */
    private function recipientSnapshot(?User $buyer, array $billing): array
    {
        return [
            'id' => $buyer?->public_id,
            'name' => $billing['legalName'] ?? $buyer?->name,
            'tradeName' => $billing['tradeName'] ?? null,
            'countryCode' => $billing['countryCode'] ?? 'IN',
            'stateCode' => $billing['stateCode'] ?? null,
            'stateName' => $billing['stateName'] ?? null,
            'hasGstin' => (bool) ($billing['hasGstin'] ?? false),
            'gstin' => $billing['gstin'] ?? null,
            'gstinVerificationStatus' => $billing['gstinVerificationStatus'] ?? 'not_provided',
            'addressLine1' => $billing['addressLine1'] ?? null,
            'addressLine2' => $billing['addressLine2'] ?? null,
            'city' => $billing['city'] ?? null,
            'postalCode' => $billing['postalCode'] ?? null,
            'email' => $buyer?->email,
            'mobile' => $buyer?->phone_key,
        ];
    }

    /** @return array<string, mixed> */
    private function taxSnapshot(?Model $order): array
    {
        return [
            'supplyType' => $order?->gst_supply_type ?? 'none',
            'sellerStateCode' => $order?->seller_state_code,
            'buyerStateCode' => $order?->buyer_state_code,
            'gstBasisPoints' => (int) ($order?->buyer_gst_basis_points ?? 0),
            'cgstPaise' => (int) ($order?->cgst_paise ?? 0),
            'sgstPaise' => (int) ($order?->sgst_paise ?? 0),
            'igstPaise' => (int) ($order?->igst_paise ?? 0),
            'calculation' => $order?->tax_snapshot,
        ];
    }

    private function storedPdfExists(TaxDocument $document): bool
    {
        return filled($document->pdf_disk)
            && filled($document->pdf_path)
            && Storage::disk($document->pdf_disk)->exists($document->pdf_path);
    }
}
