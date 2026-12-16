@props(['firstTime' => false])

@php
    $guide = [
        'storageKey' => 'guard-tutorial-language-' . auth()->id(),
        'completeUrl' => $firstTime ? route('guard.tutorial.complete', [], false) : null,
        'translations' => [
            'en' => Lang::get('guard_tutorial', [], 'en'),
            'tl' => Lang::get('guard_tutorial', [], 'tl'),
            'ceb' => Lang::get('guard_tutorial', [], 'ceb'),
        ],
    ];

    // Capture dimensions followed by the arrow center (percent) and rotation (degrees).
    $screens = [
        'start' => [732, 492, 52, 40, 180],
        'rfid' => [620, 278, 13, 76, 0],
        'selfie' => [616, 404, 23, 85, 0],
        'checklist' => [756, 510, 8, 86, 270],
        'incident' => [740, 424, 28, 65, 180],
        'sos' => [716, 460, 87, 60, 90],
        'offline' => [716, 304, 65, 20, 0],
        'trouble' => [620, 278, 13, 76, 0],
    ];
@endphp

<div x-data="guardTutorial(@js($guide))" :lang="language" x-cloak>
    {{ $slot }}

    <template x-teleport="body">
        <div :class="guardGuideOpen ? 'flex' : 'hidden'" x-cloak :lang="language"
             @unless ($firstTime) @keydown.escape="closeGuide()" @endunless
             class="sos-clearance fixed inset-0 z-[125] items-center justify-center overflow-hidden overscroll-contain bg-slate-950/65 backdrop-blur-sm sm:p-4">
            <section role="dialog" aria-labelledby="guard-tutorial-title"
                     class="flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden bg-white text-slate-900 shadow-2xl dark:bg-slate-900 dark:text-white rounded-xl max-sm:h-full sm:rounded-2xl">
                <div class="shrink-0 border-b border-blue-100 px-4 py-3 dark:border-slate-700 sm:px-6">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-blue-700 dark:text-blue-300">
                                <span x-text="copy.step"></span> <span x-text="index + 1"></span> / <span x-text="topics.length"></span>
                            </p>
                            <h2 id="guard-tutorial-title" tabindex="-1" x-ref="guideTitle" x-text="lesson.title"
                                class="mt-1 text-lg font-bold leading-tight text-blue-950 outline-none dark:text-white"></h2>
                        </div>
                        @unless ($firstTime)
                            <button type="button" @click="closeGuide()" :aria-label="copy.close" :title="copy.close"
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700">
                                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                    <path d="M6 6l12 12M18 6 6 18"/>
                                </svg>
                            </button>
                        @endunless
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-blue-100 dark:bg-slate-700" role="progressbar"
                         :aria-label="copy.step" aria-valuemin="1" :aria-valuemax="topics.length" :aria-valuenow="index + 1">
                        <div class="h-full rounded-full bg-blue-700 transition-all dark:bg-blue-400" :style="{width: ((index + 1) / topics.length * 100) + '%'}"></div>
                    </div>
                </div>

                <div x-ref="guideBody" class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain px-4 py-3 sm:flex-auto sm:space-y-4 sm:px-6 sm:py-4">
                    <x-guard-tutorial-languages />
                    <figure class="pointer-events-none select-none rounded-xl border border-blue-100 bg-blue-50/70 px-3 py-2 sm:py-3 dark:border-slate-700 dark:bg-slate-800">
                        <figcaption x-text="copy.example" class="mb-1 text-center text-xs font-semibold text-slate-600 dark:text-slate-300"></figcaption>
                        @foreach ($screens as $topic => [$width, $height, $left, $top, $rotation])
                            <div x-show="topics[index] === '{{ $topic }}'" class="relative mx-auto max-w-[18rem] sm:max-w-xs overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-slate-200">
                                <img src="{{ asset('images/guard-guide/' . $topic . '.png') }}" width="{{ $width }}" height="{{ $height }}"
                                     :alt="copy.lessons.{{ $topic }}.alt" class="block h-auto w-full">
                                <svg aria-hidden="true" viewBox="0 0 40 32" class="absolute w-[12%] drop-shadow-md"
                                     style="left: {{ $left }}%; top: {{ $top }}%; transform: translate(-50%, -50%) rotate({{ $rotation }}deg)">
                                    <path d="M2 10h17V2l19 14-19 14v-8H2z" fill="#f59e0b" stroke="white" stroke-width="2.5" stroke-linejoin="round"/>
                                </svg>
                            </div>
                        @endforeach
                    </figure>

                    <ol class="space-y-2 text-sm leading-5 text-slate-700 sm:space-y-3 sm:leading-6 dark:text-slate-200">
                        <template x-for="(instruction, i) in lesson.instructions" :key="i">
                            <li class="flex items-start gap-2 sm:gap-3">
                                <span aria-hidden="true" x-text="i + 1" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-50 text-xs font-bold text-blue-800 dark:bg-blue-950 dark:text-blue-200"></span>
                                <span x-text="instruction"></span>
                            </li>
                        </template>
                    </ol>
                </div>

                <div class="shrink-0 border-t border-blue-100 px-4 py-3 dark:border-slate-700 sm:px-6">
                    <p x-show="failed" role="alert" x-text="copy.error" class="mb-3 text-sm font-semibold text-red-700 dark:text-red-300"></p>
                    <div class="grid grid-cols-2 gap-3">
                        <button type="button" @click="goTo(index - 1)" :disabled="index === 0 || saving" x-text="copy.previous"
                                class="min-h-11 rounded-lg border border-blue-200 text-sm font-bold text-blue-700 hover:bg-blue-50 disabled:opacity-40 dark:border-slate-600 dark:text-blue-200 dark:hover:bg-slate-800"></button>
                        <button type="button" @click="next()" :disabled="saving" x-text="saving ? copy.saving : (last ? copy.done : copy.next)"
                                class="min-h-11 rounded-lg bg-blue-700 text-sm font-bold text-white hover:bg-blue-800 disabled:opacity-60"></button>
                    </div>
                </div>
            </section>
        </div>
    </template>
</div>
