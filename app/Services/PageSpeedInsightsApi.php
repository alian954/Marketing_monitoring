<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads Core Web Vitals for one URL from the Google PageSpeed Insights API.
 */
class PageSpeedInsightsApi
{
    private const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /**
     * @return array{performance_score: int|null, lcp_ms: int|null, cls: string|null, tbt_ms: int|null, fcp_ms: int|null, field_lcp_ms: int|null, field_cls: string|null, field_inp_ms: int|null, field_category: string|null}
     *
     * @throws RuntimeException When the page could not be measured.
     */
    public function measure(string $url, string $strategy): array
    {
        $query = ['url' => $url, 'strategy' => $strategy, 'category' => 'performance'];
        $apiKey = config('services.pagespeed.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $query['key'] = $apiKey;
        }

        try {
            $response = Http::timeout(90)->connectTimeout(10)->acceptJson()->get(self::ENDPOINT, $query);
        } catch (ConnectionException) {
            throw new RuntimeException('無法連線到 PageSpeed Insights。');
        }

        if (! $response->successful()) {
            $message = $response->json('error.message');

            throw new RuntimeException(mb_substr('PageSpeed Insights 回應 HTTP '.$response->status().(is_string($message) ? '：'.$message : ''), 0, 255));
        }

        $audits = $response->json('lighthouseResult.audits');
        $score = $response->json('lighthouseResult.categories.performance.score');

        if (! is_array($audits)) {
            throw new RuntimeException('PageSpeed Insights 沒有回傳 Lighthouse 結果。');
        }

        $audit = static fn (string $key): ?float => is_numeric($audits[$key]['numericValue'] ?? null) ? (float) $audits[$key]['numericValue'] : null;
        $field = static fn (string $key): ?float => is_numeric($response->json('loadingExperience.metrics.'.$key.'.percentile'))
            ? (float) $response->json('loadingExperience.metrics.'.$key.'.percentile')
            : null;
        $fieldCls = $field('CUMULATIVE_LAYOUT_SHIFT_SCORE');
        $category = $response->json('loadingExperience.overall_category');

        return [
            'performance_score' => is_numeric($score) ? (int) round((float) $score * 100) : null,
            'lcp_ms' => ($value = $audit('largest-contentful-paint')) === null ? null : (int) round($value),
            'cls' => ($value = $audit('cumulative-layout-shift')) === null ? null : number_format($value, 3, '.', ''),
            'tbt_ms' => ($value = $audit('total-blocking-time')) === null ? null : (int) round($value),
            'fcp_ms' => ($value = $audit('first-contentful-paint')) === null ? null : (int) round($value),
            'field_lcp_ms' => ($value = $field('LARGEST_CONTENTFUL_PAINT_MS')) === null ? null : (int) round($value),
            'field_cls' => $fieldCls === null ? null : number_format($fieldCls / 100, 3, '.', ''),
            'field_inp_ms' => ($value = $field('INTERACTION_TO_NEXT_PAINT')) === null ? null : (int) round($value),
            'field_category' => is_string($category) ? mb_substr($category, 0, 20) : null,
        ];
    }
}
