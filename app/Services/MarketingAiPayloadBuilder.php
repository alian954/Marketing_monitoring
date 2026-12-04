<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientApproval;
use App\Models\ClientContract;
use App\Models\ClientTask;
use App\Models\Incident;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Builds the data sent to the AI advisor: the full insight payload for a question about one client, and a
 * compact per-client summary for the agency-wide analysis.
 */
class MarketingAiPayloadBuilder
{
    public const PORTFOLIO_CLIENT_LIMIT = 30;

    public function __construct(
        private readonly ClientCrossPlatformReport $crossPlatformReport,
        private readonly ClientMarketingInsightPayloadBuilder $insightPayloadBuilder,
        private readonly ClientKeywordRankingReport $keywordRankingReport,
        private readonly ClientConversionTrackingHealth $trackingHealth,
    ) {}

    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    public function forClient(Client $client, User $user, array $period): array
    {
        $report = $this->crossPlatformReport->build($client, $user, $period);

        return $this->insightPayloadBuilder->build(
            $client,
            $report['overview'],
            $report['comparison'],
            $report['previous_period'],
            $report['timeline'],
            $report['budget_pacing'],
            $report['store_revenue'],
            $report['lead_funnel'],
            $this->keywordRankingReport->build($client, $period['from'], $period['to']),
        ) + [
            'open_tasks' => $client->tasks()->open()->orderBy('due_on')->limit(20)->get(['title', 'status', 'priority', 'due_on'])
                ->map(static fn (ClientTask $task): array => [
                    'title' => $task->title,
                    'status' => $task->statusLabel(),
                    'priority' => $task->priorityLabel(),
                    'due_on' => $task->due_on?->toDateString(),
                ])->all(),
        ];
    }

    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    public function forPortfolio(User $user, array $period, CarbonImmutable $now): array
    {
        $today = $now->setTimezone('Asia/Taipei')->startOfDay();
        $clients = Client::query()->orderBy('name')->limit(self::PORTFOLIO_CLIENT_LIMIT)->get();
        $rows = [];

        foreach ($clients as $client) {
            $report = $this->crossPlatformReport->build($client, $user, $period);
            $health = $this->trackingHealth->evaluate($client, $user, $now);
            $contract = $client->contracts()->orderByDesc('starts_on')->first();

            $rows[] = [
                'client' => $client->name,
                'paid_media' => array_map(static fn (array $group): array => [
                    'currency' => $group['currency_code'],
                    'total' => array_diff_key($group['total'], ['active_dates' => true]),
                ], $report['overview']['currency_groups']),
                'change_vs_previous_period' => $report['comparison']['currency_groups'] ?? [],
                'ga4' => array_diff_key($report['overview']['ga4'], ['revenue_groups' => true]),
                'platform_vs_ga4' => $report['overview']['attribution'],
                'budget_pacing' => $report['budget_pacing'] === null ? null : array_intersect_key($report['budget_pacing'], array_flip(['status', 'spent_percent', 'pace_percent', 'projected_percent'])),
                'tracking_health' => $health['overall'],
                'tracking_problems' => array_values(array_map(
                    static fn (array $check): string => $check['label'].'：'.$check['message'],
                    array_filter($health['checks'], static fn (array $check): bool => in_array($check['status'], [ClientConversionTrackingHealth::STATUS_WARNING, ClientConversionTrackingHealth::STATUS_CRITICAL], true)),
                )),
                'open_incidents' => Incident::query()->whereIn('monitor_id', $client->monitors()->select('id'))->where('state', Incident::STATE_OPEN)->count(),
                'open_tasks' => $client->tasks()->open()->count(),
                'overdue_tasks' => $client->tasks()->overdue($today)->count(),
                'approvals_waiting_on_client' => $client->approvals()->where('status', ClientApproval::STATUS_PENDING)->count(),
                'contract' => $contract === null ? null : [
                    'status' => ClientContract::STATUSES[$contract->status($today)],
                    'ends_on' => $contract->ends_on?->toDateString(),
                ],
            ];
        }

        return [
            'period' => $period,
            'client_count' => count($rows),
            'clients' => $rows,
        ];
    }
}
