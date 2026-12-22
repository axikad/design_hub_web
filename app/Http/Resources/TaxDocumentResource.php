<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'documentType' => $this->document_type,
            'issuerType' => $this->issuer_type,
            'supplierName' => $this->issuer_snapshot['tradeName'] ?? $this->issuer_snapshot['name'] ?? null,
            'documentNumber' => $this->document_number,
            'financialYear' => $this->financial_year,
            'paymentEnvironment' => $this->payment_environment,
            'isTestMode' => $this->payment_environment === 'test',
            'purchaseType' => $this->purchase_type,
            'purchaseId' => $this->payment_snapshot['purchaseId'] ?? null,
            'item' => $this->item_snapshot,
            'currency' => $this->currency,
            'subtotalPaise' => $this->subtotal_paise,
            'cgstPaise' => $this->cgst_paise,
            'sgstPaise' => $this->sgst_paise,
            'igstPaise' => $this->igst_paise,
            'totalPaise' => $this->total_paise,
            'status' => $this->status,
            'issuedAt' => $this->issued_at?->utc()->toIso8601String(),
            'downloadAvailable' => $this->status === 'issued' && filled($this->pdf_path),
        ];
    }
}
