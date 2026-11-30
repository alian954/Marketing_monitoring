<?php

namespace App\Services;

use App\Models\Client;
use App\Models\MarketingAlertRule;
use Carbon\CarbonImmutable;

/**
 * Alerts when a tracked keyword fell by at least the threshold since the previous week, or disappeared from the results.
 */
class KeywordRankingAlertCandidates
{
    public const SOURCE = 'keyword_ranking';

    private const MAX_AGE_DAYS = 10;

    public function __construct(private readonly ClientKeywordRankingReport $rankingReport) {}

    /**
     * @return list<array{subject_key: string, source: string, observed_on: string, observed_value: float|null, currency_code: null, message: string}>
     */
    public function build(MarketingAlertRule $rule, Client $client, CarbonImmutable $today): array
    {
        if ($rule->threshold === null) {
            return [];
        }

        $candidates = [];

        foreach ($this->rankingReport->build($client, $today->subDays(self::MAX_AGE_DAYS)->toDateString()) as $row) {
            $disappeared = $row['position'] === null && $row['previous_position'] !== null;
            $fell = $row['change'] !== null && -$row['change'] >= (float) $rule->threshold;

            if (! $disappeared && ! $fell) {
                continue;
            }

            $candidates[] = [
                'subject_key' => 'keyword:'.$row['keyword_id'],
                'source' => self::SOURCE,
                'observed_on' => $row['measured_on'],
                'observed_value' => $row['position'],
                'currency_code' => null,
                'message' => $disappeared
                    ? sprintf('關鍵字「%s」本週沒有搜尋曝光，前週平均排名 %s。', $row['keyword'], number_format($row['previous_position'], 1))
                    : sprintf(
                        '關鍵字「%s」平均排名由 %s 下跌到 %s（下跌 %s 名）。',
                        $row['keyword'],
                        number_format($row['previous_position'], 1),
                        number_format($row['position'], 1),
                        number_format(-$row['change'], 1),
                    ),
            ];
        }

        return $candidates;
    }
}
