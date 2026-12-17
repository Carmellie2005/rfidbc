<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\IncidentReport;
use App\Models\IncidentReportImage;
use App\Models\SystemNotification;
use App\Services\IncidentAlertRouter;
use App\Support\AuditLogger;
use App\Support\ImageCompressor;
use App\Support\PhotoLocation;
use App\Support\IncidentDashboard;
use App\Support\IncidentPriority;
use App\Support\MonthlyRecordExport;
use App\Support\PatrolChecklist;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncidentReportController extends Controller
{
    public function index(Request $request): View
    {
        $incidents = IncidentReport::with(['securityGuard', 'checkpoint', 'patrolLog', 'images.incidentEvidence'])
            ->when($request->filled('report'), fn ($query) => $query->whereKey($request->integer('report')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->when($request->filled('priority'), fn ($query) => $query->whereIn('priority', match ($request->priority) {
                'high', 'critical' => ['high', 'critical'],
                'normal', 'medium' => ['normal', 'medium'],
                'low' => ['low'],
                default => [],
            }))
            ->when($request->input('source') === 'supervisor', fn ($query) => $query
                ->whereNull('guard_id')
                ->whereNull('patrol_log_id'))
            ->when($request->input('source') === 'guard', fn ($query) => $query->whereNotNull('guard_id'))
            ->latest('incident_at')
            ->paginate(5)
            ->withQueryString();

        return view('system.incidents.index', [
            'incidents' => $incidents,
            'exportMonth' => now(config('app.timezone'))->format('Y-m'),
        ]);
    }

    public function critical(Request $request): JsonResponse
    {
        // Read the existing incident queue only. Opening the dashboard never marks a report read.
        $pending = IncidentReport::query()
            ->where('status', 'submitted')
            ->whereIn('priority', [IncidentPriority::Critical->value, 'critical'])
            ->with(['securityGuard:id,name', 'checkpoint:id,name'])
            ->latest('updated_at')->latest('id')
            ->paginate(1, ['id', 'category', 'location', 'guard_id', 'checkpoint_id', 'reported_at'], 'page', 1);
        $incident = $pending->first();

        return response()->json([
            'count' => $pending->total(),
            ...($request->filled('revision') ? [
                'updates' => IncidentDashboard::updates($request->user(), (string) $request->string('revision')),
            ] : []),
            'incident' => $incident ? [
                'id' => $incident->id,
                'category' => $incident->category,
                'location' => $incident->location ?: $incident->checkpoint?->name ?: 'Location unrecorded',
                'reporter' => $incident->securityGuard?->name ?: ($incident->guard_id ? 'Guard' : 'Security supervisor'),
                'reported_at' => $incident->reported_at?->timezone('Asia/Manila')->format('M j, g:i A'),
                'url' => route('incidents.index', ['report' => $incident->id], false),
                'acknowledge' => route('incidents.acknowledge', $incident, false),
            ] : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function acknowledge(IncidentReport $incidentReport): JsonResponse
    {
        DB::transaction(function () use ($incidentReport) {
            $report = IncidentReport::lockForUpdate()->findOrFail($incidentReport->id);
            abort_unless(IncidentPriority::normalize($report->priority) === IncidentPriority::Critical, 409);
            if ($report->status !== 'submitted') {
                return;
            }

            $report->update(['status' => 'under_review']);
            AuditLogger::record('incident_acknowledged', 'Supervisor acknowledged a critical incident.', $report);
            if ($guardAccount = $report->securityGuard?->user_id) {
                SystemNotification::create([
                    'user_id' => $guardAccount,
                    'type' => 'Incident',
                    'title' => 'Supervisor acknowledged your incident',
                    'body' => 'Your '.$report->category.' report is now under review.',
                    'href' => route('patrol-logs.index'),
                    'badge' => 'Under review',
                ]);
            }
        });

        return response()->json(['message' => 'Incident acknowledged.']);
    }

    public function createForSupervisor(): View
    {
        return view('system.incidents.supervisor-create', [
            'incidentCategories' => PatrolChecklist::incidentCategories(),
            'checkpoints' => Checkpoint::query()->orderBy('name')->get(),
            'defaultIncidentAt' => now(config('app.timezone'))->format('Y-m-d\\TH:i'),
        ]);
    }

    public function storeForSupervisor(Request $request, IncidentAlertRouter $alerts): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:100', Rule::in(PatrolChecklist::incidentCategories())],
            'priority' => ['nullable', 'string', Rule::in(IncidentPriority::acceptedValues())],
            'location' => ['required', 'string', 'max:255'],
            'checkpoint_id' => ['nullable', 'integer', 'exists:checkpoints,id'],
            'incident_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'description' => ['required', 'string', 'max:3000'],
            'incident_camera_images' => ['nullable', 'array', 'max:3'],
            'incident_camera_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ], [
            'category.required' => 'Please choose an incident category.',
            'location.required' => 'Please enter where the issue was found.',
            'incident_at.required' => 'Please enter when the issue was observed.',
            'incident_at.date_format' => 'Please enter a valid date and time.',
            'description.required' => 'Please describe what the supervisor observed.',
            'incident_camera_images.array' => 'Please upload valid evidence photos.',
            'incident_camera_images.max' => 'Please upload up to 3 evidence photos only.',
            'incident_camera_images.*.image' => 'Each evidence file must be an image.',
            'incident_camera_images.*.mimes' => 'Evidence photos must be JPG, PNG, or WEBP.',
            'incident_camera_images.*.max' => 'Each evidence photo must be 12 MB or smaller.',
        ]);

        $incidentAt = Carbon::createFromFormat(
            'Y-m-d\\TH:i',
            $data['incident_at'],
            config('app.timezone'),
        );

        if ($incidentAt->isFuture()) {
            return back()
                ->withInput()
                ->withErrors(['incident_at' => 'Incident date and time cannot be in the future.']);
        }

        $imageFiles = collect($this->incidentImageFiles($request))
            ->map(fn (array $item): array => [
                'file' => $item['file'],
                'source' => 'supervisor_upload',
            ])
            ->values()
            ->all();

        $incidentReport = DB::transaction(function () use ($data, $incidentAt, $imageFiles): IncidentReport {
            $incidentReport = IncidentReport::create([
                'patrol_log_id' => null,
                'guard_id' => null,
                'checkpoint_id' => $data['checkpoint_id'] ?? null,
                'title' => $data['category'],
                'incident_type' => $data['category'],
                'category' => $data['category'],
                ...IncidentPriority::classify($data['category'], $data['priority'] ?? null)->attributes(),
                'location' => $data['location'],
                'incident_at' => $incidentAt,
                'occurred_at' => $incidentAt,
                'reported_at' => now(config('app.timezone')),
                'description' => $data['description'],
                'status' => 'submitted',
            ]);

            $this->storeIncidentImages($incidentReport, $imageFiles);

            $firstImagePath = $incidentReport->images()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->value('image_path');

            if ($firstImagePath) {
                $incidentReport->update(['image_path' => $firstImagePath]);
            }

            return $incidentReport;
        });

        AuditLogger::record('incident_supervisor_created', 'Supervisor filed an additional incident report.', $incidentReport, [
            'source' => 'supervisor',
            'category' => $incidentReport->category,
            'priority' => $incidentReport->priority,
            'image_count' => $incidentReport->images()->count(),
        ]);

        $alerts->dispatch($incidentReport);

        return redirect()
            ->route('incidents.index')
            ->with('status', 'Supervisor report created successfully.');
    }

    public function exportMonthly(Request $request): StreamedResponse|BinaryFileResponse
    {
        $month = $this->exportMonth($request);
        $format = $this->exportFormat($request);
        $timezone = config('app.timezone');

        $incidents = IncidentReport::with([
            'securityGuard',
            'checkpoint',
            'images.incidentEvidence',
        ])
            ->whereBetween('incident_at', [
                $month->copy()->startOfMonth(),
                $month->copy()->endOfMonth(),
            ])
            ->latest('incident_at')
            ->get();

        $headers = [
            'Incident Report No.',
            'Incident Date and Time',
            'Submitted At',
            'Report Source',
            'Guard Name',
            'Employee No.',
            'Checkpoint',
            'Checkpoint Code',
            'Location',
            'Category',
            'Priority',
            'Status',
            'Description',
            'Action Taken',
            'Resolved At',
            'Attached Photos',
        ];

        foreach (range(1, 3) as $photoNumber) {
            $headers = [
                ...$headers,
                "Photo {$photoNumber} File",
                "Photo {$photoNumber} Source",
                "Photo {$photoNumber} Captured At",
                "Photo {$photoNumber} Latitude",
                "Photo {$photoNumber} Longitude",
                "Photo {$photoNumber} Accuracy (m)",
            ];
        }

        $rows = $incidents->map(function (IncidentReport $incident) use ($timezone): array {
            $isSupervisorReport = is_null($incident->guard_id) && is_null($incident->patrol_log_id);

            $row = [
                'IR-'.str_pad((string) $incident->id, 6, '0', STR_PAD_LEFT),
                $incident->incident_at?->timezone($timezone)->format('Y-m-d H:i:s'),
                $incident->reported_at?->timezone($timezone)->format('Y-m-d H:i:s'),
                $isSupervisorReport ? 'Supervisor Report' : 'Guard Patrol Report',
                $incident->securityGuard?->name ?? ($isSupervisorReport ? 'Supervisor Report' : 'Unknown'),
                $incident->securityGuard?->employee_no ?? '',
                $incident->checkpoint?->name ?? 'Unassigned',
                $incident->checkpoint?->code ?? '',
                $incident->location ?? '',
                $incident->category,
                PatrolChecklist::priorityLabel($incident->priority),
                str($incident->status)->replace('_', ' ')->title(),
                $incident->description,
                $incident->action_taken ?? '',
                $incident->resolved_at?->timezone($timezone)->format('Y-m-d H:i:s'),
                $incident->images->count(),
            ];

            foreach (range(0, 2) as $photoIndex) {
                $image = $incident->images->values()->get($photoIndex);
                $evidence = $image?->incidentEvidence ?? $image;

                $row = [
                    ...$row,
                    $image?->original_name ?: ($image?->image_path ? basename($image->image_path) : ''),
                    $image?->source ?? '',
                    $evidence?->captured_at?->timezone($timezone)->format('Y-m-d H:i:s'),
                    $evidence?->latitude,
                    $evidence?->longitude,
                    $image?->incidentEvidence?->accuracy,
                ];
            }

            return $row;
        });

        return MonthlyRecordExport::download(
            $format,
            'incident-reports-'.$month->format('Y-m'),
            $headers,
            $rows,
        );
    }

    public function update(Request $request, IncidentReport $incidentReport): RedirectResponse
    {
        $before = $incidentReport->only(['status', 'action_taken', 'resolved_at']);

        if ($incidentReport->status === 'resolved') {
            if ($request->input('review_action') !== 'reopen') {
                return redirect()
                    ->route('incidents.index')
                    ->with('status', 'Resolved incident reports are read-only. Reopen the report before making changes.');
            }

            $incidentReport->update([
                'status' => 'under_review',
                'resolved_at' => null,
            ]);

            AuditLogger::record('incident_reopened', 'Resolved incident report reopened for review.', $incidentReport, [
                'before' => $before,
                'after' => $incidentReport->only(['status', 'action_taken', 'resolved_at']),
            ]);

            return redirect()->route('incidents.index')->with('status', 'Incident report reopened for review.');
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(['submitted', 'under_review', 'resolved'])],
            'action_taken' => ['nullable', 'required_if:status,resolved', 'string', 'max:2000'],
        ]);

        if ($data['status'] === 'resolved') {
            $data['resolved_at'] = $incidentReport->resolved_at ?? now(config('app.timezone'));
        } else {
            $data['resolved_at'] = null;
        }

        $incidentReport->update($data);

        AuditLogger::record('incident_updated', 'Incident report review status updated.', $incidentReport, [
            'before' => $before,
            'after' => $incidentReport->only(['status', 'action_taken', 'resolved_at']),
        ]);

        return redirect()->route('incidents.index')->with('status', 'Incident report updated.');
    }

    public function editForGuard(Request $request, IncidentReport $incidentReport): View
    {
        $this->ensureGuardCanEditIncident($request, $incidentReport);

        $incidentReport->load(['checkpoint', 'patrolLog', 'images']);

        return view('system.incidents.guard-edit', [
            'incident' => $incidentReport,
            'incidentCategories' => PatrolChecklist::incidentCategories(),
        ]);
    }

    public function updateForGuard(Request $request, IncidentReport $incidentReport, IncidentAlertRouter $alerts): RedirectResponse
    {
        $this->ensureGuardCanEditIncident($request, $incidentReport);

        $incidentReport->load('images');

        $data = $request->validate([
            'category' => ['required', 'string', 'max:100', Rule::in(PatrolChecklist::incidentCategories())],
            'priority' => ['nullable', 'string', Rule::in(IncidentPriority::acceptedValues())],
            'description' => ['required', 'string', 'max:3000'],
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => ['integer'],
            'incident_camera_images' => ['nullable', 'array', 'max:3'],
            'incident_camera_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ], [
            'category.required' => 'Please choose an incident category.',
            'description.required' => 'Please describe what happened in the incident report.',
            'incident_camera_images.array' => 'Please take a valid incident photo.',
            'incident_camera_images.max' => 'Please keep up to 3 incident photos only.',
            'incident_camera_images.*.image' => 'Please take a valid incident photo.',
            'incident_camera_images.*.mimes' => 'Incident photos must be JPG, PNG, or WEBP.',
            'incident_camera_images.*.max' => 'Each incident photo must be 12 MB or smaller.',
        ]);

        $removeImageIds = collect($data['remove_image_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $imagesToRemove = $incidentReport->images
            ->whereIn('id', $removeImageIds)
            ->values();
        $newImageFiles = $this->incidentImageFiles($request);
        $legacyImageCount = $incidentReport->images->isEmpty() && filled($incidentReport->image_path) ? 1 : 0;
        $remainingImageCount = $incidentReport->images->count() - $imagesToRemove->count() + $legacyImageCount;
        $totalImageCount = $remainingImageCount + count($newImageFiles);

        if ($totalImageCount < 2) {
            return back()
                ->withInput()
                ->withErrors(['incident_camera_images' => 'Keep at least 2 incident photos or take another photo before saving.']);
        }

        if ($totalImageCount > 3) {
            return back()
                ->withInput()
                ->withErrors(['incident_camera_images' => 'Keep up to 3 incident photos only. Remove an existing image before taking another.']);
        }

        [$incidentReport, $before, $escalated] = DB::transaction(function () use ($request, $data, $incidentReport, $imagesToRemove, $newImageFiles, $remainingImageCount): array {
            $incidentReport = IncidentReport::lockForUpdate()->findOrFail($incidentReport->id);
            $this->ensureGuardCanEditIncident($request, $incidentReport);
            $before = $incidentReport->only(['category', 'priority', 'severity', 'description', 'image_path']);
            $priority = IncidentPriority::classify($data['category'], $data['priority'] ?? null, $incidentReport->priority);
            $escalated = $priority !== IncidentPriority::normalize($incidentReport->priority);
            $incidentReport->update([
                'title' => $data['category'],
                'incident_type' => $data['category'],
                'category' => $data['category'],
                ...$priority->attributes(),
                'description' => $data['description'],
            ]);

            foreach ($imagesToRemove as $image) {
                $this->deleteIncidentImage($image);
            }

            $this->storeIncidentImages($incidentReport, $newImageFiles, $remainingImageCount);
            $this->reorderIncidentImages($incidentReport);

            $firstImagePath = $incidentReport->images()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->value('image_path');

            $incidentReport->update([
                'image_path' => $firstImagePath ?: $incidentReport->image_path,
            ]);

            if ($escalated) {
                $incidentReport->notificationReads()->delete();
            }

            return [$incidentReport, $before, $escalated];
        });

        if ($escalated) {
            $alerts->dispatch($incidentReport);
        }

        AuditLogger::record('incident_guard_updated', 'Incident report updated by reporting guard before supervisor review.', $incidentReport, [
            'before' => $before,
            'after' => $incidentReport->only(['category', 'priority', 'severity', 'description', 'image_path']),
            'removed_images' => $imagesToRemove->count(),
            'added_images' => count($newImageFiles),
        ]);

        return redirect()
            ->route('patrol-logs.index')
            ->with('status', 'Incident report updated successfully.');
    }

    public function downloadPdf(Request $request, IncidentReport $incidentReport): Response
    {
        $this->ensureCanDownloadIncident($request, $incidentReport);

        $incidentReport->load(['securityGuard', 'checkpoint', 'patrolLog', 'images.incidentEvidence']);
        File::ensureDirectoryExists(storage_path('fonts'));

        $pdf = Pdf::loadView('system.incidents.pdf', [
            'generatedAt' => now(config('app.timezone')),
            'imageDataUris' => $this->imageDataUris($incidentReport),
            'incident' => $incidentReport,
            'incidentFormPageOneDataUri' => $this->incidentFormDataUri('security-incident-report-format-page-1.png'),
            'incidentFormPageTwoDataUri' => $this->incidentFormDataUri('security-incident-report-format-page-2.png'),
        ])->setPaper([0, 0, 595.28, 841.89]);

        $filename = $this->pdfFilename($incidentReport);

        $response = $request->boolean('print') || $request->boolean('preview')
            ? $pdf->stream($filename)
            : $pdf->download($filename);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    public function image(Request $request, IncidentReport $incidentReport, IncidentReportImage $incidentReportImage): Response
    {
        abort_unless($incidentReportImage->incident_report_id === $incidentReport->id, 404);

        $this->ensureCanDownloadIncident($request, $incidentReport);

        $contents = null;
        $mimeType = $incidentReportImage->mime_type ?: 'image/jpeg';

        if ($incidentReportImage->image_path && Storage::disk('public')->exists($incidentReportImage->image_path)) {
            $contents = Storage::disk('public')->get($incidentReportImage->image_path);
            $mimeType = Storage::disk('public')->mimeType($incidentReportImage->image_path) ?: $mimeType;
        } elseif ($incidentReportImage->image_data) {
            $decoded = base64_decode($incidentReportImage->image_data, true);
            $contents = $decoded === false ? null : $decoded;
        }

        abort_if($contents === null, 404);

        return response($contents, 200, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function ensureCanDownloadIncident(Request $request, IncidentReport $incidentReport): void
    {
        if ($request->user()->role === 'admin') {
            return;
        }

        $guardId = $request->user()->guardProfile?->id;

        abort_unless($guardId && $incidentReport->guard_id === $guardId, 403);
    }

    private function ensureGuardCanEditIncident(Request $request, IncidentReport $incidentReport): void
    {
        abort_unless($request->user()?->role === 'guard', 403);

        abort_unless($incidentReport->canBeEditedByGuard($request->user()->guardProfile), 403);
    }

    private function incidentImageFiles(Request $request): array
    {
        return collect([
            ...$this->uploadedFilesWithSource($request->file('incident_camera_images', []), 'camera'),
        ])
            ->filter(fn ($item) => $item['file'] instanceof UploadedFile && $item['file']->isValid())
            ->values()
            ->all();
    }

    private function uploadedFilesWithSource(mixed $files, string $source): array
    {
        if ($files instanceof UploadedFile) {
            return [['file' => $files, 'source' => $source]];
        }

        if (! is_array($files)) {
            return [];
        }

        return collect($files)
            ->flatten()
            ->filter(fn ($file) => $file instanceof UploadedFile)
            ->map(fn (UploadedFile $file) => ['file' => $file, 'source' => $source])
            ->values()
            ->all();
    }

    private function storeIncidentImages(IncidentReport $incidentReport, array $incidentImageFiles, int $existingCount = 0): void
    {
        foreach (array_slice($incidentImageFiles, 0, 3) as $index => $item) {
            $file = $item['file'];
            $image = $this->compressedUploadedImage($file);
            $path = 'incident-reports/'.Str::uuid().'.'.$image['extension'];

            Storage::disk('public')->put($path, $image['contents']);

            $incidentReport->images()->create([
                'image_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $image['mime_type'],
                'image_data' => base64_encode($image['contents']),
                'source' => $item['source'],
                'sort_order' => $existingCount + $index + 1,
                ...PhotoLocation::fromUpload($file),
            ]);
        }
    }

    private function compressedUploadedImage(UploadedFile $file): array
    {
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            return [
                'extension' => $file->extension() ?: 'jpg',
                'mime_type' => $file->getMimeType() ?: 'image/jpeg',
                'contents' => '',
            ];
        }

        return ImageCompressor::compressedJpeg($contents, sourcePath: $file->getRealPath()) ?? [
            'extension' => $file->extension() ?: 'jpg',
            'mime_type' => $file->getMimeType() ?: 'image/jpeg',
            'contents' => $contents,
        ];
    }

    private function deleteIncidentImage(IncidentReportImage $image): void
    {
        if ($image->image_path) {
            Storage::disk('public')->delete($image->image_path);
        }

        $image->delete();
    }

    private function reorderIncidentImages(IncidentReport $incidentReport): void
    {
        $incidentReport->images()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(fn (IncidentReportImage $image, int $index) => $image->update([
                'sort_order' => $index + 1,
            ]));
    }

    private function imageDataUris(IncidentReport $incidentReport): array
    {
        $imagePaths = $incidentReport->images
            ->pluck('image_path')
            ->filter()
            ->values();

        if ($imagePaths->isEmpty() && $incidentReport->image_path) {
            $imagePaths = collect([$incidentReport->image_path]);
        }

        if ($incidentReport->images->isNotEmpty()) {
            return $incidentReport->images
                ->map(function (IncidentReportImage $image) {
                    $capture = $image->incidentEvidence ?? $image;

                    return [
                        'src' => $this->imageDataUriFromImage($image),
                        'latitude' => $capture->latitude,
                        'longitude' => $capture->longitude,
                        'captured_at' => $capture->captured_at,
                    ];
                })
                ->filter(fn (array $photo) => filled($photo['src']))
                ->values()
                ->all();
        }

        return $imagePaths
            ->map(function ($path) {
                return $this->imageDataUriFromPath($path);
            })
            ->filter()
            ->values()
            ->all();
    }

    private function imageDataUriFromImage(IncidentReportImage $image): ?string
    {
        if ($image->image_path) {
            $dataUri = $this->imageDataUriFromPath($image->image_path);

            if ($dataUri) {
                return $dataUri;
            }
        }

        if (! $image->image_data) {
            return null;
        }

        $contents = base64_decode($image->image_data, true);

        if ($contents === false) {
            return null;
        }

        return sprintf('data:%s;base64,%s', $image->mime_type ?: 'image/jpeg', base64_encode($contents));
    }

    private function imageDataUriFromPath(string $path): ?string
    {
        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mimeType = Storage::disk('public')->mimeType($path) ?: 'image/jpeg';
        $contents = Storage::disk('public')->get($path);

        return sprintf('data:%s;base64,%s', $mimeType, base64_encode($contents));
    }

    private function incidentFormDataUri(string $filename): ?string
    {
        $path = public_path('images/'.$filename);

        if (! file_exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
    }

    private function pdfFilename(IncidentReport $incidentReport): string
    {
        $category = Str::slug($incidentReport->category ?: 'incident-report');

        return sprintf('incident-report-%s-%06d.pdf', $category, $incidentReport->id);
    }

    private function exportMonth(Request $request): \Illuminate\Support\Carbon
    {
        $value = (string) $request->input(
            'month',
            now(config('app.timezone'))->format('Y-m'),
        );

        try {
            $month = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $value, config('app.timezone'));
        } catch (\Throwable) {
            abort(422, 'Please provide a valid export month.');
        }

        abort_unless($month && $month->format('Y-m') === $value, 422, 'Please provide a valid export month.');

        return $month;
    }

    private function exportFormat(Request $request): string
    {
        $format = (string) $request->input('format', 'csv');

        abort_unless(in_array($format, ['csv', 'xlsx'], true), 422, 'Please choose CSV or Excel format.');

        return $format;
    }
}
