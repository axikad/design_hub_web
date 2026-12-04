<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MachineScreenExtractionService;
use Illuminate\Http\Request;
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
        $validated = $request->validate([
            'machineScreen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $image = $validated['machineScreen'];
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

        return $this->page([
            'file' => [
                'name' => $image->getClientOriginalName(),
                'mimeType' => $image->getMimeType(),
                'sizeBytes' => $image->getSize(),
            ],
            ...$result,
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
}
