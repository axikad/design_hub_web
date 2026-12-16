<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CreatorInvoiceAuthorization extends Model
{
    protected $fillable = [
        'public_id', 'seller_profile_id', 'status', 'agreement_version', 'agreement_text_snapshot',
        'agreement_sha256', 'gst_snapshot_encrypted', 'signature_disk', 'signature_path',
        'signature_original_name', 'signature_mime_type', 'signature_size_bytes', 'signature_sha256',
        'signature_source', 'accepted_at', 'accepted_ip', 'accepted_user_agent', 'approved_at',
        'approved_by', 'revoked_at', 'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'gst_snapshot_encrypted' => 'encrypted:array',
            'signature_size_bytes' => 'integer',
            'accepted_at' => 'datetime',
            'approved_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $authorization) => $authorization->public_id ??= 'creator_auth_'.Str::lower(Str::random(16)));
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function sellerProfile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function hasSignature(): bool
    {
        return filled($this->signature_path) && filled($this->signature_sha256);
    }
}
