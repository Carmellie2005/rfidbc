<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Patrol Log {{ str_pad((string) $patrolLog->id, 6, '0', STR_PAD_LEFT) }}</title>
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
        .checklist-table,
        .review-table,
        .signature-table {
            border-collapse: collapse;
            table-layout: fixed;
        }

        .report-table,
        .details-table,
        .checklist-table,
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
        .checklist-table td,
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
            font-size: 11pt;
            height: 30pt;
            line-height: 1.15;
            padding: 3pt 6pt 4pt;
        }

        .details-table .label {
            margin-bottom: 2pt;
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

        .checklist-label,
        .documentation-label {
            font-size: 11pt;
            font-weight: 700;
            left: 72.5pt;
            position: absolute;
            width: 467.21pt;
            z-index: 1;
        }

        .checklist-flow-block {
            left: 72.5pt;
            position: absolute;
            top: 482pt;
            width: 467.21pt;
            z-index: 1;
        }

        .checklist-flow-block-continuation {
            top: 164pt;
        }

        .checklist-flow-label {
            font-size: 11pt;
            font-weight: 700;
            line-height: 1.2;
            margin: 0 0 12.8pt;
        }

        .checklist-flow-block .checklist-table {
            left: auto;
            position: static;
            top: auto;
            width: 100%;
        }

        .checklist-label,
        .checklist-continuation-label {
            top: 482pt;
        }

        .checklist-table {
            top: 508pt;
        }

        .checklist-continuation-label {
            top: 164pt;
        }

        .checklist-table-continuation {
            top: 190pt;
        }

        .checklist-table td {
            font-size: 11pt;
            height: 22pt;
            line-height: 1.2;
            padding: 3pt 6pt;
            vertical-align: middle;
            word-break: break-word;
        }

        .checklist-table .status-cell {
            text-align: center;
            width: 96pt;
        }

        .documentation-label {
            top: 136pt;
        }

        .documentation-photo {
            position: absolute;
            z-index: 1;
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

        .review-table-documentation {
            top: 470pt;
        }

        .review-table td {
            height: 48pt;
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

        .signature-table-documentation {
            top: 670pt;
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
        $reportNumber = 'PL-'.str_pad((string) $patrolLog->id, 6, '0', STR_PAD_LEFT);
        $status = $patrolLog->status === 'expired'
            ? 'Replaced Scan'
            : str($patrolLog->status ?? 'valid')->replace('_', ' ')->title();
        $rfidStatus = str($patrolLog->rfid_status ?? 'not recorded')->replace('_', ' ')->title();
        $scanDate = $patrolLog->scanned_at?->timezone(config('app.timezone'))->format('M d, Y h:i A') ?? 'Not recorded';
        $selfieDate = $patrolLog->area_selfie_captured_at?->timezone(config('app.timezone'))->format('M d, Y h:i A') ?? 'Not recorded';
        $guardName = $patrolLog->securityGuard?->name ?? 'Unknown';
        $employeeNo = $patrolLog->securityGuard?->employee_no ?? 'Not recorded';
        $checkpointCode = $patrolLog->checkpoint?->code ?? $patrolLog->checkpoint_code ?? 'Not recorded';
        $checkpointName = $patrolLog->checkpoint?->name ?? 'Unknown checkpoint';
        $checkpointLocation = $patrolLog->checkpoint?->location ?: $checkpointName;
        $locationCheckpoint = $checkpointCode !== 'Not recorded'
            ? $checkpointLocation.' - '.$checkpointCode
            : $checkpointLocation;
        $coordinates = ($patrolLog->area_selfie_latitude !== null && $patrolLog->area_selfie_longitude !== null)
            ? number_format((float) $patrolLog->area_selfie_latitude, 6).', '.number_format((float) $patrolLog->area_selfie_longitude, 6)
            : 'Not recorded';
        $accuracy = $patrolLog->area_selfie_accuracy
            ? number_format((float) $patrolLog->area_selfie_accuracy, 2).' meters'
            : 'Not recorded';
        $checklistItems = \App\Support\PatrolChecklist::statusSummaries($patrolLog->checklistResponse);
        $checklistSummary = $patrolLog->checklistSummary();
        $attachedIncident = $patrolLog->incidentReport
            ? ($patrolLog->incidentReport->category ?? 'Incident report').' - '.str($patrolLog->incidentReport->status ?? 'submitted')->replace('_', ' ')->title()
            : 'No incident report attached.';
        $documentationImages = collect($imageDataUris)->values();
        $documentationImagePages = $documentationImages->chunk(2)->values();

        if ($documentationImagePages->isNotEmpty() && $documentationImagePages->last()->count() === 2) {
            $lastDocumentationPage = $documentationImagePages->pop()->values();
            $documentationImagePages->push($lastDocumentationPage->take(1)->values());
            $documentationImagePages->push($lastDocumentationPage->slice(1)->values());
        }

        $textLength = fn (string $value): int => function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
        $estimatedChecklistRowHeight = function (array $item) use ($textLength): float {
            return $textLength((string) ($item['label'] ?? '')) > 42 ? 44.0 : 28.0;
        };
        $checklistRows = $checklistItems->isEmpty()
            ? collect([[
                'label' => 'No checklist status recorded.',
                'status_label' => '',
                'row_height' => 28.0,
            ]])
            : $checklistItems
                ->map(fn (array $item): array => [
                    ...$item,
                    'row_height' => $estimatedChecklistRowHeight($item),
                ])
                ->values();
        $chunkRowsByHeight = function ($rows, float $maxHeight) {
            $chunks = collect();
            $current = collect();
            $currentHeight = 0.0;

            foreach ($rows as $row) {
                $rowHeight = (float) ($row['row_height'] ?? 28.0);

                if ($current->isNotEmpty() && ($currentHeight + $rowHeight) > $maxHeight) {
                    $chunks->push($current);
                    $current = collect();
                    $currentHeight = 0.0;
                }

                $current->push($row);
                $currentHeight += $rowHeight;
            }

            if ($current->isNotEmpty()) {
                $chunks->push($current);
            }

            return $chunks;
        };
        // Dompdf renders table padding/borders taller than CSS height, so reserve extra footer space.
        $contentBottom = 704.0;
        $firstChecklistTableTop = 508.0;
        $continuationChecklistTableTop = 190.0;
        $checklistChunks = $chunkRowsByHeight($checklistRows, $contentBottom - $firstChecklistTableTop);
        $firstChecklistRows = $checklistChunks->shift() ?? collect();
        $continuationChecklistChunks = $checklistChunks
            ->flatMap(fn ($chunk) => $chunkRowsByHeight($chunk, $contentBottom - $continuationChecklistTableTop))
            ->values();
        $schoolLetterhead = view('system.pdf.school-letterhead')->render();
    @endphp

    <section class="page">
        {!! $schoolLetterhead !!}

        <div class="report-title">Security Patrol Log Report</div>
        <div class="report-subtitle">Checkpoint Patrol Log Documentation</div>

        <table class="report-table">
            <tr>
                <td>
                    <span class="label">Patrol Log No.</span>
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
                <td colspan="2">
                    <span class="label">RFID Status:</span>
                    <span class="value">{{ $rfidStatus }}</span>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="label">Patrol Date / Time:</span>
                    <span class="value">{{ $scanDate }}</span>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="label">Area Selfie Captured:</span>
                    <span class="value">{{ $selfieDate }}</span>
                </td>
            </tr>
        </table>

        <div class="checklist-flow-block">
            <div class="checklist-flow-label">Patrol Checklist:</div>
            <table class="checklist-table">
                @foreach ($firstChecklistRows as $item)
                    <tr>
                        <td style="height: {{ number_format((float) $item['row_height'], 2, '.', '') }}pt;">{{ $item['label'] }}</td>
                        <td class="status-cell" style="height: {{ number_format((float) $item['row_height'], 2, '.', '') }}pt;">{{ $item['status_label'] }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    </section>

    @foreach ($continuationChecklistChunks as $checklistChunk)
        <section class="page">
            {!! $schoolLetterhead !!}

            <div class="checklist-flow-block checklist-flow-block-continuation">
                <div class="checklist-flow-label">Patrol Checklist Continued:</div>
                <table class="checklist-table">
                    @foreach ($checklistChunk as $item)
                        <tr>
                            <td style="height: {{ number_format((float) $item['row_height'], 2, '.', '') }}pt;">{{ $item['label'] }}</td>
                            <td class="status-cell" style="height: {{ number_format((float) $item['row_height'], 2, '.', '') }}pt;">{{ $item['status_label'] }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </section>
    @endforeach

    @forelse ($documentationImagePages as $imagePair)
        <section class="page">
            {!! $schoolLetterhead !!}
            <div class="documentation-label">Documentation</div>
            @foreach ($imagePair->values() as $imageDataUri)
                @php
                    $image = is_array($imageDataUri)
                        ? $imageDataUri
                        : ['src' => $imageDataUri, 'width' => null, 'height' => null];
                    $boxWidth = 340.0;
                    $boxHeight = 255.0;
                    $boxLeft = 127.5;
                    $boxTop = $loop->iteration === 1 ? 158.0 : 432.0;
                    $naturalWidth = (float) ($image['width'] ?? 0);
                    $naturalHeight = (float) ($image['height'] ?? 0);

                    if ($naturalWidth > 0 && $naturalHeight > 0) {
                        $scale = min($boxWidth / $naturalWidth, $boxHeight / $naturalHeight);
                        $displayWidth = $naturalWidth * $scale;
                        $displayHeight = $naturalHeight * $scale;
                    } else {
                        $displayWidth = $boxWidth;
                        $displayHeight = $boxHeight;
                    }

                    $displayLeft = $boxLeft + (($boxWidth - $displayWidth) / 2);
                    $displayTop = $boxTop + (($boxHeight - $displayHeight) / 2);
                @endphp
                <img
                    class="documentation-photo"
                    src="{{ $image['src'] }}"
                    style="left: {{ number_format($displayLeft, 2, '.', '') }}pt; top: {{ number_format($displayTop, 2, '.', '') }}pt; width: {{ number_format($displayWidth, 2, '.', '') }}pt; height: {{ number_format($displayHeight, 2, '.', '') }}pt;"
                    alt="Patrol documentation image {{ (($loop->parent->iteration - 1) * 2) + $loop->iteration }}"
                >
            @endforeach

            @if ($loop->last)
                <table class="review-table review-table-documentation">
                    <tr>
                        <td>
                            <span class="label">Checklist Summary:</span>
                            <span class="value">{{ $checklistSummary }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="label">Location Coordinates:</span>
                            <span class="value">{{ $coordinates }} | Accuracy: {{ $accuracy }}</span>
                            @if ($patrolLog->area_selfie_latitude !== null && $patrolLog->area_selfie_longitude !== null)
                                <x-photo-location :latitude="$patrolLog->area_selfie_latitude" :longitude="$patrolLog->area_selfie_longitude" />
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="label">Linked Incident Report:</span>
                            <span class="value">{{ $attachedIncident }}</span>
                        </td>
                    </tr>
                </table>

                <table class="signature-table signature-table-documentation">
                    <tr>
                        <td>
                            <span class="signature-name">{{ $guardName }}</span>
                            <span class="signature-label">Reporting Guard</span>
                        </td>
                        <td>
                            @include('system.pdf.supervisor')
                        </td>
                    </tr>
                </table>
            @endif
        </section>
    @empty
        <section class="page">
            {!! $schoolLetterhead !!}
            <div class="documentation-label">Documentation</div>
            <div class="documentation-empty">No patrol documentation image attached.</div>

            <table class="review-table review-table-documentation">
                <tr>
                    <td>
                        <span class="label">Checklist Summary:</span>
                        <span class="value">{{ $checklistSummary }}</span>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Location Coordinates:</span>
                        <span class="value">{{ $coordinates }} | Accuracy: {{ $accuracy }}</span>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Linked Incident Report:</span>
                        <span class="value">{{ $attachedIncident }}</span>
                    </td>
                </tr>
            </table>

            <table class="signature-table signature-table-documentation">
                <tr>
                    <td>
                        <span class="signature-name">{{ $guardName }}</span>
                        <span class="signature-label">Reporting Guard</span>
                    </td>
                    <td>
                        @include('system.pdf.supervisor')
                    </td>
                </tr>
            </table>
        </section>
    @endforelse

</body>
</html>
