<?php

namespace App\Services;

use App\Models\User;

class BuyerCheckoutPricingService
{
    public function __construct(
        private readonly MarketplacePaymentSettings $settings,
        private readonly IndiaGstCalculator $gst,
        private readonly PrincipalResellerPricingService $principalPricing,
    ) {}

    /** @return array<string, mixed> */
    public function preview(
        string $itemType,
        string $itemId,
        string $itemName,
        int $itemPricePaise,
        ?User $seller,
        ?string $buyerStateCode,
    ): array {
        $split = $this->principalPricing->calculate($itemPricePaise);
        $tax = $this->gst->buyerTax(
            $itemPricePaise,
            $this->settings->tdhTaxStateCode(),
            $buyerStateCode,
            $this->settings->buyerGstEnabled(),
            $this->settings->buyerGstBasisPoints(),
        );
        $lines = [];
        if ($tax['cgst_paise'] > 0) {
            $halfBasisPoints = intdiv((int) $tax['basis_points'], 2);
            $lines[] = ['type' => 'cgst', 'label' => 'CGST', 'basisPoints' => $halfBasisPoints, 'percent' => $halfBasisPoints / 100, 'amountPaise' => $tax['cgst_paise']];
            $lines[] = ['type' => 'sgst', 'label' => 'SGST', 'basisPoints' => (int) $tax['basis_points'] - $halfBasisPoints, 'percent' => ((int) $tax['basis_points'] - $halfBasisPoints) / 100, 'amountPaise' => $tax['sgst_paise']];
        } elseif ($tax['igst_paise'] > 0) {
            $lines[] = ['type' => 'igst', 'label' => 'IGST', 'basisPoints' => $tax['basis_points'], 'percent' => $tax['basis_points'] / 100, 'amountPaise' => $tax['igst_paise']];
        }

        return [
            'currency' => 'INR',
            'pricingModel' => $split['pricingModel'],
            'pricingModelVersion' => $split['pricingModelVersion'],
            'paymentEnvironment' => $this->settings->environment(),
            'isTestMode' => ! $this->settings->isRealMoney(),
            'item' => [
                'type' => $itemType,
                'id' => $itemId,
                'name' => $itemName,
            ],
            'itemPricePaise' => $itemPricePaise,
            'marketplacePricePaise' => $itemPricePaise,
            'creatorShare' => [
                'basisPoints' => $split['creatorShareBasisPoints'],
                'percent' => $split['creatorShareBasisPoints'] / 100,
                'amountPaise' => $split['creatorSharePaise'],
            ],
            'tdhMargin' => [
                'basisPoints' => $split['tdhMarginBasisPoints'],
                'percent' => $split['tdhMarginBasisPoints'] / 100,
                'amountPaise' => $split['tdhMarginPaise'],
            ],
            'taxes' => [
                'enabled' => $tax['enabled'],
                'supplierType' => 'platform',
                'supplierName' => 'Textile Design Hub',
                'supplyType' => $tax['gst_supply_type'],
                'supplierStateCode' => $tax['seller_state_code'],
                'supplierStateName' => $tax['seller_state_name'],
                'sellerStateCode' => $tax['seller_state_code'],
                'sellerStateName' => $tax['seller_state_name'],
                'buyerStateCode' => $tax['buyer_state_code'],
                'buyerStateName' => $tax['buyer_state_name'],
                'totalPaise' => $tax['buyer_gst_paise'],
                'lines' => $lines,
            ],
            'buyerFee' => [
                'enabled' => false,
                'amountPaise' => 0,
            ],
            'totalPayablePaise' => $tax['total_payable_paise'],
            'notice' => $tax['enabled']
                ? 'India GST is charged by Textile Design Hub and calculated from the TDH and buyer billing states.'
                : 'No buyer GST is applied to this listing. The final payable amount is calculated by the backend.',
        ];
    }
}
