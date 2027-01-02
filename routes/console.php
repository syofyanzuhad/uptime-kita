<?php

use App\Console\Commands\CheckDomainExpiration;
use App\Jobs\CalculateMonitorStatisticsJob;
use App\Jobs\SendBatchedNotificationsJob;
use App\Jobs\SendTelemetryPingJob;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\UptimeMonitor\Commands\CheckCertificates;

$scheduleTimezone = config('app.schedule_timezone', 'Asia/Jakarta');

Schedule::timezone($scheduleTimezone)->group(function () {
    $scheduleFrequency = config('uptime-monitor.schedule.frequency', 'everyMinute');
    $scheduleCron = config('uptime-monitor.schedule.cron');
    $scheduleMinute = (int) config('uptime-monitor.schedule.minute', 0);
    $scheduleTime = config('uptime-monitor.schedule.time', '00:00');

    if ($scheduleFrequency !== 'none') {
        $applySchedule = function ($event, int $minuteOffset = 0) use ($scheduleFrequency, $scheduleCron, $scheduleMinute, $scheduleTime) {
            if (! empty($scheduleCron)) {
                return $event->cron($scheduleCron);
            }

            if ($scheduleFrequency === 'hourly') {
                $minute = ($scheduleMinute + $minuteOffset) % 60;

                return $event->hourlyAt($minute);
            }

            if ($scheduleFrequency === 'daily') {
                return $event->dailyAt($scheduleTime);
            }

            if ($scheduleFrequency === 'everyFifteenMinutes' && $minuteOffset > 0) {
                $minutes = collect([0, 15, 30, 45])
                    ->map(fn (int $m) => ($m + $minuteOffset) % 60)
                    ->sort()
                    ->implode(',');

                return $event->cron("{$minutes} * * * *");
            }

            if (method_exists($event, $scheduleFrequency)) {
                return $event->$scheduleFrequency();
            }

            return $event->everyMinute();
        };

        // Main uptime check - runs according to SCHEDULE_FREQUENCY (e.g. everyMinute)
        $uptimeCheckEvent = Schedule::command('monitor:check-uptime')
            ->withoutOverlapping(2)
            ->before(function () {
                info('UPTIME-CHECK: STARTED');
            })
            ->onSuccess(function () {
                info('UPTIME-CHECK: SUCCESS');
            })
            ->onFailure(function () {
                info('UPTIME-CHECK: FAILED');
            });

        $heartbeatUrl = config('uptime-monitor.schedule.uptime_check_heartbeat_url');
        if (! empty($heartbeatUrl)) {
            $uptimeCheckEvent
                ->pingBefore($heartbeatUrl.'/start')
                ->pingOnSuccess($heartbeatUrl)
                ->pingOnFailure($heartbeatUrl.'/fail');
        }

        $applySchedule($uptimeCheckEvent, 0);

        // Maintenance windows update & batched notifications
        $applySchedule(Schedule::command('monitor:update-maintenance-status'), 3);
        $applySchedule(Schedule::job(new SendBatchedNotificationsJob), 2);

        // Heavy aggregation job: calculate stats every 15 minutes
        Schedule::job(new CalculateMonitorStatisticsJob)
            ->everySixHours(5)
            ->withoutOverlapping(10);
    }

    Schedule::command(CheckCertificates::class)->twiceDailyAt(1, 13, 22)->withoutOverlapping();
    Schedule::command(CheckDomainExpiration::class)->twiceDailyAt(1, 13, 37)->withoutOverlapping();
    Schedule::command('uptime:calculate-daily')->everyThreeHours(7)->withoutOverlapping();
    Schedule::command('monitor:update-maintenance-status --cleanup')->everySixHours(12)->withoutOverlapping();
    Schedule::command('monitor:disable-without-subscribers')->dailyAt('00:18');

    // === LARAVEL HORIZON ===
    if (config('queue.default') === 'redis' && config('horizon.enabled', false)) {
        Schedule::command('horizon:snapshot')->everyFiveMinutes();
        Schedule::command('horizon:forget --all')->dailyAt('00:45');
    }
    Schedule::command('queue:prune-batches')->dailyAt('00:25');

    // === LARAVEL TELESCOPE ===
    if (config('telescope.enabled')) {
        Schedule::command('telescope:prune --hours=48')->everyOddHour();
    }

    // === TRACE-REPLAY ===
    if (config('trace-replay.enabled')) {
        Schedule::command('trace-replay:prune --days=30')->daily();
    }

    // === LARAVEL PRUNABLE MODELS ===
    Schedule::command('model:prune')->dailyAt('00:35');
    Schedule::command('model:prune', ['--model' => [HealthCheckResultHistoryItem::class]])->dailyAt('00:40');

    Schedule::command('sitemap:generate')->dailyAt('00:50');

    if (config('database.default') === 'sqlite') {
        Schedule::command('sqlite:optimize')->weeklyOn(0, '2:00');
    }

    // === ANONYMOUS TELEMETRY ===
    if (config('telemetry.enabled')) {
        $frequency = config('telemetry.frequency', 'daily');

        $telemetrySchedule = Schedule::job(new SendTelemetryPingJob);

        match ($frequency) {
            'hourly' => $telemetrySchedule->hourly(),
            'weekly' => $telemetrySchedule->weekly(),
            default => $telemetrySchedule->daily(),
        };
    }

    // === BACKUP DB ===
    if (config('backup.enabled', true)) {
        Schedule::command('backup:clean')->daily()->at('01:00');
        Schedule::command('backup:run')->daily()->at('01:30')
            ->onSuccess(function () {
                info('BACKUP-DB: SUCCESS');
            })
            ->onFailure(function () {
                info('BACKUP-DB: FAILED');
            });
        Schedule::command('backup:monitor')->daily()->at('03:00');
    }

    // === WEEKLY MONITOR REPORT ===
    Schedule::command('reports:send-weekly')
        ->weeklyOn(1, '08:00')
        ->name('send-weekly-monitor-reports')
        ->withoutOverlapping();
});
