<?php

namespace App\Services;

use App\Models\ClientContract;
use App\Models\ClientReportShare;
use App\Models\ClientReportSnapshot;
use Carbon\CarbonImmutable;

/**
 * Compares what a contract includes each month with the work delivered: hours logged on tasks completed in the
 * month and report snapshots saved for the client.
 */
class ClientContractUsage
{
    /**
     * @return array{month: string, hours_used: float, hours_included: float|null, hours_percent: int|null, reports_delivered: int, reports_included: int|null, completed_tasks: int}
     */
    public function forMonth(ClientContract $contract, CarbonImmutable $month): array
    {
        $startUtc = $month->setTimezone('Asia/Taipei')->startOfMonth()->utc();
        $endUtc = $month->setTimezone('Asia/Taipei')->startOfMonth()->addMonth()->utc();
        $completedTasks = $contract->client->tasks()
            ->where('completed_at', '>=', $startUtc)
            ->where('completed_at', '<', $endUtc);
        $hoursUsed = round(((int) (clone $completedTasks)->sum('time_spent_minutes')) / 60, 2);
        $hoursIncluded = $contract->monthly_service_hours === null ? null : (float) $contract->monthly_service_hours;

        return [
            'month' => $month->setTimezone('Asia/Taipei')->format('Y-m'),
            'hours_used' => $hoursUsed,
            'hours_included' => $hoursIncluded,
            'hours_percent' => $hoursIncluded !== null && $hoursIncluded > 0 ? (int) round($hoursUsed / $hoursIncluded * 100) : null,
            'reports_delivered' => ClientReportSnapshot::query()
                ->whereIn('client_report_share_id', ClientReportShare::withoutGlobalScopes()->where('client_id', $contract->client_id)->select('id'))
                ->where('created_at', '>=', $startUtc)
                ->where('created_at', '<', $endUtc)
                ->count(),
            'reports_included' => $contract->monthly_report_count,
            'completed_tasks' => $completedTasks->count(),
        ];
    }
}
