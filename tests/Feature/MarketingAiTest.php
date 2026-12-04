<?php

namespace Tests\Feature;

use App\Models\ClientAdPlatformDailyMetric;
use App\Models\ClientTask;
use App\Models\MarketingAiRequest;
use App\Models\User;
use App\Models\WorkspaceMembership;
use App\Services\MarketingAdvisor;
use App\Services\MarketingInsightException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingAiTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{kind: string, question: string|null, payload: array<string, mixed>}> */
    private array $calls = [];

    private bool $fails = false;

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->app->instance(MarketingAdvisor::class, new class($test) implements MarketingAdvisor
        {
            public function __construct(private readonly MarketingAiTest $test) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function answer(string $question, array $payload): array
            {
                $this->test->record('question', $question, $payload);

                return ['content' => ['answer' => 'TikTok 轉換成本上升 30%。', 'evidence' => ['CPA 由 250 升到 325'], 'next_steps' => ['暫停表現最差的素材']], 'model' => 'test-model', 'input_tokens' => 10, 'output_tokens' => 5];
            }

            public function analyzePortfolio(array $payload): array
            {
                $this->test->record('portfolio', null, $payload);

                return ['content' => ['summary' => '整體穩定。', 'patterns' => ['多數客戶轉換下滑'], 'priorities' => [['client' => '甲客戶', 'reason' => '有逾期任務']], 'recommendations' => ['本週先處理甲客戶']], 'model' => 'test-model', 'input_tokens' => 10, 'output_tokens' => 5];
            }
        });
    }

    /** @param array<string, mixed> $payload */
    public function record(string $kind, ?string $question, array $payload): void
    {
        if ($this->fails) {
            throw new MarketingInsightException('Claude API 目前請求過多，請稍後再試。');
        }

        $this->calls[] = compact('kind', 'question', 'payload');
    }

    public function test_marketer_asks_about_a_client_and_sees_the_answer_with_evidence(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '甲客戶']);
        ClientAdPlatformDailyMetric::factory()->create(['client_id' => $client->id, 'metric_on' => now('Asia/Taipei')->subDays(2)->toDateString(), 'campaign_name' => 'TikTok 活動']);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '更換素材']);

        $this->actingAs($owner)
            ->post(route('clients.ai-questions.store', $client), ['question' => '為什麼 CPA 變高？', 'period_days' => '30'])
            ->assertRedirect(route('clients.ai-questions.index', $client));

        $this->assertCount(1, $this->calls);
        $this->assertSame('為什麼 CPA 變高？', $this->calls[0]['question']);
        $this->assertSame('更換素材', $this->calls[0]['payload']['open_tasks'][0]['title']);
        $request = MarketingAiRequest::query()->sole();
        $this->assertSame(MarketingAiRequest::STATUS_COMPLETED, $request->status);
        $this->assertNull($request->fresh()->input_payload);

        $this->actingAs($owner)
            ->get(route('clients.ai-questions.index', $client))
            ->assertOk()
            ->assertSee('TikTok 轉換成本上升 30%。')
            ->assertSee('CPA 由 250 升到 325')
            ->assertSee('暫停表現最差的素材');

        $this->actingAs(User::factory()->create())->get(route('clients.ai-questions.index', $client))->assertNotFound();
    }

    public function test_portfolio_analysis_covers_visible_clients_and_failures_are_shown(): void
    {
        $owner = User::factory()->create();
        $first = $owner->clients()->create(['name' => '甲客戶']);
        $second = $owner->clients()->create(['name' => '乙客戶']);
        ClientTask::factory()->create(['client_id' => $first->id, 'due_on' => now('Asia/Taipei')->subDays(3)->toDateString()]);
        $member = User::factory()->create();
        $membership = WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_EDITOR,
            'client_scope' => WorkspaceMembership::CLIENT_SCOPE_SELECTED,
        ]);
        $membership->clients()->sync([$second->id]);

        $this->actingAs($owner)->post(route('ai.portfolio-analysis.store'), ['period_days' => '30'])->assertRedirect(route('ai.portfolio-analysis.index'));
        $payload = $this->calls[0]['payload'];
        $this->assertEqualsCanonicalizing(['甲客戶', '乙客戶'], array_column($payload['clients'], 'client'));
        $this->assertSame(1, array_column($payload['clients'], 'overdue_tasks', 'client')['甲客戶']);
        $this->actingAs($owner)->get(route('ai.portfolio-analysis.index'))->assertOk()->assertSee('有逾期任務')->assertSee('多數客戶轉換下滑');

        $this->actingAs($member)->post(route('ai.portfolio-analysis.store'), ['period_days' => '7']);
        $this->assertSame(['乙客戶'], array_column($this->calls[1]['payload']['clients'], 'client'));

        $this->fails = true;
        $this->actingAs($owner)->post(route('ai.portfolio-analysis.store'), ['period_days' => '7']);
        $this->actingAs($owner)->get(route('ai.portfolio-analysis.index'))->assertSee('Claude API 目前請求過多');
    }

    public function test_monthly_limit_blocks_new_requests(): void
    {
        config(['services.anthropic.monthly_ai_request_limit' => 1]);
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '甲客戶']);

        $this->actingAs($owner)->post(route('clients.ai-questions.store', $client), ['question' => '第一個問題', 'period_days' => '7']);
        $this->actingAs($owner)
            ->post(route('clients.ai-questions.store', $client), ['question' => '第二個問題', 'period_days' => '7'])
            ->assertSessionHasErrors('question');

        $this->assertCount(1, $this->calls);
    }
}
