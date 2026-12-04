<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Models\Organization;
use App\Services\PageSpeedInsightsApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

#[Signature('web-vitals:collect {--monitor= : 只檢測指定的監測項目 ID}')]
#[Description('以 PageSpeed Insights 檢測客戶監測頁面的 Core Web Vitals（行動版）。')]
class CollectWebVitals extends Command
{
    private const STRATEGY = 'mobile';

    private const REMEASURE_AFTER_DAYS = 6;

    public function handle(PageSpeedInsightsApi $api): int
    {
        $limit = max(1, (int) config('services.pagespeed.max_monitors_per_run'));
        $monitorId = $this->option('monitor');
        $monitors = Monitor::withoutGlobalScopes()
            ->where('enabled', true)
            ->whereNotNull('client_id')
            ->whereNotNull('user_id')
            ->when(is_numeric($monitorId), static fn ($query) => $query->whereKey((int) $monitorId))
            ->when(! is_numeric($monitorId), fn ($query) => $query->whereNotExists(static fn ($subquery) => $subquery
                ->select(DB::raw(1))
                ->from('monitor_web_vitals')
                ->whereColumn('monitor_web_vitals.monitor_id', 'monitors.id')
                ->where('monitor_web_vitals.measured_at', '>=', now()->subDays(self::REMEASURE_AFTER_DAYS))))
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'url', 'user_id']);
        $measured = 0;
        $failed = 0;

        foreach ($monitors as $monitor) {
            if (! Organization::isAccessibleForOwner((int) $monitor->user_id)) {
                continue;
            }

            try {
                $values = $api->measure($monitor->url, self::STRATEGY);
                $monitor->webVitals()->create($values + ['strategy' => self::STRATEGY, 'measured_at' => now()]);
                $measured++;
            } catch (RuntimeException $exception) {
                $monitor->webVitals()->create(['strategy' => self::STRATEGY, 'error' => mb_substr($exception->getMessage(), 0, 255), 'measured_at' => now()]);
                $failed++;
            }
        }

        $this->info("已檢測 {$measured} 個頁面，{$failed} 個失敗。");

        return self::SUCCESS;
    }
}
