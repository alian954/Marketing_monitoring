<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientReportShare;
use App\Models\ClientTrackedKeyword;
use App\Models\GoogleSearchConsoleClientSite;
use App\Models\GoogleSearchConsoleConnection;
use App\Models\MarketingAlertRule;
use App\Models\Monitor;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientKeywordAndCompetitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 02:00:00');
        config([
            'services.google_search_console.client_id' => 'google-search-console-client',
            'services.google_search_console.client_secret' => 'google-search-console-secret',
        ]);
    }

    public function test_keywords_are_added_normalized_and_deduplicated(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        ClientTrackedKeyword::factory()->create(['client_id' => $client->id, 'keyword' => '台北 牙醫']);

        $this->actingAs($owner)
            ->post(route('clients.keywords.store', $client), [
                'keywords' => "台北  牙醫\nInvisalign 價格, 隱形矯正\n隱形矯正",
                'target_position' => '3',
            ])
            ->assertSessionHas('status', '已新增 2 個追蹤關鍵字（已略過重複的關鍵字）。');

        $this->assertSame(['invisalign 價格', '台北 牙醫', '隱形矯正'], $client->trackedKeywords()->orderBy('keyword')->pluck('keyword')->all());
        $this->assertSame(3, $client->trackedKeywords()->where('keyword', '隱形矯正')->value('target_position'));

        $this->post(route('clients.keywords.store', $client), ['keywords' => '', 'target_position' => '0'])
            ->assertSessionHasErrors(['keywords', 'target_position']);
    }

    public function test_keyword_rule_alerts_on_drops_and_disappearing_keywords_once_per_measurement(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        $this->createRankings($client, '下跌', [4.0, 7.5]);
        $this->createRankings($client, '小跌', [4.0, 6.0]);
        $this->createRankings($client, '上升', [9.0, 2.0]);
        $this->createRankings($client, '消失', [8.2, null]);
        $this->createRankings($client, '一直沒有', [null, null]);
        $rule = MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_KEYWORD_DROP, '3')->create(['client_id' => $client->id]);

        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);
        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);

        $this->assertEqualsCanonicalizing([
            '關鍵字「下跌」平均排名由 4.0 下跌到 7.5（下跌 3.5 名）。',
            '關鍵字「消失」本週沒有搜尋曝光，前週平均排名 8.2。',
        ], $rule->events()->pluck('message')->all());
        $this->actingAs($owner)->get(route('clients.marketing-alerts.index', $client))->assertOk()->assertSee('關鍵字「下跌」');
    }

    public function test_stale_rankings_do_not_alert(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        $this->createRankings($client, '下跌', [4.0, 9.0]);
        MarketingAlertRule::factory()->metric(MarketingAlertRule::METRIC_KEYWORD_DROP, '3')->create(['client_id' => $client->id]);
        $this->travelTo('2026-12-23 02:00:00');

        $this->artisan('marketing-alerts:evaluate')->assertExitCode(0);

        $this->assertDatabaseCount('marketing_alert_events', 0);
    }

    public function test_shared_report_shows_rankings_of_its_period_only_when_the_section_is_selected(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        $this->createRankings($client, '隱形矯正', [4.0, 7.5]);
        $share = fn (string $token, array $sections, string $to, string $locale = 'zh_TW') => $client->reportShares()->create([
            'name' => '報表', 'token_hash' => hash('sha256', $token), 'report_sections' => $sections,
            'report_starts_on' => '2026-11-01', 'report_ends_on' => $to, 'expires_at' => now()->addDay(), 'locale' => $locale,
        ]);
        $share(str_repeat('a', 64), [ClientReportShare::SECTION_KEYWORD_RANKINGS], '2026-11-20');
        $share(str_repeat('b', 64), [ClientReportShare::SECTION_META_MARKETING], '2026-11-20');
        $share(str_repeat('c', 64), [ClientReportShare::SECTION_KEYWORD_RANKINGS], '2026-11-15');
        $share(str_repeat('d', 64), [ClientReportShare::SECTION_KEYWORD_RANKINGS], '2026-11-20', 'en');

        $this->get(route('client-report-shares.public', str_repeat('a', 64)))->assertOk()->assertSee('隱形矯正')->assertSee('7.5')->assertSee('-3.5');
        $this->get(route('client-report-shares.public', str_repeat('b', 64)))->assertOk()->assertDontSee('隱形矯正');
        $this->get(route('client-report-shares.public', str_repeat('c', 64)))->assertOk()->assertSee('4.0')->assertDontSee('7.5');
        $this->get(route('client-report-shares.public', str_repeat('d', 64)))->assertOk()->assertSee('Keyword rankings');
        $csv = $this->get(route('client-report-shares.public.export', str_repeat('a', 64)))->assertOk()->streamedContent();
        $this->assertStringContainsString('前週平均排名', $csv);
        $this->assertStringContainsString('隱形矯正,7.5,4,', $csv);
    }

    /** @param array{float|null, float|null} $positions Previous and latest weekly position. */
    private function createRankings(Client $client, string $keyword, array $positions): void
    {
        $tracked = ClientTrackedKeyword::factory()->create(['client_id' => $client->id, 'keyword' => $keyword]);

        foreach (['2026-11-13', '2026-11-20'] as $index => $measuredOn) {
            $tracked->rankings()->create(['measured_on' => $measuredOn, 'position' => $positions[$index], 'clicks' => 5, 'impressions' => 50]);
        }
    }

    public function test_weekly_sync_stores_positions_from_search_console(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        $connection = GoogleSearchConsoleConnection::factory()->for($owner)->create(['refresh_token' => 'refresh-token']);
        GoogleSearchConsoleClientSite::withoutGlobalScopes()->create([
            'google_search_console_connection_id' => $connection->id,
            'client_id' => $client->id,
            'site_url' => 'https://dental.example/',
        ]);
        $ranked = ClientTrackedKeyword::factory()->create(['client_id' => $client->id, 'keyword' => '隱形矯正', 'target_position' => 3]);
        $missing = ClientTrackedKeyword::factory()->create(['client_id' => $client->id, 'keyword' => 'c++ 補習']);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token', 'expires_in' => 3600]),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(['rows' => [
                ['keys' => ['隱形矯正'], 'clicks' => 12, 'impressions' => 400, 'ctr' => 0.03, 'position' => 2.46],
            ]]),
        ]);

        $this->artisan('keywords:sync-rankings')->assertExitCode(0);

        Http::assertSent(function (ClientRequest $request): bool {
            if (! str_contains($request->url(), 'searchAnalytics')) {
                return false;
            }

            $filter = $request->data()['dimensionFilterGroups'][0]['filters'][0];

            return $request->data()['startDate'] === '2026-11-13'
                && $request->data()['endDate'] === '2026-11-19'
                && $filter['operator'] === 'includingRegex'
                && $filter['expression'] === '^(c\+\+ 補習|隱形矯正)$';
        });
        $ranking = $ranked->rankings()->sole();
        $this->assertSame('2026-11-19', $ranking->measured_on->toDateString());
        $this->assertSame('2.46', $ranking->position);
        $this->assertSame(12, $ranking->clicks);
        $this->assertSame('3.00', $ranking->ctr_percent);
        $this->assertNull($missing->rankings()->sole()->position);

        $this->actingAs($owner)
            ->get(route('clients.keywords.index', $client))
            ->assertOk()
            ->assertSee('隱形矯正')
            ->assertSee('2.5')
            ->assertSee('已達成');
    }

    public function test_refresh_without_a_search_console_site_reports_an_error(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        ClientTrackedKeyword::factory()->create(['client_id' => $client->id]);

        $this->actingAs($owner)
            ->post(route('clients.keywords.refresh', $client))
            ->assertSessionHasErrors('refresh');
        $this->get(route('clients.keywords.index', $client))->assertSee('尚未設定 Search Console 網站');
    }

    public function test_competitor_page_lists_tagged_monitors_and_prefills_the_monitor_form(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'name' => '對手 A 價格頁', 'label' => '競品, 價格']);
        Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'name' => '自家官網', 'label' => '正式環境', 'url' => 'https://own-site.example/', 'url_hash' => Monitor::fingerprintUrl('https://own-site.example/')]);

        $this->actingAs($owner)
            ->get(route('clients.competitors.index', $client))
            ->assertOk()
            ->assertSee('對手 A 價格頁')
            ->assertDontSee('自家官網');

        $this->get(route('monitors.create', ['client_id' => $client->id, 'preset' => 'competitor']))
            ->assertOk()
            ->assertSee('value="競品"', false);
    }

    public function test_read_only_members_cannot_change_keywords_and_other_workspaces_are_blocked(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => 'SEO 客戶']);
        $keyword = ClientTrackedKeyword::factory()->create(['client_id' => $client->id]);
        $otherClient = $owner->clients()->create(['name' => '另一客戶']);
        $member = User::factory()->create();
        WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_READ_ONLY,
            'client_scope' => WorkspaceMembership::CLIENT_SCOPE_ALL,
        ]);

        $this->actingAs($owner)->delete(route('clients.keywords.destroy', [$otherClient, $keyword]))->assertNotFound();
        $this->actingAs($member)->delete(route('clients.keywords.destroy', [$client, $keyword]))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('clients.keywords.index', $client))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('clients.competitors.index', $client))->assertNotFound();
        $this->assertDatabaseCount('client_tracked_keywords', 1);
    }
}
