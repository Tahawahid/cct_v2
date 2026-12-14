<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CallingSystemController;
use App\Http\Controllers\CpeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EntryController;
use App\Http\Controllers\EntryImportController;
use App\Http\Controllers\ResequencingController;
use App\Http\Controllers\SalesManagerController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Authenticated Application Suite
Route::middleware('auth')->group(function () {
    Route::get('/account/password', [AuthController::class, 'showChangePassword'])
        ->name('account.password.edit');
    Route::put('/account/password', [AuthController::class, 'updatePassword'])
        ->name('account.password.update');

    Route::get('/', [DashboardController::class, 'index'])
        ->middleware('module:dashboard')
        ->name('home');

    Route::get('/search', [DashboardController::class, 'globalSearch'])
        ->name('global.search');

    // Entry System + Multi-CSV Import Queue
    Route::prefix('entries')->name('entries.')->middleware('module:entries')->group(function () {
        Route::get('/', [EntryController::class, 'index'])->name('index');
        Route::get('/create', [EntryController::class, 'create'])->name('create');
        Route::post('/', [EntryController::class, 'store'])->name('store');
        Route::get('/check-address', [EntryController::class, 'checkAddress'])->name('check-address');
        Route::post('/cpe-preview', [EntryController::class, 'cpePreview'])->name('cpe-preview');

        // CSV / XLSX Imports (registered before /{client} wildcard)
        Route::prefix('imports')->name('imports.')->group(function () {
            Route::get('/', [EntryImportController::class, 'index'])->name('index');
            Route::post('/', [EntryImportController::class, 'store'])->name('store');
            Route::get('/template.csv', [EntryImportController::class, 'downloadTemplate'])->name('template');
            Route::post('/rows/{row}/skip', [EntryImportController::class, 'skipRow'])->name('rows.skip');
            Route::post('/rows/{row}/restore', [EntryImportController::class, 'restoreRow'])->name('rows.restore');
            Route::delete('/rows/{row}', [EntryImportController::class, 'destroyRow'])->name('rows.destroy');
            Route::delete('/{import}', [EntryImportController::class, 'destroy'])->name('destroy');
        });

        Route::get('/{client}', [EntryController::class, 'show'])->name('show');
        Route::get('/{client}/edit', [EntryController::class, 'edit'])->name('edit');
        Route::put('/{client}', [EntryController::class, 'update'])->name('update');
        Route::post('/{client}/notes', [EntryController::class, 'storeNote'])->name('notes.store');
        Route::delete('/{client}/notes/{note}', [EntryController::class, 'destroyNote'])->name('notes.destroy');
        Route::post('/{client}/transfer', [EntryController::class, 'transfer'])->name('transfer');
        Route::post('/{client}/correct-stage', [EntryController::class, 'correctStage'])->name('correct-stage');
    });

    // Sales Manager (Current Clients — unified directly on Client, zero Opportunity table)
    Route::prefix('sales-manager')->name('sales-manager.')->middleware('module:sales_manager')->group(function () {
        Route::get('/', [SalesManagerController::class, 'index'])->name('index');
        Route::get('/export.csv', [SalesManagerController::class, 'exportCsv'])->name('export');
        Route::patch('/{client}/pipeline', [SalesManagerController::class, 'updatePipeline'])->name('pipeline.update');
        Route::post('/{client}/due-date', [SalesManagerController::class, 'updateDueDate'])->name('due-date.update');
        Route::post('/{client}/attach', [SalesManagerController::class, 'attachClient'])->name('attach.store');
        Route::delete('/{client}/attach/{attached}', [SalesManagerController::class, 'detachClient'])->name('attach.destroy');
        Route::post('/{client}/transfer', [SalesManagerController::class, 'transfer'])->name('transfer');
        Route::post('/{client}/notes', [SalesManagerController::class, 'storeNote'])->name('notes.store');
        Route::delete('/{client}/notes/{note}', [SalesManagerController::class, 'destroyNote'])->name('notes.destroy');
        Route::post('/{client}/files', [SalesManagerController::class, 'storeFile'])->name('files.store');
        Route::delete('/{client}/files/{file}', [SalesManagerController::class, 'destroyFile'])->name('files.destroy');
        Route::post('/{client}/correct-stage', [SalesManagerController::class, 'correctStage'])->name('correct-stage');
    });

    // Calling System (CPE-synced outbound queue with cooldown & 5-miss auto-move rule)
    Route::prefix('calling-system')->name('calling-system.')->middleware('module:calling_system')->group(function () {
        Route::get('/', [CallingSystemController::class, 'index'])->name('index');
        Route::get('/export.csv', [CallingSystemController::class, 'exportCsv'])->name('export');
        Route::post('/{client}/log-call', [CallingSystemController::class, 'logCall'])->name('log-call');
        Route::patch('/{client}/meta', [CallingSystemController::class, 'updateMeta'])->name('meta.update');
        Route::post('/{client}/notes', [CallingSystemController::class, 'storeNote'])->name('notes.store');
        Route::delete('/{client}/notes/{note}', [CallingSystemController::class, 'destroyNote'])->name('notes.destroy');
        Route::post('/{client}/correct-stage', [CallingSystemController::class, 'correctStage'])->name('correct-stage');
    });

    // Resequencing Sections (Visit in Person, Wait for Development, Future Clients, Trashed)
    Route::prefix('sections')->name('sections.')->group(function () {
        Route::post('/visit-in-person/{client}/log-visit', [ResequencingController::class, 'logVisit'])
            ->middleware('module:visit_in_person')
            ->name('visit.log');
        Route::post('/wait-for-development/{client}/extend', [ResequencingController::class, 'extendWait'])
            ->middleware('module:wait_for_development')
            ->name('wait.extend');
        Route::post('/trashed/{clientId}/restore', [ResequencingController::class, 'restore'])
            ->middleware('module:trashed')
            ->name('trashed.restore');
        Route::delete('/trashed/{clientId}/force-delete', [ResequencingController::class, 'forceDestroy'])
            ->middleware('module:trashed')
            ->name('trashed.force-delete');

        Route::middleware('module:section')->group(function () {
            Route::get('/{section}/export.csv', [ResequencingController::class, 'exportCsv'])->name('export');
            Route::post('/{section}/{client}/transfer', [ResequencingController::class, 'transfer'])->name('transfer');
            Route::get('/{section}', [ResequencingController::class, 'index'])->name('index');
        });
    });

    // Construction Prediction Engine (Settings, Live Simulator, Manual Sync & ML Calibration Log)
    Route::prefix('cpe')->name('cpe.')->middleware('module:cpe_settings')->group(function () {
        Route::get('/', [CpeController::class, 'index'])->name('index');
        Route::put('/settings', [CpeController::class, 'updateSettings'])->name('settings.update');
        Route::put('/stages', [CpeController::class, 'updateStages'])->name('stages.update');
        Route::put('/multipliers', [CpeController::class, 'updateMultipliers'])->name('multipliers.update');
        Route::post('/sync-now', [CpeController::class, 'syncNow'])->name('sync-now');
        Route::get('/corrections.csv', [CpeController::class, 'exportCorrectionsCsv'])->name('corrections.export');
    });

    // Admin User & Module Access Management
    Route::prefix('users')->name('users.')->middleware('admin')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });
});
