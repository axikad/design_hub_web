<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SellerKycDocument extends Model
{
    protected $fillable = ['public_id', 'seller_profile_id', 'document_type', 'private_disk', 'encrypted_path', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'verification_status', 'uploaded_at'];
    protected function casts(): array { return ['size_bytes' => 'integer', 'uploaded_at' => 'datetime']; }
    protected static function booted(): void { static::creating(fn (self $document) => $document->public_id ??= 'kyc_doc_'.Str::lower(Str::random(16))); }
    public function getRouteKeyName(): string { return 'public_id'; }
    public function sellerProfile(): BelongsTo { return $this->belongsTo(SellerProfile::class); }
}
