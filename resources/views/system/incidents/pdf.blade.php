<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Incident Report {{ str_pad((string) $incident->id, 6, '0', STR_PAD_LEFT) }}</title>
    <style>
        @include('system.pdf.school-styles')

        @page {
            margin: 0;
            size: 595.28pt 841.89pt;
        }

        * {
            box-sizing: border-box;
        }

        body {
            color: #000000;
            font-family: "Calibri", "DejaVu Sans", sans-serif;
            font-size: 11pt;
            letter-spacing: 0;
            line-height: 1.2;
            margin: 0;
            word-spacing: 0;
        }

        .page {
            height: 841.89pt;
            overflow: hidden;
            page-break-after: always;
            position: relative;
            width: 595.28pt;
        }

        .page:last-child {
            page-break-after: auto;
        }

        .report-table,
        .details-table,
        .review-table,
        .signature-table {
            border-collapse: collapse;
            table-layout: fixed;
        }

        .report-table,
        .details-table,
        .review-table {
            left: 72.5pt;
            position: absolute;
            width: 467.21pt;
            z-index: 1;
        }

        .report-table {
            top: 186pt;
        }

        .details-table {
            top: 256pt;
        }

        .report-table td,
        .details-table td,
        .review-table td {
            border: 0.75pt solid #111111;
            font-size: 11pt;
            line-height: 1.25;
            padding: 5pt 7pt 6pt;
            vertical-align: top;
        }

        .report-table td {
            height: 58pt;
            width: 33.333%;
        }

        .details-table td {
            height: 44pt;
        }

        .label {
            display: block;
            font-weight: 700;
            margin-bottom: 3pt;
        }

        .value {
            display: block;
            font-weight: 400;
        }

        .incident-description-label,
        .documentation-label {
            font-size: 11pt;
            font-weight: 700;
            left: 72.5pt;
            position: absolute;
            width: 467.21pt;
            z-index: 1;
        }

        .incident-description-label {
            top: 486pt;
        }

        .description-body,
        .description-continuation {
            font-size: 11pt;
            left: 72.5pt;
            line-height: 1.45;
            position: absolute;
            text-align: justify;
            width: 467.21pt;
            z-index: 1;
        }

        .description-body {
            top: 512pt;
        }

        .description-continuation {
            top: 164pt;
        }

        .documentation-label {
            top: 136pt;
        }

        .documentation-photo {
            height: 255pt;
            left: 127.5pt;
            object-fit: cover;
            position: absolute;
            width: 340pt;
            z-index: 1;
        }

        .documentation-photo-slot-1 {
            top: 158pt;
        }

        .documentation-photo-slot-2 {
            top: 432pt;
        }

        .documentation-empty {
            font-size: 11pt;
            left: 72.5pt;
            position: absolute;
            text-align: center;
            top: 211pt;
            width: 467.21pt;
            z-index: 1;
        }

        .review-table {
            top: 164pt;
        }

        .review-table td {
            height: 44pt;
            width: 100%;
        }

        .review-table .value {
            line-height: 1.3;
            text-align: justify;
        }

        .signature-table {
            left: 72.5pt;
            position: absolute;
            table-layout: fixed;
            top: 369pt;
            width: 467.21pt;
            z-index: 1;
        }

        .signature-table td {
            border: 0;
            font-size: 11pt;
            line-height: 1.15;
            padding: 0 8pt;
            text-align: center;
            vertical-align: top;
            width: 50%;
        }

        .signature-name {
            display: block;
            font-weight: 700;
            margin-bottom: 3pt;
        }

        .signature-label,
        .office-label {
            display: block;
            font-weight: 400;
        }
    </style>
