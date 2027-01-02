<?php

use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;

/**
 * Rebuild the application schedule with the current config by re-running
 * routes/console.php against a fresh Schedule instance.
 */
function reloadApplicationSchedule(): ConsoleSchedule
{
    $schedule = app(ConsoleKernel::class)->resolveConsoleSchedule();

    app()->instance(ConsoleSchedule::class, $schedule);
    Facade::clearResolvedInstance(ConsoleSchedule::class);

    require base_path('routes/console.php');

    return $schedule;
}

function traceReplayPruneEvents(): Collection
{
    return collect(reloadApplicationSchedule()->events())
        ->filter(fn ($event) => $event->command !== null && str_contains($event->command, 'trace-replay:prune'));
}

it('schedules trace-replay:prune daily when trace-replay is enabled', function () {
    config(['trace-replay.enabled' => true]);

    $events = traceReplayPruneEvents();

    expect($events)->toHaveCount(1);
    expect($events->first()->command)->toContain('--days=30');
    expect($events->first()->expression)->toBe('0 0 * * *');
});

it('does not schedule trace-replay:prune when trace-replay is disabled', function () {
    config(['trace-replay.enabled' => false]);

    expect(traceReplayPruneEvents())->toHaveCount(0);
});

it('schedules monitor:check-uptime with custom cron expression when configured', function () {
    config([
        'uptime-monitor.schedule.cron' => '*/15 * * * *',
    ]);

    $schedule = reloadApplicationSchedule();
    $event = collect($schedule->events())
        ->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));

    expect($event)->not->toBeNull();
    expect($event->expression)->toBe('*/15 * * * *');
});

it('schedules monitor:check-uptime hourly with custom minute offset', function () {
    config([
        'uptime-monitor.schedule.cron' => null,
        'uptime-monitor.schedule.frequency' => 'hourly',
        'uptime-monitor.schedule.minute' => 15,
    ]);

    $schedule = reloadApplicationSchedule();
    $event = collect($schedule->events())
        ->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));

    expect($event)->not->toBeNull();
    expect($event->expression)->toBe('15 * * * *');
});

it('schedules monitor:check-uptime daily with custom time', function () {
    config([
        'uptime-monitor.schedule.cron' => null,
        'uptime-monitor.schedule.frequency' => 'daily',
        'uptime-monitor.schedule.time' => '04:30',
    ]);

    $schedule = reloadApplicationSchedule();
    $event = collect($schedule->events())
        ->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));

    expect($event)->not->toBeNull();
    expect($event->expression)->toBe('30 4 * * *');
});

it('does not schedule monitor:check-uptime when frequency is none', function () {
    config([
        'uptime-monitor.schedule.cron' => null,
        'uptime-monitor.schedule.frequency' => 'none',
    ]);

    $schedule = reloadApplicationSchedule();
    $event = collect($schedule->events())
        ->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));

    expect($event)->toBeNull();
});

it('configures heartbeat ping url for monitor:check-uptime schedule', function () {
    config([
        'uptime-monitor.schedule.uptime_check_heartbeat_url' => 'https://hc-ping.com/48755033-52c9-4470-a212-8acac2493f2f',
    ]);

    $schedule = reloadApplicationSchedule();
    $event = collect($schedule->events())
        ->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));

    expect($event)->not->toBeNull();
    expect($event->runInBackground)->toBeFalse();
});

it('logs warning when monitor:check-uptime schedule is skipped due to overlap', function () {
    Log::shouldReceive('warning')
        ->once()
        ->with('UPTIME-CHECK: SKIPPED due to overlapping previous run');

    $event = collect(reloadApplicationSchedule()->events())
        ->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));

    event(new ScheduledTaskSkipped($event));
});

function backupEvents(): Collection
{
    return collect(reloadApplicationSchedule()->events())
        ->filter(fn ($event) => $event->command !== null && str_contains($event->command, 'backup:'));
}

