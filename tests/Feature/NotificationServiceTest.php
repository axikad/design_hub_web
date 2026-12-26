<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\NotificationService;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_design_notifies_only_once_when_it_becomes_visible(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        $seller = User::factory()->create();
        $design = Design::query()->create([
            'user_id' => $seller->id, 'title' => 'Scheduled design', 'size' => '6 x 6', 'color' => 'Gold',
            'price_paise' => 10000, 'publish_date' => now()->addDays(2)->toDateString(),
            'publication_status' => Design::PUBLICATION_DRAFT,
        ]);
        $design->update(['publication_status' => Design::PUBLICATION_PUBLISHED]);
        $service = app(NotificationService::class);
        $service->publishScheduledDesignAlerts();
        $this->assertDatabaseCount('user_notifications', 0);
        $this->travel(3)->days();
        $service->publishScheduledDesignAlerts();
        $service->publishScheduledDesignAlerts();
        $design->update(['title' => 'Edited title']);
        $this->assertSame('design_published', $seller->appNotifications()->sole()->event_key);
        $this->assertSame('/design/'.$design->public_id, $seller->appNotifications()->sole()->route);
    }

    public function test_it_renders_only_allowed_variables_and_saves_the_final_message(): void
    {
        $user = User::factory()->create();
        NotificationTemplate::query()->create([
            'event_key' => 'design_approved',
            'name' => 'Design approved',
            'title_template' => '{{designTitle}} approved',
            'body_template' => 'Hi {{userName}}, your design is ready.',
            'route_template' => '/design/{{designId}}',
            'allowed_variables' => ['userName', 'designTitle', 'designId'],
            'push_enabled' => false,
            'in_app_enabled' => true,
            'is_enabled' => true,
        ]);

        $notification = app(NotificationService::class)->send($user, 'design_approved', [
            'userName' => 'Dhaval',
            'designTitle' => 'Flower',
            'designId' => 'design_123',
            'password' => 'must-not-be-used',
        ]);

        $this->assertNotNull($notification);
        $this->assertSame('Flower approved', $notification->title);
        $this->assertSame('Hi Dhaval, your design is ready.', $notification->body);
        $this->assertSame('/design/design_123', $notification->route);
        $this->assertDatabaseCount('user_notifications', 1);
    }
}
