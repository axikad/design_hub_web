<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $attributes = [
        'status' => 'active',
    ];

    protected $fillable = [
        'public_id',
        'role_id',
        'referrer_id',
        'name',
        'country_code',
        'mobile_number',
        'phone_key',
        'tax_state_code',
        'gst_registered',
        'gstin',
        'email',
        'avatar_path',
        'password',
        'allow_otp_login',
        'allow_password_login',
        'seller_settlement_mode',
        'status',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'allow_otp_login' => 'boolean',
            'allow_password_login' => 'boolean',
            'gst_registered' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (! $user->public_id) {
                $user->public_id = 'user_'.Str::lower(Str::random(12));
            }
        });
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referrer_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(self::class, 'referrer_id');
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(UserDeviceToken::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function referralRewards(): HasMany
    {
        return $this->hasMany(ReferralReward::class, 'referrer_id');
    }

    public function designs(): HasMany
    {
        return $this->hasMany(Design::class);
    }

    public function submittedDesignReports(): HasMany
    {
        return $this->hasMany(DesignReport::class, 'reporter_id');
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(Upload::class);
    }

    public function savedDesigns(): HasMany
    {
        return $this->hasMany(SavedDesign::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'buyer_id');
    }

    public function folderPurchases(): HasMany
    {
        return $this->hasMany(FolderPurchase::class, 'buyer_id');
    }

    public function catalogPurchases(): HasMany
    {
        return $this->hasMany(CatalogPurchase::class, 'buyer_id');
    }

    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    public function catalogs(): HasMany
    {
        return $this->hasMany(Catalog::class);
    }

    public function buyerBillingProfile(): HasOne
    {
        return $this->hasOne(BuyerBillingProfile::class);
    }

    public function sellerProfile(): HasOne
    {
        return $this->hasOne(SellerProfile::class);
    }

    public function saleEarnings(): HasMany
    {
        return $this->hasMany(SaleEarning::class, 'seller_id');
    }

    public function sellerLedgerEntries(): HasMany
    {
        return $this->hasMany(SellerLedgerEntry::class, 'seller_id');
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class, 'seller_id');
    }

    public function creatorSettlementDocuments(): HasMany
    {
        return $this->hasMany(CreatorSettlementDocument::class, 'seller_id');
    }

    public function machines(): BelongsToMany
    {
        return $this->belongsToMany(Machine::class)
            ->withTimestamps()
            ->orderBy('machines.sort_order')
            ->orderBy('machines.name');
    }

    public function isSuperAdmin(): bool
    {
        $this->loadMissing('role');

        return $this->role?->isSuperAdmin() === true;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $this->loadMissing('role');

        return $this->role?->hasPermission($permission) ?? false;
    }

    public function canAccessPanel(): bool
    {
        return $this->hasPermission('dashboard.read');
    }

    public function mustScopeMarketplaceContentToSelf(): bool
    {
        if ($this->isSuperAdmin()) {
            return false;
        }

        $this->loadMissing('role');

        return $this->role?->hasPermission('marketplace.manage_own') ?? false;
    }

    public function ownerKey(): ?string
    {
        if ($this->country_code === null || $this->mobile_number === null) {
            return null;
        }

        return $this->country_code.$this->mobile_number;
    }

    public function toMobileArray(): array
    {
        $this->loadMissing('role.permissions', 'machines', 'buyerBillingProfile', 'referrer');

        $permissions = $this->isSuperAdmin()
            ? Permission::query()->where('is_active', true)->pluck('slug')->values()->all()
            : ($this->role?->permissions
                ->where('is_active', true)
                ->pluck('slug')
                ->values()
                ->all() ?? []);

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->email,
            'avatarUri' => $this->avatar_path === null
                ? null
                : Storage::disk('public')->url($this->avatar_path),
            'countryCode' => $this->country_code,
            'mobileNumber' => $this->mobile_number,
            'referral' => [
                'code' => $this->mobile_number,
                'referredBy' => $this->referrer === null ? null : [
                    'id' => $this->referrer->public_id,
                    'name' => $this->referrer->name,
                ],
            ],
            'role' => $this->role === null ? null : [
                'id' => $this->role->id,
                'name' => $this->role->name,
                'slug' => $this->role->slug,
            ],
            'permissions' => $permissions,
            'machineFilteringActive' => $this->machines->isNotEmpty(),
            'selectedMachineIds' => $this->machines->pluck('public_id')->values()->all(),
            'selectedMachines' => $this->machines
                ->sortBy([['sort_order', 'asc'], ['name', 'asc']])
                ->map(fn (Machine $machine) => [
                    'id' => $machine->public_id,
                    'name' => $machine->name,
                    'imageUri' => $machine->imageUrl(),
                ])
                ->values()
                ->all(),
            'loginMethods' => [
                'otp' => (bool) $this->allow_otp_login,
                'password' => (bool) $this->allow_password_login,
            ],
            'sellerSettlementMode' => $this->seller_settlement_mode ?? 'manual',
            'taxProfile' => [
                'country' => 'IN',
                'stateCode' => $this->tax_state_code,
                'gstRegistered' => (bool) $this->gst_registered,
                'gstin' => $this->gstin,
            ],
            'buyerBillingProfile' => $this->buyerBillingProfile === null ? null : [
                'countryCode' => $this->buyerBillingProfile->country_code,
                'stateCode' => $this->buyerBillingProfile->state_code,
                'hasGstin' => (bool) $this->buyerBillingProfile->has_gstin,
                'gstin' => $this->buyerBillingProfile->gstin,
                'gstinVerificationStatus' => $this->buyerBillingProfile->gstin_verification_status,
                'legalName' => $this->buyerBillingProfile->legal_name,
                'tradeName' => $this->buyerBillingProfile->trade_name,
                'addressLine1' => $this->buyerBillingProfile->address_line_1,
                'addressLine2' => $this->buyerBillingProfile->address_line_2,
                'city' => $this->buyerBillingProfile->city,
                'postalCode' => $this->buyerBillingProfile->postal_code,
                'verifiedAt' => $this->buyerBillingProfile->verified_at?->toIso8601String(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function toAdminArray(): array
    {
        $this->loadMissing('role');

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->email,
            'avatarPath' => $this->avatar_path,
            'status' => $this->status,
            'lastLoginAt' => $this->last_login_at?->toIso8601String(),
            'countryCode' => $this->country_code ?? '+91',
            'mobileNumber' => $this->mobile_number ?? '',
            'roleId' => $this->role_id,
            'roleName' => $this->role?->name,
            'roleSlug' => $this->role?->slug,
            'allowOtpLogin' => (bool) $this->allow_otp_login,
            'allowPasswordLogin' => (bool) $this->allow_password_login,
            'hasPassword' => $this->password !== null,
            'sellerSettlementMode' => $this->seller_settlement_mode ?? 'manual',
            'taxStateCode' => $this->tax_state_code,
            'gstRegistered' => (bool) $this->gst_registered,
            'gstin' => $this->gstin,
        ];
    }

    public function usesAutomaticSettlement(): bool
    {
        return $this->seller_settlement_mode === 'automatic';
    }
}
