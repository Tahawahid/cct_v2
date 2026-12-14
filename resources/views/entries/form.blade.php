@extends('layouts.app')

@section('title', $isEdit ? "Edit {$client->display_name} — Entry" : 'New Entry — Construction Client Tracker')
@section('heading', $isEdit ? 'Edit Entry' : 'New Route Entry')

@section('header-actions')
    <a href="{{ route('entries.imports.index') }}"
       class="inline-flex items-center gap-1.5 rounded-lg border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs sm:text-sm font-semibold text-brand-700 hover:bg-brand-100 transition">
        <span>CSV Import</span>
        @if (($totalPendingImports ?? 0) > 0)
            <span class="rounded-full bg-brand-600 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $totalPendingImports }}</span>
        @endif
    </a>
    <a href="{{ route('entries.index') }}"
       class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs sm:text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
        </svg>
        <span>All Entries</span>
    </a>
@endsection

@php
    $hasAnyFactor = filled(old('work_activity_level', $client->work_activity_level))
        || filled(old('materials_status', $client->materials_status))
        || filled(old('builder_type', $client->builder_type))
        || ! empty(old('visible_bottlenecks', $client->visible_bottlenecks ?? []))
        || filled(old('stories', $client->stories))
        || filled(old('square_footage', $client->square_footage))
        || filled(old('lot_type', $client->lot_type))
        || filled(old('neighborhood_type', $client->neighborhood_type))
        || filled(old('architectural_complexity', $client->architectural_complexity));

    $wizardConfig = [
        'clientId' => $client->id,
        'urls' => [
            'cpePreview' => route('entries.cpe-preview'),
            'checkAddress' => route('entries.check-address'),
        ],
        'checkpoints' => $checkpoints,
        'cpeSyncBuckets' => $cpeSyncBuckets,
        'initial' => [
            'name' => old('name', $client->name),
            'site_address' => old('site_address', $client->site_address),
            'building_type' => old('building_type', $client->building_type),
            'number_of_units' => old('number_of_units', $client->number_of_units ?? 1),
            'contacts' => $initialContacts,
            'notes' => $initialNotes,
            'current_stage' => old('current_stage', $client->current_stage),
            'current_stage_completion' => old('current_stage_completion', $client->current_stage_completion),
            'work_activity_level' => old('work_activity_level', $client->work_activity_level),
            'materials_status' => old('materials_status', $client->materials_status),
            'builder_type' => old('builder_type', $client->builder_type),
            'visible_bottlenecks' => old('visible_bottlenecks', $client->visible_bottlenecks ?? []),
            'stories' => old('stories', $client->stories),
            'square_footage' => old('square_footage', $client->square_footage),
            'lot_type' => old('lot_type', $client->lot_type),
            'neighborhood_type' => old('neighborhood_type', $client->neighborhood_type),
            'architectural_complexity' => old('architectural_complexity', $client->architectural_complexity),
            'has_any_factor' => $hasAnyFactor,
            'bucket' => old('bucket', $client->bucket ?? 'entries'),
            'wait_months' => old('wait_months', $prefillWaitMonths ?? 3),
            'due_date' => old('due_date', $client->due_date?->toDateString()),
            'due_stage_trigger' => old('due_stage_trigger', $client->due_stage_trigger),
        ],
    ];
@endphp

