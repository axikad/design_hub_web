<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_and_manage_only_their_notifications(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $first = $user->appNotifications()->create([
            'event_key' => 'design_approved',
            'title' => 'Design approved',
            'body' => 'Your design was approved.',
            'route' => '/design/design_one',
        ]);
        $second = $user->appNotifications()->create([
            'event_key' => 'withdrawal_paid',
            'title' => 'Payment completed',
            'body' => 'Your withdrawal was paid.',
        ]);
        $other = $otherUser->appNotifications()->create([
            'event_key' => 'private',
            'title' => 'Other user',
            'body' => 'Must stay private.',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->public_id)
            ->assertJsonPath('meta.unreadCount', 2);

        $this->withToken($token)
            ->patchJson("/api/v1/notifications/{$first->public_id}/read")
            ->assertOk()
            ->assertJsonPath('data.isRead', true);

        $this->withToken($token)
            ->patchJson("/api/v1/notifications/{$other->public_id}/read")
            ->assertNotFound();

        $this->withToken($token)
            ->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 0);

        $this->withToken($token)
            ->deleteJson("/api/v1/notifications/{$second->public_id}")
            ->assertOk();

        $this->assertDatabaseMissing('user_notifications', ['id' => $second->id]);
        $this->assertDatabaseHas('user_notifications', ['id' => $other->id, 'user_id' => $otherUser->id]);
    }

    public function test_notification_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->patchJson('/api/v1/notifications/read-all')->assertUnauthorized();
    }
}
