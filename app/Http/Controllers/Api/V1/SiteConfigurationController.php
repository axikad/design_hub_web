<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SiteConfigurationController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = SiteSetting::current();
        $branding = $settings->toBranding();

        $branding['logoUrl'] = $this->absoluteUrl($branding['logoUrl']);
        $branding['faviconUrl'] = $this->absoluteUrl($branding['faviconUrl']);

        return ApiResponse::data([
            'branding' => $branding,
            'seo' => $settings->toSeo(),
        ], message: 'Site configuration loaded successfully.')
            ->header('Cache-Control', 'public, max-age=300');
    }

    private function absoluteUrl(?string $path): ?string
    {
        return $path ? url($path) : null;
    }
}
