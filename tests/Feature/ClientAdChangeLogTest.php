<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAdChangeLog;
use App\Models\GoogleAdsClientAccount;
use App\Models\GoogleAdsConnection;
use App\Models\MarketingAlertRule;
use App\Models\MetaMarketingClientAccount;
use App\Models\MetaMarketingConnection;
use App\Models\SocialEngagementTarget;
use App\Models\User;
use App\Services\ClientMarketingTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientAdChangeLogTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $google = ['account' => 'ENABLED', 'campaign' => 'ELIGIBLE', 'name' => 'Google 活動', 'budget' => '3000000000'];

    /** @var array<string, mixed> */
    private array $meta = ['account' => 1, 'campaign' => 'ACTIVE', 'daily_budget' => '500000'];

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

    public function test_status_name_and_budget_changes_are_logged_after_the_first_read(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();

        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->assertDatabaseCount('client_ad_change_logs', 0);
        $this->assertSame(4, $client->adCampaignStates()->count());

        $this->google['campaign'] = 'PAUSED';
        $this->google['name'] = 'Google 活動－雙11';
        $this->google['budget'] = '3600000000';
        $this->meta['account'] = 3;
        $this->meta['daily_budget'] = '400000';
        $this->travelTo(Carbon::parse('2026-11-27 12:17:00', 'Asia/Taipei'));
        $this->artisan('ad-delivery:check')->assertExitCode(0);
        $this->artisan('ad-delivery:check')->assertExitCode(0);

        $summaries = $client->adChangeLogs()->orderBy('id')->get()
            ->map(static fn (ClientAdChangeLog $change): string => $change->sourceLabel().'|'.$change->typeLabel().'|'.$change->summary())
            ->all();
        $this->assertEqualsCanonicalizing([
            'Google Ads|活動狀態|可投放 → 已暫停',
            'Google Ads|活動名稱|Google 活動 → Google 活動－雙11',
            'Google Ads|預算|日預算 3,000.00 → 日預算 3,600.00（+20%）',
            'Meta Ads|帳戶狀態|正常 → 有未付款項',
            'Meta Ads|預算|日預算 -20%',
        ], $summaries);
        $this->assertNotNull($client->adChangeLogs()->where('change_type', ClientAdChangeLog::TYPE_STATUS)->sole()->social_engagement_target_id);

        $timeline = app(ClientMarketingTimeline::class)->build($client, '2026-11-27', '2026-11-27');
        $this->assertCount(5, array_filter($timeline, static fn (array $entry): bool => $entry['source'] === ClientMarketingTimeline::SOURCE_AD_CHANGE));

        $change = $client->adChangeLogs()->where('change_type', ClientAdChangeLog::TYPE_BUDGET)->where('source', 'google_ads')->sole();
        $this->actingAs($owner)
            ->get(route('clients.ad-changes.index', $client))
            ->assertOk()
            ->assertSee('日預算 3,000.00 → 日預算 3,600.00（+20%）')
            ->assertDontSee('尚未啟用「投放問題」');
        $this->actingAs($owner)
            ->patch(route('clients.ad-changes.update', [$client, $change]), ['note' => '配合雙 11 加碼'])
            ->assertRedirect(route('clients.ad-changes.index', $client));
        $this->assertSame('配合雙 11 加碼', $change->fresh()->note);
        $this->assertSame($owner->id, $change->fresh()->noted_by_user_id);
        $this->actingAs($owner)
            ->get(route('clients.ad-changes.index', ['client' => $client, 'source' => 'meta_marketing']))
            ->assertOk()
            ->assertDontSee('Google 活動－雙11');
    }

    public function test_change_logs_of_other_clients_and_workspaces_are_hidden(): void
    {
        ['client' => $client] = $this->createClient();
        $change = $client->adChangeLogs()->create([
            'source' => 'google_ads',
            'subject_key' => 'account',
            'subject_name' => '廣告帳戶',
            'change_type' => ClientAdChangeLog::TYPE_ACCOUNT_STATUS,
            'from_value' => '正常',
            'to_value' => '已停權',
            'detected_at' => now(),
        ]);
        $outsider = User::factory()->create();
        $otherClient = $outsider->clients()->create(['name' => '其他客戶']);

        $this->actingAs($outsider)->get(route('clients.ad-changes.index', $client))->assertNotFound();
        $this->actingAs($outsider)
            ->patch(route('clients.ad-changes.update', [$otherClient, $change]), ['note' => '竄改'])
            ->assertNotFound();
        $this->assertNull($change->fresh()->note);
    }

    /** @return array{owner: User, client: Client} */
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
        MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_DELIVERY_ISSUE)->create([
            'client_id' => $client->id,
            'recipients' => 'ads@example.com',
        ]);

        return compact('owner', 'client');
    }

    /** @return list<array<string, mixed>> */
    private function googleRows(string $query): array
    {
        $customer = ['id' => '1234567890'];

        return match (true) {
            str_contains($query, 'FROM customer') => [['customer' => $customer + ['status' => $this->google['account']]]],
            str_contains($query, 'FROM ad_group_ad') => [],
            default => [[
                'customer' => $customer,
                'campaign' => ['id' => '900000001', 'name' => $this->google['name'], 'primaryStatus' => $this->google['campaign']],
                'campaignBudget' => ['amountMicros' => $this->google['budget']],
            ]],
        };
    }

    private function metaResponse(Request $request): mixed
    {
        return match (true) {
            str_contains($request->url(), '/campaigns') => Http::response(['data' => [[
                'id' => '120000001',
                'name' => 'Meta 活動',
                'effective_status' => $this->meta['campaign'],
                'daily_budget' => $this->meta['daily_budget'],
            ]]]),
            str_contains($request->url(), '/ads') => Http::response(['data' => []]),
            default => Http::response(['account_id' => '12345', 'account_status' => $this->meta['account']]),
        };
    }
}
