@extends('layouts.app')

@section('title', 'Entries — Construction Client Tracker')
@section('heading', 'Route Entries')

@section('header-actions')
    <a href="{{ route('entries.imports.index') }}"
       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">
        <span>CSV Import</span>
    </a>
    <a href="{{ route('entries.create') }}"
       class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
        </svg>
        <span>New Entry</span>
    </a>
@endsection

@section('content')
    <div class="space-y-5">
        {{-- Search & Bucket Filter Bar --}}
        <form method="GET" action="{{ route('entries.index') }}" class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs flex flex-col sm:flex-row gap-3">
            <div class="flex-1">
                <input type="text"
                       name="q"
                       value="{{ $search }}"
                       placeholder="Search by client/project name, address, contact name, phone, or email..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
            </div>

            <select name="bucket"
                    class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                <option value="">All Sections</option>
                @foreach ($buckets as $key => $label)
                    <option value="{{ $key }}" @selected($bucket === $key)>{{ $label }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 transition cursor-pointer">
                    Filter
                </button>
                @if ($search !== '' || $bucket !== '')
                    <a href="{{ route('entries.index') }}" class="text-xs font-medium text-slate-500 hover:text-slate-800 px-2">Reset</a>
                @endif
            </div>
        </form>

        {{-- Entries List --}}
        @if ($clients->isEmpty())
            <div class="rounded-2xl bg-white border border-slate-200 p-10 text-center shadow-xs">
                <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <h3 class="text-base font-bold text-slate-900">No entries yet</h3>
                <p class="mt-1 text-sm text-slate-500">Add your first construction project or client—every field is optional.</p>
                <a href="{{ route('entries.create') }}"
                   class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 transition">
                    + Create First Entry
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 gap-3">
                @foreach ($clients as $client)
                    @php
                        $primaryContact = $client->contacts->first();
                        $latestNote = $client->notes->first();
                    @endphp
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 sm:p-5 shadow-xs hover:border-brand-300 hover:shadow-sm transition">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('entries.show', $client) }}"
                                       class="text-base font-bold text-slate-900 hover:text-brand-600 transition truncate">
                                        {{ $client->display_name }}
                                    </a>
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">
                                        {{ $buckets[$client->bucket] ?? $client->bucket }}
                                    </span>
                                    @if ($client->cpe_sync_status === 'synced')
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                            CPE Synced
                                        </span>
                                    @endif
                                </div>

                                @if ($client->site_address)
                                    <p class="mt-1 text-xs sm:text-sm text-slate-600">{{ $client->site_address }}</p>
                                @endif

                                <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-slate-500">
                                    @if ($primaryContact)
                                        <span>
                                            <span class="font-semibold text-slate-700">{{ $primaryContact->display_role }}:</span>
                                            {{ $primaryContact->name ?: ($primaryContact->phone ?: $primaryContact->email) }}
                                            @if ($primaryContact->name && $primaryContact->phone)
                                                &middot; {{ $primaryContact->phone }}
                                            @endif
                                            @if ($client->contacts_count > 1)
                                                <span class="text-brand-600 font-semibold">+{{ $client->contacts_count - 1 }} more</span>
                                            @endif
                                        </span>
                                    @endif

                                    @if ($client->current_stage)
                                        <span>
                                            <span class="font-semibold text-slate-700">Stage:</span>
                                            {{ $stages[$client->current_stage] ?? $client->current_stage }}
                                            @if ($client->current_stage_completion !== null)
                                                ({{ $client->current_stage_completion }}%)
                                            @endif
                                        </span>
                                    @endif

                                    @if ($client->projected_flooring_date)
                                        <span>
                                            <span class="font-semibold text-emerald-700">Est. Flooring:</span>
                                            {{ $client->projected_flooring_date->format('M j, Y') }}
                                        </span>
                                    @endif

                                    @if ($client->due_date)
                                        <span>
                                            <span class="font-semibold text-amber-700">Due:</span>
                                            {{ $client->due_date->format('M j, Y') }}
                                        </span>
                                    @endif
                                </div>

                                @if ($latestNote)
                                    <div class="mt-2.5 rounded-lg bg-slate-50 border border-slate-100 px-3 py-2 text-xs text-slate-600">
                                        <div class="rich-note-content line-clamp-3">{!! $latestNote->safe_html !!}</div>
                                        @if ($client->notes_count > 1)
                                            <div class="mt-1 text-[10px] font-semibold text-brand-600">+{{ $client->notes_count - 1 }} more {{ $client->notes_count - 1 === 1 ? 'note' : 'notes' }}</div>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <a href="{{ route('entries.show', $client) }}"
                                   class="rounded-lg bg-brand-50 border border-brand-200 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition">
                                    View
                                </a>
                                <a href="{{ route('entries.edit', $client) }}"
                                   class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                                    Edit
                                </a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div>
                {{ $clients->links() }}
            </div>
        @endif
    </div>
@endsection
