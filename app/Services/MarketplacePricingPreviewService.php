<?php

namespace App\Services;

use App\Models\User;

class MarketplacePricingPreviewService
{
    public function __construct(
        private readonly MarketplacePaymentSettings $settings,
        private readonly PrincipalResellerPricingService $principalPricing,
        private readonly IndiaGstCalculator $gst,
    ) {}

    /** @return array<string, mixed> */
    public function preview(int $pricePaise, User $seller): array
    {
        $split = $this->principalPricing->calculate($pricePaise);
        $buyerGstPaise = $this->settings->buyerGstEnabled()
            ? $this->gst->percentage($pricePaise, $this->settings->buyerGstBasisPoints())
            : 0;
        $creatorTax = $this->principalPricing->creatorTax((int) $split['creatorSharePaise'], $seller);

        return [
            'currency' => 'INR',
            'pricingModel' => $split['pricingModel'],
            'pricingModelVersion' => $split['pricingModelVersion'],
            'paymentEnvironment' => $this->settings->environment(),
            'isTestMode' => ! $this->settings->isRealMoney(),
            'itemPricePaise' => $pricePaise,
            'marketplacePricePaise' => $pricePaise,
            'buyerPayablePaise' => $pricePaise + $buyerGstPaise,
            'platformCommission' => [
                'enabled' => true,
                'basisPoints' => $split['tdhMarginBasisPoints'],
                'percent' => $split['tdhMarginBasisPoints'] / 100,
                'amountPaise' => $split['tdhMarginPaise'],
            ],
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
            'sellerGrossPaise' => $split['creatorSharePaise'],
            'sellerDeductionsPaise' => 0,
            'estimatedSellerEarningPaise' => $split['creatorSharePaise'],
            'estimatedCreatorPayoutPaise' => $creatorTax['invoiceTotalPaise'],
            'taxes' => [
                'creatorGst' => $creatorTax,
                'buyerGst' => [
                    'enabled' => $buyerGstPaise > 0,
                    'basisPoints' => $buyerGstPaise > 0 ? $this->settings->buyerGstBasisPoints() : 0,
                    'percent' => $buyerGstPaise > 0 ? $this->settings->buyerGstBasisPoints() / 100 : 0,
                    'amountPaise' => $buyerGstPaise,
                    'note' => $buyerGstPaise > 0 ? 'The final CGST/SGST or IGST split depends on the buyer billing state.' : null,
                ],
                'commissionGst' => [
                    'enabled' => false,
                    'basisPoints' => 0,
                    'percent' => 0,
                    'amountPaise' => 0,
                ],
                'tds' => ['enabled' => false, 'amountPaise' => 0],
                'gstTcs' => ['enabled' => false, 'amountPaise' => 0],
            ],
            'notice' => 'This estimate uses the principal-reseller split. Final values and billing states are snapshotted when the payment order is created.',
        ];
    }
}
