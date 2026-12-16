<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-blue-950 dark:text-white">SOS Alerts</h2>
        <p class="mt-1 text-sm text-blue-700 dark:text-blue-300">Guard requests for emergency assistance · Manila time</p>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-7 px-4 py-6 text-slate-900 dark:text-white sm:px-6"
        x-data="sosMonitor(@js(route('sos.active', [], false)), @js($alerts))"
        @visibilitychange.document="!document.hidden && refresh()" @online.window="refresh()" @offline.window="stale = true">
        @if (session('status'))
            <p role="status" class="rounded-lg bg-blue-100 px-4 py-3 text-sm font-medium text-blue-950">{{ session('status') }}</p>
        @endif
        <section aria-labelledby="open-sos">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 id="open-sos" class="text-base font-bold">Active requests <span aria-live="polite" x-text="'(' + alerts.length + ')'"></span></h3>
                <button type="button" @click="refresh()" :disabled="loading" class="text-xs font-semibold text-blue-700 underline underline-offset-2 dark:text-blue-300">Refresh now</button>
            </div>
            <p x-show="stale" x-cloak role="alert" class="mb-3 rounded-lg bg-amber-100 p-3 text-sm text-amber-950">Live updates interrupted. The list may be out of date.</p>
            <p x-show="!alerts.length && !stale" x-cloak class="rounded-xl border border-blue-100 bg-white p-6 text-center text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                No active SOS alerts. This list updates automatically.
            </p>
            <noscript>Enable JavaScript to view and respond to live SOS requests.</noscript>
            <div class="space-y-4">
                <template x-for="item in alerts" :key="item.id">
                    <article :id="'sos-' + item.id" class="scroll-mt-24 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm target:ring-2 target:ring-blue-500 dark:border-slate-700 dark:bg-slate-900">
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm font-semibold"
                             :class="item.acknowledged ? 'bg-blue-100 text-blue-950' : 'bg-red-700 text-white'">
                            <span x-text="item.acknowledged ? 'Acknowledged by ' + (item.responder || 'supervisor') + ' at ' + item.acknowledged : 'SOS · Awaiting response'"></span>
                            <time class="text-xs" x-text="item.received"></time>
                        </div>
                        <div class="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 space-y-1">
                                <h4 class="break-words text-lg font-bold" x-text="item.name"></h4>
                                <p class="text-sm" x-text="item.employee_no + ' · ' + (item.category || 'Assistance requested')"></p>
                                <p x-show="!item.location_time" class="pt-1 text-sm text-slate-600 dark:text-slate-300">No location received. Contact the guard directly.</p>
                                <template x-if="item.location_time">
                                    <div class="space-y-1 pt-1">
                                        <a :href="'https://www.google.com/maps/search/?api=1&query=' + item.latitude + ',' + item.longitude"
                                           target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-blue-700 underline underline-offset-2 dark:text-blue-300">View location on Google Maps ↗</a>
                                        <p class="text-xs text-slate-600 dark:text-slate-300" x-text="item.latitude + ', ' + item.longitude + (item.accuracy === null ? '' : ' · ±' + item.accuracy + ' m') + ' · Received ' + item.location_time"></p>
                                    </div>
                                </template>
                            </div>
                            <form method="POST" :action="item.action" class="shrink-0" @submit="if (item.acknowledged && !confirm('Mark this SOS as resolved?')) $event.preventDefault()">
                                @csrf
                                <button type="submit" class="w-full rounded-lg px-5 py-3 text-sm font-bold text-white focus:ring-2 focus:ring-blue-400 focus:ring-offset-2"
                                    :class="item.acknowledged ? 'bg-blue-700 hover:bg-blue-800' : 'bg-red-700 hover:bg-red-800'"
                                    x-text="item.acknowledged ? 'Mark resolved' : 'Acknowledge SOS'"></button>
                            </form>
                        </div>
                    </article>
                </template>
            </div>
        </section>

        <section aria-labelledby="closed-sos">
            <h3 id="closed-sos" class="mb-3 font-bold">Resolved alerts</h3>
            <a x-cloak x-show="historyChanged" href="{{ route('sos.index') }}" class="mb-3 block text-sm font-semibold text-blue-700 underline dark:text-blue-300">Refresh history to see recently resolved alerts</a>
            <div class="divide-y divide-slate-200 rounded-xl border border-blue-100 bg-white dark:divide-slate-700 dark:border-slate-700 dark:bg-slate-900">
                @forelse ($history as $record)
                    <article id="sos-{{ $record->id }}" class="grid scroll-mt-24 gap-3 p-4 text-sm target:ring-2 target:ring-blue-500 sm:grid-cols-3">
                        <div>
                            <p class="font-bold">{{ $record->guard_name }} · {{ $record->employee_no }}</p>
                            <p>{{ $record->category ?: 'Assistance requested' }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-300">{{ $record->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</p>
                        </div>
                        <div>
                            <p class="font-semibold">Acknowledged</p>
                            <p>{{ $record->responder?->name ?: 'Supervisor' }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-300">{{ $record->acknowledged_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</p>
                        </div>
                        <div>
                            <p class="font-semibold text-emerald-700 dark:text-emerald-300">Resolved</p>
                            <p>{{ $record->resolver?->name ?: 'Supervisor' }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-300">{{ $record->resolved_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</p>
                        </div>
                    </article>
                @empty
                    <p class="p-5 text-sm text-slate-600 dark:text-slate-300">No resolved alerts yet.</p>
                @endforelse
            </div>
            <div class="mt-4">{{ $history->links() }}</div>
        </section>
    </div>
</x-app-layout>
