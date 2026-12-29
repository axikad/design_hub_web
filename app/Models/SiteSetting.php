<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class SiteSetting extends Model
{
    protected $attributes = [
        'seller_payouts_enabled' => false,
        'referral_program_enabled' => false,
        'buyer_referral_basis_points' => 250,
        'seller_referral_basis_points' => 250,
        'platform_commission_basis_points' => 2000,
        'gst_seller_commission_basis_points' => 2000,
        'non_gst_seller_commission_basis_points' => 1500,
        'creator_share_basis_points' => 8000,
        'tdh_margin_basis_points' => 2000,
        'image_search_similarity' => 85,
        'duplicate_image_similarity' => 95,
        'otp_test_mode_enabled' => false,
        'whatsapp_otp_enabled' => false,
        'whatsapp_kyc_enabled' => false,
        'whatsapp_kyc_template' => 'tdh_kyc_review_alert',
        'whatsapp_kyc_language' => 'en',
        'whatsapp_otp_template_language' => 'en',
        'whatsapp_api_version' => 'v24.0',
        'gstzen_enabled' => false,
        'firebase_notifications_enabled' => false,
        'earning_hold_days' => 7,
        'minimum_withdrawal_paise' => 50000,
        'buyer_gst_enabled' => true,
        'buyer_gst_basis_points' => 1800,
        'creator_gst_enabled' => true,
        'creator_gst_basis_points' => 1800,
        'creator_supply_sac' => '997333',
        'tdh_tax_state_code' => '24',
        'tdh_supply_sac' => '997333',
        'commission_gst_enabled' => false,
        'commission_gst_basis_points' => 0,
        'tds_enabled' => false,
        'tds_basis_points' => 0,
        'gst_tcs_enabled' => false,
        'gst_tcs_basis_points' => 0,
    ];

    protected $fillable = [
        'name',
        'tagline',
        'logo_path',
        'favicon_path',
        'seo_title',
        'play_store_url',
        'app_store_url',
        'seo_description',
        'seo_keywords',
        'default_registration_role_id',
        'default_mobile_registration_role_id',
        'image_search_similarity',
        'duplicate_image_similarity',
        'otp_test_mode_enabled',
        'otp_test_code',
        'whatsapp_otp_enabled',
        'whatsapp_kyc_enabled',
        'whatsapp_kyc_recipient',
        'whatsapp_kyc_recipients',
        'whatsapp_kyc_template',
        'whatsapp_kyc_language',
        'whatsapp_access_token',
        'whatsapp_phone_number_id',
        'whatsapp_otp_template_name',
        'whatsapp_otp_template_language',
        'whatsapp_api_version',
        'gstzen_enabled',
        'gstzen_api_token',
        'firebase_notifications_enabled',
        'firebase_service_account',
        'firebase_project_id',
        'contact_us_settings',
        'seller_payouts_enabled',
        'referral_program_enabled',
        'buyer_referral_basis_points',
        'seller_referral_basis_points',
        'platform_commission_basis_points',
        'gst_seller_commission_basis_points',
        'non_gst_seller_commission_basis_points',
        'creator_share_basis_points',
        'tdh_margin_basis_points',
        'earning_hold_days',
        'minimum_withdrawal_paise',
        'buyer_gst_enabled',
        'buyer_gst_basis_points',
        'creator_gst_enabled',
        'creator_gst_basis_points',
        'creator_supply_sac',
        'tdh_tax_state_code',
        'tdh_legal_name',
        'tdh_trade_name',
        'tdh_gstin',
        'tdh_tax_address_line_1',
        'tdh_tax_address_line_2',
        'tdh_tax_city',
        'tdh_tax_postal_code',
        'tdh_supply_sac',
        'tdh_invoice_email',
        'tdh_invoice_website',
        'tdh_cin',
        'tdh_udyam_number',
        'tdh_authorized_signatory',
        'tdh_invoice_footer_note',
        'commission_gst_enabled',
        'commission_gst_basis_points',
        'tds_enabled',
        'tds_basis_points',
        'gst_tcs_enabled',
        'gst_tcs_basis_points',
    ];

    protected function casts(): array
    {
        return [
            'image_search_similarity' => 'integer',
            'duplicate_image_similarity' => 'integer',
            'otp_test_mode_enabled' => 'boolean',
            'otp_test_code' => 'encrypted',
            'whatsapp_otp_enabled' => 'boolean',
            'whatsapp_kyc_enabled' => 'boolean',
            'whatsapp_kyc_recipient' => 'encrypted',
            'whatsapp_kyc_recipients' => 'encrypted:array',
            'whatsapp_access_token' => 'encrypted',
            'gstzen_enabled' => 'boolean',
            'gstzen_api_token' => 'encrypted',
            'firebase_notifications_enabled' => 'boolean',
            'firebase_service_account' => 'encrypted:array',
            'contact_us_settings' => 'array',
            'seller_payouts_enabled' => 'boolean',
            'referral_program_enabled' => 'boolean',
            'buyer_referral_basis_points' => 'integer',
            'seller_referral_basis_points' => 'integer',
            'platform_commission_basis_points' => 'integer',
            'gst_seller_commission_basis_points' => 'integer',
            'non_gst_seller_commission_basis_points' => 'integer',
            'creator_share_basis_points' => 'integer',
            'tdh_margin_basis_points' => 'integer',
            'earning_hold_days' => 'integer',
            'minimum_withdrawal_paise' => 'integer',
            'buyer_gst_enabled' => 'boolean',
            'buyer_gst_basis_points' => 'integer',
            'creator_gst_enabled' => 'boolean',
            'creator_gst_basis_points' => 'integer',
            'commission_gst_enabled' => 'boolean',
            'commission_gst_basis_points' => 'integer',
            'tds_enabled' => 'boolean',
            'tds_basis_points' => 'integer',
            'gst_tcs_enabled' => 'boolean',
            'gst_tcs_basis_points' => 'integer',
        ];
    }

    /** @return list<string> */
    public function kycAlertRecipients(): array
    {
        // Existing installations have a single encrypted number until the first list save.
        return $this->whatsapp_kyc_recipients
            ?? (filled($this->whatsapp_kyc_recipient) ? [$this->whatsapp_kyc_recipient] : []);
    }

    public static function current(): self
    {
        return Cache::remember('site_settings.current', 3600, function () {
            $existing = static::query()->oldest('id')->first();

            if ($existing) {
                return $existing;
            }

            return static::query()->create([
                'name' => 'Textile Design Hub',
            ]);
        });
    }

    public static function forgetCache(): void
    {
        Cache::forget('site_settings.current');
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? '/storage/'.$this->logo_path : null;
    }

    public function faviconUrl(): ?string
    {
        return $this->favicon_path ? '/storage/'.$this->favicon_path : null;
    }

    public function defaultRegistrationRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'default_registration_role_id');
    }

    public function defaultMobileRegistrationRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'default_mobile_registration_role_id');
    }

    /** @return array{playStoreUrl: string|null, appStoreUrl: string|null} */
    public function toAppStores(): array
    {
        return [
            'playStoreUrl' => $this->play_store_url,
            'appStoreUrl' => $this->app_store_url,
        ];
    }

    /** @return array{name: string, tagline: string, logoUrl: string|null, faviconUrl: string|null} */
    public function toBranding(): array
    {
        return [
            'name' => $this->name,
            'tagline' => $this->tagline ?: 'Digital Textile Marketplace',
            'logoUrl' => $this->logoUrl(),
            'faviconUrl' => $this->faviconUrl(),
        ];
    }

    /** @return array{title: string, description: string, keywords: string} */
    public function toSeo(): array
    {
        return [
            'title' => $this->seo_title ?: 'Textile Design Hub – Machine Embroidery Designs',
            'description' => $this->seo_description ?: 'Discover, buy and sell premium machine embroidery designs, saree borders, bridal motifs, and multi-format stitch files.',
            'keywords' => $this->seo_keywords ?: 'textile designs, embroidery designs, machine embroidery, saree designs, stitch files',
        ];
    }
}
