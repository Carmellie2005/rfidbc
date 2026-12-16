<div class="grid gap-3 p-3 lg:hidden">
    @forelse ($recentIncidents as $incident)
        @php
            $incidentTime = $incident->incident_at?->timezone(config('app.timezone'));
        @endphp
        <article class="min-w-0 rounded-md border border-blue-100 p-3">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-blue-950">{{ $incident->category }}</p>
                    <p class="mt-1 truncate text-xs text-slate-500">{{ $incident->checkpoint?->name ?? 'Unassigned' }}</p>
                </div>
                <span class="shrink-0 whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::incidentStatus($incident->status) }}">
                    {{ str($incident->status)->replace('_', ' ')->title() }}
                </span>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <span class="inline-flex whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::priority($incident->priority) }}">
                    {{ \App\Support\PatrolChecklist::priorityLabel($incident->priority) }}
                </span>
                <span class="text-xs text-slate-500">{{ $incidentTime?->format('M d, Y h:i A') ?? 'Not recorded' }}</span>
            </div>
        </article>
    @empty
        <div class="rounded-md border border-blue-100 px-5 py-8 text-center text-slate-500">No incidents submitted.</div>
    @endforelse
</div>

<div class="hidden overflow-x-auto lg:block">
    <table class="w-full min-w-[56rem] divide-y divide-blue-100 text-sm">
        <thead class="bg-blue-50/70 text-left text-xs font-extrabold uppercase text-blue-800">
            <tr>
                <th class="whitespace-nowrap px-5 py-3">Category</th>
                <th class="whitespace-nowrap px-5 py-3">Location</th>
                <th class="whitespace-nowrap px-5 py-3">Priority</th>
                <th class="whitespace-nowrap px-5 py-3">Status</th>
                <th class="whitespace-nowrap px-5 py-3">Reported</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-blue-50">
            @forelse ($recentIncidents as $incident)
                @php
                    $incidentTime = $incident->incident_at?->timezone(config('app.timezone'));
                @endphp
                <tr>
                    <td class="px-5 py-4 font-medium text-slate-900">{{ $incident->category }}</td>
                    <td class="px-5 py-4 text-slate-600">{{ $incident->checkpoint?->name ?? 'Unassigned' }}</td>
                    <td class="px-5 py-4">
                        <span class="inline-flex whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::priority($incident->priority) }}">
                            {{ \App\Support\PatrolChecklist::priorityLabel($incident->priority) }}
                        </span>
                    </td>
                    <td class="px-5 py-4">
                        <span class="inline-flex whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ \App\Support\StatusBadge::incidentStatus($incident->status) }}">
                            {{ str($incident->status)->replace('_', ' ')->title() }}
                        </span>
                    </td>
                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ $incidentTime?->format('M d, Y h:i A') ?? 'Not recorded' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-5 py-8 text-center text-slate-500">No incidents submitted.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
