<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteSettingManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_registration_role_dropdown_always_has_a_safe_marketplace_role(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.site.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/site')
                ->where('settings.duplicateImageSimilarity', 95)
                ->has('mobileRegistrationRoles', 1)
                ->where('mobileRegistrationRoles.0.slug', 'marketplace_user'));

        $marketplaceRole = Role::query()->where('slug', 'marketplace_user')->firstOrFail();
        $this->assertTrue($marketplaceRole->hasPermission('dashboard.read'));
        $this->assertTrue($marketplaceRole->hasPermission('marketplace.manage_own'));
    }

    public function test_whatsapp_credentials_are_encrypted_and_never_returned_to_the_settings_page(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->superAdmin()->create();
        $websiteRole = Role::query()->where('slug', 'staff')->firstOrFail();
        $mobileRole = Role::query()->where('slug', 'marketplace_user')->firstOrFail();

        $play = 'https://play.google.com/store/apps/details?id=com.surya.designhub';
        $apple = 'https://apps.apple.com/in/app/textile-design-hub/id6844517682';
        $input = [
            'playStoreUrl' => $play,
            'appStoreUrl' => $apple,
            'name' => 'Textile Design Hub',
            'tagline' => 'Digital Textile Marketplace',
            'seoTitle' => 'Premium textile designs',
            'seoDescription' => 'Discover premium textile and machine embroidery design files from verified creators.',
            'seoKeywords' => 'textile designs, embroidery designs',
            'defaultRegistrationRoleId' => $websiteRole->id,
            'defaultMobileRegistrationRoleId' => $mobileRole->id,
            'imageSearchSimilarity' => 85,
            'duplicateImageSimilarity' => 95,
            'otpTestModeEnabled' => true,
            'otpTestCode' => '5678',
            'whatsappOtpEnabled' => true,
            'whatsappBusinessToken' => 'secret-business-token',
            'whatsappPhoneNumberId' => '1234567890',
            'whatsappOtpTemplateName' => 'designhub_login_otp',
            'whatsappOtpTemplateLanguage' => 'en_US',
            'whatsappApiVersion' => 'v24.0',
            'gstzenEnabled' => false,
        ];
        $this->actingAs($admin)->post(route('admin.settings.site.update'), [
            ...$input,
            'playStoreUrl' => 'https://play.google.com.example.org/store/apps/details?id=com.surya.designhub',
            'appStoreUrl' => 'http://apps.apple.com/in/app/id6844517682',
        ])->assertSessionHasErrors(['playStoreUrl', 'appStoreUrl']);

        $this->post(route('admin.settings.site.update'), $input)
            ->assertRedirect(route('admin.settings.site.edit'))
            ->assertSessionHasNoErrors();

        $setting = SiteSetting::query()->firstOrFail();
        $this->assertTrue($setting->whatsapp_otp_enabled);
        $this->assertTrue($setting->otp_test_mode_enabled);
        $this->assertSame('5678', $setting->otp_test_code);
        $this->assertNotSame('5678', DB::table('site_settings')->where('id', $setting->id)->value('otp_test_code'));
        $this->assertSame('secret-business-token', $setting->whatsapp_access_token);
        $this->assertNotSame('secret-business-token', DB::table('site_settings')->where('id', $setting->id)->value('whatsapp_access_token'));
        $this->assertSame('Digital Textile Marketplace', $setting->tagline);
        $this->assertSame('Premium textile designs', $setting->seo_title);
        $this->getJson('/api/v1/site-configuration')
            ->assertOk()
            ->assertJsonPath('data.appStores.playStoreUrl', $play)
            ->assertJsonPath('data.appStores.appStoreUrl', $apple);

        $this->actingAs($admin)
            ->get(route('admin.settings.site.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.playStoreUrl', $play)
                ->where('settings.appStoreUrl', $apple)
                ->where('settings.whatsappOtpEnabled', true)
                ->where('settings.otpTestModeEnabled', true)
                ->where('settings.otpTestCodeConfigured', true)
                ->missing('settings.otpTestCode')
                ->where('settings.whatsappTokenConfigured', true)
                ->missing('settings.whatsappBusinessToken'));
    }
}
