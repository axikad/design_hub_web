<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\SiteSetting;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class WhatsAppOtpDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabled_whatsapp_provider_sends_the_generated_otp_with_the_configured_template(): void
    {
        config([
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
            'designhub.otp_log_code' => false,
        ]);
        $machine = Machine::query()->create([
            'public_id' => 'embroidery',
            'name' => 'Embroidery',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $settings = SiteSetting::current();
        $settings->update([
            'whatsapp_otp_enabled' => true,
            'whatsapp_access_token' => 'secret-business-token',
            'whatsapp_phone_number_id' => '1234567890',
            'whatsapp_otp_template_name' => 'designhub_login_otp',
            'whatsapp_otp_template_language' => 'en_US',
            'whatsapp_api_version' => 'v24.0',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]], 200),
        ]);

        app(OtpService::class)->request('register', 'Test Seller', '+91', '9876543210', [$machine->public_id]);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://graph.facebook.com/v24.0/1234567890/messages'
                && $request->hasHeader('Authorization', 'Bearer secret-business-token')
                && $request['to'] === '919876543210'
                && $request['template']['name'] === 'designhub_login_otp'
                && $request['template']['language']['code'] === 'en_US'
                && $request['template']['components'][0]['parameters'][0]['text'] === '1234'
                && $request['template']['components'][1]['parameters'][0]['text'] === '1234';
        });

        $this->assertDatabaseHas('otp_challenges', ['phone_key' => '+919876543210']);
        $this->assertNotSame(
            'secret-business-token',
            DB::table('site_settings')->where('id', $settings->id)->value('whatsapp_access_token'),
        );
    }

    public function test_failed_whatsapp_delivery_does_not_leave_an_unusable_otp_challenge(): void
    {
        config([
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
        ]);
        $machine = Machine::query()->create([
            'public_id' => 'embroidery',
            'name' => 'Embroidery',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        SiteSetting::current()->update([
            'whatsapp_otp_enabled' => true,
            'whatsapp_access_token' => 'bad-token',
            'whatsapp_phone_number_id' => '1234567890',
            'whatsapp_otp_template_name' => 'designhub_login_otp',
            'whatsapp_otp_template_language' => 'en_US',
            'whatsapp_api_version' => 'v24.0',
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token', 'code' => 190]], 401),
        ]);

        try {
            app(OtpService::class)->request('register', 'Test Seller', '+91', '9876543210', [$machine->public_id]);
            $this->fail('WhatsApp delivery should have failed.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('WhatsApp could not send the verification code. Please try again.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('otp_challenges', ['phone_key' => '+919876543210']);
    }
}
