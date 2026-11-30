<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\MarketingAlertRule;
use App\Models\Organization;
use App\Services\ClientAdDeliveryMonitor;
use App\Services\MarketingAlertEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('ad-delivery:check')]
#[Description('檢查廣告帳戶、活動與廣告的審核及投放狀態並通知新問題。')]
class CheckAdDelivery extends Command
{
    public function handle(ClientAdDeliveryMonitor $monitor, MarketingAlertEvaluator $evaluator): int
    {
        $now = CarbonImmutable::now();
        $checkedCount = 0;
        $alertCount = 0;
        $failedCount = 0;

        Client::withoutGlobalScopes()
            ->whereNotNull('user_id')
            ->whereHas('marketingAlertRules', static fn (Builder $query): Builder => $query
                ->where('metric', MarketingAlertRule::METRIC_DELIVERY_ISSUE)
                ->whereNull('paused_at'))
            ->chunkById(50, function (Collection $clients) use ($monitor, $evaluator, $now, &$checkedCount, &$alertCount, &$failedCount): void {
                foreach ($clients as $client) {
                    if (! Organization::isAccessibleForOwner((int) $client->user_id)) {
                        continue;
                    }

                    try {
                        $result = $monitor->check($client, $now);
                        $checkedCount += $result['checked'];
                        $failedCount += $result['failed'];
                        $alertCount += $evaluator->evaluateClient($client, $now, [MarketingAlertRule::METRIC_DELIVERY_ISSUE]);
                    } catch (Throwable $exception) {
                        $failedCount++;
                        Log::warning('Ad delivery could not be checked.', [
                            'client_id' => $client->getKey(),
                            'exception' => $exception::class,
                        ]);
                    }
                }
            });

        $this->info("已檢查 {$checkedCount} 個廣告帳戶，觸發 {$alertCount} 則警示，{$failedCount} 個失敗。");

        return $failedCount === 0 ? self::SUCCESS : self::FAILURE;
    }
}
