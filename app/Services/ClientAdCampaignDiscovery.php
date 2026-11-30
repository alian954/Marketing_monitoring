<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdCampaign;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lists every campaign that spent money in a client's ad accounts over the last 30 complete days.
 *
 * Reports only cover campaigns linked to a campaign target, so spend outside those links would
 * otherwise be missing from totals without anyone noticing.
 */
class ClientAdCampaignDiscovery
{
    public const WINDOW_DAYS = 30;

    private const TIMEZONE = 'Asia/Taipei';

    public function __construct(
        private readonly ClientAdAccountAccess $accountAccess,
        private readonly GoogleAdsDataApi $googleAdsApi,
        private readonly MetaMarketingDataApi $metaMarketingApi,
    ) {}

    /**
     * @return array{scanned: int, failed: int} Platforms scanned and failed for this client.
     */
    public function discover(Client $client, CarbonImmutable $now): array
    {
        $toOn = $now->setTimezone(self::TIMEZONE)->startOfDay()->subDay();
        $fromOn = $toOn->subDays(self::WINDOW_DAYS - 1);
        $result = ['scanned' => 0, 'failed' => 0];

        foreach (array_keys(ClientAdCampaign::TARGET_COLUMNS) as $source) {
            try {
                $campaigns = $this->campaigns($source, $client, $fromOn->toDateString(), $toOn->toDateString());
            } catch (GoogleAdsApiException|MetaMarketingApiException|ConnectionException $exception) {
                $message = $exception instanceof ConnectionException ? '目前無法連線至廣告平台，請稍後再試。' : $exception->getMessage();
                Log::warning('Ad account campaigns could not be scanned.', [
                    'client_id' => $client->getKey(),
                    'source' => $source,
                    'exception' => $exception::class,
                ]);
                $client->adCampaignScans()->updateOrCreate(['source' => $source], ['last_error' => mb_substr($message, 0, 255)]);
                $result['failed']++;

                continue;
            }

            if ($campaigns === null) {
                $this->clearUnseen($client, $source, []);
                $client->adCampaignScans()->where('source', $source)->delete();

                continue;
            }

            $this->store($client, $source, $campaigns, $fromOn, $toOn);
            $result['scanned']++;
        }

        return $result;
    }

    /**
     * @return list<array{account_id: string, campaign_id: string, campaign_name: string, currency_code: string, spend_amount: string}>|null
     *
     * @throws GoogleAdsApiException|MetaMarketingApiException|ConnectionException
     */
    private function campaigns(string $source, Client $client, string $fromOn, string $toOn): ?array
    {
        if ($source === 'google_ads') {
            $access = $this->accountAccess->googleAds($client);

            return $access === null ? null : $this->googleAdsApi->campaignSpend(
                $access['access_token'],
                $access['account']->customer_id,
                $access['account']->login_customer_id,
                $fromOn,
                $toOn,
            );
        }

        $access = $this->accountAccess->metaMarketing($client);

        return $access === null ? null : $this->metaMarketingApi->campaignSpend(
            $access['access_token'],
            $access['account']->ad_account_id,
            $fromOn,
            $toOn,
        );
    }

    /**
     * @param  list<array{account_id: string, campaign_id: string, campaign_name: string, currency_code: string, spend_amount: string}>  $campaigns
     */
    private function store(Client $client, string $source, array $campaigns, CarbonImmutable $fromOn, CarbonImmutable $toOn): void
    {
        DB::transaction(function () use ($client, $source, $campaigns, $fromOn, $toOn): void {
            $window = ['spend_from_on' => $fromOn->toDateString(), 'spend_to_on' => $toOn->toDateString()];

            foreach ($campaigns as $campaign) {
                $client->adCampaigns()->updateOrCreate(
                    ['source' => $source, 'campaign_id' => $campaign['campaign_id']],
                    array_diff_key($campaign, ['campaign_id' => true]) + $window,
                );
            }

            $this->clearUnseen($client, $source, array_column($campaigns, 'campaign_id'));
            $client->adCampaignScans()->updateOrCreate(
                ['source' => $source],
                ['last_succeeded_at' => now(), 'last_error' => null],
            );
        });
    }

    /**
     * Campaigns without recent spend disappear, except ignored ones, whose decision is kept for when they spend again.
     *
     * @param  list<string>  $seenCampaignIds
     */
    private function clearUnseen(Client $client, string $source, array $seenCampaignIds): void
    {
        $client->adCampaigns()
            ->where('source', $source)
            ->whereNotIn('campaign_id', $seenCampaignIds)
            ->whereNull('ignored_at')
            ->delete();
        $client->adCampaigns()
            ->where('source', $source)
            ->whereNotIn('campaign_id', $seenCampaignIds)
            ->update(['spend_amount' => '0']);
    }
}
