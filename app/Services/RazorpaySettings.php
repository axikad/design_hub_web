<?php

namespace App\Services;

use App\Models\RazorpaySetting;
use App\Models\WebhookEvent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class RazorpaySettings
{
    // One snapshot per request keeps new orders, pricing and credentials in the same mode.
    private ?RazorpaySetting $settings = null;

    private function settings(): RazorpaySetting
    {
        return $this->settings ??= RazorpaySetting::query()->findOrFail(1);
    }

    public function mode(): string
    {
        return $this->settings()->active_mode ?? strtolower((string) config('designhub.payment_environment', 'test'));
    }

    /** @return array{keyId: string, keySecret: string, webhookSecret: string} */
    public function credentials(string $mode): array
    {
        $saved = $this->settings()->getAttribute($mode.'_credentials');
        if ($saved !== null) {
            return $saved;
        }

        if ($mode === strtolower((string) config('designhub.payment_environment', 'test'))) {
            return [
                'keyId' => (string) config('designhub.razorpay_key_id'),
                'keySecret' => (string) config('designhub.razorpay_key_secret'),
                'webhookSecret' => (string) config('designhub.razorpay_webhook_secret'),
            ];
        }

        return array_map('strval', config('designhub.razorpay_profiles.'.$mode));
    }

    public function adminSummary(): array
    {
        $profiles = [];
        foreach (['test', 'live'] as $mode) {
            $credentials = $this->credentials($mode);
            $event = WebhookEvent::query()->where('payment_environment', $mode)->latest('id')->first(['event_type', 'created_at']);
            $profiles[$mode] = [
                'savedInAdmin' => $this->settings()->getRawOriginal($mode.'_credentials') !== null,
                'keyId' => $credentials['keyId'],
                'hasSecret' => filled($credentials['keySecret']),
                'hasWebhookSecret' => filled($credentials['webhookSecret']),
                'lastEvent' => $event?->event_type,
                'lastVerifiedAt' => $event?->created_at?->toIso8601String(),
            ];
        }

        return [
            'profiles' => $profiles,
            'revision' => $this->settings()->revision,
            'webhookUrl' => url('/api/v1/payments/webhook'),
        ];
    }

    public function check(string $mode, array $credentials): void
    {
        if (! str_starts_with($credentials['keyId'], 'rzp_'.$mode.'_') || blank($credentials['keySecret'])) {
            throw ValidationException::withMessages(['connection' => 'Enter a matching key ID and secret for this mode.']);
        }

        try {
            $response = Http::withBasicAuth($credentials['keyId'], $credentials['keySecret'])
                ->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(10)
                ->get('https://api.razorpay.com/v1/orders', ['count' => 1]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['connection' => 'Could not reach Razorpay. Try again.']);
        }

        if (! $response->successful() || $response->json('entity') !== 'collection') {
            throw ValidationException::withMessages(['connection' => 'Razorpay could not verify these credentials. Check the key ID and secret.']);
        }
    }

    public function save(string $mode, array $credentials, int $revision, bool $activate): void
    {
        $this->check($mode, $credentials);
        if ($activate && blank($credentials['webhookSecret'])) {
            throw ValidationException::withMessages(['connection' => 'Configure the webhook secret before switching modes.']);
        }

        DB::transaction(function () use ($mode, $credentials, $revision, $activate) {
            $settings = RazorpaySetting::query()->lockForUpdate()->findOrFail(1);
            if ($settings->revision !== $revision) {
                throw ValidationException::withMessages(['connection' => 'Settings changed. Reload the page and try again.']);
            }

            if ($activate) {
                $settings->active_mode = $mode;
            } else {
                $settings->setAttribute($mode.'_credentials', $credentials);
            }
            $settings->revision++;
            $settings->save();
        });
        $this->settings = null;
    }
}
