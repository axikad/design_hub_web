<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TaxDocument extends Model
{
    protected $fillable = [
        'public_id', 'document_type', 'issuer_type', 'document_number', 'financial_year', 'payment_environment',
        'purchase_type', 'purchase_id', 'payment_order_id', 'buyer_id', 'issuer_user_id',
        'currency', 'issuer_snapshot', 'recipient_snapshot', 'item_snapshot', 'tax_snapshot',
        'payment_snapshot', 'subtotal_paise', 'cgst_paise', 'sgst_paise', 'igst_paise',
        'total_paise', 'status', 'pdf_disk', 'pdf_path', 'pdf_sha256', 'generation_error',
        'issued_at', 'replaced_by_id',
    ];

    protected function casts(): array
    {
        return [
            'issuer_snapshot' => 'array',
            'recipient_snapshot' => 'array',
            'item_snapshot' => 'array',
            'tax_snapshot' => 'array',
            'payment_snapshot' => 'array',
            'subtotal_paise' => 'integer',
            'cgst_paise' => 'integer',
            'sgst_paise' => 'integer',
            'igst_paise' => 'integer',
            'total_paise' => 'integer',
            'issued_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TaxDocument $document): void {
            $document->public_id ??= 'invoice_'.Str::lower(Str::random(16));
        });
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issuer_user_id');
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'id' => $this->public_id,
            'number' => $this->document_number,
            'paymentEnvironment' => $this->payment_environment,
            'isTestMode' => $this->payment_environment === 'test',
            'status' => $this->status,
            'issuedAt' => $this->issued_at?->utc()->toIso8601String(),
            'downloadAvailable' => $this->status === 'issued' && filled($this->pdf_path),
        ];
    }
}
