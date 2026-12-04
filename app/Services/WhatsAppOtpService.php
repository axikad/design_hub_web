<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class WhatsAppOtpService
{
    public function enabled(): bool
    {
        return (bool) SiteSetting::current()->whatsapp_otp_enabled;
    }

    public function send(string $phoneKey, string $code): void
    {
        $settings = SiteSetting::current();

        if (! $settings->whatsapp_otp_enabled) {
            return;
        }

        $token = trim((string) $settings->whatsapp_access_token);
        $phoneNumberId = trim((string) $settings->whatsapp_phone_number_id);
        $templateName = trim((string) $settings->whatsapp_otp_template_name);
        $language = trim((string) $settings->whatsapp_otp_template_language) ?: 'en';
        $apiVersion = $this->normalizedApiVersion((string) $settings->whatsapp_api_version);

        if ($token === '' || $phoneNumberId === '' || $templateName === '') {
            throw new InvalidArgumentException('WhatsApp OTP is enabled but its business token, phone number ID, or template is missing.');
        }

        $recipient = preg_replace('/\D+/', '', $phoneKey) ?? '';
        if ($recipient === '') {
            throw new InvalidArgumentException('The WhatsApp destination number is invalid.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($token)
                ->timeout(20)
                ->post("https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'template',
                    'template' => [
                        'name' => $templateName,
                        'language' => ['code' => $language],
                        'components' => [
                            [
                                'type' => 'body',
                                'parameters' => [[
                                    'type' => 'text',
                                    'text' => $code,
                                ]],
                            ],
                            [
                                'type' => 'button',
                                'sub_type' => 'url',
                                'index' => '0',
                                'parameters' => [[
                                    'type' => 'text',
                                    'text' => $code,
                                ]],
                            ],
                        ],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new InvalidArgumentException('Unable to connect to WhatsApp. Please try again.', previous: $exception);
        }

        if (! $response->successful()) {
            Log::warning('WhatsApp OTP delivery failed.', [
                'status' => $response->status(),
                'phone_number_id' => $phoneNumberId,
                'template' => $templateName,
                'error' => $response->json('error.message') ?? 'Unknown Meta API error',
                'error_code' => $response->json('error.code'),
            ]);

            throw new InvalidArgumentException('WhatsApp could not send the verification code. Please try again.');
        }
    }

    private function normalizedApiVersion(string $version): string
    {
        $version = strtolower(trim($version));

        return preg_match('/^v\d+\.\d+$/', $version) === 1 ? $version : 'v24.0';
    }
}
