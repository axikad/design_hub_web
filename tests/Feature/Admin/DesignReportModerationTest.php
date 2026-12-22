<?php

namespace Tests\Feature\Admin;

use App\Models\Design;
use App\Models\DesignReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DesignReportModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_and_resolve_a_design_report(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $creator = User::factory()->create();
        $reporter = User::factory()->create();
        $design = Design::query()->create([
            'user_id' => $creator->id,
            'title' => 'Reported design',
            'price_paise' => 10000,
            'size' => '',
            'color' => '',
        ]);
        $report = DesignReport::query()->create([
            'design_id' => $design->id,
            'reporter_id' => $reporter->id,
            'reason' => 'copyright_infringement',
            'status' => 'pending',
            'idempotency_key' => 'admin-test',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.design-reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/design-reports/index')
                ->has('reports.data', 1)
                ->where('reports.data.0.id', $report->public_id));

        $this->actingAs($admin)
            ->patch(route('admin.design-reports.update', $report), [
                'status' => 'resolved',
                'moderationNote' => 'Content removed after review.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('design_reports', [
            'id' => $report->id,
            'status' => 'resolved',
            'reviewed_by' => $admin->id,
            'moderation_note' => 'Content removed after review.',
        ]);
        $this->assertNotNull($report->fresh()->reviewed_at);
    }
}