it('schedules backup clean, run, and monitor when backup is enabled', function () {
    config(['backup.enabled' => true]);

    $events = backupEvents();

    $cleanEvent = $events->first(fn ($e) => str_contains($e->command, 'backup:clean'));
    $runEvent = $events->first(fn ($e) => str_contains($e->command, 'backup:run'));
    $monitorEvent = $events->first(fn ($e) => str_contains($e->command, 'backup:monitor'));

    expect($cleanEvent)->not->toBeNull();
    expect($cleanEvent->expression)->toBe('0 1 * * *');

    expect($runEvent)->not->toBeNull();
    expect($runEvent->expression)->toBe('30 1 * * *');

    expect($monitorEvent)->not->toBeNull();
    expect($monitorEvent->expression)->toBe('0 3 * * *');
});

it('does not schedule backup tasks when backup is disabled', function () {
    config(['backup.enabled' => false]);

    $events = backupEvents();

    expect($events)->toHaveCount(0);
});

it('staggers certificate and domain expiration checks off minute 15', function () {
    $events = collect(reloadApplicationSchedule()->events());

    $certEvent = $events->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-certificate'));
    $domainEvent = $events->first(fn ($e) => $e->command !== null && str_contains($e->command, 'check-domain-expiration'));

    expect($certEvent)->not->toBeNull();
    expect($certEvent->expression)->toBe('22 1,13 * * *');

    expect($domainEvent)->not->toBeNull();
    expect($domainEvent->expression)->toBe('37 1,13 * * *');
});

it('only schedules horizon:snapshot when horizon is enabled on redis queue', function () {
    config([
        'queue.default' => 'redis',
        'horizon.enabled' => false,
    ]);

    $disabledEvents = collect(reloadApplicationSchedule()->events())
        ->filter(fn ($e) => $e->command !== null && str_contains($e->command, 'horizon:snapshot'));

    expect($disabledEvents)->toHaveCount(0);

    config(['horizon.enabled' => true]);

    $enabledEvents = collect(reloadApplicationSchedule()->events())
        ->filter(fn ($e) => $e->command !== null && str_contains($e->command, 'horizon:snapshot'));

    expect($enabledEvents)->toHaveCount(1);
});

it('defaults queue batching and failed job databases to the default database connection', function () {
    expect(config('queue.batching.database'))->toBe(config('database.default'));
    expect(config('queue.failed.database'))->toBe(config('database.default'));
});

it('schedules weekly monitor report job on Monday at 08:00', function () {
    $schedule = reloadApplicationSchedule();

    $event = collect($schedule->events())
        ->first(fn ($e) => $e->description === 'send-weekly-monitor-reports');

    expect($event)->not->toBeNull();
    expect($event->expression)->toBe('0 8 * * 1');
});

it('staggers companion tasks when schedule frequency is everyFifteenMinutes', function () {
    config([
        'uptime-monitor.schedule.cron' => null,
        'uptime-monitor.schedule.frequency' => 'everyFifteenMinutes',
    ]);

    $events = collect(reloadApplicationSchedule()->events());

    $uptimeEvent = $events->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:check-uptime'));
    $maintenanceEvent = $events->first(fn ($e) => $e->command !== null && str_contains($e->command, 'monitor:update-maintenance-status') && ! str_contains($e->command, '--cleanup'));
    $notificationEvent = $events->first(fn ($e) => str_contains((string) $e->description, 'SendBatchedNotificationsJob'));

    expect($uptimeEvent)->not->toBeNull();
    expect($uptimeEvent->expression)->toBe('*/15 * * * *');

    expect($maintenanceEvent)->not->toBeNull();
    expect($maintenanceEvent->expression)->toBe('3,18,33,48 * * * *');

    expect($notificationEvent)->not->toBeNull();
    expect($notificationEvent->expression)->toBe('2,17,32,47 * * * *');
});
