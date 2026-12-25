<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RazorpaySetting extends Model
{
    protected $hidden = ['test_credentials', 'live_credentials'];

    protected function casts(): array
    {
        return [
            'test_credentials' => 'encrypted:array',
            'live_credentials' => 'encrypted:array',
            'revision' => 'integer',
        ];
    }
}
