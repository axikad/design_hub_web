<?php

namespace Tests\Feature\Api;

use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactUsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_us_endpoint_is_public_and_returns_enabled_actions(): void
    {
        SiteSetting::current()->update(['contact_us_settings' => [
            'pageEnabled' => true,
            'heading' => 'Contact Textile Design Hub',
            'description' => 'Our support team is ready to help with your account.',
            'emailEnabled' => true,
            'email' => 'support@designshub.org',
            'phoneEnabled' => true,
            'phone' => '+91 98765 43210',
            'whatsappEnabled' => true,
            'whatsappNumber' => '919876543210',
            'addressEnabled' => true,
            'address' => 'Surat, Gujarat, India',
            'businessHours' => 'Monday to Saturday',
            'mapEnabled' => true,
            'mapUrl' => 'https://maps.google.com/?q=Surat',
        ]]);
        SiteSetting::forgetCache();

        $this->getJson('/api/v1/contact-us')
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.heading', 'Contact Textile Design Hub')
            ->assertJsonPath('data.email.actionUrl', 'mailto:support@designshub.org')
            ->assertJsonPath('data.phone.actionUrl', 'tel:+919876543210')
            ->assertJsonPath('data.whatsapp.actionUrl', 'https://wa.me/919876543210')
            ->assertJsonPath('data.map.actionUrl', 'https://maps.google.com/?q=Surat');
    }

    public function test_disabled_actions_do_not_expose_stored_contact_values(): void
    {
        SiteSetting::current()->update(['contact_us_settings' => [
            'emailEnabled' => false,
            'email' => 'private@example.com',
            'phoneEnabled' => false,
            'phone' => '+91 99999 99999',
        ]]);
        SiteSetting::forgetCache();

        $this->getJson('/api/v1/contact-us')
            ->assertOk()
            ->assertJsonPath('data.email.enabled', false)
            ->assertJsonPath('data.email.value', null)
            ->assertJsonPath('data.phone.enabled', false)
            ->assertJsonPath('data.phone.value', null);
    }
}
