<?php

namespace Tests\Feature\Admin;

use App\Models\NotificationTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTemplateAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_a_template_with_only_its_allowed_variables(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $template = NotificationTemplate::query()->create([
            'event_key' => 'design_approved',
            'name' => 'Design approved',
            'title_template' => 'Approved',
            'body_template' => '{{designTitle}} is approved.',
            'allowed_variables' => ['designTitle', 'designId'],
            'push_enabled' => true,
            'in_app_enabled' => true,
            'is_enabled' => true,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.notifications.templates.update', $template), [
                'titleTemplate' => '{{designTitle}} approved',
                'bodyTemplate' => 'Open your approved design.',
                'routeTemplate' => '/design/{{designId}}',
                'pushEnabled' => true,
                'inAppEnabled' => true,
                'isEnabled' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('notification_templates', [
            'id' => $template->id,
            'title_template' => '{{designTitle}} approved',
            'route_template' => '/design/{{designId}}',
        ]);
    }

    public function test_admin_cannot_use_an_unsupported_template_variable(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $template = NotificationTemplate::query()->create([
            'event_key' => 'kyc_approved',
            'name' => 'KYC approved',
            'title_template' => 'KYC approved',
            'body_template' => 'Hello {{userName}}.',
            'allowed_variables' => ['userName'],
            'push_enabled' => true,
            'in_app_enabled' => true,
            'is_enabled' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.notifications.index'))
            ->put(route('admin.notifications.templates.update', $template), [
                'titleTemplate' => 'KYC approved',
                'bodyTemplate' => 'Hello {{password}}.',
                'routeTemplate' => '/profile/kyc',
                'pushEnabled' => true,
                'inAppEnabled' => true,
                'isEnabled' => true,
            ])
            ->assertRedirect(route('admin.notifications.index'))
            ->assertSessionHasErrors('bodyTemplate');
    }
}
