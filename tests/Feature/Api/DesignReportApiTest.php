<?php

namespace Tests\Feature\Api;

use App\Models\Design;
use App\Models\DesignReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DesignReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authentication_is_required(): void
    {
        $design = $this->publishedDesign(User::factory()->create());

        $this->postJson("/api/v1/designs/{$design->public_id}/reports", [
            'reason' => 'other',
        ], ['Idempotency-Key' => 'report-auth-test'])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_REQUIRED');
    }

    public function test_reason_explanation_and_idempotency_header_are_validated(): void
    {
        $design = $this->publishedDesign(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/designs/{$design->public_id}/reports", [
            'reason' => 'invalid_reason',
            'explanation' => str_repeat('x', 1001),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason', 'explanation', 'idempotencyKey']);
    }

    public function test_unknown_or_unpublished_design_is_not_reportable(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/designs/design_unknown/reports', [
            'reason' => 'misleading_listing',
        ], ['Idempotency-Key' => 'unknown-design'])
            ->assertNotFound();

        $draft = $this->publishedDesign(User::factory()->create(), Design::PUBLICATION_DRAFT);
        $this->postJson("/api/v1/designs/{$draft->public_id}/reports", [
            'reason' => 'misleading_listing',
        ], ['Idempotency-Key' => 'draft-design'])
            ->assertNotFound();
    }

    public function test_report_is_persisted_without_exposing_reporter_details(): void
    {
        $design = $this->publishedDesign(User::factory()->create());
        $reporter = User::factory()->create();
        Sanctum::actingAs($reporter);

        $response = $this->postJson("/api/v1/designs/{$design->public_id}/reports", [
            'reason' => 'copyright_infringement',
            'explanation' => 'This artwork appears to be copied.',
        ], ['Idempotency-Key' => 'mobile-report-001'])
            ->assertCreated()
            ->assertJsonPath('data.designId', $design->public_id)
            ->assertJsonPath('data.reason', 'copyright_infringement')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.reporter');

        $this->assertStringStartsWith('report_', $response->json('data.id'));
        $this->assertDatabaseHas('design_reports', [
            'design_id' => $design->id,
            'reporter_id' => $reporter->id,
            'reason' => 'copyright_infringement',
            'status' => 'pending',
            'idempotency_key' => 'mobile-report-001',
        ]);
    }

    public function test_idempotent_retry_returns_the_existing_report_without_duplicate(): void
    {
        $design = $this->publishedDesign(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());
        $payload = ['reason' => 'fraud_suspicious', 'explanation' => 'Duplicate retry test.'];
        $headers = ['Idempotency-Key' => 'stable-key'];

        $first = $this->postJson("/api/v1/designs/{$design->public_id}/reports", $payload, $headers)->assertCreated();
        $second = $this->postJson("/api/v1/designs/{$design->public_id}/reports", $payload, $headers)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, DesignReport::query()->count());
    }

    public function test_reusing_an_idempotency_key_for_different_data_is_rejected(): void
    {
        $design = $this->publishedDesign(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());
        $headers = ['Idempotency-Key' => 'reused-key'];

        $this->postJson("/api/v1/designs/{$design->public_id}/reports", ['reason' => 'other'], $headers)->assertCreated();
        $this->postJson("/api/v1/designs/{$design->public_id}/reports", ['reason' => 'inappropriate_content'], $headers)
            ->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');

        $this->assertSame(1, DesignReport::query()->count());
    }

    private function publishedDesign(User $owner, string $status = Design::PUBLICATION_PUBLISHED): Design
    {
        return Design::query()->create([
            'user_id' => $owner->id,
            'title' => 'Reportable design',
            'publication_status' => $status,
            'publish_date' => now()->toDateString(),
            'price_paise' => 10000,
            'size' => '',
            'color' => '',
        ]);
    }
}
