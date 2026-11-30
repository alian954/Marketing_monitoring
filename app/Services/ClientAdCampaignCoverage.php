<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdCampaign;
use App\Models\ClientAdCampaignScan;
use App\Models\SocialEngagementTarget;
use Illuminate\Support\Collection;

/**
 * Compares the campaigns found in a client's ad accounts with the campaign targets that reports are built from.
 */
class ClientAdCampaignCoverage
{
    public const STATUS_MANAGED = 'managed';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_UNMANAGED = 'unmanaged';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_MANAGED => '已納管',
        self::STATUS_IGNORED => '已忽略',
        self::STATUS_UNMANAGED => '未納管',
    ];

    /**
     * @return array{
     *     rows: Collection<int, array{campaign: ClientAdCampaign, status: string, target: SocialEngagementTarget|null, target_ended: bool}>,
     *     groups: array<string, array{currency_code: string, total_spend: float, unmanaged_spend: float, unmanaged_percent: float|null, unmanaged_count: int}>,
     *     scans: Collection<string, ClientAdCampaignScan>
     * }
     */
    public function build(Client $client): array
    {
        $targets = SocialEngagementTarget::withoutGlobalScopes()
            ->where('client_id', $client->getKey())
            ->whereNotNull('starts_on')
            ->whereNotNull('ends_on')
            ->orderByDesc('ends_on')
            ->get();
        $rows = $client->adCampaigns()
            ->where('spend_amount', '>', 0)
            ->orderByDesc('spend_amount')
            ->orderBy('campaign_name')
            ->get()
            ->toBase()
            ->map(fn (ClientAdCampaign $campaign): array => $this->row($campaign, $targets));
        $groups = [];

        foreach ($rows as $row) {
            $currencyCode = $row['campaign']->currency_code;
            $spend = (float) $row['campaign']->spend_amount;
            $groups[$currencyCode] ??= [
                'currency_code' => $currencyCode,
                'total_spend' => 0.0,
                'unmanaged_spend' => 0.0,
                'unmanaged_percent' => null,
                'unmanaged_count' => 0,
            ];
            $groups[$currencyCode]['total_spend'] += $spend;

            if ($row['status'] === self::STATUS_UNMANAGED) {
                $groups[$currencyCode]['unmanaged_spend'] += $spend;
                $groups[$currencyCode]['unmanaged_count']++;
            }
        }

        foreach ($groups as $currencyCode => $group) {
            $groups[$currencyCode]['unmanaged_percent'] = $group['total_spend'] > 0
                ? round($group['unmanaged_spend'] / $group['total_spend'] * 100, 1)
                : null;
        }

        return ['rows' => $rows, 'groups' => $groups, 'scans' => $client->adCampaignScans()->get()->keyBy('source')];
    }

    /**
     * A campaign is managed when a linked target's period overlaps the scan window, because only then is its spend synced.
     *
     * @param  Collection<int, SocialEngagementTarget>  $targets
     * @return array{campaign: ClientAdCampaign, status: string, target: SocialEngagementTarget|null, target_ended: bool}
     */
    private function row(ClientAdCampaign $campaign, Collection $targets): array
    {
        $target = $targets->first(static fn (SocialEngagementTarget $target): bool => (string) $target->{$campaign->targetColumn()} === $campaign->campaign_id
            && $target->starts_on->lessThanOrEqualTo($campaign->spend_to_on)
            && $target->ends_on->greaterThanOrEqualTo($campaign->spend_from_on));

        return [
            'campaign' => $campaign,
            'status' => match (true) {
                $target !== null => self::STATUS_MANAGED,
                $campaign->isIgnored() => self::STATUS_IGNORED,
                default => self::STATUS_UNMANAGED,
            },
            'target' => $target,
            'target_ended' => $target !== null && $target->ends_on->lessThan($campaign->spend_to_on),
        ];
    }
}
