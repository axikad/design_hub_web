<?php

namespace Tests\Feature\Admin;

use App\Models\NotificationTemplate;
use App\Models\User;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationTemplateAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_trigger_status_is_independent_of_the_admin_switch(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        NotificationTemplate::query()->where('event_key', 'design_sold')->update(['is_enabled' => false]);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/notifications/table')
                ->where('templates', function ($templates) {
                    $byKey = collect($templates)->keyBy('eventKey');

                    return $byKey['design_sold']['triggerConnected'] === true
                        && $byKey['design_sold']['isEnabled'] === false
                        && $byKey['folder_sold']['triggerConnected'] === true
                        && $byKey['folder_sold']['isEnabled'] === true
                        && $byKey->where('triggerConnected', false)->keys()->sort()->values()->all() === ['design_approved', 'design_rejected'];
                }));
    }

    public function test_seller_templates_are_added_once_and_preserve_admin_edits(): void
    {
        $keys = [
            'kyc_rejected',
            'kyc_suspended',
            'earnings_available',
            'payout_change_approved',
            'payout_change_needs_correction',
            'folder_sold',
            'catalog_sold',
        ];

        $this->assertSame(count($keys), NotificationTemplate::query()->whereIn('event_key', $keys)->count());
        $folder = NotificationTemplate::query()->where('event_key', 'folder_sold')->firstOrFail();
        $folder->update(['body_template' => 'Custom message', 'is_enabled' => false]);

        $this->seed(NotificationTemplateSeeder::class);

        $this->assertDatabaseCount('notification_templates', 18);
        $this->assertSame('Custom message', $folder->refresh()->body_template);
        $this->assertFalse($folder->is_enabled);
    }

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
