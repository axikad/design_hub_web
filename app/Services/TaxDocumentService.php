<?php

namespace App\Services;

use App\Models\CatalogPurchase;
use App\Models\FolderPurchase;
use App\Models\Purchase;
use App\Models\SiteSetting;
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
        $settings = SiteSetting::current();
        $documentType = 'invoice';

        $document = DB::transaction(function () use ($purchase, $purchaseType, $item, $paymentOrder, $settings, $documentType): TaxDocument {
            $existing = TaxDocument::query()
                ->where('purchase_type', $purchaseType)
                ->where('purchase_id', $purchase->id)
                ->where('payment_environment', $purchase->payment_environment)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $number = $this->numbers->next(
                $documentType,
                'platform',
                null,
                $purchase->payment_environment,
                $purchase->purchased_at,
            );
            $buyerBilling = $paymentOrder?->buyer_billing_snapshot ?? [];

            return TaxDocument::query()->create([
                'document_type' => $documentType,
                'issuer_type' => 'platform',
                'document_number' => $number['number'],
                'financial_year' => $number['financialYear'],
                'payment_environment' => $purchase->payment_environment,
                'purchase_type' => $purchaseType,
                'purchase_id' => $purchase->id,
                'payment_order_id' => $paymentOrder?->id,
                'buyer_id' => $purchase->buyer_id,
                'issuer_user_id' => null,
                'currency' => $purchase->currency,
                'issuer_snapshot' => $this->issuerSnapshot($settings),
                'recipient_snapshot' => $this->recipientSnapshot($purchase->buyer, $buyerBilling),
                'item_snapshot' => [
                    'type' => $purchaseType,
                    'id' => $item->public_id,
                    'name' => $purchaseType === 'design' ? $item->display_name : $item->name,
                    'quantity' => 1,
                    'sac' => (string) ($settings->tdh_supply_sac ?? '997333'),
                ],
                'tax_snapshot' => $this->taxSnapshot($paymentOrder),
                'payment_snapshot' => [
                    'purchaseId' => $purchase->public_id,
                    'paymentOrderId' => $paymentOrder?->public_id,
                    'razorpayOrderId' => $paymentOrder?->razorpay_order_id,
                    'razorpayPaymentId' => $purchase->razorpay_payment_id,
                    'environment' => $purchase->payment_environment,
                    'pricingModelVersion' => $paymentOrder?->pricing_model_version,
                    'pricing' => $paymentOrder?->pricing_snapshot,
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

        if ($document->issuer_type === 'platform' && $document->status !== 'issued') {
            $document->update([
                'issuer_snapshot' => $this->issuerSnapshot($settings),
                'item_snapshot' => [
                    ...($document->item_snapshot ?? []),
                    'sac' => (string) ($settings->tdh_supply_sac ?? '997333'),
                ],
            ]);
        }

        if ($document->status === 'issued' && $this->storedPdfExists($document)) {
            return $document;
        }

        return $this->render($document);
    }

    public function render(TaxDocument $document): TaxDocument
    {
        try {
            $this->assertReadyToIssue($document);
            $issuedAt = $document->issued_at ?? now();
            $binary = Pdf::loadView('pdf.tax-document', ['document' => $document, 'issuedAt' => $issuedAt])
                ->setPaper('a4')
                ->output();
            $disk = 'local';
            $path = sprintf(
                'tax-documents/%s/%s/%s.pdf',
                $document->payment_environment,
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
                'issued_at' => $issuedAt,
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
    private function issuerSnapshot(SiteSetting $settings): array
    {
        return [
            'type' => 'platform',
            'id' => 'textile-design-hub',
            'name' => $settings->tdh_legal_name ?: ($settings->name ?: 'Textile Design Hub'),
            'tradeName' => $settings->tdh_trade_name ?: ($settings->name ?: 'Textile Design Hub'),
            'countryCode' => 'IN',
            'stateCode' => $settings->tdh_tax_state_code,
            'gstRegistered' => true,
            'gstin' => $settings->tdh_gstin,
            'addressLine1' => $settings->tdh_tax_address_line_1,
            'addressLine2' => $settings->tdh_tax_address_line_2,
            'city' => $settings->tdh_tax_city,
            'postalCode' => $settings->tdh_tax_postal_code,
            'email' => $settings->tdh_invoice_email,
            'website' => $settings->tdh_invoice_website,
            'cin' => $settings->tdh_cin,
            'udyamNumber' => $settings->tdh_udyam_number,
            'authorizedSignatory' => $settings->tdh_authorized_signatory,
            'footerNote' => $settings->tdh_invoice_footer_note,
            'generatedBy' => 'Textile Design Hub',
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
            'supplierType' => 'platform',
            'supplierStateCode' => $order?->seller_state_code,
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

    private function assertReadyToIssue(TaxDocument $document): void
    {
        if ($document->issuer_type !== 'platform') {
            return;
        }

        $issuer = $document->issuer_snapshot ?? [];
        $required = ['name', 'gstin', 'stateCode', 'addressLine1', 'city', 'postalCode'];
        $missing = collect($required)->filter(fn (string $key): bool => blank($issuer[$key] ?? null));

        if ($missing->isNotEmpty()) {
            throw new \RuntimeException('Configure the complete TDH GST invoice profile in Seller payments before issuing this invoice.');
        }
    }
}
