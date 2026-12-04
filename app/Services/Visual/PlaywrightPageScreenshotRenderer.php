<?php

namespace App\Services\Visual;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Takes screenshots with headless Chromium. The page's own host is pinned to the checked IP, and every
 * other subresource host must resolve only to public addresses.
 */
class PlaywrightPageScreenshotRenderer implements PageScreenshotRenderer
{
    private const TIMEOUT_MILLISECONDS = 25_000;

    public function capture(array $target, string $outputPath, ?string $requiredSelector): array
    {
        $publicIpv4 = collect($target['ips'])->first(static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false);

        if (! is_string($publicIpv4)) {
            throw new ScreenshotException('此網址沒有可用的 IPv4 位址。');
        }

        $process = new Process([
            (string) config('monitoring.dcard_browser_node_binary', 'node'),
            resource_path('js/page-visual-snapshot.mjs'),
            $target['url'],
            $target['host'],
            $publicIpv4,
            $outputPath,
            (string) self::TIMEOUT_MILLISECONDS,
            (string) config('monitoring.dcard_browser_channel', 'chromium'),
            (string) $requiredSelector,
        ], base_path());
        $process->setTimeout((int) ceil(self::TIMEOUT_MILLISECONDS / 1000) + 15);

        try {
            $process->run();
            $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new ScreenshotException('瀏覽器截圖失敗。');
        }

        if (! is_array($result) || isset($result['error']) || ! is_file($outputPath)) {
            throw new ScreenshotException(($result['error'] ?? '') === 'invalid_target' ? '網址無法截圖。' : '頁面無法在時限內載入。');
        }

        return [
            'status' => is_int($result['status'] ?? null) ? $result['status'] : null,
            'selector_found' => is_bool($result['selector_found'] ?? null) ? $result['selector_found'] : null,
            'form_count' => max(0, (int) ($result['form_count'] ?? 0)),
        ];
    }
}
