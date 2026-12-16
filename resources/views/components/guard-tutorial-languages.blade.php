<div role="group" :aria-label="copy.language" class="grid grid-cols-3 gap-1 rounded-lg bg-blue-50 p-1 dark:bg-slate-800">
    @foreach (['en' => 'English', 'tl' => 'Tagalog', 'ceb' => 'Bisaya'] as $locale => $label)
        <button type="button" lang="{{ $locale }}" @click="chooseLanguage('{{ $locale }}')"
                :aria-pressed="language === '{{ $locale }}'"
                :class="language === '{{ $locale }}' ? 'bg-white text-blue-800 shadow-sm ring-1 ring-blue-100 dark:bg-blue-700 dark:text-white dark:ring-blue-500' : 'text-slate-600 hover:text-blue-800 dark:text-slate-300 dark:hover:text-white'"
                class="min-h-10 rounded-md px-1 text-sm font-semibold transition">
            {{ $label }}
        </button>
    @endforeach
</div>
