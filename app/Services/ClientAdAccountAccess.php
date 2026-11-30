<?php

namespace App\Services;

use App\Models\Client;
use App\Models\GoogleAdsClientAccount;
use App\Models\GoogleAdsConnection;
use App\Models\MetaMarketingClientAccount;
use App\Models\MetaMarketingConnection;
use Illuminate\Http\Client\ConnectionException;

/**
 * Resolves the ad account of a client together with a usable access token, for account-wide reads.
 */
class ClientAdAccountAccess
{
    /** @var array<int, string> */
    private array $googleAdsTokens = [];

    public function __construct(
        private readonly GoogleAdsDataApi $googleAdsApi,
        private readonly GoogleAdsClientAccountResolver $googleAdsAccounts,
        private readonly MetaMarketingClientAccountResolver $metaMarketingAccounts,
        private readonly ProductEntitlementService $entitlements,
    ) {}

    /**
     * @return array{account: GoogleAdsClientAccount, access_token: string}|null Null when the client has no Google Ads account here.
     *
     * @throws GoogleAdsApiException|ConnectionException
     */
    public function googleAds(Client $client): ?array
    {
        $connection = GoogleAdsConnection::withoutGlobalScopes()->where('user_id', $client->user_id)->first();

        if ($connection === null
            || ! is_string($connection->refresh_token)
            || $connection->refresh_token === ''
            || ! $this->entitlements->ownerHasFeature((int) $client->user_id, 'marketing-insights', 'marketing.ads.google')) {
            return null;
        }

        $account = $this->googleAdsAccounts->forClient($connection, $client);

        if ($account === null) {
            return null;
        }

        $this->googleAdsTokens[$connection->getKey()] ??= $this->googleAdsApi->refreshAccessToken(
            $connection->refresh_token,
            (int) $connection->workspace_id,
        );

        return ['account' => $account, 'access_token' => $this->googleAdsTokens[$connection->getKey()]];
    }

    /**
     * @return array{account: MetaMarketingClientAccount, access_token: string}|null Null when the client has no Meta ad account here.
     *
     * @throws MetaMarketingApiException
     */
    public function metaMarketing(Client $client): ?array
    {
        $connection = MetaMarketingConnection::withoutGlobalScopes()->where('user_id', $client->user_id)->first();

        if ($connection === null
            || ! is_string($connection->access_token)
            || $connection->access_token === ''
            || ! $this->entitlements->ownerHasFeature((int) $client->user_id, 'marketing-insights', 'marketing.ads.meta')) {
            return null;
        }

        $account = $this->metaMarketingAccounts->forClient($connection, $client);

        if ($account === null) {
            return null;
        }

        if ($connection->token_expires_at !== null && $connection->token_expires_at->isPast()) {
            throw new MetaMarketingApiException('Meta 授權已到期，請重新連結帳戶。');
        }

        return ['account' => $account, 'access_token' => $connection->access_token];
    }
}
