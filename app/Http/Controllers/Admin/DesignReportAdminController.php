<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DesignReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DesignReportAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->string('status', 'pending');
        $reason = (string) $request->string('reason');
        $search = trim((string) $request->string('search'));

        $reports = DesignReport::query()
            ->with(['design:id,public_id,title,user_id', 'design.owner:id,public_id,name', 'reporter:id,public_id,name'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($reason !== '', fn ($query) => $query->where('reason', $reason))
            ->when($search !== '', fn ($query) => $query->where(function ($searchQuery) use ($search): void {
                $searchQuery
                    ->where('public_id', 'like', "%{$search}%")
                    ->orWhereHas('design', fn ($designQuery) => $designQuery
                        ->where('public_id', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%"));
            }))
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (DesignReport $report) => [
                'id' => $report->public_id,
                'designId' => $report->design?->public_id,
                'designTitle' => $report->design?->title,
                'creatorName' => $report->design?->owner?->name,
                'reporterName' => $report->reporter?->name,
                'reason' => $report->reason,
                'explanation' => $report->explanation,
                'status' => $report->status,
                'moderationNote' => $report->moderation_note,
                'createdAt' => $report->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/design-reports/index', [
            'reports' => $reports,
            'filters' => ['status' => $status, 'reason' => $reason, 'search' => $search],
            'reasons' => DesignReport::REASONS,
            'statuses' => DesignReport::STATUSES,
            'canManage' => $request->user()->hasPermission('design_reports.manage'),
        ]);
    }

    public function update(Request $request, DesignReport $designReport): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(DesignReport::STATUSES)],
            'moderationNote' => ['nullable', 'string', 'max:1000'],
        ]);

        $designReport->update([
            'status' => $validated['status'],
            'moderation_note' => trim((string) ($validated['moderationNote'] ?? '')) ?: null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Design report updated.');
    }
}
