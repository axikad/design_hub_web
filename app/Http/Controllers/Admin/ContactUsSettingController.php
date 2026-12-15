<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\ContactUsSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContactUsSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/settings/contact-us', [
            'settings' => ContactUsSettings::merge(SiteSetting::current()->contact_us_settings),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'pageEnabled' => ['required', 'boolean'],
            'heading' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['required', 'string', 'min:10', 'max:500'],
            'emailEnabled' => ['required', 'boolean'],
            'email' => [Rule::requiredIf($request->boolean('emailEnabled')), 'nullable', 'email:rfc', 'max:255'],
            'phoneEnabled' => ['required', 'boolean'],
            'phone' => [Rule::requiredIf($request->boolean('phoneEnabled')), 'nullable', 'string', 'regex:/^[0-9+()\-\s]+$/', 'max:40'],
            'whatsappEnabled' => ['required', 'boolean'],
            'whatsappNumber' => [Rule::requiredIf($request->boolean('whatsappEnabled')), 'nullable', 'string', 'regex:/^\d{8,15}$/'],
            'addressEnabled' => ['required', 'boolean'],
            'address' => [Rule::requiredIf($request->boolean('addressEnabled')), 'nullable', 'string', 'max:1000'],
            'businessHours' => ['nullable', 'string', 'max:255'],
            'mapEnabled' => ['required', 'boolean'],
            'mapUrl' => [Rule::requiredIf($request->boolean('mapEnabled')), 'nullable', 'url:http,https', 'max:2048'],
        ]);

        $settings = SiteSetting::current();
        $settings->update(['contact_us_settings' => [
            ...$validated,
            'heading' => trim($validated['heading']),
            'description' => trim($validated['description']),
            'email' => strtolower(trim((string) ($validated['email'] ?? ''))),
            'phone' => trim((string) ($validated['phone'] ?? '')),
            'whatsappNumber' => trim((string) ($validated['whatsappNumber'] ?? '')),
            'address' => trim((string) ($validated['address'] ?? '')),
            'businessHours' => trim((string) ($validated['businessHours'] ?? '')),
            'mapUrl' => trim((string) ($validated['mapUrl'] ?? '')),
        ]]);
        SiteSetting::forgetCache();

        return back()->with('success', 'Contact Us settings saved.');
    }
}
