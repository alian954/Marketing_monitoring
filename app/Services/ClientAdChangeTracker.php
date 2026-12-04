<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdCampaignState;
use App\Models\ClientAdChangeLog;
use App\Models\SocialEngagementTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compares the account status and linked campaigns read by each delivery check with the previous read,
 * and logs status, name and budget changes made on the ad platform.
 *
 * The first read of a subject only stores its state, so connecting an account never floods the log.
 */
class ClientAdChangeTracker
{
    /** @var array<string, string> */
    private const STATUS_LABELS = [
        'ENABLED' => '正常',
        'ELIGIBLE' => '可投放',
        'ACTIVE' => '投放中',
        'PAUSED' => '已暫停',
        'CAMPAIGN_PAUSED' => '已暫停',
        'REMOVED' => '已移除',
        'DELETED' => '已刪除',
        'ARCHIVED' => '已封存',
        'ENDED' => '已結束',
        'PENDING' => '尚未開始',
        'LIMITED' => '投放受限',
        'LEARNING' => '學習中',
        'NOT_ELIGIBLE' => '不符投放資格',
        'MISCONFIGURED' => '設定有誤',
        'WITH_ISSUES' => '有問題',
        'IN_PROCESS' => '處理中',
        'SUSPENDED' => '已停權',
        'CANCELED' => '已取消',
        'CLOSED' => '已關閉',
    ];

    /** @var array<string, string> */
    private const META_ACCOUNT_STATUS_LABELS = [
        '1' => '正常',
        '2' => '已停用',
        '3' => '有未付款項',
        '7' => '風險審查中',
        '8' => '付款處理中',
        '9' => '付款寬限期',
        '100' => '即將關閉',
        '101' => '已關閉',
    ];

    /**
     * @param  array{account_status: string, campaigns: list<array{campaign_id: string, campaign_name: string, status: string, budget_amount?: string|null, budget_type?: string|null}>}  $delivery
     * @param  Collection<string, SocialEngagementTarget>  $targets  Keyed by campaign ID.
     * @return int The number of changes logged.
     */
    public function record(Client $client, string $source, array $delivery, Collection $targets, CarbonImmutable $now): int
    {
        $subjects = [[
            'key' => 'account',
            'name' => '廣告帳戶',
            'status' => $delivery['account_status'],
            'budget_amount' => null,
            'budget_type' => null,
            'target' => null,
        ]];

        foreach ($delivery['campaigns'] as $campaign) {
            if ($campaign['campaign_id'] === '') {
                continue;
            }

            $subjects[] = [
                'key' => 'campaign:'.$campaign['campaign_id'],
                'name' => mb_substr($campaign['campaign_name'], 0, 255),
                'status' => $campaign['status'],
                'budget_amount' => $campaign['budget_amount'] ?? null,
                'budget_type' => $campaign['budget_type'] ?? null,
                'target' => $targets->get($campaign['campaign_id']),
            ];
        }

        return DB::transaction(function () use ($client, $source, $subjects, $now): int {
            $states = $client->adCampaignStates()->where('source', $source)->get()->keyBy('subject_key');
            $logged = 0;

            foreach ($subjects as $subject) {
                $state = $states->get($subject['key']);

                if ($state instanceof ClientAdCampaignState) {
                    foreach ($this->changes($source, $subject, $state) as $change) {
                        $client->adChangeLogs()->create($change + [
                            'social_engagement_target_id' => $subject['target']?->getKey(),
                            'source' => $source,
                            'subject_key' => $subject['key'],
                            'subject_name' => $subject['name'],
                            'detected_at' => $now,
                        ]);
                        $logged++;
                    }
                }

                $client->adCampaignStates()->updateOrCreate(
                    ['source' => $source, 'subject_key' => $subject['key']],
                    [
                        'subject_name' => $subject['name'],
                        'status' => mb_substr($subject['status'], 0, 40),
                        'budget_amount' => $subject['budget_amount'],
                        'budget_type' => $subject['budget_type'],
                        'observed_at' => $now,
                    ],
                );
            }

            return $logged;
        });
    }

    public function statusLabel(string $source, string $subjectKey, string $status): string
    {
        if ($subjectKey === 'account' && $source === 'meta_marketing') {
            return self::META_ACCOUNT_STATUS_LABELS[$status] ?? $status;
        }

        return self::STATUS_LABELS[$status] ?? $status;
    }

    /**
     * @param  array{key: string, name: string, status: string, budget_amount: string|null, budget_type: string|null}  $subject
     * @return list<array{change_type: string, from_value: string|null, to_value: string|null, change_percent: string|null}>
     */
    private function changes(string $source, array $subject, ClientAdCampaignState $state): array
    {
        $changes = [];

        if ($subject['status'] !== '' && $state->status !== '' && $subject['status'] !== $state->status) {
            $changes[] = [
                'change_type' => $subject['key'] === 'account' ? ClientAdChangeLog::TYPE_ACCOUNT_STATUS : ClientAdChangeLog::TYPE_STATUS,
                'from_value' => mb_substr($this->statusLabel($source, $subject['key'], $state->status), 0, 120),
                'to_value' => mb_substr($this->statusLabel($source, $subject['key'], $subject['status']), 0, 120),
                'change_percent' => null,
            ];
        }

        if ($subject['key'] !== 'account' && $subject['name'] !== '' && $state->subject_name !== '' && $subject['name'] !== $state->subject_name) {
            $changes[] = [
                'change_type' => ClientAdChangeLog::TYPE_NAME,
                'from_value' => mb_substr($state->subject_name, 0, 120),
                'to_value' => mb_substr($subject['name'], 0, 120),
                'change_percent' => null,
            ];
        }

        $previousBudget = $state->budget_amount === null ? null : (float) $state->budget_amount;
        $currentBudget = $subject['budget_amount'] === null ? null : (float) $subject['budget_amount'];

        if ($previousBudget !== null && $currentBudget !== null && $previousBudget > 0
            && $state->budget_type === $subject['budget_type'] && abs($currentBudget - $previousBudget) >= 0.0001) {
            $typeLabel = $subject['budget_type'] === 'lifetime' ? '總預算' : '日預算';
            $showsAmount = $source === 'google_ads';
            $changes[] = [
                'change_type' => ClientAdChangeLog::TYPE_BUDGET,
                'from_value' => $showsAmount ? $typeLabel.' '.number_format($previousBudget, 2) : $typeLabel,
                'to_value' => $showsAmount ? $typeLabel.' '.number_format($currentBudget, 2) : $typeLabel,
                'change_percent' => number_format(($currentBudget - $previousBudget) / $previousBudget * 100, 2, '.', ''),
            ];
        }

        return $changes;
    }
}
