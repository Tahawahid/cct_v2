@extends('layouts.app')

@section('title', "{$client->display_name} — Entry")
@section('heading', $client->display_name)

@section('header-actions')
    <a href="{{ route('entries.index') }}"
       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs sm:text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
        &larr; Entries
    </a>
    <a href="{{ route('entries.edit', $client) }}"
       class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition">
        Edit Entry
    </a>
@endsection

@section('content')
    @php
        $currentStageObj = $client->current_stage ? $stageMap->get($client->current_stage) : null;
        $overallPercent = $client->cpe_overall_percent !== null
            ? round((float) $client->cpe_overall_percent * 100, 1)
            : null;
        $timelineStages = data_get($client->cpe_timeline, 'stages', []);
    @endphp

    <div class="space-y-6">
        {{-- ================= TOP HERO SUMMARY ================= --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs" x-data="{ showTransfer: false, targetBucket: '{{ $client->bucket }}' }">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl sm:text-2xl font-bold text-slate-900">{{ $client->display_name }}</h2>
                        <span class="inline-flex items-center rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-semibold text-white">
                            {{ $buckets[$client->bucket] ?? $client->bucket }}
                        </span>
                        @if ($client->cpe_sync_status === 'synced')
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                CPE Synced
                            </span>
                        @elseif ($client->cpe_sync_status === 'incomplete')
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                CPE Needs Stage
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                                Static
                            </span>
                        @endif
                    </div>

                    @if ($client->site_address)
                        <div class="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                            <span>{{ $client->site_address }}</span>
                            <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($client->site_address) }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="inline-flex items-center gap-1 text-xs font-semibold text-brand-600 hover:underline">
                                Open Map &nearr;
                            </a>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2 pt-1 text-xs">
                        @if ($client->building_type)
                            <span class="rounded-lg bg-slate-100 px-2.5 py-1 font-medium text-slate-700">
                                {{ $buildingTypes[$client->building_type] ?? $client->building_type }}
                                @if (($client->number_of_units ?? 1) > 1)
                                    &middot; {{ $client->number_of_units }} units
                                @endif
                            </span>
                        @elseif (($client->number_of_units ?? 1) > 1)
                            <span class="rounded-lg bg-slate-100 px-2.5 py-1 font-medium text-slate-700">
                                {{ $client->number_of_units }} units
                            </span>
                        @endif

                        @if ($client->due_date)
                            <span class="rounded-lg px-2.5 py-1 font-semibold {{ $client->due_date->isPast() && ! $client->due_date->isToday() ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200' }}">
                                Due: {{ $client->due_date->format('M j, Y') }}
                            </span>
                        @endif

                        @if ($client->due_stage_trigger)
                            <span class="rounded-lg bg-indigo-50 px-2.5 py-1 font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                Reappears at: {{ $stageMap->get($client->due_stage_trigger)?->label ?? $client->due_stage_trigger }}
                            </span>
                        @endif

                        @if ($client->wait_until_date)
                            <span class="rounded-lg bg-amber-50 px-2.5 py-1 font-semibold text-amber-800 ring-1 ring-amber-200">
                                Wait Until: {{ $client->wait_until_date->format('M j, Y') }}
                            </span>
                        @endif

                        @if ($client->project_value !== null)
                            <span class="rounded-lg bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                Value: ${{ number_format((float) $client->project_value, 0) }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="button"
                            @click="showTransfer = !showTransfer"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                        Move Section
                    </button>
                </div>
            </div>

            {{-- Quick Transfer Bar --}}
            <form x-show="showTransfer" x-cloak method="POST" action="{{ route('entries.transfer', $client) }}"
                  class="mt-4 pt-4 border-t border-slate-200 flex flex-wrap items-end gap-3">
                @csrf
                <div class="min-w-[180px] flex-1">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Move to Section</label>
                    <select name="to_bucket" x-model="targetBucket"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900">
                        @foreach ($buckets as $bKey => $bLabel)
                            <option value="{{ $bKey }}">{{ $bLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="targetBucket === 'wait_for_development'" x-cloak class="w-32">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Wait Months</label>
                    <input type="number" name="wait_months" value="3" min="1" max="60"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900">
                </div>

                <div class="min-w-[200px] flex-1">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Reason <span class="font-normal text-slate-400">(optional)</span></label>
                    <input type="text" name="reason" placeholder="Optional note for transfer history..."
                           class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900">
                </div>

                <button type="submit"
                        class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 transition cursor-pointer">
                    Confirm Move
                </button>
            </form>
        </div>

        {{-- ================= MAIN 2-COLUMN GRID ================= --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            {{-- LEFT / MAIN COLUMN (2/3) --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- 1. Construction Stage & CPE Card --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4"
                     x-data="{ showCorrection: false, showTimeline: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Construction Stage & Prediction</h3>
                            <p class="text-xs text-slate-500">Live progress anchored to CPE rules. Override anytime when you spot a different stage in the field.</p>
                        </div>
                        <button type="button"
                                @click="showCorrection = !showCorrection"
                                class="rounded-xl border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition cursor-pointer">
                            <span x-text="showCorrection ? 'Cancel Override' : 'Correct Stage'"></span>
                        </button>
                    </div>

                    @if ($currentStageObj)
                        <div class="rounded-xl bg-slate-900 text-white p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="text-[11px] uppercase tracking-wider text-slate-400">Current Stage</div>
                                    <div class="text-lg font-bold">
                                        {{ $currentStageObj->sequence }}. {{ $currentStageObj->label }}
                                        @if ($client->current_stage_completion !== null)
                                            <span class="text-sky-300 font-semibold text-base">({{ $client->current_stage_completion }}%)</span>
                                        @endif
                                    </div>
                                    @if ($client->current_stage_completion !== null && isset($checkpoints[$client->current_stage][$client->current_stage_completion]))
                                        <div class="text-xs text-slate-300 mt-0.5">{{ $checkpoints[$client->current_stage][$client->current_stage_completion] }}</div>
                                    @endif
                                </div>

                                @if ($client->projected_flooring_date)
                                    <div class="text-left sm:text-right">
                                        <div class="text-[11px] uppercase tracking-wider text-slate-400">Projected Flooring</div>
                                        <div class="text-base font-bold text-emerald-300">{{ $client->projected_flooring_date->format('M j, Y') }}</div>
                                        @if ($latestRun)
                                            <div class="text-[11px] text-slate-400">{{ $latestRun->projected_days }} days &middot; {{ (float) $latestRun->total_multiplier }}x pace</div>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            @if ($overallPercent !== null)
                                <div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-300 mb-1">
                                        <span>Overall Build Progress</span>
                                        <span class="font-semibold">{{ $overallPercent }}%</span>
                                    </div>
                                    <div class="h-2 w-full rounded-full bg-slate-700 overflow-hidden">
                                        <div class="h-full rounded-full bg-emerald-400 transition-all" style="width: {{ min(100, max(0, $overallPercent)) }}%"></div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-4 text-xs text-slate-500">
                            No construction stage recorded yet. Click <span class="font-semibold text-slate-700">Correct Stage</span> or <span class="font-semibold text-slate-700">Edit Entry</span> to set one.
                        </div>
                    @endif

                    {{-- 1-Tap Field Stage Correction Form (ML-ready feedback loop) --}}
                    <form x-show="showCorrection" x-cloak method="POST" action="{{ route('entries.correct-stage', $client) }}"
                          class="rounded-xl bg-brand-50/60 border border-brand-200 p-4 space-y-3">
                        @csrf
                        <div class="text-xs font-bold text-brand-900">Record Actual Stage Observed in Field</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">Actual Stage</label>
                                <select name="actual_stage" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    @foreach ($stages as $stage)
                                        <option value="{{ $stage->stage_key }}" @selected($client->current_stage === $stage->stage_key)>
                                            {{ $stage->sequence }}. {{ $stage->label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">Checkpoint %</label>
                                <select name="actual_completion" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    @foreach ([0, 25, 50, 75, 100] as $pct)
                                        <option value="{{ $pct }}" @selected((int) ($client->current_stage_completion ?? 0) === $pct)>{{ $pct }}%</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Field Observation Note <span class="text-slate-400">(optional)</span></label>
                            <input type="text" name="notes" placeholder="e.g. Drove past today — crew just started hanging drywall"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                                Save Stage Correction &amp; Re-Sync CPE
                            </button>
                        </div>
                    </form>

                    {{-- Recorded CPE Factors --}}
                    @if ($factorLabels !== [])
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 pt-1">
                            @foreach ($factorLabels as $label => $value)
                                <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-3 py-2">
                                    <div class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">{{ $label }}</div>
                                    <div class="text-xs font-semibold text-slate-800 mt-0.5">{{ $value }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Collapsible Projected Timeline --}}
                    @if ($timelineStages !== [])
                        <div class="pt-2 border-t border-slate-200">
                            <button type="button" @click="showTimeline = !showTimeline"
                                    class="text-xs font-semibold text-brand-600 hover:text-brand-700 cursor-pointer">
                                <span x-text="showTimeline ? 'Hide Projected 14-Stage Timeline ▲' : 'Show Projected 14-Stage Timeline ▼'"></span>
                            </button>
                            <div x-show="showTimeline" x-cloak class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach ($timelineStages as $tStage)
                                    @php
                                        $startCp = $tStage['checkpoints'][0] ?? null;
                                        $endCp = $tStage['checkpoints'][4] ?? null;
                                        $isCurrent = $tStage['stage_key'] === $client->current_stage;
                                    @endphp
                                    <div class="rounded-lg border px-3 py-2 text-xs flex items-center justify-between gap-2 {{ $isCurrent ? 'bg-brand-50 border-brand-400 text-brand-900 font-semibold' : 'bg-slate-50 border-slate-200 text-slate-700' }}">
                                        <span>{{ $tStage['sequence'] }}. {{ $tStage['stage_label'] }}</span>
                                        <span class="text-[11px] font-mono text-slate-500">
                                            {{ $startCp['projected_date'] ?? '' }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- 2. Shared Notes Timeline (Available Everywhere) --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Shared Notes ({{ $client->notes->count() }})</h3>
                            <p class="text-xs text-slate-500">These notes stay with the client across every section.</p>
                        </div>
                    </div>

                    {{-- Inline Add Rich-Text Note --}}
                    <form method="POST" action="{{ route('entries.notes.store', $client) }}" x-data="richNoteBox()" class="rounded-xl border border-slate-200 overflow-hidden">
                        @csrf
                        <input type="hidden" name="context" value="general">
                        <div class="flex flex-wrap items-center gap-1 bg-slate-50 border-b border-slate-200 px-3 py-1.5">
                            <button type="button" @mousedown.prevent="format('bold')" title="Bold" class="w-7 h-7 rounded hover:bg-white text-xs font-bold text-slate-700 cursor-pointer">B</button>
                            <button type="button" @mousedown.prevent="format('italic')" title="Italic" class="w-7 h-7 rounded hover:bg-white text-xs italic font-serif text-slate-700 cursor-pointer">I</button>
                            <button type="button" @mousedown.prevent="format('underline')" title="Underline" class="w-7 h-7 rounded hover:bg-white text-xs underline text-slate-700 cursor-pointer">U</button>
                            <button type="button" @mousedown.prevent="format('strikeThrough')" title="Strikethrough" class="w-7 h-7 rounded hover:bg-white text-xs line-through text-slate-700 cursor-pointer">S</button>
                            <span class="w-px h-4 bg-slate-300 mx-1"></span>
                            <button type="button" @mousedown.prevent="format('insertUnorderedList')" class="px-2 h-7 rounded hover:bg-white text-xs text-slate-700 cursor-pointer">&bull; List</button>
                            <button type="button" @mousedown.prevent="format('insertOrderedList')" class="px-2 h-7 rounded hover:bg-white text-xs text-slate-700 cursor-pointer">1. List</button>
                        </div>
                        <div contenteditable="true"
                             x-ref="editor"
                             data-placeholder="Add a shared note..."
                             @input="sync()"
                             @blur="sync()"
                             @paste="pastePlain($event)"
                             class="rich-note-editor min-h-[84px] px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none"></div>
                        <input type="hidden" name="body" :value="body">
                        <div class="bg-slate-50 border-t border-slate-200 px-3 py-2 flex justify-end">
                            <button type="submit" class="rounded-lg bg-brand-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer">
                                + Add Shared Note
                            </button>
                        </div>
                    </form>

                    @if ($client->notes->isEmpty())
                        <p class="text-xs text-slate-400 italic">No notes yet.</p>
                    @else
                        <div class="space-y-2.5">
                            @foreach ($client->notes as $note)
                                <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5">
                                    <div class="rich-note-content text-sm text-slate-800">{!! $note->safe_html !!}</div>
                                    <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                                        <span>
                                            <span class="font-semibold uppercase text-slate-500">{{ $note->context }}</span>
                                            &middot; {{ $note->created_at->format('M j, Y g:i A') }}
                                        </span>
                                        <form method="POST" action="{{ route('entries.notes.destroy', [$client, $note]) }}"
                                              onsubmit="return confirm('Delete this note?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-500 hover:text-rose-700 font-medium cursor-pointer">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- 3. Site Photos & Files --}}
                @if ($client->files->isNotEmpty())
                    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-3">
                        <h3 class="text-base font-bold text-slate-900">Photos &amp; Files ({{ $client->files->count() }})</h3>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            @foreach ($client->files as $file)
                                @php $isImage = str_starts_with((string) $file->mime_type, 'image/'); @endphp
                                <a href="{{ $file->url }}" target="_blank" rel="noopener noreferrer"
                                   class="group rounded-xl border border-slate-200 overflow-hidden bg-slate-50 hover:border-brand-400 transition block">
                                    @if ($isImage)
                                        <img src="{{ $file->url }}" alt="{{ $file->original_name }}" class="h-32 w-full object-cover group-hover:scale-[1.02] transition">
                                    @else
                                        <div class="h-32 flex items-center justify-center text-xs font-bold text-slate-500 bg-slate-100">FILE / PDF</div>
                                    @endif
                                    <div class="p-2 text-xs">
                                        <div class="truncate font-medium text-slate-800">{{ $file->original_name }}</div>
                                        <div class="text-[10px] text-slate-400">{{ ucfirst($file->category) }}</div>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- RIGHT COLUMN (1/3) --}}
            <div class="space-y-6">
                {{-- People / Contacts Card --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-3.5">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900">People ({{ $client->contacts->count() }})</h3>
                        <a href="{{ route('entries.edit', $client) }}" class="text-xs font-semibold text-brand-600 hover:underline">+ Manage</a>
                    </div>

                    @if ($client->contacts->isEmpty())
                        <p class="text-xs text-slate-400 italic">No contacts added yet.</p>
                    @else
                        <div class="space-y-2.5">
                            @foreach ($client->contacts as $contact)
                                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center rounded-md bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-700">
                                            {{ $contact->display_role }}
                                        </span>
                                        @if ($contact->is_primary)
                                            <span class="text-[10px] font-bold text-amber-600">★ Primary</span>
                                        @endif
                                    </div>

                                    @if ($contact->name)
                                        <div class="text-sm font-bold text-slate-900">{{ $contact->name }}</div>
                                    @endif

                                    @if ($contact->phone)
                                        <div class="text-xs">
                                            <a href="tel:{{ preg_replace('/\D+/', '', $contact->phone) }}" class="font-semibold text-slate-700 hover:text-brand-600">
                                                {{ $contact->phone }}
                                            </a>
                                        </div>
                                    @endif

                                    @if ($contact->email)
                                        <div class="text-xs truncate">
                                            <a href="mailto:{{ $contact->email }}" class="text-brand-600 hover:underline">
                                                {{ $contact->email }}
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Activity History (Calls / Transfers / Stage Observations) --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-3" x-data="{ tab: 'calls' }">
                    <h3 class="text-base font-bold text-slate-900">Activity History</h3>

                    <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                        <button type="button" @click="tab = 'calls'" class="rounded-lg py-1.5 transition cursor-pointer"
                                :class="tab === 'calls' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'">
                            Calls ({{ $client->calls->count() }})
                        </button>
                        <button type="button" @click="tab = 'transfers'" class="rounded-lg py-1.5 transition cursor-pointer"
                                :class="tab === 'transfers' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'">
                            Moves ({{ $client->transfers->count() }})
                        </button>
                        <button type="button" @click="tab = 'observations'" class="rounded-lg py-1.5 transition cursor-pointer"
                                :class="tab === 'observations' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'">
                            Stages ({{ $client->observations->count() }})
                        </button>
                    </div>

                    {{-- Calls Tab --}}
                    <div x-show="tab === 'calls'" class="space-y-2">
                        @forelse ($client->calls as $call)
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold {{ $call->answered ? 'text-emerald-700' : 'text-rose-600' }}">
                                        {{ $call->answered ? 'Answered' : 'Missed' }}
                                    </span>
                                    <span class="text-[10px] text-slate-400">{{ $call->called_at->format('M j, g:i A') }}</span>
                                </div>
                                @if ($call->outcome)
                                    <div class="font-medium text-slate-800">{{ $call->outcome }}</div>
                                @endif
                                @if ($call->notes)
                                    <div class="text-slate-600">{{ $call->notes }}</div>
                                @endif
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic py-2">No calls logged yet.</p>
                        @endforelse
                    </div>

                    {{-- Transfers Tab --}}
                    <div x-show="tab === 'transfers'" x-cloak class="space-y-2">
                        @forelse ($client->transfers as $transfer)
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs space-y-0.5">
                                <div class="font-semibold text-slate-800">
                                    {{ $buckets[$transfer->from_bucket] ?? $transfer->from_bucket }} &rarr; {{ $buckets[$transfer->to_bucket] ?? $transfer->to_bucket }}
                                </div>
                                @if ($transfer->reason)
                                    <div class="text-slate-600">{{ $transfer->reason }}</div>
                                @endif
                                <div class="text-[10px] text-slate-400">{{ $transfer->transferred_at->format('M j, Y g:i A') }}</div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic py-2">No section moves yet.</p>
                        @endforelse
                    </div>

                    {{-- Stage Observations / Corrections Tab --}}
                    <div x-show="tab === 'observations'" x-cloak class="space-y-2">
                        @forelse ($client->observations as $obs)
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs space-y-0.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-slate-800">
                                        {{ $stageMap->get($obs->observed_stage)?->label ?? $obs->observed_stage }}
                                        @if ($obs->observed_stage_completion !== null)
                                            ({{ $obs->observed_stage_completion }}%)
                                        @endif
                                    </span>
                                    <span class="text-[10px] uppercase font-semibold text-brand-600">{{ str_replace('_', ' ', $obs->source) }}</span>
                                </div>
                                @if ($obs->predicted_stage)
                                    <div class="text-[11px] text-amber-700">
                                        Was predicted: {{ $stageMap->get($obs->predicted_stage)?->label ?? $obs->predicted_stage }}
                                    </div>
                                @endif
                                @if ($obs->notes)
                                    <div class="text-slate-600">{{ $obs->notes }}</div>
                                @endif
                                <div class="text-[10px] text-slate-400">{{ $obs->observed_at->format('M j, Y g:i A') }}</div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic py-2">No stage observations yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
