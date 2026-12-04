<?php

namespace App\Console\Commands;

use App\Jobs\CaptureMonitorVisualSnapshot;
use App\Models\Monitor;
use App\Models\MonitorVisualSetting;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('visual-snapshots:capture')]
#[Description('每天為啟用視覺監測的頁面截圖，與基準畫面比對並檢查必要元素。')]
class CaptureVisualSnapshots extends Command
{
    public function handle(): int
    {
        $queued = 0;

        MonitorVisualSetting::query()
            ->where('enabled', true)
            ->with(['monitor' => static fn ($query) => $query->withoutGlobalScopes()->select(['id', 'user_id', 'enabled'])])
            ->chunkById(100, function ($settings) use (&$queued): void {
                foreach ($settings as $setting) {
                    $monitor = $setting->monitor;

                    if (! $monitor instanceof Monitor || ! $monitor->enabled || ! Organization::isAccessibleForOwner($monitor->user_id === null ? null : (int) $monitor->user_id)) {
                        continue;
                    }

                    CaptureMonitorVisualSnapshot::dispatch((int) $monitor->getKey());
                    $queued++;
                }
            });

        $this->info("已排入 {$queued} 個頁面的視覺檢查。");

        return self::SUCCESS;
    }
}
