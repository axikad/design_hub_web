<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Services\WhatsAppTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class SiteSettingController extends Controller
{
    public function edit(Request $request): Response
    {
        $settings = SiteSetting::current();

        return Inertia::render('admin/settings/site', [
            'kycAlerts' => $request->user()->isSuperAdmin() ? [
                'enabled' => $settings->whatsapp_kyc_enabled,
                'recipients' => $settings->kycAlertRecipients(),
                'template' => $settings->whatsapp_kyc_template,
                'language' => $settings->whatsapp_kyc_language,
                'senderReady' => filled($settings->whatsapp_access_token) && filled($settings->whatsapp_phone_number_id),
                'reviewUrl' => route('admin.seller-kyc.index', ['status' => 'under_review']),
            ] : null,
            'settings' => [
                ...$settings->toBranding(),
                ...$settings->toAppStores(),
                ...collect($settings->toSeo())->mapWithKeys(fn ($value, $key) => ['seo'.ucfirst($key) => $value])->all(),
                'defaultRegistrationRoleId' => $settings->default_registration_role_id,
                'defaultMobileRegistrationRoleId' => $settings->default_mobile_registration_role_id
                    ?? Role::query()->where('slug', 'marketplace_user')->value('id'),
                'imageSearchSimilarity' => $settings->image_search_similarity,
                'duplicateImageSimilarity' => $settings->duplicate_image_similarity,
                'otpTestModeEnabled' => (bool) $settings->otp_test_mode_enabled,
                'otpTestCodeConfigured' => filled($settings->otp_test_code),
                'whatsappOtpEnabled' => (bool) $settings->whatsapp_otp_enabled,
                'whatsappTokenConfigured' => filled($settings->whatsapp_access_token),
                'whatsappPhoneNumberId' => $settings->whatsapp_phone_number_id ?? '',
                'whatsappOtpTemplateName' => $settings->whatsapp_otp_template_name ?? '',
                'whatsappOtpTemplateLanguage' => $settings->whatsapp_otp_template_language ?? 'en',
                'whatsappApiVersion' => $settings->whatsapp_api_version ?? 'v24.0',
                'gstzenEnabled' => (bool) $settings->gstzen_enabled,
                'gstzenTokenConfigured' => filled($settings->gstzen_api_token),
            ],
            'registrationRoles' => Role::query()
                ->where('slug', '!=', 'super_admin')
                ->whereHas('permissions', fn ($query) => $query->where('slug', 'dashboard.read')->where('is_active', true))
                ->whereDoesntHave('permissions', fn ($query) => $query->where('slug', 'marketplace.manage_own')->where('is_active', true))
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),
            'mobileRegistrationRoles' => Role::query()
                ->where('slug', '!=', 'super_admin')
                ->whereHas('permissions', fn ($query) => $query->where('slug', 'marketplace.manage_own')->where('is_active', true))
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),
        ]);
    }

    public function updateKycAlerts(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $input = $request->validate([
            'enabled' => ['required', 'boolean'],
            'recipients' => ['present', 'required_if:enabled,true', 'array', 'list', 'max:20'],
            'recipients.*' => ['required', 'string', 'distinct', 'regex:/^\+[1-9]\d{7,14}$/'],
            'template' => ['required', 'string', 'regex:/^[a-z0-9_]+$/', 'max:120'],
            'language' => ['required', 'string', 'regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/', 'max:20'],
            'consent' => ['accepted_if:enabled,true'],
        ], [
            'recipients.required_if' => 'Add at least one reviewer to turn on alerts.',
            'recipients.max' => 'Add up to 20 reviewers.',
            'recipients.*.required' => 'Enter a WhatsApp number or remove this row.',
            'recipients.*.distinct' => 'This number is already listed.',
            'recipients.*.regex' => 'Use the country code and digits only, for example +919876543210.',
            'consent.accepted_if' => 'Confirm that all reviewers agreed to receive WhatsApp alerts.',
        ]);
        $settings = SiteSetting::current();
        if ($input['enabled'] && (blank($settings->whatsapp_access_token) || blank($settings->whatsapp_phone_number_id))) {
            return back()->withErrors(['recipients' => 'Save the WhatsApp business token and phone number ID first.']);
        }
        $settings->update([
            'whatsapp_kyc_enabled' => $input['enabled'],
            'whatsapp_kyc_recipient' => null,
            'whatsapp_kyc_recipients' => $input['recipients'],
            'whatsapp_kyc_template' => $input['template'],
            'whatsapp_kyc_language' => $input['language'],
        ]);
        SiteSetting::forgetCache();

        return back()->with('success', 'WhatsApp KYC alert settings saved.');
    }

    public function testKycAlert(Request $request, WhatsAppTemplateService $templates): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $input = $request->validate([
            'consent' => ['accepted'],
            'recipient' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
        ]);
        $settings = SiteSetting::current();
        if (! in_array($input['recipient'], $settings->kycAlertRecipients(), true)) {
            return back()->withErrors(['recipient' => 'Save this reviewer’s WhatsApp number before testing.']);
        }
        try {
            $templates->sendKycAlert($settings, $input['recipient']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['recipient' => $exception->getMessage()]);
        }

        return back()->with('success', 'WhatsApp accepted the test alert. Check the reviewer’s phone.');
    }

    public function testSellerApproval(Request $request, WhatsAppTemplateService $templates): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $input = $request->validate([
            'testRecipient' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'testName' => ['required', 'string', 'max:60', 'not_regex:/[\r\n\t]/'],
            'testConsent' => ['accepted'],
        ], [
            'testRecipient.regex' => 'Enter a WhatsApp number with its country code, such as +919876543210.',
            'testConsent.accepted' => 'Confirm that the recipient agreed to receive this test.',
        ]);

        try {
            $templates->sendSellerApproval(SiteSetting::current(), $input['testRecipient'], $input['testName']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['testRecipient' => $exception->getMessage()]);
        }

        return back()->with('success', 'WhatsApp accepted the seller approval test. Check the recipient’s phone.');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'tagline' => ['required', 'string', 'min:2', 'max:160'],
            'seoTitle' => ['required', 'string', 'min:2', 'max:100'],
            'seoDescription' => ['required', 'string', 'min:20', 'max:255'],
            'seoKeywords' => ['nullable', 'string', 'max:1000'],
            'playStoreUrl' => ['nullable', 'string', 'max:2048', 'url:https', 'regex:~^https://play\.google\.com/store/apps/details\?id=[a-zA-Z0-9_.]+(?:&[^#]*)?$~D'],
            'appStoreUrl' => ['nullable', 'string', 'max:2048', 'url:https', 'regex:~^https://apps\.apple\.com/(?:[a-zA-Z]{2}/)?app/(?:[^/?#]+/)?id\d+(?:\?[^#]*)?$~D'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,jpg,jpeg,ico,svg', 'max:1024'],
            'defaultRegistrationRoleId' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(fn ($query) => $query->where('slug', '!=', 'super_admin')),
            ],
            'defaultMobileRegistrationRoleId' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(fn ($query) => $query->where('slug', '!=', 'super_admin')),
            ],
            'imageSearchSimilarity' => ['required', 'integer', 'between:1,100'],
            'duplicateImageSimilarity' => ['required', 'integer', 'between:1,100', 'gte:imageSearchSimilarity'],
            'otpTestModeEnabled' => ['required', 'boolean'],
            'otpTestCode' => ['nullable', 'string', 'digits:'.(int) config('designhub.otp_length')],
            'whatsappOtpEnabled' => ['required', 'boolean'],
            'whatsappBusinessToken' => ['nullable', 'string', 'max:4096'],
            'whatsappPhoneNumberId' => ['nullable', 'string', 'regex:/^\d+$/', 'max:100'],
            'whatsappOtpTemplateName' => ['nullable', 'string', 'regex:/^[a-z0-9_]+$/', 'max:120'],
            'whatsappOtpTemplateLanguage' => ['nullable', 'string', 'regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/', 'max:20'],
            'whatsappApiVersion' => ['nullable', 'string', 'regex:/^v\d+\.\d+$/', 'max:20'],
            'gstzenEnabled' => ['required', 'boolean'],
            'gstzenApiToken' => ['nullable', 'string', 'max:4096'],
        ]);

        $setting = SiteSetting::current();

        if ($validated['otpTestModeEnabled'] && blank($validated['otpTestCode'] ?? null) && blank($setting->otp_test_code)) {
            return back()
                ->withErrors(['otpTestCode' => 'Enter the fixed test OTP code.'])
                ->withInput($request->except(['otpTestCode', 'whatsappBusinessToken', 'gstzenApiToken']));
        }

        if ($validated['whatsappOtpEnabled']) {
            $whatsappErrors = [];
            if (blank($validated['whatsappBusinessToken'] ?? null) && blank($setting->whatsapp_access_token)) {
                $whatsappErrors['whatsappBusinessToken'] = 'Enter the Meta WhatsApp business access token.';
            }
            if (blank($validated['whatsappPhoneNumberId'] ?? null)) {
                $whatsappErrors['whatsappPhoneNumberId'] = 'Enter the WhatsApp phone number ID.';
            }
            if (blank($validated['whatsappOtpTemplateName'] ?? null)) {
                $whatsappErrors['whatsappOtpTemplateName'] = 'Enter the approved authentication template name.';
            }
            if ($whatsappErrors !== []) {
                return back()->withErrors($whatsappErrors)->withInput($request->except(['whatsappBusinessToken', 'gstzenApiToken']));
            }
        }

        if ($validated['gstzenEnabled'] && blank($validated['gstzenApiToken'] ?? null) && blank($setting->gstzen_api_token)) {
            return back()
                ->withErrors(['gstzenApiToken' => 'Enter the GSTZen API token.'])
                ->withInput($request->except(['otpTestCode', 'whatsappBusinessToken', 'gstzenApiToken']));
        }

        $registrationRole = Role::query()->findOrFail($validated['defaultRegistrationRoleId']);
        $mobileRegistrationRole = Role::query()->findOrFail($validated['defaultMobileRegistrationRoleId']);

        if (! $registrationRole->hasPermission('dashboard.read')) {
            return back()->withErrors([
                'defaultRegistrationRoleId' => 'The registration role must have dashboard access.',
            ]);
        }

        if (! $mobileRegistrationRole->hasPermission('marketplace.manage_own')) {
            return back()->withErrors([
                'defaultMobileRegistrationRoleId' => 'The mobile registration role must use owner-only marketplace access.',
            ]);
        }

        $payload = [
            'name' => trim($validated['name']),
            'tagline' => trim($validated['tagline']),
            'seo_title' => trim($validated['seoTitle']),
            'seo_description' => trim($validated['seoDescription']),
            'seo_keywords' => trim((string) ($validated['seoKeywords'] ?? '')) ?: null,
            'default_registration_role_id' => $registrationRole->id,
            'default_mobile_registration_role_id' => $mobileRegistrationRole->id,
            'image_search_similarity' => $validated['imageSearchSimilarity'],
            'duplicate_image_similarity' => $validated['duplicateImageSimilarity'],
            'otp_test_mode_enabled' => $validated['otpTestModeEnabled'],
            'whatsapp_otp_enabled' => $validated['whatsappOtpEnabled'],
            'whatsapp_phone_number_id' => trim((string) ($validated['whatsappPhoneNumberId'] ?? '')) ?: null,
            'whatsapp_otp_template_name' => trim((string) ($validated['whatsappOtpTemplateName'] ?? '')) ?: null,
            'whatsapp_otp_template_language' => trim((string) ($validated['whatsappOtpTemplateLanguage'] ?? '')) ?: 'en',
            'whatsapp_api_version' => strtolower(trim((string) ($validated['whatsappApiVersion'] ?? ''))) ?: 'v24.0',
            'gstzen_enabled' => $validated['gstzenEnabled'],
        ];

        if (array_key_exists('playStoreUrl', $validated)) {
            $payload['play_store_url'] = $validated['playStoreUrl'];
        }
        if (array_key_exists('appStoreUrl', $validated)) {
            $payload['app_store_url'] = $validated['appStoreUrl'];
        }

        if (filled($validated['otpTestCode'] ?? null)) {
            $payload['otp_test_code'] = $validated['otpTestCode'];
        }

        if (filled($validated['whatsappBusinessToken'] ?? null)) {
            $payload['whatsapp_access_token'] = trim($validated['whatsappBusinessToken']);
        }

        if (filled($validated['gstzenApiToken'] ?? null)) {
            $payload['gstzen_api_token'] = trim($validated['gstzenApiToken']);
        }

        if ($request->hasFile('logo')) {
            if ($setting->logo_path) {
                Storage::disk('public')->delete($setting->logo_path);
            }
            $payload['logo_path'] = $request->file('logo')->store('site', 'public');
        }

        if ($request->hasFile('favicon')) {
            if ($setting->favicon_path) {
                Storage::disk('public')->delete($setting->favicon_path);
            }
            $payload['favicon_path'] = $request->file('favicon')->store('site', 'public');
        }

        $setting->update($payload);
        SiteSetting::forgetCache();

        return redirect()->route('admin.settings.site.edit')->with('success', 'Site settings saved.');
    }
}
