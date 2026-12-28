<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SellerPayoutChangeRequest extends Model
{
    protected $hidden = ['previous_payout_record'];

    protected $fillable = [
        'public_id', 'seller_profile_id', 'account_holder_name', 'account_number_encrypted',
        'account_number_last_four', 'ifsc_encrypted', 'bank_name', 'upi_id_encrypted', 'private_disk', 'encrypted_path',
        'original_name', 'mime_type', 'size_bytes', 'sha256', 'status', 'review_note',
        'reviewed_by', 'submitted_at', 'reviewed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_payout_record' => 'encrypted:array',
            'account_number_encrypted' => 'encrypted',
            'ifsc_encrypted' => 'encrypted',
            'upi_id_encrypted' => 'encrypted',
            'size_bytes' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $request) => $request->public_id ??= 'payout_change_'.Str::lower(Str::random(16)));
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function sellerProfile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
