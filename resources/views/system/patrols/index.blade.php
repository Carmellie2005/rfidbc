<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-blue-950">{{ $isSupervisor ? __('Patrol Logs') : __('My Patrol Logs') }}</h2>
                <p class="mt-1 text-sm text-blue-600">RFID scans, area selfie proofs, checklist records, and incident reports</p>
            </div>
            @unless ($isSupervisor)
                <a href="{{ route('patrol.scan') }}" class="inline-flex w-full items-center justify-center rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 sm:w-auto">
                    New Scan
                </a>
            @endunless
        </div>
    </x-slot>

    @php
        $currentGuardProfile = auth()->user()?->guardProfile;
    @endphp

    <div class="py-5 sm:py-8" x-data="{
        detailsOpen: false,
        selectedPatrolId: '',
        proofPhotoOpen: false,
        proofPhotoSrc: '',
        proofPhotoTitle: '',
        pdfPreviewOpen: false,
        pdfPreviewUrl: '',
        pdfDownloadUrl: '',
        pdfPreviewTitle: 'Patrol PDF Preview',
        openPatrolDetails(id) {
            this.selectedPatrolId = String(id || '');
            this.detailsOpen = Boolean(this.selectedPatrolId);
        },
        closePatrolDetails() {
            this.detailsOpen = false;
            this.selectedPatrolId = '';
        },
        openProofPhoto(src, title) {
            this.proofPhotoSrc = src;
            this.proofPhotoTitle = title || 'Checklist proof photo';
            this.proofPhotoOpen = true;
        },
        closeProofPhoto() {
            this.proofPhotoOpen = false;
            this.proofPhotoSrc = '';
            this.proofPhotoTitle = '';
        },
        openPatrolPdfPreview(previewUrl, downloadUrl, title) {
            this.pdfPreviewUrl = previewUrl;
            this.pdfDownloadUrl = downloadUrl;
            this.pdfPreviewTitle = title || 'Patrol PDF Preview';
            this.pdfPreviewOpen = true;
            document.body.classList.add('overflow-y-hidden');
            this.$nextTick(() => this.$refs.patrolPdfCloseButton?.focus());
        },
        closePatrolPdfPreview() {
            this.pdfPreviewOpen = false;
            this.pdfPreviewUrl = '';
            this.pdfDownloadUrl = '';
            document.body.classList.remove('overflow-y-hidden');
        },
    }" x-on:keydown.escape.window="if (pdfPreviewOpen) { closePatrolPdfPreview() } else if (proofPhotoOpen) { closeProofPhoto() } else if (detailsOpen) { closePatrolDetails() }">
        <div class="mx-auto max-w-[96rem] space-y-5 px-4 sm:px-6 lg:px-8">
            <form method="GET" action="{{ route('patrol-logs.index') }}" class="grid gap-3 rounded-md border border-blue-100 bg-white p-3 shadow-sm {{ $isSupervisor ? 'md:grid-cols-2 xl:grid-cols-[minmax(150px,0.8fr)_minmax(170px,1fr)_minmax(150px,0.8fr)_minmax(140px,0.75fr)_auto]' : 'md:grid-cols-2 xl:grid-cols-[minmax(150px,0.8fr)_minmax(150px,0.8fr)_minmax(140px,0.75fr)_auto]' }}">
                <div>
                    <label for="status" class="block text-xs font-semibold uppercase text-blue-800">Status</label>
                    <select id="status" name="status" class="mt-1 block h-9 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">All</option>
                        @foreach (['valid' => 'Valid', 'suspicious' => 'Suspicious', 'invalid' => 'Invalid', 'pending_checklist' => 'Pending Checklist', 'profile_incomplete' => 'Profile Incomplete', 'expired' => 'Replaced Scan'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($isSupervisor)
                    <div>
                        <label for="guard_id" class="block text-xs font-semibold uppercase text-blue-800">Guard</label>
                        <select id="guard_id" name="guard_id" class="mt-1 block h-9 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <option value="">All</option>
                            @foreach ($guards as $guard)
                                <option value="{{ $guard->id }}" @selected((string) request('guard_id') === (string) $guard->id)>{{ $guard->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label for="checkpoint_id" class="block text-xs font-semibold uppercase text-blue-800">Checkpoint</label>
                    <select id="checkpoint_id" name="checkpoint_id" class="mt-1 block h-9 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">All</option>
                        @foreach ($checkpoints as $checkpoint)
                            <option value="{{ $checkpoint->id }}" @selected((string) request('checkpoint_id') === (string) $checkpoint->id)>{{ $checkpoint->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="date" class="block text-xs font-semibold uppercase text-blue-800">Date Filter</label>
                    <input id="date" name="date" type="date" value="{{ request('date') }}" class="mt-1 block h-9 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                </div>
                <div class="flex flex-wrap items-end gap-2 {{ $isSupervisor ? 'md:col-span-2 xl:col-span-1' : 'md:col-span-2 xl:col-span-1' }} xl:self-end xl:justify-end">
                    <button class="h-9 rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50" type="submit">Filter</button>
                    <a href="{{ route('patrol-logs.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-blue-200 px-3 text-xs font-semibold text-blue-700 hover:bg-blue-50">Clear</a>
                </div>
            </form>

            <details class="rounded-md border border-blue-100 bg-white shadow-sm">
                <summary class="cursor-pointer list-none px-4 py-3 text-sm font-semibold text-blue-950">
                    Monthly Records
                </summary>
                <div class="border-t border-blue-100 px-4 py-4">
                    <form method="GET" action="{{ route('patrol-logs.export') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="min-w-0 flex-1">
                            <label for="patrol_export_month" class="block text-xs font-semibold uppercase text-blue-800">Month</label>
                            <input id="patrol_export_month" name="month" type="month" value="{{ $exportMonth }}" required class="mt-1 block h-10 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <button name="format" value="csv" type="submit" class="inline-flex h-10 items-center justify-center rounded-md border border-blue-200 px-4 text-sm font-semibold text-blue-700 hover:bg-blue-50">Download CSV</button>
                        <button name="format" value="xlsx" type="submit" class="inline-flex h-10 items-center justify-center rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">Download Excel</button>
                    </form>
                    <p class="mt-2 text-xs text-slate-500">Exports the selected month’s patrol records without exposing raw RFID UIDs.</p>
                </div>
            </details>

            <div class="space-y-5">

            <div class="flex flex-col gap-3 rounded-md border border-blue-100 bg-white px-4 py-3 text-sm text-slate-600 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <p class="whitespace-nowrap">
                    @if ($logs->total())
                        <span class="font-semibold text-blue-950">Showing {{ $logs->firstItem() }} to {{ $logs->lastItem() }} of {{ $logs->total() }} {{ $isSupervisor ? 'patrol logs' : 'my patrol logs' }}</span>
                    @else
                        No patrol logs to display
                    @endif
                </p>

                @if ($logs->hasPages())
                    <div class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 sm:flex sm:items-center">
                        @if ($logs->onFirstPage())
                            <span aria-label="Previous page" title="Previous page" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-slate-200 text-sm font-semibold text-slate-400">&lt;</span>
                        @else
                            <a href="{{ $logs->previousPageUrl() }}" aria-label="Previous page" title="Previous page" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-blue-200 text-sm font-semibold text-blue-700 hover:bg-blue-50">&lt;</a>
                        @endif

                        <span class="min-w-0 truncate text-center text-xs font-semibold text-slate-500">
                            <span class="sm:hidden">Page {{ $logs->currentPage() }} of {{ $logs->lastPage() }}</span>
                            <span class="hidden sm:inline">Page {{ $logs->currentPage() }} of {{ $logs->lastPage() }}</span>
                        </span>

                        @if ($logs->hasMorePages())
                            <a href="{{ $logs->nextPageUrl() }}" aria-label="Next page" title="Next page" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-blue-200 text-sm font-semibold text-blue-700 hover:bg-blue-50">&gt;</a>
                        @else
                            <span aria-label="Next page" title="Next page" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-slate-200 text-sm font-semibold text-slate-400">&gt;</span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="grid gap-3 lg:hidden">
                @forelse ($logs as $log)
                    @php
                        $scanTime = $log->scanned_at?->timezone(config('app.timezone'));
                        $hasChecklist = $log->checklistResponse !== null;
                        $patrolPdfVersion = now()->timestamp;
                        $patrolPdfDownloadUrl = route('patrol-logs.pdf', ['patrolLog' => $log, 'download' => 1, 'v' => $patrolPdfVersion]);
                        $patrolPdfPreviewUrl = route('patrol-logs.pdf', ['patrolLog' => $log, 'preview' => 1, 'v' => $patrolPdfVersion]);
                    @endphp
                    <article class="system-card-transition min-w-0 rounded-md border border-blue-100 bg-white p-3 shadow-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-[0.65rem] font-semibold uppercase text-blue-800 sm:text-xs">{{ $scanTime?->format('M d, Y') ?? 'No date' }}</p>
                                <p class="mt-1 text-sm font-semibold text-blue-950">{{ $scanTime?->format('h:i A') ?? 'No time' }}</p>
                            </div>
                            <span class="max-w-[7rem] shrink-0 truncate whitespace-nowrap rounded-md px-2 py-1 text-[0.65rem] font-semibold ring-1 sm:px-2.5 sm:text-xs {{ \App\Support\StatusBadge::patrol($log->status) }}">
                                {{ $log->status === 'pending_face' ? 'Pending Selfie' : ($log->status === 'expired' ? 'Replaced Scan' : str($log->status)->replace('_', ' ')->title()) }}
                            </span>
                        </div>

                        <dl class="mt-3 grid gap-2 text-xs text-slate-600 sm:text-sm">
                            <div class="min-w-0">
                                <dt class="text-[0.65rem] font-semibold uppercase text-blue-800 sm:text-xs">Guard</dt>
                                <dd class="mt-1 truncate font-medium text-slate-900">{{ $log->securityGuard?->name ?? 'Unknown' }}</dd>
                                <dd class="truncate text-xs text-slate-500">{{ $log->securityGuard?->employee_no ?? 'No guard match' }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[0.65rem] font-semibold uppercase text-blue-800 sm:text-xs">Checkpoint</dt>
                                <dd class="mt-1 truncate font-medium text-slate-900">{{ $log->checkpoint?->name ?? 'Unknown' }}</dd>
                                <dd class="truncate font-mono text-xs text-slate-500">{{ $log->checkpoint_code }}</dd>
                            </div>
                        </dl>

                        <div class="mt-3 grid gap-2 rounded-md bg-slate-50 p-3 text-xs text-slate-600 sm:grid-cols-2 sm:text-sm">
                            <div class="min-w-0">
                                <p class="text-[0.65rem] font-bold uppercase tracking-wide text-blue-800 sm:text-xs">Checklist</p>
                                <p class="mt-1 font-semibold text-slate-800">{{ $log->checklistSummary() }}</p>
                                @if ($log->checklistPhotoCount() > 0)
                                    <p class="mt-1 text-xs text-slate-500">{{ $log->checklistPhotoCount() }} proof {{ str('photo')->plural($log->checklistPhotoCount()) }}</p>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <p class="text-[0.65rem] font-bold uppercase tracking-wide text-blue-800 sm:text-xs">Incident</p>
                                @if ($log->incidentReport)
                                    <p class="mt-1 truncate font-semibold text-slate-800">{{ $log->incidentReport->category }}</p>
                                    <p class="text-xs text-slate-500">{{ str($log->incidentReport->status)->replace('_', ' ')->title() }}</p>
                                    @if (! $isSupervisor && $log->incidentReport->canBeEditedByGuard($currentGuardProfile))
                                        <a href="{{ route('guard.incidents.edit', $log->incidentReport) }}" class="mt-2 inline-flex h-8 items-center justify-center rounded-md border border-amber-200 bg-white px-3 text-xs font-bold text-amber-800 transition hover:bg-amber-100">
                                            Edit Incident
                                        </a>
                                    @endif
                                @else
                                    <p class="mt-1 font-semibold text-slate-500">None</p>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap justify-end gap-2">
                            @if ($hasChecklist)
                                @if ($isSupervisor)
                                    <button type="button" data-skip-global-loader="true" x-on:click="openPatrolPdfPreview(@js($patrolPdfPreviewUrl), @js($patrolPdfDownloadUrl), @js('Patrol Log - '.($log->checkpoint?->name ?? $log->checkpoint_code ?? 'Patrol')))" class="inline-flex h-10 items-center justify-center rounded-md border border-emerald-200 bg-white px-3 text-xs font-bold text-emerald-700 shadow-sm transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 dark:border-emerald-500/45 dark:bg-slate-950/60 dark:text-emerald-200 dark:hover:bg-emerald-950/40 dark:focus:ring-offset-slate-900">
                                        Print PDF
                                    </button>
                                @endif
                                <a href="{{ $patrolPdfDownloadUrl }}" class="inline-flex h-10 items-center justify-center rounded-md border border-violet-200 bg-white px-3 text-xs font-bold text-violet-700 shadow-sm transition hover:bg-violet-50 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:ring-offset-2 dark:border-violet-500/45 dark:bg-slate-950/60 dark:text-violet-200 dark:hover:bg-violet-950/40 dark:focus:ring-offset-slate-900">
                                    Download PDF
                                </a>
                            @else
                                <span class="inline-flex h-10 items-center justify-center rounded-md border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-500">
                                    @if ($log->status === 'expired')
                                        PDF not available — scan was replaced
                                    @else
                                        PDF available after checklist submission
                                    @endif
                                </span>
                            @endif
                            <button type="button" class="inline-flex h-10 items-center justify-center gap-2 rounded-md border border-blue-200 bg-white px-3 text-xs font-bold text-blue-700 shadow-sm transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-blue-500/35 dark:bg-slate-950/60 dark:text-blue-200 dark:hover:bg-blue-950/40 dark:focus:ring-offset-slate-900" @click="openPatrolDetails(@js((string) $log->id))" aria-label="View patrol details for {{ $log->securityGuard?->name ?? 'this patrol log' }}">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" />
                                </svg>
                                View details
                            </button>
                        </div>
                    </article>
                @empty
                    <div class="rounded-md border border-blue-100 bg-white px-5 py-8 text-center text-slate-500 shadow-sm">No patrol logs found.</div>
                @endforelse
            </div>

            <div class="hidden overflow-hidden rounded-md border border-blue-100 bg-white shadow-sm lg:block">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[76rem] divide-y divide-blue-100 text-sm">
                        <thead class="bg-blue-50/70 text-left text-xs font-extrabold uppercase text-blue-800">
                            <tr>
                                <th class="px-5 py-3">Time</th>
                                <th class="px-5 py-3">Guard</th>
                                <th class="px-5 py-3">Checkpoint</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Checklist</th>
                                <th class="px-5 py-3">Incident</th>
                                <th class="px-5 py-3 text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-50">
                            @forelse ($logs as $log)
                                @php
                                    $scanTime = $log->scanned_at?->timezone(config('app.timezone'));
                                    $hasChecklist = $log->checklistResponse !== null;
                                    $patrolPdfVersion = now()->timestamp;
                                    $patrolPdfDownloadUrl = route('patrol-logs.pdf', ['patrolLog' => $log, 'download' => 1, 'v' => $patrolPdfVersion]);
                                    $patrolPdfPreviewUrl = route('patrol-logs.pdf', ['patrolLog' => $log, 'preview' => 1, 'v' => $patrolPdfVersion]);
                                @endphp
                                <tr class="align-top">
                                    <td class="px-5 py-4 whitespace-nowrap text-slate-600">
                                        <div>{{ $scanTime?->format('M d, Y') ?? 'No date' }}</div>
                                        <div class="text-xs">{{ $scanTime?->format('h:i A') ?? 'No time' }}</div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="font-medium text-slate-900">{{ $log->securityGuard?->name ?? 'Unknown' }}</div>
                                        <div class="text-xs text-slate-500">{{ $log->securityGuard?->employee_no ?? 'No guard match' }}</div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="font-medium text-slate-900">{{ $log->checkpoint?->name ?? 'Unknown' }}</div>
                                        <div class="text-xs font-mono text-slate-500">{{ $log->checkpoint_code }}</div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::patrol($log->status) }}">
                                            {{ $log->status === 'pending_face' ? 'Pending Selfie' : ($log->status === 'expired' ? 'Replaced Scan' : str($log->status)->replace('_', ' ')->title()) }}
                                        </span>
                                        @if ($log->notes)
                                            <div class="mt-2 max-w-xs text-xs text-slate-500">{{ $log->notes }}</div>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">
                                        <div class="font-semibold text-slate-800">{{ $log->checklistSummary() }}</div>
                                        @if ($log->checklistPhotoCount() > 0)
                                            <div class="mt-1 text-xs text-slate-500">{{ $log->checklistPhotoCount() }} proof {{ str('photo')->plural($log->checklistPhotoCount()) }}</div>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">
                                        @if ($log->incidentReport)
                                            <span class="font-medium text-slate-900">{{ $log->incidentReport->category }}</span>
                                            <div class="text-xs">{{ str($log->incidentReport->status)->replace('_', ' ')->title() }}</div>
                                            @if (! $isSupervisor && $log->incidentReport->canBeEditedByGuard($currentGuardProfile))
                                                <a href="{{ route('guard.incidents.edit', $log->incidentReport) }}" class="mt-2 inline-flex h-8 items-center justify-center rounded-md border border-amber-200 bg-white px-3 text-xs font-bold text-amber-800 transition hover:bg-amber-100">
                                                    Edit
                                                </a>
                                            @endif
                                        @else
                                            <span class="text-xs text-slate-500">None</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap justify-center gap-2">
                                            <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-blue-200 bg-white text-blue-700 shadow-sm transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-blue-500/35 dark:bg-slate-950/60 dark:text-blue-200 dark:hover:bg-blue-950/40 dark:focus:ring-offset-slate-900" @click="openPatrolDetails(@js((string) $log->id))" aria-label="View patrol details for {{ $log->securityGuard?->name ?? 'this patrol log' }}" title="View patrol details">
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                    <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                    <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" />
                                                </svg>
                                            </button>
                                            @if ($hasChecklist)
                                                @if ($isSupervisor)
                                                    <button type="button" data-skip-global-loader="true" x-on:click="openPatrolPdfPreview(@js($patrolPdfPreviewUrl), @js($patrolPdfDownloadUrl), @js('Patrol Log - '.($log->checkpoint?->name ?? $log->checkpoint_code ?? 'Patrol')))" class="inline-flex h-9 items-center justify-center rounded-md border border-emerald-200 bg-white px-3 text-xs font-bold text-emerald-700 shadow-sm transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 dark:border-emerald-500/45 dark:bg-slate-950/60 dark:text-emerald-200 dark:hover:bg-emerald-950/40 dark:focus:ring-offset-slate-900">
                                                        Print PDF
                                                    </button>
                                                @endif
                                                <a href="{{ $patrolPdfDownloadUrl }}" class="inline-flex h-9 items-center justify-center rounded-md border border-violet-200 bg-white px-3 text-xs font-bold text-violet-700 shadow-sm transition hover:bg-violet-50 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:ring-offset-2 dark:border-violet-500/45 dark:bg-slate-950/60 dark:text-violet-200 dark:hover:bg-violet-950/40 dark:focus:ring-offset-slate-900">
                                                    Download PDF
                                                </a>
                                            @else
                                                <span class="inline-flex h-9 items-center justify-center rounded-md border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-500">
                                                    @if ($log->status === 'expired')
                                                        PDF not available — scan was replaced
                                                    @else
                                                        PDF available after checklist submission
                                                    @endif
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-8 text-center text-slate-500">No patrol logs found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            </div>
        </div>

        <template x-teleport="body">
            <div x-show="detailsOpen" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/55 p-3 sm:p-6" x-on:click.self="closePatrolDetails()" role="dialog" aria-modal="true" aria-label="Patrol details">
            @foreach ($logs as $log)
                @php
                    $detailScanTime = $log->scanned_at?->timezone(config('app.timezone'));
                    $detailSelfieTime = $log->area_selfie_captured_at?->timezone(config('app.timezone'));
                    $detailChecklistItems = \App\Support\PatrolChecklist::statusSummaries($log->checklistResponse);
                    $detailProofPhotos = $log->checklistResponse?->proofPhotos ?? collect();
                    $detailAreaSelfieUrl = (filled($log->area_selfie_path) || filled($log->area_selfie_image_data))
                        ? route('patrol-logs.area-selfie.show', $log)
                        : null;
                    $detailPhotoCount = $detailProofPhotos->count() + ($detailAreaSelfieUrl ? 1 : 0);
                    $hasChecklist = $log->checklistResponse !== null;
                    $detailPdfVersion = now()->timestamp;
                    $detailPdfDownloadUrl = route('patrol-logs.pdf', ['patrolLog' => $log, 'download' => 1, 'v' => $detailPdfVersion]);
                    $detailPdfPreviewUrl = route('patrol-logs.pdf', ['patrolLog' => $log, 'preview' => 1, 'v' => $detailPdfVersion]);
                @endphp

                <section x-show="selectedPatrolId === @js((string) $log->id)" x-cloak class="flex max-h-[88dvh] w-full max-w-5xl flex-col overflow-hidden rounded-md border border-blue-100 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-950">
                    <div class="flex items-start justify-between gap-3 border-b border-blue-100 px-5 py-4 dark:border-slate-800">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-wide text-blue-700 dark:text-blue-300">Patrol Record</p>
                            <h3 class="mt-1 text-lg font-bold text-blue-950 dark:text-slate-50">Patrol Details</h3>
                            <p class="mt-1 truncate text-sm text-slate-500 dark:text-slate-400">{{ $log->securityGuard?->name ?? 'Unknown guard' }} - {{ $log->checkpoint?->name ?? 'Unknown checkpoint' }}</p>
                        </div>
                        <button type="button" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-blue-100 bg-white text-slate-700 transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-950" @click="closePatrolDetails()" aria-label="Close patrol details">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                            </svg>
                        </button>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                        <dl class="grid gap-3 rounded-md border border-blue-100 bg-blue-50/30 p-4 text-sm shadow-sm dark:border-slate-700 dark:bg-slate-900/80 dark:shadow-none sm:grid-cols-2 lg:grid-cols-4">
                            <div class="min-w-0 lg:border-r lg:border-blue-100 lg:pr-3 dark:lg:border-slate-700">
                                <dt class="font-bold text-slate-600 dark:text-slate-300">Guard</dt>
                                <dd class="mt-1 min-w-0">
                                    <p class="truncate font-semibold text-blue-950 dark:text-slate-50">{{ $log->securityGuard?->name ?? 'Unknown' }}</p>
                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $log->securityGuard?->employee_no ?? 'No guard match' }}</p>
                                </dd>
                            </div>
                            <div class="min-w-0 lg:border-r lg:border-blue-100 lg:pr-3 dark:lg:border-slate-700">
                                <dt class="font-bold text-slate-600 dark:text-slate-300">Checkpoint</dt>
                                <dd class="mt-1 min-w-0">
                                    <p class="truncate font-semibold text-blue-950 dark:text-slate-50">{{ $log->checkpoint?->name ?? 'Unknown' }}</p>
                                    <p class="truncate font-mono text-xs text-slate-500 dark:text-slate-400">{{ $log->checkpoint_code }}</p>
                                </dd>
                            </div>
                            <div class="min-w-0 lg:border-r lg:border-blue-100 lg:pr-3 dark:lg:border-slate-700">
                                <dt class="font-bold text-slate-600 dark:text-slate-300">Time</dt>
                                <dd class="mt-1 text-slate-700 dark:text-slate-100">{{ $detailScanTime?->format('M d, Y h:i A') ?? 'No scan time' }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="font-bold text-slate-600 dark:text-slate-300">Status</dt>
                                <dd class="mt-1">
                                    <span class="inline-flex whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-bold ring-1 {{ \App\Support\StatusBadge::patrol($log->status) }}">
                                        {{ $log->status === 'pending_face' ? 'Pending Selfie' : ($log->status === 'expired' ? 'Replaced Scan' : str($log->status)->replace('_', ' ')->title()) }}
                                    </span>
                                </dd>
                            </div>
                            <div class="min-w-0 sm:col-span-2 lg:col-span-4">
                                <dt class="font-bold text-slate-600 dark:text-slate-300">Area Selfie</dt>
                                <dd class="mt-1 text-slate-700 dark:text-slate-100">
                                    @if ($detailAreaSelfieUrl)
                                        Captured {{ $detailSelfieTime?->format('M d, Y h:i A') ?? 'with patrol record' }}
                                        @if ($log->area_selfie_latitude !== null && $log->area_selfie_longitude !== null)
                                            <span class="block font-mono text-xs text-slate-500 dark:text-slate-400">{{ number_format((float) $log->area_selfie_latitude, 6) }}, {{ number_format((float) $log->area_selfie_longitude, 6) }}</span>
                                        @endif
                                    @else
                                        Not captured
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1.25fr)_minmax(18rem,0.85fr)]">
                            <div class="rounded-md border border-blue-100 bg-white p-4">
                                <h4 class="text-base font-bold text-blue-950">Checklist</h4>
                                @if ($log->checklistResponse)
                                    <div class="mt-3 grid gap-2">
                                        @forelse ($detailChecklistItems as $item)
                                            <div class="flex items-start justify-between gap-3 rounded-md border border-blue-100 bg-white px-3 py-2">
                                                <p class="min-w-0 text-sm font-medium text-slate-700">{{ $item['label'] }}</p>
                                                <span class="shrink-0 whitespace-nowrap rounded-md px-2 py-1 text-xs font-bold ring-1 {{ \App\Support\PatrolChecklist::statusBadgeClasses($item['status']) }}">{{ $item['status_label'] }}</span>
                                            </div>
                                        @empty
                                            <p class="rounded-md border border-blue-100 bg-slate-50 px-3 py-2 text-sm text-slate-500">No checklist status recorded.</p>
                                        @endforelse
                                    </div>

                                @else
                                    <p class="mt-3 rounded-md border border-blue-100 bg-slate-50 px-3 py-2 text-sm text-slate-500">No checklist submitted yet.</p>
                                @endif

                                @if ($log->notes)
                                    <div class="mt-4 rounded-md border border-blue-100 bg-blue-50/60 p-3 text-sm text-blue-900">
                                        <p class="font-bold">Note</p>
                                        <p class="mt-1 text-blue-800">{{ $log->notes }}</p>
                                    </div>
                                @endif

                                <div class="mt-4 border-t border-blue-100 pt-4">
                                    <h4 class="text-base font-bold text-blue-950">Incident</h4>
                                    @if ($log->incidentReport)
                                        <div class="mt-3 rounded-md border border-amber-100 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-500/35 dark:bg-amber-950/25 dark:text-amber-100">
                                            <p class="font-bold text-amber-900 dark:text-amber-100">{{ $log->incidentReport->category }}</p>
                                            <p class="mt-1 text-amber-800 dark:text-amber-200">Status: {{ str($log->incidentReport->status)->replace('_', ' ')->title() }}</p>
                                            <div class="mt-3 flex flex-wrap gap-2">
                                                <a href="{{ route('incidents.pdf', $log->incidentReport) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-amber-200 bg-white px-3 text-xs font-bold text-amber-800 transition hover:bg-amber-100 dark:border-amber-500/45 dark:bg-slate-950 dark:text-amber-200 dark:hover:bg-amber-950/45">
                                                    Download Incident PDF
                                                </a>
                                                @if (! $isSupervisor && $log->incidentReport->canBeEditedByGuard($currentGuardProfile))
                                                    <a href="{{ route('guard.incidents.edit', $log->incidentReport) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-amber-700 px-3 text-xs font-bold text-white transition hover:bg-amber-800">
                                                        Edit Incident
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        <p class="mt-3 rounded-md border border-blue-100 bg-slate-50 px-3 py-2 text-sm text-slate-500">No incident report attached.</p>
                                    @endif
                                </div>
                            </div>

                            <div class="rounded-md border border-blue-100 bg-white p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <h4 class="text-base font-bold text-blue-950">Patrol Photos</h4>
                                    <span class="rounded-md bg-blue-50 px-2 py-1 text-xs font-bold text-blue-700 ring-1 ring-blue-100">{{ $detailPhotoCount }}</span>
                                </div>
                                @if ($detailAreaSelfieUrl || $detailProofPhotos->isNotEmpty())
                                    @if ($detailAreaSelfieUrl)
                                        <button type="button" class="group relative mt-3 aspect-[4/3] w-full overflow-hidden rounded-md border border-blue-100 bg-slate-100 shadow-sm transition hover:border-blue-300 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2" @click="openProofPhoto(@js($detailAreaSelfieUrl), 'Area selfie proof')" aria-label="Open area selfie proof photo">
                                            <img :src="selectedPatrolId === @js((string) $log->id) ? @js($detailAreaSelfieUrl) : ''" alt="Area selfie proof photo" class="h-full w-full object-cover transition group-hover:scale-105" loading="lazy">
                                            <span class="absolute bottom-2 left-2 max-w-[calc(100%-1rem)] truncate rounded-md bg-slate-950/75 px-2 py-1 text-xs font-semibold text-white">Area selfie</span>
                                        </button>
                                        <div class="mt-1">
                                            @if ($detailSelfieTime)
                                                <p class="text-xs text-slate-600 dark:text-slate-300">{{ $detailSelfieTime->format('M d, Y h:i A') }}</p>
                                            @endif
                                            <x-photo-location :latitude="$log->area_selfie_latitude" :longitude="$log->area_selfie_longitude" />
                                        </div>
                                    @endif

                                    @if ($detailProofPhotos->isNotEmpty())
                                        <div class="mt-2 grid grid-cols-3 gap-2">
                                            @foreach ($detailProofPhotos as $photo)
                                                @php
                                                    $photoUrl = route('patrol-logs.proof-photos.show', [$log, $photo]);
                                                @endphp
                                                <button type="button" class="group relative aspect-square overflow-hidden rounded-md border border-blue-100 bg-slate-100 shadow-sm transition hover:border-blue-300 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2" @click="openProofPhoto(@js($photoUrl), @js($photo->item_label))" aria-label="Open {{ $photo->item_label }} proof photo">
                                                    <img :src="selectedPatrolId === @js((string) $log->id) ? @js($photoUrl) : ''" alt="{{ $photo->item_label }} proof thumbnail" class="h-full w-full object-cover transition group-hover:scale-105" loading="lazy">
                                                    <span class="absolute inset-x-1 bottom-1 truncate rounded bg-slate-950/70 px-1.5 py-0.5 text-[0.65rem] font-semibold text-white">{{ $photo->item_label }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                @else
                                    <div class="mt-3 flex aspect-[4/3] items-center justify-center rounded-md border border-dashed border-blue-200 bg-slate-50 px-4 text-center text-sm text-slate-500">
                                        No patrol photos uploaded.
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2 border-t border-blue-100 bg-white px-5 py-3 sm:flex-row sm:justify-end">
                        @if ($hasChecklist)
                            @if ($isSupervisor)
                            <button type="button" data-skip-global-loader="true" x-on:click="openPatrolPdfPreview(@js($detailPdfPreviewUrl), @js($detailPdfDownloadUrl), @js('Patrol Log - '.($log->checkpoint?->name ?? $log->checkpoint_code ?? 'Patrol')))" class="inline-flex h-10 items-center justify-center rounded-md border border-emerald-200 bg-white px-4 text-sm font-bold text-emerald-700 shadow-sm transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 dark:border-emerald-500/45 dark:bg-slate-950/60 dark:text-emerald-200 dark:hover:bg-emerald-950/40 dark:focus:ring-offset-slate-900">
                                Print PDF
                            </button>
                            @endif
                        <a href="{{ $detailPdfDownloadUrl }}" class="inline-flex h-10 items-center justify-center rounded-md border border-violet-200 bg-white px-4 text-sm font-bold text-violet-700 shadow-sm transition hover:bg-violet-50 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:ring-offset-2 dark:border-violet-500/45 dark:bg-slate-950/60 dark:text-violet-200 dark:hover:bg-violet-950/40 dark:focus:ring-offset-slate-900">
                            Download PDF
                        </a>
                        @else
                            <span class="inline-flex h-10 items-center justify-center rounded-md border border-slate-200 bg-slate-50 px-4 text-sm font-semibold text-slate-500">
                                @if ($log->status === 'expired')
                                    PDF not available — scan was replaced
                                @else
                                    PDF available after checklist submission
                                @endif
                            </span>
                        @endif
                        <button type="button" class="inline-flex h-10 items-center justify-center rounded-md border border-blue-200 bg-white px-4 text-sm font-bold text-blue-700 shadow-sm transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-blue-500/35 dark:bg-slate-950/60 dark:text-blue-200 dark:hover:bg-blue-950/40 dark:focus:ring-offset-slate-900" @click="closePatrolDetails()">
                            Close
                        </button>
                    </div>
                </section>
            @endforeach
            </div>
        </template>

        <template x-teleport="body">
            <div x-show="proofPhotoOpen" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[95] flex items-center justify-center bg-slate-950/70 p-3 sm:p-6" x-on:click.self="closeProofPhoto()" x-on:keydown.escape.window="proofPhotoOpen && closeProofPhoto()">
                <section class="w-full max-w-2xl overflow-hidden rounded-md bg-white shadow-2xl">
                    <div class="flex items-center justify-between gap-3 border-b border-blue-100 px-4 py-3">
                        <p class="min-w-0 truncate text-sm font-semibold text-blue-950" x-text="proofPhotoTitle"></p>
                        <button type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-blue-100 bg-white text-slate-700 hover:bg-blue-50" @click="closeProofPhoto()" aria-label="Close proof photo preview">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                            </svg>
                        </button>
                    </div>
                    <div class="bg-slate-950 p-2 sm:p-3">
                        <img x-show="proofPhotoSrc" :src="proofPhotoSrc" alt="Checklist proof photo" class="max-h-[78dvh] w-full rounded object-contain">
                    </div>
                </section>
            </div>
        </template>

        <template x-teleport="body">
            <div
                x-show="pdfPreviewOpen"
                x-cloak
                x-transition.opacity.duration.150ms
                class="fixed inset-0 z-[100] bg-slate-950/60"
                x-on:click="closePatrolPdfPreview()"
                aria-hidden="true"
            ></div>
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
                x-transition:leave-end="opacity-0 translate-y-3 scale-[0.98]"
                class="fixed inset-0 z-[105] flex items-center justify-center p-3 sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-labelledby="patrol-pdf-preview-title"
            >
                <div class="flex h-[min(92dvh,56rem)] w-full max-w-5xl flex-col overflow-hidden rounded-md border border-blue-100 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900" x-on:click.stop>
                    <div class="flex shrink-0 items-start justify-between gap-3 border-b border-blue-100 px-4 py-3 dark:border-slate-800 sm:px-5">
                        <div class="min-w-0">
                            <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">PDF Preview</p>
                            <h3 id="patrol-pdf-preview-title" class="mt-1 truncate text-base font-semibold text-blue-950 dark:text-blue-100" x-text="pdfPreviewTitle"></h3>
                        </div>
                        <button
                            type="button"
                            x-ref="patrolPdfCloseButton"
                            x-on:click="closePatrolPdfPreview()"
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
                            title="Patrol log PDF preview"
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
