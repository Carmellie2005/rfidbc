<nav aria-label="Report type" class="flex gap-5 border-b border-blue-100 text-sm font-semibold print:hidden dark:border-slate-700">
    @foreach (['reports.index' => 'Patrol Reports', 'reports.turnover.index' => 'Shift Turnover Reports'] as $name => $label)
        @php($active = $name === 'reports.index' ? request()->routeIs($name) : request()->routeIs('reports.turnover.*'))
        <a href="{{ route($name) }}" @if($active) aria-current="page" @endif
           @class(['border-b-2 pb-3', 'border-blue-700 text-blue-700 dark:border-blue-400 dark:text-blue-300' => $active,
                   'border-transparent text-slate-600 hover:text-blue-700 dark:text-slate-300' => !$active])>{{ $label }}</a>
    @endforeach
</nav>
