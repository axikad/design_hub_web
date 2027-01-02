<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Exceptions\DuplicateDesignImageException;
use App\Exceptions\ImageMatchingUnavailableException;
use App\Models\Design;
use App\Services\DesignImageMatchingService;
use App\Services\UploadService;
use App\Support\ApiResponse;
use App\Support\RequestTiming;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UploadController extends Controller
{
    public function __construct(private readonly UploadService $uploads, private readonly DesignImageMatchingService $matching) {}

    public function store(Request $request)
    {
        $timing = new RequestTiming('upload', $request->user()->id);
        $success = false;
        try {
            $timing->measure('validate_file', fn () => $request->validate(['file' => ['required', 'file']]));
            if ($request->boolean('preview')) {
                $request->validate(['file' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'], 'designId' => ['nullable', 'string', 'max:120']]);
                $ignore = $request->filled('designId')
                    ? Design::query()->where('user_id', $request->user()->id)->where('public_id', $request->input('designId'))->firstOrFail()
                    : null;
                $timing->measure('preview_check', fn () => $this->matching->preparePreview($request->file('file'), $ignore));
            }
            $upload = $this->uploads->store($request->user(), $request->file('file'), $timing);
            $response = ApiResponse::data(['url' => $this->uploads->publicUrl($upload)], 201, 'File uploaded successfully.');
            $success = true;

            return $response;
        } catch (DuplicateDesignImageException $exception) {
            throw ValidationException::withMessages(['file' => 'This image is already used or too similar to an existing design. Choose a different preview.']);
        } catch (ImageMatchingUnavailableException) {
            throw ValidationException::withMessages(['file' => 'Duplicate image validation is temporarily unavailable. Please try again.']);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        } finally {
            $timing->finish($success);
        }
    }
}
