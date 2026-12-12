<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerPayoutAccount extends Model
{
    protected $fillable = ['seller_profile_id', 'account_holder_name', 'account_number_encrypted', 'account_number_last_four', 'ifsc_encrypted', 'bank_name', 'upi_id_encrypted', 'verification_status', 'provider_reference', 'verified_at'];

    protected function casts(): array
    {
        return ['account_number_encrypted' => 'encrypted', 'ifsc_encrypted' => 'encrypted', 'upi_id_encrypted' => 'encrypted', 'verified_at' => 'datetime'];
    }

    public function sellerProfile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class);
    }
}
