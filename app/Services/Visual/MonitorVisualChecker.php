<?php

namespace App\Services\Visual;

use App\Mail\NotificationMessage;
use App\Models\Client;
use App\Models\Monitor;
use App\Models\MonitorVisualSetting;
use App\Models\MonitorVisualSnapshot;
use App\Models\User;
use App\Services\Probe\ProbeException;
use App\Services\Probe\UrlSafetyPolicy;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Screenshots a monitored page, compares it with the approved baseline, checks that a required element such
 * as the lead form is still visible, and alerts once when the page starts to look different.
 */
class MonitorVisualChecker
{
    public const DISK = 'local';

    private const KEEP_SNAPSHOTS = 30;

    public function __construct(
        private readonly UrlSafetyPolicy $urlPolicy,
        private readonly PageScreenshotRenderer $renderer,
        private readonly ScreenshotDiffer $differ,
        private readonly WebhookDispatcher $webhooks,
    ) {}

    public function check(Monitor $monitor, MonitorVisualSetting $setting): MonitorVisualSnapshot
    {
        $previous = $monitor->visualSnapshots()->latest('id')->first();
        $temporaryPath = tempnam(sys_get_temp_dir(), 'visual-').'.png';

        try {
            $target = $this->urlPolicy->validateAndResolve($monitor->url);
            $result = $this->renderer->capture($target, $temporaryPath, $setting->required_selector);
            $png = (string) file_get_contents($temporaryPath);
        } catch (ProbeException|ScreenshotException $exception) {
            return $monitor->visualSnapshots()->create([
                'status' => MonitorVisualSnapshot::STATUS_FAILED,
                'error' => mb_substr($exception->getMessage(), 0, 255),
                'captured_at' => now(),
            ]);
        } finally {
            @unlink($temporaryPath);
        }

        $image = @imagecreatefromstring($png);
        $path = $this->store($monitor, $png);
        $baseline = $setting->baseline;
        $attributes = [
            'path' => $path,
            'width' => $image === false ? null : imagesx($image),
            'height' => $image === false ? null : imagesy($image),
            'selector_found' => $result['selector_found'],
            'form_count' => $result['form_count'],
            'http_status' => $result['status'],
            'captured_at' => now(),
        ];

        if (! $baseline instanceof MonitorVisualSnapshot || $baseline->path === null || ! Storage::disk(self::DISK)->exists($baseline->path)) {
            $snapshot = $monitor->visualSnapshots()->create($attributes + ['status' => MonitorVisualSnapshot::STATUS_BASELINE]);
            $setting->forceFill(['baseline_snapshot_id' => $snapshot->getKey()])->save();
        } else {
            try {
                $comparison = $this->differ->compare((string) Storage::disk(self::DISK)->get($baseline->path), $png);
            } catch (ScreenshotException $exception) {
                return $monitor->visualSnapshots()->create($attributes + ['status' => MonitorVisualSnapshot::STATUS_FAILED, 'error' => $exception->getMessage()]);
            }

            $isChanged = $comparison['difference_percent'] >= (float) $setting->threshold_percent;
            $snapshot = $monitor->visualSnapshots()->create($attributes + [
                'status' => $isChanged ? MonitorVisualSnapshot::STATUS_CHANGED : MonitorVisualSnapshot::STATUS_UNCHANGED,
                'difference_percent' => $comparison['difference_percent'],
                'diff_path' => $isChanged ? $this->store($monitor, $comparison['diff_png'], 'diff-') : null,
            ]);
        }

        $this->alertOnNewProblems($monitor, $setting, $snapshot, $previous);
        $this->prune($monitor, $setting);

        return $snapshot;
    }

    private function store(Monitor $monitor, string $png, string $prefix = ''): string
    {
        $path = 'visual-snapshots/'.$monitor->getKey().'/'.$prefix.now()->format('YmdHis').'-'.Str::random(8).'.png';
        Storage::disk(self::DISK)->put($path, $png);

        return $path;
    }

    private function alertOnNewProblems(Monitor $monitor, MonitorVisualSetting $setting, MonitorVisualSnapshot $snapshot, ?MonitorVisualSnapshot $previous): void
    {
        $problems = [];

        if ($snapshot->status === MonitorVisualSnapshot::STATUS_CHANGED && $previous?->status !== MonitorVisualSnapshot::STATUS_CHANGED) {
            $problems[] = '畫面與基準相差 '.$snapshot->difference_percent.'%（門檻 '.$setting->threshold_percent.'%）。';
        }

        if ($snapshot->selector_found === false && $previous?->selector_found !== false) {
            $problems[] = '找不到必要元素「'.$setting->required_selector.'」，表單或按鈕可能消失或被隱藏。';
        }

        if ($problems === []) {
            return;
        }

        $ownerEmail = $monitor->user_id === null ? null : User::query()->whereKey($monitor->user_id)->value('email');
        $recipients = collect([$monitor->notification_email, $ownerEmail])->filter()->unique()->values()->all();
        $clientName = $monitor->client_id === null ? null : Client::withoutGlobalScopes()->whereKey($monitor->client_id)->value('name');

        try {
            if ($recipients !== []) {
                Mail::to($recipients)->send(new NotificationMessage(
                    subjectLine: '[畫面變更] '.($monitor->name ?: $monitor->url),
                    heading: ($clientName === null ? '' : $clientName.'｜').($monitor->name ?: $monitor->url).' 的畫面有變化',
                    lines: [...$problems, '網址：'.$monitor->url, '若是預期中的改版，請在視覺監測頁設為新基準。'],
                    actionUrl: route('monitors.visual.show', $monitor),
                    actionLabel: '查看截圖比對',
                ));
            }
        } catch (Throwable $exception) {
            Log::warning('Visual change alert could not be sent.', ['monitor_id' => $monitor->getKey(), 'exception' => $exception::class]);
        }

        $this->webhooks->dispatch($monitor->user_id === null ? null : (int) $monitor->user_id, 'visual_change.detected', [
            'monitor' => ['id' => $monitor->getKey(), 'name' => $monitor->name, 'url' => $monitor->url],
            'difference_percent' => $snapshot->difference_percent === null ? null : (float) $snapshot->difference_percent,
            'required_selector_found' => $snapshot->selector_found,
            'problems' => $problems,
            'url' => route('monitors.visual.show', $monitor),
        ]);
    }

    private function prune(Monitor $monitor, MonitorVisualSetting $setting): void
    {
        $stale = $monitor->visualSnapshots()
            ->whereKeyNot((int) $setting->baseline_snapshot_id)
            ->orderByDesc('id')
            ->skip(self::KEEP_SNAPSHOTS)
            ->take(500)
            ->get();

        foreach ($stale as $snapshot) {
            Storage::disk(self::DISK)->delete(array_filter([$snapshot->path, $snapshot->diff_path]));
            $snapshot->delete();
        }
    }
}
