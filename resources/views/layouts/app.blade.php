<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50 antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', config('app.name', 'Construction Client Tracker'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $authUser = auth()->user();

    $allNavItems = [
        [
            'label'  => 'Dashboard',
            'module' => 'dashboard',
            'route'  => 'home',
            'active' => request()->routeIs('home'),
            'icon'   => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
        ],
        [
            'label'  => 'New Entry',
            'module' => 'entries',
            'route'  => 'entries.create',
            'active' => request()->routeIs('entries.create'),
            'icon'   => 'M12 4v16m8-8H4',
        ],
        [
            'label'  => 'CSV Import',
            'module' => 'entries',
            'route'  => 'entries.imports.index',
            'active' => request()->routeIs('entries.imports.*'),
            'icon'   => 'M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4',
        ],
        [
            'label'  => 'All Entries',
            'module' => 'entries',
            'route'  => 'entries.index',
            'active' => request()->routeIs('entries.index', 'entries.show', 'entries.edit'),
            'icon'   => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2',
        ],
        [
            'label'  => 'Sales Manager',
            'module' => 'sales_manager',
            'route'  => 'sales-manager.index',
            'active' => request()->routeIs('sales-manager.*'),
            'icon'   => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
        ],
        [
            'label'  => 'Calling System',
            'module' => 'calling_system',
            'url'    => route('calling-system.index'),
            'active' => request()->routeIs('calling-system.*'),
            'icon'   => 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z',
        ],
        [
            'label'  => 'Visit in Person',
            'module' => 'visit_in_person',
            'url'    => route('sections.index', ['section' => 'visit-in-person']),
            'active' => request()->routeIs('sections.*') && request()->route('section') === 'visit-in-person',
            'icon'   => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z',
        ],
        [
            'label'  => 'Wait for Dev',
            'module' => 'wait_for_development',
            'url'    => route('sections.index', ['section' => 'wait-for-development']),
            'active' => request()->routeIs('sections.*') && request()->route('section') === 'wait-for-development',
            'icon'   => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
        ],
        [
            'label'  => 'Future Clients',
            'module' => 'future_clients',
            'url'    => route('sections.index', ['section' => 'future']),
            'active' => request()->routeIs('sections.*') && request()->route('section') === 'future',
            'icon'   => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6',
        ],
        [
            'label'  => 'Trashed',
            'module' => 'trashed',
            'url'    => route('sections.index', ['section' => 'trashed']),
            'active' => request()->routeIs('sections.*') && request()->route('section') === 'trashed',
            'icon'   => 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16',
        ],
        [
            'label'  => 'CPE Settings',
            'module' => 'cpe_settings',
            'url'    => route('cpe.index'),
            'active' => request()->routeIs('cpe.*'),
            'icon'   => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
        ],
    ];

    $navLiveItems = array_values(array_filter(
        $allNavItems,
        fn (array $item) => ! $authUser || $authUser->canAccessModule($item['module'])
    ));

    if ($authUser && $authUser->isAdmin()) {
        $navLiveItems[] = [
            'label'  => 'Users & Access',
            'route'  => 'users.index',
            'active' => request()->routeIs('users.*'),
            'icon'   => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
        ];
    }

    $brandUrl = $authUser ? $authUser->firstAccessibleUrl() : route('home');
