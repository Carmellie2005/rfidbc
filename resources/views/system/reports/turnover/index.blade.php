<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-blue-950">Reports</h2>
        <p class="mt-1 text-sm text-blue-600">Daily shift summaries for supervisor review and download</p>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-5 sm:px-6 sm:py-8 lg:px-8">
        @include('system.reports.tabs')

        <section class="overflow-hidden rounded-lg border border-blue-100 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <div class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5">
                <div>
                    <h3 class="text-lg font-semibold text-blue-950">Shift turnover reports</h3>
                    <p class="mt-1 text-sm text-slate-600">Generated daily at {{ $generationTime }} ({{ config('duty_roster.timezone') }}) for the previous 24-hour duty period.</p>
                </div>
                <a href="{{ route('reports.turnover.index', ['status' => 'pending']) }}" class="rounded-md bg-blue-50 px-3 py-2 text-sm font-semibold text-blue-800 hover:underline dark:bg-slate-800 dark:text-blue-200">{{ $pending }} pending review</a>
            </div>
            <form method="GET" action="{{ route('reports.turnover.index') }}" class="grid gap-3 p-5 sm:flex sm:flex-wrap sm:items-end">
                <label class="min-w-0 text-sm font-semibold text-slate-700">Duty start date
                    <input type="date" name="date" value="{{ request('date') }}" class="mt-1 block w-full min-w-0 rounded-md border-slate-300 text-sm font-normal">
                </label>
                <label class="text-sm font-semibold text-slate-700">Status
                    <select name="status" class="mt-1 block w-full rounded-md border-slate-300 text-sm font-normal">
                        <option value="">All reports</option>
                        <option value="pending" @selected(request('status') === 'pending')>Pending review</option>
                        <option value="archived" @selected(request('status') === 'archived')>Archived</option>
                    </select>
                </label>
                <div class="flex items-center gap-4">
                    <button type="submit" class="rounded-md bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Filter</button>
                    <a href="{{ route('reports.turnover.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">Reset</a>
                </div>
            </form>

            <div class="hidden grid-cols-[1.2fr_1.4fr_1.3fr_1fr_1fr] gap-4 border-t border-blue-100 bg-blue-50 px-5 py-3 text-xs font-semibold uppercase tracking-wide text-slate-600 lg:grid dark:border-slate-700 dark:bg-slate-800">
                <span>Duty date</span><span>Outgoing guard</span><span>Shift activity</span><span>Status</span><span class="text-right">Actions</span>
            </div>
            @forelse ($reports as $report)
                @php($data = $report->snapshot)
                <article class="grid gap-3 border-t border-blue-100 px-5 py-4 text-sm lg:grid-cols-[1.2fr_1.4fr_1.3fr_1fr_1fr] lg:items-center lg:gap-4 dark:border-slate-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="font-semibold text-blue-950">{{ \Illuminate\Support\Carbon::parse($report->duty_date)->format('M j, Y') }}</h4>
                            <p class="mt-1 text-xs text-slate-500">{{ $report->reference() }}</p>
                        </div>
                        <div class="lg:hidden">@include('system.reports.turnover.status')</div>
                    </div>
                    <p class="break-words font-semibold text-slate-800"><span class="font-normal text-slate-500 lg:hidden">Outgoing guard &middot; </span>{{ $data['outgoing'] ?: 'Not assigned' }}</p>
                    <div class="text-slate-600">
                        <p>{{ $data['valid'] }} of {{ $data['total'] }} logs valid</p>
                        <p class="mt-1 text-xs">{{ count($data['incidents']) }} {{ Str::plural('incident', count($data['incidents'])) }} &middot; {{ count($data['alerts']) }} SOS</p>
                    </div>
                    <div class="hidden lg:block">@include('system.reports.turnover.status')</div>
                    <div class="flex items-center gap-3 lg:justify-end">
                        <a href="{{ route('reports.turnover.show', $report) }}" class="rounded-md border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">{{ $report->approved_at ? 'View' : 'Review' }}</a>
                        <a href="{{ route('reports.turnover.pdf', $report) }}" data-skip-global-loader="true" class="text-sm font-semibold text-blue-700 hover:underline" aria-label="Download {{ $report->filename() }}">PDF</a>
                    </div>
                </article>
            @empty
                <div class="border-t border-blue-100 p-8 text-center text-sm text-slate-600">
                    {{ request()->filled('date') || request()->filled('status') ? 'No reports match these filters.' : 'Your first report will appear here after the next scheduled turnover.' }}
                </div>
            @endforelse
            @if ($reports->total())
                <x-pagination-panel :paginator="$reports" label="shift reports" class="border-t border-blue-100 px-5 py-3" />
            @endif
        </section>
    </div>
</x-app-layout>
