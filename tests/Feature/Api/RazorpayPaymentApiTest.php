<?php

namespace Tests\Feature\Api;

use App\Models\Design;
use App\Models\NotificationTemplate;
use App\Models\PaymentOrder;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\FirebaseNotificationService;
use App\Services\PrincipalResellerPricingService;
use App\Services\RazorpayPaymentService;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class RazorpayPaymentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_rolled_back_and_disabled_design_sales_do_not_notify_the_seller(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy($seller, 10000);
        $order = PaymentOrder::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'razorpay_order_id' => 'order_disabled',
            'amount_paise' => 10000,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'commission_basis_points' => 2000,
            'status' => 'pending',
        ]);
        $payment = [
            'id' => 'pay_disabled',
            'order_id' => $order->razorpay_order_id,
            'amount' => 10000,
            'currency' => 'INR',
            'status' => 'captured',
        ];
        $service = app(RazorpayPaymentService::class);
        DB::beginTransaction();
        try {
            $service->reconcileWebhookPayment($payment);
            $this->assertDatabaseCount('user_notifications', 0);
        } finally {
            DB::rollBack();
        }

        NotificationTemplate::query()->where('event_key', 'design_sold')->update(['is_enabled' => false]);
        $service->reconcileWebhookPayment($payment);
        $this->assertDatabaseHas('purchases', ['design_id' => $design->id, 'status' => 'paid']);
        $this->assertSame(0, $seller->appNotifications()->count());
        $this->assertSame('purchase_completed', $buyer->appNotifications()->sole()->event_key);
    }

    public function test_only_a_captured_design_payment_notifies_the_seller_once(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        NotificationTemplate::query()->where('event_key', 'design_sold')->update([
            'body_template' => '{{designTitle}} sold. {{amount}} is pending in your wallet.',
        ]);
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy($seller, 20000);
        $order = PaymentOrder::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'razorpay_order_id' => 'order_sale',
            'amount_paise' => 23600,
            'taxable_amount_paise' => 20000,
            'buyer_gst_paise' => 3600,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'commission_basis_points' => 2000,
            'pricing_model_version' => PrincipalResellerPricingService::VERSION,
            'pricing_snapshot' => ['creatorTax' => [
                'registered' => true,
                'taxableValuePaise' => 16000,
                'amountPaise' => 2880,
            ]],
            'status' => 'pending',
        ]);
        $device = $seller->deviceTokens()->create([
            'device_id' => 'seller-phone',
            'platform' => 'android',
            'fcm_token' => 'seller-token',
            'fcm_token_hash' => hash('sha256', 'seller-token'),
            'last_seen_at' => now(),
        ]);
        $body = 'Paid Design sold. ₹188.80 is pending in your wallet.';
        $this->mock(FirebaseNotificationService::class)
            ->shouldReceive('send')->once()
            ->withArgs(fn (UserDeviceToken $token, string $title, string $message, array $data) => $token->is($device) && $title === 'You made a sale' && $message === $body
                && $data['eventKey'] === 'design_sold' && $data['route'] === '/earnings'
            )->andReturn(['sent' => true]);

        $service = app(RazorpayPaymentService::class);
        $payment = [
            'id' => 'pay_sale',
            'order_id' => $order->razorpay_order_id,
            'amount' => 23600,
            'currency' => 'INR',
        ];
        foreach (['authorized', 'failed'] as $status) {
            $service->reconcileWebhookPayment([...$payment, 'status' => $status]);
            $this->assertDatabaseCount('user_notifications', 0);
        }

        $service->reconcileWebhookPayment([...$payment, 'status' => 'captured']);
        $service->reconcileWebhookPayment([...$payment, 'status' => 'captured']);

        $this->assertDatabaseCount('user_notifications', 2);
        $this->assertSame('purchase_completed', $buyer->appNotifications()->sole()->event_key);
        $this->assertStringContainsString('₹236.00', $buyer->appNotifications()->sole()->body);
        $notification = $seller->appNotifications()->sole();
        $this->assertSame($body, $notification->body);
        $this->assertSame($design->public_id, $notification->data['designId']);
        $this->assertSame($order->public_id, $notification->data['orderId']);
        $this->assertNotNull($notification->pushed_at);
    }

    public function test_order_endpoint_returns_payments_unavailable_only_when_backend_keys_are_missing(): void
    {
        config([
            'designhub.razorpay_key_id' => null,
            'designhub.razorpay_key_secret' => null,
        ]);

        $buyer = User::factory()->create();
        $design = $this->designOwnedBy(User::factory()->create());
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/payments/orders', ['designId' => $design->public_id])
            ->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Payments are not configured yet.',
                'code' => 'payments_unavailable',
            ]);
    }

    public function test_order_endpoint_returns_backend_key_and_integer_amount_in_standard_envelope(): void
    {
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy(User::factory()->create(), 29900);
        Sanctum::actingAs($buyer);

        $service = Mockery::mock(RazorpayPaymentService::class);
        $service->shouldReceive('isConfigured')->once()->andReturnTrue();
        $service->shouldReceive('createOrder')->once()->with(
            $buyer,
            Mockery::on(fn (Design $argument) => $argument->is($design)),
            '24',
            Mockery::on(fn (array $billing) => ($billing['snapshot']['hasGstin'] ?? null) === false
                && array_key_exists('stateCode', $billing['snapshot'])
                && $billing['snapshot']['stateCode'] === '24'),
        )->andReturn([
            'designId' => $design->public_id,
            'orderId' => 'order_test123',
            'keyId' => 'rzp_test_public_key',
            'amount' => 35282,
            'currency' => 'INR',
        ]);
        $this->app->instance(RazorpayPaymentService::class, $service);

        $response = $this->postJson('/api/v1/payments/orders', ['designId' => $design->public_id])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Payment order created successfully.',
                'data' => [
                    'designId' => $design->public_id,
                    'orderId' => 'order_test123',
                    'keyId' => 'rzp_test_public_key',
                    'amount' => 35282,
                    'currency' => 'INR',
                    'checkoutBreakdown' => [
                        'currency' => 'INR',
                        'paymentEnvironment' => 'test',
                        'isTestMode' => true,
                        'item' => [
                            'type' => 'design',
                            'id' => $design->public_id,
                            'name' => 'Paid Design',
                        ],
                        'itemPricePaise' => 29900,
                        'taxes' => [
                            'enabled' => true,
                            'supplierType' => 'platform',
                            'supplierName' => 'Textile Design Hub',
                            'supplierStateCode' => '24',
                            'supplierStateName' => 'Gujarat',
                            'supplyType' => 'intra_state',
                            'sellerStateCode' => '24',
                            'sellerStateName' => 'Gujarat',
                            'buyerStateCode' => '24',
                            'buyerStateName' => 'Gujarat',
                            'totalPaise' => 5382,
                        ],
                        'buyerFee' => [
                            'enabled' => false,
                            'amountPaise' => 0,
                        ],
                        'totalPayablePaise' => 35282,
                        'notice' => 'India GST is charged by Textile Design Hub and calculated from the TDH and buyer billing states.',
                    ],
                ],
            ]);

        $this->assertIsInt($response->json('data.amount'));
        $this->assertSame(
            $response->json('data.amount'),
            $response->json('data.checkoutBreakdown.totalPayablePaise'),
        );
    }

    public function test_status_endpoint_returns_reconciled_payment_state(): void
    {
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy(User::factory()->create());
        Sanctum::actingAs($buyer);

        $service = Mockery::mock(RazorpayPaymentService::class);
        $service->shouldReceive('isConfigured')->once()->andReturnTrue();
        $service->shouldReceive('purchaseStatus')->once()->andReturn([
            'designId' => $design->public_id,
            'status' => 'pending',
        ]);
        $this->app->instance(RazorpayPaymentService::class, $service);

        $this->getJson('/api/v1/purchases/designs/'.$design->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_order_succeeds_without_gstin_billing_fields_and_keeps_gst(): void
    {
        $this->enableBuyerGst();
        $buyer = User::factory()->create();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs($buyer);

        $service = Mockery::mock(RazorpayPaymentService::class);
        $service->shouldReceive('isConfigured')->twice()->andReturnTrue();
        $service->shouldReceive('createOrder')->twice()->with(
            $buyer,
            Mockery::on(fn (Design $argument) => $argument->is($design)),
            '24',
            Mockery::on(fn (array $billing) => $billing['snapshot']['hasGstin'] === false
                && $billing['snapshot']['stateCode'] === '24'),
        )->andReturn([
            'designId' => $design->public_id,
            'orderId' => 'order_gstin_off',
            'keyId' => 'rzp_test_public_key',
            'amount' => 11800,
            'currency' => 'INR',
            'buyerStateCode' => '24',
        ]);
        $this->app->instance(RazorpayPaymentService::class, $service);

        $this->postJson('/api/v1/payments/orders', ['designId' => $design->public_id])
            ->assertOk()
            ->assertJsonPath('data.checkoutBreakdown.totalPayablePaise', 11800);

        $this->postJson('/api/v1/payments/orders', [
            'designId' => $design->public_id,
            'billingDetails' => ['hasGstin' => false],
        ])->assertOk()
            ->assertJsonPath('data.checkoutBreakdown.billingDetails.hasGstin', false)
            ->assertJsonPath('data.checkoutBreakdown.totalPayablePaise', 11800);
    }

    public function test_order_accepts_complete_gstin_billing_details(): void
    {
        $this->enableBuyerGst();
        $buyer = User::factory()->create();
        $seller = User::factory()->create([
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
        ]);
        $design = $this->designOwnedBy($seller, 10000);
        Sanctum::actingAs($buyer);

        $service = Mockery::mock(RazorpayPaymentService::class);
        $service->shouldReceive('isConfigured')->once()->andReturnTrue();
        $service->shouldReceive('createOrder')->once()->with(
            $buyer,
            Mockery::on(fn (Design $argument) => $argument->is($design)),
            '27',
            Mockery::on(fn (array $billing) => $billing['snapshot']['hasGstin'] === true
                && $billing['snapshot']['gstin'] === '27AAPFU0939F1ZV'),
        )->andReturn([
            'designId' => $design->public_id,
            'orderId' => 'order_gstin_on',
            'keyId' => 'rzp_test_public_key',
            'amount' => 11800,
            'currency' => 'INR',
            'buyerStateCode' => '27',
        ]);
        $this->app->instance(RazorpayPaymentService::class, $service);

        $this->postJson('/api/v1/payments/orders', [
            'designId' => $design->public_id,
            'billingDetails' => [
                'stateCode' => '27',
                'hasGstin' => true,
                'gstin' => '27AAPFU0939F1ZV',
                'legalName' => 'Example Textiles Private Limited',
                'addressLine1' => 'Ring Road',
                'city' => 'Surat',
                'postalCode' => '395002',
            ],
        ])->assertOk()
            ->assertJsonPath('data.checkoutBreakdown.billingDetails.hasGstin', true)
            ->assertJsonPath('data.checkoutBreakdown.taxes.supplyType', 'inter_state')
            ->assertJsonPath('data.checkoutBreakdown.totalPayablePaise', 11800);
    }

    public function test_order_returns_field_errors_when_gstin_billing_fields_are_missing(): void
    {
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy(User::factory()->create(), 10000);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/payments/orders', [
            'designId' => $design->public_id,
            'billingDetails' => ['hasGstin' => true],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'billingDetails.stateCode',
                'billingDetails.gstin',
                'billingDetails.legalName',
                'billingDetails.addressLine1',
                'billingDetails.city',
                'billingDetails.postalCode',
            ]);
    }

    public function test_order_endpoint_maps_provider_network_failures_to_a_safe_503_response(): void
    {
        $buyer = User::factory()->create();
        $design = $this->designOwnedBy(User::factory()->create());
        Sanctum::actingAs($buyer);

        $service = Mockery::mock(RazorpayPaymentService::class);
        $service->shouldReceive('isConfigured')->once()->andReturnTrue();
        $service->shouldReceive('createOrder')->once()->andThrow(new \Exception('Sensitive provider error'));
        $this->app->instance(RazorpayPaymentService::class, $service);

        $this->postJson('/api/v1/payments/orders', ['designId' => $design->public_id])
            ->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Payment provider is temporarily unavailable.',
                'code' => 'payment_provider_unavailable',
            ])
            ->assertDontSee('Sensitive provider error');
    }

    private function designOwnedBy(User $owner, int $amount = 29900): Design
    {
        return Design::query()->create([
            'user_id' => $owner->id,
            'title' => 'Paid Design',
            'price_paise' => $amount,
            'size' => '6 x 6',
            'color' => 'Gold',
        ]);
    }

    private function enableBuyerGst(): void
    {
        SiteSetting::current()->update([
            'buyer_gst_enabled' => true,
            'buyer_gst_basis_points' => 1800,
        ]);
        SiteSetting::forgetCache();
    }
}
