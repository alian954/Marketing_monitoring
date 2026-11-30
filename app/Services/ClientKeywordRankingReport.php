<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientKeywordRanking;
use App\Models\ClientTrackedKeyword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The latest weekly ranking of each tracked keyword, compared with the week before.
 */
class ClientKeywordRankingReport
{
    /**
     * Keywords measured within the period; without a period, the latest measurement of every keyword.
     *
     * @return list<array{keyword_id: int, keyword: string, measured_on: string, position: float|null, previous_position: float|null, change: float|null, clicks: int, impressions: int}>
     */
    public function build(Client $client, ?string $fromOn = null, ?string $toOn = null): array
    {
        $keywords = $client->trackedKeywords()
            ->with(['rankings' => static fn (HasMany $query): HasMany => $query
                ->when($toOn !== null, static fn (Builder $query): Builder => $query->whereDate('measured_on', '<=', $toOn))
                ->orderByDesc('measured_on')
                ->limit(2)])
            ->orderBy('keyword')
            ->get();
        $rows = [];

        foreach ($keywords as $keyword) {
            /** @var ClientTrackedKeyword $keyword */
            $latest = $keyword->rankings->first();

            if (! $latest instanceof ClientKeywordRanking || ($fromOn !== null && $latest->measured_on->toDateString() < $fromOn)) {
                continue;
            }

            $previous = $keyword->rankings->get(1);
            $position = $latest->position === null ? null : (float) $latest->position;
            $previousPosition = $previous?->position === null ? null : (float) $previous->position;
            $rows[] = [
                'keyword_id' => (int) $keyword->getKey(),
                'keyword' => $keyword->keyword,
                'measured_on' => $latest->measured_on->toDateString(),
                'position' => $position,
                'previous_position' => $previousPosition,
                'change' => $position !== null && $previousPosition !== null ? round($previousPosition - $position, 1) : null,
                'clicks' => $latest->clicks,
                'impressions' => $latest->impressions,
            ];
        }

        return $rows;
    }
}
