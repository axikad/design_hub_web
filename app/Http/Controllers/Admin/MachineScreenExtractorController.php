<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MachineScreenExtractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MachineScreenExtractorController extends Controller
{
    public function __construct(private readonly MachineScreenExtractionService $extractor) {}

    public function index(): Response
    {
        return $this->page();
    }

    public function extract(Request $request): Response
    {
        $image = $this->validatedImage($request);
        $result = $this->extractImage($image);

        return $this->page([
            'file' => [
                'name' => $image->getClientOriginalName(),
                'mimeType' => $image->getMimeType(),
                'sizeBytes' => $image->getSize(),
            ],
            ...$result,
        ]);
    }

    public function extractJson(Request $request): JsonResponse
    {
        $image = $this->validatedImage($request);

        return response()->json([
            'file' => [
                'name' => $image->getClientOriginalName(),
                'mimeType' => $image->getMimeType(),
                'sizeBytes' => $image->getSize(),
            ],
            ...$this->extractImage($image),
        ]);
    }

    /** @param array<string, mixed>|null $result */
    private function page(?array $result = null): Response
    {
        return Inertia::render('admin/machine-screen-extractor/index', [
            'enabled' => $this->extractor->enabled(),
            'result' => $result,
        ]);
    }

    private function validatedImage(Request $request): UploadedFile
    {
        return $request->validate([
            'machineScreen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ])['machineScreen'];
    }

    /** @return array{model: string, extraction: array<string, mixed>, rawResponse: array<string, mixed>} */
    private function extractImage(UploadedFile $image): array
    {
        $contents = file_get_contents($image->getRealPath());

        if (! is_string($contents) || $contents === '') {
            throw ValidationException::withMessages([
                'machineScreen' => 'The selected image could not be read.',
            ]);
        }

        try {
            return $this->extractor->extract($contents, (string) $image->getMimeType());
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'machineScreen' => $exception->getMessage(),
            ]);
        }
    }
}
