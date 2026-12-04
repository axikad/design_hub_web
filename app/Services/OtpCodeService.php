<?php

namespace App\Services;

use App\Models\SiteSetting;

class OtpCodeService
{
    public function generate(): string
    {
        $length = (int) config('designhub.otp_length');
        $settings = SiteSetting::current();
        $testCode = (string) $settings->otp_test_code;

        if ($settings->otp_test_mode_enabled && $this->isValid($testCode, $length)) {
            return $testCode;
        }

        // Automated tests can keep a predictable code without affecting runtime settings.
        $automatedTestCode = (string) config('designhub.otp_static_code');
        if (app()->runningUnitTests() && config('designhub.otp_static_enabled') && $this->isValid($automatedTestCode, $length)) {
            return $automatedTestCode;
        }

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    private function isValid(string $code, int $length): bool
    {
        return strlen($code) === $length && ctype_digit($code);
    }
}
