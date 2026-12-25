<?php

namespace Tests\Feature\Admin;

use App\Models\Design;
use App\Models\PaymentOrder;
use App\Models\RazorpaySetting;
use App\Models\User;
use App\Services\MarketplacePaymentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RazorpaySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_test_keys_keeps_live_checkout_active(): void
    {
        config(['designhub.payment_environment' => 'live', 'designhub.razorpay_key_id' => 'rzp_live_existing']);
        Http::fake(['*' => Http::response(['entity' => 'collection', 'items' => []])]);
        $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('admin.settings.seller-payments.razorpay'), [
                'mode' => 'test', 'action' => 'save', 'revision' => 0,
                'keyId' => 'rzp_test_example', 'keySecret' => 'example-secret', 'currentPassword' => 'password',
            ])->assertSessionHas('success', 'Test credentials verified and saved. Checkout remains in Live mode.');

        $this->get(route('admin.settings.seller-payments.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('paymentEnvironment', 'live')
                ->where('razorpay.profiles.test.savedInAdmin', true)
                ->where('razorpay.profiles.live.savedInAdmin', false)
                ->where('razorpay.profiles.live.keyId', 'rzp_live_existing'));
    }

    public function test_a_pending_test_order_keeps_its_webhook_secret_after_switching_to_live(): void
    {
        config([
            'designhub.payment_environment' => 'test',
            'designhub.razorpay_key_id' => 'rzp_test_example',
            'designhub.razorpay_webhook_secret' => 'test-secret',
        ]);
        $settings = RazorpaySetting::findOrFail(1);
        $settings->active_mode = 'live';
        $settings->live_credentials = [
            'keyId' => 'rzp_live_example', 'keySecret' => 'live-key', 'webhookSecret' => 'live-secret',
        ];
        $settings->save();
        $design = Design::query()->create([
            'user_id' => User::factory()->create()->id, 'title' => 'Test design',
            'price_paise' => 10000, 'size' => '6 x 6', 'color' => 'Gold',
        ]);
        $order = PaymentOrder::query()->create([
            'buyer_id' => User::factory()->create()->id, 'design_id' => $design->id,
            'razorpay_order_id' => 'order_previous', 'amount_paise' => 10000, 'currency' => 'INR',
            'payment_environment' => 'test', 'status' => 'created',
        ]);
        $payload = json_encode([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_previous', 'order_id' => $order->razorpay_order_id,
                'amount' => 10000, 'currency' => 'INR', 'status' => 'authorized',
            ]]],
        ], JSON_THROW_ON_ERROR);
        foreach (['live-secret' => 400, 'test-secret' => 200] as $secret => $status) {
            $this->call('POST', '/api/v1/payments/webhook', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $payload, $secret),
            ], $payload)->assertStatus($status);
        }
        $this->assertSame('pending', $order->refresh()->status);
        $this->assertDatabaseHas('webhook_events', ['event_type' => 'payment.authorized', 'payment_environment' => 'test']);
    }

    public function test_super_admin_can_verify_save_and_activate_a_profile_without_exposing_secrets(): void
    {
        config(['designhub.payment_environment' => 'test', 'designhub.razorpay_key_id' => 'rzp_test_existing']);
        Http::fake(['https://api.razorpay.com/v1/orders*' => Http::response(['entity' => 'collection', 'items' => []])]);
        $this->actingAs(User::factory()->superAdmin()->create());
        $url = route('admin.settings.seller-payments.razorpay');
        $this->post($url, [
            'mode' => 'live', 'action' => 'save', 'revision' => 0,
            'keyId' => 'rzp_live_example', 'keySecret' => 'example-key-secret',
            'webhookSecret' => 'example-webhook-secret', 'currentPassword' => 'password',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $profile = RazorpaySetting::findOrFail(1);
        $this->assertStringNotContainsString('example-key-secret', $profile->getRawOriginal('live_credentials'));
        $this->assertStringNotContainsString('example-webhook-secret', $profile->getRawOriginal('live_credentials'));
        $this->assertSame('test', app(MarketplacePaymentSettings::class)->environment());
        $this->get(route('admin.settings.seller-payments.edit'))
            ->assertDontSee('example-key-secret')->assertDontSee('example-webhook-secret')
            ->assertInertia(fn (Assert $page) => $page
                ->where('razorpay.profiles.live.hasSecret', true)
                ->where('razorpay.profiles.live.savedInAdmin', true)
                ->where('razorpay.profiles.test.savedInAdmin', false)
                ->where('razorpay.profiles.live.hasWebhookSecret', true)
                ->missing('razorpay.profiles.live.keySecret')
                ->missing('razorpay.profiles.live.webhookSecret'));

        $switch = ['mode' => 'live', 'action' => 'activate', 'revision' => 1, 'currentPassword' => 'password'];
        $this->post($url, $switch)->assertSessionHasErrors('confirmation');
        $this->post($url, [...$switch, 'confirmation' => 'live'])->assertSessionHasNoErrors();
        $payments = app(MarketplacePaymentSettings::class);
        $this->assertSame('live', $payments->environment());
        $this->assertSame('rzp_live_example', $payments->razorpayCredentials()['keyId']);
        $this->assertSame('rzp_test_existing', $payments->razorpayCredentials('test')['keyId']);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === 'https://api.razorpay.com/v1/orders?count=1');

        $payload = '{"event":"payment.captured","payload":{"payment":{"entity":{"id":"pay_example","order_id":"order_unknown"}}}}';
        $this->call('POST', '/api/v1/payments/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $payload, 'example-webhook-secret'),
        ], $payload)->assertOk();
        $this->assertDatabaseHas('webhook_events', ['event_type' => 'payment.captured', 'payment_environment' => 'live']);
    }

    public function test_failed_verification_and_unauthorized_updates_cannot_change_settings(): void
    {
        Http::fake(['*' => Http::response([], 401)]);
        $url = route('admin.settings.seller-payments.razorpay');
        $data = [
            'mode' => 'live', 'action' => 'save', 'revision' => 0,
            'keyId' => 'rzp_live_example', 'keySecret' => 'bad-secret', 'currentPassword' => 'password',
        ];
        $this->actingAs(User::factory()->create())->post($url, $data)->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post($url, [...$data, 'currentPassword' => 'incorrect'])->assertSessionHasErrors('currentPassword');
        $this->post($url, $data)->assertSessionHasErrors('connection')->assertSessionMissing('_old_input.keySecret');
        $this->assertDatabaseHas('razorpay_settings', ['revision' => 0, 'live_credentials' => null, 'active_mode' => null]);
        Http::assertSentCount(1);
    }
}
