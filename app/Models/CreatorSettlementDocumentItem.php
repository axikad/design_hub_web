<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreatorSettlementDocumentItem extends Model
{
    protected $fillable = [
        'creator_settlement_document_id', 'sale_earning_id', 'item_type', 'item_public_id',
        'item_name', 'sac', 'supply_paise', 'cgst_paise', 'sgst_paise', 'igst_paise',
        'total_paise', 'earning_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'supply_paise' => 'integer',
            'cgst_paise' => 'integer',
            'sgst_paise' => 'integer',
            'igst_paise' => 'integer',
            'total_paise' => 'integer',
            'earning_snapshot' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CreatorSettlementDocument::class, 'creator_settlement_document_id');
    }

    public function earning(): BelongsTo
    {
        return $this->belongsTo(SaleEarning::class, 'sale_earning_id');
    }
}
