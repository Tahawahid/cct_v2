@extends('layouts.app')

@section('title', 'Dashboard — Construction Client Tracker v2')
@section('heading', 'Command Dashboard')

@section('header-actions')
    <a href="{{ route('calling-system.index', ['lane' => 'ready']) }}"
       class="hidden sm:inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-emerald-700 shadow-xs transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
        </svg>
        <span>Start Calling</span>
        @if ($kpis['ready_to_call'] > 0)
            <span class="rounded-full bg-emerald-800/70 px-2 py-0.5 text-xs font-bold">{{ $kpis['ready_to_call'] }}</span>
        @endif
    </a>
    <a href="{{ route('entries.create') }}"
       class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
        </svg>
        <span>New Entry</span>
    </a>
@endsection

@section('content')
@php
    $salesStageLabels = config('cct.sales_stages', []);

    $bucketPillStyles = [
        'current_clients'      => 'bg-brand-50 text-brand-700 ring-brand-600/20',
        'calling_system'       => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'visit_in_person'      => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'wait_for_development' => 'bg-amber-50 text-amber-800 ring-amber-600/20',
        'future'               => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        'entries'              => 'bg-slate-100 text-slate-700 ring-slate-600/20',
        'completed'            => 'bg-teal-50 text-teal-700 ring-teal-600/20',
        'trashed'              => 'bg-rose-50 text-rose-700 ring-rose-600/20',
    ];

    $toneCardStyles = [
        'brand'   => 'border-brand-200/80 hover:border-brand-400 bg-brand-50/35',
        'emerald' => 'border-emerald-200/80 hover:border-emerald-400 bg-emerald-50/35',
        'sky'     => 'border-sky-200/80 hover:border-sky-400 bg-sky-50/35',
        'amber'   => 'border-amber-200/80 hover:border-amber-400 bg-amber-50/35',
        'indigo'  => 'border-indigo-200/80 hover:border-indigo-400 bg-indigo-50/35',
        'slate'   => 'border-slate-200 hover:border-slate-400 bg-slate-50/60',
        'rose'    => 'border-rose-200/80 hover:border-rose-400 bg-rose-50/35',
    ];

    $toneNumberStyles = [
        'brand'   => 'text-brand-700',
        'emerald' => 'text-emerald-700',
        'sky'     => 'text-sky-700',
        'amber'   => 'text-amber-700',
        'indigo'  => 'text-indigo-700',
        'slate'   => 'text-slate-700',
        'rose'    => 'text-rose-700',
    ];

    $defaultQueueTab = $salesActionQueue->isNotEmpty()
        ? 'sales'
        : ($readyToCall->isNotEmpty() ? 'calling' : 'visits_wait');
@endphp

