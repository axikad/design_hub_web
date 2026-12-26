<?php

namespace App\Models;

use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Design extends Model
{
    public const PUBLICATION_DRAFT = 'draft';

    public const PUBLICATION_PUBLISHED = 'published';

    protected $appends = ['display_name'];

    protected $fillable = [
        'public_id',
        'user_id',
        'design_type_id',
        'design_file_type_id',
        'machine_id',
        'machine_type_id',
        'category_id',
        'show_price',
        'publish_date',
        'publication_status',
        'details',
        'images',
        'files',
        'title',
        'price_paise',
        'size',
        'color',
        'sequence_type',
        'preview_path',
        'stitch_path',
        'file_name',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
            'price_paise' => 'integer',
            'show_price' => 'boolean',
            'sequence_type' => 'decimal:2',
            'publish_date' => 'date:Y-m-d',
            'details' => 'array',
            'images' => 'array',
            'files' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Design $design) {
            if (! $design->public_id) {
                $design->public_id = 'design_'.Str::lower(Str::random(12));
            }

            if ($design->publish_date === null) {
                $design->publish_date = now(config('designhub.marketplace_timezone'))->toDateString();
            }
            $design->publication_alert_pending = $design->publication_status === self::PUBLICATION_PUBLISHED;
        });
        static::updating(function (Design $design) {
            if ($design->isDirty('publication_status')) {
                $design->publication_alert_pending = $design->publication_status === self::PUBLICATION_PUBLISHED;
            }
        });
        static::saved(function (Design $design) {
            if ($design->publication_alert_pending && $design->isDirty(['publication_status', 'publish_date'])) {
                app(NotificationService::class)->publishIfDue($design);
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DesignType::class, 'design_type_id');
    }

    public function fileType(): BelongsTo
    {
        return $this->belongsTo(DesignFileType::class, 'design_file_type_id');
    }

    public function machineType(): BelongsTo
    {
        return $this->belongsTo(MachineType::class, 'machine_type_id', 'public_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(DesignVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    public function imageFingerprints(): HasMany
    {
        return $this->hasMany(DesignImageFingerprint::class)->orderBy('image_index');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(DesignReport::class);
    }

    public function scopeListed($query)
    {
        return $query->whereNull('deleted_at');
    }

    public function scopePublished($query, ?string $date = null)
    {
        $date ??= now(config('designhub.marketplace_timezone'))->toDateString();

        return $query
            ->where('publication_status', self::PUBLICATION_PUBLISHED)
            ->whereDate('publish_date', '<=', $date);
    }

    public function scopeScheduledFor($query, string $date)
    {
        return $query
            ->where('publication_status', self::PUBLICATION_PUBLISHED)
            ->whereDate('publish_date', $date);
    }

    public function scopeForUserMachines($query, ?User $user)
    {
        if ($user === null) {
            return $query;
        }

        $user->loadMissing('machines:id,public_id');
        $machineIds = $user->machines->pluck('public_id');

        if ($machineIds->isEmpty()) {
            return $query;
        }

        return $query->where(function ($machineFilter) use ($machineIds) {
            $machineFilter
                ->whereHas('machine', fn ($machineQuery) => $machineQuery->whereIn('machines.public_id', $machineIds))
                ->orWhere(function ($legacyQuery) use ($machineIds) {
                    $legacyQuery
                        ->whereNull('machine_id')
                        ->whereHas(
                            'machineType.machine',
                            fn ($machineQuery) => $machineQuery->whereIn('machines.public_id', $machineIds),
                        );
                });
        });
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->formatDisplayName($this->file_name, true));
    }

    public function displayNameFor(?string $originalFileName): string
    {
        return $this->formatDisplayName($originalFileName, false);
    }

    private function formatDisplayName(?string $originalFileName, bool $preferSelected): string
    {
        $selected = ltrim(trim((string) $this->fileType?->extension), '.');
        $actual = pathinfo(trim((string) $originalFileName), PATHINFO_EXTENSION);
        $extension = $preferSelected ? ($selected ?: $actual) : ($actual ?: $selected);
        $title = trim($this->title);
        if ($extension === '') {
            return $title;
        }

        // A title may already include the selected format, the original filename suffix, or both.
        $suffixes = array_filter([$selected, $actual, pathinfo((string) $this->file_name, PATHINFO_EXTENSION)]);
        $pattern = implode('|', array_map(fn ($suffix) => preg_quote($suffix, '/'), $suffixes));
        $title = preg_replace('/(?:\.(?:'.$pattern.'))+$/i', '', $title);

        return $title.'.'.strtoupper($extension);
    }
}
