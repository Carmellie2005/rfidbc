<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('reports.turnover.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">&larr; Shift Turnover Reports</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-blue-950">{{ $report->reference() }}</h2>
            </div>
            <a href="{{ route('reports.turnover.pdf', $report) }}" data-skip-global-loader="true" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Download {{ $report->approved_at ? 'PDF' : 'Draft PDF' }}</a>
        </div>
    </x-slot>

    @php
        $date = fn ($value) => $value->copy()->timezone($data['timezone'])->format('M j, Y, g:i A');
        $panel = 'rounded-lg border border-blue-100 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900';
        $preview = route('reports.turnover.pdf', ['report' => $report, 'preview' => 1, 'v' => $report->revision]);
    @endphp
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-5 sm:px-6 sm:py-8 lg:px-8">
        @if (session('status'))
            <p role="status" class="rounded-md bg-emerald-50 p-4 text-sm font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p role="alert" class="rounded-md bg-rose-50 p-4 text-sm font-medium text-rose-800 dark:bg-rose-950 dark:text-rose-200">{{ $errors->first() }}</p>
        @endif
        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-5">
                <section class="{{ $panel }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-lg font-semibold text-blue-950">Duty summary</h3>
                        @include('system.reports.turnover.status')
                    </div>
                    <p class="mt-2 text-sm font-semibold text-slate-800">{{ $date($report->starts_at) }} &ndash; {{ $date($report->ends_at) }}</p>
                    <p class="mt-1 text-xs text-slate-500">Generated {{ $date($report->generated_at) }} ({{ $data['timezone'] }}). All figures reflect the records at generation.</p>
                    <dl class="mt-5 grid gap-3 sm:grid-cols-3">
                        @foreach (['outgoing' => 'Outgoing guard', 'evening' => 'Evening duty', 'incoming' => 'Incoming guard'] as $key => $label)
                            <div>
                                <dt class="text-xs font-medium text-slate-600">{{ $label }}</dt>
                                <dd class="mt-1 break-words text-sm font-semibold text-blue-950">{{ $data[$key] ?: 'Not assigned' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <dl class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-5">
                        @foreach (['total' => 'Patrol logs', 'valid' => 'Valid', 'incomplete' => 'Incomplete', 'suspicious' => 'Suspicious', 'invalid' => 'Invalid'] as $key => $label)
                            <div class="rounded-md bg-blue-50 p-3 dark:bg-slate-800">
                                <dt class="text-xs text-slate-600">{{ $label }}</dt>
                                <dd class="mt-1 text-xl font-semibold text-blue-950">{{ $data[$key] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <details class="mt-5">
                        <summary class="cursor-pointer text-sm font-semibold text-blue-700">Preview PDF</summary>
                        <a class="my-3 inline-block text-sm text-blue-700 underline" href="{{ $preview }}" target="_blank" rel="noopener">Open PDF in a new tab</a>
                        <iframe title="Shift report PDF" src="{{ $preview }}" loading="lazy" class="hidden h-[42rem] w-full rounded-md border border-blue-100 md:block"></iframe>
                    </details>
                </section>
                <section class="{{ $panel }}">
                    <h3 class="font-semibold text-blue-950">Checkpoint activity</h3>
                    <table class="mt-3 w-full text-left text-sm">
                        <thead><tr class="text-xs text-slate-600"><th class="py-2">Checkpoint</th><th class="px-2">Logs</th><th class="px-2">Valid</th><th class="text-right">Last scan</th></tr></thead>
                        <tbody class="text-slate-700">
                            @forelse ($data['checkpoints'] as $row)
                                <tr class="border-t border-blue-100 dark:border-slate-700">
                                    <td class="break-words py-2.5 [overflow-wrap:anywhere]">{{ $row['name'] }}</td>
                                    <td class="px-2">{{ $row['total'] }}</td><td class="px-2">{{ $row['valid'] }}</td>
                                    <td class="text-right">{{ $row['last'] ?: 'No scan' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4">No checkpoints recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>
                <section class="{{ $panel }}">
                    <h3 class="font-semibold text-blue-950">Incidents ({{ count($data['incidents']) }}) and SOS alerts ({{ count($data['alerts']) }})</h3>
                    <p class="mb-4 mt-1 text-sm text-slate-600">{{ $data['open_incidents'] }} open {{ Str::plural('incident', $data['open_incidents']) }} &middot; {{ $data['open_alerts'] }} unresolved SOS {{ Str::plural('alert', $data['open_alerts']) }}</p>
                    @foreach (['incidents' => 'Incident', 'alerts' => 'SOS'] as $group => $label)
                        @foreach ($data[$group] as $item)
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-blue-100 py-3 text-sm dark:border-slate-700">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-slate-800">{{ $item['category'] }}{{ !empty($item['checkpoint']) ? ' / '.$item['checkpoint'] : '' }}</p>
                                    <p class="mt-1 text-xs text-slate-600">{{ $label }} #{{ $item['id'] }} &middot; {{ $item['time'] }}</p>
                                </div>
                                <span class="text-slate-600">{{ ucfirst(str_replace('_', ' ', $item['status'])) }}</span>
                            </div>
                        @endforeach
                    @endforeach
                </section>
            </div>
            <section class="{{ $panel }} min-w-0 xl:sticky xl:top-5">
                @if ($report->approved_at)
                    <h3 class="font-semibold text-blue-950">Approved and archived</h3>
                    <p class="mt-2 break-words text-sm text-slate-600">{{ $report->approver_name }} &middot; {{ $date($report->approved_at) }}</p>
                    <h4 class="mt-5 text-sm font-semibold text-slate-800">Supervisor remarks</h4>
                    <p class="mt-2 whitespace-pre-wrap break-words text-sm text-slate-700">{{ $report->remarks ?? 'No remarks recorded.' }}</p>
                    <p class="mt-5 text-xs text-slate-600">This approved copy is read-only.</p>
                @else
                    <h3 class="font-semibold text-blue-950">Supervisor review</h3>
                    <p class="mt-2 text-sm text-slate-600">Check the shift summary and add any follow-up instructions. Your remarks will appear in the PDF.</p>
                    <form method="POST" class="mt-5" action="{{ route('reports.turnover.remarks', $report) }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $report->revision }}">
                        <label for="remarks" class="text-sm font-semibold text-slate-800">Remarks (optional)</label>
                        <textarea id="remarks" name="remarks" maxlength="1500" rows="5" class="mt-2 block w-full rounded-md border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">{{ old('remarks', $report->remarks) }}</textarea>
                        <button type="submit" class="mt-3 w-full rounded-md border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">Save Remarks</button>
                        <p class="mb-3 mt-6 text-xs leading-5 text-slate-600">Approval saves these remarks and locks the PDF in the supervisor archive. No email will be sent.</p>
                        <button type="submit" formaction="{{ route('reports.turnover.approve', $report) }}"
                                onclick="return confirm('Approve this report and archive the PDF with your current remarks? This cannot be undone.')"
                                class="w-full rounded-md bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Approve &amp; Archive</button>
                    </form>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
