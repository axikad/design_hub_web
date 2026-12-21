<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\OtpChallenge;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OtpService
{
    public function __construct(
        private readonly WhatsAppOtpService $whatsApp,
        private readonly OtpCodeService $codes,
    ) {}

    public function request(
        string $flow,
        ?string $name,
        string $countryCode,
        string $mobileNumber,
        array $machineIds = [],
        ?string $referralCode = null,
    ): void {
        $phoneKey = PhoneNormalizer::key($countryCode, $mobileNumber);
        if ($phoneKey === null) {
            throw new \InvalidArgumentException('Enter a valid mobile number.');
        }

        if ($flow === 'register' && filled($referralCode)) {
            $registrantDigits = preg_replace('/\D+/', '', $mobileNumber) ?? '';
            $referralDigits = preg_replace('/\D+/', '', (string) $referralCode) ?? '';
            if ($registrantDigits !== '' && $registrantDigits === $referralDigits) {
                throw new \InvalidArgumentException('You cannot use your own mobile number as a referral code.');
            }
        }

        $existingUser = User::query()->where('phone_key', $phoneKey)->first();

        if ($flow === 'register') {
            if ($existingUser !== null) {
                throw new \InvalidArgumentException('This mobile number is already registered. Try logging in.');
            }
            $this->validateRegistrationName($name);
        } elseif ($flow === 'login') {
            if ($existingUser === null) {
                throw new \InvalidArgumentException('No account found for this mobile number. Register first.');
            }

            if ($existingUser->status !== 'active' || ! $existingUser->allow_otp_login) {
                throw new \InvalidArgumentException('OTP login is not available for this account.');
            }
        } else {
            throw new \InvalidArgumentException('Invalid authentication flow.');
        }

        $referrer = $flow === 'register'
            ? $this->resolveReferrer($referralCode, $phoneKey)
            : null;

        $latest = OtpChallenge::query()
            ->where('phone_key', $phoneKey)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($latest !== null) {
            $seconds = config('designhub.otp_resend_seconds');
            if ($latest->last_sent_at->diffInSeconds(now()) < $seconds) {
                throw new \InvalidArgumentException('Please wait before requesting another OTP.');
            }
        }

        $code = $this->codes->generate();
        $challenge = OtpChallenge::query()->create([
            'phone_key' => $phoneKey,
            'flow' => $flow,
            'name' => $flow === 'register' ? trim((string) $name) : null,
            'referrer_id' => $referrer?->id,
            'machine_ids' => $flow === 'register' ? array_values($machineIds) : null,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes((int) config('designhub.otp_ttl_minutes')),
            'last_sent_at' => now(),
        ]);

        try {
            $this->whatsApp->send($phoneKey, $code);
        } catch (\Throwable $exception) {
            $challenge->delete();
            throw $exception;
        }

        if (config('designhub.otp_log_code')) {
            Log::info('DesignHub OTP issued', ['phone_key' => $phoneKey, 'code' => $code]);
        }
    }

    public function verify(
        string $flow,
        ?string $name,
        string $countryCode,
        string $mobileNumber,
        string $code,
        array $machineIds = [],
    ): User {
        $phoneKey = PhoneNormalizer::key($countryCode, $mobileNumber);
        if ($phoneKey === null) {
            throw new \InvalidArgumentException('Enter a valid mobile number.');
        }

        $challenge = OtpChallenge::query()
            ->where('phone_key', $phoneKey)
            ->where('flow', $flow)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($challenge === null) {
            throw new \InvalidArgumentException('Request a new OTP to continue.');
        }

        if ($challenge->expires_at->isPast()) {
            throw new \InvalidArgumentException('This OTP has expired. Request a new code.');
        }

        if ($challenge->attempts >= (int) config('designhub.otp_max_attempts')) {
            throw new \InvalidArgumentException('Too many attempts. Request a new OTP.');
        }

        $challenge->increment('attempts');

        if (! Hash::check($code, $challenge->code_hash)) {
            throw new \InvalidArgumentException('The OTP you entered is incorrect.');
        }

        $challenge->update(['consumed_at' => now()]);

        if ($flow === 'register') {
            $this->validateRegistrationName($name ?? $challenge->name);
            $requestedMachineIds = collect($challenge->machine_ids ?? [])->sort()->values();
            $verifiedMachineIds = collect($machineIds)->sort()->values();

            if ($requestedMachineIds->isEmpty() || $requestedMachineIds->all() !== $verifiedMachineIds->all()) {
                throw new \InvalidArgumentException('Selected machines do not match the registration request. Request a new OTP.');
            }

            $mobileRegistrationRole = SiteSetting::current()->defaultMobileRegistrationRole;

            if ($mobileRegistrationRole === null || $mobileRegistrationRole->isSuperAdmin() || $mobileRegistrationRole->hasPermission('dashboard.read')) {
                $mobileRegistrationRole = Role::query()->firstOrCreate(
                    ['slug' => 'marketplace_user'],
                    ['name' => 'Marketplace User'],
                );
            }

            $user = User::query()->create([
                'role_id' => $mobileRegistrationRole->id,
                'referrer_id' => $challenge->referrer_id,
                'name' => trim((string) ($name ?? $challenge->name)),
                'country_code' => $countryCode,
                'mobile_number' => preg_replace('/\D+/', '', $mobileNumber),
                'phone_key' => $phoneKey,
                'email' => null,
                'password' => null,
                'allow_otp_login' => true,
                'allow_password_login' => false,
            ]);

            $machineDatabaseIds = Machine::query()
                ->whereIn('public_id', $verifiedMachineIds)
                ->where('is_active', true)
                ->pluck('id');
            $user->machines()->sync($machineDatabaseIds);

            return $user->load('machines');
        }

        $user = User::query()->where('phone_key', $phoneKey)->first();
        if ($user === null) {
            throw new \InvalidArgumentException('No account found for this mobile number.');
        }

        if ($user->status !== 'active' || ! $user->allow_otp_login) {
            throw new \InvalidArgumentException('OTP login is not available for this account.');
        }

        return $user;
    }

    private function validateRegistrationName(?string $name): void
    {
        $trimmed = trim((string) $name);
        $len = Str::length($trimmed);
        if ($len < 2 || $len > 40) {
            throw new \InvalidArgumentException('Name must be between 2 and 40 characters.');
        }
    }

    private function resolveReferrer(?string $referralCode, string $registrantPhoneKey): ?User
    {
        $code = trim((string) $referralCode);
        if ($code === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $code) ?? '';
        if ($digits === '') {
            throw new \InvalidArgumentException('Enter a valid referral code.');
        }

        $referrer = User::query()
            ->where('status', 'active')
            ->where(function ($query) use ($code, $digits): void {
                $query->where('phone_key', $code)
                    ->orWhere('mobile_number', $digits);
            })
            ->first();

        if ($referrer === null) {
            throw new \InvalidArgumentException('This referral code is not valid.');
        }

        if ($referrer->phone_key === $registrantPhoneKey) {
            throw new \InvalidArgumentException('You cannot use your own mobile number as a referral code.');
        }

        return $referrer;
    }
}
