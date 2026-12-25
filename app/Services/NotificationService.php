<?php

namespace App\Services;

use App\Models\NotificationTemplate;
use App\Models\Purchase;
use App\Models\SaleEarning;
use App\Models\User;
use App\Models\UserNotification;
use Throwable;

class NotificationService
{
    private const DESIGN_SOLD = 'design_sold';

    // List only events wired to automatic backend actions, independent of Admin switches.
    private const CONNECTED_EVENTS = [self::DESIGN_SOLD];

    public function __construct(private readonly FirebaseNotificationService $firebase) {}

    public static function hasAutomaticTrigger(string $eventKey): bool
    {
        return in_array($eventKey, self::CONNECTED_EVENTS, true);
    }

    public function sendDesignSold(SaleEarning $earning, Purchase $purchase): void
    {
        $seller = $earning->seller;
        if (! $seller) {
            return;
        }

        $data = [
            'designId' => $earning->item_public_id,
            'orderId' => $purchase->paymentOrder?->public_id,
            'purchaseId' => $purchase->public_id,
            'earningId' => $earning->public_id,
            'paymentEnvironment' => $earning->payment_environment,
        ];

        $this->send($seller, self::DESIGN_SOLD, [
            'sellerName' => $seller->name,
            'buyerName' => $earning->buyer?->name ?: 'A buyer',
            'designTitle' => $earning->item_name,
            'designId' => $data['designId'],
            'orderId' => $data['orderId'],
            'amount' => '₹'.number_format($earning->seller_net_paise / 100, 2),
        ], $data);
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
