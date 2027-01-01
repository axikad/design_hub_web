<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\UploadService;
use App\Support\ApiResponse;
use App\Support\DesignTiming;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UploadController extends Controller
{
    public function __construct(private readonly UploadService $uploads) {}

    public function store(Request $request)
    {
        $timing = new DesignTiming('upload', $request->user()->id);
        $success = false;
        try {
            $timing->measure('validate_file', fn () => $request->validate(['file' => ['required', 'file']]));
            $upload = $this->uploads->store($request->user(), $request->file('file'), $timing);
            $response = ApiResponse::data(['url' => $this->uploads->publicUrl($upload)], 201, 'File uploaded successfully.');
            $success = true;

            return $response;
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        } finally {
            $timing->finish($success);
        }
    }
}
