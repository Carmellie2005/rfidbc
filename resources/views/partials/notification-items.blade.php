@forelse ($notificationItems as $item)
    <div class="border-b border-blue-50 last:border-b-0 dark:border-slate-800">
        <div class="flex items-start gap-3 px-3 py-2.5 transition hover:bg-blue-50 dark:hover:bg-slate-800 sm:px-4 sm:py-3">
            <a href="{{ $item['href'] }}" class="min-w-0 flex-1 focus:outline-none">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">{{ $item['type'] }}</p>
                <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $item['title'] }}</p>
                <p class="mt-1 max-h-10 overflow-hidden text-xs leading-5 text-slate-500 dark:text-slate-400">{{ $item['body'] }}</p>
                @if ($item['time_label'] !== 'Not recorded')
                    <p class="mt-2 text-xs font-medium text-slate-400">
                        {{ $item['time_label'] }}
                        @if ($item['relative_time'])
                            <span class="text-slate-300 dark:text-slate-600">|</span>
                            {{ $item['relative_time'] }}
                        @endif
                    </p>
                @endif
            </a>
            <div class="flex shrink-0 flex-col items-end gap-2">
                <span class="rounded-full bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700 ring-1 ring-blue-200 dark:bg-blue-950 dark:text-blue-200 dark:ring-blue-800">
                    {{ $item['badge'] }}
                </span>
                <form method="POST" action="{{ route('notifications.read') }}">
                    @csrf
                    <input type="hidden" name="type" value="{{ $item['read_type'] }}">
                    <input type="hidden" name="id" value="{{ $item['read_id'] }}">
                    <button type="submit" class="text-xs font-semibold text-slate-500 underline underline-offset-2 transition hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:text-slate-400 dark:hover:text-blue-200 dark:focus:ring-offset-slate-900">
                        Mark as read
                    </button>
                </form>
            </div>
        </div>
    </div>
@empty
    <div class="flex items-center justify-center px-4 py-8 text-center">
        <div>
            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">No alerts right now</p>
            <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">New incident reports and patrol alerts will appear here.</p>
        </div>
    </div>
@endforelse
