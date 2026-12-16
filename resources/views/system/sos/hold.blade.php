<button type="button"
    class="sos-hold relative flex min-h-14 items-center justify-center gap-2 overflow-hidden bg-red-700 px-4 py-2 font-bold text-white shadow-lg ring-2 ring-white hover:bg-red-800 focus-visible:outline focus-visible:outline-4 focus-visible:outline-blue-500 {{ $floating ? 'rounded-full' : 'w-full rounded-xl' }}"
    :class="{ 'is-holding': holding }"
    :aria-label="alert || failed || sending ? 'View SOS status' : 'Hold for 2 seconds to send SOS. Tap for options.'"
    @pointerdown="begin($event)" @pointermove="checkHold($event)" @pointerup="cancel()" @pointercancel="cancel()" @lostpointercapture="cancel()"
    @keydown.space.prevent="begin($event)" @keyup.space.prevent="cancel(); open()"
    @keydown.enter.prevent="begin($event)" @keyup.enter.prevent="cancel(); open()"
    @contextmenu.prevent @blur="cancel()" @click="open()">
    <svg class="relative h-6 w-6 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true" stroke="currentColor" stroke-width="2" stroke-linecap="round">
        <path d="M5 18v-5a7 7 0 0 1 14 0v5M3 21h18M12 2v1M3 5l1 1m17-1-1 1M9 13a3 3 0 0 1 3-3"/>
    </svg>
    @if ($floating)
        <span class="relative text-left leading-none">
            <span class="block text-base tracking-wide">SOS</span>
            <span class="block text-[0.68rem] font-semibold" x-text="label">Hold 2s</span>
        </span>
    @else
        <span class="relative" x-text="holding ? 'Keep holding…' : 'Hold 2 seconds to send SOS'"></span>
    @endif
</button>
