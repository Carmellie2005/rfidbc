@php
    $phone = trim((string) config('services.campus_security_phone'));
    $dial = preg_replace('/[\s().-]/', '', $phone);
@endphp
<div x-data="guardSos({
        guardId: @js($user->guardProfile->id),
        sendUrl: @js(route('sos.store', [], false)),
        statusUrl: @js(route('sos.status', [], false))
    })"
    @blur.window="cancel()" @visibilitychange.document="document.hidden ? cancel() : refresh()"
    @online.window="refresh()" @offline.window="stale = true"
    class="fixed right-4 z-[130] print:hidden" style="bottom: calc(1rem + env(safe-area-inset-bottom))" x-cloak>
    @include('system.sos.hold', ['floating' => true])

    <dialog x-ref="panel" @close="close()" aria-labelledby="sos-title"
        class="m-auto max-h-[90dvh] w-[calc(100vw-2rem)] max-w-sm overflow-y-auto rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:bg-slate-900 dark:text-white">
        <div class="space-y-4 p-5">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-red-700 dark:text-red-300">Campus security</p>
                    <h2 id="sos-title" class="mt-1 text-xl font-bold">Emergency SOS</h2>
                </div>
                <button type="button" aria-label="Close SOS panel" class="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800" @click="$refs.panel.close()">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
                </button>
            </div>
            <div x-show="!sending && !alert && !failed" class="space-y-4">
                <p class="text-sm leading-6">Request help from supervisors. This sends your name immediately and shares your location once if available.</p>
                @include('system.sos.hold', ['floating' => false])
                <p class="text-center text-xs text-slate-500 dark:text-slate-300">Release early to cancel. No RFID scan required.</p>
            </div>
            <div role="status" aria-live="polite" class="space-y-2 text-sm">
                <p x-show="sending" class="font-semibold">Sending SOS…</p>
                <div x-show="failed" class="space-y-3 rounded-xl bg-red-50 p-3 text-red-900 dark:bg-red-950 dark:text-red-100">
                    <p class="font-semibold" x-text="failed"></p>
                    <button type="button" class="w-full rounded-lg bg-red-700 p-3 font-semibold text-white" @click="send()">Retry SOS</button>
                </div>
                <div x-show="alert" class="rounded-xl bg-blue-50 p-4 text-blue-950 dark:bg-blue-950 dark:text-blue-100">
                    <p class="font-bold" x-text="alert?.status === 'resolved' ? 'SOS resolved' : alert?.status === 'acknowledged' ? 'Supervisor acknowledged' : 'Server received your SOS'"></p>
                    <p class="mt-1 text-xs" x-text="alert?.status === 'pending' ? 'Waiting for a supervisor to acknowledge.' : (alert?.responder || 'A supervisor') + ' acknowledged your alert.'"></p>
                    <p class="mt-2 text-xs" x-text="alert ? 'Sent ' + alert.received + ' · Manila time' : ''"></p>
                </div>
                <p x-show="stale && !failed" class="font-medium text-amber-800 dark:text-amber-300">Live status unavailable. Check your connection.</p>
            </div>
            <div x-show="alert && alert.status !== 'resolved'" class="space-y-4 text-sm">
                <div>
                    <p x-text="location === 'finding' ? 'Getting your location…' : location === 'shared' ? 'Location shared with supervisors.' : 'Location unavailable. Your SOS is still active.'"></p>
                    <button type="button" @click="locate()" x-show="location !== 'shared' && location !== 'finding'" class="mt-1 py-1 font-semibold text-blue-700 underline dark:text-blue-300">Try location again</button>
                </div>
                <div>
                    <label for="sos-category" class="block font-semibold">Emergency type <span class="font-normal">(optional)</span></label>
                    <select id="sos-category" x-model="category" @change="saveCategory()" :disabled="saving"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm dark:border-slate-600 dark:bg-slate-800">
                        <option value="" disabled>Select a category</option>
                        @foreach (\App\Models\SosAlert::CATEGORIES as $category)
                            <option>{{ $category }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs" aria-live="polite" x-text="saving ? 'Saving…' : categoryError ? 'Category was not saved.' : alert?.category ? 'Category shared.' : ''"></p>
                    <button type="button" x-show="categoryError" @click="saveCategory()" class="py-1 underline">Retry category</button>
                </div>
            </div>
            <div class="border-t border-slate-200 pt-3 text-sm dark:border-slate-700">
                @if (preg_match('/^\+?\d{3,15}$/', $dial))
                    <a href="tel:{{ $dial }}" class="block rounded-xl bg-blue-700 px-3 py-3 text-center font-semibold text-white">Call campus security · {{ $phone }}</a>
                @else
                    <p>If you need immediate help, contact campus security by phone or radio.</p>
                @endif
            </div>
        </div>
    </dialog>
</div>
