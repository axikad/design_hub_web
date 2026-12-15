<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\ApiResponse;
use App\Support\ContactUsSettings;
use Illuminate\Http\JsonResponse;

class ContactUsController extends Controller
{
    public function show(): JsonResponse
    {
        return ApiResponse::data(
            ContactUsSettings::api(SiteSetting::current()->contact_us_settings),
            message: 'Contact information loaded successfully.',
        );
    }
}
