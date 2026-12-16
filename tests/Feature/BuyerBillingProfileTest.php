<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BuyerBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuyerBillingProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_profile_is_saved_only_after_explicit_consent(): void
    {
        $buyer = User::factory()->create();
        $service = app(BuyerBillingService::class);
        $details = [
            'stateCode' => '27',
            'hasGstin' => true,
            'gstin' => '27AAPFU0939F1ZV',
            'legalName' => 'Example Textiles Private Limited',
            'addressLine1' => 'Ring Road',
            'city' => 'Surat',
            'postalCode' => '395002',
        ];

        $withoutConsent = $service->prepare($buyer, $details);
        $service->saveProfile($buyer, $withoutConsent);
        $this->assertDatabaseMissing('buyer_billing_profiles', ['user_id' => $buyer->id]);

        $withConsent = $service->prepare($buyer, [...$details, 'saveToProfile' => true]);
        $service->saveProfile($buyer, $withConsent);

        $this->assertDatabaseHas('buyer_billing_profiles', [
            'user_id' => $buyer->id,
            'state_code' => '27',
            'has_gstin' => true,
            'gstin' => '27AAPFU0939F1ZV',
            'gstin_verification_status' => 'unverified',
        ]);
    }

    public function test_snapshot_hash_ignores_capture_timestamp_but_tracks_billing_changes(): void
    {
        $buyer = User::factory()->create();
        $service = app(BuyerBillingService::class);

        $first = $service->prepare($buyer, ['stateCode' => '24']);
        $second = $service->prepare($buyer, ['stateCode' => '24']);
        $changed = $service->prepare($buyer, ['stateCode' => '27']);

        $this->assertSame($first['hash'], $second['hash']);
        $this->assertNotSame($first['hash'], $changed['hash']);
    }

    public function test_saved_profile_provides_state_fallback_without_automatically_requesting_gstin_invoice(): void
    {
        $buyer = User::factory()->create();
        $service = app(BuyerBillingService::class);
        $prepared = $service->prepare($buyer, [
            'stateCode' => '27',
            'hasGstin' => true,
            'gstin' => '27 AAPFU 0939F1ZV',
            'legalName' => 'Example Textiles',
            'addressLine1' => 'Market Road',
            'city' => 'Mumbai',
            'postalCode' => '400001',
            'saveToProfile' => true,
        ]);
        $service->saveProfile($buyer, $prepared);

        $prefilled = $service->prepare($buyer->fresh(), null);

        $this->assertSame('27', $prefilled['snapshot']['stateCode']);
        $this->assertFalse($prefilled['snapshot']['hasGstin']);
        $this->assertNull($prefilled['snapshot']['gstin']);
        $this->assertFalse($prefilled['saveToProfile']);
    }
}
