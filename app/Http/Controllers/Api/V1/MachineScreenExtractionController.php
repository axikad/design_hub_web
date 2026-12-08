<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MachineScreenExtractionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class MachineScreenExtractionController extends Controller
{
    public function __construct(private readonly MachineScreenExtractionService $extractor) {}

    public function __invoke(Request $request): JsonResponse
    {
        $image = $request->validate([
            'machineScreen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ])['machineScreen'];
        $contents = file_get_contents($image->getRealPath());

        if (! is_string($contents) || $contents === '') {
            throw ValidationException::withMessages([
                'machineScreen' => 'The selected image could not be read.',
            ]);
        }

        try {
            $result = $this->extractor->extract($contents, (string) $image->getMimeType());
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'machineScreen' => $exception->getMessage(),
            ]);
        }

        return ApiResponse::data([
            'file' => [
                'name' => $image->getClientOriginalName(),
                'mimeType' => $image->getMimeType(),
                'sizeBytes' => $image->getSize(),
            ],
            ...$result,
        ], message: 'Machine-screen details extracted successfully.');
    }
}
