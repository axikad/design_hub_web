<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Design;
use App\Models\DesignReport;
use App\Support\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DesignReportController extends Controller
{
    public function store(Request $request, string $designId): JsonResponse
    {
        $request->merge([
            'idempotencyKey' => trim((string) $request->header('Idempotency-Key')),
        ]);
        $validated = $request->validate([
            'reason' => ['required', 'string', Rule::in(DesignReport::REASONS)],
            'explanation' => ['nullable', 'string', 'max:1000'],
            'idempotencyKey' => ['required', 'string', 'max:100'],
        ]);
        $idempotencyKey = $validated['idempotencyKey'];

        $reporter = $request->user();
        $design = Design::query()
            ->listed()
            ->published()
            ->where('public_id', $designId)
            ->firstOrFail();

        if ($design->user_id === $reporter->id) {
            throw ValidationException::withMessages([
                'designId' => 'You cannot report your own design.',
            ]);
        }

        $explanation = isset($validated['explanation']) ? trim($validated['explanation']) : null;
        $explanation = $explanation === '' ? null : $explanation;

        $existing = DesignReport::query()
            ->where('reporter_id', $reporter->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
        if ($existing !== null) {
            return $this->idempotentResponse($existing, $design, $validated['reason'], $explanation);
        }

        try {
            $report = DB::transaction(fn () => DesignReport::query()->create([
                'design_id' => $design->id,
                'reporter_id' => $reporter->id,
                'reason' => $validated['reason'],
                'explanation' => $explanation,
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey,
            ]));
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1062 && $exception->getCode() !== '23000') {
                throw $exception;
            }

            $report = DesignReport::query()
                ->where('reporter_id', $reporter->id)
                ->where('idempotency_key', $idempotencyKey)
                ->firstOrFail();

            return $this->idempotentResponse($report, $design, $validated['reason'], $explanation);
        }

        return ApiResponse::data($this->present($report, $design), 201, 'Design report submitted.');
    }

    private function idempotentResponse(DesignReport $report, Design $design, string $reason, ?string $explanation): JsonResponse
    {
        if ($report->design_id !== $design->id || $report->reason !== $reason || $report->explanation !== $explanation) {
            return ApiResponse::error(
                'This Idempotency-Key was already used for a different report.',
                'idempotency_conflict',
                409,
            );
        }

        return ApiResponse::data($this->present($report, $design), 200, 'Existing design report returned.');
    }

    /** @return array<string, mixed> */
    private function present(DesignReport $report, Design $design): array
    {
        return [
            'id' => $report->public_id,
            'designId' => $design->public_id,
            'reason' => $report->reason,
            'status' => $report->status,
            'createdAt' => $report->created_at?->toIso8601String(),
        ];
    }
}
