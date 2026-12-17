<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-blue-950">{{ __('Incident Reports') }}</h2>
                <p class="mt-1 text-sm text-blue-600">Submitted security concerns and administrator review</p>
            </div>
            <a href="{{ route('incidents.create') }}" class="inline-flex h-10 items-center justify-center rounded-md bg-blue-700 px-4 text-sm font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                New Supervisor Report
            </a>
        </div>
    </x-slot>

    <div
        class="py-5 sm:py-8"
        x-data="{
            pdfPreviewOpen: false,
            pdfPreviewUrl: '',
            pdfDownloadUrl: '',
            pdfPreviewTitle: 'Incident PDF Preview',
            photoPreviewOpen: false,
            photoPreviewUrl: '',
            photoPreviewTitle: 'Incident photo',
            openIncidentPdfPreview(previewUrl, downloadUrl, title) {
                this.pdfPreviewUrl = previewUrl;
                this.pdfDownloadUrl = downloadUrl;
                this.pdfPreviewTitle = title || 'Incident PDF Preview';
                this.pdfPreviewOpen = true;
                document.body.classList.add('overflow-y-hidden');
                this.$nextTick(() => this.$refs.incidentPdfCloseButton?.focus());
            },
            closeIncidentPdfPreview() {
                this.pdfPreviewOpen = false;
                this.pdfPreviewUrl = '';
                this.pdfDownloadUrl = '';
                document.body.classList.remove('overflow-y-hidden');
            },
            openIncidentPhoto(url, title) {
                this.photoPreviewUrl = url;
                this.photoPreviewTitle = title || 'Incident photo';
                this.photoPreviewOpen = true;
                document.body.classList.add('overflow-y-hidden');
                this.$nextTick(() => this.$refs.incidentPhotoCloseButton?.focus());
            },
            closeIncidentPhoto() {
                this.photoPreviewOpen = false;
                this.photoPreviewUrl = '';
                this.photoPreviewTitle = 'Incident photo';
                document.body.classList.remove('overflow-y-hidden');
            },
        }"
        x-on:keydown.escape.window="pdfPreviewOpen ? closeIncidentPdfPreview() : (photoPreviewOpen && closeIncidentPhoto())"
    >
        <div class="mx-auto max-w-7xl space-y-5 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-medium text-blue-800">{{ session('status') }}</div>
            @endif

            @if (request()->filled('report'))
                <div class="flex items-center justify-between rounded-md border border-blue-100 bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-950">
                    <span>Incident #{{ request()->integer('report') }}</span>
                    <a class="text-blue-700 underline" href="{{ route('incidents.index') }}">View all reports</a>
                </div>
            @endif
            <form method="GET" action="{{ route('incidents.index') }}" class="grid gap-4 rounded-md border border-blue-100 bg-white p-4 shadow-sm md:grid-cols-4">
                <div>
                    <label for="status" class="block text-xs font-semibold uppercase text-blue-800">Status</label>
                    <select id="status" name="status" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">All</option>
                        @foreach (['submitted' => 'Submitted', 'under_review' => 'Under Review', 'resolved' => 'Resolved'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="priority" class="block text-xs font-semibold uppercase text-blue-800">Priority</label>
                    <select id="priority" name="priority" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">All</option>
                        @foreach (\App\Support\PatrolChecklist::incidentPriorityOptions() as $value => $label)
                            <option value="{{ $value }}" @selected(request('priority') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="source" class="block text-xs font-semibold uppercase text-blue-800">Report Type</label>
                    <select id="source" name="source" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">All Reports</option>
                        <option value="guard" @selected(request('source') === 'guard')>Guard Patrol Reports</option>
                        <option value="supervisor" @selected(request('source') === 'supervisor')>Supervisor Reports</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 items-end gap-2 md:flex">
                    <button class="h-10 rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800 md:w-auto" type="submit">Filter</button>
                    <a href="{{ route('incidents.index') }}" class="inline-flex h-10 items-center justify-center rounded-md border border-blue-200 px-4 text-sm font-semibold text-blue-700 hover:bg-blue-50">Clear</a>
                </div>
            </form>

            <details class="rounded-md border border-blue-100 bg-white shadow-sm">
                <summary class="cursor-pointer list-none px-4 py-3 text-sm font-semibold text-blue-950">
                    Monthly Records
                </summary>
                <div class="border-t border-blue-100 px-4 py-4">
                    <form method="GET" action="{{ route('incidents.export') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="min-w-0 flex-1">
                            <label for="incident_export_month" class="block text-xs font-semibold uppercase text-blue-800">Month</label>
                            <input id="incident_export_month" name="month" type="month" value="{{ $exportMonth }}" required class="mt-1 block h-10 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <button name="format" value="csv" type="submit" class="inline-flex h-10 items-center justify-center rounded-md border border-blue-200 px-4 text-sm font-semibold text-blue-700 hover:bg-blue-50">Download CSV</button>
                        <button name="format" value="xlsx" type="submit" class="inline-flex h-10 items-center justify-center rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">Download Excel</button>
                    </form>
                    <p class="mt-2 text-xs text-slate-500">Exports the selected month’s incident reports, including attached photo metadata when available.</p>
                </div>
            </details>

            @if ($incidents->hasPages())
                <x-pagination-panel :paginator="$incidents" label="incident reports" page-label="Incident reports page" class="rounded-md border border-blue-100 bg-white px-4 py-3 shadow-sm" />
            @endif

            <div class="space-y-4">
                @forelse ($incidents as $incident)
                    @php
                        $incidentTime = $incident->incident_at?->timezone(config('app.timezone'));
                        $incidentPdfVersion = now()->timestamp;
                        $incidentPdfDownloadUrl = route('incidents.pdf', ['incidentReport' => $incident, 'download' => 1, 'v' => $incidentPdfVersion]);
                        $incidentPdfPreviewUrl = route('incidents.pdf', ['incidentReport' => $incident, 'preview' => 1, 'v' => $incidentPdfVersion]);
                        $incidentPdfTitle = 'Incident Report - '.($incident->category ?: 'Incident');
                        $isSupervisorReport = is_null($incident->guard_id) && is_null($incident->patrol_log_id);
                    @endphp
                    <article class="system-card-transition rounded-md border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
                        <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
                            <div>
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-lg font-semibold text-blue-950">{{ $incident->category }}</h3>
                                        <span class="whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::priority($incident->priority) }}">
                                            {{ \App\Support\PatrolChecklist::priorityLabel($incident->priority) }}
                                        </span>
                                        <span class="whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::incidentStatus($incident->status) }}">
                                            {{ str($incident->status)->replace('_', ' ')->title() }}
                                        </span>
                                        @if ($isSupervisorReport)
                                            <span class="whitespace-nowrap rounded-md bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">
                                                Supervisor Report
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            data-skip-global-loader="true"
                                            x-on:click="openIncidentPdfPreview(@js($incidentPdfPreviewUrl), @js($incidentPdfDownloadUrl), @js($incidentPdfTitle))"
                                            class="inline-flex items-center justify-center whitespace-nowrap rounded-md border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 dark:border-emerald-500/45 dark:text-emerald-200 dark:hover:bg-emerald-950/35 dark:focus:ring-offset-slate-950"
                                        >
                                            Print PDF
                                        </button>
                                        <a href="{{ $incidentPdfDownloadUrl }}" class="inline-flex items-center justify-center whitespace-nowrap rounded-md border border-violet-200 px-3 py-2 text-sm font-semibold text-violet-700 transition hover:bg-violet-50 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:ring-offset-2 dark:border-violet-500/45 dark:text-violet-200 dark:hover:bg-violet-950/35 dark:focus:ring-offset-slate-950">
                                            Download PDF
                                        </a>
                                    </div>
                                </div>
                                <dl class="mt-4 grid gap-3 text-sm text-slate-600 sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <dt class="font-semibold text-slate-800">Guard</dt>
                                        <dd>{{ $incident->securityGuard?->name ?? ($isSupervisorReport ? 'Not linked to a guard' : 'Unknown') }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-semibold text-slate-800">Checkpoint</dt>
                                        <dd>{{ $incident->checkpoint?->name ?? 'Unassigned' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-semibold text-slate-800">Date/Time</dt>
                                        <dd>{{ $incidentTime?->format('M d, Y h:i A') ?? 'Not recorded' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-semibold text-slate-800">Report Type</dt>
                                        <dd>{{ $isSupervisorReport ? 'Supervisor Report' : 'Guard Patrol Report' }}</dd>
                                    </div>
                                </dl>
                                <p class="mt-4 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $incident->description }}</p>
                                @php
                                    $incidentImages = $incident->images
                                        ->filter(fn ($image) => $image->image_data || ($image->image_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($image->image_path)))
                                        ->values();
                                @endphp

                                @if ($incidentImages->isNotEmpty())
                                    <div class="mt-4 grid gap-2" style="grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));">
                                        @foreach ($incidentImages as $incidentImage)
                                            <figure class="overflow-hidden rounded-md border border-blue-100 bg-blue-50">
                                                <button type="button" class="group relative block aspect-[4/3] w-full bg-slate-100" @click="openIncidentPhoto(@js(route('incidents.images.show', [$incident, $incidentImage])), @js('Incident image '.($loop->iteration)))" aria-label="Open incident image {{ $loop->iteration }}">
                                                    <img src="{{ route('incidents.images.show', [$incident, $incidentImage]) }}" alt="Incident image {{ $loop->iteration }}" class="h-full w-full object-cover transition group-hover:scale-[1.02]">
                                                    <span class="absolute bottom-2 left-2 rounded-md bg-slate-950/75 px-2 py-1 text-xs font-semibold text-white">View photo</span>
                                                </button>
                                                @php
                                                    $capture = $incidentImage->incidentEvidence ?? $incidentImage;
                                                @endphp
                                                <figcaption class="border-t border-blue-100 bg-white px-2 py-2 text-xs leading-5 text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                                    @if ($capture->captured_at)
                                                        <span class="block">{{ $capture->captured_at->timezone(config('app.timezone'))->format('M d, Y h:i A') }}</span>
                                                    @endif
                                                    @if ($capture->latitude !== null && $capture->longitude !== null)
                                                        <span class="block">GPS: {{ number_format((float) $capture->latitude, 6) }}, {{ number_format((float) $capture->longitude, 6) }}</span>
                                                    @endif
                                                    <x-photo-location :latitude="$capture->latitude" :longitude="$capture->longitude" />
                                                </figcaption>
                                            </figure>
                                        @endforeach
                                    </div>
                                @elseif ($incident->image_path || $incident->images->isNotEmpty())
                                    <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-800">
                                        Incident image is unavailable on this deployment.
                                    </div>
                                @endif
                                @if ($incident->action_taken)
                                    <div class="mt-3 rounded-md border border-emerald-100 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-700/40 dark:bg-slate-800/80 dark:text-emerald-100">
                                        <span class="font-semibold">Action taken:</span> {{ $incident->action_taken }}
                                    </div>
                                @endif
                            </div>

                            @if ($incident->status === 'resolved')
                                <div class="rounded-md border border-emerald-100 bg-emerald-50 p-4 text-sm text-emerald-950 dark:border-emerald-700/40 dark:bg-emerald-950/25 dark:text-emerald-100">
                                    <p class="font-bold">Resolved report is read-only</p>
                                    <p class="mt-1 leading-6">Action taken is locked to preserve the official review record. Reopen this report only if another update is needed.</p>

                                    <form method="POST" action="{{ route('incidents.update', $incident) }}" class="mt-4">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="review_action" value="reopen">
                                        <button class="w-full rounded-md border border-emerald-300 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100 dark:border-emerald-600 dark:bg-slate-900 dark:text-emerald-100 dark:hover:bg-emerald-950" type="submit">Reopen Report</button>
                                    </form>
                                </div>
                            @else
                                <form method="POST" action="{{ route('incidents.update', $incident) }}" class="rounded-md border border-blue-100 p-4">
                                    @csrf
                                    @method('PATCH')
                                    <div>
                                        <label for="status-{{ $incident->id }}" class="block text-sm font-medium text-slate-700">Review Status</label>
                                        <select id="status-{{ $incident->id }}" name="status" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                            @foreach (['submitted' => 'Submitted', 'under_review' => 'Under Review', 'resolved' => 'Resolved'] as $value => $label)
                                                <option value="{{ $value }}" @selected($incident->status === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="mt-3">
                                        <label for="action_taken-{{ $incident->id }}" class="block text-sm font-medium text-slate-700">Action Taken</label>
                                        <textarea id="action_taken-{{ $incident->id }}" name="action_taken" rows="4" placeholder="Required when marking the report as resolved" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('action_taken', $incident->action_taken) }}</textarea>
                                        <p class="mt-1 text-xs text-slate-500">Use this to record what was done, such as repairs, inspection, referral, or security response.</p>
                                        <x-input-error :messages="$errors->get('action_taken')" class="mt-2" />
                                    </div>
                                    <button class="mt-4 w-full rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800" type="submit">Update Report</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="rounded-md border border-blue-100 bg-white px-5 py-8 text-center text-slate-500 shadow-sm">No incident reports found.</div>
                @endforelse
            </div>

            <x-pagination-panel :paginator="$incidents" label="incident reports" page-label="Incident reports page" class="rounded-md border border-blue-100 bg-white px-4 py-3 shadow-sm" />
        </div>

        <template x-teleport="body">
            <div
                x-show="pdfPreviewOpen"
                x-cloak
                x-transition.opacity.duration.150ms
                class="fixed inset-0 z-[100] bg-slate-950/60"
                x-on:click="closeIncidentPdfPreview()"
                aria-hidden="true"
            ></div>
        </template>

        <template x-teleport="body">
            <div x-show="photoPreviewOpen" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-950/75 p-3 sm:p-6" @click.self="closeIncidentPhoto()" role="dialog" aria-modal="true" aria-label="Incident photo preview">
                <section class="flex max-h-[92dvh] w-full max-w-3xl flex-col overflow-hidden rounded-md bg-white shadow-2xl">
                    <div class="flex shrink-0 items-center justify-between gap-3 border-b border-blue-100 px-4 py-3">
                        <p class="min-w-0 truncate text-sm font-semibold text-blue-950" x-text="photoPreviewTitle"></p>
                        <button type="button" x-ref="incidentPhotoCloseButton" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-blue-100 text-slate-700 transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500" @click="closeIncidentPhoto()" aria-label="Close photo preview and return to system">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                        </button>
                    </div>
                    <div class="min-h-0 overflow-auto bg-slate-950 p-2 sm:p-4">
                        <img x-show="photoPreviewUrl" :src="photoPreviewUrl" :alt="photoPreviewTitle" class="mx-auto max-h-[78dvh] w-full object-contain">
                    </div>
                </section>
            </div>
        </template>

        <template x-teleport="body">
            <section
                x-show="pdfPreviewOpen"
                x-cloak
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-3 scale-[0.98]"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 translate-y-3 scale-100"
                class="fixed inset-0 z-[105] flex items-center justify-center p-3 sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-labelledby="incident-pdf-preview-title"
            >
            <div class="flex h-[min(92dvh,56rem)] w-full max-w-5xl flex-col overflow-hidden rounded-md border border-blue-100 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900" x-on:click.stop>
                <div class="flex shrink-0 items-start justify-between gap-3 border-b border-blue-100 px-4 py-3 dark:border-slate-800 sm:px-5">
                    <div class="min-w-0">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">PDF Preview</p>
                        <h3 id="incident-pdf-preview-title" class="mt-1 truncate text-base font-semibold text-blue-950 dark:text-blue-100" x-text="pdfPreviewTitle"></h3>
                    </div>
                    <button
                        type="button"
                        x-ref="incidentPdfCloseButton"
                        x-on:click="closeIncidentPdfPreview()"
                        class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-blue-100 text-slate-700 transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900"
                        aria-label="Close PDF preview"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                <div class="min-h-0 flex-1 bg-slate-100 dark:bg-slate-950">
                    <iframe
                        x-bind:src="pdfPreviewOpen ? pdfPreviewUrl : 'about:blank'"
                        title="Incident report PDF preview"
                        class="h-full w-full border-0 bg-white"
                    ></iframe>
                </div>

                <div class="flex shrink-0 flex-col gap-2 border-t border-blue-100 px-4 py-3 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-end sm:px-5">
                    <a
                        x-bind:href="pdfPreviewUrl"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex h-10 items-center justify-center rounded-md border border-emerald-200 px-4 text-sm font-semibold text-emerald-700 transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 dark:border-emerald-500/45 dark:text-emerald-200 dark:hover:bg-emerald-950/35 dark:focus:ring-offset-slate-900"
                    >
                        Open / Print
                    </a>
                    <a
                        x-bind:href="pdfDownloadUrl"
                        class="inline-flex h-10 items-center justify-center rounded-md border border-violet-200 px-4 text-sm font-semibold text-violet-700 transition hover:bg-violet-50 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:ring-offset-2 dark:border-violet-500/45 dark:text-violet-200 dark:hover:bg-violet-950/35 dark:focus:ring-offset-slate-900"
                    >
                        Download PDF
                    </a>
                </div>
            </div>
            </section>
        </template>
    </div>
</x-app-layout>
