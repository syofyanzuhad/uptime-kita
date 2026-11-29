<?php

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ServerResourceController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\DatabaseBackupController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TelemetryController;
use App\Http\Controllers\Settings\UptimeCheckSettingsController;
use App\Http\Controllers\Settings\WeeklyReportController;
use App\Http\Controllers\ToggleNotificationChannelController;
use Illuminate\Support\Facades\Route;

Route::redirect('settings', '/settings/profile');

// Settings routes
Route::middleware('auth')
    ->prefix('settings')
    ->group(function () {
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

        Route::get('password', [PasswordController::class, 'edit'])->name('password.edit');
        Route::put('password', [PasswordController::class, 'update'])->name('password.update');

        Route::get('appearance', AppearanceController::class)->name('appearance');

        Route::get('database', [DatabaseBackupController::class, 'index'])->name('database.index');
        Route::get('database/download', [DatabaseBackupController::class, 'download'])->name('database.download');
        Route::post('database/restore', [DatabaseBackupController::class, 'restore'])->name('database.restore');

        Route::get('server-resources', [ServerResourceController::class, 'index'])->name('server-resources.index');

        // Telemetry settings routes (admin-only)
        Route::prefix('telemetry')->as('telemetry.')->group(function () {
            Route::get('/', [TelemetryController::class, 'index'])->name('index');
            Route::get('/preview', [TelemetryController::class, 'preview'])->name('preview');
            Route::post('/test-ping', [TelemetryController::class, 'testPing'])->name('test-ping');
            Route::post('/regenerate-id', [TelemetryController::class, 'regenerateInstanceId'])->name('regenerate-id');
        });

        // Uptime check settings routes (admin-only)
        Route::prefix('uptime-check')->as('uptime-check.')->group(function () {
            Route::get('/', [UptimeCheckSettingsController::class, 'index'])->name('index');
            Route::put('/', [UptimeCheckSettingsController::class, 'update'])->name('update');
        });

        Route::resource('notifications', NotificationController::class);
        Route::patch('notifications/{notification}/toggle', ToggleNotificationChannelController::class)->name('notifications.toggle');
        Route::patch('weekly-report', [WeeklyReportController::class, 'update'])->name('settings.weekly-report.update');
    });

// Unsubscribe from weekly reports via signed URL (no auth required)
Route::get('settings/weekly-report/unsubscribe/{user}', [WeeklyReportController::class, 'unsubscribe'])
    ->name('settings.weekly-report.unsubscribe')
    ->middleware('signed');

// API route for server resources polling (authenticated)
Route::middleware('auth')
    ->prefix('api')
    ->group(function () {
        Route::get('server-resources', [ServerResourceController::class, 'metrics'])->name('api.server-resources');
    });
