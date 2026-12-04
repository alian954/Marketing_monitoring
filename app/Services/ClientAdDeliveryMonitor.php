<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdCampaign;
use App\Models\ClientAdDeliveryIssue;
use App\Models\SocialEngagementTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reads whether a client's ad accounts, linked campaigns and their ads can deliver, and keeps the open issues.
 *
 * Only campaigns linked to a campaign target that is running today are checked. A platform that cannot be
 * read keeps its previous issues instead of looking recovered.
 */
class ClientAdDeliveryMonitor
{
    private const TIMEZONE = 'Asia/Taipei';

    /** @var array<string, string> */
    private const GOOGLE_ACCOUNT_STATUSES = [
        'SUSPENDED' => '已停權',
        'CANCELED' => '已取消',
        'CLOSED' => '已關閉',
    ];

    /** @var array<string, string> */
    private const GOOGLE_CAMPAIGN_STATUSES = [
        'PAUSED' => '已暫停',
        'REMOVED' => '已移除',
        'ENDED' => '已結束',
        'MISCONFIGURED' => '設定有誤，無法投放',
        'NOT_ELIGIBLE' => '不符投放資格',
    ];

    /** @var array<string, string> */
    private const META_ACCOUNT_STATUSES = [
        '2' => '已停用',
        '3' => '有未付款項',
        '7' => '風險審查中',
        '8' => '付款處理中',
        '9' => '付款寬限期',
        '100' => '即將關閉',
        '101' => '已關閉',
    ];

    /** @var array<string, string> */
    private const META_CAMPAIGN_STATUSES = [
        'PAUSED' => '已暫停',
        'ARCHIVED' => '已封存',
        'DELETED' => '已刪除',
        'WITH_ISSUES' => '有問題，可能無法投放',
    ];

    /** @var array<string, string> */
    private const META_AD_STATUSES = [
        'DISAPPROVED' => '未通過審核',
        'WITH_ISSUES' => '有問題，可能無法投放',
    ];

    public function __construct(
        private readonly ClientAdAccountAccess $accountAccess,
        private readonly GoogleAdsDataApi $googleAdsApi,
        private readonly MetaMarketingDataApi $metaMarketingApi,
        private readonly ClientAdChangeTracker $changeTracker,
    ) {}

    /**
     * @return array{checked: int, failed: int} Platforms checked and failed for this client.
     */
    public function check(Client $client, CarbonImmutable $now): array
    {
        $today = $now->setTimezone(self::TIMEZONE)->toDateString();
        $targets = SocialEngagementTarget::withoutGlobalScopes()
            ->where('client_id', $client->getKey())
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderBy('id')
            ->get();
        $result = ['checked' => 0, 'failed' => 0];

        foreach (ClientAdCampaign::TARGET_COLUMNS as $source => $column) {
            $linkedTargets = $targets
                ->filter(static fn (SocialEngagementTarget $target): bool => preg_match('/^\d{5,32}$/', (string) $target->{$column}) === 1)
                ->keyBy($column);

            if ($linkedTargets->isEmpty()) {
                $this->store($client, $source, [], $now);

                continue;
            }

            try {
                $issues = $source === 'google_ads'
                    ? $this->googleAdsIssues($client, $linkedTargets)
                    : $this->metaMarketingIssues($client, $linkedTargets);
            } catch (GoogleAdsApiException|MetaMarketingApiException|ConnectionException $exception) {
                Log::warning('Ad delivery status could not be read.', [
                    'client_id' => $client->getKey(),
                    'source' => $source,
                    'exception' => $exception::class,
                    'error' => $exception->getMessage(),
                ]);
                $result['failed']++;

                continue;
            }

            $this->store($client, $source, $issues ?? [], $now);
            $result['checked'] += $issues === null ? 0 : 1;
        }

        return $result;
    }

    /**
     * @param  Collection<string, SocialEngagementTarget>  $targets  Keyed by campaign ID.
     * @return list<array{issue_key: string, status: string, target: SocialEngagementTarget|null, message: string}>|null
     */
    private function googleAdsIssues(Client $client, Collection $targets): ?array
    {
        $access = $this->accountAccess->googleAds($client);

        if ($access === null) {
            return null;
        }

        $delivery = $this->googleAdsApi->deliveryStatus(
            $access['access_token'],
            $access['account']->customer_id,
            $access['account']->login_customer_id,
            array_map('strval', $targets->keys()->all()),
        );
        $this->changeTracker->record($client, 'google_ads', $delivery, $targets, now()->toImmutable());

        return [
            ...$this->accountIssues('Google Ads', $delivery['account_status'], self::GOOGLE_ACCOUNT_STATUSES),
            ...$this->campaignIssues('Google Ads', $delivery['campaigns'], $targets, self::GOOGLE_CAMPAIGN_STATUSES),
            ...$this->adIssues('Google Ads', $delivery['ads'], $targets, ['DISAPPROVED' => '未通過審核']),
        ];
    }

