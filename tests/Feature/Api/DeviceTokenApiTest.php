<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceTokenApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_store_and_refresh_a_firebase_device_token(): void
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('mobile')->plainTextToken;

        $payload = [
            'deviceId' => 'install-one',
            'platform' => 'android',
            'deviceName' => 'Test phone',
            'fcmToken' => 'fcm-token-one',
        ];

        $this->withToken($plainTextToken)
            ->putJson('/api/v1/users/me/device-token', $payload)
            ->assertOk()
            ->assertJsonPath('data.deviceId', 'install-one')
            ->assertJsonPath('data.platform', 'android');

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $user->id,
            'device_id' => 'install-one',
            'platform' => 'android',
            'fcm_token' => 'fcm-token-one',
        ]);

        $this->withToken($plainTextToken)
            ->putJson('/api/v1/users/me/device-token', [...$payload,
                'fcmToken' => 'fcm-token-refreshed',
            ])
            ->assertOk();

        $this->assertDatabaseCount('user_device_tokens', 1);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $user->id,
            'device_id' => 'install-one',
            'fcm_token' => 'fcm-token-refreshed',
        ]);
    }

    public function test_device_token_storage_requires_authentication(): void
    {
        $this->putJson('/api/v1/users/me/device-token', [
            'deviceId' => 'install-one',
            'platform' => 'android',
            'fcmToken' => 'fcm-token-one',
        ])->assertUnauthorized();
    }
}
