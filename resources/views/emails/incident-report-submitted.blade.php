@php
    $incident = $incidentReport;
    $guard = $incident->securityGuard;
    $checkpoint = $incident->checkpoint;
    $incidentTime = $incident->reported_at?->timezone('Asia/Manila')->format('M d, Y h:i A') ?? 'Not recorded';
@endphp

<h1>Critical incident requires review</h1>

<p>SLSU BC Patrol flagged incident #{{ $incident->id }} for immediate supervisor review.</p>

<ul>
    <li><strong>Category:</strong> {{ $incident->category ?: 'Incident report' }}</li>
    <li><strong>Priority:</strong> {{ \App\Support\PatrolChecklist::priorityLabel($incident->priority) }}</li>
    <li><strong>Reported by</strong> {{ $guard?->name ?? ($incident->guard_id ? 'Guard' : 'Security supervisor') }}{{ $guard?->employee_no ? ' ('.$guard->employee_no.')' : '' }}</li>
    <li><strong>Checkpoint:</strong> {{ $checkpoint?->name ?? 'Unassigned checkpoint' }}</li>
    <li><strong>Location:</strong> {{ $incident->location ?: $checkpoint?->location ?: 'Not recorded' }}</li>
    <li><strong>Reported At:</strong> {{ $incidentTime }}</li>
</ul>

<p><strong>Description:</strong></p>
<p>{{ $incident->description }}</p>

<p>
    <a href="{{ route('incidents.index', ['report' => $incident->id]) }}">Review incident #{{ $incident->id }}</a>
</p>