    /**
     * @param  Collection<string, SocialEngagementTarget>  $targets  Keyed by campaign ID.
     * @return list<array{issue_key: string, status: string, target: SocialEngagementTarget|null, message: string}>|null
     */
    private function metaMarketingIssues(Client $client, Collection $targets): ?array
    {
        $access = $this->accountAccess->metaMarketing($client);

        if ($access === null) {
            return null;
        }

        $delivery = $this->metaMarketingApi->deliveryStatus(
            $access['access_token'],
            $access['account']->ad_account_id,
            array_map('strval', $targets->keys()->all()),
        );
        $this->changeTracker->record($client, 'meta_marketing', $delivery, $targets, now()->toImmutable());

        return [
            ...$this->accountIssues('Meta', $delivery['account_status'], self::META_ACCOUNT_STATUSES),
            ...$this->campaignIssues('Meta', $delivery['campaigns'], $targets, self::META_CAMPAIGN_STATUSES),
            ...$this->adIssues('Meta', $delivery['ads'], $targets, self::META_AD_STATUSES),
        ];
    }

    /**
     * @param  array<int|string, string>  $labels
     * @return list<array{issue_key: string, status: string, target: null, message: string}>
     */
    private function accountIssues(string $platform, string $status, array $labels): array
    {
        return ! isset($labels[$status]) ? [] : [[
            'issue_key' => 'account:'.$status,
            'status' => $status,
            'target' => null,
            'message' => $platform.' 廣告帳戶'.$labels[$status].'，所有廣告可能無法投放。',
        ]];
    }

    /**
     * @param  list<array{campaign_id: string, campaign_name: string, status: string}>  $campaigns
     * @param  Collection<string, SocialEngagementTarget>  $targets
     * @param  array<string, string>  $labels
     * @return list<array{issue_key: string, status: string, target: SocialEngagementTarget|null, message: string}>
     */
    private function campaignIssues(string $platform, array $campaigns, Collection $targets, array $labels): array
    {
        $issues = [];

        foreach ($campaigns as $campaign) {
            if (isset($labels[$campaign['status']])) {
                $issues[] = [
                    'issue_key' => 'campaign:'.$campaign['campaign_id'].':'.$campaign['status'],
                    'status' => $campaign['status'],
                    'target' => $targets->get($campaign['campaign_id']),
                    'message' => $targets->get($campaign['campaign_id'])?->tag.'｜'.$platform.' 活動「'.mb_substr($campaign['campaign_name'], 0, 150).'」'.$labels[$campaign['status']].'。',
                ];
            }
        }

        return $issues;
    }

    /**
     * @param  list<array{campaign_id: string, ad_id: string, ad_name: string|null, status: string}>  $ads
     * @param  Collection<string, SocialEngagementTarget>  $targets
     * @param  array<string, string>  $labels
     * @return list<array{issue_key: string, status: string, target: SocialEngagementTarget|null, message: string}>
     */
    private function adIssues(string $platform, array $ads, Collection $targets, array $labels): array
    {
        $issues = [];

        foreach ($ads as $ad) {
            $target = $targets->get($ad['campaign_id']);

            if ($target !== null && isset($labels[$ad['status']])) {
                $issues[] = [
                    'issue_key' => 'ad:'.$ad['ad_id'].':'.$ad['status'],
                    'status' => $ad['status'],
                    'target' => $target,
                    'message' => $target->tag.'｜'.$platform.' 廣告「'.mb_substr($ad['ad_name'] ?? $ad['ad_id'], 0, 150).'」'.$labels[$ad['status']].'。',
                ];
            }
        }

        return $issues;
    }

    /**
     * @param  list<array{issue_key: string, status: string, target: SocialEngagementTarget|null, message: string}>  $issues
     */
    private function store(Client $client, string $source, array $issues, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($client, $source, $issues, $now): void {
            $existing = $client->adDeliveryIssues()->where('source', $source)->get()->keyBy('issue_key');

            foreach ($issues as $issue) {
                $values = [
                    'social_engagement_target_id' => $issue['target']?->getKey(),
                    'status' => $issue['status'],
                    'message' => $issue['message'],
                    'last_detected_at' => $now,
                    'resolved_at' => null,
                ];
                $known = $existing->get($issue['issue_key']);

                if ($known instanceof ClientAdDeliveryIssue && $known->resolved_at === null) {
                    $known->update($values);

                    continue;
                }

                $client->adDeliveryIssues()->updateOrCreate(
                    ['source' => $source, 'issue_key' => $issue['issue_key']],
                    $values + ['first_detected_at' => $now],
                );
            }

            $client->adDeliveryIssues()
                ->open()
                ->where('source', $source)
                ->whereNotIn('issue_key', array_column($issues, 'issue_key'))
                ->update(['resolved_at' => $now]);
        });
    }
}
