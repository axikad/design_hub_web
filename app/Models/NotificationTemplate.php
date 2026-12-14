<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationTemplate extends Model
{
    protected $fillable = [
        'event_key',
        'name',
        'title_template',
        'body_template',
        'allowed_variables',
        'route_template',
        'push_enabled',
        'in_app_enabled',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'allowed_variables' => 'array',
            'push_enabled' => 'boolean',
            'in_app_enabled' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }
}
