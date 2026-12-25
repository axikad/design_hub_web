<?php

namespace App\Services;

use App\Models\Catalog;
use App\Models\CatalogPurchase;
use App\Models\Design;
use App\Models\Folder;
use App\Models\FolderPurchase;
use App\Models\Purchase;
use App\Models\SaleEarning;
use App\Models\SellerLedgerEntry;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class SaleEarningService
{
    public function __construct(
        private readonly CommissionCalculator $calculator,
        private readonly MarketplacePaymentSettings $settings,
        private readonly SettlementScheduleService $settlements,
        private readonly ReferralRewardService $referralRewards,
        private readonly NotificationService $notifications,
    ) {}

    public function createForDesignPurchase(Purchase $purchase, Design $design): SaleEarning
    {
        return $this->create(
            purchase: $purchase,
            sellerId: (int) $design->user_id,
            buyerId: (int) $purchase->buyer_id,
            itemType: 'design',
            itemId: (int) $design->id,
            itemPublicId: $design->public_id,
            itemName: $design->title,
            designPurchaseId: (int) $purchase->id,
            folderPurchaseId: null,
            catalogPurchaseId: null,
            commissionBasisPoints: (int) ($purchase->paymentOrder?->commission_basis_points
                ?? $this->settings->commissionBasisPoints($design->owner)),
        );
    }

    public function createForFolderPurchase(FolderPurchase $purchase, Folder $folder): ?SaleEarning
    {
        if ($folder->user_id === null) {
            return null;
        }

        return $this->create(
            purchase: $purchase,
            sellerId: (int) $folder->user_id,
            buyerId: (int) $purchase->buyer_id,
            itemType: 'folder',
            itemId: (int) $folder->id,
            itemPublicId: $folder->public_id,
            itemName: $folder->name,
            designPurchaseId: null,
            folderPurchaseId: (int) $purchase->id,
            catalogPurchaseId: null,
            commissionBasisPoints: (int) ($purchase->paymentOrder?->commission_basis_points
                ?? $this->settings->commissionBasisPoints($folder->owner)),
        );
    }

    public function createForCatalogPurchase(CatalogPurchase $purchase, Catalog $catalog): ?SaleEarning
    {
        if ($catalog->user_id === null) {
            return null;
        }

        return $this->create(
            purchase: $purchase,
            sellerId: (int) $catalog->user_id,
            buyerId: (int) $purchase->buyer_id,
            itemType: 'catalog',
            itemId: (int) $catalog->id,
            itemPublicId: $catalog->public_id,
            itemName: $catalog->name,
            designPurchaseId: null,
            folderPurchaseId: null,
            catalogPurchaseId: (int) $purchase->id,
            commissionBasisPoints: (int) ($purchase->paymentOrder?->commission_basis_points
                ?? $this->settings->commissionBasisPoints($catalog->owner)),
        );
    }

    private function create(
        Purchase|FolderPurchase|CatalogPurchase $purchase,
        int $sellerId,
        int $buyerId,
        string $itemType,
        int $itemId,
        string $itemPublicId,
        string $itemName,
        ?int $designPurchaseId,
        ?int $folderPurchaseId,
        ?int $catalogPurchaseId,
        int $commissionBasisPoints,
    ): SaleEarning {
        if ($sellerId === $buyerId) {
            throw new LogicException('A seller cannot earn from purchasing their own item.');
        }

        return DB::transaction(function () use (
            $purchase,
            $sellerId,
            $buyerId,
            $itemType,
            $itemId,
            $itemPublicId,
            $itemName,
            $designPurchaseId,
            $folderPurchaseId,
            $catalogPurchaseId,
            $commissionBasisPoints,
        ): SaleEarning {
            $settlement = $this->settlements->scheduleFor(now());
            $paymentOrder = $purchase->paymentOrder;
            $taxableAmountPaise = (int) ($paymentOrder?->taxable_amount_paise ?: $purchase->amount_paise);
            $buyerGstPaise = (int) ($paymentOrder?->buyer_gst_paise ?? 0);
            $usesPrincipalResellerPricing = $paymentOrder?->pricing_model_version === PrincipalResellerPricingService::VERSION;
            $commissionGstPaise = $usesPrincipalResellerPricing
                ? 0
                : (int) ($paymentOrder?->commission_gst_paise ?? 0);
            $breakdown = $this->calculator->calculate(
                taxableAmountPaise: $taxableAmountPaise,
                buyerPaidPaise: (int) $purchase->amount_paise,
                commissionBasisPoints: $commissionBasisPoints,
                buyerGstPaise: $usesPrincipalResellerPricing ? 0 : $buyerGstPaise,
                commissionGstPaise: $commissionGstPaise,
            );
            $creatorTax = (array) data_get($paymentOrder?->pricing_snapshot, 'creatorTax', []);
            $creatorSupplyPaise = $usesPrincipalResellerPricing
                ? (int) data_get($creatorTax, 'taxableValuePaise', $breakdown['seller_gross_paise'])
                : $breakdown['seller_gross_paise'];
            $creatorGstPaise = $usesPrincipalResellerPricing
                ? (int) data_get($creatorTax, 'amountPaise', 0)
                : 0;
            $breakdown['seller_net_paise'] = $creatorSupplyPaise + $creatorGstPaise
                - $breakdown['tds_paise']
                - $breakdown['gst_tcs_paise']
                - $breakdown['provider_fee_paise'];

            $identity = match (true) {
                $designPurchaseId !== null => ['design_purchase_id' => $designPurchaseId],
                $folderPurchaseId !== null => ['folder_purchase_id' => $folderPurchaseId],
                default => ['catalog_purchase_id' => $catalogPurchaseId],
            };

            $earning = SaleEarning::query()->firstOrCreate(
                $identity,
                [
                    'seller_id' => $sellerId,
                    'buyer_id' => $buyerId,
                    'design_purchase_id' => $designPurchaseId,
                    'folder_purchase_id' => $folderPurchaseId,
                    'catalog_purchase_id' => $catalogPurchaseId,
                    'item_type' => $itemType,
                    'item_id' => $itemId,
                    'item_public_id' => $itemPublicId,
                    'item_name' => $itemName,
                    'currency' => $purchase->currency,
                    'payment_environment' => $purchase->payment_environment,
                    ...$breakdown,
                    'creator_supply_paise' => $creatorSupplyPaise,
                    'creator_gst_registered' => (bool) data_get($creatorTax, 'registered', false),
                    'creator_gst_basis_points' => (int) data_get($creatorTax, 'basisPoints', 0),
                    'creator_gst_paise' => $creatorGstPaise,
                    'creator_invoice_total_paise' => (int) data_get($creatorTax, 'invoiceTotalPaise', $creatorSupplyPaise),
                    'creator_cgst_paise' => (int) data_get($creatorTax, 'cgstPaise', 0),
                    'creator_sgst_paise' => (int) data_get($creatorTax, 'sgstPaise', 0),
                    'creator_igst_paise' => (int) data_get($creatorTax, 'igstPaise', 0),
                    'creator_gst_supply_type' => (string) data_get($creatorTax, 'supplyType', 'none'),
                    'creator_state_code' => data_get($creatorTax, 'creatorStateCode'),
                    'tdh_state_code' => data_get($creatorTax, 'tdhStateCode'),
                    'creator_supply_sac' => data_get($creatorTax, 'sac'),
                    'buyer_gst_paise' => $buyerGstPaise,
                    'buyer_gst_basis_points' => (int) ($paymentOrder?->buyer_gst_basis_points ?? 0),
                    'cgst_paise' => (int) ($paymentOrder?->cgst_paise ?? 0),
                    'sgst_paise' => (int) ($paymentOrder?->sgst_paise ?? 0),
                    'igst_paise' => (int) ($paymentOrder?->igst_paise ?? 0),
                    'gst_supply_type' => (string) ($paymentOrder?->gst_supply_type ?? 'none'),
                    'seller_state_code' => $paymentOrder?->seller_state_code,
                    'buyer_state_code' => $paymentOrder?->buyer_state_code,
                    'commission_gst_basis_points' => (int) ($paymentOrder?->commission_gst_basis_points ?? 0),
                    'refund_paise' => 0,
                    'status' => 'pending',
                    'available_at' => $settlement['availableAt'],
                    'calculation_snapshot' => [
                        ...$breakdown,
                        'pricing_model_version' => $paymentOrder?->pricing_model_version ?? 'legacy_v1',
                        'principal_reseller' => $paymentOrder?->pricing_snapshot,
                        'creator_tax' => $creatorTax,
                        'buyer_gst_paise' => $buyerGstPaise,
                        'tax' => $paymentOrder?->tax_snapshot,
                        'commission_gst_basis_points' => (int) ($paymentOrder?->commission_gst_basis_points ?? 0),
                        'payment_environment' => $purchase->payment_environment,
                        'settlement' => $settlement['snapshot'],
                    ],
                ],
            );

            if (! $earning->wasRecentlyCreated) {
                return $earning;
            }

            $creatorGstPaise = (int) $earning->creator_gst_paise;
            $creatorEarningPaise = (int) $earning->seller_net_paise - $creatorGstPaise;

            SellerLedgerEntry::query()->firstOrCreate(
                ['idempotency_key' => 'sale_earning:'.$earning->public_id.':pending'],
                [
                    'seller_id' => $sellerId,
                    'sale_earning_id' => $earning->id,
                    'entry_type' => 'sale_earning_pending',
                    'balance_bucket' => 'pending',
                    'amount_paise' => $creatorEarningPaise,
                    'currency' => $earning->currency,
                    'payment_environment' => $earning->payment_environment,
                    'metadata' => [
                        'item_type' => $itemType,
                        'item_public_id' => $itemPublicId,
                        'purchase_public_id' => $purchase->public_id,
                        'component' => 'creator_earning',
                    ],
                ],
            );

            if ($creatorGstPaise > 0) {
                SellerLedgerEntry::query()->firstOrCreate(
                    ['idempotency_key' => 'sale_earning:'.$earning->public_id.':creator_gst:pending'],
                    [
                        'seller_id' => $sellerId,
                        'sale_earning_id' => $earning->id,
                        'entry_type' => 'creator_gst_pending',
                        'balance_bucket' => 'pending',
                        'amount_paise' => $creatorGstPaise,
                        'currency' => $earning->currency,
                        'payment_environment' => $earning->payment_environment,
                        'metadata' => [
                            'item_type' => $itemType,
                            'item_public_id' => $itemPublicId,
                            'purchase_public_id' => $purchase->public_id,
                            'component' => 'creator_gst',
                            'gst_supply_type' => $earning->creator_gst_supply_type,
                        ],
                    ],
                );
            }

            $this->referralRewards->createForSaleEarning($earning, $purchase->public_id);

            if ($purchase instanceof Purchase && $purchase->status === 'paid') {
                DB::afterCommit(function () use ($earning, $purchase): void {
                    try {
                        $this->notifications->sendDesignSold($earning, $purchase);
                    } catch (Throwable $exception) {
                        // A notification failure must not turn a confirmed purchase into a payment error.
                        report($exception);
                    }
                });
            }

            return $earning;
        });
    }
}
