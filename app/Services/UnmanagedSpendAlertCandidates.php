<?php

namespace App\Services;

use App\Models\Client;
use App\Models\MarketingAlertRule;
use Carbon\CarbonImmutable;

/**
 * Alerts once per month and currency when too much of a client's ad spend is outside the managed campaigns.
 */
class UnmanagedSpendAlertCandidates
{
    public const SOURCE = 'ad_campaigns';

    public function __construct(private readonly ClientAdCampaignCoverage $coverage) {}

    /**
     * @return list<array{subject_key: string, dedupe_since: string, source: string, observed_on: string, observed_value: float, currency_code: string, message: string}>
     */
    public function build(MarketingAlertRule $rule, Client $client, CarbonImmutable $yesterday): array
    {
        if ($rule->threshold === null) {
            return [];
        }

        $candidates = [];

        foreach ($this->coverage->build($client)['groups'] as $group) {
            if ($group['unmanaged_percent'] === null || $group['unmanaged_percent'] <= (float) $rule->threshold) {
                continue;
            }

            $candidates[] = [
                'subject_key' => 'unmanaged_spend:'.$group['currency_code'],
                'dedupe_since' => $yesterday->startOfMonth()->toDateString(),
                'source' => self::SOURCE,
                'observed_on' => $yesterday->toDateString(),
                'observed_value' => $group['unmanaged_spend'],
                'currency_code' => $group['currency_code'],
                'message' => sprintf(
                    '近 %d 天有 %d 個廣告活動未納管，花費 %s %s，占總花費 %s%%，未計入報表與月預算。',
                    ClientAdCampaignDiscovery::WINDOW_DAYS,
                    $group['unmanaged_count'],
                    $group['currency_code'],
                    number_format($group['unmanaged_spend'], 0),
                    number_format($group['unmanaged_percent'], 1),
                ),
            ];
        }

        return $candidates;
    }
}
