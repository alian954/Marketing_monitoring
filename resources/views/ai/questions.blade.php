@extends('layouts.app')

@section('title', $client->name.'｜AI 行銷問答')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">AI 行銷問答</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜AI 行銷問答</h1>
            <p class="page-description">用自然語言詢問此客戶的成效，例如「這個月轉換為什麼下降？」「哪個活動應該加預算？」。AI 只根據平台已同步的數據回答，並列出依據；結論請在執行前確認。本月已使用 {{ $monthlyUsed }}@if ($monthlyLimit > 0) / {{ $monthlyLimit }}@endif 次。</p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('clients.cross-platform', $client) }}">跨平台總覽</a>
            <a class="button button-secondary" href="{{ route('ai.portfolio-analysis.index') }}">跨客戶 AI 分析</a>
        </div>
    </div>

    @if ($hasPending)
        <meta http-equiv="refresh" content="8">
        <div class="alert alert-warning spaced-top" role="status"><p>AI 正在回答，頁面會自動重新整理。</p></div>
    @endif

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="ai-ask-title">
            <div class="panel-header">
                <h2 id="ai-ask-title" class="panel-title">提問</h2>
            </div>
            <div class="panel-body">
                @unless ($isConfigured)
                    <p class="field-help">尚未設定 AI 服務（ANTHROPIC_API_KEY），目前無法提問。</p>
                @endunless
                <form action="{{ route('clients.ai-questions.store', $client) }}" method="POST" aria-labelledby="ai-ask-title">
                    @csrf
                    <div class="field-group">
                        <label class="field-label" for="ai-question">問題</label>
                        <textarea class="field-textarea{{ $errors->has('question') ? ' is-invalid' : '' }}" id="ai-question" name="question" rows="3" minlength="4" maxlength="500" required placeholder="例：最近 30 天 Meta 的 CPA 為什麼變高？應該怎麼調整？">{{ old('question') }}</textarea>
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="ai-period">分析期間</label>
                        <select class="field-select" id="ai-period" name="period_days">
                            @foreach ($periodOptions as $value => $days)
                                <option value="{{ $value }}" @selected(old('period_days', '30') === $value)>最近 {{ $days }} 天</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit" @disabled(! $isConfigured)>詢問 AI</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    <section class="panel spaced-top" aria-labelledby="ai-history-title">
        <div class="panel-header">
            <h2 id="ai-history-title" class="panel-title">問答紀錄</h2>
        </div>
        @if ($requests->isEmpty())
            <p class="empty-copy panel-body">尚未提問。</p>
        @else
            <ol class="task-activity-list panel-body">
                @foreach ($requests as $aiRequest)
                    <li class="task-activity">
                        <p class="task-activity-meta">
                            <strong>{{ $aiRequest->requestedBy?->name ?? '—' }}</strong>
                            <span>{{ $aiRequest->from_on->format('Y/n/j') }}－{{ $aiRequest->to_on->format('Y/n/j') }}</span>
                            <time class="secondary-text" datetime="{{ $aiRequest->created_at->toIso8601String() }}">{{ $aiRequest->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time>
                        </p>
                        <p class="task-description"><strong>問：</strong>{{ $aiRequest->question }}</p>
                        @if ($aiRequest->status === \App\Models\MarketingAiRequest::STATUS_COMPLETED)
                            <p class="task-description"><strong>答：</strong>{{ $aiRequest->content['answer'] ?? '' }}</p>
                            @if (($aiRequest->content['evidence'] ?? []) !== [])
                                <p class="secondary-text">依據</p>
                                <ul class="insight-task-list">@foreach ($aiRequest->content['evidence'] as $evidence)<li>{{ $evidence }}</li>@endforeach</ul>
                            @endif
                            @if (($aiRequest->content['next_steps'] ?? []) !== [])
                                <p class="secondary-text">建議下一步</p>
                                <ul class="insight-task-list">@foreach ($aiRequest->content['next_steps'] as $step)<li>{{ $step }}</li>@endforeach</ul>
                            @endif
                        @elseif ($aiRequest->status === \App\Models\MarketingAiRequest::STATUS_FAILED || ! $aiRequest->isPending())
                            <p class="field-error">{{ $aiRequest->error_message ?? 'AI 回答逾時，請重新提問。' }}</p>
                        @else
                            <p class="secondary-text">AI 回答中…</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
@endsection
