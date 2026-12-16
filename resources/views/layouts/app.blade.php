<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>SLSU BC Patrol</title>
        <x-favicon />

        <script>
            (() => {
                const theme = localStorage.getItem('theme');
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (theme === 'dark' || (! theme && prefersDark)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            })();
        </script>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700,800&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @if (Auth::user()?->role === 'guard' && ! Auth::user()->must_change_password && Auth::user()->guardProfile)
            <script src="/patrol-sync.js?v=1" data-patrol-owner="{{ Auth::id() }}/{{ Auth::user()->guardProfile->id }}"></script>
        @endif
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-full overflow-x-hidden font-sans antialiased lg:h-full lg:overflow-hidden">
        @php
            $user = Auth::user();
            $role = $user->role ?? 'admin';
            $isSupervisor = $role === 'admin';
            $isGuard = $role === 'guard';
            $userIsOnline = $user?->last_seen_at?->greaterThanOrEqualTo(now()->subMinutes((int) config('duty_roster.online_timeout_minutes', 3)));
            $requiresGuardPasswordChange = $isGuard && (bool) $user?->must_change_password;
            $guardWelcomeName = $isGuard
                ? trim(\Illuminate\Support\Str::of($user?->name ?: 'there')->before(' ')->toString())
                : null;
            $guardWelcomeName = filled($guardWelcomeName) ? $guardWelcomeName : 'there';
            $roleLabel = $role === 'admin' ? 'Supervisor' : ucfirst($role);
            $today = now()->timezone('Asia/Manila');
            $todayLabel = $today->format('l, F d, Y');
            $calendarWeekday = [
                1 => 'M',
                2 => 'TU',
                3 => 'W',
                4 => 'TH',
                5 => 'F',
                6 => 'SA',
                7 => 'SU',
            ][$today->dayOfWeekIso];
            $calendarDay = $today->format('d');
            $calendarMonth = strtoupper($today->format('M'));
            $currentTime = $today->format('h:i:s A');
            $currentShortTime = $today->format('h:i A');
            $accountIconPath = $isSupervisor
                ? 'images/user-icons/supervisor-account.png'
                : 'images/user-icons/guard-account.png';
            $accountFallbackPhotoUrl = asset($accountIconPath);
            $accountPhotoUrl = $user?->profile_photo_path
                && \Illuminate\Support\Facades\Storage::disk('public')->exists($user->profile_photo_path)
                ? asset('storage/'.$user->profile_photo_path)
                : $accountFallbackPhotoUrl;
            $notificationCount = \App\Support\NotificationFeed::unreadCountFor($user);
            $notificationPreviewLimit = \App\Support\NotificationFeed::DROPDOWN_LIMIT;
            $notificationItems = \App\Support\NotificationFeed::unreadItemsFor($user, $notificationPreviewLimit);
            $webPushPublicKey = config('webpush.vapid.public_key');
            $canUseWebPush = $isSupervisor && filled($webPushPublicKey);
        @endphp

        <div
            x-data="{
                sidebarOpen: false,
                sidebarCollapsed: window.innerWidth >= 1024 && window.localStorage.getItem('slsu-bc-patrol-sidebar-collapsed') === 'true',
                notificationsOpen: false,
                pageBusy: false,
                setSidebarCollapsed(value) {
                    this.sidebarCollapsed = value;
                    window.localStorage.setItem('slsu-bc-patrol-sidebar-collapsed', String(value));
                },
                markPageBusy(event) {
                    if (event.defaultPrevented || event.target?.dataset?.skipGlobalLoader === 'true') {
                        return;
                    }

                    const form = event.target;
                    const method = (form?.getAttribute('method') || 'GET').toUpperCase();

                    if (method === 'GET') {
                        return;
                    }

                    this.pageBusy = true;
                },
            }"
            x-on:submit="markPageBusy($event)"
            x-on:open-notifications-modal.window="notificationsOpen = true"
            x-on:keydown.escape.window="notificationsOpen = false"
            class="app-viewport bg-blue-50/60 dark:bg-slate-950 lg:overflow-hidden"
        >
            <div
                x-show="pageBusy"
                x-cloak
                x-transition.opacity.duration.150ms
                class="fixed inset-0 z-[90] flex items-center justify-center bg-white/75 px-4 backdrop-blur-md dark:bg-slate-950/80"
            >
                <x-brand-spinner dots class="brand-spinner-floating text-blue-950 dark:text-blue-100">
                    Loading
                    <x-slot name="description">Please wait a moment.</x-slot>
                </x-brand-spinner>
            </div>

            <x-logout-confirmation />

            <div x-data="presenceHeartbeat({ url: @js(route('presence.heartbeat')) })" class="hidden" aria-hidden="true"></div>

            @if ($requiresGuardPasswordChange)
                <div
                    x-data="{ ready: false }"
                    x-init="$nextTick(() => ready = true)"
                    x-show="ready"
                    x-cloak
                    x-transition.opacity.duration.200ms
                    class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="temporary-password-title"
                >
                    <section
                        x-show="ready"
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 translate-y-3 scale-[0.98]"
                        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                        class="mobile-scroll-area max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto rounded-md border border-blue-100 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900"
                    >
                        <div class="border-b border-blue-100 px-4 py-4 dark:border-slate-800">
                            <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">Welcome</p>
                            <h2 id="temporary-password-title" class="mt-1 text-lg font-semibold text-blue-950 dark:text-white">Hi, {{ $guardWelcomeName }}!</h2>
                            <p class="mt-1 text-sm leading-5 text-slate-600 dark:text-slate-300">Before you continue, set your own password for this guard account.</p>
                        </div>

                        <form method="POST" action="{{ route('password.temporary.update') }}" data-skip-global-loader="true" class="space-y-3 px-4 py-4">
                            @csrf
                            @method('put')

                            <p class="rounded-md border border-blue-100 bg-blue-50/60 px-3 py-2 text-xs font-medium text-slate-600 dark:border-blue-400/25 dark:bg-blue-950/35 dark:text-slate-300">
                                Use 8+ characters and keep it private.
                            </p>

                            <div class="space-y-3">
                                <div>
                                    <x-input-label for="temporary_password_password" :value="__('New Password')" class="sr-only" />
                                    <x-password-input id="temporary_password_password" name="password" placeholder="{{ __('New Password') }}" autocomplete="new-password" :required="true" :autofocus="true" show-label="Show new password" hide-label="Hide new password" class="h-11 text-sm" />
                                    <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="temporary_password_password_confirmation" :value="__('Confirm Password')" class="sr-only" />
                                    <x-password-input id="temporary_password_password_confirmation" name="password_confirmation" placeholder="{{ __('Confirm Password') }}" autocomplete="new-password" :required="true" show-label="Show confirm password" hide-label="Hide confirm password" class="h-11 text-sm" />
                                    <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
                                </div>
                            </div>

                            <x-primary-button class="h-11 w-full justify-center">{{ __('Save Password') }}</x-primary-button>
                        </form>
                    </section>
                </div>
            @endif

            @include('layouts.navigation')

            @if ($isGuard && $user->guardProfile?->status === 'active')
                @include('system.sos.guard')
            @endif

            <div
                class="app-content-shell flex min-h-0 flex-col lg:h-full lg:pl-72"
                :class="sidebarCollapsed ? 'lg:!pl-16' : 'lg:!pl-72'"
            >
                <header class="sticky top-0 z-30 shrink-0 border-b border-blue-100 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
                    <div class="mx-auto flex min-h-[4rem] max-w-7xl items-center justify-between gap-2 py-2 pl-16 pr-3 sm:gap-4 sm:px-6 lg:px-8">
                        <div
                            class="flex min-w-0 items-center gap-3"
                            x-data="{
                                timeNow: @js($currentTime),
                                shortTimeNow: @js($currentShortTime),
                                updateTime() {
                                    const currentDate = new Date();

                                    this.timeNow = new Intl.DateTimeFormat('en-US', {
                                        hour: '2-digit',
                                        minute: '2-digit',
                                        second: '2-digit',
                                        hour12: true,
                                        timeZone: 'Asia/Manila'
                                    }).format(currentDate);
                                    this.shortTimeNow = new Intl.DateTimeFormat('en-US', {
                                        hour: '2-digit',
                                        minute: '2-digit',
                                        hour12: true,
                                        timeZone: 'Asia/Manila'
                                    }).format(currentDate);
                                },
                                init() {
                                    this.updateTime();
                                    setInterval(() => this.updateTime(), 1000);
                                }
                            }"
                        >
                            <div
                                class="inline-flex h-12 w-11 shrink-0 flex-col overflow-hidden rounded-lg border border-blue-100 bg-blue-50 text-center shadow-sm dark:border-slate-700 dark:bg-slate-800"
                                title="{{ $todayLabel }}"
                                aria-label="{{ $todayLabel }}"
                            >
                                <span class="bg-blue-700 px-1 py-0.5 text-[0.58rem] font-bold uppercase leading-tight tracking-wide text-white dark:bg-blue-600">{{ $calendarWeekday }}</span>
                                <span class="flex flex-1 items-center justify-center text-base font-extrabold leading-none text-blue-950 dark:text-white">{{ $calendarDay }}</span>
                                <span class="pb-1 text-[0.52rem] font-bold uppercase leading-none tracking-wide text-slate-500 dark:text-slate-300">{{ $calendarMonth }}</span>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Today</p>
                                <p class="truncate font-mono text-xs font-semibold text-blue-950 dark:text-blue-100 lg:text-base">
                                    <span class="lg:hidden" x-text="shortTimeNow">{{ $currentShortTime }}</span>
                                    <span class="hidden lg:inline" x-text="timeNow">{{ $currentTime }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                            <div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
                                <div>
                                    <button
                                        type="button"
                                        class="relative inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200/70 bg-white text-slate-700 shadow-sm transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-800 focus:outline-none focus-visible:border-blue-200 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 focus-visible:ring-offset-blue-50 dark:border-slate-700/60 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-blue-500/45 dark:hover:bg-slate-800 dark:focus-visible:border-blue-500/45 dark:focus-visible:ring-offset-slate-950"
                                        aria-label="Open notifications"
                                        x-on:click.stop="open = ! open"
                                    >
                                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="M15 17H9m9-6a6 6 0 0 0-12 0c0 3-1 4.5-2 6h16c-1-1.5-2-3-2-6Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            <path d="M10 20a2 2 0 0 0 4 0" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                        </svg>
                                        @if ($notificationCount > 0)
                                            <span class="absolute -right-1 -top-1 inline-flex min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 py-0.5 text-[11px] font-bold leading-none text-white ring-2 ring-white dark:ring-slate-900">
                                                {{ $notificationCount > 99 ? '99+' : $notificationCount }}
                                            </span>
                                        @endif
                                    </button>
                                </div>

                                <div
                                    x-show="open"
                                    x-cloak
                                    x-transition.opacity.duration.150ms
                                    class="fixed inset-0 z-[60] bg-slate-950/45 sm:hidden"
                                    x-on:click="open = false"
                                    aria-hidden="true"
                                ></div>

                                <section
                                    x-show="open"
                                    x-cloak
                                    x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0 sm:scale-95"
                                    x-transition:enter-end="opacity-100 sm:scale-100"
                                    x-transition:leave="transition ease-in duration-100"
                                    x-transition:leave-start="opacity-100 sm:scale-100"
                                    x-transition:leave-end="opacity-0 sm:scale-95"
                                    class="fixed inset-x-3 top-20 z-[70] flex max-h-[min(78dvh,32rem)] flex-col overflow-hidden rounded-lg bg-white shadow-2xl ring-1 ring-black/5 dark:bg-slate-900 sm:absolute sm:inset-auto sm:end-0 sm:top-full sm:mt-2 sm:h-auto sm:max-h-[calc(100vh-5rem)] sm:w-96 sm:rounded-md sm:ring-black sm:ring-opacity-5"
                                    x-on:click.outside="open = false"
                                    aria-label="Notifications"
                                >
                                    <div class="shrink-0 border-b border-blue-100 px-3 py-3 dark:border-slate-800 sm:px-4">
                                        <div class="flex items-start justify-between gap-3">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Notifications</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                                    @if ($notificationCount > $notificationPreviewLimit)
                                                        Latest {{ $notificationPreviewLimit }} of {{ $notificationCount }} unread alerts
                                                    @else
                                                        {{ $notificationCount }} unread {{ \Illuminate\Support\Str::plural('alert', $notificationCount) }}
                                                    @endif
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                @if ($notificationCount > 0)
                                                    <form method="POST" action="{{ route('notifications.read-all') }}">
                                                        @csrf
                                                        <button type="submit" class="inline-flex h-8 items-center justify-center rounded-md border border-blue-200 px-2.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-slate-700 dark:text-blue-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900">
                                                            Mark all read
                                                        </button>
                                                    </form>
                                                @endif
                                                <button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-blue-100 text-slate-700 transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900 sm:hidden" x-on:click="open = false" aria-label="Close notifications">
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                        <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    @if ($canUseWebPush)
                                        <div
                                            x-data="webPushManager({
                                                publicKey: @js($webPushPublicKey),
                                                subscribeUrl: @js(route('push-subscriptions.store')),
                                                unsubscribeUrl: @js(route('push-subscriptions.destroy')),
                                            })"
                                            x-init="init()"
                                            class="shrink-0 border-b border-blue-100 px-3 py-2.5 dark:border-slate-800 sm:px-4"
                                        >
                                            <div class="flex items-center justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="text-xs font-semibold text-slate-800 dark:text-slate-100">Browser Push</p>
                                                    <p class="mt-0.5 text-[11px] leading-4 text-slate-500 dark:text-slate-400" x-text="message"></p>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="inline-flex h-8 shrink-0 items-center justify-center rounded-md border px-2.5 text-xs font-semibold transition focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus:ring-offset-slate-900"
                                                    x-bind:class="enabled ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-950/35 dark:text-emerald-200' : 'border-blue-200 text-blue-700 hover:bg-blue-50 dark:border-slate-700 dark:text-blue-200 dark:hover:bg-slate-800'"
                                                    x-bind:disabled="busy || enabled || ! supported"
                                                    x-on:click="enable()"
                                                    x-text="buttonLabel()"
                                                ></button>
                                            </div>
                                        </div>
                                    @endif

                                    <div class="mobile-scroll-area min-h-0 flex-1 overflow-y-auto border-b border-blue-100 dark:border-slate-800">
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
                                    </div>

                                    <div class="shrink-0 px-3 py-3 sm:px-4">
                                        <a href="{{ route('notifications.index') }}" data-skip-global-loader="true" x-on:click.prevent="open = false; $dispatch('open-notifications-modal')" class="inline-flex w-full items-center justify-center rounded-md bg-blue-700 px-3 py-2 text-sm font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                                            View all notifications
                                        </a>
                                    </div>
                                </section>
                            </div>

                            <x-theme-toggle />

                            <x-dropdown align="right" width="56" contentClasses="bg-white py-2 dark:bg-slate-900">
                                <x-slot name="trigger">
                                    <button
                                        type="button"
                                        class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200/70 bg-white text-slate-700 shadow-sm transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-800 focus:outline-none focus-visible:border-blue-200 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 focus-visible:ring-offset-blue-50 dark:border-slate-700/60 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-blue-500/45 dark:hover:bg-slate-800 dark:focus-visible:border-blue-500/45 dark:focus-visible:ring-offset-slate-950"
                                        aria-label="Open profile menu"
                                    >
                                        <span class="relative inline-flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-blue-50 ring-1 ring-blue-100 dark:bg-slate-800 dark:ring-slate-700">
                                            <img
                                                src="{{ $accountPhotoUrl }}"
                                                alt="{{ $roleLabel }} profile photo"
                                                onerror="this.onerror=null; this.src='{{ $accountFallbackPhotoUrl }}';"
                                                class="h-full w-full object-cover"
                                            >
                                            @if ($isGuard || $isSupervisor)
                                                <span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full {{ $userIsOnline ? 'bg-emerald-500' : 'bg-slate-400' }} ring-2 ring-white dark:ring-slate-900" title="{{ $userIsOnline ? 'Online' : 'Offline' }}" aria-label="{{ $userIsOnline ? 'Online' : 'Offline' }}"></span>
                                            @endif
                                        </span>
                                    </button>
                                </x-slot>

                                <x-slot name="content">
                                    <div class="flex items-center gap-3 border-b border-blue-100 px-4 py-3 dark:border-slate-800">
                                        <span class="relative inline-flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-blue-50 ring-1 ring-blue-100 dark:bg-slate-800 dark:ring-slate-700">
                                            <img
                                                src="{{ $accountPhotoUrl }}"
                                                alt="{{ $roleLabel }} profile photo"
                                                onerror="this.onerror=null; this.src='{{ $accountFallbackPhotoUrl }}';"
                                                class="h-full w-full object-cover"
                                            >
                                            @if ($isGuard || $isSupervisor)
                                                <span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full {{ $userIsOnline ? 'bg-emerald-500' : 'bg-slate-400' }} ring-2 ring-white dark:ring-slate-900" title="{{ $userIsOnline ? 'Online' : 'Offline' }}" aria-label="{{ $userIsOnline ? 'Online' : 'Offline' }}"></span>
                                            @endif
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ Auth::user()->name }}</p>
                                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ Auth::user()->email }}</p>
                                        </div>
                                    </div>

                                    <x-dropdown-link :href="route('profile.edit')">
                                        Profile Settings
                                    </x-dropdown-link>

                                    <x-dropdown-link :href="route('logout')" x-on:click.prevent="$dispatch('open-logout-confirmation')">
                                        Log Out
                                    </x-dropdown-link>
                                </x-slot>
                            </x-dropdown>
                        </div>
                    </div>
                </header>

                @if ($isSupervisor && ! request()->routeIs('sos.index'))
                    <div x-data="sosMonitor(@js(route('sos.active', ['summary' => 1], false)))"
                         x-on:visibilitychange.document="!document.hidden && refresh()" x-on:online.window="refresh()"
                         class="sticky top-16 z-20 shrink-0 print:hidden" role="alert">
                        <a x-cloak x-show="count || stale" href="{{ route('sos.index') }}"
                           class="flex items-center justify-center gap-3 px-4 py-2.5 text-center text-sm font-semibold text-white"
                           :class="count ? 'bg-red-700' : 'bg-amber-800'">
                            <span x-text="stale ? 'SOS updates interrupted' : count + (count === 1 ? ' active SOS alert' : ' active SOS alerts')"></span>
                            <span class="underline underline-offset-2">Review SOS</span>
                        </a>
                    </div>
                @endif

                <!-- Page Heading -->
                @if (isset($header))
                    <header class="shrink-0 border-b border-blue-100 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endif

                <!-- Page Content -->
                <main class="app-scroll-main mobile-scroll-area system-page-transition min-w-0 flex-1">
                    {{ $slot }}
                    @if ($isGuard)
                        <div class="h-20 print:hidden" aria-hidden="true"></div>
                    @endif
                </main>
            </div>

            <div
                x-show="notificationsOpen"
                x-cloak
                x-transition.opacity.duration.150ms
                class="fixed inset-0 z-[80] bg-slate-950/45"
                x-on:click="notificationsOpen = false"
                aria-hidden="true"
            ></div>

            <section
                x-show="notificationsOpen"
                x-cloak
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-3 sm:translate-x-4 sm:translate-y-0"
                x-transition:enter-end="opacity-100 translate-y-0 sm:translate-x-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0 sm:translate-x-0"
                x-transition:leave-end="opacity-0 translate-y-3 sm:translate-x-4 sm:translate-y-0"
                class="fixed inset-0 z-[85] flex flex-col bg-white shadow-2xl dark:bg-slate-900 sm:inset-y-4 sm:left-auto sm:right-4 sm:w-[min(34rem,calc(100vw-2rem))] sm:rounded-md"
                role="dialog"
                aria-modal="true"
                aria-label="All notifications"
            >
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-blue-100 px-4 py-3 dark:border-slate-800">
                    <div class="min-w-0">
                        <h2 class="truncate text-base font-semibold text-blue-950 dark:text-blue-100">All Notifications</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $notificationCount }} unread {{ \Illuminate\Support\Str::plural('alert', $notificationCount) }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <a href="{{ route('notifications.index') }}" class="hidden whitespace-nowrap text-xs font-semibold text-blue-700 hover:text-blue-900 dark:text-blue-200 dark:hover:text-blue-100 sm:inline-flex">
                            Open page
                        </a>
                        <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-blue-100 text-slate-700 transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900" x-on:click="notificationsOpen = false" aria-label="Close notifications modal">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                            </svg>
                        </button>
                    </div>
                </div>
                <iframe
                    x-bind:src="notificationsOpen ? '{{ route('notifications.index', ['embedded' => 1]) }}' : 'about:blank'"
                    title="All notifications"
                    class="min-h-0 flex-1 border-0 bg-blue-50/60 dark:bg-slate-950"
                ></iframe>
            </section>

        </div>
    </body>
</html>
