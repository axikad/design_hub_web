<?php

namespace Tests\Feature\Admin;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactUsSettingAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_update_contact_us_settings(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.contact-us.update'), [
                'pageEnabled' => true,
                'heading' => 'Talk to our team',
                'description' => 'Choose the support channel that works best for you.',
                'emailEnabled' => true,
                'email' => 'SUPPORT@EXAMPLE.COM',
                'phoneEnabled' => true,
                'phone' => '+91 98765 43210',
                'whatsappEnabled' => true,
                'whatsappNumber' => '919876543210',
                'addressEnabled' => true,
                'address' => 'Surat, Gujarat, India',
                'businessHours' => 'Monday to Saturday, 10 AM to 6 PM',
                'mapEnabled' => true,
                'mapUrl' => 'https://maps.google.com/?q=Surat',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = SiteSetting::current()->fresh()->contact_us_settings;

        $this->assertSame('Talk to our team', $settings['heading']);
        $this->assertSame('support@example.com', $settings['email']);
        $this->assertTrue($settings['whatsappEnabled']);
    }

    public function test_enabled_contact_action_requires_its_value(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.contact-us.edit'))
            ->put(route('admin.settings.contact-us.update'), [
                'pageEnabled' => true,
                'heading' => 'Contact us',
                'description' => 'Choose a support option to contact our team.',
                'emailEnabled' => true,
                'email' => '',
                'phoneEnabled' => false,
                'phone' => '',
                'whatsappEnabled' => false,
                'whatsappNumber' => '',
                'addressEnabled' => false,
                'address' => '',
                'businessHours' => '',
                'mapEnabled' => false,
                'mapUrl' => '',
            ])
            ->assertRedirect(route('admin.settings.contact-us.edit'))
            ->assertSessionHasErrors('email');
    }
}
