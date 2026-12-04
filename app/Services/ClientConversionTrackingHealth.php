<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Incident;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Checks whether a client's conversions are still being measured: tracking tags on monitored pages,
 * UTM parameters surviving redirects, conversions that suddenly stop or drop while spend continues,
 * platform conversions against GA4 key events, and how fresh the synced data is.
 */
class ClientConversionTrackingHealth
{
    public const STATUS_OK = 'ok';

    public const STATUS_WARNING = 'warning';

    public const STATUS_CRITICAL = 'critical';

    public const STATUS_UNKNOWN = 'unknown';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_OK => '正常',
        self::STATUS_WARNING => '需注意',
        self::STATUS_CRITICAL => '異常',
        self::STATUS_UNKNOWN => '無法判斷',
    ];

    private const LOOKBACK_DAYS = 28;

    private const RECENT_DAYS = 7;

    private const STOPPED_DAYS = 3;

    private const TIMEZONE = 'Asia/Taipei';

    public function __construct(private readonly ClientCrossPlatformReport $crossPlatformReport) {}

    /**
     * @return array{
     *     period: array{from: string, to: string},
     *     overall: string,
     *     checks: list<array{key: string, label: string, status: string, message: string}>,
     *     daily: list<array{date: string, spend: float, conversions: float}>
     * }
     */
    public function evaluate(Client $client, User $user, CarbonImmutable $now): array
    {
        $toOn = $now->setTimezone(self::TIMEZONE)->subDay()->toDateString();
        $fromOn = $now->setTimezone(self::TIMEZONE)->subDays(self::LOOKBACK_DAYS)->toDateString();
        $report = $this->crossPlatformReport->build($client, $user, ['from' => $fromOn, 'to' => $toOn]);
        $overview = $report['overview'];
        $daily = array_map(static fn (array $day): array => [
            'date' => (string) $day['date'],
            'spend' => array_sum(array_map(
                static fn (string $key): float => (float) $day[$key],
                array_filter(array_keys($day), static fn (string $key): bool => str_ends_with($key, '_spend')),
            )),
            'conversions' => (float) ($day['conversions'] ?? 0),
        ], $overview['daily']);

        $checks = [
            $this->incidentCheck($client, 'tracking_tags', '網站追蹤碼', '受監測頁面的追蹤碼都有偵測到。', '頁面缺少追蹤碼', '尚未設定追蹤碼檢查。請在監測項目設定「預期追蹤碼」。'),
            $this->incidentCheck($client, 'utm_lost', 'UTM 參數保留', '重新導向後 UTM 參數都有保留。', '重新導向後 UTM 參數遺失', null),
            $this->stoppedCheck($daily),
            $this->dropCheck($daily),
            $this->ga4AlignmentCheck($overview['attribution'], $daily),
            $this->freshnessCheck($overview['coverage']),
        ];
        $statuses = array_column($checks, 'status');

        return [
            'period' => ['from' => $fromOn, 'to' => $toOn],
            'overall' => match (true) {
                in_array(self::STATUS_CRITICAL, $statuses, true) => self::STATUS_CRITICAL,
                in_array(self::STATUS_WARNING, $statuses, true) => self::STATUS_WARNING,
                in_array(self::STATUS_OK, $statuses, true) => self::STATUS_OK,
                default => self::STATUS_UNKNOWN,
            },
            'checks' => $checks,
            'daily' => $daily,
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, message: string}
     */
    private function incidentCheck(Client $client, string $ruleKey, string $label, string $okMessage, string $problem, ?string $notConfiguredMessage): array
    {
        $monitors = $client->monitors();
        $openIncidents = Incident::query()
            ->whereIn('monitor_id', $client->monitors()->select('id'))
            ->where('rule_key', $ruleKey)
            ->where('state', Incident::STATE_OPEN)
            ->with('monitor:id,name,url')
            ->limit(5)
            ->get();

        if ($openIncidents->isNotEmpty()) {
            return [
                'key' => $ruleKey,
                'label' => $label,
                'status' => self::STATUS_CRITICAL,
                'message' => $problem.'：'.$openIncidents->map(static fn (Incident $incident): string => (string) ($incident->monitor?->name ?: $incident->monitor?->url))->implode('、').'。',
            ];
        }

        if ($notConfiguredMessage !== null && ! $monitors->whereNotNull('expected_tracking_tags')->where('expected_tracking_tags', '!=', '[]')->exists()) {
            return ['key' => $ruleKey, 'label' => $label, 'status' => self::STATUS_UNKNOWN, 'message' => $notConfiguredMessage];
        }

        if (! $client->monitors()->exists()) {
            return ['key' => $ruleKey, 'label' => $label, 'status' => self::STATUS_UNKNOWN, 'message' => '此客戶沒有網站監測項目。'];
        }

        return ['key' => $ruleKey, 'label' => $label, 'status' => self::STATUS_OK, 'message' => $okMessage];
    }

    /**
     * @param  list<array{date: string, spend: float, conversions: float}>  $daily
     * @return array{key: string, label: string, status: string, message: string}
     */
    private function stoppedCheck(array $daily): array
    {
        $check = ['key' => 'conversions_stopped', 'label' => '轉換是否停止回傳'];
        $recent = array_slice($daily, -self::STOPPED_DAYS);
        $earlier = array_slice($daily, 0, -self::STOPPED_DAYS);
        $earlierConversions = array_sum(array_column($earlier, 'conversions'));

        if ($daily === [] || array_sum(array_column($daily, 'spend')) <= 0) {
            return $check + ['status' => self::STATUS_UNKNOWN, 'message' => '近 '.self::LOOKBACK_DAYS.' 天沒有廣告花費資料。'];
        }

        $recentSpend = array_sum(array_column($recent, 'spend'));
        $recentConversions = array_sum(array_column($recent, 'conversions'));

        if ($recentSpend > 0 && $recentConversions <= 0 && $earlierConversions >= 5) {
            return $check + [
                'status' => self::STATUS_CRITICAL,
                'message' => '最近 '.self::STOPPED_DAYS.' 天仍有花費，但平台回報的轉換為 0；之前 '.count($earlier).' 天共有 '.$this->number($earlierConversions).' 次轉換。請檢查轉換追蹤碼、事件設定或網站表單是否故障。',
            ];
        }

        return $check + ['status' => self::STATUS_OK, 'message' => '最近 '.self::STOPPED_DAYS.' 天仍有轉換回傳。'];
    }

    /**
     * @param  list<array{date: string, spend: float, conversions: float}>  $daily
     * @return array{key: string, label: string, status: string, message: string}
     */
    private function dropCheck(array $daily): array
    {
        $check = ['key' => 'conversions_drop', 'label' => '轉換是否驟降'];
        $recent = array_slice($daily, -self::RECENT_DAYS);
        $baseline = array_slice($daily, 0, -self::RECENT_DAYS);

        if (count($baseline) === 0 || array_sum(array_column($baseline, 'conversions')) < 5) {
            return $check + ['status' => self::STATUS_UNKNOWN, 'message' => '先前的轉換數太少，無法比較。'];
        }

        $baselineConversionsPerDay = array_sum(array_column($baseline, 'conversions')) / count($baseline);
        $baselineSpendPerDay = array_sum(array_column($baseline, 'spend')) / count($baseline);
        $recentConversionsPerDay = array_sum(array_column($recent, 'conversions')) / max(1, count($recent));
        $recentSpendPerDay = array_sum(array_column($recent, 'spend')) / max(1, count($recent));
        $conversionChange = ($recentConversionsPerDay - $baselineConversionsPerDay) / $baselineConversionsPerDay;
        $spendRatio = $baselineSpendPerDay > 0 ? $recentSpendPerDay / $baselineSpendPerDay : 0.0;

        if ($conversionChange <= -0.5 && $spendRatio >= 0.7) {
            return $check + [
                'status' => self::STATUS_WARNING,
                'message' => '近 '.self::RECENT_DAYS.' 天每日轉換比先前平均減少 '.round(abs($conversionChange) * 100).'%，但花費維持在先前的 '.round($spendRatio * 100).'%。可能是追蹤異常，也可能是成效下滑。',
            ];
        }

        return $check + ['status' => self::STATUS_OK, 'message' => '近 '.self::RECENT_DAYS.' 天的轉換量沒有明顯驟降。'];
    }

    /**
     * @param  array{platform_conversions: float, ga4_key_events: float|null, ratio: float|null, status: string}  $attribution
     * @param  list<array{date: string, spend: float, conversions: float}>  $daily
     * @return array{key: string, label: string, status: string, message: string}
     */
    private function ga4AlignmentCheck(array $attribution, array $daily): array
    {
        $check = ['key' => 'ga4_alignment', 'label' => '廣告平台與 GA4 差異'];
        $hasSpend = array_sum(array_column($daily, 'spend')) > 0;

        return $check + match ($attribution['status']) {
            'ga4_unavailable' => [
                'status' => $hasSpend ? self::STATUS_WARNING : self::STATUS_UNKNOWN,
                'message' => '沒有 GA4 資料，無法交叉比對轉換。請確認活動已對應 GA4 資源並完成同步。',
            ],
            'ga4_zero' => [
                'status' => $attribution['platform_conversions'] > 0 ? self::STATUS_CRITICAL : self::STATUS_UNKNOWN,
                'message' => $attribution['platform_conversions'] > 0
                    ? '廣告平台回報 '.$this->number($attribution['platform_conversions']).' 次轉換，GA4 主要事件卻是 0。GA4 事件可能沒有觸發或未設為主要事件。'
                    : '廣告平台與 GA4 都沒有轉換。',
            ],
            'platform_higher' => [
                'status' => self::STATUS_WARNING,
                'message' => '廣告平台轉換是 GA4 主要事件的 '.$attribution['ratio'].' 倍。平台歸因視窗較寬屬常見現象，差距過大時請檢查是否重複計算。',
            ],
            'platform_lower' => [
                'status' => self::STATUS_WARNING,
                'message' => '廣告平台轉換只有 GA4 主要事件的 '.$attribution['ratio'].' 倍。平台像素或轉換 API 可能漏記。',
            ],
            default => [
                'status' => self::STATUS_OK,
                'message' => '廣告平台轉換與 GA4 主要事件相差在 20% 以內（'.$attribution['ratio'].' 倍）。',
            ],
        };
    }

    /**
     * @param  array<string, array{label: string, configured_campaigns: int, campaigns_with_data: int, stale_campaigns: int, unavailable_campaigns: int, duplicate_mappings_excluded: int}>  $coverage
     * @return array{key: string, label: string, status: string, message: string}
     */
    private function freshnessCheck(array $coverage): array
    {
        $check = ['key' => 'sync_freshness', 'label' => '資料同步狀態'];
        $problems = [];
        $configured = 0;

        foreach ($coverage as $source) {
            $configured += $source['configured_campaigns'];

            if ($source['stale_campaigns'] > 0) {
                $problems[] = $source['label'].' 有 '.$source['stale_campaigns'].' 個活動資料過期';
            }

            if ($source['unavailable_campaigns'] > 0) {
                $problems[] = $source['label'].' 有 '.$source['unavailable_campaigns'].' 個活動無法讀取';
            }
        }

        if ($configured === 0) {
            return $check + ['status' => self::STATUS_UNKNOWN, 'message' => '此期間沒有已對應平台的活動。'];
        }

        return $check + ($problems === []
            ? ['status' => self::STATUS_OK, 'message' => '已對應的活動資料都在同步期限內。']
            : ['status' => self::STATUS_WARNING, 'message' => implode('；', $problems).'。']);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }
}
