<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UserNotification extends Model
{
    protected $fillable = [
        'public_id',
        'user_id',
        'notification_template_id',
        'event_key',
        'title',
        'body',
        'route',
        'data',
        'read_at',
        'pushed_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'pushed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (UserNotification $notification) {
            if (! $notification->public_id) {
                $notification->public_id = 'notification_'.Str::lower(Str::random(16));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'notification_template_id');
    }
}
