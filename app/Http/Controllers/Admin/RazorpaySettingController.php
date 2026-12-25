<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RazorpaySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RazorpaySettingController extends Controller
{
    public function update(Request $request, RazorpaySettings $settings): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $input = $request->validate([
            'mode' => ['required', Rule::in(['test', 'live'])],
            'action' => ['required', Rule::in(['check', 'save', 'activate'])],
            'revision' => ['required', 'integer', 'min:0'],
            'keyId' => ['nullable', 'string', 'max:128'],
            'keySecret' => ['nullable', 'string', 'max:255'],
            'webhookSecret' => ['nullable', 'string', 'max:255'],
            'currentPassword' => ['required_unless:action,check', 'nullable', 'current_password'],
            'confirmation' => ['required_if:action,activate', 'nullable', 'same:mode'],
        ]);

        $mode = $input['mode'];
        $credentials = $settings->credentials($mode);
        if ($input['action'] === 'check') {
            $settings->check($mode, $credentials);

            return back()->with('success', ucfirst($mode).' Razorpay credentials verified. No payment was created.');
        }

        $activate = $input['action'] === 'activate';
        if (! $activate) {
            if (filled($input['keyId'] ?? null) && $input['keyId'] !== $credentials['keyId'] && blank($input['keySecret'] ?? null)) {
                throw ValidationException::withMessages(['keySecret' => 'Enter the secret paired with the new key ID.']);
            }
            foreach (array_keys($credentials) as $key) {
                if (filled($input[$key] ?? null)) {
                    $credentials[$key] = $input[$key];
                }
            }
        }

        $settings->save($mode, $credentials, (int) $input['revision'], $activate);

        return back()->with('success', $activate
            ? ucfirst($mode).' mode is now active.'
            : ucfirst($mode).' credentials verified and saved. Checkout remains in '.ucfirst($settings->mode()).' mode.');
    }
}
