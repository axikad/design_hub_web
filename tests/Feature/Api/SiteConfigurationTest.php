<?php

namespace Tests\Feature\Api;

use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_site_configuration_returns_branding_and_seo(): void
    {
        SiteSetting::query()->create([
            'name' => 'My Design Market',
            'tagline' => 'Design without limits',
            'logo_path' => 'site/logo.png',
            'favicon_path' => 'site/favicon.png',
            'seo_title' => 'My Design Market SEO title',
            'seo_description' => 'A useful marketplace description that is suitable for search engine result pages.',
            'seo_keywords' => 'designs, embroidery, marketplace',
        ]);
        SiteSetting::forgetCache();

        $this->getJson('/api/v1/site-configuration')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=300, public')
            ->assertJsonPath('data.appStores.playStoreUrl', null)
            ->assertJsonPath('data.appStores.appStoreUrl', null)
            ->assertJsonPath('data.branding.name', 'My Design Market')
            ->assertJsonPath('data.branding.tagline', 'Design without limits')
            ->assertJsonPath('data.branding.logoUrl', url('/storage/site/logo.png'))
            ->assertJsonPath('data.branding.faviconUrl', route('api.v1.site-icon'))
            ->assertJsonPath('data.seo.title', 'My Design Market SEO title')
            ->assertJsonPath('data.seo.description', 'A useful marketplace description that is suitable for search engine result pages.')
            ->assertJsonPath('data.seo.keywords', 'designs, embroidery, marketplace');
    }

    public function test_existing_settings_receive_safe_frontend_fallbacks(): void
    {
        SiteSetting::query()->create(['name' => 'Existing Brand']);
        SiteSetting::forgetCache();

        $this->getJson('/api/v1/site-configuration')
            ->assertOk()
            ->assertJsonPath('data.branding.name', 'Existing Brand')
            ->assertJsonPath('data.branding.tagline', 'Digital Textile Marketplace')
            ->assertJsonPath('data.seo.title', 'Textile Design Hub – Machine Embroidery Designs');
    }

    public function test_site_icon_uses_the_uploaded_favicon_from_a_stable_url(): void
    {
        Storage::fake('public');
        $favicon = UploadedFile::fake()->image('favicon.png', 96, 96);
        $path = $favicon->store('site', 'public');

        SiteSetting::query()->create([
            'name' => 'Existing Brand',
            'favicon_path' => $path,
        ]);
        SiteSetting::forgetCache();

        $this->get('/api/v1/site-icon')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=86400, public');
    }
}
