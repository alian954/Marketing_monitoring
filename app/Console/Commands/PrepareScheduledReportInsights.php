<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\ClientMarketingInsight;
use App\Models\ClientReportSchedule;
use App\Models\ClientReportShare;
use App\Models\Organization;
use App\Models\User;
use App\Services\ClientMarketingInsightRequester;
use App\Services\MarketingInsightWriter;
use App\Services\ProductEntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs before the scheduled reports are sent, so the queued summaries are ready in time. A report whose
 * summary failed or is not ready is still sent without it.
 */
#[Signature('client-reports:prepare-insights')]
#[Description('為今日要寄送且啟用自動洞察的排程報表先產生 AI 洞察。')]
class PrepareScheduledReportInsights extends Command
{
    public function handle(
        ClientMarketingInsightRequester $requester,
        MarketingInsightWriter $writer,
        ProductEntitlementService $entitlements,
    ): int {
        if (! $writer->isConfigured()) {
            $this->info('尚未設定 ANTHROPIC_API_KEY，略過自動洞察。');

            return self::SUCCESS;
        }

        $today = CarbonImmutable::now(ClientReportSchedule::TIMEZONE)->startOfDay();
        $requestedCount = 0;
        $failedCount = 0;

        ClientReportSchedule::query()
            ->with('template')
            ->where('auto_generate_insight', true)
            ->whereNull('paused_at')
            ->whereDate('next_run_on', '<=', $today->toDateString())
            ->chunkById(50, function (Collection $schedules) use ($requester, $entitlements, $today, &$requestedCount, &$failedCount): void {
                foreach ($schedules as $schedule) {
                    try {
                        $requestedCount += $this->prepare($schedule, $today, $requester, $entitlements) ? 1 : 0;
                    } catch (Throwable $exception) {
                        $failedCount++;
                        Log::warning('A scheduled report insight could not be requested.', [
                            'client_report_schedule_id' => $schedule->getKey(),
                            'exception' => $exception::class,
                        ]);
                    }
                }
            });

        $this->info("已排入 {$requestedCount} 份自動洞察，{$failedCount} 份失敗。");

        return $failedCount === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function prepare(
        ClientReportSchedule $schedule,
        CarbonImmutable $today,
        ClientMarketingInsightRequester $requester,
        ProductEntitlementService $entitlements,
    ): bool {
        $client = Client::withoutGlobalScopes()->find($schedule->client_id);
        $owner = $client?->user;

        if ($schedule->template === null
            || ! $owner instanceof User
            || ! in_array(ClientReportShare::SECTION_AI_INSIGHT, $schedule->template->selectedReportSections(), true)
            || ! Organization::isAccessibleForOwner((int) $owner->getKey(), $today->toDateString())
            || ! $entitlements->ownerHasFeature((int) $owner->getKey(), 'marketing-insights', 'marketing.reports')) {
            return false;
        }

        $dates = ClientReportSchedule::periodForDeliveryOn($schedule->frequency, $today);
        $period = ['from' => $dates['from']->toDateString(), 'to' => $dates['to']->toDateString()];

        if ($schedule->last_delivered_period_ends_on?->toDateString() === $period['to']
            || $requester->hasPending($client, $period)
            || $this->hasCompleted($client, $period)
            || $this->monthlyLimitReached($owner, $today)) {
            return false;
        }

        return $requester->requestAutomatically($client, $owner, $period) !== null;
    }

    /**
     * @param  array{from: string, to: string}  $period
     */
    private function hasCompleted(Client $client, array $period): bool
    {
        return $client->marketingInsights()
            ->whereDate('from_on', $period['from'])
            ->whereDate('to_on', $period['to'])
            ->where('status', ClientMarketingInsight::STATUS_COMPLETED)
            ->exists();
    }

    private function monthlyLimitReached(User $owner, CarbonImmutable $today): bool
    {
        $limit = (int) config('services.anthropic.monthly_automatic_insight_limit');
        $used = ClientMarketingInsight::query()
            ->where('is_automatic', true)
            ->where('created_at', '>=', $today->startOfMonth()->utc())
            ->whereHas('client', static fn (Builder $query): Builder => $query->withoutGlobalScopes()->where('user_id', $owner->getKey()))
            ->count();

        if ($used < $limit) {
            return false;
        }

        Log::warning('The monthly automatic insight limit of an organization was reached.', [
            'owner_user_id' => $owner->getKey(),
            'limit' => $limit,
        ]);

        return true;
    }
}
