<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\FirebaseNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;
use Throwable;

class NotificationAdminController extends Controller
{
    public function index(): Response
    {
        $settings = SiteSetting::current();

        return Inertia::render('admin/notifications/index', [
            'configuration' => [
                'enabled' => (bool) $settings->firebase_notifications_enabled,
                'configured' => is_array($settings->firebase_service_account),
                'projectId' => $settings->firebase_project_id,
            ],
            'users' => User::query()
                ->whereHas('deviceTokens')
                ->with(['deviceTokens' => fn ($query) => $query->latest('last_seen_at')])
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->public_id,
                    'name' => $user->name,
                    'phone' => ($user->country_code ?? '').($user->mobile_number ?? ''),
                    'devices' => $user->deviceTokens->map(fn (UserDeviceToken $token) => [
                        'id' => $token->id,
                        'name' => $token->device_name ?: ucfirst($token->platform ?: 'Device'),
                        'platform' => $token->platform,
                        'lastSeenAt' => $token->last_seen_at?->toIso8601String(),
                    ])->values(),
                ])->values(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'serviceAccount' => ['nullable', 'file', 'mimes:json,txt', 'max:64'],
        ]);

        $settings = SiteSetting::current();
        $credentials = null;

        if ($request->hasFile('serviceAccount')) {
            try {
                $credentials = json_decode($request->file('serviceAccount')->get(), true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw ValidationException::withMessages(['serviceAccount' => 'Choose a valid Firebase service-account JSON file.']);
            }

            $errors = [];
            foreach (['project_id', 'client_email', 'private_key', 'token_uri'] as $field) {
                if (blank($credentials[$field] ?? null)) {
                    $errors[] = $field;
                }
            }
            if (($credentials['type'] ?? null) !== 'service_account' || $errors !== []) {
                throw ValidationException::withMessages([
                    'serviceAccount' => 'This is not a complete Firebase service-account JSON file.',
                ]);
            }
        }

        if ($validated['enabled'] && $credentials === null && ! is_array($settings->firebase_service_account)) {
            throw ValidationException::withMessages([
                'serviceAccount' => 'Upload the Firebase service-account JSON before enabling notifications.',
            ]);
        }

        $payload = ['firebase_notifications_enabled' => $validated['enabled']];
        if ($credentials !== null) {
            $payload['firebase_service_account'] = $credentials;
            $payload['firebase_project_id'] = $credentials['project_id'];
            Cache::forget('firebase.oauth.'.hash('sha256', (string) $credentials['client_email']));
        }

        $settings->update($payload);
        SiteSetting::forgetCache();

        return back()->with('success', 'Firebase notification settings saved.');
    }

    public function sendTest(Request $request, FirebaseNotificationService $firebase): RedirectResponse
    {
        $validated = $request->validate([
            'userId' => ['required', 'string', 'exists:users,public_id'],
            'deviceId' => ['nullable', 'integer', 'exists:user_device_tokens,id'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            'route' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()->where('public_id', $validated['userId'])->firstOrFail();
        $tokens = $user->deviceTokens()
            ->when($validated['deviceId'] ?? null, fn ($query, $deviceId) => $query->whereKey($deviceId))
            ->get();

        if ($tokens->isEmpty()) {
            throw ValidationException::withMessages(['userId' => 'This user does not have an active mobile device token.']);
        }

        $sent = 0;
        $removed = 0;
        $errors = [];

        foreach ($tokens as $token) {
            try {
                $result = $firebase->send($token, $validated['title'], $validated['body'], [
                    'route' => $validated['route'] ?? '',
                    'type' => 'admin_test',
                ]);
                $sent += $result['sent'] ? 1 : 0;
                $removed += $result['invalidToken'] ? 1 : 0;
                if ($result['error'] && ! $result['invalidToken']) {
                    $errors[] = $result['error'];
                }
            } catch (Throwable $exception) {
                report($exception);
                $errors[] = $exception->getMessage();
            }
        }

        if ($sent === 0) {
            throw ValidationException::withMessages([
                'userId' => $removed > 0
                    ? 'The saved device token had expired and was removed. Ask the user to open the app and sign in again.'
                    : ($errors[0] ?? 'The test notification could not be sent.'),
            ]);
        }

        $message = "Test notification sent to {$sent} device".($sent === 1 ? '' : 's').'.';
        if ($removed > 0) {
            $message .= " {$removed} expired token".($removed === 1 ? ' was' : 's were').' removed.';
        }

        return back()->with('success', $message);
    }
}
