<?php

namespace App\Console\Commands;

use App\Services\LegacyMigrationService;
use Illuminate\Console\Command;
use Throwable;

class MigrateLegacyCctCommand extends Command
{
    protected $signature = 'cct:migrate-legacy
        {--source=E:\laravel\cct\database\database.sqlite : Path to legacy v1 SQLite database}
        {--storage=E:\laravel\cct\storage\app\public : Path to legacy v1 public storage folder}
        {--dry-run : Inspect source DB and display row counts without writing to cct2}
        {--fresh : Clear existing cct2 operational records (demo data) before migrating}
        {--skip-media : Skip copying uploaded images and files}
        {--skip-imports : Skip migrating legacy CSV route entry imports}';

    protected $description = 'Zero-loss idempotent migration of users, clients, flattened opportunities, history, and media from legacy cct v1 into cct2.';

    public function handle(LegacyMigrationService $service): int
    {
        $source = (string) $this->option('source');
        $storage = (string) $this->option('storage');
        $dryRun = (bool) $this->option('dry-run');
        $fresh = (bool) $this->option('fresh');
        $skipMedia = (bool) $this->option('skip-media');
        $skipImports = (bool) $this->option('skip-imports');

        try {
            $sourceCounts = $service->inspectSource($source);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Legacy v1 Source Inspection: '.$source);
        $this->table(
            ['Legacy Table', 'Source Rows'],
            collect($sourceCounts)->map(fn ($cnt, $tbl) => [$tbl, number_format($cnt)])->values()->all()
        );

        if ($dryRun) {
            $this->comment('Dry-run complete — no changes were written to cct2.');

            return self::SUCCESS;
        }

        $this->info($fresh
            ? 'Running FRESH zero-loss migration (clearing demo/previous operational records first)...'
            : 'Running idempotent zero-loss migration into cct2...');

        try {
            $stats = $service->migrate($source, $storage, [
                'fresh'        => $fresh,
                'skip_media'   => $skipMedia,
                'skip_imports' => $skipImports,
            ]);
        } catch (Throwable $e) {
            $this->error('Migration failed and rolled back cleanly: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Migration completed successfully!');
        $this->table(
            ['CCT2 Metric', 'Migrated / Processed'],
            collect($stats)->map(fn ($cnt, $key) => [$key, number_format($cnt)])->values()->all()
        );

        return self::SUCCESS;
    }
}
