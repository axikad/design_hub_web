<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use App\Services\MarketplacePaymentSettings;
use App\Services\SellerWalletService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SellerWalletController extends Controller
{
    public function __construct(private readonly MarketplacePaymentSettings $settings) {}

    public function show(Request $request, SellerWalletService $wallets): JsonResponse
    {
        return ApiResponse::data(
            $wallets->summary($request->user()),
            message: 'Seller wallet retrieved successfully.',
        );
    }

    public function earnings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,available,reserved,paid,refunded,reversed,held'],
        ]);

        $rows = SaleEarning::query()
            ->where('seller_id', $request->user()->id)
            ->where('payment_environment', $this->settings->environment())
            ->when(
                $validated['status'] ?? null,
                fn ($query, string $status) => $query->where('status', $status),
            )
            ->latest('id')
            ->paginate(Pagination::perPage($request))
            ->withQueryString();

        return ApiResponse::paginated(
            $rows,
            $rows->getCollection()->map(fn (SaleEarning $earning) => [
                'id' => $earning->public_id,
                'item' => [
                    'type' => $earning->item_type,
                    'id' => $earning->item_public_id,
                    'name' => $earning->item_name,
                ],
                'currency' => $earning->currency,
                'taxableAmountPaise' => $earning->taxable_amount_paise,
                'buyerGst' => [
                    'basisPoints' => $earning->buyer_gst_basis_points,
                    'percent' => $earning->buyer_gst_basis_points / 100,
                    'amountPaise' => $earning->buyer_gst_paise,
                    'supplyType' => $earning->gst_supply_type,
                    'cgstPaise' => $earning->cgst_paise,
                    'sgstPaise' => $earning->sgst_paise,
                    'igstPaise' => $earning->igst_paise,
                    'sellerStateCode' => $earning->seller_state_code,
                    'buyerStateCode' => $earning->buyer_state_code,
                ],
                'buyerPaidPaise' => $earning->buyer_paid_paise,
                'commissionBasisPoints' => $earning->commission_basis_points,
                'commissionPercent' => $earning->commission_basis_points / 100,
                'commissionPaise' => $earning->commission_paise,
                'sellerGrossPaise' => $earning->seller_gross_paise,
                'creatorSupplyPaise' => $earning->creator_supply_paise,
                'creatorGst' => [
                    'registered' => $earning->creator_gst_registered,
                    'basisPoints' => $earning->creator_gst_basis_points,
                    'percent' => $earning->creator_gst_basis_points / 100,
                    'amountPaise' => $earning->creator_gst_paise,
                    'invoiceTotalPaise' => $earning->creator_invoice_total_paise,
                    'supplyType' => $earning->creator_gst_supply_type,
                    'cgstPaise' => $earning->creator_cgst_paise,
                    'sgstPaise' => $earning->creator_sgst_paise,
                    'igstPaise' => $earning->creator_igst_paise,
                    'creatorStateCode' => $earning->creator_state_code,
                    'tdhStateCode' => $earning->tdh_state_code,
                    'sac' => $earning->creator_supply_sac,
                ],
                'commissionGst' => [
                    'basisPoints' => $earning->commission_gst_basis_points,
                    'percent' => $earning->commission_gst_basis_points / 100,
                    'amountPaise' => $earning->commission_gst_paise,
                ],
                'deductionsPaise' => $earning->commission_gst_paise
                    + $earning->tds_paise
                    + $earning->gst_tcs_paise
                    + $earning->provider_fee_paise
                    + $earning->refund_paise,
                'sellerNetPaise' => $earning->seller_net_paise,
                'status' => $earning->status,
                'availableAt' => $earning->available_at?->toIso8601String(),
                'settlement' => $this->settlementSnapshot($earning),
                'createdAt' => $earning->created_at->toIso8601String(),
            ])->values(),
            'Seller earnings retrieved successfully.',
        );
    }

    /** @return array<string, int|string|null> */
    private function settlementSnapshot(SaleEarning $earning): array
    {
        $snapshot = data_get($earning->calculation_snapshot, 'settlement', []);
        $type = (string) data_get($snapshot, 'type', 'legacy_hold');
        $timezone = (string) data_get($snapshot, 'timezone', config('designhub.marketplace_timezone', 'Asia/Kolkata'));

        if ($type === 'monthly_cycle') {
            $startDay = (int) data_get($snapshot, 'start_day');
            $endDay = (int) data_get($snapshot, 'end_day');
            $settlementDay = (int) data_get($snapshot, 'settlement_day');

            return [
                'type' => 'monthly_cycle',
                'startDay' => $startDay,
                'endDay' => $endDay,
                'settlementDay' => $settlementDay,
                'holdDays' => null,
                'timezone' => $timezone,
                'scheduledAt' => $earning->available_at?->toIso8601String(),
                'label' => "Sales from day {$startDay} to {$endDay} settle on day {$settlementDay}",
            ];
        }

        $holdDays = data_get($snapshot, 'earning_hold_days');

        return [
            'type' => 'legacy_hold',
            'startDay' => null,
            'endDay' => null,
            'settlementDay' => null,
            'holdDays' => $holdDays === null ? null : (int) $holdDays,
            'timezone' => $timezone,
            'scheduledAt' => $earning->available_at?->toIso8601String(),
            'label' => $holdDays === null ? 'Legacy settlement rule' : "{$holdDays}-day earning hold",
        ];
    }

    public function ledgerPdf(Request $request): Response
    {
        $dates = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $timezone = config('designhub.marketplace_timezone', 'Asia/Kolkata');
        $start = CarbonImmutable::parse($dates['from'], $timezone)->startOfDay();
        $end = CarbonImmutable::parse($dates['to'], $timezone)->startOfDay();
        $environment = $this->settings->environment();
        $ledger = SellerLedgerEntry::query()
            ->where('seller_id', $request->user()->id)
            ->where('payment_environment', $environment);

        $opening = (clone $ledger)->where('created_at', '<', $start->utc())
            ->selectRaw('balance_bucket, SUM(amount_paise) AS total_paise')
            ->groupBy('balance_bucket')->pluck('total_paise', 'balance_bucket');
        $entries = $ledger->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $end->addDay()->utc())
            ->orderBy('created_at')->orderBy('id')
            ->get(['public_id', 'entry_type', 'balance_bucket', 'amount_paise', 'created_at']);
        $movement = $entries->groupBy('balance_bucket')->map(fn ($rows) => $rows->sum('amount_paise'));
        $balances = [];
        foreach (['pending', 'available', 'reserved', 'paid'] as $bucket) {
            $initial = (int) $opening->get($bucket, 0);
            $balances[$bucket] = ['opening' => $initial, 'closing' => $initial + $movement->get($bucket, 0)];
        }

        $pdf = Pdf::loadView('pdf.seller-ledger', [
            'seller' => $request->user(),
            'environment' => $environment,
            'timezone' => $timezone,
            'start' => $start,
            'end' => $end,
            'balances' => $balances,
            'entries' => $entries,
        ])->setPaper('a4');

        return $pdf->download("ledger-{$dates['from']}-{$dates['to']}.pdf")
            ->header('Cache-Control', 'private, no-store');
    }

    public function transactions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'balanceBucket' => ['nullable', 'string', 'in:pending,available,reserved,paid'],
        ]);

        $rows = SellerLedgerEntry::query()
            ->with(['saleEarning:id,public_id', 'referralReward:id,public_id', 'withdrawal:id,public_id'])
            ->where('seller_id', $request->user()->id)
            ->where('payment_environment', $this->settings->environment())
            ->when(
                $validated['balanceBucket'] ?? null,
                fn ($query, string $bucket) => $query->where('balance_bucket', $bucket),
            )
            ->latest('id')
            ->paginate(Pagination::perPage($request))
            ->withQueryString();

        return ApiResponse::paginated(
            $rows,
            $rows->getCollection()->map(fn (SellerLedgerEntry $entry) => [
                'id' => $entry->public_id,
                'earningId' => $entry->saleEarning?->public_id,
                'referralRewardId' => $entry->referralReward?->public_id,
                'withdrawalId' => $entry->withdrawal?->public_id,
                'type' => $entry->entry_type,
                'balanceBucket' => $entry->balance_bucket,
                'amountPaise' => $entry->amount_paise,
                'currency' => $entry->currency,
                'metadata' => $entry->metadata,
                'createdAt' => $entry->created_at->toIso8601String(),
            ])->values(),
            'Seller transactions retrieved successfully.',
        );
    }
}
