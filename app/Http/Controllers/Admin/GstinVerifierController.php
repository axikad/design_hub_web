<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Gst\GstZenGstinVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class GstinVerifierController extends Controller
{
    public function __construct(private readonly GstZenGstinVerificationService $verifier) {}

    public function index(): Response
    {
        return $this->page();
    }

    public function verify(Request $request): Response
    {
        $validated = $request->validate([
            'gstin' => ['required', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]Z[0-9A-Z]$/i'],
        ], [
            'gstin.regex' => 'Enter a valid 15-character GSTIN format.',
        ]);

        $gstin = strtoupper(trim($validated['gstin']));

        try {
            return $this->page([
                'gstin' => $gstin,
                'response' => $this->verifier->verify($gstin),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'gstin' => $exception->getMessage(),
            ]);
        }
    }

    /** @param array<string, mixed>|null $result */
    private function page(?array $result = null): Response
    {
        return Inertia::render('admin/gstin-verifier/index', [
            'enabled' => $this->verifier->enabled(),
            'result' => $result,
        ]);
    }
}
