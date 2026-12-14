@extends('layouts.app')

@section('title', 'Sales Manager — Current Clients')
@section('heading', 'Sales Manager (Current Clients)')

@section('header-actions')
    <a href="{{ route('sales-manager.export') }}"
       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs sm:text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4" />
        </svg>
        <span class="hidden sm:inline">Export CSV</span>
    </a>
    <a href="{{ route('entries.create') }}"
       class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition">
        + New Entry
    </a>
@endsection

@php
    $preservedQuery = array_filter([
        'sort'   => $sort,
        'q'      => $search,
        'filter' => $filter,
    ], static fn ($v) => $v !== null && $v !== '');

    $smConfig = $activeClient ? [
        'pipelineUrl'     => route('sales-manager.pipeline.update', $activeClient),
        'salesStage'      => $activeClient->sales_stage ?? 'met_owner',
        'metWithOwner'    => $activeClient->met_with_owner,
        'projectValue'    => $activeClient->project_value !== null ? (float) $activeClient->project_value : null,
        'stageNotes'      => $activeClient->sales_stage_notes ?? [],
        'dueStageTrigger' => $activeClient->due_stage_trigger,
    ] : [
        'pipelineUrl' => null,
    ];
@endphp

@section('content')
    <div x-data="salesManager(@js($smConfig))" class="space-y-5 pb-24">
        {{-- ================= CLICKABLE STATS HEADER ================= --}}
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            <a href="{{ route('sales-manager.index', array_filter(['sort' => $sort, 'q' => $search, 'filter' => $filter === 'overdue' ? null : 'overdue'])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $filter === 'overdue' ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/40' : 'border-slate-200 hover:border-rose-300' }}">
                <div class="text-xs font-semibold text-slate-500">Overdue</div>
                <div class="mt-1 text-2xl font-extrabold text-rose-600">{{ $stats['overdue'] }}</div>
            </a>

            <a href="{{ route('sales-manager.index', array_filter(['sort' => $sort, 'q' => $search, 'filter' => $filter === 'today' ? null : 'today'])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $filter === 'today' ? 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/40' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="text-xs font-semibold text-slate-500">Due Today</div>
                <div class="mt-1 text-2xl font-extrabold text-amber-600">{{ $stats['today'] }}</div>
            </a>

            <a href="{{ route('sales-manager.index', array_filter(['sort' => $sort, 'q' => $search, 'filter' => $filter === 'week' ? null : 'week'])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $filter === 'week' ? 'border-sky-500 ring-2 ring-sky-500/20 bg-sky-50/40' : 'border-slate-200 hover:border-sky-300' }}">
                <div class="text-xs font-semibold text-slate-500">Due This Week</div>
                <div class="mt-1 text-2xl font-extrabold text-sky-600">{{ $stats['week'] }}</div>
            </a>

            <a href="{{ route('sales-manager.index', array_filter(['sort' => $sort, 'q' => $search])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $filter === '' ? 'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/30' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="text-xs font-semibold text-slate-500">Total Active</div>
                <div class="mt-1 text-2xl font-extrabold text-emerald-600">{{ $stats['total'] }}</div>
            </a>

            <div class="col-span-2 lg:col-span-1 rounded-2xl bg-slate-900 text-white p-4 shadow-xs">
                <div class="text-xs font-semibold text-slate-400">Active Pipeline Value</div>
                <div class="mt-1 text-2xl font-extrabold text-emerald-300">${{ number_format($stats['value'], 0) }}</div>
            </div>
        </div>

        {{-- ================= SEARCH & SORT CONTROLS ================= --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs space-y-3">
            <form method="GET" action="{{ route('sales-manager.index') }}" class="flex flex-col sm:flex-row gap-2.5">
                <input type="hidden" name="sort" value="{{ $sort }}">
                @if ($filter !== '')
                    <input type="hidden" name="filter" value="{{ $filter }}">
                @endif
                <div class="flex-1">
                    <input type="text"
                           name="q"
                           value="{{ $search }}"
                           placeholder="Search Current Clients by name, address, contact, or phone..."
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer">
                        Search
                    </button>
                    @if ($search !== '' || $filter !== '')
                        <a href="{{ route('sales-manager.index', ['sort' => $sort]) }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2">Reset</a>
                    @endif
                    @if ($queue->isNotEmpty())
                        <button type="button" @click="showQueueDrawer = true"
                                class="lg:hidden rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            Queue ({{ $queue->count() }})
                        </button>
                    @endif
                </div>
            </form>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-slate-500 mr-1">Sort by:</span>
                @foreach ([
                    'due_date'       => 'Due Date',
                    'sales_pipeline' => 'Sales Pipeline',
                    'project_value'  => 'Project Value',
                    'date_added'     => 'Date Added',
                ] as $sortKey => $sortLabel)
                    <a href="{{ route('sales-manager.index', array_filter(['sort' => $sortKey, 'q' => $search, 'filter' => $filter])) }}"
                       class="rounded-full px-3.5 py-1.5 text-xs font-semibold border transition {{ $sort === $sortKey ? 'bg-brand-600 border-brand-600 text-white' : 'bg-white border-slate-200 text-slate-700 hover:border-slate-300' }}">
                        {{ $sortLabel }}
                    </a>
                @endforeach
            </div>
        </div>

        @if (! $activeClient)
            <div class="rounded-2xl bg-white border border-slate-200 p-10 text-center shadow-xs">
                <h3 class="text-base font-bold text-slate-900">No Current Clients match this view</h3>
                <p class="mt-1 text-sm text-slate-500">Add a new entry routed to Current Clients or clear your active filter.</p>
                <div class="mt-4 flex items-center justify-center gap-2">
                    @if ($search !== '' || $filter !== '')
                        <a href="{{ route('sales-manager.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Clear Filters</a>
                    @endif
                    <a href="{{ route('entries.create') }}" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">+ New Entry</a>
                </div>
            </div>
        @else
            @php
                $currentStageObj = $activeClient->current_stage ? $stageMap->get($activeClient->current_stage) : null;
                $overallPercent = $activeClient->cpe_overall_percent !== null
                    ? round((float) $activeClient->cpe_overall_percent * 100, 1)
                    : null;
                $latestRun = $activeClient->cpePredictionRuns->first();
            @endphp

            {{-- ================= 2-COLUMN WORKSPACE: QUEUE RAIL + ACTIVE CLIENT ================= --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                {{-- LEFT QUEUE RAIL (Desktop) --}}
                <aside class="hidden lg:block lg:col-span-4 rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden sticky top-20">
                    <div class="px-4 py-3 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Client Queue</span>
                        <span class="text-xs font-semibold text-brand-700">{{ $activeIndex + 1 }} of {{ $queue->count() }}</span>
                    </div>
                    <div class="divide-y divide-slate-100 max-h-[calc(100vh-14rem)] overflow-y-auto">
                        @foreach ($queue as $idx => $item)
                            @php
                                $isSelected = (int) $item->id === (int) $activeClient->id;
                                $isOverdue = $item->due_date && $item->due_date->isPast() && ! $item->due_date->isToday();
                            @endphp
                            <a href="{{ route('sales-manager.index', array_merge($preservedQuery, ['client' => $item->id])) }}"
                               class="block px-4 py-3 transition {{ $isSelected ? 'bg-brand-50/90 border-l-4 border-l-brand-600' : 'hover:bg-slate-50 border-l-4 border-l-transparent' }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold truncate {{ $isSelected ? 'text-brand-900' : 'text-slate-900' }}">
                                            {{ $item->display_name }}
                                        </div>
                                        @if ($item->site_address)
                                            <div class="text-[11px] text-slate-500 truncate mt-0.5">{{ $item->site_address }}</div>
                                        @endif
                                    </div>
                                    @if ($item->project_value !== null)
                                        <span class="text-xs font-bold text-emerald-700 shrink-0">${{ number_format((float) $item->project_value, 0) }}</span>
                                    @endif
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                                    @if ($item->due_date)
                                        <span class="rounded px-1.5 py-0.5 {{ $isOverdue ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $item->due_date->format('M j') }}
                                        </span>
                                    @elseif ($item->due_stage_trigger)
                                        <span class="rounded bg-indigo-100 text-indigo-700 px-1.5 py-0.5">
                                            At {{ $stageMap->get($item->due_stage_trigger)?->label ?? $item->due_stage_trigger }}
                                        </span>
                                    @endif
                                    <span class="rounded bg-slate-100 text-slate-600 px-1.5 py-0.5">
                                        {{ $salesStages[$item->sales_stage ?? 'met_owner'] ?? 'Pipeline' }}
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </aside>

                {{-- RIGHT ACTIVE CLIENT CARD --}}
                <div class="lg:col-span-8 space-y-5">
                    {{-- 1. Client Hero & Contact Info --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-bold text-slate-400">#{{ $activeIndex + 1 }}/{{ $queue->count() }}</span>
                                    <h2 class="text-xl sm:text-2xl font-bold text-slate-900">{{ $activeClient->display_name }}</h2>
                                </div>

                                {{-- Badges Row: Due Date + Editable Value --}}
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    <button type="button" @click="showDueDateModal = true"
                                            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold cursor-pointer transition {{ $activeClient->due_date && $activeClient->due_date->isPast() && ! $activeClient->due_date->isToday() ? 'bg-rose-600 text-white hover:bg-rose-700' : 'bg-amber-100 text-amber-900 hover:bg-amber-200' }}">
                                        @if ($activeClient->due_date)
                                            <span>Due: {{ $activeClient->due_date->format('M j, Y') }}</span>
                                        @elseif ($activeClient->due_stage_trigger)
                                            <span>Trigger: When {{ $stageMap->get($activeClient->due_stage_trigger)?->label ?? $activeClient->due_stage_trigger }} reached</span>
                                        @else
                                            <span>+ Set Due Date</span>
                                        @endif
                                    </button>

                                    <button type="button" @click="modalValue = projectValue; showValueModal = true"
                                            class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer transition">
                                        <span>Value: <span x-text="formattedValue()"></span></span>
                                        <span class="text-emerald-200 text-[10px]">&#9998;</span>
                                    </button>

                                    <span x-show="saveStatus !== ''" x-cloak
                                          class="text-xs font-semibold px-2 py-0.5 rounded-full"
                                          :class="saveStatus === 'Saved' ? 'bg-emerald-50 text-emerald-700' : (saveStatus === 'Save failed' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600')"
                                          x-text="saveStatus"></span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <a href="{{ route('entries.show', $activeClient) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    Full Profile
                                </a>
                                <a href="{{ route('entries.edit', $activeClient) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    Edit
                                </a>
                            </div>
                        </div>

                        {{-- Address & People --}}
                        <div class="pt-2 border-t border-slate-100 space-y-3">
                            @if ($activeClient->site_address)
                                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                    <span class="text-slate-700 font-medium">{{ $activeClient->site_address }}</span>
                                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($activeClient->site_address) }}"
                                       target="_blank" rel="noopener noreferrer"
                                       class="text-xs font-semibold text-brand-600 hover:underline">
                                        Open in Maps &nearr;
                                    </a>
                                </div>
                            @endif

                            @if ($activeClient->contacts->isNotEmpty())
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    @foreach ($activeClient->contacts as $contact)
                                        <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-3.5 py-2.5 text-xs space-y-1">
                                            <div class="flex items-center justify-between">
                                                <span class="font-semibold text-brand-700">{{ $contact->display_role }}</span>
                                                @if ($contact->is_primary)
                                                    <span class="text-[10px] font-bold text-amber-600">★ Primary</span>
                                                @endif
                                            </div>
                                            @if ($contact->name)
                                                <div class="text-sm font-bold text-slate-900">{{ $contact->name }}</div>
                                            @endif
                                            <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5">
                                                @if ($contact->phone)
                                                    <a href="tel:{{ preg_replace('/\D+/', '', $contact->phone) }}" class="font-semibold text-slate-700 hover:text-brand-600">{{ $contact->phone }}</a>
                                                @endif
                                                @if ($contact->email)
                                                    <a href="mailto:{{ $contact->email }}" class="text-brand-600 hover:underline truncate">{{ $contact->email }}</a>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- 2. Construction Stage & Live CPE Strip --}}
                    <div class="rounded-2xl bg-slate-900 text-white p-5 shadow-xs space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Current Construction Stage (CPE)</div>
                                @if ($currentStageObj)
                                    <div class="mt-0.5 text-lg font-bold">
                                        {{ $currentStageObj->sequence }}. {{ $currentStageObj->label }}
                                        @if ($activeClient->current_stage_completion !== null)
                                            <span class="text-sky-300 text-base font-semibold">({{ $activeClient->current_stage_completion }}%)</span>
                                        @endif
                                    </div>
                                    @if ($activeClient->current_stage_completion !== null && isset($checkpoints[$activeClient->current_stage][$activeClient->current_stage_completion]))
                                        <div class="text-xs text-slate-300 mt-0.5">{{ $checkpoints[$activeClient->current_stage][$activeClient->current_stage_completion] }}</div>
                                    @endif
                                @else
                                    <div class="mt-0.5 text-sm text-slate-300">No stage recorded yet</div>
                                @endif
                            </div>

                            <div class="flex items-center gap-3">
                                @if ($activeClient->projected_flooring_date)
                                    <div class="text-right">
                                        <div class="text-[10px] uppercase tracking-wider text-slate-400">Est. Flooring</div>
                                        <div class="text-sm font-bold text-emerald-300">{{ $activeClient->projected_flooring_date->format('M j, Y') }}</div>
                                        @if ($latestRun)
                                            <div class="text-[10px] text-slate-400">{{ $latestRun->projected_days }}d &middot; {{ (float) $latestRun->total_multiplier }}x</div>
                                        @endif
                                    </div>
                                @endif
                                <button type="button" @click="showCorrectionBox = !showCorrectionBox"
                                        class="rounded-xl bg-slate-800 border border-slate-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700 cursor-pointer">
                                    <span x-text="showCorrectionBox ? 'Close' : 'Correct Stage'"></span>
                                </button>
                            </div>
                        </div>

                        @if ($overallPercent !== null)
                            <div>
                                <div class="flex justify-between text-[11px] text-slate-300 mb-1">
                                    <span>Overall Build Progress</span>
                                    <span class="font-semibold">{{ $overallPercent }}%</span>
                                </div>
                                <div class="h-2 w-full rounded-full bg-slate-700 overflow-hidden">
                                    <div class="h-full rounded-full bg-emerald-400" style="width: {{ min(100, max(0, $overallPercent)) }}%"></div>
                                </div>
                            </div>
                        @endif

                        {{-- 1-Tap Stage Correction --}}
                        <form x-show="showCorrectionBox" x-cloak method="POST" action="{{ route('sales-manager.correct-stage', $activeClient) }}"
                              class="mt-3 pt-3 border-t border-slate-700 grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-slate-900">
                            @csrf
                            @foreach ($preservedQuery as $pk => $pv)
                                <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                            @endforeach
                            <select name="actual_stage" required class="rounded-lg bg-white px-3 py-2 text-xs font-medium">
                                @foreach ($stages as $stage)
                                    <option value="{{ $stage->stage_key }}" @selected($activeClient->current_stage === $stage->stage_key)>
                                        {{ $stage->sequence }}. {{ $stage->label }}
                                    </option>
                                @endforeach
                            </select>
                            <select name="actual_completion" class="rounded-lg bg-white px-3 py-2 text-xs font-medium">
                                @foreach ([0, 25, 50, 75, 100] as $pct)
                                    <option value="{{ $pct }}" @selected((int) ($activeClient->current_stage_completion ?? 0) === $pct)>{{ $pct }}%</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white hover:bg-brand-500 cursor-pointer">
                                Update &amp; Re-Sync
                            </button>
                        </form>
                    </div>

                    {{-- 3. 5-Stage Accordion Sales Pipeline (Directly on Client) --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Sales Pipeline</h3>
                                <p class="text-xs text-slate-500">All 5 stages save automatically right onto this client.</p>
                            </div>
                            <button type="button" @click="persistPipeline()"
                                    class="rounded-xl bg-slate-900 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 cursor-pointer">
                                Save Now
                            </button>
                        </div>

                        <div class="space-y-2.5">
                            {{-- STAGE 1: MET WITH OWNER --}}
                            <div class="rounded-xl border transition overflow-hidden"
                                 :class="salesStage === 'met_owner' ? 'border-brand-500 ring-1 ring-brand-500/20' : 'border-slate-200'">
                                <button type="button" @click="toggleStage('met_owner')"
                                        class="w-full flex items-center justify-between px-4 py-3 bg-slate-50/80 hover:bg-slate-50 text-left cursor-pointer">
                                    <div class="flex items-center gap-3">
                                        <span class="w-7 h-7 rounded-full text-xs font-bold flex items-center justify-center"
                                              :class="stageState('met_owner') === 'completed' ? 'bg-emerald-600 text-white' : 'bg-brand-600 text-white'">1</span>
                                        <span class="text-sm font-bold text-slate-900">Met with Owner / Contractor</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                              :class="metWithOwner === true ? 'bg-emerald-100 text-emerald-700' : (metWithOwner === false ? 'bg-rose-100 text-rose-700' : 'bg-slate-200 text-slate-600')"
                                              x-text="metWithOwner === true ? 'Yes' : (metWithOwner === false ? 'No' : 'Pending')"></span>
                                        <span class="text-xs text-slate-400" x-text="isStageOpen('met_owner') ? '▼' : '▶'"></span>
                                    </div>
                                </button>
                                <div x-show="isStageOpen('met_owner')" x-cloak class="p-4 space-y-3 border-t border-slate-200 bg-white">
                                    <div class="grid grid-cols-2 gap-2">
                                        <button type="button" @click="setMetWithOwner(true)"
                                                class="rounded-xl py-2 text-xs font-bold border-2 transition cursor-pointer"
                                                :class="metWithOwner === true ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-emerald-50 border-emerald-200 text-emerald-800 hover:bg-emerald-100'">
                                            ✓ Yes — Met
                                        </button>
                                        <button type="button" @click="setMetWithOwner(false)"
                                                class="rounded-xl py-2 text-xs font-bold border-2 transition cursor-pointer"
                                                :class="metWithOwner === false ? 'bg-rose-600 border-rose-600 text-white' : 'bg-rose-50 border-rose-200 text-rose-800 hover:bg-rose-100'">
                                            ✕ No — Not Yet
                                        </button>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-1">Meeting Notes</label>
                                        <textarea x-model="stageNotes.met_owner" @input="schedulePipelineSave()" rows="2"
                                                  placeholder="Who you met, scope discussed, budget hints..."
                                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none"></textarea>
                                    </div>
                                </div>
                            </div>

                            {{-- STAGE 2: ESTIMATION (SAMPLES, MEASUREMENT, ESTIMATE) --}}
                            <div class="rounded-xl border transition overflow-hidden"
                                 :class="salesStage === 'estimation' ? 'border-brand-500 ring-1 ring-brand-500/20' : 'border-slate-200'">
                                <button type="button" @click="toggleStage('estimation')"
                                        class="w-full flex items-center justify-between px-4 py-3 bg-slate-50/80 hover:bg-slate-50 text-left cursor-pointer">
                                    <div class="flex items-center gap-3">
                                        <span class="w-7 h-7 rounded-full text-xs font-bold flex items-center justify-center"
                                              :class="stageState('estimation') === 'completed' ? 'bg-emerald-600 text-white' : (stageState('estimation') === 'active' ? 'bg-brand-600 text-white' : 'bg-slate-300 text-slate-700')">2</span>
                                        <span class="text-sm font-bold text-slate-900">Samples, Measurement &amp; Estimate</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                              :class="stageState('estimation') === 'completed' ? 'bg-emerald-100 text-emerald-700' : (stageState('estimation') === 'active' ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600')"
                                              x-text="stageState('estimation') === 'completed' ? 'Completed' : (stageState('estimation') === 'active' ? 'Active' : 'Pending')"></span>
                                        <span class="text-xs text-slate-400" x-text="isStageOpen('estimation') ? '▼' : '▶'"></span>
                                    </div>
                                </button>
                                <div x-show="isStageOpen('estimation')" x-cloak class="p-4 space-y-3.5 border-t border-slate-200 bg-white">
                                    <div class="flex justify-end">
                                        <button type="button" @click="setActiveStage('estimation')" x-show="salesStage !== 'estimation'"
                                                class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                            Set as Active Stage
                                        </button>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">1. Samples Notes</label>
                                        <textarea x-model="stageNotes.samples" @input="schedulePipelineSave()" rows="2"
                                                  placeholder="Flooring species, plank width, finish samples delivered or approved..."
                                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none"></textarea>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">2. Measurement Notes</label>
                                        <textarea x-model="stageNotes.measurement" @input="schedulePipelineSave()" rows="2"
                                                  placeholder="Total sq ft, stairs, subfloor prep, rooms measured..."
                                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none"></textarea>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">3. Estimate Notes</label>
                                        <textarea x-model="stageNotes.estimate" @input="schedulePipelineSave()" rows="2"
                                                  placeholder="Quote amount, materials/labor breakdown, sent date..."
                                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none"></textarea>
                                    </div>
                                </div>
                            </div>

                            {{-- STAGES 3, 4, 5 --}}
                            @foreach ([
                                ['key' => 'invoice',      'num' => 3, 'title' => 'Invoice',      'placeholder' => 'Deposit terms, invoice sent date, payment received...'],
                                ['key' => 'installation', 'num' => 4, 'title' => 'Installation', 'placeholder' => 'Crew assigned, start date, materials onsite, duration...'],
                                ['key' => 'follow_up',    'num' => 5, 'title' => 'Follow Up',    'placeholder' => 'Post-install walkthrough, client review, repeat build referral...'],
                            ] as $st)
                                <div class="rounded-xl border transition overflow-hidden"
                                     :class="salesStage === '{{ $st['key'] }}' ? 'border-brand-500 ring-1 ring-brand-500/20' : 'border-slate-200'">
                                    <button type="button" @click="toggleStage('{{ $st['key'] }}')"
                                            class="w-full flex items-center justify-between px-4 py-3 bg-slate-50/80 hover:bg-slate-50 text-left cursor-pointer">
                                        <div class="flex items-center gap-3">
                                            <span class="w-7 h-7 rounded-full text-xs font-bold flex items-center justify-center"
                                                  :class="stageState('{{ $st['key'] }}') === 'completed' ? 'bg-emerald-600 text-white' : (stageState('{{ $st['key'] }}') === 'active' ? 'bg-brand-600 text-white' : 'bg-slate-300 text-slate-700')">{{ $st['num'] }}</span>
                                            <span class="text-sm font-bold text-slate-900">{{ $st['title'] }}</span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                                  :class="stageState('{{ $st['key'] }}') === 'completed' ? 'bg-emerald-100 text-emerald-700' : (stageState('{{ $st['key'] }}') === 'active' ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600')"
                                                  x-text="stageState('{{ $st['key'] }}') === 'completed' ? 'Completed' : (stageState('{{ $st['key'] }}') === 'active' ? 'Active' : 'Pending')"></span>
                                            <span class="text-xs text-slate-400" x-text="isStageOpen('{{ $st['key'] }}') ? '▼' : '▶'"></span>
                                        </div>
                                    </button>
                                    <div x-show="isStageOpen('{{ $st['key'] }}')" x-cloak class="p-4 space-y-2.5 border-t border-slate-200 bg-white">
                                        <div class="flex justify-end">
                                            <button type="button" @click="setActiveStage('{{ $st['key'] }}')" x-show="salesStage !== '{{ $st['key'] }}'"
                                                    class="text-xs font-semibold text-brand-600 hover:underline cursor-pointer">
                                                Set as Active Stage
                                            </button>
                                        </div>
                                        <textarea x-model="stageNotes.{{ $st['key'] }}" @input="schedulePipelineSave()" rows="2"
                                                  placeholder="{{ $st['placeholder'] }}"
                                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none"></textarea>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 4. Shared Notes Timeline (Same notes shared across entire app) --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Shared Client Notes ({{ $activeClient->notes->count() }})</h3>
                            <p class="text-xs text-slate-500">Shared everywhere—notes added in Entry, Calling, or Sales stay together here.</p>
                        </div>

                        <form method="POST" action="{{ route('sales-manager.notes.store', $activeClient) }}" x-data="richNoteBox()"
                              class="rounded-xl border border-slate-200 overflow-hidden">
                            @csrf
                            @foreach ($preservedQuery as $pk => $pv)
                                <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                            @endforeach
                            <div class="flex flex-wrap items-center gap-1 bg-slate-50 border-b border-slate-200 px-3 py-1.5">
                                <button type="button" @mousedown.prevent="format('bold')" class="w-7 h-7 rounded hover:bg-white text-xs font-bold text-slate-700 cursor-pointer">B</button>
                                <button type="button" @mousedown.prevent="format('italic')" class="w-7 h-7 rounded hover:bg-white text-xs italic font-serif text-slate-700 cursor-pointer">I</button>
                                <button type="button" @mousedown.prevent="format('underline')" class="w-7 h-7 rounded hover:bg-white text-xs underline text-slate-700 cursor-pointer">U</button>
                                <button type="button" @mousedown.prevent="format('strikeThrough')" class="w-7 h-7 rounded hover:bg-white text-xs line-through text-slate-700 cursor-pointer">S</button>
                                <span class="w-px h-4 bg-slate-300 mx-1"></span>
                                <button type="button" @mousedown.prevent="format('insertUnorderedList')" class="px-2 h-7 rounded hover:bg-white text-xs text-slate-700 cursor-pointer">&bull; List</button>
                                <button type="button" @mousedown.prevent="format('insertOrderedList')" class="px-2 h-7 rounded hover:bg-white text-xs text-slate-700 cursor-pointer">1. List</button>
                            </div>
                            <div contenteditable="true" x-ref="editor" data-placeholder="Add a shared sales note..."
                                 @input="sync()" @blur="sync()" @paste="pastePlain($event)"
                                 class="rich-note-editor min-h-[76px] px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none"></div>
                            <input type="hidden" name="body" :value="body">
                            <div class="bg-slate-50 border-t border-slate-200 px-3 py-2 flex justify-end">
                                <button type="submit" class="rounded-lg bg-brand-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                                    + Add Shared Note
                                </button>
                            </div>
                        </form>

                        @if ($activeClient->notes->isNotEmpty())
                            <div class="space-y-2.5">
                                @foreach ($activeClient->notes as $note)
                                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5">
                                        <div class="rich-note-content text-sm text-slate-800">{!! $note->safe_html !!}</div>
                                        <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                                            <span>
                                                <span class="font-semibold uppercase text-slate-500">{{ $note->context }}</span>
                                                &middot; {{ $note->created_at->format('M j, Y g:i A') }}
                                            </span>
                                            <form method="POST" action="{{ route('sales-manager.notes.destroy', [$activeClient, $note]) }}"
                                                  onsubmit="return confirm('Delete this shared note?')">
                                                @csrf
                                                @method('DELETE')
                                                @foreach ($preservedQuery as $pk => $pv)
                                                    <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                                                @endforeach
                                                <button type="submit" class="text-rose-500 hover:text-rose-700 font-medium cursor-pointer">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- 5. Files & Photos (Samples, Measurements, Estimates, Invoices) --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-3.5">
                        <div class="flex items-center justify-between">
                            <h3 class="text-base font-bold text-slate-900">Files &amp; Photos ({{ $activeClient->files->count() }})</h3>
                            <button type="button" @click="showUploadBox = !showUploadBox"
                                    class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                                <span x-text="showUploadBox ? 'Cancel' : '+ Upload File'"></span>
                            </button>
                        </div>

                        <form x-show="showUploadBox" x-cloak method="POST" action="{{ route('sales-manager.files.store', $activeClient) }}"
                              enctype="multipart/form-data" class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 space-y-3">
                            @csrf
                            @foreach ($preservedQuery as $pk => $pv)
                                <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                            @endforeach
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Category</label>
                                    <select name="category" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                                        <option value="sample">Sample Photo</option>
                                        <option value="measurement">Measurement File / Photo</option>
                                        <option value="estimate">Estimate Document</option>
                                        <option value="invoice">Invoice</option>
                                        <option value="site">Site Photo</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Choose File(s)</label>
                                    <input type="file" name="files[]" multiple required accept="image/*,.pdf,.csv,.xlsx,.docx"
                                           class="w-full text-xs text-slate-700 file:mr-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-700">
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="rounded-lg bg-brand-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">Upload</button>
                            </div>
                        </form>

                        @if ($activeClient->files->isNotEmpty())
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                @foreach ($activeClient->files as $file)
                                    @php $isImg = str_starts_with((string) $file->mime_type, 'image/'); @endphp
                                    <div class="rounded-xl border border-slate-200 overflow-hidden bg-slate-50 flex flex-col">
                                        <a href="{{ $file->url }}" target="_blank" rel="noopener noreferrer" class="block">
                                            @if ($isImg)
                                                <img src="{{ $file->url }}" alt="{{ $file->original_name }}" class="h-24 w-full object-cover">
                                            @else
                                                <div class="h-24 flex items-center justify-center text-xs font-bold text-slate-500 bg-slate-100">{{ strtoupper($file->category) }}</div>
                                            @endif
                                        </a>
                                        <div class="p-2 flex items-center justify-between gap-1 text-[11px]">
                                            <span class="truncate font-medium text-slate-700">{{ $file->original_name }}</span>
                                            <form method="POST" action="{{ route('sales-manager.files.destroy', [$activeClient, $file]) }}"
                                                  onsubmit="return confirm('Delete this file?')">
                                                @csrf
                                                @method('DELETE')
                                                @foreach ($preservedQuery as $pk => $pv)
                                                    <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                                                @endforeach
                                                <button type="submit" title="Delete File"
                                                        class="w-6 h-6 rounded-md bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-600 hover:border-rose-600 hover:text-white flex items-center justify-center transition cursor-pointer shrink-0">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-slate-400 italic">No sample, measurement, or estimate files uploaded yet.</p>
                        @endif
                    </div>

                    {{-- 6. Attached Clients (Grouped Nearby Visits) --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-3.5">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Attached Clients ({{ $activeClient->attachedClients->count() }})</h3>
                                <p class="text-xs text-slate-500">Group nearby or lower-priority sites for a single route visit.</p>
                            </div>
                            <button type="button" @click="showAttachModal = true"
                                    class="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                                + Attach Client
                            </button>
                        </div>

                        @forelse ($activeClient->attachedClients as $attached)
                            <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('entries.show', $attached) }}" class="text-sm font-bold text-slate-900 hover:text-brand-600 truncate block">
                                        {{ $attached->display_name }}
                                    </a>
                                    <div class="text-xs text-slate-500 truncate">
                                        {{ $attached->site_address ?: 'No address' }} &middot; {{ $buckets[$attached->bucket] ?? $attached->bucket }}
                                    </div>
                                </div>
                                <form method="POST" action="{{ route('sales-manager.attach.destroy', [$activeClient, $attached]) }}">
                                    @csrf
                                    @method('DELETE')
                                    @foreach ($preservedQuery as $pk => $pv)
                                        <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                                    @endforeach
                                    <button type="submit" class="rounded-lg px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">Remove</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic">No attached clients yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- ================= STICKY BOTTOM ACTION & NAVIGATION BAR ================= --}}
            <div class="fixed bottom-0 inset-x-0 lg:left-64 z-30 bg-white/95 backdrop-blur-md border-t border-slate-200 px-4 py-3">
                <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="showDueDateModal = true"
                                class="rounded-xl bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                            Assign Due Date
                        </button>
                        <button type="button" @click="showAttachModal = true"
                                class="hidden sm:inline-flex rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                            Attach Client
                        </button>
                        <button type="button" @click="showTransferModal = true"
                                class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Transfer
                        </button>
                    </div>

                    <div class="flex items-center gap-2 ml-auto">
                        @if ($prevClientId)
                            <a href="{{ route('sales-manager.index', array_merge($preservedQuery, ['client' => $prevClientId])) }}"
                               class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                &larr; Prev
                            </a>
                        @endif
                        @if ($nextClientId)
                            <a href="{{ route('sales-manager.index', array_merge($preservedQuery, ['client' => $nextClientId])) }}"
                               class="rounded-xl bg-slate-900 px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-slate-800 shadow-xs">
                                Next Client &rarr;
                            </a>
                        @else
                            <span class="rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-semibold text-slate-400">End of Queue</span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ================= MODALS ================= --}}

            {{-- 1. Edit Project Value Modal --}}
            <div x-show="showValueModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-slate-900/60" @click="showValueModal = false"></div>
                <div class="relative z-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-xl space-y-4">
                    <h3 class="text-lg font-bold text-slate-900">Edit Project Value</h3>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Project Value ($)</label>
                        <input type="number" step="0.01" min="0" x-model="modalValue" placeholder="e.g. 48500"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-base font-semibold">
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="showValueModal = false" class="rounded-xl bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-600 cursor-pointer">Cancel</button>
                        <button type="button" @click="saveModalValue()" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">Save Value</button>
                    </div>
                </div>
            </div>

            {{-- 2. Assign Due Date / Construction Stage Trigger Modal --}}
            <div x-show="showDueDateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-slate-900/60" @click="showDueDateModal = false"></div>
                <form method="POST" action="{{ route('sales-manager.due-date.update', $activeClient) }}"
                      class="relative z-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-xl space-y-4">
                    @csrf
                    @foreach ($preservedQuery as $pk => $pv)
                        <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                    @endforeach
                    <h3 class="text-lg font-bold text-slate-900">Assign New Due Date</h3>

                    <div class="grid grid-cols-3 gap-1.5 rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                        <button type="button" @click="dueMode = 'date'" class="rounded-lg py-1.5 cursor-pointer" :class="dueMode === 'date' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'">Specific Date</button>
                        <button type="button" @click="dueMode = 'stage'" class="rounded-lg py-1.5 cursor-pointer" :class="dueMode === 'stage' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'">CPE Stage</button>
                        <button type="button" @click="dueMode = 'clear'" class="rounded-lg py-1.5 cursor-pointer" :class="dueMode === 'clear' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'">Clear</button>
                    </div>
                    <input type="hidden" name="mode" :value="dueMode">

                    <div x-show="dueMode === 'date'">
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Reappear on Date</label>
                        <input type="date" name="due_date" value="{{ $activeClient->due_date?->toDateString() ?? now()->addWeek()->toDateString() }}"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>

                    <div x-show="dueMode === 'stage'" x-cloak>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Automatically Reappear When Construction Reaches</label>
                        <select name="due_stage_trigger" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                            @foreach ($stages as $stage)
                                <option value="{{ $stage->stage_key }}" @selected($activeClient->due_stage_trigger === $stage->stage_key)>
                                    {{ $stage->sequence }}. {{ $stage->label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <p x-show="dueMode === 'clear'" x-cloak class="text-xs text-slate-500">
                        Removes both the scheduled due date and any stage trigger from this client.
                    </p>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showDueDateModal = false" class="rounded-xl bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-600 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">Save Schedule</button>
                    </div>
                </form>
            </div>

            {{-- 3. Attach Client Modal --}}
            <div x-show="showAttachModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-slate-900/60" @click="showAttachModal = false"></div>
                <form method="POST" action="{{ route('sales-manager.attach.store', $activeClient) }}"
                      class="relative z-10 w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl space-y-4">
                    @csrf
                    @foreach ($preservedQuery as $pk => $pv)
                        <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                    @endforeach
                    <h3 class="text-lg font-bold text-slate-900">Attach Clients for Grouped Visits</h3>
                    <input type="text" x-model="attachSearch" placeholder="Filter by client name or address..."
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">

                    <div class="max-h-64 overflow-y-auto space-y-2">
                        @forelse ($attachableClients as $cand)
                            <label x-show="attachSearch === '' || @js(strtolower($cand->display_name.' '.$cand->site_address)).includes(attachSearch.toLowerCase())"
                                   class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                                <input type="checkbox" name="attached_client_ids[]" value="{{ $cand->id }}" class="mt-0.5 rounded border-slate-300 text-brand-600">
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-bold text-slate-900 truncate">{{ $cand->display_name }}</div>
                                    <div class="text-xs text-slate-500 truncate">{{ $cand->site_address ?: 'No address' }} &middot; {{ $buckets[$cand->bucket] ?? $cand->bucket }}</div>
                                </div>
                            </label>
                        @empty
                            <p class="text-xs text-slate-400 italic py-4 text-center">No other clients available to attach.</p>
                        @endforelse
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" @click="showAttachModal = false" class="rounded-xl bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-600 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">Attach Selected</button>
                    </div>
                </form>
            </div>

            {{-- 4. Transfer Client Modal --}}
            <div x-show="showTransferModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-slate-900/60" @click="showTransferModal = false"></div>
                <form method="POST" action="{{ route('sales-manager.transfer', $activeClient) }}"
                      class="relative z-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-xl space-y-4">
                    @csrf
                    @foreach ($preservedQuery as $pk => $pv)
                        <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                    @endforeach
                    <h3 class="text-lg font-bold text-slate-900">Transfer Client</h3>
                    <p class="text-xs text-slate-500">All shared notes, contacts, calls, and files stay with this client automatically.</p>

                    <div class="grid grid-cols-2 gap-2">
                        @foreach ([
                            'future'               => 'Future Clients',
                            'calling_system'       => 'Calling System',
                            'visit_in_person'      => 'Visit in Person',
                            'wait_for_development' => 'Wait for Dev',
                            'completed'            => 'Completed Job',
                            'trashed'              => 'Move to Trash',
                        ] as $tKey => $tLabel)
                            <label class="cursor-pointer">
                                <input type="radio" name="to_bucket" value="{{ $tKey }}" x-model="transferBucket" class="sr-only peer">
                                <div class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs font-bold text-center text-slate-700 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-800">
                                    {{ $tLabel }}
                                </div>
                            </label>
                        @endforeach
                    </div>

                    <div x-show="transferBucket === 'wait_for_development'" x-cloak>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Wait Months</label>
                        <input type="number" name="wait_months" x-model.number="waitMonths" min="1" max="60"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Reason <span class="font-normal text-slate-400">(optional)</span></label>
                        <input type="text" name="reason" placeholder="Optional note..."
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" @click="showTransferModal = false" class="rounded-xl bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-600 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 cursor-pointer">Confirm Transfer</button>
                    </div>
                </form>
            </div>

            {{-- 5. Mobile Queue Drawer --}}
            <div x-show="showQueueDrawer" x-cloak class="fixed inset-0 z-50 lg:hidden flex items-end">
                <div class="fixed inset-0 bg-slate-900/60" @click="showQueueDrawer = false"></div>
                <div class="relative z-10 w-full max-h-[75vh] rounded-t-2xl bg-white flex flex-col overflow-hidden shadow-2xl">
                    <div class="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
                        <span class="text-sm font-bold text-slate-900">Current Clients Queue ({{ $queue->count() }})</span>
                        <button type="button" @click="showQueueDrawer = false" class="text-xs font-semibold text-slate-500">Close</button>
                    </div>
                    <div class="divide-y divide-slate-100 overflow-y-auto">
                        @foreach ($queue as $item)
                            <a href="{{ route('sales-manager.index', array_merge($preservedQuery, ['client' => $item->id])) }}"
                               class="block px-4 py-3 {{ (int) $item->id === (int) $activeClient->id ? 'bg-brand-50 font-bold text-brand-900' : 'text-slate-800' }}">
                                <div class="text-sm font-semibold">{{ $item->display_name }}</div>
                                <div class="text-xs text-slate-500">{{ $item->site_address ?: 'No address' }}</div>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
