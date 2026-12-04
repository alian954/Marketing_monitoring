<?php

namespace App\Http\Controllers;

use App\Jobs\CaptureMonitorVisualSnapshot;
use App\Models\Monitor;
use App\Models\MonitorVisualSnapshot;
use App\Services\Visual\MonitorVisualChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitorVisualController extends Controller
{
    public function show(Request $request, Monitor $monitor): Response
    {
        $setting = $monitor->visualSetting;
        $snapshots = $monitor->visualSnapshots()->latest('id')->limit(30)->get();

        return response()
            ->view('monitors.visual', [
                'monitor' => $monitor,
                'setting' => $setting,
                'baseline' => $setting?->baseline,
                'latest' => $snapshots->first(static fn (MonitorVisualSnapshot $snapshot): bool => $snapshot->path !== null),
                'snapshots' => $snapshots,
                'canManage' => ! $request->user()?->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Monitor $monitor): RedirectResponse
    {
        $validated = $request->validate([
            'threshold_percent' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'required_selector' => ['nullable', 'string', 'max:255', 'regex:/^[^<>{}]+$/'],
        ], [
            'threshold_percent.required' => '請輸入變更門檻。',
            'threshold_percent.numeric' => '變更門檻必須是數字。',
            'threshold_percent.min' => '變更門檻至少 0.5%。',
            'threshold_percent.max' => '變更門檻不可超過 100%。',
            'required_selector.max' => '必要元素選擇器不得超過 255 個字。',
            'required_selector.regex' => '必要元素選擇器格式無效。',
        ]);
        $selector = trim((string) ($validated['required_selector'] ?? ''));

        $monitor->visualSetting()->updateOrCreate([], [
            'enabled' => $request->boolean('enabled'),
            'threshold_percent' => $validated['threshold_percent'],
            'required_selector' => $selector === '' ? null : $selector,
        ]);

        return redirect()->route('monitors.visual.show', $monitor)->with('status', '已更新視覺監測設定。');
    }

    public function capture(Monitor $monitor): RedirectResponse
    {
        abort_unless($monitor->visualSetting !== null, 404);

        CaptureMonitorVisualSnapshot::dispatch((int) $monitor->getKey());

        return redirect()->route('monitors.visual.show', $monitor)->with('status', '已排入截圖，約 30 秒後重新整理即可看到結果。');
    }

    public function acceptBaseline(Monitor $monitor, int $snapshot): RedirectResponse
    {
        $setting = $monitor->visualSetting;
        $visualSnapshot = $monitor->visualSnapshots()->whereNotNull('path')->findOrFail($snapshot);
        abort_unless($setting !== null, 404);

        $setting->forceFill(['baseline_snapshot_id' => $visualSnapshot->getKey()])->save();

        return redirect()->route('monitors.visual.show', $monitor)->with('status', '已設為新的基準畫面。');
    }

    public function image(Monitor $monitor, int $snapshot, string $variant): StreamedResponse
    {
        $visualSnapshot = $monitor->visualSnapshots()->findOrFail($snapshot);
        $path = $variant === 'diff' ? $visualSnapshot->diff_path : $visualSnapshot->path;
        abort_unless(is_string($path) && Storage::disk(MonitorVisualChecker::DISK)->exists($path), 404);

        return Storage::disk(MonitorVisualChecker::DISK)->response($path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
