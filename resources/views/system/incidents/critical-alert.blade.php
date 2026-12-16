<div x-data="criticalIncidents(@js(route('incidents.critical', [], false)), @js(auth()->id()), @js($incidentRevision))"
     x-on:visibilitychange.document="refresh()" x-on:online.window="refresh()" x-on:offline.window="stale = true"
     x-on:click.window.once="enableSound()" x-on:keydown.window.once="enableSound()">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-blue-950">Welcome, {{ auth()->user()->name }}</h2>
            <p class="mt-1 text-sm text-blue-600">RFID patrol monitoring, checklist proof, and incident reporting</p>
        </div>
        <button type="button" x-cloak @click.stop="toggleSound()" :aria-pressed="soundOn" :disabled="soundUnavailable"
                class="inline-flex h-10 shrink-0 items-center gap-2 rounded-md border border-blue-200 bg-white px-3 text-xs font-semibold text-blue-800 shadow-sm hover:bg-blue-50 disabled:opacity-70 dark:border-slate-700 dark:bg-slate-900 dark:text-blue-200"
                :title="soundOn ? 'Mute the critical incident alarm' : 'Enable the alarm and play a test tone'">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M3 9h4l5-4v14l-5-4H3z" />
                <path x-show="soundOn" d="M16 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14" />
                <path x-show="!soundOn" d="m16 10 5 5m0-5-5 5" />
            </svg>
            <span x-text="soundUnavailable ? 'Sound unavailable' : soundOn ? 'Alarm on · Mute' : 'Enable alarm'"></span>
        </button>
    </div>
    <p x-show="stale" x-cloak role="status" class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-300">
        Critical incident updates interrupted. Check your connection or sign in again.
    </p>
    <p x-show="notice" x-cloak role="status" class="mt-2 text-sm font-medium text-slate-800 dark:text-slate-100" x-text="notice"></p>
    <section x-cloak x-show="incident" aria-label="Critical incident alert"
             class="fixed inset-x-3 bottom-3 z-30 flex flex-col gap-3 rounded-lg border border-red-300 bg-red-50 p-4 text-red-950 shadow-lg dark:border-red-700 dark:bg-red-950 dark:text-red-50 lg:static lg:mt-4 lg:flex-row lg:items-center lg:justify-between lg:shadow-none">
        <div class="min-w-0" role="alert">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded bg-red-700 px-2 py-1 text-xs font-bold uppercase tracking-wide text-white">Critical</span>
                <strong class="text-base" x-text="incident?.category"></strong>
                <a x-show="count > 1" class="text-xs font-semibold underline underline-offset-2"
                   href="{{ route('incidents.index', ['priority' => 'high', 'status' => 'submitted']) }}"
                   x-text="count + ' awaiting review'"></a>
            </div>
            <p class="mt-1 break-words text-sm font-medium" x-text="[incident?.location, incident?.reporter, incident?.reported_at].filter(Boolean).join(' · ')"></p>
            <p class="mt-1 text-xs">Acknowledge to start review and stop this alert.</p>
        </div>
        <div class="flex shrink-0 gap-2 text-sm font-semibold">
            <a :href="incident?.url" class="inline-flex h-10 flex-1 items-center justify-center whitespace-nowrap rounded-md border border-red-300 px-3 hover:underline">View report</a>
            <button type="button" class="h-10 flex-1 rounded-md bg-red-700 px-3 text-white hover:bg-red-800 disabled:opacity-60"
                    @click.stop="acknowledge()" :disabled="acknowledging" x-text="acknowledging ? 'Saving…' : 'Acknowledge'"></button>
        </div>
    </section>
</div>
