<?php

namespace Tests\Feature;

use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use App\Models\User;
use App\Services\SellerEarningReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerEarningReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_group_release_sends_one_summary_for_the_released_amount(): void
    {
        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);
        $seller = User::factory()->create();
        foreach (range(1, 2) as $index) {
            $this->createPendingCredit($this->createEarning($seller, now()->subMinute()));
        }
        $service = app(SellerEarningReleaseService::class);
        $this->assertSame(2, $service->releaseEligible('test'));
        $this->assertSame(0, $service->releaseEligible('test'));
        $notification = $seller->appNotifications()->sole();
        $this->assertSame('earnings_available', $notification->event_key);
        $this->assertStringContainsString('₹150.00', $notification->body);
    }

    public function test_eligible_earning_moves_from_pending_to_available_exactly_once(): void
    {
        $seller = User::factory()->create();
        $earning = $this->createEarning($seller, now()->subMinute());
        $this->createPendingCredit($earning);

        $service = app(SellerEarningReleaseService::class);

        $this->assertSame(1, $service->releaseEligible('test'));
        $this->assertSame(0, $service->releaseEligible('test'));
        $this->assertSame('available', $earning->fresh()->status);
        $this->assertDatabaseCount('seller_ledger_entries', 3);

        $pending = SellerLedgerEntry::query()
            ->where('seller_id', $seller->id)
            ->where('balance_bucket', 'pending')
            ->sum('amount_paise');
        $available = SellerLedgerEntry::query()
            ->where('seller_id', $seller->id)
            ->where('balance_bucket', 'available')
            ->sum('amount_paise');

        $this->assertSame(0, $pending);
        $this->assertSame(7500, $available);
        $this->assertDatabaseHas('seller_ledger_entries', [
            'sale_earning_id' => $earning->id,
            'entry_type' => 'earning_release_pending_debit',
            'amount_paise' => -7500,
        ]);
        $this->assertDatabaseHas('seller_ledger_entries', [
            'sale_earning_id' => $earning->id,
            'entry_type' => 'earning_release_available_credit',
            'amount_paise' => 7500,
        ]);
    }

    public function test_future_and_other_environment_earnings_are_not_released(): void
    {
        $seller = User::factory()->create();
        $future = $this->createEarning($seller, now()->addDay());
        $live = $this->createEarning($seller, now()->subMinute(), 'live');
        $this->createPendingCredit($future);
        $this->createPendingCredit($live);

        $this->assertSame(0, app(SellerEarningReleaseService::class)->releaseEligible('test'));
        $this->assertSame('pending', $future->fresh()->status);
        $this->assertSame('pending', $live->fresh()->status);
        $this->assertDatabaseCount('seller_ledger_entries', 2);
    }

    public function test_release_command_processes_the_selected_environment(): void
    {
        $seller = User::factory()->create();
        $earning = $this->createEarning($seller, now()->subMinute());
        $this->createPendingCredit($earning);

        $this->artisan('marketplace:release-earnings', ['--environment' => 'test'])
            ->expectsOutput('Released 1 test seller earning(s).')
            ->assertSuccessful();

        $this->assertSame('available', $earning->fresh()->status);
    }

    public function test_creator_earning_and_gst_move_to_available_as_separate_ledger_components(): void
    {
        $seller = User::factory()->create();
        $earning = $this->createEarning($seller, now()->subMinute());
        $earning->update([
            'creator_supply_paise' => 8000,
            'creator_gst_registered' => true,
            'creator_gst_basis_points' => 1800,
            'creator_gst_paise' => 1440,
            'creator_invoice_total_paise' => 9440,
            'seller_net_paise' => 9440,
        ]);

        SellerLedgerEntry::query()->create([
            'seller_id' => $earning->seller_id,
            'sale_earning_id' => $earning->id,
            'entry_type' => 'sale_earning_pending',
            'balance_bucket' => 'pending',
            'amount_paise' => 8000,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'idempotency_key' => 'test:creator-earning:'.$earning->public_id,
            'metadata' => ['component' => 'creator_earning'],
        ]);
        SellerLedgerEntry::query()->create([
            'seller_id' => $earning->seller_id,
            'sale_earning_id' => $earning->id,
            'entry_type' => 'creator_gst_pending',
            'balance_bucket' => 'pending',
            'amount_paise' => 1440,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'idempotency_key' => 'test:creator-gst:'.$earning->public_id,
            'metadata' => ['component' => 'creator_gst'],
        ]);

        $service = app(SellerEarningReleaseService::class);

        $this->assertTrue($service->release($earning->id, 'test'));
        $this->assertFalse($service->release($earning->id, 'test'));
        $this->assertSame(0, SellerLedgerEntry::query()->where('balance_bucket', 'pending')->sum('amount_paise'));
        $this->assertSame(9440, SellerLedgerEntry::query()->where('balance_bucket', 'available')->sum('amount_paise'));
        $this->assertDatabaseHas('seller_ledger_entries', [
            'sale_earning_id' => $earning->id,
            'entry_type' => 'earning_release_available_credit',
            'amount_paise' => 8000,
        ]);
        $this->assertDatabaseHas('seller_ledger_entries', [
            'sale_earning_id' => $earning->id,
            'entry_type' => 'creator_gst_release_available_credit',
            'amount_paise' => 1440,
        ]);
    }

    private function createEarning(User $seller, mixed $availableAt, string $environment = 'test'): SaleEarning
    {
        $buyer = User::factory()->create();

        return SaleEarning::query()->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'item_type' => 'design',
            'item_id' => fake()->unique()->numberBetween(1, 100000),
            'item_public_id' => 'design_'.fake()->unique()->numerify('########'),
            'item_name' => 'Release Test Design',
            'currency' => 'INR',
            'payment_environment' => $environment,
            'taxable_amount_paise' => 10000,
            'buyer_gst_paise' => 0,
            'buyer_paid_paise' => 10000,
            'commission_basis_points' => 2500,
            'commission_paise' => 2500,
            'seller_gross_paise' => 7500,
            'commission_gst_paise' => 0,
            'tds_paise' => 0,
            'gst_tcs_paise' => 0,
            'provider_fee_paise' => 0,
            'refund_paise' => 0,
            'seller_net_paise' => 7500,
            'status' => 'pending',
            'available_at' => $availableAt,
            'calculation_snapshot' => [],
        ]);
    }

    private function createPendingCredit(SaleEarning $earning): SellerLedgerEntry
    {
        return SellerLedgerEntry::query()->create([
            'seller_id' => $earning->seller_id,
            'sale_earning_id' => $earning->id,
            'entry_type' => 'sale_earning_pending',
            'balance_bucket' => 'pending',
            'amount_paise' => $earning->seller_net_paise,
            'currency' => 'INR',
            'payment_environment' => $earning->payment_environment,
            'idempotency_key' => 'test:pending:'.$earning->public_id,
        ]);
    }
}
