@extends('layouts.app')

@section('title', 'CSV Import Queue — Entry System')
@section('heading', 'CSV / Spreadsheet Entry Import')

@section('header-actions')
    <a href="{{ route('entries.imports.template') }}"
       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs sm:text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">
        <svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4" />
        </svg>
        <span>Download Dummy CSV</span>
    </a>
    <a href="{{ route('entries.create') }}"
       class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs sm:text-sm font-semibold text-white hover:bg-brand-700 shadow-xs transition">
        + Manual Entry
    </a>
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

        {{-- ================= COMBINED PENDING QUEUE HERO + UPLOAD CARD ================= --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            {{-- Combined Queue Summary --}}
            <div class="lg:col-span-7 rounded-2xl bg-slate-900 text-white p-6 shadow-sm flex flex-col justify-between gap-5">
                <div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 text-xs font-semibold text-emerald-300 ring-1 ring-emerald-400/30">
                        Combined Multi-CSV Queue
                    </span>
                    <h2 class="mt-3 text-2xl font-extrabold">
                        {{ $totalPending }} Pending {{ $totalPending === 1 ? 'Entry' : 'Entries' }} Remaining
                    </h2>
                    <p class="mt-1 text-xs sm:text-sm text-slate-300">
                        Upload as many CSV or Excel files as you need—unfinished rows from earlier files automatically combine with newly uploaded rows into one seamless queue.
                    </p>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Pending Total</div>
                        <div class="text-xl font-extrabold text-amber-300">{{ $totalPending }}</div>
                    </div>
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">Saved Clients</div>
                        <div class="text-xl font-extrabold text-emerald-300">{{ $totalProcessed }}</div>
                    </div>
                    <div class="rounded-xl bg-slate-800/80 p-3">
                        <div class="text-[11px] text-slate-400">CSV Files</div>
                        <div class="text-xl font-extrabold text-sky-300">{{ $imports->count() }}</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    @if ($nextPendingRow)
                        <a href="{{ route('entries.create', ['import_row' => $nextPendingRow->id]) }}"
                           class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-500 shadow-xs transition">
                            <span>Work Next Pending Row &rarr;</span>
                        </a>
                    @else
                        <span class="inline-flex items-center rounded-xl bg-slate-800 px-4 py-2.5 text-xs font-semibold text-slate-400">
                            No pending rows — upload a CSV on the right
                        </span>
                    @endif

                    <a href="{{ route('entries.imports.template') }}"
                       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800/80 px-4 py-2.5 text-xs font-semibold text-slate-200 hover:bg-slate-700 transition">
                        Download Dummy CSV Template
                    </a>
                </div>
            </div>

            {{-- Upload New CSV / XLSX Form --}}
            <form method="POST"
                  action="{{ route('entries.imports.store') }}"
                  enctype="multipart/form-data"
                  x-data="{ fileName: '' }"
                  class="lg:col-span-5 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs flex flex-col justify-between gap-4">
                @csrf
                <div>
                    <h3 class="text-base font-bold text-slate-900">Upload CSV or Excel File</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Accepts <span class="font-semibold text-slate-700">.csv</span>, <span class="font-semibold text-slate-700">.xlsx</span>, or <span class="font-semibold text-slate-700">.txt</span>. Rows are added on top of any pending rows from previous uploads.
                    </p>
                </div>

                <label class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/70 px-4 py-7 text-center cursor-pointer hover:border-brand-400 hover:bg-brand-50/30 transition">
                    <svg class="w-8 h-8 text-slate-400 mb-2" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                    </svg>
                    <span class="text-xs font-semibold text-slate-700" x-text="fileName || 'Click to pick a .csv or .xlsx file'"></span>
                    <span class="mt-1 text-[11px] text-slate-400">Up to 10 MB &middot; All columns optional</span>
                    <input type="file"
                           name="csv_file"
                           required
                           accept=".csv,.txt,.xlsx"
                           @change="fileName = $event.target.files[0]?.name || ''"
                           class="sr-only">
                </label>

                <button type="submit"
                        class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 transition cursor-pointer">
                    Upload &amp; Add to Queue
                </button>
            </form>
        </div>

        {{-- ================= UPLOADED CSV SESSIONS (MULTI-FILE TRACKER) ================= --}}
        @if ($imports->isNotEmpty())
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">Uploaded CSV Batches ({{ $imports->count() }})</h3>
                    <span class="text-xs text-slate-500">Click any batch to filter its rows, or view all combined.</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    {{-- All Combined Pill Card --}}
                    <a href="{{ route('entries.imports.index', ['status' => $statusFilter]) }}"
                       class="rounded-2xl border p-4 shadow-xs transition flex flex-col justify-between {{ $selectedImportId === 0 ? 'bg-brand-50 border-brand-500 ring-2 ring-brand-500/15' : 'bg-white border-slate-200 hover:border-slate-300' }}">
                        <div>
                            <div class="text-xs font-bold text-brand-700 uppercase tracking-wide">Combined Queue</div>
                            <div class="mt-1 text-sm font-bold text-slate-900">All Uploaded Files</div>
                        </div>
                        <div class="mt-3 text-xs text-slate-600">
                            <span class="font-bold text-amber-700">{{ $totalPending }} pending</span> &middot;
                            <span class="text-emerald-700 font-semibold">{{ $totalProcessed }} saved</span>
                        </div>
                    </a>

                    @foreach ($imports as $imp)
                        @php
                            $isSelected = $selectedImportId === (int) $imp->id;
                            $doneCount = $imp->processed_rows + $imp->skipped_rows;
                            $pct = $imp->total_rows > 0 ? (int) round(($doneCount / $imp->total_rows) * 100) : 100;
                        @endphp
                        <div class="rounded-2xl border p-4 shadow-xs transition flex flex-col justify-between {{ $isSelected ? 'bg-brand-50 border-brand-500 ring-2 ring-brand-500/15' : 'bg-white border-slate-200 hover:border-slate-300' }}">
                            <div class="flex items-start justify-between gap-2">
                                <a href="{{ route('entries.imports.index', ['import' => $imp->id, 'status' => $statusFilter]) }}" class="min-w-0 flex-1">
                                    <div class="text-xs font-bold text-slate-900 truncate" title="{{ $imp->original_filename }}">
                                        {{ $imp->original_filename }}
                                    </div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">{{ $imp->created_at->format('M j, g:i A') }}</div>
                                </a>
                                <form method="POST" action="{{ route('entries.imports.destroy', $imp) }}"
                                      onsubmit="return confirm('Remove this CSV queue session? Already-saved clients will NOT be deleted.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Delete CSV Session"
                                            class="w-7 h-7 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-600 hover:border-rose-600 hover:text-white flex items-center justify-center transition cursor-pointer shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </form>
                            </div>

                            <a href="{{ route('entries.imports.index', ['import' => $imp->id, 'status' => $statusFilter]) }}" class="mt-3 block space-y-1.5">
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="font-semibold {{ $imp->pending_count > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                                        {{ $imp->pending_count > 0 ? "{$imp->pending_count} remaining" : 'Completed' }}
                                    </span>
                                    <span class="text-slate-500">{{ $imp->processed_rows }}/{{ $imp->total_rows }} saved</span>
                                </div>
                                <div class="h-1.5 w-full rounded-full bg-slate-200 overflow-hidden">
                                    <div class="h-full rounded-full {{ $imp->pending_count === 0 ? 'bg-emerald-500' : 'bg-brand-600' }}" style="width: {{ $pct }}%"></div>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- ================= QUEUED ROWS TABLE ================= --}}
        <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 text-xs font-semibold">
                    @foreach ([
                        'pending'   => "Pending ({$totalPending})",
                        'processed' => "Saved ({$totalProcessed})",
                        'skipped'   => "Skipped ({$totalSkipped})",
                        'all'       => 'All Rows',
                    ] as $stKey => $stLabel)
                        <a href="{{ route('entries.imports.index', array_filter(['import' => $selectedImportId ?: null, 'status' => $stKey])) }}"
                           class="rounded-full px-3 py-1.5 transition {{ $statusFilter === $stKey ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                            {{ $stLabel }}
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($rows->isEmpty())
                <div class="p-10 text-center text-sm text-slate-500">
                    No rows in this filter. Upload a CSV above or download the dummy CSV template to see the exact column layout.
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        @php
                            $data = $row->normalized_data ?? [];
                            $firstContact = $data['contacts'][0] ?? null;
                            $destKey = $data['bucket'] ?? 'entries';
                            $stageKey = $data['current_stage'] ?? null;
                        @endphp
                        <div class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-50/70 transition">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[11px] font-mono font-semibold text-slate-400">
                                        {{ $row->import?->original_filename }} #{{ $row->row_number }}
                                    </span>
                                    <span class="text-sm font-bold text-slate-900">{{ $row->display_title }}</span>

                                    @if ($row->status === 'pending')
                                        <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">Pending</span>
                                    @elseif ($row->status === 'processed')
                                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">Saved</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">Skipped</span>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                                    @if (! empty($data['site_address']))
                                        <span>{{ $data['site_address'] }}</span>
                                    @endif
                                    @if ($firstContact)
                                        <span>
                                            <span class="font-semibold text-slate-700">{{ ucfirst($firstContact['role_label'] ?: $firstContact['role']) }}:</span>
                                            {{ $firstContact['name'] ?: $firstContact['phone'] }}
                                        </span>
                                    @endif
                                    @if ($stageKey)
                                        <span>Stage: <span class="font-semibold text-slate-700">{{ $stageMap[$stageKey] ?? $stageKey }}</span></span>
                                    @endif
                                    <span>Dest: <span class="font-semibold text-slate-700">{{ $buckets[$destKey] ?? $destKey }}</span></span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                @if ($row->status === 'pending')
                                    <a href="{{ route('entries.create', ['import_row' => $row->id]) }}"
                                       class="rounded-xl bg-brand-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 transition">
                                        Open Pre-Filled &rarr;
                                    </a>
                                    <form method="POST" action="{{ route('entries.imports.rows.skip', $row) }}">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                                            Skip
                                        </button>
                                    </form>
                                @elseif ($row->status === 'processed' && $row->client)
                                    <a href="{{ route('entries.show', $row->client) }}"
                                       class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                                        View Client &rarr;
                                    </a>
                                @elseif ($row->status === 'skipped')
                                    <form method="POST" action="{{ route('entries.imports.rows.restore', $row) }}">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                                            Restore
                                        </button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('entries.imports.rows.destroy', $row) }}"
                                      onsubmit="return confirm('Remove this row from the import queue?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Delete Row"
                                            class="w-8 h-8 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-600 hover:border-rose-600 hover:text-white flex items-center justify-center transition cursor-pointer shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($rows->hasPages())
                    <div class="px-5 py-3 border-t border-slate-200">
                        {{ $rows->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection
