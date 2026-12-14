@extends('layouts.app')

@section('title', "{$meta['title']} — Construction Client Tracker")
@section('heading', $meta['title'])

@section('header-actions')
    <a href="{{ route('sections.export', ['section' => $section]) }}"
       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs sm:text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4" />
        </svg>
        <span class="hidden sm:inline">Export CSV</span>
    </a>
    @if ($section !== 'trashed')
        <a href="{{ route('entries.create') }}"
           class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition">
            + New Entry
        </a>
    @endif
@endsection

@section('content')
    <div class="space-y-5">
        {{-- Section Banner & Stats --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold text-slate-900">{{ $meta['title'] }}</h2>
                        @if ($meta['cpe_synced'])
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                CPE Auto-Synced
                            </span>
                        @elseif ($section === 'wait-for-development')
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-600/20">
                                Month Timer (Static)
                            </span>
                        @elseif ($section === 'trashed')
                            <span class="inline-flex items-center rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-600/20">
                                Archived
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                                Static Directory
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 text-xs sm:text-sm text-slate-500">{{ $meta['subtitle'] }}</p>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach ($stats as $stat)
                    @php
                        $colorClass = match ($stat['tone']) {
                            'rose'    => 'text-rose-600',
                            'emerald' => 'text-emerald-600',
                            'amber'   => 'text-amber-600',
                            default   => 'text-slate-900',
                        };
                    @endphp
                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5">
                        <div class="text-xs font-semibold text-slate-500">{{ $stat['label'] }}</div>
                        <div class="mt-1 text-2xl font-extrabold {{ $colorClass }}">{{ $stat['value'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Search Bar --}}
        <form method="GET" action="{{ route('sections.index', ['section' => $section]) }}"
              class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs flex flex-col sm:flex-row gap-2.5">
            <div class="flex-1">
                <input type="text"
                       name="q"
                       value="{{ $search }}"
                       placeholder="Search {{ strtolower($meta['title']) }} by name, address, contact, or phone..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer">
                    Search
                </button>
                @if ($search !== '')
                    <a href="{{ route('sections.index', ['section' => $section]) }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2">Reset</a>
                @endif
            </div>
        </form>

        {{-- Records List --}}
        @if ($clients->isEmpty())
            <div class="rounded-2xl bg-white border border-slate-200 p-10 text-center shadow-xs">
                <h3 class="text-base font-bold text-slate-900">No clients in {{ $meta['title'] }}</h3>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $search !== '' ? 'Try clearing your search filter.' : 'Clients routed or transferred here will show up automatically.' }}
                </p>
            </div>
        @else
            <div class="space-y-3">
                @foreach ($clients as $client)
                    @php
                        $primary = $client->contacts->first();
                        $latestNote = $client->notes->first();
                        $stageObj = $client->current_stage ? $stageMap->get($client->current_stage) : null;
                        $isWaitReady = $client->wait_until_date && $client->wait_until_date->lte($today);
                    @endphp
                    <div x-data="{ openVisit: false, openMove: false }"
                         class="rounded-2xl bg-white border border-slate-200 p-4 sm:p-5 shadow-xs hover:border-slate-300 transition space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            {{-- Left info --}}
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($section === 'trashed')
                                        <span class="text-base font-bold text-slate-900">{{ $client->display_name }}</span>
                                        @if ($client->previous_bucket)
                                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                                                From: {{ $buckets[$client->previous_bucket] ?? $client->previous_bucket }}
                                            </span>
                                        @endif
                                    @else
                                        <a href="{{ route('entries.show', $client) }}"
                                           class="text-base font-bold text-slate-900 hover:text-brand-600 transition">
                                            {{ $client->display_name }}
                                        </a>
                                    @endif

                                    @if ($section === 'wait-for-development' && $client->wait_until_date)
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $isWaitReady ? 'bg-rose-100 text-rose-700' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200' }}">
                                            {{ $isWaitReady ? 'Ready to Re-Check!' : 'Wait until '.$client->wait_until_date->format('M j, Y') }}
                                        </span>
                                    @endif

                                    @if ($meta['cpe_synced'] && $client->cpe_sync_status === 'synced')
                                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-600/20">
                                            CPE Synced
                                        </span>
                                    @endif
                                </div>

                                @if ($client->site_address)
                                    <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm text-slate-600">
                                        <span>{{ $client->site_address }}</span>
                                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($client->site_address) }}"
                                           target="_blank" rel="noopener noreferrer"
                                           class="text-xs font-semibold text-brand-600 hover:underline">
                                            Map &nearr;
                                        </a>
                                    </div>
                                @endif

                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                                    @if ($primary)
                                        <span>
                                            <span class="font-semibold text-slate-700">{{ $primary->display_role }}:</span>
                                            {{ $primary->name ?: ($primary->phone ?: $primary->email) }}
                                            @if ($primary->phone)
                                                &middot;
                                                <a href="tel:{{ preg_replace('/\D+/', '', $primary->phone) }}" class="font-semibold text-slate-700 hover:text-brand-600">
                                                    {{ $primary->phone }}
                                                </a>
                                            @endif
                                        </span>
                                    @endif

                                    @if ($stageObj)
                                        <span>
                                            <span class="font-semibold text-slate-700">Stage:</span>
                                            {{ $stageObj->label }}
                                            @if ($client->current_stage_completion !== null)
                                                ({{ $client->current_stage_completion }}%)
                                            @endif
                                        </span>
                                    @endif

                                    @if ($meta['cpe_synced'] && $client->projected_flooring_date)
                                        <span class="font-semibold text-emerald-700">
                                            Est. Flooring: {{ $client->projected_flooring_date->format('M j, Y') }}
                                        </span>
                                    @endif

                                    @if ($section === 'visit-in-person' && $client->due_date)
                                        <span class="font-semibold {{ $client->due_date->lte($today) ? 'text-rose-600' : 'text-amber-700' }}">
                                            Visit Due: {{ $client->due_date->format('M j, Y') }}
                                        </span>
                                    @endif

                                    @if ($section === 'trashed' && $client->deleted_at)
                                        <span class="text-slate-400">Trashed {{ $client->deleted_at->format('M j, Y') }}</span>
                                    @endif
                                </div>

                                @if ($latestNote)
                                    <div class="rounded-lg bg-slate-50 border border-slate-100 px-3 py-2 text-xs text-slate-600">
                                        <div class="rich-note-content line-clamp-2">{!! $latestNote->safe_html !!}</div>
                                    </div>
                                @endif
                            </div>

                            {{-- Right Quick Actions tailored per section --}}
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                @if ($section === 'visit-in-person')
                                    <button type="button" @click="openVisit = !openVisit; openMove = false"
                                            class="rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                                        Log Visit
                                    </button>
                                    <button type="button" @click="openMove = !openMove; openVisit = false"
                                            class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                                        Move
                                    </button>
                                    <a href="{{ route('entries.show', $client) }}"
                                       class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                        View
                                    </a>
                                @elseif ($section === 'wait-for-development')
                                    <form method="POST" action="{{ route('sections.wait.extend', $client) }}">
                                        @csrf
                                        <input type="hidden" name="months" value="3">
                                        <button type="submit" class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer">
                                            +3 Mo
                                        </button>
                                    </form>
                                    <button type="button" @click="openMove = !openMove"
                                            class="rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                                        Promote / Move
                                    </button>
                                    <a href="{{ route('entries.show', $client) }}"
                                       class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                        View
                                    </a>
                                @elseif ($section === 'future')
                                    <form method="POST" action="{{ route('sections.transfer', ['section' => 'future', 'client' => $client]) }}">
                                        @csrf
                                        <input type="hidden" name="to_bucket" value="current_clients">
                                        <input type="hidden" name="reason" value="Activated from Future Clients.">
                                        <button type="submit" class="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                                            → Sales Manager
                                        </button>
                                    </form>
                                    <button type="button" @click="openMove = !openMove"
                                            class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                                        Move
                                    </button>
                                    <a href="{{ route('entries.show', $client) }}"
                                       class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                        View
                                    </a>
                                @elseif ($section === 'trashed')
                                    <form method="POST" action="{{ route('sections.trashed.restore', $client->id) }}">
                                        @csrf
                                        <button type="submit" class="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                                            Restore
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('sections.trashed.force-delete', $client->id) }}"
                                          onsubmit="return confirm('Permanently delete this client and all its files? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Delete Permanently"
                                                class="w-8 h-8 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-600 hover:border-rose-600 hover:text-white flex items-center justify-center transition cursor-pointer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        {{-- Inline Log Site Visit Drawer (Visit in Person) --}}
                        @if ($section === 'visit-in-person')
                            <form x-show="openVisit" x-cloak method="POST" action="{{ route('sections.visit.log', $client) }}"
                                  class="pt-3 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 bg-slate-50/70 -mx-4 sm:-mx-5 -mb-4 sm:-mb-5 p-4 sm:p-5 rounded-b-2xl">
                                @csrf
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Observed Stage</label>
                                    <select name="actual_stage" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                        <option value="">— No change —</option>
                                        @foreach ($stages as $st)
                                            <option value="{{ $st->stage_key }}" @selected($client->current_stage === $st->stage_key)>
                                                {{ $st->sequence }}. {{ $st->label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Stage %</label>
                                    <select name="actual_completion" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                        @foreach ([0, 25, 50, 75, 100] as $pct)
                                            <option value="{{ $pct }}" @selected((int) ($client->current_stage_completion ?? 0) === $pct)>{{ $pct }}%</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Next Visit Date</label>
                                    <input type="date" name="due_date" value="{{ $client->due_date?->toDateString() }}"
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">After Visit, Move To</label>
                                    <select name="move_to" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                        <option value="stay">Stay in Visit in Person</option>
                                        <option value="current_clients">→ Sales Manager</option>
                                        <option value="calling_system">→ Calling System</option>
                                        <option value="future">→ Future Clients</option>
                                        <option value="trashed">→ Trash</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-2 lg:col-span-3">
                                    <input type="text" name="note" placeholder="Site visit note (saved to Shared Notes)..."
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                                <div class="flex justify-end">
                                    <button type="submit" class="w-full rounded-xl bg-brand-600 px-4 py-2 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer">
                                        Save Visit
                                    </button>
                                </div>
                            </form>
                        @endif

                        {{-- Inline Quick Move Drawer --}}
                        @if ($section !== 'trashed')
                            <form x-show="openMove" x-cloak method="POST" action="{{ route('sections.transfer', ['section' => $section, 'client' => $client]) }}"
                                  class="pt-3 border-t border-slate-200 flex flex-wrap items-end gap-3 bg-slate-50/70 -mx-4 sm:-mx-5 -mb-4 sm:-mb-5 p-4 sm:p-5 rounded-b-2xl">
                                @csrf
                                <input type="hidden" name="q" value="{{ $search }}">
                                <div class="min-w-[180px] flex-1">
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Move To Section</label>
                                    <select name="to_bucket" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                        @foreach ($buckets as $bKey => $bLabel)
                                            @continue($bKey === $meta['bucket'])
                                            <option value="{{ $bKey }}">{{ $bLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="min-w-[200px] flex-1">
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Reason <span class="text-slate-400">(optional)</span></label>
                                    <input type="text" name="reason" placeholder="Optional transfer note..."
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                </div>
                                <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 cursor-pointer">
                                    Confirm Move
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>

            <div>
                {{ $clients->links() }}
            </div>
        @endif
    </div>
@endsection
