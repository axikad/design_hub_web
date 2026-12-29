<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SiteConfigurationController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = SiteSetting::current();
        $branding = $settings->toBranding();

        $branding['logoUrl'] = $this->absoluteUrl($branding['logoUrl']);
        $branding['faviconUrl'] = route('api.v1.site-icon');

        return ApiResponse::data([
            'branding' => $branding,
            'seo' => $settings->toSeo(),
            'appStores' => $settings->toAppStores(),
        ], message: 'Site configuration loaded successfully.')
            ->header('Cache-Control', 'public, max-age=300');
    }

    public function icon(): StreamedResponse
    {
        $settings = SiteSetting::current();
        $path = $settings->favicon_path ?: $settings->logo_path;

        abort_unless($path && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'Content-Disposition' => 'inline',
        ]);
    }

    private function absoluteUrl(?string $path): ?string
    {
        return $path ? url($path) : null;
    }
}