@endphp
<body class="h-full text-slate-900" x-data="{ mobileNavOpen: false }">
    <div class="min-h-full flex">
        {{-- Desktop Sidebar --}}
        <aside class="hidden lg:flex lg:w-64 lg:flex-col lg:fixed lg:inset-y-0 bg-slate-900 text-slate-200 border-r border-slate-800">
            <a href="{{ $brandUrl }}" class="flex items-center gap-3 h-16 px-5 border-b border-slate-800 hover:bg-slate-800/40 transition">
                <div class="w-10 h-10 rounded-xl bg-brand-600 flex items-center justify-center text-white font-bold text-sm shadow-sm">
                    CCT
                </div>
                <div class="min-w-0">
                    <div class="text-base font-bold text-white truncate">Client Tracker</div>
                    <div class="text-xs text-slate-400">v2 Suite</div>
                </div>
            </a>

            <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto text-[0.95rem]">
                @foreach ($navLiveItems as $item)
                    <a href="{{ $item['url'] ?? route($item['route']) }}"
                       class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ $item['active'] ? 'bg-brand-600 text-white shadow-xs' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                        </svg>
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </nav>

            @if ($authUser)
                <div class="p-3.5 border-t border-slate-800 bg-slate-950/40">
                    <div class="flex items-center justify-between gap-2">
                        <a href="{{ route('account.password.edit') }}"
                           title="My Account & Change Password"
                           class="min-w-0 flex-1 rounded-lg px-2 py-1 -mx-2 -my-1 hover:bg-slate-800/80 transition {{ request()->routeIs('account.password.*') ? 'bg-slate-800/80' : '' }}">
                            <div class="text-sm font-semibold text-white truncate">{{ $authUser->display_name }}</div>
                            <div class="text-[11px] text-slate-400 truncate flex items-center gap-1">
                                <span>{{ $authUser->isAdmin() ? 'Administrator' : ($authUser->username ?: 'Team Member') }}</span>
                                <span>&middot;</span>
                                <span class="text-brand-400">Password</span>
                            </div>
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    title="Sign out"
                                    class="inline-flex items-center gap-1 rounded-lg bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white px-2.5 py-1.5 text-xs font-semibold transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span>Out</span>
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        </aside>

        {{-- Mobile Drawer --}}
        <div x-show="mobileNavOpen" x-cloak class="fixed inset-0 z-50 lg:hidden">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="mobileNavOpen = false"></div>
            <div class="fixed inset-y-0 left-0 w-72 max-w-[85vw] bg-slate-900 text-slate-200 flex flex-col shadow-xl">
                <div class="flex items-center justify-between h-16 px-5 border-b border-slate-800">
                    <a href="{{ $brandUrl }}" @click="mobileNavOpen = false" class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-brand-600 flex items-center justify-center text-white font-bold text-xs">CCT</div>
                        <span class="text-sm font-semibold text-white">Client Tracker v2</span>
                    </a>
                    <button type="button" @click="mobileNavOpen = false" class="p-2 text-slate-400 hover:text-white rounded-lg cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto text-[0.95rem]">
                    @foreach ($navLiveItems as $item)
                        <a href="{{ $item['url'] ?? route($item['route']) }}" @click="mobileNavOpen = false"
                           class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ $item['active'] ? 'bg-brand-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
                @if ($authUser)
                    <div class="p-4 border-t border-slate-800 flex items-center justify-between gap-2">
                        <a href="{{ route('account.password.edit') }}" @click="mobileNavOpen = false" class="min-w-0 flex-1 hover:opacity-90">
                            <div class="text-sm font-semibold text-white truncate">{{ $authUser->display_name }}</div>
                            <div class="text-xs text-brand-400 truncate">Change Password</div>
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    class="rounded-lg bg-slate-800 hover:bg-rose-600 text-slate-200 hover:text-white px-3 py-1.5 text-xs font-semibold transition cursor-pointer">
                                Sign Out
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </div>

        {{-- Main Column --}}
        <div class="flex-1 flex flex-col lg:pl-64 min-w-0">
            <header class="sticky top-0 z-30 h-16 bg-white/90 backdrop-blur-md border-b border-slate-200 px-4 sm:px-6 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" @click="mobileNavOpen = true"
                            class="lg:hidden p-2 -ml-2 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded-lg cursor-pointer">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900 truncate">
                        @yield('heading', 'Dashboard')
                    </h1>
                </div>

                <div class="flex items-center gap-2">
                    @yield('header-actions')
                </div>
            </header>

            <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
                @if (session('status'))
                    <div class="mb-6 rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm font-medium text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
