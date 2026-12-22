<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CreatorSettlementDocument extends Model
{
    protected $fillable = [
        'public_id', 'seller_id', 'creator_invoice_authorization_id', 'withdrawal_id',
        'document_type', 'document_number', 'financial_year', 'period_start', 'period_end', 'batch_number',
        'currency', 'payment_environment', 'issuer_snapshot_encrypted', 'recipient_snapshot_encrypted',
        'tax_snapshot', 'subtotal_paise', 'cgst_paise', 'sgst_paise', 'igst_paise', 'total_paise',
        'status', 'pdf_disk', 'pdf_path', 'pdf_sha256', 'generation_error', 'generated_at',
        'approved_at', 'approved_by', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'batch_number' => 'integer',
            'issuer_snapshot_encrypted' => 'encrypted:array',
            'recipient_snapshot_encrypted' => 'encrypted:array',
            'tax_snapshot' => 'array',
            'subtotal_paise' => 'integer',
            'cgst_paise' => 'integer',
            'sgst_paise' => 'integer',
            'igst_paise' => 'integer',
            'total_paise' => 'integer',
            'generated_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $document) => $document->public_id ??= 'creator_settlement_'.Str::lower(Str::random(16)));
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function authorization(): BelongsTo
    {
        return $this->belongsTo(CreatorInvoiceAuthorization::class, 'creator_invoice_authorization_id');
    }

    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(Withdrawal::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreatorSettlementDocumentItem::class);
    }

    public function isDownloadable(): bool
    {
        return in_array($this->status, ['issued', 'pending_review', 'approved'], true) && filled($this->pdf_path);
    }
}
