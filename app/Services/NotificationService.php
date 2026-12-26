<?php

namespace App\Services;

use App\Models\CatalogPurchase;
use App\Models\Design;
use App\Models\FolderPurchase;
use App\Models\NotificationTemplate;
use App\Models\Purchase;
use App\Models\SaleEarning;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

class NotificationService
{
    private const DESIGN_SOLD = 'design_sold';

    // List only events wired to automatic backend actions, independent of Admin switches.
    private const CONNECTED_EVENTS = [
        self::DESIGN_SOLD, 'folder_sold', 'catalog_sold', 'purchase_completed', 'design_published',
        'kyc_approved', 'kyc_needs_correction', 'kyc_rejected', 'kyc_suspended',
        'payout_change_approved', 'payout_change_needs_correction',
        'earnings_available', 'referral_earning', 'withdrawal_approved', 'withdrawal_rejected', 'withdrawal_paid',
    ];

    public function __construct(private readonly FirebaseNotificationService $firebase) {}

    public static function hasAutomaticTrigger(string $eventKey): bool
    {
        return in_array($eventKey, self::CONNECTED_EVENTS, true);
    }

    public function afterCommit(?User $user, string $eventKey, array $variables, array $data = []): void
    {
        if (! $user) {
            return;
        }
        DB::afterCommit(function () use ($user, $eventKey, $variables, $data): void {
            try {
                $this->send($user, $eventKey, $variables, $data);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public function sale(SaleEarning $earning, Purchase|FolderPurchase|CatalogPurchase $purchase): void
    {
        $seller = $earning->seller;
        $type = $earning->item_type;
        $event = match ($type) {
            'design' => self::DESIGN_SOLD,
            'folder' => 'folder_sold',
            'catalog' => 'catalog_sold',
        };
        $data = [
            $type.'Id' => $earning->item_public_id,
            'orderId' => $purchase->paymentOrder?->public_id,
            'purchaseId' => $purchase->public_id,
            'earningId' => $earning->public_id,
            'paymentEnvironment' => $earning->payment_environment,
        ];

        $this->afterCommit($seller, $event, [
            'sellerName' => $seller?->name,
            'buyerName' => $earning->buyer?->name ?: 'A buyer',
            $type.'Title' => $earning->item_name,
            $type.'Id' => $earning->item_public_id,
            'orderId' => $data['orderId'],
            'amount' => self::money($earning->seller_net_paise),
        ], $data);
    }

    public function purchaseCompleted(Purchase $purchase, Design $design): void
    {
        $data = [
            'designId' => $design->public_id,
            'orderId' => $purchase->paymentOrder?->public_id,
            'purchaseId' => $purchase->public_id,
            'paymentEnvironment' => $purchase->payment_environment,
        ];
        $this->afterCommit($purchase->buyer, 'purchase_completed', [
            ...$data,
            'buyerName' => $purchase->buyer?->name,
            'designTitle' => $design->title,
            'amount' => self::money($purchase->amount_paise),
        ], $data);
    }

    public static function money(int $paise): string
    {
        return '₹'.number_format($paise / 100, 2);
    }

    public function publishIfDue(Design $design): void
    {
        // Claim the alert once, including when the scheduler and an edit overlap.
        $claimed = Design::query()->listed()->published()->whereKey($design->id)
            ->where('publication_alert_pending', true)
            ->update(['publication_alert_pending' => false]);
        if ($claimed) {
            $this->afterCommit($design->owner, 'design_published', [
                'userName' => $design->owner?->name,
                'designTitle' => $design->title,
                'designId' => $design->public_id,
            ], ['designId' => $design->public_id]);
        }
    }

    public function publishScheduledDesignAlerts(): void
    {
        Design::query()->listed()->published()->where('publication_alert_pending', true)
            ->eachById(fn (Design $design) => $this->publishIfDue($design));
    }

    /**
     * @param  array<string, scalar|null>  $variables
     * @param  array<string, scalar|null>  $data
     */
    public function send(User $user, string $eventKey, array $variables = [], array $data = []): ?UserNotification
    {
        $template = NotificationTemplate::query()->where('event_key', $eventKey)->first();
        if (! $template || ! $template->is_enabled) {
            return null;
        }

        $allowed = collect($template->allowed_variables ?? [])->flip();
        $safeVariables = collect($variables)->filter(fn ($value, $key) => $allowed->has($key))->all();
        $title = $this->render($template->title_template, $safeVariables);
        $body = $this->render($template->body_template, $safeVariables);
        $route = $template->route_template ? $this->render($template->route_template, $safeVariables) : null;

        $notification = null;
        if ($template->in_app_enabled) {
            $notification = $user->appNotifications()->create([
                'notification_template_id' => $template->id,
                'event_key' => $template->event_key,
                'title' => $title,
                'body' => $body,
                'route' => $route,
                'data' => $data,
            ]);
        }

        if ($template->push_enabled) {
            $sent = false;
            foreach ($user->deviceTokens()->get() as $deviceToken) {
                try {
                    $result = $this->firebase->send($deviceToken, $title, $body, [
                        ...$data,
                        'notificationId' => $notification?->public_id ?? '',
                        'eventKey' => $template->event_key,
                        'route' => $route ?? '',
                    ]);
                    $sent = $sent || $result['sent'];
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            if ($sent && $notification) {
                $notification->forceFill(['pushed_at' => now()])->save();
            }
        }

        return $notification;
    }

    /** @param array<string, scalar|null> $variables */
    public function render(string $template, array $variables): string
    {
        return (string) preg_replace_callback('/{{\s*([A-Za-z][A-Za-z0-9_]*)\s*}}/', function (array $matches) use ($variables) {
            return array_key_exists($matches[1], $variables) ? (string) ($variables[$matches[1]] ?? '') : $matches[0];
        }, $template);
    }

    /** @return array<int, string> */
    public static function variablesUsed(string ...$templates): array
    {
        $variables = [];
        foreach ($templates as $template) {
            preg_match_all('/{{\s*([A-Za-z][A-Za-z0-9_]*)\s*}}/', $template, $matches);
            $variables = [...$variables, ...($matches[1] ?? [])];
        }

        return array_values(array_unique($variables));
    }
}
