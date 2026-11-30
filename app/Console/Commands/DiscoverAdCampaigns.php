<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Organization;
use App\Services\ClientAdCampaignDiscovery;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('ad-campaigns:discover')]
#[Description('盤點各客戶廣告帳戶近 30 天有花費的活動，找出尚未納管的花費。')]
class DiscoverAdCampaigns extends Command
{
    public function handle(ClientAdCampaignDiscovery $discovery): int
    {
        $now = CarbonImmutable::now();
        $scannedCount = 0;
        $failedCount = 0;

        Client::withoutGlobalScopes()
            ->whereNotNull('user_id')
            ->chunkById(50, function (Collection $clients) use ($discovery, $now, &$scannedCount, &$failedCount): void {
                foreach ($clients as $client) {
                    if (! Organization::isAccessibleForOwner((int) $client->user_id)) {
                        continue;
                    }

                    try {
                        $result = $discovery->discover($client, $now);
                        $scannedCount += $result['scanned'];
                        $failedCount += $result['failed'];
                    } catch (Throwable $exception) {
                        $failedCount++;
                        Log::warning('Ad account campaigns could not be discovered.', [
                            'client_id' => $client->getKey(),
                            'exception' => $exception::class,
                        ]);
                    }
                }
            });

        $this->info("已盤點 {$scannedCount} 個廣告帳戶，{$failedCount} 個失敗。");

        return $failedCount === 0 ? self::SUCCESS : self::FAILURE;
    }
}
