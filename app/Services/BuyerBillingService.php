<?php

namespace App\Services;

use App\Models\BuyerBillingProfile;
use App\Models\User;
use App\Support\IndiaGstState;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class BuyerBillingService
{
    /**
     * Build the immutable checkout snapshot without changing the saved profile.
     *
     * @param  array<string, mixed>|null  $input
     * @return array{snapshot: array<string, mixed>, hash: string, saveToProfile: bool}
     */
    public function prepare(User $buyer, ?array $input, ?string $legacyStateCode = null): array
    {
        $provided = $input !== null;
        $input ??= $this->savedProfileInput($buyer);

        $inputState = $this->clean($input['stateCode'] ?? null);
        if ($inputState !== null && $legacyStateCode !== null && $inputState !== $legacyStateCode) {
            throw ValidationException::withMessages([
                'billingDetails.stateCode' => 'Billing state must match buyerStateCode.',
            ]);
        }

        $stateCode = $inputState ?? $legacyStateCode;
        if ($stateCode !== null && ! in_array($stateCode, IndiaGstState::codes(), true)) {
            throw ValidationException::withMessages([
                'billingDetails.stateCode' => 'Select a valid Indian billing state.',
            ]);
        }

        $hasGstin = filter_var($input['hasGstin'] ?? false, FILTER_VALIDATE_BOOL);
        $gstin = strtoupper((string) preg_replace('/\s+/', '', (string) ($input['gstin'] ?? '')));
        $legalName = $this->clean($input['legalName'] ?? null);
        $addressLine1 = $this->clean($input['addressLine1'] ?? null);
        $city = $this->clean($input['city'] ?? null);
        $postalCode = $this->clean($input['postalCode'] ?? null);

        if ($hasGstin) {
            $errors = [];

            if ($stateCode === null) {
                $errors['billingDetails.stateCode'] = 'Billing state is required when GSTIN is provided.';
            }
            if (! $this->isValidGstin($gstin)) {
                $errors['billingDetails.gstin'] = 'Enter a valid 15-character GSTIN.';
            } elseif ($stateCode !== null && ! str_starts_with($gstin, $stateCode)) {
                $errors['billingDetails.gstin'] = 'GSTIN must begin with the selected two-digit state code.';
            }
            if ($legalName === null) {
                $errors['billingDetails.legalName'] = 'Legal or business name is required when GSTIN is provided.';
            }
            if ($addressLine1 === null) {
                $errors['billingDetails.addressLine1'] = 'Billing address is required when GSTIN is provided.';
            }
            if ($city === null) {
                $errors['billingDetails.city'] = 'Billing city is required when GSTIN is provided.';
            }
            if ($postalCode === null || ! preg_match('/^[1-9][0-9]{5}$/', $postalCode)) {
                $errors['billingDetails.postalCode'] = 'Enter a valid six-digit Indian PIN code.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $snapshot = [
            'countryCode' => 'IN',
            'stateCode' => $stateCode,
            'stateName' => $stateCode === null ? null : IndiaGstState::name($stateCode),
            'hasGstin' => $hasGstin,
            'gstin' => $hasGstin ? $gstin : null,
            'gstinVerificationStatus' => $hasGstin ? 'unverified' : 'not_provided',
            'legalName' => $hasGstin ? $legalName : ($legalName ?? $buyer->name),
            'tradeName' => $hasGstin ? $this->clean($input['tradeName'] ?? null) : null,
            'addressLine1' => $addressLine1,
            'addressLine2' => $this->clean($input['addressLine2'] ?? null),
            'city' => $city,
            'postalCode' => $postalCode,
            'capturedAt' => now()->toIso8601String(),
        ];

        return [
            'snapshot' => $snapshot,
            'hash' => $this->snapshotHash($snapshot),
            'saveToProfile' => $provided && filter_var($input['saveToProfile'] ?? false, FILTER_VALIDATE_BOOL),
        ];
    }

    /** @param array<string, mixed> $prepared */
    public function saveProfile(User $buyer, array $prepared): void
    {
        if (! ($prepared['saveToProfile'] ?? false)) {
            return;
        }

        $snapshot = $prepared['snapshot'];
        if (($snapshot['stateCode'] ?? null) === null) {
            return;
        }

        BuyerBillingProfile::query()->updateOrCreate(
            ['user_id' => $buyer->id],
            [
                'country_code' => 'IN',
                'state_code' => $snapshot['stateCode'],
                'has_gstin' => $snapshot['hasGstin'],
                'gstin' => $snapshot['gstin'],
                'gstin_verification_status' => $snapshot['gstinVerificationStatus'],
                'legal_name' => $snapshot['legalName'],
                'trade_name' => $snapshot['tradeName'],
                'address_line_1' => $snapshot['addressLine1'],
                'address_line_2' => $snapshot['addressLine2'],
                'city' => $snapshot['city'],
                'postal_code' => $snapshot['postalCode'],
                'verified_at' => null,
            ],
        );
    }

    /** @param array<string, mixed> $snapshot */
    public function snapshotHash(array $snapshot): string
    {
        return hash('sha256', json_encode(Arr::except($snapshot, ['capturedAt']), JSON_THROW_ON_ERROR));
    }

    public function isValidGstin(string $gstin): bool
    {
        if (! preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/', $gstin)) {
            return false;
        }

        $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $sum = 0;
        $factor = 2;

        for ($index = 13; $index >= 0; $index--) {
            $codePoint = strpos($chars, $gstin[$index]);
            if ($codePoint === false) {
                return false;
            }

            $product = $factor * $codePoint;
            $factor = $factor === 2 ? 1 : 2;
            $sum += intdiv($product, 36) + ($product % 36);
        }

        $checkCodePoint = (36 - ($sum % 36)) % 36;

        return $gstin[14] === $chars[$checkCodePoint];
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** @return array<string, mixed> */
    private function savedProfileInput(User $buyer): array
    {
        $profile = $buyer->buyerBillingProfile;

        if ($profile === null) {
            return [];
        }

        return [
            'stateCode' => $profile->state_code,
            'hasGstin' => $profile->has_gstin,
            'gstin' => $profile->gstin,
            'legalName' => $profile->legal_name,
            'tradeName' => $profile->trade_name,
            'addressLine1' => $profile->address_line_1,
            'addressLine2' => $profile->address_line_2,
            'city' => $profile->city,
            'postalCode' => $profile->postal_code,
        ];
    }
}
