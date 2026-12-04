<?php

namespace App\Jobs;

use App\Models\Monitor;
use App\Models\MonitorVisualSetting;
use App\Services\Visual\MonitorVisualChecker;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CaptureMonitorVisualSnapshot implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $monitorId) {}

    public function uniqueId(): string
    {
        return (string) $this->monitorId;
    }

    public function handle(MonitorVisualChecker $checker): void
    {
        $monitor = Monitor::withoutGlobalScopes()->find($this->monitorId);
        $setting = $monitor === null ? null : MonitorVisualSetting::query()->where('monitor_id', $monitor->getKey())->first();

        if ($monitor instanceof Monitor && $setting instanceof MonitorVisualSetting) {
            $checker->check($monitor, $setting);
        }
    }
}
