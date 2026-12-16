<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->reference() }} | Shift turnover report</title>
    <style>
        @include('system.pdf.school-styles')

        /* Keep the same A4 coordinates as the school forms. Let Dompdf paginate the data. */
        @page { size: 595.28pt 841.89pt; margin: 186pt 55.57pt 120pt 72.5pt; }
        body { margin: 0; color: #000; font: 10.5pt/1.05 "Calibri", "DejaVu Sans", sans-serif; }
        .school-page {
            position: fixed;
            font-size: 11pt;
            line-height: 1.2;
            top: -186pt;
            left: -72.5pt;
            width: 595.28pt;
            height: 841.89pt;
        }
        .copy { position: absolute; top: 761pt; left: 72.5pt; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { border: .75pt solid #111; padding: 2pt 5pt; text-align: left; word-wrap: break-word; }
        tr { page-break-inside: avoid; }
        .report-table td { padding: 3pt 6pt; vertical-align: top; }
        .label { display: block; font-weight: bold; margin-bottom: 1pt; }
        .figures { margin-top: 6pt; }
        .figures td { text-align: center; }
        h2 { margin: 6pt 0 3pt; font-size: 11pt; page-break-after: avoid; }
        .grid td, .grid th { font-size: 10pt; line-height: 1; padding: 1.5pt 5pt; }
        .follow { margin-top: 5pt; }
        .remarks { word-wrap: break-word; }
        .review { page-break-inside: avoid; margin-top: 12pt; text-align: center; word-wrap: break-word; }
        .signature-name { display: block; font-weight: bold; margin-bottom: 2pt; }
        .signature-label, .office-label { display: block; }
        .note { font-size: 9.5pt; font-weight: normal; margin-top: 3pt; }
    </style>
</head>
<body>
    @php
        $format = fn ($value) => $value->copy()->timezone($data['timezone'])->format('M d, Y h:i A');
        $state = $report->approved_at ? 'Approved and archived' : 'Draft for review';
    @endphp

    <div class="school-page">
        @include('system.pdf.school-letterhead')
        <div class="report-title">Security Shift Turnover Report</div>
        <div class="report-subtitle">Daily Patrol Summary and Incident Review</div>
        <div class="copy">{{ $report->reference() }} &nbsp; / &nbsp; {{ $state }}</div>
    </div>

    <table class="report-table">
        <tr>
            <td><span class="label">Report No.</span>{{ $report->reference() }}</td>
            <td><span class="label">Status</span>{{ $state }}</td>
            <td><span class="label">Generated</span>{{ $format($report->generated_at) }}</td>
        </tr>
        <tr>
            <td colspan="3"><strong>Duty period</strong> &nbsp; {{ $format($report->starts_at) }} to {{ $format($report->ends_at) }} ({{ $data['timezone'] }})</td>
        </tr>
        <tr>
            @foreach (['outgoing' => 'Outgoing guard', 'evening' => 'Evening duty', 'incoming' => 'Incoming guard'] as $key => $label)
                <td><span class="label">{{ $label }}</span>{{ $data[$key] ?: 'Not assigned' }}</td>
            @endforeach
        </tr>
    </table>

    <table class="figures">
        <tr>
            @foreach (['total' => 'Patrol logs', 'valid' => 'Valid', 'incomplete' => 'Incomplete', 'suspicious' => 'Suspicious', 'invalid' => 'Invalid'] as $key => $label)
                <td><span class="label">{{ $label }}</span>{{ $data[$key] }}</td>
            @endforeach
        </tr>
    </table>
    <div class="note">Statuses reflect the records available when this report was generated.</div>

    <h2>Checkpoint activity</h2>
    <table class="grid">
        <thead><tr><th style="width: 39%">Checkpoint</th><th>Logs</th><th>Valid</th><th style="width: 27%">Last scan</th></tr></thead>
        <tbody>
            @forelse ($data['checkpoints'] as $checkpoint)
                <tr><td>{{ $checkpoint['name'] }}</td><td>{{ $checkpoint['total'] }}</td><td>{{ $checkpoint['valid'] }}</td><td>{{ $checkpoint['last'] ?: 'No scan' }}</td></tr>
            @empty
                <tr><td colspan="4">No checkpoints recorded for this shift.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Incidents reported ({{ count($data['incidents']) }}) and SOS alerts ({{ count($data['alerts']) }})</h2>
    @if ($data['incidents'] || $data['alerts'])
        <table class="grid">
            <thead><tr><th style="width: 23%">Reported</th><th style="width: 13%">Record</th><th>Category / checkpoint</th><th style="width: 19%">Status</th></tr></thead>
            <tbody>
                @foreach (['incidents' => 'INC', 'alerts' => 'SOS'] as $group => $label)
                    @foreach ($data[$group] as $entry)
                        <tr>
                            <td>{{ $entry['time'] }}</td>
                            <td>{{ $label }} {{ $entry['id'] }}</td>
                            <td>{{ $entry['category'] }}{{ !empty($entry['checkpoint']) ? ' / '.$entry['checkpoint'] : '' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $entry['status'])) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @else
        <div>No incidents or SOS alerts were reported during this shift.</div>
    @endif

    <div class="follow">
        <strong>Follow-up for this shift</strong> &nbsp; &nbsp; {{ $data['open_incidents'] }} open {{ Str::plural('incident', $data['open_incidents']) }} &nbsp; / &nbsp; {{ $data['open_alerts'] }} unresolved SOS {{ Str::plural('alert', $data['open_alerts']) }}
    </div>

    <h2>
        Supervisor remarks
        <span class="note">&nbsp; / &nbsp; {{ $report->approved_at ? 'Reviewed and approved on '.$format($report->approved_at) : 'Awaiting supervisor approval' }}</span>
    </h2>
    <div class="remarks">{!! nl2br(e($report->remarks ?? 'No remarks recorded.')) !!}</div>
    <div class="review">
        @include('system.pdf.supervisor', ['supervisorName' => $report->approver_name])
    </div>
</body>
</html>
