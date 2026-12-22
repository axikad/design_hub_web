<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DesignReport extends Model
{
    public const REASONS = [
        'copyright_infringement',
        'inappropriate_content',
        'misleading_listing',
        'fraud_suspicious',
        'other',
    ];

    public const STATUSES = ['pending', 'under_review', 'resolved', 'dismissed'];

    protected $fillable = [
        'public_id',
        'design_id',
        'reporter_id',
        'reason',
        'explanation',
        'status',
        'idempotency_key',
        'reviewed_by',
        'moderation_note',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DesignReport $report): void {
            $report->public_id ??= 'report_'.Str::lower(Str::random(12));
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function design(): BelongsTo
    {
        return $this->belongsTo(Design::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