<div class="space-y-6">
    {{-- 1. Command Hero + Instant Global Search --}}
    <section class="rounded-2xl bg-slate-900 text-white p-5 sm:p-6 shadow-sm border border-slate-800">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-300">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 text-emerald-300 ring-1 ring-inset ring-emerald-400/30">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                        {{ $today->format('l, M j, Y') }}
                    </span>
                    <span class="text-slate-400">&middot;</span>
                    <span>{{ number_format($kpis['total_clients']) }} active {{ \Illuminate\Support\Str::plural('client', $kpis['total_clients']) }} tracked across the suite</span>
                </div>
                <h2 class="mt-2.5 text-xl sm:text-2xl font-bold tracking-tight text-white">
                    Daily Construction Pipeline &amp; Action Center
                </h2>
                <p class="mt-1 text-sm text-slate-300 max-w-2xl">
                    Prioritized follow-ups, ready calling leads, CPE flooring timelines, and live shared notes in one place.
                </p>
            </div>

            {{-- Quick Launch Pills --}}
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('sales-manager.index') }}"
                   class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 hover:bg-white/15 px-3.5 py-2 text-sm font-medium text-white border border-white/10 transition">
                    <span>Sales Manager</span>
                </a>
                <a href="{{ route('entries.imports.index') }}"
                   class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 hover:bg-white/15 px-3.5 py-2 text-sm font-medium text-white border border-white/10 transition">
                    <span>CSV Queue</span>
                    @if ($kpis['pending_csv_rows'] > 0)
                        <span class="rounded-full bg-amber-400 text-slate-950 px-2 py-0.5 text-xs font-bold">{{ $kpis['pending_csv_rows'] }}</span>
                    @endif
                </a>
                <a href="{{ route('cpe.index') }}"
                   class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 hover:bg-white/15 px-3.5 py-2 text-sm font-medium text-white border border-white/10 transition">
                    <span>CPE Engine</span>
                </a>
            </div>
        </div>

        {{-- Instant Global Search Bar --}}
        <div class="mt-5 relative"
             x-data="{
                q: '',
                results: [],
                loading: false,
                open: false,
                timer: null,
                search() {
                    clearTimeout(this.timer);
                    const term = this.q.trim();
                    if (term.length < 2) {
                        this.results = [];
                        this.open = false;
                        this.loading = false;
                        return;
                    }
                    this.loading = true;
                    this.open = true;
                    this.timer = setTimeout(() => {
                        window.axios.get('{{ route('global.search') }}', { params: { q: term } })
                            .then((res) => {
                                this.results = res.data.results || [];
                                this.loading = false;
                            })
                            .catch(() => {
                                this.results = [];
                                this.loading = false;
                            });
                    }, 180);
                },
                clear() {
                    this.q = '';
                    this.results = [];
                    this.open = false;
                    this.loading = false;
                }
             }"
             @click.away="open = false"
             @keydown.escape.window="open = false">
            <div class="relative">
                <svg class="w-5 h-5 text-slate-400 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="text"
                       x-model="q"
                       @input="search()"
                       @focus="if (q.trim().length >= 2) open = true"
                       placeholder="Instant search any client, site address, phone, contact name, or role..."
                       aria-label="Global client search"
                       class="w-full rounded-xl bg-white text-slate-900 placeholder:text-slate-400 pl-11 pr-20 py-3 text-sm sm:text-base shadow-sm border-0 focus:ring-2 focus:ring-brand-500">
                <div class="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-2">
                    <span x-show="loading" x-cloak class="text-xs font-medium text-slate-400">Searching...</span>
                    <button type="button"
                            x-show="q.length > 0"
                            x-cloak
                            @click="clear()"
                            class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-rose-100 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center transition cursor-pointer"
                            title="Clear search">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            {{-- Live Search Results Dropdown --}}
            <div x-show="open"
                 x-cloak
                 class="absolute left-0 right-0 mt-2 z-40 rounded-2xl bg-white text-slate-900 border border-slate-200 shadow-xl overflow-hidden">
                <template x-if="!loading && results.length === 0">
                    <div class="px-4 py-5 text-sm text-slate-500 text-center">
                        No matching clients found for "<span class="font-semibold text-slate-700" x-text="q"></span>".
                    </div>
                </template>
                <div class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                    <template x-for="item in results" :key="item.id">
                        <div class="px-4 py-3 hover:bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 transition">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a :href="item.workspace_url" class="font-semibold text-slate-900 hover:text-brand-600 truncate" x-text="item.name"></a>
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700" x-text="item.bucket_label"></span>
                                    <template x-if="item.stage_label">
                                        <span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700" x-text="item.stage_label"></span>
                                    </template>
                                </div>
                                <div class="mt-0.5 text-xs text-slate-500 truncate">
                                    <span x-text="item.address || 'No site address'"></span>
                                    <template x-if="item.contact">
                                        <span> &middot; <span x-text="item.contact"></span></span>
                                    </template>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <a :href="item.workspace_url"
                                   class="inline-flex items-center rounded-lg bg-brand-600 hover:bg-brand-700 px-3 py-1.5 text-xs font-semibold text-white transition">
                                    Workspace &rarr;
                                </a>
                                <a :href="item.profile_url"
                                   class="inline-flex items-center rounded-lg bg-slate-100 hover:bg-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                    Profile
                                </a>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </section>

    {{-- 2. 5 Clickable Action KPI Cards --}}
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <a href="#action-queue"
           class="group rounded-2xl bg-white border border-slate-200 hover:border-rose-300 p-4 shadow-xs transition flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Action Needed Today</span>
                <span class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 text-2xl sm:text-3xl font-bold {{ $kpis['action_today'] > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                {{ number_format($kpis['action_today']) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">
                {{ $kpis['sales_overdue'] }} overdue &middot; {{ $kpis['sales_today'] }} due today
            </div>
        </a>

        <a href="{{ route('calling-system.index', ['lane' => 'ready']) }}"
           class="group rounded-2xl bg-white border border-slate-200 hover:border-emerald-300 p-4 shadow-xs transition flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Ready to Call</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 text-2xl sm:text-3xl font-bold text-emerald-700">
                {{ number_format($kpis['ready_to_call']) }}
            </div>
            <div class="mt-1 text-xs text-slate-500 group-hover:text-emerald-700 transition">
                Open priority calling queue &rarr;
            </div>
        </a>

        <a href="#flooring-radar"
           class="group rounded-2xl bg-white border border-slate-200 hover:border-amber-300 p-4 shadow-xs transition flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Flooring Within 45d</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 text-2xl sm:text-3xl font-bold text-amber-700">
                {{ number_format($kpis['flooring_45d']) }}
            </div>
            <div class="mt-1 text-xs text-slate-500 group-hover:text-amber-700 transition">
                Jump to CPE flooring radar &rarr;
            </div>
        </a>

        <a href="{{ route('sales-manager.index') }}"
           class="group rounded-2xl bg-white border border-slate-200 hover:border-brand-300 p-4 shadow-xs transition flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Active Pipeline</span>
                <span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 text-2xl sm:text-3xl font-bold text-slate-900">
                ${{ number_format($kpis['pipeline_value'], 0) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">
                Across {{ number_format($kpis['current_count']) }} Sales Manager {{ \Illuminate\Support\Str::plural('client', $kpis['current_count']) }}
            </div>
        </a>

        <a href="{{ route('entries.imports.index') }}"
           class="group rounded-2xl bg-white border border-slate-200 hover:border-indigo-300 p-4 shadow-xs transition flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pending CSV Queue</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 text-2xl sm:text-3xl font-bold text-slate-900">
                {{ number_format($kpis['pending_csv_rows']) }}
            </div>
            <div class="mt-1 text-xs text-slate-500 group-hover:text-indigo-700 transition">
                {{ $kpis['pending_csv_rows'] > 0 ? 'Continue staged imports →' : 'Upload CSV leads →' }}
            </div>
        </a>
    </section>

    {{-- 3. Primary Operational Grid: Action Queue + Pipeline & Suite Breakdown --}}
    <section class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {{-- Left: Today's Action Queue --}}
        <div id="action-queue"
             class="xl:col-span-7 rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden"
             x-data="{ tab: '{{ $defaultQueueTab }}' }">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Today's Action Queue</h3>
                    <p class="text-xs text-slate-500">Focus on overdue sales tasks, ready callers, and field visits first.</p>
                </div>

                <div class="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                    <button type="button"
                            @click="tab = 'sales'"
                            :class="tab === 'sales' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                        Sales Due ({{ $salesActionQueue->count() }})
                    </button>
                    <button type="button"
                            @click="tab = 'calling'"
                            :class="tab === 'calling' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                        Ready to Call ({{ $readyToCall->count() }})
                    </button>
                    <button type="button"
                            @click="tab = 'visits_wait'"
                            :class="tab === 'visits_wait' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                        Visits &amp; Wait ({{ $visitsDue->count() + $waitExpiring->count() }})
                    </button>
                </div>
            </div>

            {{-- Tab 1: Sales Manager Due / Overdue --}}
            <div x-show="tab === 'sales'" class="divide-y divide-slate-100">
                @forelse ($salesActionQueue as $client)
                    @php
                        $daysDiff = $client->due_date ? $today->diffInDays($client->due_date, false) : null;
                        $dueTone = $daysDiff !== null && $daysDiff < 0
                            ? 'bg-rose-50 text-rose-700 ring-rose-600/20'
                            : ($daysDiff === 0 ? 'bg-amber-50 text-amber-800 ring-amber-600/20' : 'bg-sky-50 text-sky-700 ring-sky-600/20');
                        $dueText = $daysDiff !== null && $daysDiff < 0
                            ? abs($daysDiff).'d overdue'
                            : ($daysDiff === 0 ? 'Due today' : 'Due in '.$daysDiff.'d');
                        $primaryContact = $client->contacts->first();
                    @endphp
                    <div class="px-5 py-3.5 hover:bg-slate-50/70 transition flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('sales-manager.index', ['client' => $client->id]) }}"
                                   class="font-semibold text-slate-900 hover:text-brand-600 truncate">
                                    {{ $client->display_name }}
                                </a>
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $dueTone }}">
                                    {{ $dueText }}
                                </span>
                                @if ($client->sales_stage)
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                                        {{ $salesStageLabels[$client->sales_stage] ?? $client->sales_stage }}
                                    </span>
                                @endif
                            </div>
                            <div class="mt-1 text-xs text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                <span>{{ $client->site_address ?: 'No site address' }}</span>
                                @if ($primaryContact)
                                    <span>&middot;</span>
                                    <span>{{ $primaryContact->display_role }}: {{ $primaryContact->name ?: $primaryContact->phone }}</span>
                                @endif
                                @if ($client->project_value)
                                    <span>&middot;</span>
                                    <span class="font-semibold text-slate-700">${{ number_format((float) $client->project_value, 0) }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <a href="{{ route('sales-manager.index', ['client' => $client->id]) }}"
                               class="inline-flex items-center rounded-xl bg-brand-600 hover:bg-brand-700 px-3 py-1.5 text-xs font-semibold text-white transition">
                                Open in Sales &rarr;
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm font-medium text-slate-700">No overdue or upcoming Sales Manager follow-ups in the next 7 days.</p>
                        <a href="{{ route('sales-manager.index') }}" class="mt-2 inline-flex text-xs font-semibold text-brand-600 hover:text-brand-700">
                            Browse all Current Clients &rarr;
                        </a>
                    </div>
                @endforelse
            </div>

            {{-- Tab 2: Top Ready to Call Leads --}}
            <div x-show="tab === 'calling'" x-cloak class="divide-y divide-slate-100">
                @forelse ($readyToCall as $lead)
                    @php
                        $contact = $lead->contacts->first();
                        $stageObj = $lead->current_stage ? ($stageMap[$lead->current_stage] ?? null) : null;
                        $stageLabel = $stageObj ? $stageObj->label : ($lead->current_stage ?: 'Stage unset');
                    @endphp
                    <div class="px-5 py-3.5 hover:bg-slate-50/70 transition flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('calling-system.index', ['lane' => 'ready', 'client' => $lead->id]) }}"
                                   class="font-semibold text-slate-900 hover:text-emerald-700 truncate">
                                    {{ $lead->display_name }}
                                </a>
                                <span class="inline-flex items-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 px-2 py-0.5 text-xs font-medium">
                                    {{ $stageLabel }}@if($lead->current_stage_completion !== null) &middot; {{ $lead->current_stage_completion }}%@endif
                                </span>
                                @if (($lead->missed_call_count ?? 0) > 0)
                                    <span class="inline-flex items-center rounded-full bg-amber-50 text-amber-800 px-2 py-0.5 text-xs font-medium">
                                        {{ $lead->missed_call_count }}/5 misses
                                    </span>
                                @endif
                                @if ($lead->due_date && $lead->due_date->lte($today))
                                    <span class="inline-flex items-center rounded-full bg-rose-50 text-rose-700 px-2 py-0.5 text-xs font-semibold">
                                        Callback Due
                                    </span>
                                @endif
                            </div>
                            <div class="mt-1 text-xs text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                <span>{{ $lead->site_address ?: 'No site address' }}</span>
                                @if ($contact && ($contact->name || $contact->phone))
                                    <span>&middot;</span>
                                    <span>{{ $contact->name ?: $contact->display_role }} {{ $contact->phone ? '('.$contact->phone.')' : '' }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            @if ($contact && $contact->phone)
                                <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact->phone) }}"
                                   class="inline-flex items-center rounded-xl bg-slate-100 hover:bg-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                    Dial
                                </a>
                            @endif
                            <a href="{{ route('calling-system.index', ['lane' => 'ready', 'client' => $lead->id]) }}"
                               class="inline-flex items-center rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition">
                                Call Workspace &rarr;
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm font-medium text-slate-700">Calling queue is clear right now.</p>
                        <a href="{{ route('calling-system.index', ['lane' => 'all']) }}" class="mt-2 inline-flex text-xs font-semibold text-emerald-700 hover:text-emerald-800">
                            View Cooldown &amp; Scheduled leads &rarr;
                        </a>
                    </div>
                @endforelse
            </div>

            {{-- Tab 3: Visit in Person + Wait for Development --}}
            <div x-show="tab === 'visits_wait'" x-cloak class="divide-y divide-slate-200">
                <div class="p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-sky-700">Visit in Person Priority</h4>
                        <a href="{{ route('sections.index', ['section' => 'visit-in-person']) }}" class="text-xs font-semibold text-sky-700 hover:underline">
                            Open All Visits &rarr;
                        </a>
                    </div>
                    @forelse ($visitsDue as $visit)
                        @php
                            $vStage = $visit->current_stage ? ($stageMap[$visit->current_stage]->label ?? $visit->current_stage) : 'Stage unset';
                        @endphp
                        <div class="py-2.5 border-t border-slate-100 first:border-t-0 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <a href="{{ route('entries.show', $visit) }}" class="text-sm font-semibold text-slate-900 hover:text-sky-700 truncate block">
                                    {{ $visit->display_name }}
                                </a>
                                <div class="text-xs text-slate-500 truncate">
                                    {{ $visit->site_address ?: 'No address' }} &middot; {{ $vStage }}
                                    @if ($visit->due_date)
                                        &middot; Target {{ $visit->due_date->format('M j') }}
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('sections.index', ['section' => 'visit-in-person']) }}"
                               class="shrink-0 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 px-2.5 py-1 text-xs font-semibold transition">
                                Log Visit
                            </a>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No sites queued for in-person visits.</p>
                    @endforelse
                </div>

                <div class="p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-700">Wait for Development Timers</h4>
                        <a href="{{ route('sections.index', ['section' => 'wait-for-development']) }}" class="text-xs font-semibold text-amber-700 hover:underline">
                            Open Wait List &rarr;
                        </a>
                    </div>
                    @forelse ($waitExpiring as $wait)
                        @php
                            $isWaitReady = $wait->wait_until_date && $wait->wait_until_date->lte($today);
                        @endphp
                        <div class="py-2.5 border-t border-slate-100 first:border-t-0 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <a href="{{ route('entries.show', $wait) }}" class="text-sm font-semibold text-slate-900 hover:text-amber-700 truncate block">
                                    {{ $wait->display_name }}
                                </a>
                                <div class="text-xs text-slate-500 truncate">
                                    {{ $wait->site_address ?: 'No address' }}
                                </div>
                            </div>
                            <span class="shrink-0 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $isWaitReady ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800' }}">
                                {{ $isWaitReady ? 'Ready to Re-check' : 'Wait until '.$wait->wait_until_date->format('M j, Y') }}
                            </span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No lots currently on development hold timers.</p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Right: Sales Pipeline Breakdown + Suite Distribution --}}
        <div class="xl:col-span-5 space-y-6">
            {{-- 5-Stage Sales Pipeline --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Sales Pipeline by Stage</h3>
                        <p class="text-xs text-slate-500">Current Clients across the 5 direct sales stages</p>
                    </div>
                    <a href="{{ route('sales-manager.index') }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700">
                        Manage &rarr;
                    </a>
                </div>

                <div class="space-y-3.5">
                    @foreach ($pipelineBreakdown as $stageRow)
                        @php
                            $barWidth = $stageRow['value'] > 0
                                ? max(6, $stageRow['value_pct'])
                                : ($stageRow['count'] > 0 ? max(8, $stageRow['count_pct']) : 0);
                        @endphp
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="font-semibold text-slate-800">
                                    {{ $stageRow['label'] }}
                                    <span class="font-normal text-slate-500">({{ $stageRow['count'] }})</span>
                                </span>
                                <span class="font-semibold text-slate-700">${{ number_format($stageRow['value'], 0) }}</span>
                            </div>
                            <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full bg-brand-600 transition-all" style="width: {{ $barWidth }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Full Suite Distribution Grid --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Suite Sections</h3>
                        <p class="text-xs text-slate-500">Jump straight into any client bucket</p>
                    </div>
                    <a href="{{ route('entries.index') }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900">
                        All Entries &rarr;
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-2 gap-2.5">
                    @foreach ($suiteDistribution as $bucketCard)
                        <a href="{{ $bucketCard['url'] }}"
                           class="rounded-xl border px-3.5 py-2.5 transition flex items-center justify-between gap-2 {{ $toneCardStyles[$bucketCard['tone']] ?? 'border-slate-200 bg-slate-50' }}">
                            <span class="text-xs font-semibold text-slate-800 truncate">{{ $bucketCard['label'] }}</span>
                            <span class="text-base font-bold {{ $toneNumberStyles[$bucketCard['tone']] ?? 'text-slate-900' }}">
                                {{ number_format($bucketCard['count']) }}
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 4. CPE Flooring Radar + 3-Month Forecast --}}
    <section id="flooring-radar" class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">CPE Flooring Radar (Next 60 Days)</h3>
                <p class="text-xs text-slate-500">Active sites in Sales Manager, Calling System, and Visit in Person approaching flooring installation.</p>
            </div>
            <a href="{{ route('cpe.index') }}"
               class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 transition self-start sm:self-auto">
                CPE Settings &amp; Sync &rarr;
            </a>
        </div>

        {{-- 3-Month Forecast Strip --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 bg-slate-50/70 border-b border-slate-200">
            @foreach ($monthlyForecast as $month)
                <div class="px-5 py-3.5 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $month['label'] }}</div>
                        <div class="mt-0.5 text-sm font-bold text-slate-900">
                            {{ $month['count'] }} {{ \Illuminate\Support\Str::plural('job', $month['count']) }} projected
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-slate-500">Est. Value</div>
                        <div class="text-sm font-bold text-brand-700">${{ number_format($month['value'], 0) }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Radar Rows --}}
        @if ($flooringRadar->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold">Client / Site</th>
                            <th class="px-4 py-3 text-left font-semibold">Section</th>
                            <th class="px-4 py-3 text-left font-semibold">Current Stage</th>
                            <th class="px-4 py-3 text-left font-semibold">Projected Flooring</th>
                            <th class="px-4 py-3 text-right font-semibold">Est. Value</th>
                            <th class="px-5 py-3 text-right font-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($flooringRadar as $site)
                            @php
                                $daysUntil = $site->projected_flooring_date
                                    ? $today->diffInDays($site->projected_flooring_date, false)
                                    : null;
                                $pct = $site->cpe_overall_percent !== null
                                    ? min(100, max(0, (int) round(((float) $site->cpe_overall_percent) * 100)))
                                    : 0;
                                $stageLabel = $site->current_stage
                                    ? ($stageMap[$site->current_stage]->label ?? $site->current_stage)
                                    : 'Stage unset';
                                $workspaceLink = match ($site->bucket) {
                                    'current_clients' => route('sales-manager.index', ['client' => $site->id]),
                                    'calling_system'  => route('calling-system.index', ['lane' => 'all', 'client' => $site->id]),
                                    'visit_in_person' => route('sections.index', ['section' => 'visit-in-person']),
                                    default           => route('entries.show', $site),
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-5 py-3.5">
                                    <a href="{{ route('entries.show', $site) }}" class="font-semibold text-slate-900 hover:text-brand-600 block">
                                        {{ $site->display_name }}
                                    </a>
                                    <div class="text-xs text-slate-500">{{ $site->site_address ?: 'No address' }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $bucketPillStyles[$site->bucket] ?? 'bg-slate-100 text-slate-700 ring-slate-600/20' }}">
                                        {{ $buckets[$site->bucket] ?? $site->bucket }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 min-w-[170px]">
                                    <div class="flex items-center justify-between text-xs mb-1">
                                        <span class="font-medium text-slate-800">{{ $stageLabel }}</span>
                                        <span class="text-slate-500">{{ $pct }}%</span>
                                    </div>
                                    <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                        <div class="h-full rounded-full {{ $pct >= 85 ? 'bg-emerald-500' : 'bg-brand-500' }}" style="width: {{ $pct }}%"></div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-slate-900">{{ $site->projected_flooring_date?->format('M j, Y') }}</div>
                                    @if ($daysUntil !== null)
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $daysUntil <= 0 ? 'bg-emerald-50 text-emerald-700' : ($daysUntil <= 21 ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-600') }}">
                                            {{ $daysUntil <= 0 ? 'Ready Now' : 'in '.$daysUntil.'d' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap text-right font-semibold text-slate-800">
                                    {{ $site->project_value ? '$'.number_format((float) $site->project_value, 0) : '—' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    <a href="{{ $workspaceLink }}"
                                       class="inline-flex items-center rounded-lg bg-slate-100 hover:bg-brand-600 hover:text-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                        Open &rarr;
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="px-5 py-10 text-center text-sm text-slate-500">
                No active CPE-synced sites are projected to reach flooring within the next 60 days.
            </div>
        @endif
    </section>

    {{-- 5. Activity Pulse Mini-Strip --}}
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">Calls Logged (7d)</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ number_format($activityPulse['calls_7d']) }}</div>
            <div class="mt-0.5 text-xs text-slate-500">{{ number_format($activityPulse['total_calls']) }} total all-time</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">Call Answer Rate</div>
            <div class="mt-1 text-2xl font-bold text-emerald-700">{{ $activityPulse['answer_rate'] }}%</div>
            <div class="mt-0.5 text-xs text-slate-500">Across logged call attempts</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">New Sites (7d)</div>
            <div class="mt-1 text-2xl font-bold text-brand-700">{{ number_format($activityPulse['new_sites_7d']) }}</div>
            <div class="mt-0.5 text-xs text-slate-500">Added via entry or CSV</div>
        </div>
        <a href="{{ route('cpe.index', ['tab' => 'calibration']) }}"
           class="rounded-2xl bg-white border border-slate-200 hover:border-brand-300 p-4 shadow-xs transition block">
            <div class="text-xs font-medium text-slate-500">CPE Field Corrections</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ number_format($activityPulse['corrections']) }}</div>
            <div class="mt-0.5 text-xs text-brand-600 font-medium">View calibration log &rarr;</div>
        </a>
    </section>

    {{-- 6. Latest Shared Notes & Recent Section Moves --}}
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Latest Shared Notes --}}
        <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Latest Shared Notes</h3>
                    <p class="text-xs text-slate-500">Permanent client notes carried across every module</p>
                </div>
                <a href="{{ route('entries.index') }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700">
                    All Clients &rarr;
                </a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($recentNotes as $note)
                    <div class="px-5 py-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2 min-w-0">
                                <a href="{{ route('entries.show', $note->client) }}" class="text-sm font-semibold text-slate-900 hover:text-brand-600 truncate">
                                    {{ $note->client->display_name }}
                                </a>
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $bucketPillStyles[$note->client->bucket] ?? 'bg-slate-100 text-slate-700 ring-slate-600/20' }}">
                                    {{ $buckets[$note->client->bucket] ?? $note->client->bucket }}
                                </span>
                            </div>
                            <span class="text-xs text-slate-400 shrink-0">{{ $note->created_at?->diffForHumans() }}</span>
                        </div>
                        <div class="mt-1.5 text-sm text-slate-700 rich-note-content">
                            {!! $note->safe_html !!}
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-slate-500">
                        No shared client notes yet.
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Recent Section Moves --}}
        <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Recent Section Moves</h3>
                    <p class="text-xs text-slate-500">Audit trail of bucket transfers across the suite</p>
                </div>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($recentTransfers as $transfer)
                    <div class="px-5 py-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ route('entries.show', $transfer->client) }}" class="text-sm font-semibold text-slate-900 hover:text-brand-600 truncate">
                                {{ $transfer->client->display_name }}
                            </a>
                            <span class="text-xs text-slate-400 shrink-0">{{ $transfer->transferred_at?->diffForHumans() }}</span>
                        </div>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs">
                            @if ($transfer->from_bucket)
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 font-medium ring-1 ring-inset {{ $bucketPillStyles[$transfer->from_bucket] ?? 'bg-slate-100 text-slate-700 ring-slate-600/20' }}">
                                    {{ $buckets[$transfer->from_bucket] ?? $transfer->from_bucket }}
                                </span>
                                <span class="text-slate-400">&rarr;</span>
                            @endif
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 font-semibold ring-1 ring-inset {{ $bucketPillStyles[$transfer->to_bucket] ?? 'bg-slate-100 text-slate-700 ring-slate-600/20' }}">
                                {{ $buckets[$transfer->to_bucket] ?? $transfer->to_bucket }}
                            </span>
                        </div>
                        @if (filled($transfer->reason))
                            <p class="mt-1 text-xs text-slate-500">{{ $transfer->reason }}</p>
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-slate-500">
                        No section transfers logged yet.
                    </div>
                @endforelse
            </div>
        </div>
    </section>
</div>
@endsection
