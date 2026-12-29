<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class WhatsAppTemplateService
{
    public function sendSellerApproval(SiteSetting $settings, string $recipient, string $firstName): void
    {
        $this->send(
            $settings,
            $recipient,
            'seller_kyc_approved_bilingual',
            'en',
            [[
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $firstName],
                    ['type' => 'text', 'text' => $firstName],
                ],
            ]],
        );
    }

    public function sendKycAlert(SiteSetting $settings, string $recipient): void
    {
        $this->send(
            $settings,
            $recipient,
            $settings->whatsapp_kyc_template,
            $settings->whatsapp_kyc_language,
        );
    }

    public function send(SiteSetting $settings, string $recipient, string $name, string $language, array $components = []): void
    {
        $token = trim((string) $settings->whatsapp_access_token);
        $phoneNumberId = trim((string) $settings->whatsapp_phone_number_id);
        $version = strtolower(trim((string) $settings->whatsapp_api_version));
        if (! preg_match('/^v\d+\.\d+$/', $version)) {
            $version = 'v24.0';
        }
        if ($token === '' || ! ctype_digit($phoneNumberId) || blank($name)) {
            throw new InvalidArgumentException('Configure the WhatsApp business token, phone number ID and template first.');
        }
        $recipient = preg_replace('/\D+/', '', $recipient);
        if ($recipient === '') {
            throw new InvalidArgumentException('The WhatsApp destination number is invalid.');
        }

        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($components !== []) {
            $template['components'] = $components;
        }
        try {
            $response = Http::acceptJson()->asJson()->withToken($token)->withoutRedirecting()->timeout(20)
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'template',
                    'template' => $template,
                ]);
        } catch (ConnectionException) {
            throw new InvalidArgumentException('Unable to connect to WhatsApp. Please try again.');
        }

        if (! $response->successful() || blank($response->json('messages.0.id'))) {
            Log::warning('WhatsApp template request failed.', [
                'status' => $response->status(),
                'template' => $name,
                'error_code' => $response->json('error.code'),
            ]);
            throw new InvalidArgumentException('WhatsApp could not send this message. Check the template and sender settings.');
        }
    }
}
