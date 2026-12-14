@extends('layouts.app')

@section('title', 'Construction Prediction Engine — Settings & Calibration')
@section('heading', 'Construction Prediction Engine (CPE)')

@section('header-actions')
    <a href="{{ route('cpe.corrections.export') }}"
       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs sm:text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
        <span class="hidden sm:inline">Export ML CSV</span>
        <span class="sm:hidden">ML CSV</span>
    </a>
    <form method="POST" action="{{ route('cpe.sync-now') }}">
        @csrf
        <button type="submit"
                class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            <span>Run Sync Now</span>
        </button>
    </form>
@endsection

@section('content')
    <div class="space-y-6">
        @if ($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        {{-- ================= KPI STATS STRIP ================= --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                <div class="text-xs font-semibold text-slate-500">CPE-Synced Clients</div>
                <div class="mt-1 text-2xl font-extrabold text-emerald-600">{{ $stats['synced'] }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Current, Calling &amp; Visits</div>
            </div>
            <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                <div class="text-xs font-semibold text-slate-500">Awaiting Stage Input</div>
                <div class="mt-1 text-2xl font-extrabold text-amber-600">{{ $stats['incomplete'] }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Active leads without stage</div>
            </div>
            <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                <div class="text-xs font-semibold text-slate-500">Prediction Snapshots</div>
                <div class="mt-1 text-2xl font-extrabold text-brand-600">{{ $stats['runs'] }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Immutable run audit history</div>
            </div>
            <div class="rounded-2xl bg-slate-900 text-white p-4 shadow-xs">
                <div class="text-xs font-semibold text-slate-400">Field Corrections (ML Data)</div>
                <div class="mt-1 text-2xl font-extrabold text-sky-300">{{ $stats['corrections'] }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Predicted vs. actual overrides</div>
            </div>
        </div>

        {{-- ================= LIVE INTERACTIVE CPE SIMULATOR ================= --}}
        <div x-data="{
                open: false,
                loading: false,
                result: null,
                stage: 'framing',
                completion: 50,
                units: 1,
                factors: {
                    work_activity_level: 'medium',
                    materials_status: 'for_current_stage',
                    builder_type: 'established_builder',
                    stories: 'standard_2_story',
                    square_footage: '2000_2500',
                    lot_type: '',
                    neighborhood_type: '',
                    architectural_complexity: '',
                },
                async runSim() {
                    this.loading = true;
                    try {
                        const res = await window.axios.post('{{ route('entries.cpe-preview') }}', {
                            current_stage: this.stage,
                            current_stage_completion: this.completion,
                            number_of_units: this.units,
                            ...this.factors,
                        });
                        this.result = res.data.ready ? res.data : null;
                    } finally {
                        this.loading = false;
                    }
                }
             }"
             x-init="runSim()"
             class="rounded-2xl bg-slate-900 text-white p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-sky-300">Interactive CPE Simulator</div>
                    <p class="text-xs text-slate-400 mt-0.5">Test how current settings, stages, and multipliers project flooring readiness in real time.</p>
                </div>
                <button type="button" @click="open = !open"
                        class="rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-700 cursor-pointer">
                    <span x-text="open ? 'Hide Controls ▲' : 'Open Simulator Controls ▼'"></span>
                </button>
            </div>

            <template x-if="result">
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Overall %</div>
                        <div class="text-lg font-extrabold text-white" x-text="`${result.current_overall_percent}%`"></div>
                    </div>
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Speed Multiplier</div>
                        <div class="text-lg font-extrabold text-sky-300" x-text="`${result.total_multiplier}x`"></div>
                    </div>
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Full Build Days</div>
                        <div class="text-lg font-extrabold text-slate-200" x-text="`${result.total_scaled_days}d`"></div>
                    </div>
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Days to Flooring</div>
                        <div class="text-lg font-extrabold text-amber-300" x-text="`${result.projected_days}d`"></div>
                    </div>
                    <div class="col-span-2 sm:col-span-1 rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Projected Flooring</div>
                        <div class="text-base font-extrabold text-emerald-300" x-text="result.projected_flooring_date"></div>
                    </div>
                </div>
            </template>

            <div x-show="open" x-cloak class="pt-3 border-t border-slate-800 grid grid-cols-1 sm:grid-cols-3 gap-3 text-slate-900">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Stage</label>
                    <select x-model="stage" @change="runSim()" class="w-full rounded-xl bg-white px-3 py-2 text-xs font-medium">
                        @foreach ($stages->where('active', true) as $st)
                            <option value="{{ $st->stage_key }}">{{ $st->sequence }}. {{ $st->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Stage Checkpoint %</label>
                    <select x-model.number="completion" @change="runSim()" class="w-full rounded-xl bg-white px-3 py-2 text-xs font-medium">
                        @foreach ([0, 25, 50, 75, 100] as $cp)
                            <option value="{{ $cp }}">{{ $cp }}%</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Units</label>
                    <input type="number" x-model.number="units" @input="runSim()" min="1" max="100"
                           class="w-full rounded-xl bg-white px-3 py-2 text-xs font-medium">
                </div>

                @foreach ($categories as $cat)
                    @continue($cat->input_field === 'visible_bottlenecks')
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-300 mb-1">{{ $cat->label }}</label>
                        <select x-model="factors.{{ $cat->input_field }}" @change="runSim()" class="w-full rounded-xl bg-white px-3 py-2 text-xs font-medium">
                            <option value="">Default (1.0x)</option>
                            @foreach ($cat->options->where('active', true) as $opt)
                                <option value="{{ $opt->option_key }}">{{ $opt->label }} ({{ (float) $opt->multiplier }}x)</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ================= CONFIGURATION TABS ================= --}}
        <div class="flex flex-wrap items-center gap-2">
            @foreach ([
                'settings'    => '1. Core Formula',
                'stages'      => '2. Stages (14)',
                'multipliers' => '3. Multipliers (9)',
                'calibration' => '4. Field Corrections & ML',
            ] as $tKey => $tLabel)
                <a href="{{ route('cpe.index', ['tab' => $tKey]) }}"
                   class="rounded-xl px-4 py-2 text-xs sm:text-sm font-semibold border transition {{ $tab === $tKey ? 'bg-slate-900 border-slate-900 text-white shadow-xs' : 'bg-white border-slate-200 text-slate-700 hover:border-slate-300' }}">
                    {{ $tLabel }}
                </a>
            @endforeach
        </div>

        {{-- ================= TAB 1: CORE FORMULA SETTINGS ================= --}}
        @if ($tab === 'settings')
            <form method="POST" action="{{ route('cpe.settings.update') }}"
                  class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
                @csrf
                @method('PUT')
                <div>
                    <h2 class="text-base font-bold text-slate-900">Core Formula &amp; Runtime Parameters</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Formula: <code class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-slate-800">RemainingDays = ceil((FlooringStart% - CurrentOverall%) × TotalDays × min(RawMultiplier, MaxCap))</code>
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach ($settings as $setting)
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 space-y-1.5">
                            <label for="setting_{{ $setting->key }}" class="block text-sm font-bold text-slate-800">
                                {{ $setting->label }}
                            </label>
                            <input type="number"
                                   step="any"
                                   id="setting_{{ $setting->key }}"
                                   name="settings[{{ $setting->key }}]"
                                   value="{{ (float) $setting->value }}"
                                   required
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-900 focus:border-brand-500 focus:outline-none">
                            @if ($setting->help_text)
                                <p class="text-xs text-slate-500">{{ $setting->help_text }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="pt-2 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                        <input type="checkbox" name="resync_after_save" value="1" checked class="rounded border-slate-300 text-brand-600">
                        <span>Immediately re-sync all active CPE clients after saving</span>
                    </label>
                    <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 shadow-xs cursor-pointer">
                        Save Core Settings
                    </button>
                </div>
            </form>
        @endif

        {{-- ================= TAB 2: 14 CONSTRUCTION STAGES ================= --}}
        @if ($tab === 'stages')
            <form method="POST" action="{{ route('cpe.stages.update') }}"
                  class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                @csrf
                @method('PUT')
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Construction Stage Timeline Boundaries</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Define the start and end overall % of each build stage (0% to 100%).</p>
                    </div>
                    <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 cursor-pointer">
                        Save Stages
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-500 uppercase tracking-wider">
                                <th class="py-2 pr-3">Seq</th>
                                <th class="py-2 pr-3">Stage Label</th>
                                <th class="py-2 pr-3">Start %</th>
                                <th class="py-2 pr-3">End %</th>
                                <th class="py-2">Active</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($stages as $stage)
                                <tr>
                                    <td class="py-2 pr-3 w-20">
                                        <input type="number" name="stages[{{ $stage->id }}][sequence]" value="{{ $stage->sequence }}" min="1" max="100"
                                               class="w-16 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-semibold">
                                    </td>
                                    <td class="py-2 pr-3">
                                        <input type="text" name="stages[{{ $stage->id }}][label]" value="{{ $stage->label }}" required
                                               class="w-full min-w-[160px] rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-900">
                                    </td>
                                    <td class="py-2 pr-3 w-28">
                                        <input type="number" step="0.5" min="0" max="100"
                                               name="stages[{{ $stage->id }}][start_percent]"
                                               value="{{ round((float) $stage->start_percent * 100, 1) }}"
                                               class="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-mono">
                                    </td>
                                    <td class="py-2 pr-3 w-28">
                                        <input type="number" step="0.5" min="0" max="100"
                                               name="stages[{{ $stage->id }}][end_percent]"
                                               value="{{ round((float) $stage->end_percent * 100, 1) }}"
                                               class="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-mono">
                                    </td>
                                    <td class="py-2">
                                        <input type="checkbox" name="stages[{{ $stage->id }}][active]" value="1" @checked($stage->active)
                                               class="rounded border-slate-300 text-brand-600">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-200">
                    <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 cursor-pointer">
                        Save Stages
                    </button>
                </div>
            </form>
        @endif

        {{-- ================= TAB 3: 9 MULTIPLIER CATEGORIES ================= --}}
        @if ($tab === 'multipliers')
            <form method="POST" action="{{ route('cpe.multipliers.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">CPE Speed Multipliers (9 Categories)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Values &gt; 1.00 stretch total build time (slower); values &lt; 1.00 shorten build time (faster).</p>
                    </div>
                    <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700 cursor-pointer">
                        Save All Multipliers
                    </button>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    @foreach ($categories as $category)
                        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-3">
                            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                                <h3 class="text-sm font-bold text-slate-900">{{ $category->label }}</h3>
                                <span class="text-[11px] font-mono text-slate-400">{{ $category->options->count() }} options</span>
                            </div>

                            <div class="space-y-2">
                                @foreach ($category->options as $option)
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" name="options[{{ $option->id }}][active]" value="1" @checked($option->active)
                                               class="rounded border-slate-300 text-brand-600 shrink-0" title="Active">
                                        <input type="text" name="options[{{ $option->id }}][label]" value="{{ $option->label }}" required
                                               class="flex-1 min-w-0 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-800">
                                        <input type="number" step="0.05" min="0.1" max="10"
                                               name="options[{{ $option->id }}][multiplier]"
                                               value="{{ number_format((float) $option->multiplier, 2, '.', '') }}"
                                               class="w-20 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-mono font-bold text-right text-slate-900">
                                        <span class="text-xs text-slate-400 font-mono">x</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 cursor-pointer">
                        Save All Multipliers
                    </button>
                </div>
            </form>
        @endif

        {{-- ================= TAB 4: FIELD CORRECTIONS & ML CALIBRATION LOG ================= --}}
        @if ($tab === 'calibration')
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Field Stage Corrections (ML Calibration Dataset)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Every time you tap <strong>Correct Stage</strong> in the field, CCT2 logs predicted vs. actual stage + elapsed days + all 9 factors so you can calibrate multipliers or train an ML model.
                        </p>
                    </div>
                    <a href="{{ route('cpe.corrections.export') }}"
                       class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800">
                        Download Training CSV
                    </a>
                </div>

                @if ($corrections->isEmpty())
                    <div class="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500">
                        No field corrections logged yet. Whenever you override a predicted stage in Entry View, Sales Manager, Calling, or Visit in Person, it appears here automatically.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-500 uppercase">
                                    <th class="py-2 pr-3">Client / Project</th>
                                    <th class="py-2 pr-3">Predicted</th>
                                    <th class="py-2 pr-3">Actual Observed</th>
                                    <th class="py-2 pr-3">Variance</th>
                                    <th class="py-2 pr-3">Days Since Anchor</th>
                                    <th class="py-2">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($corrections as $obs)
                                    @php
                                        $predStage = $obs->predicted_stage ? $stageMap->get($obs->predicted_stage) : null;
                                        $actStage = $obs->observed_stage ? $stageMap->get($obs->observed_stage) : null;
                                        $seqDelta = ($actStage?->sequence ?? 0) - ($predStage?->sequence ?? 0);
                                    @endphp
                                    <tr>
                                        <td class="py-2.5 pr-3 font-semibold text-slate-900">
                                            @if ($obs->client)
                                                <a href="{{ route('entries.show', $obs->client) }}" class="hover:text-brand-600">{{ $obs->client->display_name }}</a>
                                            @else
                                                Deleted Client
                                            @endif
                                        </td>
                                        <td class="py-2.5 pr-3 text-slate-600">
                                            {{ $predStage?->label ?? ($obs->predicted_stage ?: '—') }}
                                            @if ($obs->predicted_stage_completion !== null)
                                                ({{ $obs->predicted_stage_completion }}%)
                                            @endif
                                        </td>
                                        <td class="py-2.5 pr-3 font-semibold text-slate-900">
                                            {{ $actStage?->label ?? $obs->observed_stage }}
                                            @if ($obs->observed_stage_completion !== null)
                                                ({{ $obs->observed_stage_completion }}%)
                                            @endif
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            @if ($seqDelta > 0)
                                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">+{{ $seqDelta }} stages faster</span>
                                            @elseif ($seqDelta < 0)
                                                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800">{{ $seqDelta }} stages slower</span>
                                            @else
                                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">Same stage</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 pr-3 font-mono text-slate-600">{{ $obs->days_since_anchor ?? '—' }}</td>
                                        <td class="py-2.5 text-slate-500">{{ $obs->observed_at->format('M j, Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
