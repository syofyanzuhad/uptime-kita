<?php

namespace App\Services;

use App\Models\MonitorHistory;
use App\Models\MonitorPerformanceHourly;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MonitorPerformanceService
{
    /**
     * Update hourly performance metrics for a monitor.
     * Optimized to avoid expensive database scans on every ping.
     */
    public function updateHourlyMetrics(int $monitorId, ?int $responseTime, bool $isSuccess): void
    {
        $hour = Carbon::now()->startOfHour()->format('Y-m-d H:i:s');
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $successInc = $isSuccess ? 1 : 0;
        $failureInc = $isSuccess ? 0 : 1;
        $shouldUpdateAvg = $isSuccess && $responseTime !== null;
        $initialAvg = $shouldUpdateAvg ? (float) $responseTime : null;

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if ($shouldUpdateAvg) {
                // Assign avg_response_time before incrementing success_count because MySQL evaluates SET left-to-right.
                DB::statement(
                    'INSERT INTO monitor_performance_hourly (monitor_id, hour, avg_response_time, success_count, failure_count, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        avg_response_time = CASE
                            WHEN avg_response_time IS NULL OR success_count = 0 THEN ?
                            ELSE ((avg_response_time * success_count) + ?) / (success_count + 1)
                        END,
                        success_count = success_count + ?,
                        failure_count = failure_count + ?,
                        updated_at = ?',
                    [
                        $monitorId,
                        $hour,
                        $initialAvg,
                        $successInc,
                        $failureInc,
                        $now,
                        $now,
                        $initialAvg,
                        $initialAvg,
                        $successInc,
                        $failureInc,
                        $now,
                    ]
                );
            } else {
                DB::statement(
                    'INSERT INTO monitor_performance_hourly (monitor_id, hour, avg_response_time, success_count, failure_count, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        success_count = success_count + ?,
                        failure_count = failure_count + ?,
                        updated_at = ?',
                    [
                        $monitorId,
                        $hour,
                        $initialAvg,
                        $successInc,
                        $failureInc,
                        $now,
                        $now,
                        $successInc,
                        $failureInc,
                        $now,
                    ]
                );
            }

            return;
        }

        if ($shouldUpdateAvg) {
            DB::statement(
                'INSERT INTO monitor_performance_hourly (monitor_id, hour, avg_response_time, success_count, failure_count, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON CONFLICT (monitor_id, hour) DO UPDATE SET
                    avg_response_time = CASE
                        WHEN monitor_performance_hourly.avg_response_time IS NULL OR monitor_performance_hourly.success_count = 0 THEN ?
                        ELSE ((monitor_performance_hourly.avg_response_time * monitor_performance_hourly.success_count) + ?) / (monitor_performance_hourly.success_count + 1.0)
                    END,
                    success_count = monitor_performance_hourly.success_count + ?,
                    failure_count = monitor_performance_hourly.failure_count + ?,
                    updated_at = ?',
                [
                    $monitorId,
                    $hour,
                    $initialAvg,
                    $successInc,
                    $failureInc,
                    $now,
                    $now,
                    $initialAvg,
                    $initialAvg,
                    $successInc,
                    $failureInc,
                    $now,
                ]
            );
        } else {
            DB::statement(
                'INSERT INTO monitor_performance_hourly (monitor_id, hour, avg_response_time, success_count, failure_count, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON CONFLICT (monitor_id, hour) DO UPDATE SET
                    success_count = monitor_performance_hourly.success_count + ?,
                    failure_count = monitor_performance_hourly.failure_count + ?,
                    updated_at = ?',
                [
                    $monitorId,
                    $hour,
                    $initialAvg,
                    $successInc,
                    $failureInc,
                    $now,
                    $now,
                    $successInc,
                    $failureInc,
                    $now,
                ]
            );
        }
    }

    /**
     * Update response time metrics for the hourly performance record.
     *
     * @deprecated Expensive - moved to running average in updateHourlyMetrics
     */
    protected function updateResponseTimeMetrics(MonitorPerformanceHourly $performance, int $responseTime): void
    {
        // Deprecated to save CPU resources
    }

    /**
     * Calculate percentile from sorted array.
     */
    protected function calculatePercentile(array $sortedArray, int $percentile): float
    {
        $count = count($sortedArray);
        $index = ($percentile / 100) * ($count - 1);

        if (floor($index) == $index) {
            return $sortedArray[$index];
        }

        $lower = floor($index);
        $upper = ceil($index);
        $weight = $index - $lower;

        return $sortedArray[$lower] * (1 - $weight) + $sortedArray[$upper] * $weight;
    }

    /**
     * Aggregate daily performance metrics for a monitor.
     */
    public function aggregateDailyMetrics(int $monitorId, string $date): array
    {
        $startDate = Carbon::parse($date)->startOfDay();
        $endDate = $startDate->copy()->endOfDay();

        // Use created_at instead of checked_at for consistency with the main job
        // and because some records have null checked_at values
        $result = MonitorHistory::where('monitor_id', $monitorId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('
                COUNT(*) as total_checks,
                SUM(CASE WHEN uptime_status = "down" THEN 1 ELSE 0 END) as failed_checks,
                AVG(CASE WHEN uptime_status = "up" AND response_time IS NOT NULL THEN response_time ELSE NULL END) as avg_response_time,
                MIN(CASE WHEN uptime_status = "up" AND response_time IS NOT NULL THEN response_time ELSE NULL END) as min_response_time,
                MAX(CASE WHEN uptime_status = "up" AND response_time IS NOT NULL THEN response_time ELSE NULL END) as max_response_time
            ')
            ->first();

        return [
            'avg_response_time' => $result->avg_response_time ? round($result->avg_response_time) : null,
            'min_response_time' => $result->min_response_time,
            'max_response_time' => $result->max_response_time,
            'total_checks' => $result->total_checks ?? 0,
            'failed_checks' => $result->failed_checks ?? 0,
        ];
    }

    /**
     * Get response time statistics for a monitor in a date range.
     */
    public function getResponseTimeStats(int $monitorId, Carbon $startDate, Carbon $endDate): array
    {
        $histories = MonitorHistory::where('monitor_id', $monitorId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('response_time')
            ->where('uptime_status', 'up')
            ->pluck('response_time')
            ->filter()
            ->toArray();

        if (empty($histories)) {
            return [
                'avg' => 0,
                'min' => 0,
                'max' => 0,
            ];
        }

        return [
            'avg' => round(array_sum($histories) / count($histories)),
            'min' => min($histories),
            'max' => max($histories),
        ];
    }
}
