<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForceUserLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_log_a_user_out_from_every_mobile_device(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $browserToken = $user->createToken('browser')->accessToken;
        $accessToken = $user->createToken('mobile')->accessToken;
        UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'personal_access_token_id' => $accessToken->id,
            'device_id' => 'forced-device',
            'platform' => 'android',
            'fcm_token' => 'forced-fcm-token',
            'fcm_token_hash' => hash('sha256', 'forced-fcm-token'),
            'last_seen_at' => now(),
        ]);
        UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'personal_access_token_id' => $browserToken->id,
            'device_id' => 'web-browser',
            'platform' => 'web',
            'fcm_token' => 'web-fcm-token',
            'fcm_token_hash' => hash('sha256', 'web-fcm-token'),
            'last_seen_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.force-logout', $user->public_id))
            ->assertRedirect()
            ->assertSessionHas('success', 'User logged out from all mobile devices.');

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $browserToken->id,
            'name' => 'browser',
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $accessToken->id,
        ]);
        $this->assertDatabaseCount('user_device_tokens', 1);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $user->id,
            'device_id' => 'web-browser',
            'platform' => 'web',
        ]);
    }
}