@section('content')
    <div x-data="entryWizard(@js($wizardConfig))" class="max-w-4xl mx-auto pb-24">
        {{-- Active CSV Queue Banner when pre-filled from an uploaded spreadsheet --}}
        @if (! $isEdit && isset($importRow) && $importRow)
            <div class="mb-5 rounded-2xl bg-indigo-950 text-white p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-indigo-300">
                        CSV Pre-Filled Entry &middot; {{ $totalPendingImports }} Pending Across All Uploads
                    </div>
                    <div class="text-sm font-bold truncate mt-0.5">
                        {{ $importRow->import?->original_filename }} &mdash; Row #{{ $importRow->row_number }}
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <form method="POST" action="{{ route('entries.imports.rows.skip', $importRow) }}">
                        @csrf
                        <input type="hidden" name="next" value="1">
                        <button type="submit" class="rounded-lg bg-indigo-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                            Skip &amp; Next &rarr;
                        </button>
                    </form>
                    <a href="{{ route('entries.imports.index') }}" class="rounded-lg border border-indigo-700 px-3 py-1.5 text-xs font-semibold text-indigo-200 hover:bg-indigo-900">
                        Queue
                    </a>
                </div>
            </div>
        @endif

        {{-- Validation errors if any format rule fails --}}
        @if ($errors->any())
            <div class="mb-5 rounded-xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-800">
                <div class="font-semibold mb-1">Please check the entered format:</div>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Optional banner & clickable 4-step progress bar --}}
        <div class="mb-6 rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <div class="text-xs font-medium text-slate-500">
                    All fields are <span class="font-semibold text-slate-700">optional</span> — jump to any step or save anytime.
                </div>
                <div class="text-xs font-semibold text-brand-600" x-text="`Step ${step} of ${totalSteps}`"></div>
            </div>

            <div class="grid grid-cols-4 gap-2">
                <template x-for="item in steps" :key="item.id">
                    <button type="button"
                            @click="goToStep(item.id)"
                            class="group flex flex-col sm:flex-row items-center gap-1.5 sm:gap-2.5 rounded-xl px-2.5 py-2 text-left border transition cursor-pointer"
                            :class="step === item.id
                                ? 'bg-brand-50 border-brand-500 text-brand-900 shadow-2xs'
                                : (step > item.id
                                    ? 'bg-slate-50 border-slate-200 text-slate-700 hover:border-slate-300'
                                    : 'bg-white border-slate-200 text-slate-500 hover:border-slate-300')">
                        <span class="w-6 h-6 rounded-full text-xs font-bold flex items-center justify-center shrink-0 transition"
                              :class="step === item.id
                                  ? 'bg-brand-600 text-white'
                                  : (step > item.id ? 'bg-emerald-500 text-white' : 'bg-slate-200 text-slate-600')"
                              x-text="item.id"></span>
                        <span class="text-[11px] sm:text-xs font-semibold truncate">
                            <span class="hidden sm:inline" x-text="item.title"></span>
                            <span class="sm:hidden" x-text="item.short"></span>
                        </span>
                    </button>
                </template>
            </div>
        </div>

        <form method="POST"
              action="{{ $isEdit ? route('entries.update', $client) : route('entries.store') }}"
              enctype="multipart/form-data"
              id="entryForm">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif
            @if (! $isEdit && isset($importRow) && $importRow)
                <input type="hidden" name="import_row_id" value="{{ $importRow->id }}">
            @endif
            <input type="hidden" name="after_save" id="afterSaveInput" value="{{ (! $isEdit && isset($importRow) && $importRow) ? 'next_import' : 'list' }}">

            {{-- ===================== STEP 1: CLIENT / PROJECT & SITE ===================== --}}
            <section x-show="step === 1" x-cloak class="space-y-5">
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">1. Client / Project & Site</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Start with the client or project name—this is the primary label used everywhere in the app.</p>
                    </div>

                    {{-- Primary Headline Field: Client / Project Name --}}
                    <div>
                        <label for="name" class="flex items-center justify-between text-sm font-semibold text-slate-800 mb-1.5">
                            <span>Client / Project Name</span>
                            <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-brand-50 text-brand-700">Primary Identifier</span>
                        </label>
                        <input type="text"
                               id="name"
                               name="name"
                               x-model="name"
                               autofocus
                               placeholder="e.g. Oakridge Custom Home, John Smith, Marathon Homes #4..."
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base font-medium text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                    </div>

                    {{-- Site Address with non-blocking duplicate hint --}}
                    <div>
                        <label for="site_address" class="block text-sm font-medium text-slate-700 mb-1.5">
                            Site Address <span class="text-xs font-normal text-slate-400">(optional)</span>
                        </label>
                        <input type="text"
                               id="site_address"
                               name="site_address"
                               x-model="siteAddress"
                               @input="onAddressInput()"
                               placeholder="e.g. 16594 22 Ave, Surrey, BC"
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">

                        {{-- Duplicate / Trash Warning (Non-blocking) --}}
                        <div x-show="addressMatch" x-cloak class="mt-2 rounded-xl border p-3 text-xs flex flex-wrap items-center justify-between gap-2"
                             :class="addressMatch?.trashed ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-amber-50 border-amber-200 text-amber-800'">
                            <div>
                                <span class="font-semibold" x-text="addressMatch?.trashed ? 'Address found in Trash:' : 'Possible duplicate address:'"></span>
                                <span x-text="`${addressMatch?.display_name} (${addressMatch?.bucket_label})`"></span>
                            </div>
                            <template x-if="addressMatch?.edit_url">
                                <a :href="addressMatch.edit_url" class="font-semibold underline hover:no-underline">Open existing &rarr;</a>
                            </template>
                        </div>
                    </div>

                    {{-- Building Type + Units --}}
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-1">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700 mb-2">
                                Building Type <span class="text-xs font-normal text-slate-400">(optional)</span>
                            </label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                @foreach ($buildingTypes as $key => $label)
                                    <label class="cursor-pointer">
                                        <input type="radio"
                                               name="building_type"
                                               value="{{ $key }}"
                                               x-model="buildingType"
                                               class="sr-only peer">
                                        <div class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs font-medium text-slate-700 text-center transition peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-800 hover:border-slate-300">
                                            {{ $label }}
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                            <button type="button"
                                    x-show="buildingType !== ''"
                                    x-cloak
                                    @click="buildingType = ''"
                                    class="mt-1.5 text-[11px] text-slate-500 hover:text-slate-700 underline">
                                Clear building type
                            </button>
                        </div>

                        <div>
                            <label for="number_of_units" class="block text-sm font-medium text-slate-700 mb-2">
                                Number of Units
                            </label>
                            <input type="number"
                                   id="number_of_units"
                                   name="number_of_units"
                                   x-model.number="numberOfUnits"
                                   @input="scheduleCpePreview()"
                                   min="1"
                                   max="500"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                            <p class="mt-1 text-[11px] text-slate-400">Extra units adjust CPE duration automatically.</p>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ===================== STEP 2: PEOPLE / CONTACTS ===================== --}}
            <section x-show="step === 2" x-cloak class="space-y-4">
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">2. People & Contacts</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Add the main builder/contact first, then click <span class="font-semibold text-slate-700">+ Add Person</span> to attach developers, contractors, owners, or designers.</p>
                        </div>
                        <button type="button"
                                @click="addPerson()"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-brand-700 shadow-xs transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Add Person</span>
                        </button>
                    </div>

                    <div class="space-y-4">
                        <template x-for="(person, index) in contacts" :key="index">
                            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-slate-900 text-white text-xs font-bold" x-text="index + 1"></span>
                                        <span class="text-xs font-semibold text-slate-700" x-text="person.is_primary ? 'Primary Contact' : `Additional Person #${index + 1}`"></span>
                                    </div>

                                    <div class="flex items-center gap-3">
                                        <button type="button"
                                                @click="setPrimary(index)"
                                                class="text-xs font-medium transition cursor-pointer"
                                                :class="person.is_primary ? 'text-brand-600 font-semibold' : 'text-slate-500 hover:text-slate-700'">
                                            <span x-text="person.is_primary ? '★ Primary' : '☆ Make Primary'"></span>
                                        </button>

                                        <button type="button"
                                                @click="removePerson(index)"
                                                class="text-xs font-medium text-rose-600 hover:text-rose-700 cursor-pointer"
                                                x-text="contacts.length > 1 ? 'Remove' : 'Clear'"></button>
                                    </div>
                                </div>

                                <input type="hidden" :name="`contacts[${index}][is_primary]`" :value="person.is_primary ? 1 : 0">

                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                    {{-- Person Role / Label --}}
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 mb-1">Role / Label</label>
                                        <select :name="`contacts[${index}][role]`"
                                                x-model="person.role"
                                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                            @foreach ($contactRoles as $roleKey => $roleLabel)
                                                <option value="{{ $roleKey }}">{{ $roleLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    {{-- Custom Label when "Other" is chosen --}}
                                    <div x-show="person.role === 'other'" x-cloak>
                                        <label class="block text-xs font-semibold text-brand-700 mb-1">Custom Role Label</label>
                                        <input type="text"
                                               :name="`contacts[${index}][role_label]`"
                                               x-model="person.role_label"
                                               placeholder="e.g. Architect, Site Manager, Realtor"
                                               class="w-full rounded-lg border border-brand-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                    </div>

                                    {{-- Name --}}
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 mb-1">Full Name</label>
                                        <input type="text"
                                               :name="`contacts[${index}][name]`"
                                               x-model="person.name"
                                               placeholder="e.g. Gurjot Gill"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                    </div>

                                    {{-- Phone --}}
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 mb-1">Phone Number</label>
                                        <input type="tel"
                                               :name="`contacts[${index}][phone]`"
                                               x-model="person.phone"
                                               placeholder="(604) 555-0199"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                    </div>

                                    {{-- Email --}}
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 mb-1">Email</label>
                                        <input type="email"
                                               :name="`contacts[${index}][email]`"
                                               x-model="person.email"
                                               placeholder="name@company.ca"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <button type="button"
                            @click="addPerson()"
                            class="w-full rounded-xl border-2 border-dashed border-slate-300 py-3 text-xs font-semibold text-slate-600 hover:border-brand-400 hover:text-brand-700 hover:bg-brand-50/40 transition cursor-pointer">
                        + Add Another Person (Developer, Contractor, Owner, Designer...)
                    </button>
                </div>
            </section>

            {{-- ===================== STEP 3: CONSTRUCTION & CPE SNAPSHOT ===================== --}}
            <section x-show="step === 3" x-cloak class="space-y-4">
                {{-- Live CPE Preview Card --}}
                <div class="rounded-2xl bg-slate-900 text-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full" :class="cpePreview ? 'bg-emerald-400' : 'bg-slate-500'"></span>
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-300">Live Construction Prediction Preview</span>
                        </div>
                        <span x-show="loadingPreview" x-cloak class="text-xs text-slate-400">Calculating...</span>
                    </div>

                    <template x-if="cpePreview">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div class="rounded-xl bg-slate-800/80 p-3">
                                <div class="text-[11px] text-slate-400">Overall Progress</div>
                                <div class="mt-0.5 text-lg font-bold text-white" x-text="`${cpePreview.current_overall_percent}%`"></div>
                            </div>
                            <div class="rounded-xl bg-slate-800/80 p-3">
                                <div class="text-[11px] text-slate-400">Speed Multiplier</div>
                                <div class="mt-0.5 text-lg font-bold text-sky-300" x-text="`${cpePreview.total_multiplier}x`"></div>
                            </div>
                            <div class="rounded-xl bg-slate-800/80 p-3">
                                <div class="text-[11px] text-slate-400">Days to Flooring</div>
                                <div class="mt-0.5 text-lg font-bold text-amber-300" x-text="`${cpePreview.projected_days} days`"></div>
                            </div>
                            <div class="rounded-xl bg-slate-800/80 p-3">
                                <div class="text-[11px] text-slate-400">Projected Flooring</div>
                                <div class="mt-0.5 text-base font-bold text-emerald-300" x-text="cpePreview.projected_flooring_date"></div>
                            </div>
                        </div>
                    </template>

                    <template x-if="!cpePreview">
                        <p class="text-xs text-slate-400">
                            Select a <span class="text-white font-medium">Current Construction Stage</span> below to preview projected flooring readiness in real time (optional).
                        </p>
                    </template>
                </div>

                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">3. Construction Stage & Project Factors</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Everything here is optional. If left blank, you can always fill it in later during a site visit or call.</p>
                    </div>

                    {{-- Current Stage & Checkpoint % --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="current_stage" class="block text-sm font-medium text-slate-700 mb-1.5">Current Construction Stage</label>
                            <select id="current_stage"
                                    name="current_stage"
                                    x-model="currentStage"
                                    @change="scheduleCpePreview()"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                <option value="">— Not observed / Skip —</option>
                                @foreach ($stages as $stage)
                                    <option value="{{ $stage->stage_key }}">
                                        {{ $stage->sequence }}. {{ $stage->label }} ({{ (int) round($stage->start_percent * 100) }}%–{{ (int) round($stage->end_percent * 100) }}%)
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700 mb-1.5">Stage Completion Checkpoint</label>
                            <div class="grid grid-cols-5 gap-1.5">
                                @foreach ([0, 25, 50, 75, 100] as $pct)
                                    <button type="button"
                                            @click="currentStageCompletion = (currentStageCompletion === {{ $pct }} ? '' : {{ $pct }}); scheduleCpePreview();"
                                            class="rounded-xl border py-2 text-xs font-semibold transition cursor-pointer"
                                            :class="currentStageCompletion === {{ $pct }}
                                                ? 'bg-brand-600 border-brand-600 text-white'
                                                : 'bg-white border-slate-200 text-slate-700 hover:border-slate-300'">
                                        {{ $pct }}%
                                    </button>
                                @endforeach
                            </div>
                            <input type="hidden" name="current_stage_completion" :value="currentStageCompletion">
                            <p class="mt-1.5 text-xs text-slate-500"
                               x-show="currentStage && currentStageCompletion !== ''"
                               x-cloak
                               x-text="checkpointDescription(currentStageCompletion)"></p>
                        </div>
                    </div>

                    {{-- Toggleable CPE Multiplier Factors --}}
                    <div class="border-t border-slate-200 pt-4">
                        <button type="button"
                                @click="showAllFactors = !showAllFactors"
                                class="flex items-center justify-between w-full text-left cursor-pointer">
                            <div>
                                <div class="text-sm font-semibold text-slate-800">Detailed CPE Multipliers (9 Optional Factors)</div>
                                <div class="text-xs text-slate-500">Work activity, materials, builder type, bottlenecks, stories, sq ft, lot, neighborhood & architecture</div>
                            </div>
                            <span class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">
                                <span x-text="showAllFactors ? 'Hide Factors' : 'Show Factors'"></span>
                            </span>
                        </button>

                        <div x-show="showAllFactors" x-cloak class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            @foreach ($multiplierCategories as $category)
                                @if ($category->input_field === 'visible_bottlenecks')
                                    <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50/60 p-3.5">
                                        <div class="text-xs font-semibold text-slate-700 mb-2">{{ $category->label }} <span class="font-normal text-slate-400">(multi-select)</span></div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            @foreach ($category->options as $option)
                                                <label class="flex items-center gap-2 rounded-lg bg-white border border-slate-200 px-3 py-2 text-xs text-slate-700 cursor-pointer hover:border-slate-300">
                                                    <input type="checkbox"
                                                           name="visible_bottlenecks[]"
                                                           value="{{ $option->option_key }}"
                                                           x-model="cpeFactors.visible_bottlenecks"
                                                           @change="scheduleCpePreview()"
                                                           class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                                    <span class="flex-1">{{ $option->label }}</span>
                                                    <span class="text-[11px] font-mono text-slate-400">{{ number_format((float) $option->multiplier, 2) }}x</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <div>
                                        <label for="cpe_{{ $category->input_field }}" class="block text-xs font-semibold text-slate-700 mb-1">
                                            {{ $category->label }}
                                        </label>
                                        <select id="cpe_{{ $category->input_field }}"
                                                name="{{ $category->input_field }}"
                                                x-model="cpeFactors.{{ $category->input_field }}"
                                                @change="scheduleCpePreview()"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                            <option value="">— Default (1.0x) —</option>
                                            @foreach ($category->options as $option)
                                                <option value="{{ $option->option_key }}">
                                                    {{ $option->label }} ({{ number_format((float) $option->multiplier, 2) }}x)
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>

            {{-- ===================== STEP 4: NOTES, PHOTOS & ROUTING ===================== --}}
            <section x-show="step === 4" x-cloak class="space-y-5">
                {{-- Shared Notes & Photos --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">4. Shared Notes, Photos & Destination</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Add one or multiple formatted notes—they travel permanently with the client across every module.</p>
                        </div>
                        <button type="button"
                                @click="addNote()"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-brand-700 shadow-xs transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Add Note</span>
                        </button>
                    </div>

                    {{-- Repeatable Rich-Text Shared Notes --}}
                    <div class="space-y-4">
                        <template x-for="(noteItem, nIndex) in notes" :key="noteItem.uid">
                            <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                                {{-- Toolbar --}}
                                <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border-b border-slate-200 px-3 py-2">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <span class="text-[11px] font-semibold text-slate-500 mr-1.5" x-text="`Note #${nIndex + 1}`"></span>
                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'bold')" title="Bold"
                                                class="w-7 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-xs font-bold text-slate-700 cursor-pointer">B</button>
                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'italic')" title="Italic"
                                                class="w-7 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-xs italic font-serif text-slate-700 cursor-pointer">I</button>
                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'underline')" title="Underline"
                                                class="w-7 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-xs underline text-slate-700 cursor-pointer">U</button>
                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'strikeThrough')" title="Strikethrough"
                                                class="w-7 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-xs line-through text-slate-700 cursor-pointer">S</button>

                                        <span class="w-px h-4 bg-slate-300 mx-1"></span>

                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'insertUnorderedList')" title="Bullet List"
                                                class="px-2 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-xs font-medium text-slate-700 cursor-pointer">&bull; List</button>
                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'insertOrderedList')" title="Numbered List"
                                                class="px-2 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-xs font-medium text-slate-700 cursor-pointer">1. List</button>
                                        <button type="button" @mousedown.prevent="formatNote(noteItem.uid, 'removeFormat')" title="Clear Formatting"
                                                class="px-2 h-7 rounded-md border border-transparent hover:border-slate-300 hover:bg-white text-[11px] font-medium text-slate-500 cursor-pointer">Clear fmt</button>
                                    </div>

                                    <button type="button"
                                            @click="removeNote(nIndex)"
                                            class="text-xs font-medium text-rose-600 hover:text-rose-700 cursor-pointer"
                                            x-text="notes.length > 1 ? 'Remove' : 'Clear'"></button>
                                </div>

                                {{-- Editable Rich-Text Surface --}}
                                <div contenteditable="true"
                                     :data-note-editor="noteItem.uid"
                                     data-placeholder="Write a note... select text to apply Bold, Italic, Underline, or Lists."
                                     x-init="$el.innerHTML = noteItem.body"
                                     @input="syncNote(nIndex, $el)"
                                     @blur="syncNote(nIndex, $el)"
                                     @paste="pastePlainText($event, nIndex)"
                                     class="rich-note-editor min-h-[100px] px-4 py-3 text-sm text-slate-900 focus:outline-none"></div>

                                <input type="hidden" :name="`notes[${nIndex}]`" :value="noteItem.body">
                            </div>
                        </template>

                        <button type="button"
                                @click="addNote()"
                                class="w-full rounded-xl border-2 border-dashed border-slate-300 py-2.5 text-xs font-semibold text-slate-600 hover:border-brand-400 hover:text-brand-700 hover:bg-brand-50/40 transition cursor-pointer">
                            + Add Another Note
                        </button>
                    </div>

                    @if ($isEdit && $client->notes->isNotEmpty())
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 space-y-2">
                            <div class="text-xs font-semibold text-slate-600">Existing Shared Notes ({{ $client->notes->count() }})</div>
                            @foreach ($client->notes->take(10) as $existingNote)
                                <div class="rounded-lg bg-white border border-slate-200 px-3 py-2 text-xs text-slate-700">
                                    <div class="rich-note-content">{!! $existingNote->safe_html !!}</div>
                                    <div class="mt-1 text-[10px] text-slate-400">{{ ucfirst($existingNote->context) }} &middot; {{ $existingNote->created_at->diffForHumans() }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Site Photos --}}
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Site Photos / Files <span class="text-xs font-normal text-slate-400">(optional, JPG/PNG/WEBP/PDF up to 10MB each)</span></label>
                        <label class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/70 px-4 py-5 text-center cursor-pointer hover:border-brand-400 hover:bg-brand-50/30 transition">
                            <svg class="w-7 h-7 text-slate-400 mb-1.5" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                            </svg>
                            <span class="text-xs font-semibold text-slate-700">Tap to choose photos or take a picture</span>
                            <input type="file" name="photos[]" multiple accept="image/*,.pdf" @change="handlePhotoSelect($event)" class="sr-only">
                        </label>

                        <div x-show="selectedPhotos.length > 0" x-cloak class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <template x-for="(file, idx) in selectedPhotos" :key="idx">
                                <div class="rounded-lg border border-slate-200 bg-white p-2 text-xs">
                                    <template x-if="file.isImage && file.previewUrl">
                                        <img :src="file.previewUrl" :alt="file.name" class="h-20 w-full object-cover rounded mb-1.5">
                                    </template>
                                    <div class="truncate font-medium text-slate-700" x-text="file.name"></div>
                                    <div class="text-[10px] text-slate-400" x-text="file.size"></div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Destination Routing & Follow-up --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Route Entry To Section</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Sections tagged <span class="font-semibold text-emerald-700">CPE Sync</span> dynamically advance construction stage over time.</p>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        @foreach ($buckets as $bucketKey => $bucketLabel)
                            @continue($bucketKey === 'completed')
                            <label class="cursor-pointer">
                                <input type="radio" name="bucket" value="{{ $bucketKey }}" x-model="bucket" class="sr-only peer">
                                <div class="h-full rounded-xl border border-slate-200 p-3 transition peer-checked:border-brand-600 peer-checked:bg-brand-50 hover:border-slate-300 flex flex-col justify-between gap-2">
                                    <div class="text-xs font-bold text-slate-800">{{ $bucketLabel }}</div>
                                    <div>
                                        @if (in_array($bucketKey, $cpeSyncBuckets, true))
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">CPE Sync</span>
                                        @elseif ($bucketKey === 'wait_for_development')
                                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20">Month Timer</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">Static</span>
                                        @endif
                                    </div>
                                </div>
                            </label>
                        @endforeach
                    </div>

                    {{-- Wait for Development month picker --}}
                    <div x-show="bucket === 'wait_for_development'" x-cloak class="rounded-xl bg-amber-50 border border-amber-200 p-4">
                        <label class="block text-xs font-semibold text-amber-900 mb-2">Follow-up after how many months?</label>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach ([1, 2, 3, 6, 12] as $months)
                                <button type="button"
                                        @click="waitMonths = {{ $months }}"
                                        class="rounded-lg px-3 py-1.5 text-xs font-semibold border transition cursor-pointer"
                                        :class="waitMonths === {{ $months }} ? 'bg-amber-600 border-amber-600 text-white' : 'bg-white border-amber-300 text-amber-900 hover:bg-amber-100'">
                                    {{ $months }} {{ $months === 1 ? 'Month' : 'Months' }}
                                </button>
                            @endforeach
                            <input type="number" name="wait_months" x-model.number="waitMonths" min="1" max="60"
                                   class="w-20 rounded-lg border border-amber-300 bg-white px-2.5 py-1.5 text-xs text-slate-900">
                        </div>
                    </div>

                    {{-- Optional Follow-up Date OR Stage Trigger --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                        <div>
                            <label for="due_date" class="block text-xs font-semibold text-slate-700 mb-1">Due / Follow-Up Date <span class="font-normal text-slate-400">(optional)</span></label>
                            <input type="date"
                                   id="due_date"
                                   name="due_date"
                                   x-model="dueDate"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                        </div>

                        <div>
                            <label for="due_stage_trigger" class="block text-xs font-semibold text-slate-700 mb-1">Or Reappear at Construction Stage <span class="font-normal text-slate-400">(CPE trigger)</span></label>
                            <select id="due_stage_trigger"
                                    name="due_stage_trigger"
                                    x-model="dueStageTrigger"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none">
                                <option value="">— None —</option>
                                @foreach ($stages as $stage)
                                    <option value="{{ $stage->stage_key }}">When {{ $stage->label }} is reached</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ===================== STICKY BOTTOM ACTION BAR ===================== --}}
            <div class="fixed bottom-0 inset-x-0 lg:left-64 z-30 bg-white/95 backdrop-blur-md border-t border-slate-200 px-4 py-3">
                <div class="max-w-4xl mx-auto flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <button type="button"
                                x-show="step > 1"
                                @click="prevStep()"
                                class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                            &larr; Back
                        </button>
                        <button type="button"
                                x-show="step < totalSteps"
                                @click="nextStep()"
                                class="rounded-xl bg-slate-900 px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-slate-800 transition cursor-pointer">
                            Next &rarr;
                        </button>
                    </div>

                    <div class="flex items-center gap-2 ml-auto">
                        @if (! $isEdit && isset($importRow) && $importRow)
                            <button type="submit"
                                    onclick="document.getElementById('afterSaveInput').value='list'"
                                    class="hidden sm:inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                                Save &amp; Exit Queue
                            </button>
                            <button type="submit"
                                    onclick="document.getElementById('afterSaveInput').value='next_import'"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-5 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition cursor-pointer">
                                <span>Save &amp; Next Queued Row &rarr;</span>
                            </button>
                        @else
                            @unless ($isEdit)
                                <button type="submit"
                                        onclick="document.getElementById('afterSaveInput').value='new'"
                                        class="hidden sm:inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 px-3.5 py-2 text-xs sm:text-sm font-semibold text-brand-700 hover:bg-brand-100 transition cursor-pointer">
                                    Save &amp; Add Another
                                </button>
                            @endunless

                            <button type="submit"
                                    onclick="document.getElementById('afterSaveInput').value='list'"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-5 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>{{ $isEdit ? 'Save Changes' : 'Save Entry' }}</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
