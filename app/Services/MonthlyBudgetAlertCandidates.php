<?php

namespace App\Services;

use App\Models\Client;
use App\Models\MarketingAlertRule;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Turns a client's monthly budget pacing into alerts for over-pace, under-pace and exhausted budgets.
 *
 * The first days of a month are too noisy to judge pace, and under-pace is only reported when every
 * mapped platform is synced, because missing data looks the same as slow spending.
 */
class MonthlyBudgetAlertCandidates
{
    public const SOURCE = 'monthly_budget';

    private const MIN_ELAPSED_DAYS = 3;

    private const TIMEZONE = 'Asia/Taipei';

    public function __construct(private readonly ClientCrossPlatformReport $crossPlatformReport) {}

    /**
     * @return list<array{subject_key: string, dedupe_since: string, source: string, observed_on: string, observed_value: float, currency_code: string, message: string}>
     */
    public function build(MarketingAlertRule $rule, Client $client, CarbonImmutable $now): array
    {
        $month = $now->setTimezone(self::TIMEZONE)->subDay()->format('Y-m');
        $budget = $client->monthlyBudgets()->where('month', $month)->first();
        $owner = $client->user;

        if ($budget === null || ! $owner instanceof User || $rule->threshold === null) {
            return [];
        }

        $pacing = $this->crossPlatformReport->budgetPacing($budget, $client, $owner, $now);

        if ($pacing['data_through'] === null) {
            return [];
        }

        $candidates = [];
        $lines = ['total' => ['label' => '總預算', 'line' => $pacing['total']]];

        foreach ($pacing['platforms'] as $source => $line) {
            $lines[$source] = ['label' => ClientCrossPlatformOverview::PAID_SOURCES[$source]['label'], 'line' => $line];
        }

        foreach ($lines as $key => $definition) {
            $line = $definition['line'];
            $isComplete = $pacing['unmatched_currency_spend'] === []
                && ($key === 'total'
                    ? $pacing['configured_sources'] !== [] && $pacing['incomplete_sources'] === []
                    : in_array($key, $pacing['configured_sources'], true) && ! in_array($key, $pacing['incomplete_sources'], true));
            $status = $this->status($line, (float) $rule->threshold, $pacing['elapsed_days'], $isComplete);

            if ($status === null) {
                continue;
            }

            $candidates[] = [
                'subject_key' => 'monthly_budget:'.$key.':'.$status,
                'dedupe_since' => $month.'-01',
                'source' => self::SOURCE,
                'observed_on' => $pacing['data_through'],
                'observed_value' => $line['spend'],
                'currency_code' => $budget->currency_code,
                'message' => $this->message($month, $definition['label'], $status, $line, $pacing, $budget->currency_code),
            ];
        }

        return $candidates;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function status(array $line, float $threshold, int $elapsedDays, bool $isComplete): ?string
    {
        if ($line['budget'] === null) {
            return null;
        }

        if ($line['spend'] >= $line['budget']) {
            return ClientBudgetPacing::STATUS_EXHAUSTED;
        }

        if ($line['pace_percent'] === null || $elapsedDays < self::MIN_ELAPSED_DAYS) {
            return null;
        }

        return match (true) {
            $line['pace_percent'] > 100 + $threshold => ClientBudgetPacing::STATUS_OVER_PACE,
            $isComplete && $line['pace_percent'] < 100 - $threshold => ClientBudgetPacing::STATUS_UNDER_PACE,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $pacing
     */
    private function message(string $month, string $label, string $status, array $line, array $pacing, string $currencyCode): string
    {
        $message = sprintf(
            '%s %s%s：截至 %s 花費 %s %s，占預算 %s 的 %s%%，時間進度 %d/%d 天，預估月底 %s。',
            $month,
            $label,
            ClientBudgetPacing::STATUS_LABELS[$status],
            CarbonImmutable::parse($pacing['data_through'])->format('n/j'),
            $currencyCode,
            number_format($line['spend'], 0),
            number_format($line['budget'], 0),
            number_format($line['spent_percent'], 0),
            $pacing['elapsed_days'],
            $pacing['days_in_month'],
            number_format((float) $line['projected_spend'], 0),
        );

        return $line['suggested_daily_spend'] === null || $status === ClientBudgetPacing::STATUS_EXHAUSTED
            ? $message
            : $message.'剩餘每日建議花費 '.number_format($line['suggested_daily_spend'], 0).'。';
    }
}
