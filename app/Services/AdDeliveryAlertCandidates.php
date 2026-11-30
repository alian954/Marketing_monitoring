<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdDeliveryIssue;
use Carbon\CarbonImmutable;

/**
 * Turns a client's open ad delivery issues into alerts, once per day an issue newly appears.
 * Issues that were not seen in the last day are skipped, because nobody was checking them.
 */
class AdDeliveryAlertCandidates
{
    private const TIMEZONE = 'Asia/Taipei';

    /**
     * @return list<array<string, mixed>>
     */
    public function build(Client $client, CarbonImmutable $now): array
    {
        return $client->adDeliveryIssues()
            ->open()
            ->where('last_detected_at', '>=', $now->subDay())
            ->with(['target' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('id')
            ->get()
            ->map(static fn (ClientAdDeliveryIssue $issue): array => [
                'target' => $issue->target,
                'subject_key' => 'delivery:'.$issue->issue_key,
                'source' => $issue->source,
                'observed_on' => $issue->first_detected_at->setTimezone(self::TIMEZONE)->toDateString(),
                'observed_value' => null,
                'currency_code' => null,
                'message' => $issue->message,
            ])
            ->all();
    }
}
