<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAdDeliveryIssue;
use App\Models\GoogleAdsClientAccount;
use App\Models\GoogleAdsConnection;
use App\Models\MarketingAlertRule;
use App\Models\MetaMarketingClientAccount;
use App\Models\MetaMarketingConnection;
use App\Models\NotificationOutbox;
use App\Models\SocialEngagementTarget;
use App\Models\SocialEngagementTargetGoogleAdsReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientAdDeliveryTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $google = ['account' => 'ENABLED', 'campaign' => 'ELIGIBLE', 'ads' => []];

    /** @var array<string, mixed> */
    private array $meta = ['account' => 1, 'campaign' => 'ACTIVE', 'ads' => [], 'error' => false];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-11-27 10:17:00', 'Asia/Taipei'));
        config(['services.google_ads.client_id' => 'client-id', 'services.google_ads.client_secret' => 'client-secret']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token']),
            'googleads.googleapis.com/*' => fn (Request $request) => Http::response([['results' => $this->googleRows((string) $request['query'])]]),
            'graph.facebook.com/*' => fn (Request $request) => $this->metaResponse($request),
        ]);
    }

    public function test_new_delivery_issues_alert_once_and_alert_again_after_they_were_resolved(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $rule = $this->createRule($client);
        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->assertDatabaseCount('marketing_alert_events', 0);

        $this->google['ads'] = ['700001'];
        $this->meta['account'] = 2;
        $this->meta['campaign'] = 'WITH_ISSUES';
        $this->meta['ads'] = [['id' => '800001', 'name' => '限時優惠', 'campaign_id' => '120000001', 'effective_status' => 'DISAPPROVED']];
        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->artisan('ad-delivery:check')->assertExitCode(0);

        $this->assertEqualsCanonicalizing([
            '投放活動｜Google Ads 廣告「700001」未通過審核。',
            'Meta 廣告帳戶已停用，所有廣告可能無法投放。',
            '投放活動｜Meta 活動「Meta 活動」有問題，可能無法投放。',
            '投放活動｜Meta 廣告「限時優惠」未通過審核。',
        ], $rule->events()->pluck('message')->all());
        $this->assertSame(1, NotificationOutbox::query()->withoutGlobalScopes()->count());
        $this->actingAs($owner)
            ->get(route('clients.marketing-alerts.index', $client))
            ->assertOk()
            ->assertSee('目前的投放問題')
            ->assertSee('Meta 廣告帳戶已停用');

        $this->meta['account'] = 1;
        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->assertNotNull(ClientAdDeliveryIssue::query()->where('issue_key', 'account:2')->sole()->resolved_at);

        $this->travelTo(Carbon::parse('2026-11-28 10:17:00', 'Asia/Taipei'));
        $this->meta['account'] = 2;
        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->assertSame(2, $rule->events()->where('subject_key', 'delivery:account:2')->count());
    }

    public function test_ads_of_unlinked_campaigns_are_ignored_and_a_failed_platform_keeps_its_issues(): void
    {
        ['client' => $client] = $this->createClient();
        $this->createRule($client);
        $this->meta['account'] = 3;
        $this->meta['ads'] = [['id' => '800001', 'name' => '其他活動', 'campaign_id' => '999999999', 'effective_status' => 'DISAPPROVED']];
        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->assertSame(['account:3'], $client->adDeliveryIssues()->pluck('issue_key')->all());

        $this->meta['error'] = true;
        $this->artisan('ad-delivery:check')->assertExitCode(1);

        $this->assertSame(1, $client->adDeliveryIssues()->open()->count());
    }

    /** @return array<string, array{string, string}> */
    public static function googleCampaignStatuses(): array
    {
        return [
            'paused' => ['PAUSED', '已暫停'],
            'not eligible' => ['NOT_ELIGIBLE', '不符投放資格'],
            'misconfigured' => ['MISCONFIGURED', '設定有誤，無法投放'],
        ];
    }

    #[DataProvider('googleCampaignStatuses')]
    public function test_google_campaigns_that_cannot_deliver_are_reported(string $status, string $label): void
    {
        ['client' => $client] = $this->createClient();
        $this->createRule($client);
        $this->google['campaign'] = $status;

        $this->artisan('ad-delivery:check')->assertExitCode(0);

        $this->assertStringContainsString($label, $client->adDeliveryIssues()->sole()->message);
    }

    public function test_clients_without_the_rule_are_not_checked(): void
    {
        $this->createClient();

        $this->artisan('ad-delivery:check')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_delivery_stopped_rule_needs_todays_sync_and_recent_spend(): void
    {
        ['client' => $client, 'target' => $target] = $this->createClient();
        $report = $this->createGoogleAdsReport($target, ['2026-11-22', '2026-11-23', '2026-11-24']);
        $rule = MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_DELIVERY_STOPPED)->create(['client_id' => $client->id]);

        $report->forceFill(['synced_at' => Carbon::parse('2026-11-26 23:00:00', 'Asia/Taipei')->utc()])->save();
        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);
        $this->assertSame(0, $rule->events()->count(), 'Yesterday is not complete in this sync.');

        $report->forceFill(['synced_at' => Carbon::parse('2026-11-27 06:50:00', 'Asia/Taipei')->utc()])->save();
        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);
        $this->assertStringContainsString('11/26 沒有任何花費，前 7 日有 3 天有花費', $rule->events()->sole()->message);
    }

    public function test_delivery_stopped_rule_stays_quiet_while_spending_or_without_history(): void
    {
        ['client' => $spendingClient, 'target' => $spendingTarget] = $this->createClient();
        $this->createGoogleAdsReport($spendingTarget, ['2026-11-22', '2026-11-23', '2026-11-24', '2026-11-26']);
        ['client' => $newClient, 'target' => $newTarget] = $this->createClient();
        $this->createGoogleAdsReport($newTarget, ['2026-11-23', '2026-11-24']);

        foreach ([$spendingClient, $newClient] as $client) {
            MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_DELIVERY_STOPPED)->create(['client_id' => $client->id]);
        }

        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);

        $this->assertDatabaseCount('marketing_alert_events', 0);
    }

    private function createRule(Client $client): MarketingAlertRule
    {
        return MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_DELIVERY_ISSUE)->create([
            'client_id' => $client->id,
            'recipients' => 'ads@example.com',
        ]);
    }

    /** @return array{owner: User, client: Client, target: SocialEngagementTarget} */
    private function createClient(): array
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '投放客戶']);
        $target = SocialEngagementTarget::factory()->create([
            'client_id' => $client->id,
            'tag' => '投放活動',
            'social_platform' => 'facebook',
            'starts_on' => '2026-11-01',
            'ends_on' => '2026-12-31',
            'google_ads_campaign_id' => '900000001',
            'meta_campaign_id' => '120000001',
        ]);
        $target->forceFill(['user_id' => $owner->id, 'workspace_id' => $client->workspace_id])->save();
        $googleConnection = GoogleAdsConnection::factory()->create(['user_id' => $owner->id]);
        GoogleAdsClientAccount::withoutGlobalScopes()->create([
            'google_ads_connection_id' => $googleConnection->id,
            'client_id' => $client->id,
            'customer_id' => '1234567890',
            'customer_name' => 'Google 帳戶',
            'currency_code' => 'TWD',
        ]);
        $metaConnection = MetaMarketingConnection::factory()->create(['user_id' => $owner->id]);
        MetaMarketingClientAccount::withoutGlobalScopes()->create([
            'meta_marketing_connection_id' => $metaConnection->id,
            'client_id' => $client->id,
            'ad_account_id' => '12345',
            'ad_account_name' => 'Meta 帳戶',
            'currency_code' => 'TWD',
        ]);

        return compact('owner', 'client', 'target');
    }

    /** @param list<string> $spendingDates */
    private function createGoogleAdsReport(SocialEngagementTarget $target, array $spendingDates): SocialEngagementTargetGoogleAdsReport
    {
        return SocialEngagementTargetGoogleAdsReport::query()->create([
            'google_ads_connection_id' => GoogleAdsConnection::withoutGlobalScopes()->where('user_id', $target->user_id)->sole()->id,
            'social_engagement_target_id' => $target->id,
            'customer_id' => '1234567890',
            'campaign_id' => $target->google_ads_campaign_id,
            'campaign_name' => $target->tag,
            'starts_on' => $target->starts_on,
            'ends_on' => $target->ends_on,
            'spend_amount' => '0',
            'impressions' => 0,
            'clicks' => 0,
            'conversions' => '0',
            'conversions_value' => '0',
            'currency_code' => 'TWD',
            'daily_metrics' => ['status' => 'complete', 'rows' => array_map(static fn (string $date): array => [
                'date' => $date, 'spend_amount' => '500', 'impressions' => 100, 'clicks' => 10, 'conversions' => '1', 'conversions_value' => '100',
            ], $spendingDates)],
            'synced_at' => now(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function googleRows(string $query): array
    {
        $customer = ['id' => '1234567890'];

        return match (true) {
            str_contains($query, 'FROM customer') => [['customer' => $customer + ['status' => $this->google['account']]]],
            str_contains($query, 'FROM ad_group_ad') => array_map(static fn (string $adId): array => [
                'customer' => $customer,
                'campaign' => ['id' => '900000001'],
                'adGroupAd' => ['ad' => ['id' => $adId], 'policySummary' => ['approvalStatus' => 'DISAPPROVED']],
            ], $this->google['ads']),
            default => [['customer' => $customer, 'campaign' => ['id' => '900000001', 'name' => 'Google 活動', 'primaryStatus' => $this->google['campaign']]]],
        };
    }

    private function metaResponse(Request $request): mixed
    {
        return match (true) {
            $this->meta['error'] => Http::response(['error' => ['code' => 190]], 400),
            str_contains($request->url(), '/campaigns') => Http::response(['data' => [['id' => '120000001', 'name' => 'Meta 活動', 'effective_status' => $this->meta['campaign']]]]),
            str_contains($request->url(), '/ads') => Http::response(['data' => $this->meta['ads']]),
            default => Http::response(['account_id' => '12345', 'account_status' => $this->meta['account']]),
        };
    }
}
