<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $this->insertMissing($this->templates());
        $this->addSellerTemplates();
    }

    public function addSellerTemplates(): void
    {
        $this->insertMissing($this->sellerTemplates());
    }

    /** @param array<int, array<string, mixed>> $templates */
    private function insertMissing(array $templates): void
    {
        foreach ($templates as $template) {
            NotificationTemplate::query()->firstOrCreate(
                ['event_key' => $template['event_key']],
                $template,
            );
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function templates(): array
    {
        return [
            $this->template('kyc_approved', 'KYC approved', 'Your KYC is approved', 'Hi {{userName}}, your seller KYC has been approved.', ['userName', 'approvedAt'], '/profile/kyc'),
            $this->template('kyc_needs_correction', 'KYC needs correction', 'Action needed for your KYC', '{{userName}}, please review your KYC details. {{reviewNote}}', ['userName', 'reviewNote'], '/profile/kyc'),
            $this->template('design_approved', 'Design approved', 'Your design is approved', '{{designTitle}} has been approved and is ready for publishing.', ['userName', 'designTitle', 'designId'], '/design/{{designId}}'),
            $this->template('design_rejected', 'Design rejected', 'Your design needs attention', '{{designTitle}} was not approved. {{reviewNote}}', ['userName', 'designTitle', 'designId', 'reviewNote'], '/design/{{designId}}'),
            $this->template('design_published', 'Design published', 'Your design is now live', '{{designTitle}} has been published on Textile Design Hub.', ['userName', 'designTitle', 'designId'], '/design/{{designId}}'),
            $this->template('purchase_completed', 'Purchase completed', 'Purchase successful', 'You purchased {{designTitle}} for {{amount}}.', ['buyerName', 'designTitle', 'designId', 'amount', 'orderId'], '/purchases'),
            $this->template('design_sold', 'Design sold', 'You made a sale', '{{buyerName}} purchased {{designTitle}}. Your earning is {{amount}}.', ['sellerName', 'buyerName', 'designTitle', 'designId', 'amount', 'orderId'], '/earnings'),
            $this->template('referral_earning', 'Referral earning', 'You earned a referral reward', 'You earned {{amount}} from {{referredUserName}}\'s transaction.', ['userName', 'referredUserName', 'amount', 'orderId'], '/earnings'),
            $this->template('withdrawal_approved', 'Withdrawal approved', 'Withdrawal approved', 'Your withdrawal request for {{amount}} has been approved.', ['userName', 'amount', 'withdrawalId'], '/earnings'),
            $this->template('withdrawal_rejected', 'Withdrawal rejected', 'Withdrawal needs attention', 'Your withdrawal request for {{amount}} was rejected. {{reviewNote}}', ['userName', 'amount', 'withdrawalId', 'reviewNote'], '/earnings'),
            $this->template('withdrawal_paid', 'Withdrawal paid', 'Payment completed', 'Your withdrawal of {{amount}} has been marked as paid.', ['userName', 'amount', 'withdrawalId'], '/earnings'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function sellerTemplates(): array
    {
        return [
            $this->template(
                'kyc_rejected',
                'KYC rejected',
                'Your seller verification was rejected',
                'Open seller verification to review the reason and see what to do next.',
                ['userName', 'reviewNote'],
                '/seller-kyc',
            ),
            $this->template(
                'kyc_suspended',
                'KYC suspended',
                'Your seller verification is suspended',
                'Open seller verification to review the reason and contact support for help.',
                ['userName', 'reviewNote'],
                '/seller-kyc',
            ),
            $this->template(
                'earnings_available',
                'Earnings available',
                'Your earnings are available',
                '{{amount}} from your latest settlement is now available in your wallet.',
                ['userName', 'amount', 'settlementId'],
                '/earnings',
            ),
            $this->template(
                'payout_change_approved',
                'Payout change approved',
                'Your payout details are updated',
                'Your new payout details are approved and active.',
                ['userName'],
                '/seller-kyc',
            ),
            $this->template(
                'payout_change_needs_correction',
                'Payout change needs correction',
                'Review your payout details',
                'Open seller verification to see what needs correcting and resubmit your payout details.',
                ['userName', 'reviewNote'],
                '/seller-kyc',
            ),
            $this->template(
                'folder_sold',
                'Folder sold',
                'You sold a design folder',
                'Your folder {{folderTitle}} sold. {{amount}} is pending in your wallet.',
                ['sellerName', 'folderTitle', 'folderId', 'amount', 'orderId'],
                '/earnings',
            ),
            $this->template(
                'catalog_sold',
                'Catalog sold',
                'You sold a catalog',
                'Your catalog {{catalogTitle}} sold. {{amount}} is pending in your wallet.',
                ['sellerName', 'catalogTitle', 'catalogId', 'amount', 'orderId'],
                '/earnings',
            ),
        ];
    }

    /** @param array<int, string> $variables */
    private function template(string $eventKey, string $name, string $title, string $body, array $variables, ?string $route): array
    {
        return [
            'event_key' => $eventKey,
            'name' => $name,
            'title_template' => $title,
            'body_template' => $body,
            'allowed_variables' => $variables,
            'route_template' => $route,
            'push_enabled' => true,
            'in_app_enabled' => true,
            'is_enabled' => true,
        ];
    }
}
