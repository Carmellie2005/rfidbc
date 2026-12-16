@php
    $isSupervisor = Auth::user()->role === 'admin';
    $guardIsOnline = ! $isSupervisor
        && Auth::user()->last_seen_at?->greaterThanOrEqualTo(now()->subMinutes((int) config('duty_roster.online_timeout_minutes', 3)));
    $homeRoute = $isSupervisor ? route('dashboard') : route('patrol.scan');
    $guardSidebarProfile = $isSupervisor ? null : Auth::user()->guardProfile;
    $guardSidebarFullName = trim($guardSidebarProfile?->name ?? Auth::user()->name);
    $guardSidebarNameParts = preg_split('/\s+/', $guardSidebarFullName) ?: [];
    $guardSidebarDisplayName = $guardSidebarFullName;

    if (count($guardSidebarNameParts) > 1) {
        $firstInitial = strtoupper(substr($guardSidebarNameParts[0], 0, 1));
        $lastName = $guardSidebarNameParts[count($guardSidebarNameParts) - 1];
        $guardSidebarDisplayName = trim($lastName.' '.$firstInitial.'.');
    }

    $guardSidebarEmployeeNo = $guardSidebarProfile?->employee_no ?? 'Account only';
    $guardSidebarFallbackPhotoUrl = asset('images/user-icons/guard-account.png');
    $guardSidebarPhotoUrl = Auth::user()->profile_photo_path
        && \Illuminate\Support\Facades\Storage::disk('public')->exists(Auth::user()->profile_photo_path)
        ? asset('storage/'.Auth::user()->profile_photo_path)
        : $guardSidebarFallbackPhotoUrl;

    $linkClasses = fn ($active) => $active
        ? 'flex items-center gap-3 rounded-lg bg-blue-100 px-3 py-2.5 text-sm font-semibold text-blue-800 shadow-sm dark:bg-blue-950 dark:text-blue-100'
        : 'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold text-slate-600 hover:bg-blue-50 hover:text-blue-800 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-blue-100';

    $navIcon = fn ($icon, $class = 'h-5 w-5 shrink-0') => new \Illuminate\Support\HtmlString(match ($icon) {
        'reports' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 3v18h17M9 16v-5m5 5V5m5 11V9"/></svg>',
        'dashboard' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 13h7V4H4v9Zm0 7h7v-5H4v5Zm9 0h7v-9h-7v9Zm0-11h7V4h-7v5Z" fill="currentColor" /></svg>',
        'users' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M16 18c0-2.2-1.8-4-4-4s-4 1.8-4 4M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM20 18c0-1.7-1-3.1-2.4-3.7M17 6.2a2.8 2.8 0 0 1 0 5.6M4 18c0-1.7 1-3.1 2.4-3.7M7 6.2a2.8 2.8 0 0 0 0 5.6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        'checkpoints' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 21s6-5.2 6-11a6 6 0 1 0-12 0c0 5.8 6 11 6 11Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" /><path d="M12 12.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4Z" stroke="currentColor" stroke-width="2" /></svg>',
        'patrols' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 18.5c2.5 1.5 5.5 1.5 8 0 2.8-1.7 3.2-5.1.9-7.1L9.1 6.3C7.2 4.7 8.3 2 10.8 2H18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M17 2h1.5A2.5 2.5 0 0 1 21 4.5V6M6 22a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        'incidents' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 4.2 2.7 17.4A2 2 0 0 0 4.4 20h15.2a2 2 0 0 0 1.7-2.6L13.7 4.2a2 2 0 0 0-3.4 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        'sos' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 18v-5a7 7 0 0 1 14 0v5M3 21h18M12 2v1M3 5l1 1m17-1-1 1M9 13a3 3 0 0 1 3-3"/></svg>',
        'scan' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 5h5v5H5V5Zm9 0h5v5h-5V5ZM5 14h5v5H5v-5Zm10 1h4m-4 4h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        'readers' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 9.5h8v5H5v-5Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" /><path d="M7.5 17h3M7.5 7h3M16 8c1.3 1.2 1.3 4.8 0 6M19 5c3 3.4 3 10.6 0 14" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>',
        'storage' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" /><path d="M7 8h10M7 12h6M7 16h3" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>',
        'audit' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 4h8l3 3v13H5V4h3Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" /><path d="M16 4v4h3M8.5 11h7M8.5 14h7M8.5 17h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>',
        'profile' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 21a8 8 0 0 0-16 0M12 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        'evidence' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" stroke="currentColor" stroke-width="2" /><circle cx="8.5" cy="9" r="1.5" fill="currentColor" /><path d="m5 17 4.5-4 3 2.5 2.5-2 4 3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        'help' => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" /><path d="M9.75 9a2.25 2.25 0 1 1 3.75 1.67c-.85.7-1.5 1.13-1.5 2.58M12 16.75h.01" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>',
        default => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 7.5A2.5 2.5 0 0 1 7.5 5h9A2.5 2.5 0 0 1 19 7.5v9a2.5 2.5 0 0 1-2.5 2.5h-9A2.5 2.5 0 0 1 5 16.5v-9Z" stroke="currentColor" stroke-width="2" /><path d="M8.5 9.5h7m-7 5h7" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>',
    });

    $collapsedLinkClasses = fn ($active) => $active
        ? 'group relative inline-flex h-10 w-10 items-center justify-center rounded-lg bg-blue-100 text-blue-800 shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:ring-offset-white dark:bg-blue-950 dark:text-blue-100 dark:focus:ring-offset-slate-900'
        : 'group relative inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-600 transition hover:bg-blue-50 hover:text-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:ring-offset-white dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-blue-100 dark:focus:ring-offset-slate-900';

    $collapsedItems = $isSupervisor
        ? [
            ['label' => 'Dashboard', 'href' => route('dashboard'), 'icon' => 'dashboard', 'active' => request()->routeIs('dashboard')],
            ['label' => 'SOS Alerts', 'href' => route('sos.index'), 'icon' => 'sos', 'active' => request()->routeIs('sos.index')],
            ['label' => 'Guards', 'href' => route('guards.index'), 'icon' => 'users', 'active' => request()->routeIs('guards.*')],
            ['label' => 'Checkpoints', 'href' => route('checkpoints.index'), 'icon' => 'checkpoints', 'active' => request()->routeIs('checkpoints.*')],
            ['label' => 'Patrol Logs', 'href' => route('patrol-logs.index'), 'icon' => 'patrols', 'active' => request()->routeIs('patrol-logs.*')],
            ['label' => 'Device Diagnostics', 'href' => route('readers.index'), 'icon' => 'readers', 'active' => request()->routeIs('readers.*')],
            ['label' => 'Incidents', 'href' => route('incidents.index'), 'icon' => 'incidents', 'active' => request()->routeIs('incidents.*')],
            ['label' => 'Reports', 'href' => route('reports.index'), 'icon' => 'reports', 'active' => request()->routeIs('reports.*')],
            ['label' => 'Storage & Backups', 'href' => route('storage-monitor.index'), 'icon' => 'storage', 'active' => request()->routeIs('storage-monitor.*')],
            ['label' => 'Audit Trail', 'href' => route('audit-logs.index'), 'icon' => 'audit', 'active' => request()->routeIs('audit-logs.*')],
        ]
        : [
            ['label' => 'Scan Checkpoint', 'href' => route('patrol.scan'), 'icon' => 'scan', 'active' => request()->routeIs('patrol.scan')],
            ['label' => 'My Patrol Logs', 'href' => route('patrol-logs.index'), 'icon' => 'patrols', 'active' => request()->routeIs('patrol-logs.*')],
            ['label' => 'My Evidence', 'href' => route('patrol.evidence'), 'icon' => 'evidence', 'active' => request()->routeIs('patrol.evidence')],
            ['label' => 'Tutorial & Help', 'href' => route('guard.quick-help'), 'icon' => 'help', 'active' => request()->routeIs('guard.quick-help')],
            ['label' => 'Profile', 'href' => route('profile.edit'), 'icon' => 'profile', 'active' => request()->routeIs('profile.edit')],
        ];
