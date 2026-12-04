<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateMarketingAiResponse;
use App\Models\Client;
use App\Models\MarketingAiRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\MarketingAdvisor;
use App\Services\MarketingAiPayloadBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * AI questions about one client and the AI analysis across all clients.
 */
class MarketingAiController extends Controller
{
    /** @var array<string, int> */
    private const PERIOD_OPTIONS = ['7' => 7, '30' => 30, '90' => 90];

    public function __construct(
        private readonly MarketingAiPayloadBuilder $payloadBuilder,
        private readonly MarketingAdvisor $advisor,
    ) {}

    public function questions(Request $request, Client $client): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $requests = MarketingAiRequest::query()
            ->forWorkspace($user->workspaceOwnerId())
            ->where('kind', MarketingAiRequest::KIND_QUESTION)
            ->where('client_id', $client->getKey())
            ->with('requestedBy:id,name')
            ->latest('id')
            ->limit(30)
            ->get();

        return $this->view('ai.questions', $user, [
            'client' => $client,
            'requests' => $requests,
            'hasPending' => $requests->contains(static fn (MarketingAiRequest $aiRequest): bool => $aiRequest->isPending()),
        ]);
    }

    public function ask(Request $request, Client $client): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'question' => ['required', 'string', 'min:4', 'max:500'],
            'period_days' => ['required', 'string', Rule::in(array_keys(self::PERIOD_OPTIONS))],
        ], [
            'question.required' => '請輸入問題。',
            'question.min' => '問題至少 4 個字。',
            'question.max' => '問題不得超過 500 個字。',
            'period_days.*' => '請選擇分析期間。',
        ]);

        if ($error = $this->limitError($user)) {
            return back()->withErrors(['question' => $error])->withInput();
        }

        $period = $this->period((int) $validated['period_days']);
        $aiRequest = MarketingAiRequest::query()->create([
            'workspace_owner_user_id' => $user->workspaceOwnerId(),
            'client_id' => $client->getKey(),
            'requested_by_user_id' => $user->getKey(),
            'kind' => MarketingAiRequest::KIND_QUESTION,
            'question' => trim($validated['question']),
            'input_payload' => $this->payloadBuilder->forClient($client, $user, $period),
            'status' => MarketingAiRequest::STATUS_PENDING,
            'from_on' => $period['from'],
            'to_on' => $period['to'],
        ]);
        GenerateMarketingAiResponse::dispatch((int) $aiRequest->getKey());

        return redirect()->route('clients.ai-questions.index', $client)->with('status', 'AI 正在分析數據並回答，通常需要 10 到 60 秒。');
    }

    public function portfolio(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $analyses = MarketingAiRequest::query()
            ->forWorkspace($user->workspaceOwnerId())
            ->where('kind', MarketingAiRequest::KIND_PORTFOLIO)
            ->with('requestedBy:id,name')
            ->latest('id')
            ->limit(10)
            ->get();

        return $this->view('ai.portfolio', $user, [
            'analyses' => $analyses,
            'hasPending' => $analyses->contains(static fn (MarketingAiRequest $aiRequest): bool => $aiRequest->isPending()),
            'clientLimit' => MarketingAiPayloadBuilder::PORTFOLIO_CLIENT_LIMIT,
            'canSeeAllClients' => $user->workspaceClientIds() === null,
        ]);
    }

    public function analyzePortfolio(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'period_days' => ['required', 'string', Rule::in(array_keys(self::PERIOD_OPTIONS))],
        ], ['period_days.*' => '請選擇分析期間。']);

        if ($error = $this->limitError($user)) {
            return back()->withErrors(['period_days' => $error]);
        }

        if (! Client::query()->exists()) {
            return back()->withErrors(['period_days' => '尚未建立客戶。']);
        }

        $period = $this->period((int) $validated['period_days']);
        $aiRequest = MarketingAiRequest::query()->create([
            'workspace_owner_user_id' => $user->workspaceOwnerId(),
            'requested_by_user_id' => $user->getKey(),
            'kind' => MarketingAiRequest::KIND_PORTFOLIO,
            'input_payload' => $this->payloadBuilder->forPortfolio($user, $period, CarbonImmutable::now()),
            'status' => MarketingAiRequest::STATUS_PENDING,
            'from_on' => $period['from'],
            'to_on' => $period['to'],
        ]);
        GenerateMarketingAiResponse::dispatch((int) $aiRequest->getKey());

        return redirect()->route('ai.portfolio-analysis.index')->with('status', 'AI 正在比較所有客戶的數據，通常需要 30 秒到 2 分鐘。');
    }

    private function limitError(User $user): ?string
    {
        if (! $this->advisor->isConfigured()) {
            return '尚未設定 AI 服務（ANTHROPIC_API_KEY），請聯絡系統管理員。';
        }

        $limit = Organization::aiMonthlyRequestLimitForOwner($user->workspaceOwnerId());

        if ($limit > 0 && MarketingAiRequest::monthlyCount($user->workspaceOwnerId()) >= $limit) {
            return '本月 AI 問答與分析已達 '.$limit.' 次上限，下個月會重新計算。';
        }

        return null;
    }

    /**
     * @return array{from: string, to: string}
     */
    private function period(int $days): array
    {
        $yesterday = CarbonImmutable::now('Asia/Taipei')->startOfDay()->subDay();

        return ['from' => $yesterday->subDays($days - 1)->toDateString(), 'to' => $yesterday->toDateString()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function view(string $view, User $user, array $data): Response
    {
        $limit = Organization::aiMonthlyRequestLimitForOwner($user->workspaceOwnerId());

        return response()
            ->view($view, $data + [
                'periodOptions' => self::PERIOD_OPTIONS,
                'isConfigured' => $this->advisor->isConfigured(),
                'monthlyUsed' => MarketingAiRequest::monthlyCount($user->workspaceOwnerId()),
                'monthlyLimit' => $limit,
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
