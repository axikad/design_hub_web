<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SellerProfile extends Model
{
    protected $fillable = [
        'user_id', 'seller_type', 'legal_name', 'business_name', 'pan_encrypted', 'pan_last_four',
        'pan_verification_status', 'birth_or_incorporation_date', 'tax_state_code', 'gst_registered',
        'gstin', 'gstin_verification_status', 'address_encrypted', 'kyc_status', 'kyc_submitted_at',
        'kyc_verified_at', 'kyc_rejected_at', 'review_note', 'kyc_section_reviews', 'reviewed_by', 'provider',
        'provider_reference', 'agreement_version', 'agreement_accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'pan_encrypted' => 'encrypted',
            'address_encrypted' => 'encrypted:array',
            'birth_or_incorporation_date' => 'date:Y-m-d',
            'gst_registered' => 'boolean',
            'kyc_section_reviews' => 'array',
            'kyc_submitted_at' => 'datetime', 'kyc_verified_at' => 'datetime',
            'kyc_rejected_at' => 'datetime', 'agreement_accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function payoutAccount(): HasOne
    {
        return $this->hasOne(SellerPayoutAccount::class);
    }

    public function payoutChangeRequests(): HasMany
    {
        return $this->hasMany(SellerPayoutChangeRequest::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SellerKycDocument::class);
    }

    public function invoiceAuthorizations(): HasMany
    {
        return $this->hasMany(CreatorInvoiceAuthorization::class);
    }

    public function currentInvoiceAuthorization(): HasOne
    {
        return $this->hasOne(CreatorInvoiceAuthorization::class)->latestOfMany();
    }

    public function events(): HasMany
    {
        return $this->hasMany(SellerKycEvent::class)->latest('id');
    }
}
