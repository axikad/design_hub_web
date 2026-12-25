<?php

namespace App\Services;

use App\Models\SiteSetting;
use InvalidArgumentException;

class WhatsAppOtpService
{
    public function __construct(private readonly WhatsAppTemplateService $templates) {}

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

        $parameters = [['type' => 'text', 'text' => $code]];
        try {
            $this->templates->send(
                $settings,
                $phoneKey,
                trim((string) $settings->whatsapp_otp_template_name),
                trim((string) $settings->whatsapp_otp_template_language) ?: 'en',
                [
                    ['type' => 'body', 'parameters' => $parameters],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => $parameters],
                ],
            );
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('WhatsApp could not send the verification code. Please try again.', previous: $exception);
        }
    }
}
