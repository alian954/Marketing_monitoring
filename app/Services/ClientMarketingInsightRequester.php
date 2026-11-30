<?php

namespace App\Services;

use App\Jobs\GenerateClientMarketingInsight;
use App\Models\Client;
use App\Models\ClientMarketingInsight;
use App\Models\User;

/**
 * Captures a client's report data for one period and queues the AI summary written from it.
 */
class ClientMarketingInsightRequester
{
    private const PENDING_MINUTES = 15;

    public function __construct(
        private readonly ClientCrossPlatformReport $crossPlatformReport,
        private readonly ClientMarketingInsightPayloadBuilder $payloadBuilder,
        private readonly ClientKeywordRankingReport $keywordRankingReport,
    ) {}

    /**
     * @param  array{from: string, to: string}  $period
     */
    public function hasPending(Client $client, array $period): bool
    {
        return $client->marketingInsights()
            ->whereDate('from_on', $period['from'])
            ->whereDate('to_on', $period['to'])
            ->where('status', ClientMarketingInsight::STATUS_PENDING)
            ->where('created_at', '>=', now()->subMinutes(self::PENDING_MINUTES))
            ->exists();
    }

    /**
     * @param  array{from: string, to: string}  $period
     */
    public function request(Client $client, User $user, array $period): ClientMarketingInsight
    {
        return $this->create($client, $this->crossPlatformReport->build($client, $user, $period), $period, $user);
    }

    /**
     * Requests a summary that is sent to the client without review. Internal marketing alerts are left out,
     * and nothing is requested when the period has no paid media data.
     *
     * @param  array{from: string, to: string}  $period
     */
    public function requestAutomatically(Client $client, User $owner, array $period): ?ClientMarketingInsight
    {
        $report = $this->crossPlatformReport->build($client, $owner, $period);

        if ($report['overview']['currency_groups'] === []) {
            return null;
        }

        $report['timeline'] = array_values(array_filter(
            $report['timeline'],
            static fn (array $entry): bool => $entry['source'] !== ClientMarketingTimeline::SOURCE_ALERT,
        ));

        return $this->create($client, $report, $period, null);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array{from: string, to: string}  $period
     */
    private function create(Client $client, array $report, array $period, ?User $requestedBy): ClientMarketingInsight
    {
        $insight = $client->marketingInsights()->create([
            'from_on' => $period['from'],
            'to_on' => $period['to'],
            'status' => ClientMarketingInsight::STATUS_PENDING,
            'is_automatic' => $requestedBy === null,
            'input_payload' => $this->payloadBuilder->build(
                $client,
                $report['overview'],
                $report['comparison'],
                $report['previous_period'],
                $report['timeline'],
                $report['budget_pacing'],
                $report['store_revenue'],
                $report['lead_funnel'],
                $this->keywordRankingReport->build($client, $period['from'], $period['to']),
            ),
            'requested_by_user_id' => $requestedBy?->getKey(),
        ]);

        GenerateClientMarketingInsight::dispatch((int) $insight->getKey());

        return $insight;
    }
}
