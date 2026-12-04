<?php

namespace Tests\Feature;

use App\Models\Monitor;
use App\Models\MonitorWebVital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientWebVitalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_collection_stores_field_and_lab_values_and_skips_recent_pages(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/pagespeedonline/*' => fn (Request $request) => str_contains($request->url(), 'broken')
                ? Http::response(['error' => ['message' => 'Lighthouse returned error: NO_FCP']], 500)
                : Http::response([
                    'lighthouseResult' => [
                        'categories' => ['performance' => ['score' => 0.62]],
                        'audits' => [
                            'largest-contentful-paint' => ['numericValue' => 4870.4],
                            'cumulative-layout-shift' => ['numericValue' => 0.031],
                            'total-blocking-time' => ['numericValue' => 410],
                            'first-contentful-paint' => ['numericValue' => 1800],
                        ],
                    ],
                    'loadingExperience' => [
                        'overall_category' => 'AVERAGE',
                        'metrics' => [
                            'LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 3100],
                            'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['percentile' => 28],
                            'INTERACTION_TO_NEXT_PAINT' => ['percentile' => 180],
                        ],
                    ],
                ]),
        ]);
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '速度客戶']);
        $monitor = Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'name' => '活動頁', 'url' => 'https://example.com/landing', 'url_hash' => Monitor::fingerprintUrl('https://example.com/landing')]);
        $broken = Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'name' => '壞掉的頁', 'url' => 'https://example.com/broken', 'url_hash' => Monitor::fingerprintUrl('https://example.com/broken')]);
        Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => null, 'url' => 'https://example.com/no-client', 'url_hash' => Monitor::fingerprintUrl('https://example.com/no-client')]);

        $this->artisan('web-vitals:collect')->assertExitCode(0);
        $this->artisan('web-vitals:collect')->assertExitCode(0);

        Http::assertSentCount(2);
        $vital = $monitor->webVitals()->sole();
        $this->assertSame(62, $vital->performance_score);
        $this->assertSame(3100, $vital->field_lcp_ms);
        $this->assertSame('0.280', $vital->field_cls);
        $this->assertSame(['lcp' => 3100, 'cls' => 0.28, 'inp' => 180, 'source' => '真實使用者'], $vital->coreValues());
        $this->assertSame(MonitorWebVital::RATING_NEEDS_IMPROVEMENT, MonitorWebVital::rating('lcp', 3100));
        $this->assertStringContainsString('NO_FCP', (string) $broken->webVitals()->sole()->error);

        $this->actingAs($owner)
            ->get(route('clients.web-vitals', $client))
            ->assertOk()
            ->assertSee('3.1 秒')
            ->assertSee('180 毫秒')
            ->assertSee('真實使用者')
            ->assertSee('檢測失敗：', false);

        $this->actingAs(User::factory()->create())->get(route('clients.web-vitals', $client))->assertNotFound();
    }
}
