<x-app-layout>
    @php
        $topicIcons = [
            'start' => 'M12 6C9 4 5 4 2 5v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1Zm0 0v14',
            'rfid' => 'M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m13-5v3a2 2 0 0 1-2 2h-3M7 8h10v8H7zM7 11h10',
            'selfie' => 'M4 6h3l2-3h6l2 3h3a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2ZM16 13a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
            'checklist' => 'M8 4H5v17h14V4h-3M8 2h8v5H8zM8 14l3 3 5-6',
            'incident' => 'M12 3 2 21h20L12 3Zm0 7v4m0 3v.2',
            'sos' => 'M5 18v-5a7 7 0 0 1 14 0v5M3 21h18M12 2v1M3 5l1 1m17-1-1 1M9 13a3 3 0 0 1 3-3',
            'offline' => 'M3 3l18 18M2 9a16 16 0 0 1 4-2m4-1a16 16 0 0 1 12 3M5 13a11 11 0 0 1 5-2m6 1a10 10 0 0 1 3 1M8 17a6 6 0 0 1 8 0m-4 3h.01',
            'trouble' => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM9 9a3 3 0 1 1 5 2c-1 1-2 1-2 3m0 3v.1',
        ];
    @endphp

    <x-guard-tutorial>
        <div class="mx-auto max-w-5xl space-y-4 px-4 py-4 sm:space-y-5 sm:px-6 sm:py-8 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 lang="en" class="text-xl font-bold text-blue-950 dark:text-white sm:text-2xl">Tutorial &amp; Help</h1>
                <a href="{{ route('patrol.scan') }}" class="inline-flex min-h-10 items-center gap-1 text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">
                    <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 12H4m7-7-7 7 7 7"/>
                    </svg>
                    <span x-text="copy.back"></span>
                </a>
            </div>

            <div class="grid items-center gap-2 rounded-xl border border-blue-100 bg-white p-2 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-[1fr_auto] sm:gap-6 sm:p-4">
                <x-guard-tutorial-languages />
                <button type="button" @click="openAt(0, $el)" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-blue-700 px-5 text-sm font-bold text-white hover:bg-blue-800">
                    <svg aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 4v6h6M3 10a9 9 0 1 1 2 8"/>
                    </svg>
                    <span x-text="copy.replay"></span>
                </button>
            </div>

            <section aria-labelledby="tutorial-topics">
                <h2 id="tutorial-topics" x-text="copy.topics" class="mb-3 text-base font-bold text-blue-950 dark:text-white"></h2>
                <div class="grid grid-cols-2 gap-2.5 sm:gap-3 md:grid-cols-4">
                    @foreach ($topicIcons as $key => $path)
                        <button type="button" @click="openAt(topics.indexOf('{{ $key }}'), $el)"
                                class="system-card-transition flex flex-col gap-2 rounded-xl border border-blue-100 bg-white p-2.5 sm:gap-3 text-left shadow-sm hover:border-blue-400 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-blue-400 sm:p-4">
                            <span class="flex w-full items-center justify-between">
                                <span @class([
                                    'flex h-8 w-8 items-center justify-center rounded-lg sm:h-9 sm:w-9',
                                    'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300' => $key === 'sos',
                                    'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => $key !== 'sos',
                                ])>
                                    <svg aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5" stroke="currentColor" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="{{ $path }}"/>
                                    </svg>
                                </span>
                                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4 text-slate-400" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m9 6 6 6-6 6"/>
                                </svg>
                            </span>
                            <span x-text="copy.lessons.{{ $key }}.title" class="text-sm font-bold leading-5 text-slate-900 dark:text-white"></span>
                        </button>
                    @endforeach
                </div>
            </section>

            <p x-text="copy.urgent" class="rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-sm leading-5 text-red-900 sm:leading-6 dark:border-red-900 dark:bg-red-950/40 dark:text-red-100"></p>
        </div>
    </x-guard-tutorial>
</x-app-layout>
