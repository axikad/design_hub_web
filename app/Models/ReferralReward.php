<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ReferralReward extends Model
{
    protected $fillable = [
        'public_id',
        'sale_earning_id',
        'referrer_id',
        'referred_user_id',
        'side',
        'basis_points',
        'amount_paise',
        'currency',
        'payment_environment',
        'status',
        'available_at',
        'calculation_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'basis_points' => 'integer',
            'amount_paise' => 'integer',
            'available_at' => 'datetime',
            'calculation_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReferralReward $reward): void {
            if (! $reward->public_id) {
                $reward->public_id = 'referral_'.Str::lower(Str::random(12));
            }
        });
    }

    public function saleEarning(): BelongsTo
    {
        return $this->belongsTo(SaleEarning::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(SellerLedgerEntry::class);
    }
}
