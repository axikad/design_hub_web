<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DesignFiles\DesignFileInspector;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DesignFileInspectorController extends Controller
{
    public function __construct(private readonly DesignFileInspector $inspector) {}

    public function index(): Response
    {
        return $this->page();
    }

    public function inspect(Request $request): Response
    {
        if ($request->has('designFiles')) {
            $files = $request->validate([
                'designFiles' => ['required', 'array', 'min:1', 'max:10'],
                'designFiles.*' => ['required', 'file'],
            ])['designFiles'];

            if (array_sum(array_map(fn ($file) => $file->getSize(), $files)) > 32 * 1024 * 1024) {
                throw ValidationException::withMessages(['designFiles' => 'Choose files totaling 32 MB or less.']);
            }

            $results = [];
            foreach ($files as $file) {
                try {
                    $results[] = ['result' => $this->inspector->inspect($file)];
                } catch (\RuntimeException $exception) {
                    $results[] = ['name' => $file->getClientOriginalName(), 'error' => $exception->getMessage()];
                } catch (Throwable $exception) {
                    report($exception);
                    $results[] = ['name' => $file->getClientOriginalName(), 'error' => 'The design file could not be read.'];
                }
            }

            return $this->page(results: $results);
        }

        $validated = $request->validate([
            'designFile' => ['required', 'file'],
        ]);

        try {
            $result = $this->inspector->inspect($validated['designFile']);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['designFile' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'designFile' => 'The design file could not be read. Check the file and try again.',
            ]);
        }

        return $this->page($result);
    }

    /** @param array<string, mixed>|null $result */
    private function page(?array $result = null, array $results = []): Response
    {
        return Inertia::render('admin/design-file-inspector/index', [
            'result' => $result,
            'results' => $results,
            'supportedExtensions' => $this->inspector->supportedExtensions(),
        ]);
    }
}
