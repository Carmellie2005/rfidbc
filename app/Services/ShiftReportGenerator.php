<?php

namespace App\Services;

use App\Models\Checkpoint;
use App\Models\Guard;
use App\Models\IncidentReport;
use App\Models\PatrolLog;
use App\Models\ShiftReport;
use App\Models\SosAlert;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\DutyRoster;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShiftReportGenerator
{
    public function __construct(private ShiftReportPdf $pdf) {}

    public function generate(Carbon $start): ShiftReport
    {
        $end = $start->copy()->addDay();
        $timezone = config('app.timezone');
        $draft = new ShiftReport([
            'duty_date' => $start->toDateString(),
            'starts_at' => $start->copy()->timezone($timezone),
            'ends_at' => $end->copy()->timezone($timezone),
            'generated_at' => now(),
            'snapshot' => $this->snapshot($start, $end),
        ]);
        $draft->pdf_base64 = $this->pdf->render($draft);

        return DB::transaction(function () use ($draft) {
            // A unique duty date also protects against simultaneous scheduler instances.
            $report = ShiftReport::firstOrCreate(['duty_date' => $draft->duty_date], $draft->only($draft->getFillable()));
            if ($report->wasRecentlyCreated) {
                AuditLogger::record('shift_report_generated', $report->reference().' prepared for review.', $report);
                foreach (User::where('role', 'admin')->pluck('id') as $id) {
                    SystemNotification::create([
                        'user_id' => $id,
                        'type' => 'Shift report',
                        'title' => 'Shift turnover report ready',
                        'body' => 'The duty report for '.$report->duty_date.' is ready for your review.',
                        'href' => route('reports.turnover.show', $report, false),
                        'badge' => 'Reports',
                    ]);
                }
            }

            return $report;
        });
    }

    private function snapshot(Carbon $start, Carbon $end): array
    {
        $timezone = $start->timezoneName;
        $from = $start->copy()->timezone(config('app.timezone'));
        $until = $end->copy()->timezone(config('app.timezone'));
        $guards = Guard::all(['employee_no', 'name'])
            ->keyBy(fn ($guard) => DutyRoster::normalizeEmployeeNo($guard->employee_no));
        $name = fn ($code) => $guards->get(DutyRoster::normalizeEmployeeNo($code))?->name;
        $rotation = config('duty_roster.rotation_guards');
        $outgoing = collect(DutyRoster::assignedCodes($start));
        $incoming = collect(DutyRoster::assignedCodes($end));

        // Use half-open ranges. An 8 AM tap belongs only to the incoming shift.
        $logs = PatrolLog::where('scanned_at', '>=', $from)->where('scanned_at', '<', $until)
            ->orderBy('scanned_at')->get(['checkpoint_id', 'status', 'scanned_at']);
        $groups = $logs->groupBy('checkpoint_id');
        $checkpoints = Checkpoint::where('status', 'active')
            ->orWhereIn('id', $logs->pluck('checkpoint_id')->filter()->unique())
            ->orderBy('name')->pluck('name', 'id');
        if ($groups->has('')) {
            $checkpoints->put('', 'Unknown checkpoint');
        }

        $activity = $checkpoints->map(function ($name, $id) use ($groups, $timezone) {
            $visits = $groups->get($id, collect());

            return [
                'name' => $name,
                'total' => $visits->count(),
                'valid' => $visits->where('status', 'valid')->count(),
                'last' => $visits->last()?->scanned_at->timezone($timezone)->format('M j, g:i A'),
            ];
        })->values();

        // Count an incident in the shift when staff reported it, even if it occurred earlier.
        $reported = DB::raw('COALESCE(reported_at, incident_at)');
        $incidents = IncidentReport::with('checkpoint:id,name')
            ->where($reported, '>=', $from)->where($reported, '<', $until)
            ->orderBy($reported)->get(['id', 'checkpoint_id', 'category', 'status', 'reported_at', 'incident_at'])
            ->map(fn ($incident) => [
                'id' => $incident->id,
                'time' => ($incident->reported_at ?? $incident->incident_at)->timezone($timezone)->format('M j, g:i A'),
                'category' => $incident->category ?: 'Incident',
                'checkpoint' => $incident->checkpoint?->name,
                'status' => $incident->status,
            ]);

        $alerts = SosAlert::where('created_at', '>=', $from)->where('created_at', '<', $until)
            ->orderBy('created_at')->get(['id', 'created_at', 'category', 'acknowledged_at', 'resolved_at'])
            ->map(fn ($alert) => [
                'id' => $alert->id,
                'time' => $alert->created_at->timezone($timezone)->format('M j, g:i A'),
                'category' => $alert->category ?: 'Unspecified',
                'status' => $alert->status(),
            ]);

        return [
            'timezone' => $timezone,
            'outgoing' => $outgoing->intersect($rotation)->map($name)->first(),
            'incoming' => $incoming->intersect($rotation)->map($name)->first(),
            'evening' => $outgoing->diff($rotation)->map($name)->filter()->join(', '),
            'total' => $logs->count(),
            'valid' => $logs->where('status', 'valid')->count(),
            'suspicious' => $logs->where('status', 'suspicious')->count(),
            'invalid' => $logs->where('status', 'invalid')->count(),
            'incomplete' => $logs->whereNotIn('status', ['valid', 'suspicious', 'invalid'])->count(),
            'checkpoints' => $activity->all(),
            'incidents' => $incidents->all(),
            'open_incidents' => $incidents->where('status', '!=', 'resolved')->count(),
            'alerts' => $alerts->all(),
            'open_alerts' => $alerts->where('status', '!=', 'resolved')->count(),
        ];
    }
}
