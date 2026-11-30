<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAdCampaign;
use App\Models\GoogleAdsClientAccount;
use App\Models\GoogleAdsConnection;
use App\Models\MarketingAlertRule;
use App\Models\MetaMarketingClientAccount;
use App\Models\MetaMarketingConnection;
use App\Models\Organization;
use App\Models\SocialEngagementTarget;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientAdCampaignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-11-27 07:03:00', 'Asia/Taipei'));
        config([
            'services.google_ads.client_id' => 'client-id',
            'services.google_ads.client_secret' => 'client-secret',
        ]);
    }

    public function test_command_lists_campaigns_with_spend_from_both_platforms_and_follows_meta_pages(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->connectGoogleAds($owner, $client);
        $this->connectMeta($owner, $client);
        $keptIgnored = ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '800000001']);
        $keptIgnored->forceFill(['ignored_at' => now()])->save();
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '800000002']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token']),
            'googleads.googleapis.com/*' => Http::response([['results' => [
                $this->googleRow('900000001', '品牌字', '5000000000'),
            ]]]),
            'graph.facebook.com/*' => fn (Request $request) => str_contains($request->url(), 'after=next-cursor')
                ? Http::response(['data' => [$this->metaRow('120000002', '再行銷', '300.5')]])
                : Http::response([
                    'data' => [$this->metaRow('120000001', '新客', '700'), $this->metaRow('120000003', '沒有花費', '0')],
                    'paging' => ['cursors' => ['after' => 'next-cursor'], 'next' => 'https://graph.facebook.com/ignored'],
                ]),
        ]);

        $this->artisan('ad-campaigns:discover')->assertExitCode(0);

        $this->assertEqualsCanonicalizing([
            ['google_ads', '900000001', '5000.0000'],
            ['google_ads', '800000001', '0.0000'],
            ['meta_marketing', '120000001', '700.0000'],
            ['meta_marketing', '120000002', '300.5000'],
        ], $client->adCampaigns()->get()->map(fn (ClientAdCampaign $campaign): array => [$campaign->source, $campaign->campaign_id, $campaign->spend_amount])->all());
        $this->assertSame('2026-10-28', $client->adCampaigns()->where('campaign_id', '900000001')->sole()->spend_from_on->toDateString());
        $this->assertSame(2, $client->adCampaignScans()->whereNotNull('last_succeeded_at')->count());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'googleads.googleapis.com')
            && str_contains((string) $request['query'], "BETWEEN '2026-10-28' AND '2026-11-26'"));
    }

    public function test_a_failed_platform_keeps_previous_campaigns_and_shows_the_reason(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->connectMeta($owner, $client);
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'source' => 'meta_marketing', 'campaign_name' => '既有活動']);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190]], 400)]);

        $this->artisan('ad-campaigns:discover')->assertExitCode(1);

        $this->actingAs($owner)
            ->get(route('clients.ad-campaigns.index', $client))
            ->assertOk()
            ->assertSee('既有活動')
            ->assertSee('Meta 授權已失效，請重新連結帳戶。');
    }

    public function test_campaign_ids_from_another_account_are_rejected(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->connectMeta($owner, $client);
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['account_id' => '99999'] + $this->metaRow('120000001', '別人的活動', '10')]])]);

        $this->artisan('ad-campaigns:discover')->assertExitCode(1);

        $this->assertDatabaseCount('client_ad_campaigns', 0);
    }

    public function test_page_separates_managed_ignored_and_unmanaged_spend(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->createTarget($client, ['google_ads_campaign_id' => '900000001', 'ends_on' => '2026-11-20']);
        $this->createTarget($client, ['tag' => '舊活動', 'google_ads_campaign_id' => '900000002', 'starts_on' => '2026-01-01', 'ends_on' => '2026-02-01']);
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '900000001', 'spend_amount' => '6000']);
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '900000002', 'spend_amount' => '3000']);
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '900000003', 'spend_amount' => '1000'])
            ->forceFill(['ignored_at' => now()])->save();

        $response = $this->actingAs($owner)
            ->get(route('clients.ad-campaigns.index', $client))
            ->assertOk()
            ->assertSee('活動期間已於 2026/11/20 結束');

        $this->assertSame(['managed', 'unmanaged', 'ignored'], $response->viewData('rows')->pluck('status')->all(), 'A target that ended before the window does not cover the spend.');
        $this->assertSame(30.0, $response->viewData('groups')['TWD']['unmanaged_percent']);
        $this->get(route('clients.cross-platform', $client))->assertOk()->assertSee('有廣告花費未計入本頁')->assertSee('占帳戶總花費 30.0%');
    }

    public function test_owner_can_bind_create_and_ignore_campaigns(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $target = $this->createTarget($client);
        $bound = ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '900000001']);
        $created = ClientAdCampaign::factory()->create(['client_id' => $client->id, 'source' => 'meta_marketing', 'campaign_id' => '120000001']);
        $ignored = ClientAdCampaign::factory()->create(['client_id' => $client->id]);

        $this->actingAs($owner)
            ->post(route('clients.ad-campaigns.bind', [$client, $bound]), ['target_id' => $target->id])
            ->assertRedirect(route('clients.ad-campaigns.index', $client));
        $this->assertSame('900000001', $target->refresh()->google_ads_campaign_id);

        $this->post(route('clients.ad-campaigns.bind', [$client, $ignored]), ['target_id' => $target->id])
            ->assertSessionHasErrorsIn('adCampaign'.$ignored->id, 'target_id');
        $this->assertSame('900000001', $target->refresh()->google_ads_campaign_id, 'An existing link is never replaced.');

        $newTarget = ['tag' => '新客', 'social_platform' => 'instagram', 'starts_on' => '2026-11-01', 'ends_on' => '2027-01-31'];
        $this->post(route('clients.ad-campaigns.targets.store', [$client, $created]), $newTarget)
            ->assertRedirect(route('clients.ad-campaigns.index', $client));
        $createdTarget = SocialEngagementTarget::withoutGlobalScopes()->where('meta_campaign_id', '120000001')->sole();
        $this->assertSame($client->id, $createdTarget->client_id);
        $this->assertSame($owner->id, $createdTarget->user_id);
        $this->post(route('clients.ad-campaigns.targets.store', [$client, $created]), $newTarget)
            ->assertSessionHasErrorsIn('adCampaign'.$created->id, 'tag');

        $this->patch(route('clients.ad-campaigns.update', [$client, $ignored]), ['ignored' => '1']);
        $this->assertSame($owner->id, $ignored->refresh()->ignored_by_user_id);
        $this->patch(route('clients.ad-campaigns.update', [$client, $ignored]), ['ignored' => '0']);
        $this->assertNull($ignored->refresh()->ignored_at);
    }

    public function test_creating_a_campaign_respects_the_plan_limit(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->createTarget($client);
        $campaign = ClientAdCampaign::factory()->create(['client_id' => $client->id]);
        Organization::query()->updateOrCreate(['owner_user_id' => $owner->id], ['name' => '組織', 'is_enabled' => true])
            ->forceFill(['campaign_limit' => 1])
            ->save();

        $this->actingAs($owner)
            ->post(route('clients.ad-campaigns.targets.store', [$client, $campaign]), [
                'tag' => '超額', 'social_platform' => 'facebook', 'starts_on' => '2026-11-01', 'ends_on' => '2026-12-01',
            ])
            ->assertSessionHasErrorsIn('adCampaign'.$campaign->id, ['tag' => '此組織已達活動數上限，請聯絡平台管理員調整方案。']);

        $this->assertSame(1, SocialEngagementTarget::withoutGlobalScopes()->count());
    }

    public function test_other_tenants_other_clients_and_read_only_members_cannot_manage_campaigns(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $campaign = ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_name' => '機密活動']);
        ['owner' => $otherOwner, 'client' => $otherClient] = $this->createClient();
        $foreignTarget = $this->createTarget($otherClient);
        $member = User::factory()->create();
        WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_READ_ONLY,
            'client_scope' => WorkspaceMembership::CLIENT_SCOPE_ALL,
        ]);

        $this->actingAs($otherOwner)->get(route('clients.ad-campaigns.index', $client))->assertNotFound();
        $this->patch(route('clients.ad-campaigns.update', [$otherClient, $campaign]), ['ignored' => '1'])->assertNotFound();
        $this->actingAs($owner)
            ->post(route('clients.ad-campaigns.bind', [$client, $campaign]), ['target_id' => $foreignTarget->id])
            ->assertSessionHasErrorsIn('adCampaign'.$campaign->id, 'target_id');
        $this->actingAs($member)
            ->get(route('clients.ad-campaigns.index', $client))
            ->assertOk()
            ->assertSee('機密活動')
            ->assertDontSee('立即盤點');
        $this->patch(route('clients.ad-campaigns.update', [$client, $campaign]), ['ignored' => '1'])->assertForbidden();
        $this->post(route('clients.ad-campaigns.refresh', $client))->assertForbidden();

        $this->assertNull($campaign->refresh()->ignored_at);
    }

    public function test_unmanaged_spend_rule_alerts_once_per_month_above_the_threshold(): void
    {
        Mail::fake();
        ['client' => $client] = $this->createClient();
        $this->createTarget($client, ['google_ads_campaign_id' => '900000001']);
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '900000001', 'spend_amount' => '8000']);
        ClientAdCampaign::factory()->create(['client_id' => $client->id, 'campaign_id' => '900000002', 'spend_amount' => '2000']);
        $rule = MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_UNMANAGED_SPEND, '10')->create(['client_id' => $client->id]);
        MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_UNMANAGED_SPEND, '20')->create(['client_id' => $client->id]);

        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-11-28 07:23:00', 'Asia/Taipei'));
        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);

        $this->assertDatabaseCount('marketing_alert_events', 1);
        $this->assertStringContainsString('有 1 個廣告活動未納管，花費 TWD 2,000，占總花費 20.0%', $rule->events()->sole()->message);
    }

    /** @return array{owner: User, client: Client} */
    private function createClient(): array
    {
        $owner = User::factory()->create();

        return ['owner' => $owner, 'client' => $owner->clients()->create(['name' => '盤點客戶'])];
    }

    /** @param array<string, mixed> $attributes */
    private function createTarget(Client $client, array $attributes = []): SocialEngagementTarget
    {
        $target = SocialEngagementTarget::factory()->create($attributes + [
            'client_id' => $client->id,
            'tag' => '進行中活動',
            'social_platform' => 'facebook',
            'starts_on' => '2026-11-01',
            'ends_on' => '2026-12-31',
        ]);
        $target->forceFill(['user_id' => $client->user_id, 'workspace_id' => $client->workspace_id])->save();

        return $target;
    }

    private function connectGoogleAds(User $owner, Client $client): void
    {
        $connection = GoogleAdsConnection::factory()->create(['user_id' => $owner->id]);
        GoogleAdsClientAccount::withoutGlobalScopes()->create([
            'google_ads_connection_id' => $connection->id,
            'client_id' => $client->id,
            'customer_id' => '1234567890',
            'customer_name' => 'Google 帳戶',
            'currency_code' => 'TWD',
        ]);
    }

    private function connectMeta(User $owner, Client $client): void
    {
        $connection = MetaMarketingConnection::factory()->create(['user_id' => $owner->id]);
        MetaMarketingClientAccount::withoutGlobalScopes()->create([
            'meta_marketing_connection_id' => $connection->id,
            'client_id' => $client->id,
            'ad_account_id' => '12345',
            'ad_account_name' => 'Meta 帳戶',
            'currency_code' => 'TWD',
        ]);
    }

    /** @return array<string, mixed> */
    private function googleRow(string $campaignId, string $name, string $costMicros): array
    {
        return [
            'customer' => ['id' => '1234567890', 'currencyCode' => 'TWD'],
            'campaign' => ['id' => $campaignId, 'name' => $name],
            'metrics' => ['costMicros' => $costMicros],
        ];
    }

    /** @return array<string, string> */
    private function metaRow(string $campaignId, string $name, string $spend): array
    {
        return ['account_id' => '12345', 'campaign_id' => $campaignId, 'campaign_name' => $name, 'spend' => $spend, 'account_currency' => 'TWD'];
    }
}
