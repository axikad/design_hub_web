<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuyerBillingProfile extends Model
{
    protected $fillable = [
        'user_id',
        'country_code',
        'state_code',
        'has_gstin',
        'gstin',
        'gstin_verification_status',
        'legal_name',
        'trade_name',
        'address_line_1',
        'address_line_2',
        'city',
        'postal_code',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'has_gstin' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
