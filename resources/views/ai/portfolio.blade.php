@extends('layouts.app')

@section('title', '跨客戶 AI 分析')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.performance') }}">客戶成效</a><span aria-hidden="true">/</span>
        <span aria-current="page">跨客戶 AI 分析</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">跨客戶 AI 分析</h1>
            <p class="page-description">AI 會比較每個客戶的廣告成效與前期變化、追蹤健康、未結事件、逾期任務、待客戶審核項目與合約狀態，找出共同趨勢與最需要優先處理的客戶。最多分析前 {{ $clientLimit }} 個客戶（依名稱排序）。本月已使用 {{ $monthlyUsed }}@if ($monthlyLimit > 0) / {{ $monthlyLimit }}@endif 次。</p>
        </div>
    </div>

    @if ($hasPending)
        <meta http-equiv="refresh" content="10">
        <div class="alert alert-warning spaced-top" role="status"><p>AI 正在分析，頁面會自動重新整理。</p></div>
    @endif

    @unless ($canSeeAllClients)
        <p class="secondary-text spaced-top">你只能存取部分客戶，分析只會包含你可存取的客戶。</p>
    @endunless

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="ai-portfolio-run-title">
            <div class="panel-header">
                <h2 id="ai-portfolio-run-title" class="panel-title">產生分析</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('ai.portfolio-analysis.store') }}" method="POST" class="task-filter-form" aria-labelledby="ai-portfolio-run-title">
                    @csrf
                    <label class="sr-only" for="ai-portfolio-period">分析期間</label>
                    <select class="field-select" id="ai-portfolio-period" name="period_days">
                        @foreach ($periodOptions as $value => $days)
                            <option value="{{ $value }}" @selected($value === '30')>最近 {{ $days }} 天</option>
                        @endforeach
                    </select>
                    <button class="button button-primary" type="submit" @disabled(! $isConfigured)>開始分析</button>
                </form>
                @unless ($isConfigured)
                    <p class="field-help">尚未設定 AI 服務（ANTHROPIC_API_KEY），目前無法分析。</p>
                @endunless
            </div>
        </section>
    @endif

    @forelse ($analyses as $analysis)
        <section class="panel spaced-top" aria-labelledby="ai-analysis-{{ $analysis->id }}">
            <div class="panel-header">
                <div>
                    <h2 id="ai-analysis-{{ $analysis->id }}" class="panel-title">{{ $analysis->from_on->format('Y/n/j') }}－{{ $analysis->to_on->format('Y/n/j') }}</h2>
                    <p class="panel-description">{{ $analysis->requestedBy?->name ?? '—' }}・{{ $analysis->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</p>
                </div>
            </div>
            <div class="panel-body">
                @if ($analysis->status === \App\Models\MarketingAiRequest::STATUS_COMPLETED)
                    <p>{{ $analysis->content['summary'] ?? '' }}</p>
                    @if (($analysis->content['priorities'] ?? []) !== [])
                        <h3 class="panel-title spaced-top">優先處理</h3>
                        <ol class="insight-task-list">
                            @foreach ($analysis->content['priorities'] as $priority)
                                <li><strong>{{ $priority['client'] }}</strong>：{{ $priority['reason'] }}</li>
                            @endforeach
                        </ol>
                    @endif
                    @if (($analysis->content['patterns'] ?? []) !== [])
                        <h3 class="panel-title spaced-top">共同趨勢</h3>
                        <ul class="insight-task-list">@foreach ($analysis->content['patterns'] as $pattern)<li>{{ $pattern }}</li>@endforeach</ul>
                    @endif
                    @if (($analysis->content['recommendations'] ?? []) !== [])
                        <h3 class="panel-title spaced-top">團隊建議</h3>
                        <ul class="insight-task-list">@foreach ($analysis->content['recommendations'] as $recommendation)<li>{{ $recommendation }}</li>@endforeach</ul>
                    @endif
                    <p class="field-help">此分析由 AI 依平台數據產生，執行前請先確認。</p>
                @elseif ($analysis->status === \App\Models\MarketingAiRequest::STATUS_FAILED || ! $analysis->isPending())
                    <p class="field-error">{{ $analysis->error_message ?? 'AI 分析逾時，請重新產生。' }}</p>
                @else
                    <p class="secondary-text">AI 分析中…</p>
                @endif
            </div>
        </section>
    @empty
        <p class="empty-copy spaced-top">尚未產生分析。</p>
    @endforelse
@endsection
