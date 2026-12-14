<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->templates() as $template) {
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
