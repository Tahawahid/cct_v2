@extends('layouts.app')

@section('title', 'Calling System — Construction Client Tracker')
@section('heading', 'Calling System')

@section('header-actions')
    <a href="{{ route('calling-system.export') }}"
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
        'lane' => $lane,
        'q'    => $search,
    ], static fn ($v) => $v !== null && $v !== '');
@endphp

@section('content')
    <div x-data="{
            showQueueDrawer: false,
            showCorrectionBox: false,
            answered: 1,
            outcome: '',
            moveTo: 'stay',
            waitMonths: 3,
            selectedContactId: {{ $activeClient?->contacts->first()?->id ?? 'null' }},
         }"
         class="space-y-5 pb-24">

        {{-- ================= CLICKABLE LANE STAT CARDS ================= --}}
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            <a href="{{ route('calling-system.index', array_filter(['lane' => 'ready', 'q' => $search])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $lane === 'ready' ? 'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/40' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="text-xs font-semibold text-slate-500">Ready to Call</div>
                <div class="mt-1 text-2xl font-extrabold text-emerald-600">{{ $stats['ready'] }}</div>
            </a>

            <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                <div class="text-xs font-semibold text-slate-500">Due Today / Overdue</div>
                <div class="mt-1 text-2xl font-extrabold text-rose-600">{{ $stats['due_now'] }}</div>
            </div>

            <a href="{{ route('calling-system.index', array_filter(['lane' => 'cooldown', 'q' => $search])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $lane === 'cooldown' ? 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/40' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="text-xs font-semibold text-slate-500">Cooldown ({{ (int) $cooldownHours }}h)</div>
                <div class="mt-1 text-2xl font-extrabold text-amber-600">{{ $stats['cooldown'] }}</div>
            </a>

            <a href="{{ route('calling-system.index', array_filter(['lane' => 'scheduled', 'q' => $search])) }}"
               class="rounded-2xl bg-white border p-4 shadow-xs transition {{ $lane === 'scheduled' ? 'border-sky-500 ring-2 ring-sky-500/20 bg-sky-50/40' : 'border-slate-200 hover:border-sky-300' }}">
                <div class="text-xs font-semibold text-slate-500">Scheduled Later</div>
                <div class="mt-1 text-2xl font-extrabold text-sky-600">{{ $stats['scheduled'] }}</div>
            </a>

            <a href="{{ route('calling-system.index', array_filter(['lane' => 'all', 'q' => $search])) }}"
               class="col-span-2 lg:col-span-1 rounded-2xl border p-4 shadow-xs transition {{ $lane === 'all' ? 'bg-slate-900 text-white border-slate-900 ring-2 ring-slate-900/20' : 'bg-slate-900 text-white border-slate-800 hover:bg-slate-800' }}">
                <div class="text-xs font-semibold text-slate-400">All Calling Leads</div>
                <div class="mt-1 text-2xl font-extrabold text-white">{{ $stats['total'] }}</div>
            </a>
        </div>

        {{-- ================= SEARCH & LANE BAR ================= --}}
        <form method="GET" action="{{ route('calling-system.index') }}" class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs flex flex-col sm:flex-row gap-2.5">
            <input type="hidden" name="lane" value="{{ $lane }}">
            <div class="flex-1">
                <input type="text"
                       name="q"
                       value="{{ $search }}"
                       placeholder="Search calling leads by name, address, contact, or phone..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer">
                    Search
                </button>
                @if ($search !== '')
                    <a href="{{ route('calling-system.index', ['lane' => $lane]) }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2">Reset</a>
                @endif
                @if ($queue->isNotEmpty())
                    <button type="button" @click="showQueueDrawer = true"
                            class="lg:hidden rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 cursor-pointer">
                        Queue ({{ $queue->count() }})
                    </button>
                @endif
            </div>
        </form>

        @if (! $activeClient)
            <div class="rounded-2xl bg-white border border-slate-200 p-10 text-center shadow-xs space-y-3">
                <h3 class="text-base font-bold text-slate-900">No leads in this calling lane</h3>
                <p class="text-sm text-slate-500">
                    @if ($lane === 'ready' && $stats['total'] > 0)
                        All {{ $stats['total'] }} calling leads are currently in cooldown or scheduled for a future date.
                    @else
                        Add a new entry routed to Calling System, or switch to another lane above.
                    @endif
                </p>
                <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                    @if ($lane !== 'all' && $stats['total'] > 0)
                        <a href="{{ route('calling-system.index', ['lane' => 'all']) }}" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white">
                            View All {{ $stats['total'] }} Leads
                        </a>
                    @endif
                    <a href="{{ route('entries.create') }}" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white">+ New Entry</a>
                </div>
            </div>
        @else
            @php
                $currentStageObj = $activeClient->current_stage ? $stageMap->get($activeClient->current_stage) : null;
                $overallPercent = $activeClient->cpe_overall_percent !== null
                    ? round((float) $activeClient->cpe_overall_percent * 100, 1)
                    : null;
                $latestRun = $activeClient->cpePredictionRuns->first();
                $missesLeft = max(0, \App\Services\CallingQueueService::MAX_MISSED_CALLS_BEFORE_VISIT - (int) $activeClient->missed_call_count);
            @endphp

            {{-- ================= 2-COLUMN WORKSPACE: QUEUE RAIL + CALL CARD ================= --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                {{-- LEFT QUEUE RAIL (Desktop) --}}
                <aside class="hidden lg:block lg:col-span-4 rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden sticky top-20">
                    <div class="px-4 py-3 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">{{ ucfirst($lane) }} Queue</span>
                        <span class="text-xs font-semibold text-brand-700">{{ $activeIndex + 1 }} of {{ $queue->count() }}</span>
                    </div>
                    <div class="divide-y divide-slate-100 max-h-[calc(100vh-14rem)] overflow-y-auto">
                        @foreach ($queue as $item)
                            @php
                                $isSelected = (int) $item->id === (int) $activeClient->id;
                                $itemStage = $item->current_stage ? $stageMap->get($item->current_stage) : null;
                            @endphp
                            <a href="{{ route('calling-system.index', array_merge($preservedQuery, ['client' => $item->id])) }}"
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
                                    @if ($item->call_urgency)
                                        <span class="rounded-md px-1.5 py-0.5 text-[10px] font-bold shrink-0 {{ $item->call_urgency >= 8 ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }}">
                                            U{{ $item->call_urgency }}
                                        </span>
                                    @endif
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                                    @if ($itemStage)
                                        <span class="rounded bg-slate-100 text-slate-700 px-1.5 py-0.5">{{ $itemStage->label }}</span>
                                    @endif
                                    <span class="rounded bg-slate-100 text-slate-600 px-1.5 py-0.5">
                                        {{ $item->call_count }} {{ $item->call_count === 1 ? 'call' : 'calls' }}
                                        @if ($item->missed_call_count > 0)
                                            &middot; {{ $item->missed_call_count }}/5 miss
                                        @endif
                                    </span>
                                    @if ($item->due_date)
                                        <span class="rounded bg-rose-50 text-rose-700 px-1.5 py-0.5">
                                            {{ $item->due_date->format('M j') }}
                                        </span>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </aside>

                {{-- RIGHT ACTIVE CALLING WORKSPACE --}}
                <div class="lg:col-span-8 space-y-5">
                    {{-- 1. Lead Header & Contacts with 1-Click Call / WhatsApp --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-bold text-slate-400">#{{ $activeIndex + 1 }}/{{ $queue->count() }}</span>
                                    <h2 class="text-xl sm:text-2xl font-bold text-slate-900">{{ $activeClient->display_name }}</h2>
                                </div>

                                @if ($activeClient->site_address)
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-600">
                                        <span>{{ $activeClient->site_address }}</span>
                                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($activeClient->site_address) }}"
                                           target="_blank" rel="noopener noreferrer"
                                           class="text-xs font-semibold text-brand-600 hover:underline">
                                            Map &nearr;
                                        </a>
                                    </div>
                                @endif

                                <div class="mt-2.5 flex flex-wrap items-center gap-2 text-xs font-semibold">
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-slate-700">
                                        Cycle Calls: {{ $activeClient->call_count }} &middot; Missed: {{ $activeClient->missed_call_count }}/5
                                    </span>
                                    @if ($activeClient->call_urgency)
                                        <span class="rounded-lg px-2.5 py-1 {{ $activeClient->call_urgency >= 8 ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                            Urgency: {{ $activeClient->call_urgency }}/10
                                        </span>
                                    @endif
                                    @if ($activeClient->due_date)
                                        <span class="rounded-lg bg-sky-50 text-sky-800 ring-1 ring-sky-200 px-2.5 py-1">
                                            Callback: {{ $activeClient->due_date->format('M j, Y') }}
                                        </span>
                                    @endif
                                    @if ($activeClient->getAttribute('calling_lane') === 'cooldown' && $activeClient->getAttribute('cooldown_ends_at'))
                                        <span class="rounded-lg bg-amber-50 text-amber-800 ring-1 ring-amber-200 px-2.5 py-1">
                                            Cooldown until {{ $activeClient->getAttribute('cooldown_ends_at')->format('M j, g:i A') }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <a href="{{ route('entries.show', $activeClient) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    Profile
                                </a>
                                <a href="{{ route('entries.edit', $activeClient) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    Edit
                                </a>
                            </div>
                        </div>

                        {{-- 5-miss warning banner --}}
                        @if ($missesLeft === 1)
                            <div class="rounded-xl bg-amber-50 border border-amber-300 px-3.5 py-2.5 text-xs font-semibold text-amber-900">
                                4/5 missed calls logged — one more missed call will automatically move this lead to <span class="underline">Visit in Person</span>.
                            </div>
                        @endif

                        {{-- Contact Cards with Call & WhatsApp --}}
                        <div class="pt-2 border-t border-slate-100 space-y-2.5">
                            <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Select Contact to Call</div>
                            @if ($activeClient->contacts->isEmpty())
                                <div class="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-4 text-xs text-slate-500 flex items-center justify-between">
                                    <span>No phone numbers on file yet.</span>
                                    <a href="{{ route('entries.edit', $activeClient) }}" class="font-semibold text-brand-600 hover:underline">+ Add Person</a>
                                </div>
                            @else
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    @foreach ($activeClient->contacts as $contact)
                                        @php
                                            $waUrl = \App\Http\Controllers\CallingSystemController::whatsappUrl($contact->phone);
                                            $telDigits = preg_replace('/\D+/', '', (string) $contact->phone);
                                        @endphp
                                        <div @click="selectedContactId = {{ $contact->id }}"
                                             class="rounded-xl border p-3.5 transition cursor-pointer space-y-2.5"
                                             :class="selectedContactId === {{ $contact->id }} ? 'border-brand-500 bg-brand-50/40 ring-1 ring-brand-500/20' : 'border-slate-200 bg-slate-50/70 hover:border-slate-300'">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="rounded-md bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-700">{{ $contact->display_role }}</span>
                                                <span class="text-[11px] font-semibold" :class="selectedContactId === {{ $contact->id }} ? 'text-brand-600' : 'text-slate-400'"
                                                      x-text="selectedContactId === {{ $contact->id }} ? '● Selected' : 'Select'"></span>
                                            </div>
                                            <div>
                                                <div class="text-sm font-bold text-slate-900">{{ $contact->name ?: 'Unnamed Contact' }}</div>
                                                @if ($contact->phone)
                                                    <div class="text-xs font-mono font-semibold text-slate-700 mt-0.5">{{ $contact->phone }}</div>
                                                @endif
                                                @if ($contact->email)
                                                    <div class="text-[11px] text-slate-500 truncate">{{ $contact->email }}</div>
                                                @endif
                                            </div>
                                            @if ($telDigits)
                                                <div class="flex items-center gap-2 pt-0.5" @click.stop>
                                                    <a href="tel:{{ $telDigits }}"
                                                       class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 transition">
                                                        Call
                                                    </a>
                                                    @if ($waUrl)
                                                        <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                                                           class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-teal-700 transition">
                                                            WhatsApp
                                                        </a>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- 2. Log Call Outcome Card --}}
                    <form method="POST" action="{{ route('calling-system.log-call', $activeClient) }}"
                          class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                        @csrf
                        @foreach ($preservedQuery as $pk => $pv)
                            <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                        @endforeach
                        <input type="hidden" name="contact_id" :value="selectedContactId">
                        <input type="hidden" name="answered" :value="answered">

                        <div>
                            <h3 class="text-base font-bold text-slate-900">Log Call Outcome</h3>
                            <p class="text-xs text-slate-500">Record the call result, set a callback date, or move directly into Sales Manager.</p>
                        </div>

                        {{-- Answered vs Missed Toggle --}}
                        <div class="grid grid-cols-2 gap-2.5">
                            <button type="button" @click="answered = 1"
                                    class="rounded-xl py-2.5 text-sm font-bold border-2 transition cursor-pointer"
                                    :class="answered === 1 ? 'bg-emerald-600 border-emerald-600 text-white shadow-xs' : 'bg-emerald-50 border-emerald-200 text-emerald-800 hover:bg-emerald-100'">
                                ✓ Answered
                            </button>
                            <button type="button" @click="answered = 0"
                                    class="rounded-xl py-2.5 text-sm font-bold border-2 transition cursor-pointer"
                                    :class="answered === 0 ? 'bg-rose-600 border-rose-600 text-white shadow-xs' : 'bg-rose-50 border-rose-200 text-rose-800 hover:bg-rose-100'">
                                ✕ Missed / No Answer
                            </button>
                        </div>

                        {{-- Quick Outcome Presets --}}
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1.5">Outcome <span class="font-normal text-slate-400">(tap preset or type)</span></label>
                            <div class="flex flex-wrap gap-1.5 mb-2">
                                @foreach ([
                                    'Spoke — Interested',
                                    'Requested Measurement',
                                    'Requested Callback',
                                    'Left Voicemail',
                                    'No Answer',
                                    'Not Ready Yet',
                                ] as $preset)
                                    <button type="button"
                                            @click="outcome = @js($preset); if (@js($preset) === 'Requested Measurement') { moveTo = 'current_clients'; answered = 1; } else if (@js($preset) === 'No Answer' || @js($preset) === 'Left Voicemail') { answered = 0; }"
                                            class="rounded-full border px-2.5 py-1 text-[11px] font-semibold transition cursor-pointer"
                                            :class="outcome === @js($preset) ? 'bg-slate-900 border-slate-900 text-white' : 'bg-slate-50 border-slate-200 text-slate-700 hover:border-slate-300'">
                                        {{ $preset }}
                                    </button>
                                @endforeach
                            </div>
                            <input type="text" name="outcome" x-model="outcome" placeholder="e.g. Spoke with builder, wants quote next week..."
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-brand-500 focus:outline-none">
                        </div>

                        {{-- Call Notes --}}
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Call Notes <span class="font-normal text-slate-400">(optional)</span></label>
                            <textarea name="notes" rows="2" placeholder="Details from the conversation..."
                                      class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-brand-500 focus:outline-none"></textarea>
                            <label class="mt-1.5 inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                                <input type="checkbox" name="copy_to_shared_notes" value="1" checked class="rounded border-slate-300 text-brand-600">
                                <span>Also copy call note into Shared Client Notes</span>
                            </label>
                        </div>

                        {{-- Next Action / Bucket Transfer --}}
                        <div class="space-y-2">
                            <label class="block text-xs font-semibold text-slate-600">After This Call, Move Lead To:</label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                @foreach ([
                                    'stay'                 => 'Stay in Calling',
                                    'current_clients'      => '→ Sales Manager',
                                    'visit_in_person'      => '→ Visit in Person',
                                    'future'               => '→ Future Clients',
                                    'wait_for_development' => '→ Wait for Dev',
                                    'trashed'              => '→ Move to Trash',
                                ] as $mKey => $mLabel)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="move_to" value="{{ $mKey }}" x-model="moveTo" class="sr-only peer">
                                        <div class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-center text-slate-700 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-800 transition">
                                            {{ $mLabel }}
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Schedule + Urgency Row --}}
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">Callback / Due Date</label>
                                <input type="date" name="due_date" value="{{ $activeClient->due_date?->toDateString() }}"
                                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">Urgency (1–10)</label>
                                <input type="number" name="call_urgency" min="1" max="10" value="{{ $activeClient->call_urgency }}"
                                       placeholder="1–10"
                                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            </div>
                            <div x-show="moveTo === 'wait_for_development'" x-cloak>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">Wait Months</label>
                                <input type="number" name="wait_months" x-model.number="waitMonths" min="1" max="60"
                                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            </div>
                        </div>

                        <div class="flex justify-end pt-1">
                            <button type="submit"
                                    class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-700 shadow-xs transition cursor-pointer">
                                <span>Save Call &amp; Continue &rarr;</span>
                            </button>
                        </div>
                    </form>

                    {{-- 3. CPE Stage Strip + 1-Tap Correct Stage --}}
                    <div class="rounded-2xl bg-slate-900 text-white p-5 shadow-xs space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Construction Stage (CPE Synced)</div>
                                @if ($currentStageObj)
                                    <div class="mt-0.5 text-lg font-bold">
                                        {{ $currentStageObj->sequence }}. {{ $currentStageObj->label }}
                                        @if ($activeClient->current_stage_completion !== null)
                                            <span class="text-sky-300 text-base font-semibold">({{ $activeClient->current_stage_completion }}%)</span>
                                        @endif
                                    </div>
                                @else
                                    <div class="mt-0.5 text-sm text-slate-300">No stage recorded yet</div>
                                @endif
                            </div>

                            <div class="flex items-center gap-3">
                                @if ($activeClient->projected_flooring_date)
                                    <div class="text-right">
                                        <div class="text-[10px] uppercase tracking-wider text-slate-400">Est. Flooring</div>
                                        <div class="text-sm font-bold text-emerald-300">{{ $activeClient->projected_flooring_date->format('M j, Y') }}</div>
                                    </div>
                                @endif
                                <button type="button" @click="showCorrectionBox = !showCorrectionBox"
                                        class="rounded-xl bg-slate-800 border border-slate-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700 cursor-pointer">
                                    <span x-text="showCorrectionBox ? 'Close' : 'Correct Stage'"></span>
                                </button>
                            </div>
                        </div>

                        @if ($overallPercent !== null)
                            <div class="h-2 w-full rounded-full bg-slate-700 overflow-hidden">
                                <div class="h-full rounded-full bg-emerald-400" style="width: {{ min(100, max(0, $overallPercent)) }}%"></div>
                            </div>
                        @endif

                        <form x-show="showCorrectionBox" x-cloak method="POST" action="{{ route('calling-system.correct-stage', $activeClient) }}"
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

                    {{-- 4. Call History + Shared Notes --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        {{-- Call History --}}
                        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-3">
                            <h3 class="text-base font-bold text-slate-900">Call History ({{ $activeClient->calls->count() }})</h3>
                            @forelse ($activeClient->calls as $call)
                                <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3 text-xs space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold {{ $call->answered ? 'text-emerald-700' : 'text-rose-600' }}">
                                            {{ $call->answered ? '✓ Answered' : '✕ Missed' }}
                                        </span>
                                        <span class="text-[11px] text-slate-400">{{ $call->called_at->format('M j, g:i A') }}</span>
                                    </div>
                                    @if ($call->outcome)
                                        <div class="font-semibold text-slate-800">{{ $call->outcome }}</div>
                                    @endif
                                    @if ($call->notes)
                                        <div class="text-slate-600">{{ $call->notes }}</div>
                                    @endif
                                    @if ($call->contact)
                                        <div class="text-[11px] text-slate-400">Contact: {{ $call->contact->name ?: $call->phone_dialed }}</div>
                                    @endif
                                </div>
                            @empty
                                <p class="text-xs text-slate-400 italic">No calls logged for this lead yet.</p>
                            @endforelse
                        </div>

                        {{-- Shared Client Notes --}}
                        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-3">
                            <h3 class="text-base font-bold text-slate-900">Shared Notes ({{ $activeClient->notes->count() }})</h3>

                            <form method="POST" action="{{ route('calling-system.notes.store', $activeClient) }}" x-data="richNoteBox()"
                                  class="rounded-xl border border-slate-200 overflow-hidden">
                                @csrf
                                @foreach ($preservedQuery as $pk => $pv)
                                    <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                                @endforeach
                                <div class="flex flex-wrap items-center gap-1 bg-slate-50 border-b border-slate-200 px-2.5 py-1.5">
                                    <button type="button" @mousedown.prevent="format('bold')" class="w-7 h-7 rounded hover:bg-white text-xs font-bold text-slate-700 cursor-pointer">B</button>
                                    <button type="button" @mousedown.prevent="format('italic')" class="w-7 h-7 rounded hover:bg-white text-xs italic font-serif text-slate-700 cursor-pointer">I</button>
                                    <button type="button" @mousedown.prevent="format('underline')" class="w-7 h-7 rounded hover:bg-white text-xs underline text-slate-700 cursor-pointer">U</button>
                                    <button type="button" @mousedown.prevent="format('insertUnorderedList')" class="px-2 h-7 rounded hover:bg-white text-xs text-slate-700 cursor-pointer">&bull; List</button>
                                </div>
                                <div contenteditable="true" x-ref="editor" data-placeholder="Add a shared note..."
                                     @input="sync()" @blur="sync()" @paste="pastePlain($event)"
                                     class="rich-note-editor min-h-[70px] px-3 py-2 text-sm text-slate-900 focus:outline-none"></div>
                                <input type="hidden" name="body" :value="body">
                                <div class="bg-slate-50 border-t border-slate-200 px-2.5 py-1.5 flex justify-end">
                                    <button type="submit" class="rounded-lg bg-brand-600 px-3 py-1 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                                        + Add Note
                                    </button>
                                </div>
                            </form>

                            <div class="space-y-2 max-h-72 overflow-y-auto">
                                @forelse ($activeClient->notes as $note)
                                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3">
                                        <div class="rich-note-content text-xs text-slate-800">{!! $note->safe_html !!}</div>
                                        <div class="mt-1.5 flex items-center justify-between text-[10px] text-slate-400">
                                            <span>{{ strtoupper($note->context) }} &middot; {{ $note->created_at->format('M j, g:i A') }}</span>
                                            <form method="POST" action="{{ route('calling-system.notes.destroy', [$activeClient, $note]) }}"
                                                  onsubmit="return confirm('Delete this note?')">
                                                @csrf
                                                @method('DELETE')
                                                @foreach ($preservedQuery as $pk => $pv)
                                                    <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                                                @endforeach
                                                <button type="submit" class="text-rose-500 hover:text-rose-700 font-semibold cursor-pointer">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-xs text-slate-400 italic">No shared notes yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Sticky Bottom Queue Nav --}}
            <div class="fixed bottom-0 inset-x-0 lg:left-64 z-30 bg-white/95 backdrop-blur-md border-t border-slate-200 px-4 py-3">
                <div class="max-w-7xl mx-auto flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-500">
                        Lead {{ $activeIndex + 1 }} of {{ $queue->count() }} in {{ ucfirst($lane) }}
                    </span>
                    <div class="flex items-center gap-2">
                        @if ($prevClientId)
                            <a href="{{ route('calling-system.index', array_merge($preservedQuery, ['client' => $prevClientId])) }}"
                               class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                &larr; Prev
                            </a>
                        @endif
                        @if ($nextClientId)
                            <a href="{{ route('calling-system.index', array_merge($preservedQuery, ['client' => $nextClientId])) }}"
                               class="rounded-xl bg-slate-900 px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-slate-800 shadow-xs">
                                Next Lead &rarr;
                            </a>
                        @else
                            <span class="rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-semibold text-slate-400">End of Lane</span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Mobile Queue Drawer --}}
            <div x-show="showQueueDrawer" x-cloak class="fixed inset-0 z-50 lg:hidden flex items-end">
                <div class="fixed inset-0 bg-slate-900/60" @click="showQueueDrawer = false"></div>
                <div class="relative z-10 w-full max-h-[75vh] rounded-t-2xl bg-white flex flex-col overflow-hidden shadow-2xl">
                    <div class="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
                        <span class="text-sm font-bold text-slate-900">{{ ucfirst($lane) }} Queue ({{ $queue->count() }})</span>
                        <button type="button" @click="showQueueDrawer = false" class="text-xs font-semibold text-slate-500">Close</button>
                    </div>
                    <div class="divide-y divide-slate-100 overflow-y-auto">
                        @foreach ($queue as $item)
                            <a href="{{ route('calling-system.index', array_merge($preservedQuery, ['client' => $item->id])) }}"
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
