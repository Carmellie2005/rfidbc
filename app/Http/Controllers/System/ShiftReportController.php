<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\ShiftReport;
use App\Services\ShiftReportPdf;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShiftReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:pending,archived'],
        ]);

        $reports = ShiftReport::select('id', 'duty_date', 'snapshot', 'approved_at')
            ->when($filters['date'] ?? null, fn ($query, $date) => $query->where('duty_date', $date))
            ->when(($filters['status'] ?? null) === 'pending', fn ($query) => $query->whereNull('approved_at'))
            ->when(($filters['status'] ?? null) === 'archived', fn ($query) => $query->whereNotNull('approved_at'))
            ->latest('duty_date')->paginate(12)->withQueryString();

        return view('system.reports.turnover.index', [
            'reports' => $reports,
            'pending' => ShiftReport::whereNull('approved_at')->count(),
            'generationTime' => now()->setTime((int) config('duty_roster.rotation_start_hour'), 5)->format('g:i A'),
        ]);
    }

    public function show(ShiftReport $report): Response
    {
        return response()->view('system.reports.turnover.show', [
            'report' => $report,
            'data' => $report->snapshot,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function pdf(Request $request, ShiftReport $report): Response
    {
        $inline = $request->boolean('preview');
        $pdf = $report->pdf();

        if (! $inline) {
            AuditLogger::record('shift_report_downloaded', $report->filename().' downloaded.', $report);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$report->filename().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function remarks(Request $request, ShiftReport $report, ShiftReportPdf $pdf): RedirectResponse
    {
        return $this->review($request, $report, $pdf, false);
    }

    public function approve(Request $request, ShiftReport $report, ShiftReportPdf $pdf): RedirectResponse
    {
        return $this->review($request, $report, $pdf, true);
    }

    private function review(Request $request, ShiftReport $report, ShiftReportPdf $pdf, bool $approve): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'remarks' => ['present', 'nullable', 'string', 'max:1500'],
        ]);

        $redirect = to_route('reports.turnover.show', $report);
        if ($report->approved_at || $report->revision !== (int) $data['revision']) {
            return $redirect->withErrors(['revision' => 'This report has changed. Review the latest copy below.']);
        }

        $report->remarks = $data['remarks'];
        $report->revision++;
        if ($approve) {
            $report->approved_by = $request->user()->id;
            $report->approver_name = $request->user()->name;
            $report->approved_at = now();
        }

        // Render from the frozen snapshot outside the transaction. Only one reviewer
        // can replace the same draft revision, even on a double click.
        $report->pdf_base64 = $pdf->render($report);
        $saved = DB::transaction(function () use ($report, $approve) {
            $updated = ShiftReport::whereKey($report->id)
                ->whereNull('approved_at')
                ->where('revision', $report->getOriginal('revision'))
                ->update($report->getDirty());

            if (! $updated) {
                return false;
            }

            AuditLogger::record(
                $approve ? 'shift_report_approved' : 'shift_report_remarks_saved',
                $report->reference().($approve ? ' approved and archived.' : ' supervisor remarks saved.'),
                $report,
                ['revision' => $report->revision, 'result' => 'success']
            );

            return true;
        });

        if (! $saved) {
            return $redirect->withErrors(['revision' => 'Another supervisor updated this report. Review the latest copy below.']);
        }

        return $redirect->with('status', $approve ? 'Report approved and archived.' : 'Remarks saved. The draft PDF has been updated.');
    }
}
