<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAdPlatformDailyMetric;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\User;
use App\Services\ClientConversionTrackingHealth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClientTrackingHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-29 10:00:00', 'Asia/Taipei'));
    }

    public function test_conversions_that_stop_while_spend_continues_and_missing_tags_are_critical(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->createDailyMetrics($client, static fn (int $daysAgo): string => $daysAgo <= 4 ? '0' : '4');
        $monitor = Monitor::factory()->create([
            'user_id' => $owner->id,
            'client_id' => $client->id,
            'name' => '活動頁',
            'expected_tracking_tags' => ['gtm'],
        ]);
        Incident::factory()->create(['monitor_id' => $monitor->id, 'rule_key' => 'tracking_tags', 'state' => Incident::STATE_OPEN]);

        $health = app(ClientConversionTrackingHealth::class)->evaluate($client, $owner, CarbonImmutable::now());
        $statuses = array_column($health['checks'], 'status', 'key');

        $this->assertSame(ClientConversionTrackingHealth::STATUS_CRITICAL, $health['overall']);
        $this->assertSame(ClientConversionTrackingHealth::STATUS_CRITICAL, $statuses['tracking_tags']);
        $this->assertSame(ClientConversionTrackingHealth::STATUS_CRITICAL, $statuses['conversions_stopped']);
        $this->assertSame(ClientConversionTrackingHealth::STATUS_WARNING, $statuses['conversions_drop']);
        $this->assertSame(ClientConversionTrackingHealth::STATUS_WARNING, $statuses['ga4_alignment']);

        $this->actingAs($owner)
            ->get(route('clients.tracking-health', $client))
            ->assertOk()
            ->assertSee('頁面缺少追蹤碼：活動頁')
            ->assertSee('最近 3 天仍有花費，但平台回報的轉換為 0', false)
            ->assertSee('無轉換');
    }

    public function test_steady_conversions_pass_and_other_workspaces_cannot_view(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $this->createDailyMetrics($client, static fn (int $daysAgo): string => '4');

        $statuses = array_column(app(ClientConversionTrackingHealth::class)->evaluate($client, $owner, CarbonImmutable::now())['checks'], 'status', 'key');

        $this->assertSame(ClientConversionTrackingHealth::STATUS_OK, $statuses['conversions_stopped']);
        $this->assertSame(ClientConversionTrackingHealth::STATUS_OK, $statuses['conversions_drop']);
        $this->assertSame(ClientConversionTrackingHealth::STATUS_UNKNOWN, $statuses['tracking_tags']);

        $this->actingAs(User::factory()->create())
            ->get(route('clients.tracking-health', $client))
            ->assertNotFound();
    }

    /** @return array{owner: User, client: Client} */
    private function createClient(): array
    {
        $owner = User::factory()->create();

        return ['owner' => $owner, 'client' => $owner->clients()->create(['name' => '追蹤客戶'])];
    }

    /** @param callable(int): string $conversions */
    private function createDailyMetrics(Client $client, callable $conversions): void
    {
        foreach (range(1, 28) as $daysAgo) {
            ClientAdPlatformDailyMetric::factory()->create([
                'client_id' => $client->id,
                'platform' => ClientAdPlatformDailyMetric::PLATFORM_TIKTOK,
                'metric_on' => CarbonImmutable::now('Asia/Taipei')->subDays($daysAgo)->toDateString(),
                'campaign_name' => 'TikTok 活動',
                'spend' => '1000',
                'conversions' => $conversions($daysAgo),
            ]);
        }
    }
}
