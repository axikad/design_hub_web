<?php

namespace Tests\Feature\Api;

use App\Models\Machine;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceSessionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_only_their_current_notification_device(): void
    {
        $user = User::factory()->create();
        $staleToken = $user->createToken('mobile')->plainTextToken;
        $plainTextToken = $user->createToken('mobile')->plainTextToken;

        $this->withToken($plainTextToken)->putJson('/api/v1/users/me/device-token', [
            'deviceId' => 'install-one',
            'platform' => 'android',
            'deviceName' => 'First phone',
            'fcmToken' => 'fcm-token-one',
        ])->assertOk()
            ->assertJsonPath('data.deviceId', 'install-one')
            ->assertJsonPath('data.platform', 'android');

        $this->withToken($plainTextToken)->putJson('/api/v1/users/me/device-token', [
            'deviceId' => 'install-two',
            'platform' => 'android',
            'deviceName' => 'Second phone',
            'fcmToken' => 'fcm-token-two',
        ])->assertOk();

        $this->assertDatabaseCount('user_device_tokens', 1);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $user->id,
            'device_id' => 'install-two',
            'fcm_token' => 'fcm-token-two',
        ]);
        $this->assertDatabaseMissing('user_device_tokens', ['device_id' => 'install-one']);
        $this->assertSame(1, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($staleToken)->getJson('/api/v1/users/me')->assertUnauthorized();
    }

    public function test_new_mobile_login_revokes_the_previous_device_session(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $machine = Machine::query()->create([
            'public_id' => 'embroidery',
            'name' => 'Embroidery',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $user = User::factory()->create([
            'country_code' => '+91',
            'mobile_number' => '9000000001',
            'phone_key' => '+919000000001',
            'allow_otp_login' => true,
        ]);
        $user->machines()->attach($machine);
        $browserToken = $user->createToken('browser')->plainTextToken;
        $oldToken = $user->createToken('mobile')->plainTextToken;
        $browserAccessToken = $user->tokens()->where('name', 'browser')->firstOrFail();
        $user->deviceTokens()->create([
            'personal_access_token_id' => $browserAccessToken->id,
            'device_id' => 'web-browser',
            'platform' => 'web',
            'fcm_token' => 'web-fcm-token',
            'fcm_token_hash' => hash('sha256', 'web-fcm-token'),
            'last_seen_at' => now(),
        ]);

        $this->withToken($oldToken)->putJson('/api/v1/users/me/device-token', [
            'deviceId' => 'old-install',
            'platform' => 'android',
            'fcmToken' => 'old-fcm-token',
        ])->assertOk();

        config([
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
            'designhub.otp_log_code' => false,
        ]);
        $payload = [
            'flow' => 'login',
            'countryCode' => '+91',
            'mobileNumber' => '9000000001',
        ];

        $this->postJson('/api/v1/auth/request-otp', $payload)->assertOk();
        $response = $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => '1234'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['accessToken']]);

        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->assertDatabaseCount('user_device_tokens', 1);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $user->id,
            'device_id' => 'web-browser',
            'platform' => 'web',
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/users/me')->assertUnauthorized();
        $this->withToken($browserToken)->getJson('/api/v1/users/me')->assertOk();
        $this->withToken($response->json('data.accessToken'))->getJson('/api/v1/users/me')->assertOk();
    }

    public function test_logout_removes_the_current_device_token(): void
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('mobile')->plainTextToken;

        $this->withToken($plainTextToken)->putJson('/api/v1/users/me/device-token', [
            'deviceId' => 'logout-install',
            'platform' => 'ios',
            'fcmToken' => 'logout-fcm-token',
        ])->assertOk();

        $this->withToken($plainTextToken)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('user_device_tokens', 0);
    }

    public function test_web_login_does_not_revoke_the_mobile_session(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $machine = Machine::query()->create([
            'public_id' => 'embroidery',
            'name' => 'Embroidery',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $user = User::factory()->create([
            'country_code' => '+91',
            'mobile_number' => '9000000002',
            'phone_key' => '+919000000002',
            'allow_otp_login' => true,
        ]);
        $user->machines()->attach($machine);
        $mobileToken = $user->createToken('mobile')->plainTextToken;
        $mobileAccessToken = $user->tokens()->where('name', 'mobile')->firstOrFail();
        $user->deviceTokens()->create([
            'personal_access_token_id' => $mobileAccessToken->id,
            'device_id' => 'active-phone',
            'platform' => 'android',
            'fcm_token' => 'active-phone-fcm-token',
            'fcm_token_hash' => hash('sha256', 'active-phone-fcm-token'),
            'last_seen_at' => now(),
        ]);

        config([
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
            'designhub.otp_log_code' => false,
        ]);
        $payload = [
            'flow' => 'login',
            'countryCode' => '+91',
            'mobileNumber' => '9000000002',
        ];

        $this->postJson('/api/v1/auth/request-otp', $payload)->assertOk();
        $response = $this->postJson('/api/v1/auth/verify-otp', $payload + [
            'code' => '1234',
            'clientType' => 'web',
        ])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'mobile',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'web',
        ]);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $user->id,
            'device_id' => 'active-phone',
            'platform' => 'android',
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($mobileToken)->getJson('/api/v1/users/me')->assertOk();
        $this->withToken($response->json('data.accessToken'))->getJson('/api/v1/users/me')->assertOk();
    }
}