</head>
<body>
    @php
        $reportNumber = 'IR-'.str_pad((string) $incident->id, 6, '0', STR_PAD_LEFT);
        $priority = \App\Support\PatrolChecklist::priorityLabel($incident->priority);
        $status = str($incident->status ?? 'submitted')->replace('_', ' ')->title();
        $category = $incident->category ?? 'Uncategorized';
        $incidentDate = $incident->incident_at?->timezone(config('app.timezone'))->format('M d, Y h:i A') ?? 'Not recorded';
        $reportedDate = $incident->reported_at?->timezone(config('app.timezone'))->format('M d, Y h:i A') ?? 'Not recorded';
        $resolvedDate = $incident->resolved_at ?: ($incident->status === 'resolved' ? $incident->updated_at : null);
        $resolvedDate = $resolvedDate?->timezone(config('app.timezone'));
        $patrol = $incident->patrolLog;
        $isSupervisorReport = is_null($incident->guard_id) && is_null($incident->patrol_log_id);
        $guardName = $incident->securityGuard?->name ?? ($isSupervisorReport ? 'Supervisor Report' : 'Unknown');
        $employeeNo = $incident->securityGuard?->employee_no ?? ($isSupervisorReport ? 'Not applicable' : 'Not recorded');
        $reportingLabel = $isSupervisorReport ? 'Supervisor Report' : 'Reporting Guard';
        $checkpointCode = $incident->checkpoint?->code ?? $patrol?->checkpoint_code ?? 'Not recorded';
        $location = $incident->checkpoint?->name ?? $incident->location ?? 'Unassigned';
        $locationCheckpoint = $checkpointCode !== 'Not recorded'
            ? $location.' - '.$checkpointCode
            : $location;
        $actionTaken = $incident->action_taken ?: 'No action recorded.';
        $resolvedDateLabel = $resolvedDate?->format('M d, Y h:i A') ?? 'Not yet resolved';
        $evidenceImages = collect($imageDataUris)->values();
        $narrative = $incident->description ?: 'No description provided.';
        $normalizeText = fn (string $value): string => trim(preg_replace("/\r\n|\r/", "\n", $value));
        $plainText = fn (string $value): string => trim(preg_replace('/\s+/u', ' ', $normalizeText($value)));
        $words = function (string $value) use ($plainText): array {
            $value = $plainText($value);

            return $value === ''
                ? []
                : preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        };
        $textLength = fn (string $value): int => function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
        $textSlice = fn (string $value, int $start, ?int $length = null): string => function_exists('mb_substr')
            ? mb_substr($value, $start, $length)
            : substr($value, $start, $length);
        $limitWords = function (string $text, int $limit, string $fallback) use ($plainText, $words): string {
            $text = $plainText($text);

            if ($text === '') {
                return $fallback;
            }

            $wordList = $words($text);

            if (count($wordList) <= $limit) {
                return $text;
            }

            return implode(' ', array_slice($wordList, 0, $limit));
        };
        $splitText = function (string $text, int $firstLimit, int $continuationLimit, string $fallback) use ($normalizeText, $textLength, $textSlice): array {
            $chunks = [];
            $remaining = $normalizeText($text);

            while ($remaining !== '') {
                $limit = $chunks === [] ? $firstLimit : $continuationLimit;

                if ($textLength($remaining) <= $limit) {
                    $chunks[] = $remaining;
                    break;
                }

                $slice = $textSlice($remaining, 0, $limit);
                $breakAt = $textLength($slice);

                if (preg_match('/^(.{1,'.$limit.'})(?:\s+|$)/us', $remaining, $matches)) {
                    $breakAt = max(1, $textLength($matches[1]));
                }

                $chunk = trim($textSlice($remaining, 0, $breakAt));
                $remaining = trim($textSlice($remaining, $breakAt));

                if ($chunk === '') {
                    $chunk = trim($textSlice($remaining, 0, $limit));
                    $remaining = trim($textSlice($remaining, $limit));
                }

                $chunks[] = $chunk;
            }

            return $chunks !== [] ? $chunks : [$fallback];
        };
        $descriptionChunks = $splitText($narrative, 1200, 2400, 'No description provided.');
        $firstDescription = array_shift($descriptionChunks) ?: 'No description provided.';
        $descriptionContinuationChunks = collect($descriptionChunks);
        $actionTakenSummary = $limitWords($actionTaken, 30, 'No action recorded.');
        $schoolLetterhead = view('system.pdf.school-letterhead')->render();
    @endphp

    <section class="page">
        {!! $schoolLetterhead !!}

        <div class="report-title">Security Incident Report</div>
        <div class="report-subtitle">Incident Documentation for Checkpoint Patrol Monitoring</div>

        <table class="report-table">
            <tr>
                <td>
                    <span class="label">Report No.</span>
                    <span class="value">{{ $reportNumber }}</span>
                </td>
                <td>
                    <span class="label">Status:</span>
                    <span class="value">{{ $status }}</span>
                </td>
                <td>
                    <span class="label">Generated:</span>
                    <span class="value">{{ $generatedAt->format('M d, Y h:i A') }}</span>
                </td>
            </tr>
        </table>

        <table class="details-table">
            <tr>
                <td colspan="2">
                    <span class="label">Location / Checkpoint:</span>
                    <span class="value">{{ $locationCheckpoint }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Security Guard:</span>
                    <span class="value">{{ $guardName }}</span>
                </td>
                <td>
                    <span class="label">Employee No.</span>
                    <span class="value">{{ $employeeNo }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Category:</span>
                    <span class="value">{{ $category }}</span>
                </td>
                <td>
                    <span class="label">Priority:</span>
                    <span class="value">{{ $priority }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Incident Date / Time:</span>
                    <span class="value">{{ $incidentDate }}</span>
                </td>
                <td>
                    <span class="label">Reported Date / Time:</span>
                    <span class="value">{{ $reportedDate }}</span>
                </td>
            </tr>
        </table>

        <div class="incident-description-label">Incident Description:</div>
        <div class="description-body">{!! nl2br(e($firstDescription)) !!}</div>
    </section>

    @foreach ($descriptionContinuationChunks as $descriptionContinuation)
        <section class="page">
            {!! $schoolLetterhead !!}
            <div class="description-continuation">{!! nl2br(e($descriptionContinuation)) !!}</div>
        </section>
    @endforeach

    @forelse ($evidenceImages->chunk(2) as $imagePair)
        <section class="page">
            {!! $schoolLetterhead !!}
            <div class="documentation-label">Documentation</div>
            @foreach ($imagePair->values() as $imageDataUri)
                <img
                    class="documentation-photo documentation-photo-slot-{{ $loop->iteration }}"
                    src="{{ is_array($imageDataUri) ? $imageDataUri['src'] : $imageDataUri }}"
                    alt="Incident documentation image {{ (($loop->parent->iteration - 1) * 2) + $loop->iteration }}"
                >
                <div style="position:absolute; left:127.5pt; top:{{ $loop->first ? 414 : 688 }}pt; width:340pt; font-size:9pt; text-align:center; z-index:2;">
                    @if (is_array($imageDataUri) && $imageDataUri['captured_at'])
                        {{ $imageDataUri['captured_at']->timezone(config('app.timezone'))->format('M d, Y h:i A') }} &nbsp;
                    @endif
                    <x-photo-location :latitude="$imageDataUri['latitude'] ?? null" :longitude="$imageDataUri['longitude'] ?? null" />
                </div>
            @endforeach
        </section>
    @empty
        <section class="page">
            {!! $schoolLetterhead !!}
            <div class="documentation-label">Documentation</div>
            <div class="documentation-empty">No image evidence attached.</div>
        </section>
    @endforelse

    <section class="page">
        {!! $schoolLetterhead !!}

        <table class="review-table">
            <tr>
                <td>
                    <span class="label">Action Taken:</span>
                    <span class="value">{!! nl2br(e($actionTakenSummary)) !!}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Resolved Date / Time:</span>
                    <span class="value">{{ $resolvedDateLabel }}</span>
                </td>
            </tr>
        </table>

        <table class="signature-table">
            <tr>
                <td>
                    <span class="signature-name">{{ $guardName }}</span>
                    <span class="signature-label">{{ $reportingLabel }}</span>
                </td>
                <td>
                    @include('system.pdf.supervisor')
                </td>
            </tr>
        </table>
    </section>
</body>
</html>
