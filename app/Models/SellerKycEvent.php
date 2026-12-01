<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerKycEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['seller_profile_id', 'actor_id', 'event_type', 'from_status', 'to_status', 'note', 'metadata', 'created_at'];
    protected function casts(): array { return ['metadata' => 'array', 'created_at' => 'datetime']; }
    public function profile(): BelongsTo { return $this->belongsTo(SellerProfile::class, 'seller_profile_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}
