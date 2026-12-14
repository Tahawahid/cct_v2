<?php

namespace App\Http\Controllers;

use App\Models\CpeStage;
use App\Models\EntryImport;
use App\Models\EntryImportRow;
use App\Services\EntryImportParser;
use Database\Seeders\CpeSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EntryImportController extends Controller
{
    public function __construct(private readonly EntryImportParser $parser)
    {
    }

    public function index(Request $request): View
    {
        $this->ensureStagesSeeded();

        $selectedImportId = $request->integer('import');
        $statusFilter = (string) $request->query('status', 'pending');
        if (! in_array($statusFilter, ['pending', 'processed', 'skipped', 'all'], true)) {
            $statusFilter = 'pending';
        }

        $imports = EntryImport::query()->latest()->get();
        $totalPending = EntryImportRow::query()->where('status', 'pending')->count();
        $totalProcessed = EntryImportRow::query()->where('status', 'processed')->count();
        $totalSkipped = EntryImportRow::query()->where('status', 'skipped')->count();

        // Earliest pending row across the selected import (or combined across ALL uploads)
        $nextPendingRow = EntryImportRow::query()
            ->where('status', 'pending')
            ->when($selectedImportId > 0, fn ($q) => $q->where('entry_import_id', $selectedImportId))
            ->orderBy('entry_import_id')
            ->orderBy('row_number')
            ->first();

        $rows = EntryImportRow::query()
            ->with(['import', 'client'])
            ->when($selectedImportId > 0, fn ($q) => $q->where('entry_import_id', $selectedImportId))
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->orderBy('entry_import_id')
            ->orderBy('row_number')
            ->paginate(25)
            ->withQueryString();

        return view('entries.imports.index', [
            'imports'          => $imports,
            'rows'             => $rows,
            'totalPending'     => $totalPending,
            'totalProcessed'   => $totalProcessed,
            'totalSkipped'     => $totalSkipped,
            'nextPendingRow'   => $nextPendingRow,
            'selectedImportId' => $selectedImportId,
            'statusFilter'     => $statusFilter,
            'buckets'          => config('cct.buckets', []),
            'stageMap'         => CpeStage::query()->pluck('label', 'stage_key'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureStagesSeeded();

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ], [
            'csv_file.mimes' => 'Please upload a .csv, .txt, or .xlsx file.',
        ]);

        try {
            $parsedRows = $this->parser->parse($request->file('csv_file'));
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('entries.imports.index')
                ->withErrors(['csv_file' => $e->getMessage()]);
        }

        $import = DB::transaction(function () use ($request, $parsedRows): EntryImport {
            $import = EntryImport::query()->create([
                'user_id'           => $request->user()?->id,
                'original_filename' => $request->file('csv_file')->getClientOriginalName(),
                'total_rows'        => count($parsedRows),
                'processed_rows'    => 0,
                'skipped_rows'      => 0,
                'status'            => 'active',
            ]);

            foreach ($parsedRows as $row) {
                $import->rows()->create([
                    'row_number'      => $row['row_number'],
                    'status'          => 'pending',
                    'raw_data'        => $row['raw_data'],
                    'normalized_data' => $row['normalized_data'],
                ]);
            }

            return $import;
        });

        $combinedPending = EntryImportRow::query()->where('status', 'pending')->count();

        return redirect()
            ->route('entries.imports.index')
            ->with('status', "Uploaded \"{$import->original_filename}\" ({$import->total_rows} rows added). Combined pending queue: {$combinedPending} rows.");
    }

    public function downloadTemplate(): StreamedResponse
    {
        $template = $this->parser->sampleTemplate();

        return response()->streamDownload(function () use ($template) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $template['headers']);
            foreach ($template['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'entry-import-dummy-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function skipRow(Request $request, EntryImportRow $row): RedirectResponse
    {
        $row->forceFill([
            'status'     => 'skipped',
            'skipped_at' => now(),
        ])->save();

        $row->import->recalculateCounts();

        if ($request->boolean('next')) {
            $nextRow = EntryImportRow::query()
                ->where('status', 'pending')
                ->orderBy('entry_import_id')
                ->orderBy('row_number')
                ->first();

            if ($nextRow) {
                return redirect()
                    ->route('entries.create', ['import_row' => $nextRow->id])
                    ->with('status', "Skipped row #{$row->row_number}. Loaded next queued entry.");
            }
        }

        return redirect()
            ->route('entries.imports.index')
            ->with('status', "Skipped row #{$row->row_number}.");
    }

    public function restoreRow(EntryImportRow $row): RedirectResponse
    {
        $row->forceFill([
            'status'     => 'pending',
            'skipped_at' => null,
        ])->save();

        $row->import->recalculateCounts();

        return redirect()
            ->route('entries.imports.index')
            ->with('status', "Restored row #{$row->row_number} back to pending queue.");
    }

    public function destroyRow(EntryImportRow $row): RedirectResponse
    {
        $import = $row->import;
        $rowNumber = $row->row_number;
        $row->delete();
        $import->recalculateCounts();

        return redirect()
            ->route('entries.imports.index')
            ->with('status', "Removed row #{$rowNumber} from queue.");
    }

    public function destroy(EntryImport $import): RedirectResponse
    {
        $filename = $import->original_filename;
        $import->delete();

        return redirect()
            ->route('entries.imports.index')
            ->with('status', "Removed CSV session \"{$filename}\" (already-saved clients were kept safe).");
    }

    private function ensureStagesSeeded(): void
    {
        if (! CpeStage::query()->exists()) {
            app(CpeSeeder::class)->run();
        }
    }
}
