<x-app-layout>
    @php
        $incidentDefault = (bool) old('has_incident');
        $checkpointChecklistItems = \App\Support\PatrolChecklist::items();
        $incidentCategories = \App\Support\PatrolChecklist::incidentCategories();
        $incidentPriorityOptions = \App\Support\PatrolChecklist::incidentPriorityOptions();
        $incidentDefaultPriorities = \App\Support\PatrolChecklist::incidentDefaultPriorities();
        $selectedIncidentCategory = old('incident_category', $incidentCategories[0] ?? null);
        $selectedIncidentPriority = old('incident_priority', \App\Support\PatrolChecklist::defaultIncidentPriority($selectedIncidentCategory));
        $guardName = $guardProfile?->name ?? Auth::user()->name;
        $guardEmployeeNo = $guardProfile?->employee_no ?? 'Account only';
        $oldAreaSelfieCapture = old('area_selfie_capture', '');
        $pendingSelfieCaptured = filled($oldAreaSelfieCapture)
            || ($pendingPatrol && (filled($pendingPatrol->area_selfie_path) || filled($pendingPatrol->area_selfie_image_data)));
        $incidentFormHasErrors = $errors->has('incident_category')
            || $errors->has('incident_priority')
            || $errors->has('incident_description')
            || $errors->has('incident_image')
            || $errors->has('incident_camera_images')
            || $errors->has('incident_camera_images.*');
        $openIncident = $incidentDefault && old('patrol_log_id') && $incidentFormHasErrors;
        $openChecklist = ((($errors->any() && old('patrol_log_id') && $pendingSelfieCaptured) || $pendingSelfieCaptured) && ! $openIncident);
        $mustChangePassword = (bool) ($mustChangePassword ?? false);
        $showGuardTutorial = Auth::user()?->role === 'guard'
            && ! $mustChangePassword
            && blank(Auth::user()?->guard_tutorial_completed_at);
        $pendingScan = $pendingPatrol ? [
            'id' => $pendingPatrol->id,
            'checkpoint_code' => $pendingPatrol->checkpoint_code,
            'status' => $pendingPatrol->status,
            'area_selfie_captured' => $pendingSelfieCaptured,
            'area_selfie_captured_at' => $pendingPatrol->area_selfie_captured_at?->timezone('Asia/Manila')->format('M d, Y h:i A'),
            'area_selfie_latitude' => $pendingPatrol->area_selfie_latitude,
            'area_selfie_longitude' => $pendingPatrol->area_selfie_longitude,
            'area_selfie_accuracy' => $pendingPatrol->area_selfie_accuracy,
            'scanned_at' => $pendingPatrol->scanned_at?->timezone('Asia/Manila')->format('M d, Y h:i A'),
            'guard' => [
                'name' => $pendingPatrol->securityGuard?->name,
                'employee_no' => $pendingPatrol->securityGuard?->employee_no,
            ],
            'checkpoint' => [
                'name' => $pendingPatrol->checkpoint?->name ?? $pendingPatrol->checkpoint_code,
                'code' => $pendingPatrol->checkpoint?->code ?? $pendingPatrol->checkpoint_code,
                'location' => $pendingPatrol->checkpoint?->location,
                'device_uid' => $pendingPatrol->checkpoint?->device_uid,
            ],
        ] : null;
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-blue-950 dark:text-white">
                    Welcome, {{ $guardName }}
                </h2>
                <p class="mt-1 text-sm text-blue-600 dark:text-slate-200">Ready for checkpoint scanning and patrol documentation</p>
            </div>
        </div>
    </x-slot>

    <div class="py-5 sm:py-8">
        <div class="mx-auto max-w-6xl space-y-5 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="flex items-center gap-3 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            @if (session('warning'))
                <div class="flex items-center gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 9v4m0 4h.01M10.3 4.3 2.8 17.2A2 2 0 0 0 4.5 20h15a2 2 0 0 0 1.7-2.8L13.7 4.3a2 2 0 0 0-3.4 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    <span>{{ session('warning') }}</span>
                </div>
            @endif

            @if (! $guardProfile)
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                    This account is not linked to a guard profile. Ask the supervisor to link this user to a guard record.
                </div>
            @endif

            @if ($guardProfile && $mustChangePassword)
                <section class="rounded-md border border-amber-200 bg-white p-4 shadow-sm dark:border-amber-400/35 dark:bg-slate-900 sm:p-5">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="max-w-2xl">
                            <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-200">Password Required</p>
                            <h3 class="mt-1 text-xl font-semibold text-blue-950 dark:text-white">Change your temporary password before scanning</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
                                Your supervisor assigned this login. Create your own password first, then return here to scan your RFID card and continue patrol.
                            </p>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 sm:w-auto">
                            Open Profile Settings
                        </a>
                    </div>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-md border border-amber-100 bg-amber-50/70 p-3 dark:border-amber-400/25 dark:bg-amber-950/35">
                            <p class="text-xs font-semibold uppercase text-amber-700 dark:text-amber-200">Length</p>
                            <p class="mt-1 text-sm font-medium text-slate-700 dark:text-slate-200">Use at least 8 characters.</p>
                        </div>
                        <div class="rounded-md border border-amber-100 bg-amber-50/70 p-3 dark:border-amber-400/25 dark:bg-amber-950/35">
                            <p class="text-xs font-semibold uppercase text-amber-700 dark:text-amber-200">Mix</p>
                            <p class="mt-1 text-sm font-medium text-slate-700 dark:text-slate-200">Add letters, numbers, or symbols.</p>
                        </div>
                        <div class="rounded-md border border-amber-100 bg-amber-50/70 p-3 dark:border-amber-400/25 dark:bg-amber-950/35">
                            <p class="text-xs font-semibold uppercase text-amber-700 dark:text-amber-200">Avoid</p>
                            <p class="mt-1 text-sm font-medium text-slate-700 dark:text-slate-200">Do not use your name, birthday, or employee number.</p>
                        </div>
                        <div class="rounded-md border border-amber-100 bg-amber-50/70 p-3 dark:border-amber-400/25 dark:bg-amber-950/35">
                            <p class="text-xs font-semibold uppercase text-amber-700 dark:text-amber-200">Privacy</p>
                            <p class="mt-1 text-sm font-medium text-slate-700 dark:text-slate-200">Keep it private after changing it.</p>
                        </div>
                    </div>
                </section>
            @elseif ($guardProfile)
                <div
                    x-data="guardTutorial({
                        autoOpen: @js($showGuardTutorial),
                        completeUrl: @js(route('guard.tutorial.complete', [], false)),
                    })"
                    x-init="boot()"
                >
                    <div
                        x-show="open"
                        x-cloak
                        x-transition.opacity.duration.200ms
                        class="sos-clearance fixed inset-0 z-[100] flex items-stretch justify-center overflow-hidden bg-slate-950/65 p-0 backdrop-blur-sm sm:items-center sm:p-4"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="guard-tutorial-title"
                    >
                        <section
                            x-show="open"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="opacity-0 translate-y-3 scale-[0.98]"
                            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                            class="flex h-[100svh] max-h-[100dvh] w-full flex-col overflow-hidden bg-white shadow-2xl dark:bg-slate-900 sm:h-auto sm:max-h-[92vh] sm:max-w-xl sm:rounded-lg"
                        >
                            <div class="border-b border-blue-100 px-4 py-4 dark:border-slate-800 sm:px-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">Guard Tutorial</p>
                                        <h3 id="guard-tutorial-title" class="mt-1 text-lg font-bold text-blue-950 dark:text-white" x-text="currentStepData().title"></h3>
                                    </div>
                                    <span class="rounded-md bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700 ring-1 ring-blue-100 dark:bg-blue-950/50 dark:text-blue-100 dark:ring-blue-400/30">
                                        <span x-text="currentStep + 1"></span>/<span x-text="steps.length"></span>
                                    </span>
                                </div>

                                <div class="mt-4 h-2 overflow-hidden rounded-full bg-blue-100 dark:bg-slate-800">
                                    <div class="h-full rounded-full bg-blue-700 transition-all duration-300" :style="`width: ${progressWidth()}%`"></div>
                                </div>
                            </div>

                            <div class="mobile-scroll-area flex-1 overflow-y-auto px-4 py-5 text-center sm:px-6 sm:py-6">
                                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-blue-50 text-blue-700 ring-1 ring-blue-100 dark:bg-blue-950/45 dark:text-blue-200 dark:ring-blue-400/30">
                                    <span class="text-2xl font-bold" x-text="currentStep + 1"></span>
                                </div>

                                <div x-transition.opacity.duration.200ms :key="currentStep" class="mx-auto mt-5 max-w-md">
                                    <p class="text-xl font-bold text-blue-950 dark:text-white" x-text="currentStepData().heading"></p>
                                    <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300" x-text="currentStepData().body"></p>
                                </div>

                                <div class="mx-auto mt-6 grid max-w-md grid-cols-6 gap-1.5">
                                    <template x-for="(step, index) in steps" :key="step.title">
                                        <span
                                            class="h-2 rounded-full transition"
                                            :class="index <= currentStep ? 'bg-blue-700' : 'bg-blue-100 dark:bg-slate-700'"
                                        ></span>
                                    </template>
                                </div>

                                <p x-show="error" x-cloak class="mx-auto mt-5 max-w-md rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700 dark:border-red-400/30 dark:bg-red-950/40 dark:text-red-100" x-text="error"></p>
                            </div>

                            <div class="flex shrink-0 flex-col gap-2 border-t border-blue-100 px-4 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <button
                                    type="button"
                                    class="inline-flex h-11 items-center justify-center rounded-md border border-blue-200 bg-white px-4 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-blue-200 dark:hover:bg-slate-800"
                                    @click="previous()"
                                    :disabled="currentStep === 0 || completing"
                                >
                                    Back
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex h-11 items-center justify-center rounded-md bg-blue-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-blue-300"
                                    @click="next()"
                                    :disabled="completing"
                                >
                                    <svg x-show="completing" x-cloak class="mr-2 h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                    </svg>
                                    <span x-text="isLastStep() ? (completing ? 'Saving...' : 'Done') : 'Next'"></span>
                                </button>
                            </div>
                        </section>
                    </div>
                </div>

            <form
                id="patrol-record-form"
                method="POST"
                action="{{ route('patrol.store') }}"
                enctype="multipart/form-data"
                data-skip-global-loader="true"
                class="space-y-5"
                x-data="patrolScan({
                    incident: @js((bool) $incidentDefault),
                    pendingScan: @js($pendingScan),
                    pendingScanUrl: @js(route('patrol.pending-scan', [], false)),
                    cancelScanUrl: @js(route('patrol.cancel', [], false)),
                    csrfRefreshUrl: @js(route('csrf.refresh', [], false)),
                    guardName: @js($guardName),
                    guardEmployeeNo: @js($guardEmployeeNo),
                    patrolLogId: @js(old('patrol_log_id', $pendingPatrol?->id)),
                    scanMessage: @js($pendingScan ? ($pendingSelfieCaptured ? 'Area selfie captured. Complete the checklist.' : 'RFID accepted. Take the required area selfie.') : 'Waiting for your ESP32 checkpoint scan.'),
                    openChecklist: @js((bool) $openChecklist),
                    openIncident: @js((bool) $openIncident),
                    areaSelfieCapture: @js($oldAreaSelfieCapture),
                    areaSelfieCapturedAt: @js(old('area_selfie_captured_at', '')),
                    areaSelfieLatitude: @js(old('area_selfie_latitude', '')),
                    areaSelfieLongitude: @js(old('area_selfie_longitude', '')),
                    areaSelfieAccuracy: @js(old('area_selfie_accuracy', '')),
                    incidentEvidenceUrl: @js(route('patrol.incident-evidence.index', [], false)),
                    incidentEvidenceStoreUrl: @js(route('patrol.incident-evidence.store', [], false)),
                    checklistItems: @js(collect($checkpointChecklistItems)->map(fn ($label, $field) => ['field' => $field, 'label' => $label])->values()),
                    incidentDefaultPriorities: @js($incidentDefaultPriorities),
                    incidentDefaultPriority: @js(\App\Support\PatrolChecklist::defaultIncidentPriority($selectedIncidentCategory)),
                })"
                x-init="boot()"
                x-on:submit="handleSubmit($event)"
                x-on:offline.window="online = false"
                x-on:online.window="resumePatrols()"
                x-on:focus.window="resumePatrols()"
                x-on:pageshow.window="resumePatrols()"
                x-on:beforeunload.window="stopCamera(); if (pollingTimer) clearInterval(pollingTimer)"
            >
                @csrf

                <input type="hidden" name="patrol_log_id" :value="patrolLogId">
                <input type="hidden" name="area_selfie_capture" :value="areaSelfieCapture">
                <input type="hidden" name="area_selfie_captured_at" :value="areaSelfieCapturedAt">
                <input type="hidden" name="area_selfie_latitude" :value="areaSelfieLatitude">
                <input type="hidden" name="area_selfie_longitude" :value="areaSelfieLongitude">
                <input type="hidden" name="area_selfie_accuracy" :value="areaSelfieAccuracy">
                <template x-for="evidenceId in selectedIncidentEvidenceIds" :key="`incident-evidence-${evidenceId}`">
                    <input type="hidden" name="incident_evidence_ids[]" :value="evidenceId">
                </template>

                <section x-cloak x-ref="syncStatus" aria-label="Patrol sync" class="scroll-mt-20 rounded-md border border-blue-100 bg-white p-3 shadow-sm sm:p-4">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm font-semibold">
                            <span class="inline-flex items-center gap-2" :class="online ? 'text-emerald-700' : 'text-amber-800'">
                                <span class="h-2 w-2 rounded-full" :class="online ? 'bg-emerald-500' : 'bg-amber-500'"></span>
                                <span x-text="online ? 'Online' : 'Offline'"></span>
                            </span>
                            <span class="text-slate-600" x-text="queuedIds.length + ' pending sync'"></span>
                        </div>
                        <button type="button" class="shrink-0 rounded-md border border-blue-200 px-3 py-2 text-xs font-bold text-blue-800 disabled:opacity-50"
                            :disabled="syncBusy || !online || !queuedIds.length" @click="syncPatrols(true)" x-text="syncBusy ? 'Syncing…' : 'Sync Now'"></button>
                    </div>
                    <div class="mt-1 space-y-1 text-xs leading-5 text-slate-600" role="status">
                        <p x-show="syncMessage" class="font-semibold" x-text="syncMessage"></p>
                        <p x-show="!offlineAvailable">Offline saving is unavailable in this browser. Stay connected to submit.</p>
                        <p x-show="offlineAvailable && pendingScan" x-text="receipt ? 'Ready for offline use. Submit before leaving this page.' : 'Stay connected while this scan is prepared.'"></p>
                        <p x-show="!online && !pendingScan">Reconnect to receive a new RFID scan.</p>
                        <p x-show="queuedIds.length">Keep this device’s site data until sync finishes. Reopen the app online if needed.</p>
                        <p x-show="saveError" class="font-semibold text-red-700" x-text="saveError"></p>
                    </div>
                </section>

                <section class="rounded-md border border-amber-100 bg-white p-3 shadow-sm sm:p-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-amber-700">Incident Evidence Storage</p>
                            <h3 class="mt-0.5 text-base font-semibold text-blue-950">Capture evidence at the actual incident location</h3>
                            <p x-show="online" class="mt-1 text-sm leading-5 text-slate-500">The photo is saved with its capture time and GPS, then can be attached later without scanning the RFID again.</p>
                            <p x-show="!online" x-cloak class="mt-1 text-sm text-amber-800">Evidence storage requires a connection. You can still take photos inside the incident report.</p>
                        </div>
                        <div class="shrink-0">
                            <button type="button" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-md bg-amber-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto" @click="$refs.incidentEvidenceCapture?.click()" :disabled="!online || incidentEvidenceBusy || submittingPatrol">
                                <svg x-show="! incidentEvidenceBusy" class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M4 8h3l1.5-2h7L17 8h3v11H4V8Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                    <path d="M12 16a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" />
                                </svg>
                                <svg x-show="incidentEvidenceBusy" x-cloak class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                </svg>
                                <span x-text="incidentEvidenceBusy ? 'Saving...' : 'Take & Save Evidence Photo'"></span>
                            </button>
                            <input x-ref="incidentEvidenceCapture" type="file" accept="image/*" capture="environment" class="sr-only" @change="saveIncidentEvidence($event)">
                        </div>
                    </div>
                    <p x-show="incidentEvidenceMessage" x-cloak class="mt-3 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800" x-text="incidentEvidenceMessage"></p>
                    <p x-show="incidentEvidenceError" x-cloak class="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700" x-text="incidentEvidenceError"></p>
                    <p x-show="incidentEvidence.length" x-cloak class="mt-3 text-xs font-semibold text-blue-700" x-text="`${incidentEvidence.length} saved evidence image${incidentEvidence.length === 1 ? '' : 's'} available to attach.`"></p>
                </section>

                <section class="rounded-md border border-blue-100 bg-white p-3 shadow-sm sm:p-4">
                    <div class="space-y-3">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-blue-700">Device Flow</p>
                                <h3 class="mt-0.5 text-base font-semibold text-blue-950">Checkpoint Scan Progress</h3>
                            </div>
                            <span class="inline-flex w-fit items-center gap-2 rounded-md px-2.5 py-1 text-[0.68rem] font-bold uppercase tracking-wide ring-1"
                                :class="areaSelfieComplete() ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : (pendingScan ? 'bg-blue-50 text-blue-700 ring-blue-200' : 'bg-slate-50 text-slate-600 ring-slate-200')"
                                x-text="areaSelfieComplete() ? 'Step 3 of 3' : (pendingScan ? 'Step 2 of 3' : 'Step 1 of 3')">
                            </span>
                        </div>

                        <div class="rounded-md border border-blue-100 bg-blue-50/60 px-3 py-3 sm:px-4">
                            <div class="grid grid-cols-[2rem_minmax(1.5rem,1fr)_2rem_minmax(1.5rem,1fr)_2rem] items-center sm:grid-cols-[2.25rem_minmax(2rem,1fr)_2.25rem_minmax(2rem,1fr)_2.25rem]">
                                <div class="flex justify-center">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold shadow-sm transition sm:h-9 sm:w-9 sm:text-sm"
                                        :class="pendingScan ? 'bg-emerald-600 text-white' : 'bg-blue-700 text-white ring-4 ring-blue-100'">
                                        <svg x-show="pendingScan" x-cloak class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        <span x-show="! pendingScan">1</span>
                                    </span>
                                </div>
                                <span class="h-1 rounded-full transition" :class="pendingScan ? 'bg-emerald-500' : 'bg-blue-200'"></span>
                                <div class="flex justify-center">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold shadow-sm transition sm:h-9 sm:w-9 sm:text-sm"
                                        :class="areaSelfieComplete() ? 'bg-emerald-600 text-white' : (pendingScan ? 'bg-blue-700 text-white ring-4 ring-blue-100' : 'bg-white text-slate-400 ring-1 ring-slate-200')">
                                        <svg x-show="areaSelfieComplete()" x-cloak class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        <span x-show="! areaSelfieComplete()">2</span>
                                    </span>
                                </div>
                                <span class="h-1 rounded-full transition" :class="areaSelfieComplete() ? 'bg-emerald-500' : (pendingScan ? 'bg-blue-200' : 'bg-slate-200')"></span>
                                <div class="flex justify-center">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold shadow-sm transition sm:h-9 sm:w-9 sm:text-sm"
                                        :class="areaSelfieComplete() ? 'bg-blue-700 text-white ring-4 ring-blue-100' : 'bg-white text-slate-400 ring-1 ring-slate-200'">3</span>
                                </div>
                            </div>

                            <div class="mt-2 grid grid-cols-3 gap-1 text-center text-[0.62rem] font-bold uppercase tracking-wide sm:text-[0.68rem]">
                                <span class="whitespace-nowrap" :class="pendingScan ? 'text-emerald-700' : 'text-blue-800'">RFID Scan</span>
                                <span class="whitespace-nowrap" :class="areaSelfieComplete() ? 'text-emerald-700' : (pendingScan ? 'text-blue-800' : 'text-slate-400')">Area Selfie</span>
                                <span class="whitespace-nowrap" :class="areaSelfieComplete() ? 'text-blue-800' : 'text-slate-400'">Checklist</span>
                            </div>
                        </div>

                        <div class="rounded-md border border-blue-100 bg-blue-50/40 p-2.5 sm:p-3">
                            <div x-show="! pendingScan" x-transition.opacity.duration.200ms class="flex min-h-[13rem] flex-col items-center justify-center rounded-md border border-dashed border-blue-200 bg-white p-4 text-center sm:min-h-[15rem]">
                                <div class="flex h-11 w-11 items-center justify-center rounded-full bg-blue-50 text-blue-700">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="M7 7.5h10v9H7v-9ZM9.5 4.5h5M9.5 19.5h5M4 10v4M20 10v4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </div>
                                <p class="mt-3 text-[0.68rem] font-semibold uppercase tracking-wide text-blue-700">Step 1</p>
                                <h3 class="mt-0.5 text-base font-semibold text-blue-950">Scan RFID Card</h3>
                                <p class="mt-1.5 max-w-md text-sm leading-5 text-slate-500" x-text="scanMessage"></p>
                                <div class="mt-4 inline-flex items-center gap-2 rounded-md bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800 ring-1 ring-blue-100">
                                    <span class="h-2 w-2 animate-pulse rounded-full bg-blue-700"></span>
                                    <span x-text="online ? 'Listening for ESP32 scan' : 'Waiting for connection'"></span>
                                </div>
                            </div>

                            <div x-show="pendingScan && ! areaSelfieComplete()" x-cloak x-transition.opacity.duration.200ms class="mx-auto max-w-2xl space-y-3">
                                <div class="rounded-md border border-emerald-100 bg-emerald-50 px-4 py-3">
                                    <div class="flex items-start gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white text-emerald-700 ring-1 ring-emerald-100">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-emerald-800">RFID scan accepted</p>
                                            <p class="mt-0.5 truncate text-xs text-emerald-700" x-text="pendingScan?.checkpoint?.name || 'Checkpoint'"></p>
                                        </div>
                                    </div>
                                </div>

                                <div class="rounded-md border border-blue-100 bg-white p-4 text-center shadow-sm sm:p-5">
                                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-blue-50 text-blue-700 ring-1 ring-blue-100">
                                        <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="M4 8h3l1.5-2h7L17 8h3v11H4V8Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                            <path d="M12 16a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" />
                                        </svg>
                                    </div>
                                    <p class="mt-4 text-[0.68rem] font-semibold uppercase tracking-wide text-blue-700">Step 2</p>
                                    <h3 class="mt-1 text-lg font-semibold text-blue-950">Area Selfie</h3>
                                    <p class="mx-auto mt-1 max-w-sm text-sm leading-5 text-slate-500">Take a photo at the checkpoint area. Allow location when asked so GPS can be stamped on the saved photo.</p>
                                    <div class="mt-5 grid gap-2 sm:grid-cols-2">
                                        <button type="button" class="inline-flex h-12 w-full items-center justify-center gap-2 rounded-md bg-blue-700 px-5 text-base font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-blue-300" @click="openAreaSelfieCamera()" :disabled="cameraOpening || submittingPatrol || cancellingScan">
                                            <svg x-show="! cameraOpening" class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path d="M4 8h3l1.5-2h7L17 8h3v11H4V8Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                                <path d="M12 16a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" />
                                            </svg>
                                            <svg x-show="cameraOpening" x-cloak class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                            </svg>
                                            <span x-text="cameraOpening ? 'Opening...' : 'Take Photo'"></span>
                                        </button>
                                        <button type="button" class="inline-flex h-12 w-full items-center justify-center rounded-md border border-red-200 bg-white px-5 text-base font-semibold text-red-700 shadow-sm transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60" @click="openCancelScanModal()" :disabled="!online || submittingPatrol || cancellingScan">
                                            Cancel Scan
                                        </button>
                                    </div>
                                    <p x-show="areaSelfieMessage && ! areaSelfieCameraOpen" x-cloak class="mt-3 text-sm font-semibold text-blue-800" x-text="areaSelfieMessage"></p>
                                    <p x-show="cancelScanError" x-cloak class="mt-3 text-sm font-semibold text-red-700" x-text="cancelScanError"></p>
                                    <p x-show="cameraError || areaSelfieError" x-cloak class="mt-3 text-sm font-semibold text-red-700" x-text="cameraError || areaSelfieError"></p>
                                    <x-input-error :messages="$errors->get('area_selfie_capture')" class="mt-2" />
                                    <x-input-error :messages="$errors->get('area_selfie_latitude')" class="mt-2" />
                                    <x-input-error :messages="$errors->get('area_selfie_longitude')" class="mt-2" />
                                </div>

                                <dl class="grid gap-2 sm:grid-cols-3">
                                    <div class="rounded-md border border-blue-100 bg-white p-3">
                                        <dt class="text-[0.68rem] font-semibold uppercase text-blue-800">Guard</dt>
                                        <dd class="mt-1 truncate text-sm font-semibold text-slate-900" x-text="pendingScan?.guard?.name || guardName"></dd>
                                        <dd class="text-xs text-slate-500" x-text="pendingScan?.guard?.employee_no || guardEmployeeNo"></dd>
                                    </div>
                                    <div class="rounded-md border border-blue-100 bg-white p-3">
                                        <dt class="text-[0.68rem] font-semibold uppercase text-blue-800">Location</dt>
                                        <dd class="mt-1 truncate text-sm font-semibold text-slate-900" x-text="areaSelfieLocationLabel()"></dd>
                                        <dd class="text-xs text-slate-500" x-text="pendingScan?.checkpoint?.code || pendingScan?.checkpoint_code || ''"></dd>
                                    </div>
                                </dl>

                                <x-input-error :messages="$errors->get('patrol_log_id')" class="mt-2" />
                            </div>

                            <div x-show="pendingScan && areaSelfieComplete()" x-cloak x-transition.opacity.duration.200ms class="mx-auto max-w-3xl space-y-3">
                                <div class="rounded-md border border-emerald-100 bg-emerald-50 px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white text-emerald-700 ring-1 ring-emerald-100">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </span>
                                        <div>
                                            <p class="text-sm font-semibold text-emerald-800">Steps 1 and 2 complete</p>
                                            <p class="mt-0.5 text-xs text-emerald-700">RFID scan and stamped area selfie are ready.</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="rounded-md border border-blue-100 bg-white p-3 shadow-sm sm:p-4">
                                    <div class="flex min-h-[16rem] max-h-[65dvh] items-center justify-center overflow-hidden rounded-md bg-slate-950">
                                        <img :src="areaSelfieCapture" alt="Captured area selfie proof" class="max-h-[65dvh] w-full object-contain" style="transform: none;">
                                    </div>
                                    <dl class="mt-3 grid gap-2 sm:grid-cols-3">
                                        <div class="rounded-md border border-blue-100 bg-blue-50/40 p-3">
                                            <dt class="text-[0.68rem] font-semibold uppercase text-blue-800">Guard</dt>
                                            <dd class="mt-1 truncate text-sm font-semibold text-slate-900" x-text="pendingScan?.guard?.name || guardName"></dd>
                                            <dd class="text-xs text-slate-500" x-text="pendingScan?.guard?.employee_no || guardEmployeeNo"></dd>
                                        </div>
                                        <div class="rounded-md border border-blue-100 bg-blue-50/40 p-3">
                                            <dt class="text-[0.68rem] font-semibold uppercase text-blue-800">Location</dt>
                                            <dd class="mt-1 truncate text-sm font-semibold text-slate-900" x-text="areaSelfieLocationLabel()"></dd>
                                            <dd class="text-xs text-slate-500" x-text="areaSelfieGpsLabel()"></dd>
                                        </div>
                                        <div class="rounded-md border border-blue-100 bg-blue-50/40 p-3">
                                            <dt class="text-[0.68rem] font-semibold uppercase text-blue-800">Captured</dt>
                                            <dd class="mt-1 text-sm font-semibold text-slate-900" x-text="areaSelfieCapturedLabel()"></dd>
                                        </div>
                                    </dl>
                                    <div class="mt-3 grid gap-2 sm:grid-cols-3">
                                        <button type="button" class="inline-flex h-11 items-center justify-center rounded-md border border-blue-200 bg-white px-4 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60" @click="clearAreaSelfie()" :disabled="submittingPatrol">
                                            Retake Photo
                                        </button>
                                        <button type="button" class="inline-flex h-11 items-center justify-center rounded-md border border-red-200 bg-white px-4 text-sm font-semibold text-red-700 shadow-sm transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60" @click="openCancelScanModal()" :disabled="!online || submittingPatrol || cancellingScan">
                                            Cancel Scan
                                        </button>
                                        <button type="button" class="inline-flex h-11 items-center justify-center rounded-md bg-blue-700 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-blue-300" @click="continueToChecklist()" :disabled="submittingPatrol">
                                            Continue to Checklist
                                        </button>
                                    </div>
                                    <p x-show="cancelScanError" x-cloak class="mt-3 text-sm font-semibold text-red-700" x-text="cancelScanError"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <template x-teleport="body">
                    <div x-show="areaSelfieCameraOpen" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[120] flex bg-slate-950 text-white" role="dialog" aria-modal="true" aria-label="Area selfie camera" x-on:keydown.escape.window="areaSelfieCameraOpen && closeAreaSelfieCamera()">
                        <section class="flex h-[100svh] max-h-[100dvh] w-full flex-col overflow-hidden">
                            <div class="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-white/10 bg-slate-950 px-4 sm:h-16 sm:px-6">
                                <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-full text-white transition hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-white/60 disabled:cursor-not-allowed disabled:opacity-50" @click="closeAreaSelfieCamera()" :disabled="cameraOpening || areaSelfieLocationBusy" aria-label="Close camera">
                                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                    </svg>
                                </button>
                                <div class="min-w-0 text-center">
                                    <p class="truncate text-sm font-semibold sm:text-base">Take Photo</p>
                                    <p class="mt-0.5 flex items-center justify-center gap-1.5 truncate text-[0.68rem] text-white/65 sm:text-xs">
                                        <svg class="h-3.5 w-3.5 shrink-0 text-blue-400" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="M12 21s6-5.2 6-11a6 6 0 1 0-12 0c0 5.8 6 11 6 11Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                            <path d="M12 12.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4Z" stroke="currentColor" stroke-width="2" />
                                        </svg>
                                        <span class="truncate" x-text="areaSelfieLocationLabel()"></span>
                                    </p>
                                </div>
                                <span class="h-10 w-10" aria-hidden="true"></span>
                            </div>

                            <div class="relative flex min-h-0 flex-1 items-center justify-center bg-black">
                                <video x-ref="areaSelfieVideo" x-show="cameraOpen" x-cloak class="camera-unmirrored h-full w-full object-contain" autoplay playsinline muted></video>
                                <div x-show="! cameraOpen" class="absolute inset-0 flex flex-col items-center justify-center px-6 text-center">
                                    <svg x-show="cameraOpening" class="h-10 w-10 animate-spin text-white/80" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                    </svg>
                                    <p class="mt-3 text-sm font-semibold text-white/80" x-text="cameraOpening ? 'Opening camera...' : 'Camera is not open'"></p>
                                </div>
                                <div x-show="cameraOpen && ! areaSelfieLocationBusy" x-cloak class="absolute inset-x-3 bottom-3 mx-auto max-w-7xl rounded-md bg-slate-950/75 px-3 py-2 text-xs font-semibold leading-5 text-white shadow-lg sm:inset-x-6 sm:px-4 sm:text-sm">
                                    <p x-text="areaSelfieStampPreview()"></p>
                                </div>
                            </div>

                            <div class="shrink-0 space-y-3 border-t border-white/10 bg-slate-950 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-4 sm:px-6">
                                <p x-show="areaSelfieMessage" x-cloak class="mx-auto max-w-3xl text-center text-xs font-semibold text-white/75 sm:text-sm" x-text="areaSelfieMessage"></p>
                                <p x-show="cameraError || areaSelfieError" x-cloak class="rounded-md bg-red-500/15 px-3 py-2 text-center text-xs font-semibold text-red-100 ring-1 ring-red-400/30" x-text="cameraError || areaSelfieError"></p>
                                <div class="flex items-center justify-center">
                                    <button type="button" class="inline-flex h-16 w-16 items-center justify-center rounded-full border-4 border-white bg-white shadow-lg transition hover:bg-blue-50 focus:outline-none focus:ring-4 focus:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-60" @click="captureAreaSelfie()" :disabled="! cameraOpen || areaSelfieLocationBusy || submittingPatrol" aria-label="Capture area selfie">
                                        <span class="h-11 w-11 rounded-full bg-white ring-2 ring-slate-950/80" x-show="! areaSelfieLocationBusy"></span>
                                        <svg x-show="areaSelfieLocationBusy" x-cloak class="h-7 w-7 animate-spin text-blue-700" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                        </svg>
                                    </button>
                                </div>
                                <p class="text-center text-[0.68rem] font-semibold uppercase tracking-wide text-white/50" x-text="areaSelfieLocationBusy ? 'Getting GPS' : 'Photo'"></p>
                            </div>

                            <canvas x-ref="areaSelfieCanvas" class="hidden"></canvas>
                        </section>
                    </div>
                </template>

                <template x-teleport="body">
                    <div x-show="checklistModalOpen" x-cloak x-transition.opacity.duration.200ms class="sos-clearance fixed inset-0 z-[120] flex items-center justify-center overflow-hidden bg-slate-950/55 p-0 sm:p-4">
                    <section class="flex h-[100dvh] max-h-[100dvh] w-full min-w-0 flex-col overflow-hidden bg-white shadow-2xl sm:h-auto sm:max-h-[92dvh] sm:max-w-5xl sm:rounded-lg">
                        <div class="flex items-start justify-between gap-4 border-b border-blue-100 px-4 py-4 sm:px-5">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Step 3</p>
                                <h3 class="break-words text-lg font-semibold text-blue-950">Checklist and Incident Report</h3>
                                <p class="mt-1 break-words text-sm text-slate-500">Complete the patrol checklist before submitting this checkpoint visit.</p>
                            </div>
                            <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-blue-100 bg-white text-slate-700 hover:bg-blue-50" @click="checklistModalOpen = false" aria-label="Close checklist modal">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                </svg>
                            </button>
                        </div>

                        <div class="mobile-scroll-area min-h-0 flex-1 overflow-y-auto p-3 sm:p-5">
                            <div class="grid min-w-0 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,0.95fr)]">
                            <div class="min-w-0">
                                <h4 class="text-base font-semibold text-blue-950">Checkpoint Checklist</h4>
                                <p x-show="imageCompressionMessage" x-cloak x-text="imageCompressionMessage" class="mt-3 rounded-md border border-blue-100 bg-blue-50 px-3 py-2 text-sm font-semibold text-blue-800"></p>
                                <x-input-error :messages="$errors->get('checklist_statuses')" class="mt-3" />
                                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                    @foreach ($checkpointChecklistItems as $field => $label)
                                        @php
                                            $selectedChecklistStatus = old("checklist_statuses.{$field}");
                                        @endphp
                                        <div class="min-h-24 rounded-md border border-blue-100 bg-white p-3 text-sm text-slate-700 shadow-sm transition hover:bg-blue-50/70">
                                            <label for="{{ $field }}_{{ \App\Support\PatrolChecklist::STATUS_NORMAL }}" class="flex h-full cursor-pointer items-start gap-3">
                                                <input id="{{ $field }}_{{ \App\Support\PatrolChecklist::STATUS_NORMAL }}" form="patrol-record-form" type="checkbox" name="checklist_statuses[{{ $field }}]" value="{{ \App\Support\PatrolChecklist::STATUS_NORMAL }}" class="mt-0.5 h-5 w-5 shrink-0 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500" @checked($selectedChecklistStatus === \App\Support\PatrolChecklist::STATUS_NORMAL)>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block font-semibold leading-6 text-slate-800">{{ $label }}</span>
                                                    @if ($description = \App\Support\PatrolChecklist::description($field))
                                                        <span class="mt-1 block text-xs leading-5 text-slate-500">{{ $description }}</span>
                                                    @endif
                                                </span>
                                            </label>
                                            <x-input-error :messages="$errors->get('checklist_statuses.'.$field)" class="mt-2" />
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="min-w-0 rounded-lg border border-blue-100 bg-blue-50/60 p-3 sm:p-4">
                                <div class="flex flex-col gap-4 border-b border-blue-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <h4 class="break-words text-base font-semibold text-blue-950">Incident Report</h4>
                                        <p class="mt-1 break-words text-sm text-slate-500">Open a separate form only when something happened.</p>
                                    </div>
                                    <label class="inline-flex w-fit items-center gap-2 rounded-full border border-blue-100 bg-white px-3 py-2 text-sm font-semibold text-blue-800">
                                        <input form="patrol-record-form" type="checkbox" name="has_incident" value="1" x-model="incident" class="rounded border-slate-300 text-blue-700 focus:ring-blue-500" @checked($incidentDefault) @change="handleIncidentToggle($event)">
                                        Incident observed
                                    </label>
                                </div>

                                <div class="mt-4 rounded-md border border-blue-100 bg-white p-3">
                                    <div class="flex items-start gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" :class="incident ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200' : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200'">
                                            <svg x-show="! incident" class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                            <svg x-show="incident" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path d="M12 9v4m0 4h.01M10.3 4.2 2.7 17.4A2 2 0 0 0 4.4 20h15.2a2 2 0 0 0 1.7-2.6L13.7 4.2a2 2 0 0 0-3.4 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold" :class="incident ? 'text-amber-800' : 'text-emerald-800'" x-text="incident ? 'Incident report attached' : 'No incident observed'"></p>
                                            <p class="mt-1 text-sm text-slate-500" x-text="incidentSummary()"></p>
                                            <p x-show="incidentFormError" x-cloak class="mt-2 text-xs font-semibold text-red-700" x-text="incidentFormError"></p>
                                            <p x-show="incidentImageError" x-cloak class="mt-2 text-xs font-semibold text-red-700" x-text="incidentImageError"></p>
                                            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                                                <button type="button" class="inline-flex h-10 items-center justify-center rounded-md bg-blue-700 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-blue-300" @click="openIncidentModal()" :disabled="submittingPatrol">
                                                    <span x-text="incident ? 'Edit Incident Report' : 'Add Incident Report'"></span>
                                                </button>
                                                <button type="button" x-show="incident" x-cloak class="inline-flex h-10 items-center justify-center rounded-md border border-red-200 bg-white px-4 text-sm font-semibold text-red-700 shadow-sm transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60" @click="clearIncidentReport()" :disabled="submittingPatrol">
                                                    Remove Incident
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col gap-3 border-t border-blue-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <p class="text-sm text-slate-500">
                                <span x-text="online ? 'Your selfie, checklist and any incident report will sync together.' : 'Save on this device now. The supervisor will receive the patrol after sync.'"></span>
                                <span x-show="saveError" role="alert" class="block text-xs font-semibold text-red-700" x-text="saveError"></span>
                            </p>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <button type="button" class="inline-flex h-11 items-center justify-center rounded-md border border-blue-200 bg-white px-5 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60" @click="checklistModalOpen = false" :disabled="submittingPatrol">
                                    Review Scan
                                </button>
                                <button form="patrol-record-form" type="submit" class="inline-flex h-11 items-center justify-center rounded-md bg-blue-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2" :disabled="! patrolLogId || ! areaSelfieComplete() || submittingPatrol || imageCompressionBusy" :class="(! patrolLogId || ! areaSelfieComplete() || submittingPatrol || imageCompressionBusy) ? 'cursor-not-allowed opacity-60' : ''">
                                    <svg x-show="submittingPatrol || imageCompressionBusy" class="mr-2 h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                    </svg>
                                    <span x-text="imageCompressionBusy ? 'Preparing Photos...' : (submittingPatrol ? 'Submitting...' : (online ? 'Submit Patrol Record' : 'Save Offline'))"></span>
                                </button>
                            </div>
                        </div>
                    </section>
                    </div>
                </template>

                <template x-teleport="body">
                <div x-show="incidentModalOpen" x-cloak x-transition.opacity.duration.200ms class="sos-clearance fixed inset-0 z-[120] flex items-center justify-center overflow-hidden bg-slate-950/60 p-0 sm:p-4" x-on:keydown.escape.window="incidentModalOpen && closeIncidentModal()">
                    <section class="flex h-[100dvh] max-h-[100dvh] w-full min-w-0 flex-col overflow-hidden bg-white shadow-2xl sm:h-auto sm:max-h-[92dvh] sm:max-w-xl sm:rounded-lg">
                        <div class="flex shrink-0 items-start justify-between gap-4 border-b border-blue-100 px-4 py-4 sm:px-5">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Incident Report</p>
                                <h3 class="break-words text-lg font-semibold text-blue-950">Report Observed Incident</h3>
                                <p class="mt-1 break-words text-sm text-slate-500" x-text="online ? 'This submits together with the completed checklist.' : 'Reports sync when online. For urgent help, call or radio campus security.'"></p>
                            </div>
                            <button type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-blue-100 bg-white text-slate-700 hover:bg-blue-50" @click="closeIncidentModal()" aria-label="Back to checklist">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                </svg>
                            </button>
                        </div>

                        <div class="mobile-scroll-area min-h-0 flex-1 space-y-4 overflow-y-auto p-4 sm:p-5">
                            <p x-show="incidentFormError" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700" x-text="incidentFormError"></p>

                            <div>
                                <label for="incident_category" class="block text-sm font-medium text-slate-700">Category</label>
                                <select form="patrol-record-form" x-ref="incidentCategory" id="incident_category" name="incident_category" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500" :required="incident && incidentModalOpen" @change="syncIncidentPriorityFromCategory(); incidentFormError = ''">
                                    @foreach ($incidentCategories as $category)
                                        <option value="{{ $category }}" @selected($selectedIncidentCategory === $category)>{{ $category }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('incident_category')" class="mt-2" />
                            </div>

                            <div>
                                <label for="incident_priority" class="block text-sm font-medium text-slate-700">Priority</label>
                                <select form="patrol-record-form" x-ref="incidentPriority" id="incident_priority" name="incident_priority" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    @foreach ($incidentPriorityOptions as $value => $label)
                                        <option value="{{ $value }}" @selected($selectedIncidentPriority === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-xs text-slate-500">Auto-selected from the category. Adjust if the situation needs faster review.</p>
                                <x-input-error :messages="$errors->get('incident_priority')" class="mt-2" />
                            </div>

                            <div>
                                <label for="incident_description" class="sr-only">Description</label>
                                <textarea form="patrol-record-form" x-ref="incidentDescription" id="incident_description" name="incident_description" rows="4" maxlength="3000" placeholder="Description" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500" :required="incident && incidentModalOpen" @input="incidentFormError = ''">{{ old('incident_description') }}</textarea>
                                <x-input-error :messages="$errors->get('incident_description')" class="mt-2" />
                            </div>

                            <div>
                                <span class="block text-sm font-medium text-slate-700">
                                    Incident Images <span class="text-red-600">(2 required)</span>
                                </span>
                                <div class="mt-1 rounded-md border border-dashed border-blue-200 bg-blue-50/60 p-3">
                                    <div>
                                        <button type="button" class="inline-flex h-11 w-full items-center justify-center rounded-md border border-blue-200 bg-white px-3 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50" @click="$refs.incidentCameraCapture?.click()">
                                            <svg class="mr-2 h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path d="M4 8h3l1.5-2h7L17 8h3v11H4V8Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                                <path d="M12 16a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" />
                                            </svg>
                                            Take Photo
                                        </button>
                                        <input x-ref="incidentCameraCapture" id="incident_camera_capture" type="file" accept="image/*" capture="environment" class="sr-only" @change="addIncidentCameraImage($event)">
                                        <input form="patrol-record-form" x-ref="incidentCameraImages" id="incident_camera_images" name="incident_camera_images[]" type="file" accept="image/*" multiple class="sr-only">
                                    </div>

                                    <p class="mt-2 text-xs text-slate-500">
                                        Take a new photo or attach evidence saved from the actual incident location. At least 2 and up to 3 images are required.
                                    </p>

                                    <div x-show="incidentImagePreviews.length" x-cloak class="mt-3">
                                        <p class="text-xs font-semibold text-slate-700">Selected image previews</p>
                                        <div class="mt-2 grid grid-cols-3 gap-2">
                                            <template x-for="preview in incidentImagePreviews" :key="preview.id">
                                                <figure class="min-w-0 overflow-hidden rounded-md border border-blue-100 bg-white">
                                                    <img :src="preview.url" :alt="preview.name" class="h-20 w-full object-cover sm:h-24">
                                                    <figcaption class="truncate px-2 py-1 text-[0.65rem] font-medium text-slate-600" x-text="preview.name"></figcaption>
                                                </figure>
                                            </template>
                                        </div>
                                    </div>

                                    <p x-show="incidentImageCount > 0 && ! incidentImageError" x-cloak class="mt-2 text-xs font-semibold text-blue-700" x-text="`${incidentImageCount} image${incidentImageCount === 1 ? '' : 's'} selected`"></p>
                                    <p x-show="imageCompressionMessage" x-cloak class="mt-2 text-xs font-semibold text-blue-700" x-text="imageCompressionMessage"></p>
                                    <p x-show="incidentImageError" x-cloak class="mt-2 text-xs font-semibold text-red-700" x-text="incidentImageError"></p>
                                </div>
                                <div class="mt-3 rounded-md border border-amber-100 bg-amber-50/60 p-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Saved Evidence</p>
                                            <p class="mt-1 text-xs leading-5 text-slate-600">Select a photo captured earlier at the incident location. Its original capture time and GPS will stay with the evidence.</p>
                                        </div>
                                        <span class="shrink-0 rounded-md bg-white px-2 py-1 text-[0.65rem] font-bold text-amber-800 ring-1 ring-amber-200" x-text="`${selectedIncidentEvidenceIds.length}/3`"></span>
                                    </div>
                                    <p x-show="incidentEvidenceLoading" x-cloak class="mt-3 text-xs font-semibold text-amber-800">Loading saved evidence...</p>
                                    <p x-show="! incidentEvidenceLoading && ! incidentEvidence.length" x-cloak class="mt-3 rounded-md border border-amber-200 bg-white px-3 py-2 text-xs text-slate-600">No saved evidence is available yet. Use “Take & Save Evidence Photo” above.</p>
                                    <div x-show="incidentEvidence.length" x-cloak class="mt-3 grid gap-2 sm:grid-cols-2">
                                        <template x-for="evidence in incidentEvidence" :key="evidence.id">
                                            <label class="flex min-w-0 cursor-pointer gap-2 rounded-md border bg-white p-2 transition" :class="incidentEvidenceSelected(evidence.id) ? 'border-amber-500 ring-2 ring-amber-200' : 'border-amber-100 hover:border-amber-300'" @click.prevent="toggleIncidentEvidence(evidence.id)">
                                                <img :src="evidence.image_url" :alt="evidence.original_name" class="h-16 w-20 shrink-0 rounded object-cover">
                                                <span class="min-w-0">
                                                    <span class="block truncate text-xs font-semibold text-slate-800" x-text="evidence.original_name"></span>
                                                    <span class="mt-1 block text-[0.65rem] leading-4 text-slate-500" x-text="evidence.captured_at_label"></span>
                                                    <span class="block text-[0.65rem] leading-4 text-slate-500" x-text="incidentEvidenceGpsLabel(evidence)"></span>
                                                </span>
                                            </label>
                                        </template>
                                    </div>
                                </div>
                                <x-input-error :messages="$errors->get('incident_image')" class="mt-2" />
                                <x-input-error :messages="$errors->get('incident_camera_images')" class="mt-2" />
                                <x-input-error :messages="$errors->get('incident_camera_images.*')" class="mt-2" />
                                <x-input-error :messages="$errors->get('incident_evidence_ids')" class="mt-2" />
                            </div>
                        </div>

                        <p x-show="saveError" role="alert" class="px-4 text-xs font-semibold text-red-700" x-text="saveError"></p>
                        <div class="flex shrink-0 flex-col gap-2 border-t border-blue-100 px-4 py-4 sm:flex-row sm:justify-end sm:px-5">
                            <button type="button" class="inline-flex h-11 items-center justify-center rounded-md border border-blue-200 bg-white px-5 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60" @click="closeIncidentModal()" :disabled="submittingPatrol">
                                Back to Checklist
                            </button>
                            <button form="patrol-record-form" type="submit" class="inline-flex h-11 items-center justify-center rounded-md bg-blue-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-blue-300" :disabled="! patrolLogId || ! areaSelfieComplete() || submittingPatrol || imageCompressionBusy">
                                <svg x-show="submittingPatrol || imageCompressionBusy" class="mr-2 h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                </svg>
                                <span x-text="imageCompressionBusy ? 'Preparing Photos...' : (submittingPatrol ? 'Submitting...' : (online ? 'Submit Patrol Record' : 'Save Offline'))"></span>
                            </button>
                        </div>
                    </section>
                </div>
                </template>

                <div x-show="submittingPatrol" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[95] flex items-center justify-center bg-white/75 px-4 backdrop-blur-md dark:bg-slate-950/80">
                    <x-brand-spinner dots class="brand-spinner-floating text-blue-950 dark:text-blue-100">
                        Submitting patrol record
                        <x-slot name="description">Please wait while the checkpoint visit is saved.</x-slot>
                    </x-brand-spinner>
                </div>

                <div x-show="cancelScanModalOpen" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[95] flex items-center justify-center bg-slate-950/55 p-4" x-on:click.self="closeCancelScanModal()" x-on:keydown.escape.window="cancelScanModalOpen && closeCancelScanModal()">
                    <section class="w-full max-w-md rounded-md border border-blue-100 bg-white p-5 shadow-2xl">
                        <p class="text-xs font-bold uppercase tracking-wide text-red-700">Cancel Scan</p>
                        <h3 class="mt-1 text-lg font-bold text-blue-950">Cancel this pending scan?</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">This will remove the current RFID scan from patrol records and return the screen to waiting for a new scan.</p>
                        <p x-show="cancelScanError" x-cloak class="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700" x-text="cancelScanError"></p>
                        <div class="mt-5 grid gap-2 sm:grid-cols-2">
                            <button type="button" class="inline-flex h-11 items-center justify-center rounded-md border border-blue-200 bg-white px-4 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60" @click="closeCancelScanModal()" :disabled="cancellingScan">
                                Keep Scan
                            </button>
                            <button type="button" class="inline-flex h-11 items-center justify-center rounded-md bg-red-700 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-red-300" @click="cancelPendingScan()" :disabled="cancellingScan">
                                <svg x-show="cancellingScan" x-cloak class="mr-2 h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                </svg>
                                <span x-text="cancellingScan ? 'Cancelling...' : 'Cancel Scan'"></span>
                            </button>
                        </div>
                    </section>
                </div>
            </form>
            @endif
        </div>
    </div>
</x-app-layout>
