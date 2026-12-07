<?php

namespace App\Services\Gst;

use App\Models\SiteSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GstZenGstinVerificationService
{
    private const ENDPOINT = 'https://my.gstzen.in/api/gstin-validator/';

    public function enabled(): bool
    {
        $settings = SiteSetting::current();

        return (bool) $settings->gstzen_enabled && filled($settings->gstzen_api_token);
    }

    /** @return array<string, mixed> */
    public function verify(string $gstin): array
    {
        $settings = SiteSetting::current();

        if (! $settings->gstzen_enabled || blank($settings->gstzen_api_token)) {
            throw new RuntimeException('GSTZen verification is not configured. Enable it and save the API token in Site settings.');
        }

        try {
            $response = $this->client((string) $settings->gstzen_api_token)
                ->post(self::ENDPOINT, ['gstin' => strtoupper(trim($gstin))]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('GSTZen could not be reached. Please try again.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('GSTZen returned HTTP '.$response->status().'. Please try again or check the subscription.');
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('GSTZen returned an unreadable response.');
        }

        if ((int) ($payload['status'] ?? 0) !== 1) {
            throw new RuntimeException((string) ($payload['message'] ?? 'GSTZen could not verify this GSTIN.'));
        }

        return $payload;
    }

    private function client(string $token): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withHeaders(['Token' => $token])
            ->connectTimeout(10)
            ->timeout(30)
            ->retry(2, 250, throw: false);
    }
}
