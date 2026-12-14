<?php

use App\Services\Cpe\CpeSyncService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('cpe:sync', function (CpeSyncService $syncService) {
    $stats = $syncService->syncAll('scheduled_sync');
    $this->info("CPE sync complete: {$stats['synced']} synced, {$stats['incomplete']} incomplete, {$stats['total']} total.");
})->purpose('Advance and reproject construction stages for all CPE-synced clients.');

Schedule::command('cpe:sync')->dailyAt('02:00')->withoutOverlapping();