@endphp

<nav aria-label="System navigation" :inert="guardGuideOpen">
    <button
        type="button"
        x-show="! sidebarOpen"
        class="fixed left-3 top-3 z-50 inline-flex h-10 w-10 items-center justify-center rounded-lg border border-blue-100 bg-white text-slate-900 shadow-sm hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:ring-offset-blue-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-950 lg:hidden"
        @click="sidebarOpen = true"
        aria-label="{{ $isSupervisor ? 'Open sidebar' : 'Open guard menu' }}"
    >
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
        </svg>
    </button>

    <div
        x-show="sidebarCollapsed"
        style="display: none;"
        class="fixed inset-y-0 left-0 z-40 hidden w-16 flex-col items-center border-r border-blue-100 bg-white px-2 py-5 dark:border-slate-800 dark:bg-slate-900 lg:flex"
    >
        <button
            type="button"
            class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-blue-100 bg-white text-slate-900 shadow-sm hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:ring-offset-blue-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-950"
            @click="setSidebarCollapsed(false)"
            aria-label="Open sidebar"
        >
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            </svg>
        </button>

        <div class="sidebar-scroll-area mt-6 flex w-full flex-1 flex-col items-center gap-2 overflow-y-auto pb-4">
            @foreach ($collapsedItems as $item)
                <a href="{{ $item['href'] }}" class="{{ $collapsedLinkClasses($item['active']) }}" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}">
                    {!! $navIcon($item['icon']) !!}
                    <span class="pointer-events-none absolute left-full z-50 ml-3 hidden whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-xs font-semibold text-white shadow-lg group-hover:block group-focus-visible:block dark:bg-slate-100 dark:text-slate-950">
                        {{ $item['label'] }}
                    </span>
                </a>
            @endforeach
        </div>
    </div>

    <div
        x-show="sidebarOpen"
        style="display: none;"
        class="fixed inset-0 z-40 bg-slate-950/40 lg:hidden"
        @click="sidebarOpen = false"
        aria-hidden="true"
    ></div>

    @unless ($isSupervisor)
        <section
            x-show="sidebarOpen"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            class="fixed inset-x-3 top-16 z-50 overflow-hidden rounded-lg border border-blue-100 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900 sm:left-4 sm:right-auto sm:w-80"
            aria-label="Guard menu"
        >
            <div class="flex items-center justify-between border-b border-blue-100 px-4 py-3 dark:border-slate-700">
                <div>
                    <p class="text-sm font-bold text-slate-900 dark:text-slate-100">Guard Menu</p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Choose an action</p>
                </div>
                <button
                    type="button"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    @click="sidebarOpen = false"
                    aria-label="Close guard menu"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <div class="space-y-1 p-2">
                <a href="{{ route('patrol.scan') }}" class="{{ $linkClasses(request()->routeIs('patrol.scan')) }}" @click="sidebarOpen = false">
                    {!! $navIcon('scan') !!}
                    <span>Scan Checkpoint</span>
                </a>
                <a href="{{ route('patrol-logs.index') }}" class="{{ $linkClasses(request()->routeIs('patrol-logs.*')) }}" @click="sidebarOpen = false">
                    {!! $navIcon('patrols') !!}
                    <span>My Patrol Logs</span>
                </a>
                <a href="{{ route('patrol.evidence') }}" class="{{ $linkClasses(request()->routeIs('patrol.evidence')) }}" @click="sidebarOpen = false">
                    {!! $navIcon('evidence') !!}
                    <span>My Evidence</span>
                </a>
                <a href="{{ route('guard.quick-help') }}" class="{{ $linkClasses(request()->routeIs('guard.quick-help')) }}" @click="sidebarOpen = false">
                    {!! $navIcon('help') !!}
                    <span>Tutorial &amp; Help</span>
                </a>
                <a href="{{ route('profile.edit') }}" class="{{ $linkClasses(request()->routeIs('profile.*')) }}" @click="sidebarOpen = false">
                    {!! $navIcon('profile') !!}
                    <span>Profile</span>
                </a>
            </div>
        </section>
    @endunless

    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-[min(18rem,calc(100vw-1.25rem))] -translate-x-full flex-col border-r border-blue-100 bg-white shadow-xl dark:border-slate-800 dark:bg-slate-900 lg:w-72 lg:translate-x-0 lg:shadow-none @unless ($isSupervisor) hidden lg:flex @endunless"
        :class="{
            '!translate-x-0': sidebarOpen,
            'lg:!translate-x-0': ! sidebarCollapsed,
            'lg:!-translate-x-full': sidebarCollapsed
        }"
    >
        <div class="sidebar-brand-soft flex h-20 items-center justify-between border-b border-blue-100 px-5 dark:border-slate-800">
            <a href="{{ $homeRoute }}" class="flex min-w-0 flex-1 items-center gap-3" aria-label="SLSU BC Patrol dashboard" @click="sidebarOpen = false">
                <x-application-logo class="h-14 w-14 shrink-0" />
                <span class="min-w-0 leading-tight">
                    <span class="block text-sm font-bold text-blue-950 dark:text-blue-100">SLSU BC Patrol</span>
                    <span class="block text-xs font-medium text-blue-500 dark:text-blue-300">Security Monitoring</span>
                </span>
            </a>

            <button
                type="button"
                class="ml-3 inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-blue-100 bg-white text-slate-900 shadow-sm hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:ring-offset-blue-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-950"
                @click="window.innerWidth >= 1024 ? setSidebarCollapsed(true) : sidebarOpen = false"
                aria-label="Toggle sidebar"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                </svg>
            </button>
        </div>

        <div class="sidebar-scroll-area flex flex-1 flex-col overflow-y-auto px-4 py-5">
            <div class="space-y-1">
                <p class="px-3 text-xs font-semibold uppercase tracking-wide text-slate-400">Main</p>
                @if ($isSupervisor)
                    <a href="{{ route('dashboard') }}" class="{{ $linkClasses(request()->routeIs('dashboard')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('dashboard') !!}
                        <span>Dashboard</span>
                    </a>
                @endif

                @unless ($isSupervisor)
                    <a href="{{ route('patrol.scan') }}" class="{{ $linkClasses(request()->routeIs('patrol.scan')) }}" @click="sidebarOpen = false">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M5 5h5v5H5V5Zm9 0h5v5h-5V5ZM5 14h5v5H5v-5Zm10 1h4m-4 4h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span>Scan Checkpoint</span>
                    </a>

                    <a href="{{ route('patrol-logs.index') }}" class="{{ $linkClasses(request()->routeIs('patrol-logs.*')) }}" @click="sidebarOpen = false">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M7 3h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2" />
                            <path d="M8.5 8h7M8.5 12h7M8.5 16h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                        </svg>
                        <span>My Patrol Logs</span>
                    </a>

                    <a href="{{ route('patrol.evidence') }}" class="{{ $linkClasses(request()->routeIs('patrol.evidence')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('evidence') !!}
                        <span>My Evidence</span>
                    </a>

                    <a href="{{ route('guard.quick-help') }}" class="{{ $linkClasses(request()->routeIs('guard.quick-help')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('help') !!}
                        <span>Tutorial &amp; Help</span>
                    </a>
                @endunless
            </div>

            @if ($isSupervisor)
                <div class="mt-6 space-y-3">
                    <p class="px-3 text-xs font-semibold uppercase tracking-wide text-slate-400">Management</p>

                    <a href="{{ route('guards.index') }}" class="{{ $linkClasses(request()->routeIs('guards.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('users') !!}
                        <span>Guard Profiles</span>
                    </a>

                    <a href="{{ route('checkpoints.index') }}" class="{{ $linkClasses(request()->routeIs('checkpoints.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('checkpoints') !!}
                        <span>Checkpoints</span>
                    </a>

                </div>
            @endif

            @unless ($isSupervisor)
                <div class="mt-6 space-y-1">
                    <p class="px-3 text-xs font-semibold uppercase tracking-wide text-slate-400">Account</p>
                    <a href="{{ route('profile.edit') }}" class="{{ $linkClasses(request()->routeIs('profile.edit')) }}" @click="sidebarOpen = false">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M20 21a8 8 0 0 0-16 0M12 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span>Profile</span>
                    </a>
                </div>

                <div class="mt-auto pt-6">
                    <div class="rounded-md border border-blue-100 bg-blue-50/70 p-3 shadow-sm dark:border-slate-700 dark:bg-slate-800/70">
                        <div class="grid grid-cols-[2.5rem_minmax(0,1fr)] items-center gap-2 rounded-md border border-blue-100 bg-white p-2 dark:border-slate-700 dark:bg-slate-900">
                            <span class="relative inline-flex h-10 w-10 items-center justify-center overflow-hidden rounded-full bg-blue-50 ring-1 ring-blue-100 dark:bg-slate-800 dark:ring-slate-700">
                                <img src="{{ $guardSidebarPhotoUrl }}" alt="{{ $guardSidebarFullName }} profile photo" onerror="this.onerror=null; this.src='{{ $guardSidebarFallbackPhotoUrl }}';" class="h-full w-full object-cover">
                                <span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full {{ $guardIsOnline ? 'bg-emerald-500' : 'bg-slate-400' }} ring-2 ring-white dark:ring-slate-900" title="{{ $guardIsOnline ? 'Online' : 'Offline' }}" aria-label="{{ $guardIsOnline ? 'Online' : 'Offline' }}"></span>
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-xs font-bold text-slate-900 dark:text-slate-100" title="{{ $guardSidebarFullName }}">{{ $guardSidebarDisplayName }}</p>
                                <p class="truncate text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $guardSidebarEmployeeNo }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            @endunless

            @if ($isSupervisor)
                <div class="mt-6 space-y-3">
                    <p class="px-3 text-xs font-semibold uppercase tracking-wide text-slate-400">Monitoring</p>

                    <a href="{{ route('sos.index') }}" class="{{ $linkClasses(request()->routeIs('sos.index')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('sos', 'h-5 w-5 shrink-0 text-red-600 dark:text-red-400') !!}
                        <span>SOS Alerts</span>
                    </a>

                    <a href="{{ route('patrol-logs.index') }}" class="{{ $linkClasses(request()->routeIs('patrol-logs.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('patrols') !!}
                        <span>Patrol Logs</span>
                    </a>

                    <div x-data="{ incidentMenuOpen: @js(request()->routeIs('incidents.*')) }" class="space-y-1">
                        <button
                            type="button"
                            class="{{ $linkClasses(request()->routeIs('incidents.*')) }} w-full justify-between"
                            @click="incidentMenuOpen = ! incidentMenuOpen"
                            :aria-expanded="incidentMenuOpen.toString()"
                            aria-controls="supervisor-incident-submenu"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                {!! $navIcon('incidents') !!}
                                <span>Incident Reports</span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 transition-transform duration-150" :class="incidentMenuOpen ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>

                        <div id="supervisor-incident-submenu" x-show="incidentMenuOpen" x-cloak x-transition.origin.top class="space-y-1 pl-8">
                            <a href="{{ route('incidents.index') }}" class="{{ $linkClasses(request()->routeIs('incidents.index')) }}" @click="sidebarOpen = false">
                                <span>All Incident Reports</span>
                            </a>
                            <a href="{{ route('incidents.create') }}" class="{{ $linkClasses(request()->routeIs('incidents.create')) }}" @click="sidebarOpen = false">
                                <span>Supervisor Report</span>
                            </a>
                        </div>
                    </div>

                @if ($isSupervisor)
                    <a href="{{ route('readers.index') }}" class="{{ $linkClasses(request()->routeIs('readers.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('readers') !!}
                        <span>Device Diagnostics</span>
                    </a>

                    <a href="{{ route('storage-monitor.index') }}" class="{{ $linkClasses(request()->routeIs('storage-monitor.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('storage') !!}
                        <span>Storage &amp; Backups</span>
                    </a>

                    <a href="{{ route('reports.index') }}" class="{{ $linkClasses(request()->routeIs('reports.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('reports') !!}
                        <span>Reports</span>
                    </a>

                    <a href="{{ route('audit-logs.index') }}" class="{{ $linkClasses(request()->routeIs('audit-logs.*')) }}" @click="sidebarOpen = false">
                        {!! $navIcon('audit') !!}
                        <span>Audit Trail</span>
                    </a>

                @endif
                </div>
            @endif
        </div>
    </aside>
</nav>
