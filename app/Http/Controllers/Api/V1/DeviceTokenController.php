<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserDeviceToken;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'deviceId' => ['required', 'string', 'max:255'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'deviceName' => ['nullable', 'string', 'max:255'],
            'fcmToken' => ['required', 'string', 'max:4096'],
        ]);

        $user = $request->user();
        $accessTokenId = $request->user()->currentAccessToken()?->id;
        $tokenHash = hash('sha256', $validated['fcmToken']);

        $device = DB::transaction(function () use ($user, $accessTokenId, $validated, $tokenHash) {
            $isMobileDevice = in_array($validated['platform'], ['android', 'ios'], true);

            if ($accessTokenId !== null && $isMobileDevice) {
                $user->tokens()
                    ->where('name', 'mobile')
                    ->where('id', '!=', $accessTokenId)
                    ->delete();
            }

            UserDeviceToken::query()
                ->where('fcm_token_hash', $tokenHash)
                ->where('user_id', '!=', $user->id)
                ->delete();

            if ($isMobileDevice) {
                $user->deviceTokens()
                    ->whereIn('platform', ['android', 'ios'])
                    ->where('device_id', '!=', $validated['deviceId'])
                    ->delete();
            }

            return $user->deviceTokens()->updateOrCreate(
                ['device_id' => $validated['deviceId']],
                [
                    'personal_access_token_id' => $accessTokenId,
                    'platform' => $validated['platform'],
                    'device_name' => $validated['deviceName'] ?? null,
                    'fcm_token' => $validated['fcmToken'],
                    'fcm_token_hash' => $tokenHash,
                    'last_seen_at' => now(),
                ],
            );
        });

        return ApiResponse::data([
            'deviceId' => $device->device_id,
            'platform' => $device->platform,
            'registeredAt' => $device->updated_at?->toIso8601String(),
        ], message: 'Notification device registered successfully.');
    }
}
