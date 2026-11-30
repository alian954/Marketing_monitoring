@extends('layouts.app')

@section('title', $client->name.'｜廣告活動盤點')

@section('content')
    @php
        $canManage = ! auth()->user()?->isReadOnlyWorkspaceMember();
        $sourceLabels = array_map(static fn (array $definition): string => $definition['label'], \App\Services\ClientCrossPlatformOverview::PAID_SOURCES);
        $statusLabels = \App\Services\ClientAdCampaignCoverage::STATUS_LABELS;
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">廣告活動盤點</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜廣告活動盤點</h1>
            <p class="page-description">每天從 Google Ads 與 Meta 廣告帳戶列出近 {{ \App\Services\ClientAdCampaignDiscovery::WINDOW_DAYS }} 天有花費的活動。未納管的花費不會計入報表、月預算與警示。</p>
        </div>
        <div class="heading-actions">
            @if ($canManage)
                <form action="{{ route('clients.ad-campaigns.refresh', $client) }}" method="POST" class="inline-form">
                    @csrf
                    <button class="button button-secondary" type="submit">立即盤點</button>
                </form>
            @endif
            <a class="button button-secondary" href="{{ route('clients.cross-platform', $client) }}">跨平台總覽</a>
        </div>
    </div>

    @error('refresh')<p class="field-error" role="alert">{{ $message }}</p>@enderror

    @if ($groups !== [])
        <section class="stat-grid spaced-top" aria-label="未納管花費">
            @foreach ($groups as $group)
                <article class="stat-card">
                    <div class="stat-topline"><span class="stat-label">未納管花費占比（{{ $group['currency_code'] }}）</span></div>
                    <strong class="stat-value">{{ $group['unmanaged_percent'] === null ? '—' : number_format($group['unmanaged_percent'], 1).'%' }}</strong>
                    <p class="stat-hint">{{ number_format($group['unmanaged_spend'], 0) }} / {{ number_format($group['total_spend'], 0) }} {{ $group['currency_code'] }} · {{ number_format($group['unmanaged_count']) }} 個活動</p>
                </article>
            @endforeach
        </section>
    @endif

    <section class="panel spaced-top" aria-labelledby="ad-campaign-list-title">
        <div class="panel-header">
            <div>
                <h2 id="ad-campaign-list-title" class="panel-title">廣告活動</h2>
                @foreach ($scans as $scan)
                    <p class="panel-description">
                        {{ $sourceLabels[$scan->source] ?? $scan->source }}：
                        @if ($scan->last_succeeded_at !== null)
                            盤點於 <time datetime="{{ $scan->last_succeeded_at->toIso8601String() }}">{{ $scan->last_succeeded_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time>
                        @else
                            尚未盤點成功
                        @endif
                    </p>
                    @if ($scan->last_error !== null)
                        <p class="field-error">{{ $sourceLabels[$scan->source] ?? $scan->source }} 最近一次盤點失敗：{{ $scan->last_error }}</p>
                    @endif
                @endforeach
            </div>
        </div>
        @if ($rows->isEmpty())
            <p class="empty-copy panel-body">{{ $scans->isEmpty() ? '尚未盤點。請先在整合設定此客戶的 Google Ads 或 Meta 廣告帳戶。' : '近期沒有花費的廣告活動。' }}</p>
        @else
            <div class="data-table-wrap" tabindex="0" role="region" aria-labelledby="ad-campaign-list-title">
                <table class="data-table">
                    <caption class="sr-only">廣告帳戶中近期有花費的活動、花費、納管狀態與操作</caption>
                    <thead>
                        <tr>
                            <th scope="col">廣告活動</th>
                            <th scope="col">平台</th>
                            <th scope="col" class="numeric">花費</th>
                            <th scope="col">狀態</th>
                            @if ($canManage)
                                <th scope="col">操作</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $campaign = $row['campaign'];
                                $campaignErrors = $errors->getBag('adCampaign'.$campaign->getKey());
                                $availableTargets = $bindableTargets->whereNull($campaign->targetColumn());
                                $fieldId = 'ad-campaign-'.$campaign->getKey();
                                $hasOldInput = $campaignErrors->any();
                            @endphp
                            <tr>
                                <th scope="row">
                                    {{ $campaign->campaign_name }}
                                    <span class="secondary-text">ID {{ $campaign->campaign_id }}</span>
                                </th>
                                <td>{{ $sourceLabels[$campaign->source] ?? $campaign->source }}</td>
                                <td class="numeric">{{ number_format((float) $campaign->spend_amount, 0) }} {{ $campaign->currency_code }}</td>
                                <td>
                                    @if ($row['status'] === \App\Services\ClientAdCampaignCoverage::STATUS_UNMANAGED)
                                        <strong>{{ $statusLabels[$row['status']] }}</strong>
                                    @else
                                        {{ $statusLabels[$row['status']] }}
                                    @endif
                                    @if ($row['target'] !== null)
                                        <a class="secondary-text" href="{{ route('social-engagement-targets.report', $row['target']) }}">{{ $row['target']->tag }}</a>
                                    @endif
                                    @if ($row['target_ended'])
                                        <span class="field-error">活動期間已於 {{ $row['target']->ends_on->format('Y/n/j') }} 結束，之後的花費不會計入。</span>
                                    @endif
                                </td>
                                @if ($canManage)
                                    <td>
                                        @foreach ($campaignErrors->all() as $message)
                                            <p class="field-error" role="alert">{{ $message }}</p>
                                        @endforeach
                                        @if ($row['status'] === \App\Services\ClientAdCampaignCoverage::STATUS_UNMANAGED)
                                            <details @if ($hasOldInput) open @endif>
                                                <summary>納管此活動</summary>
                                                @if ($availableTargets->isNotEmpty())
                                                    <form action="{{ route('clients.ad-campaigns.bind', [$client, $campaign]) }}" method="POST" class="spaced-top">
                                                        @csrf
                                                        <label class="field-label" for="{{ $fieldId }}-target">綁定既有活動</label>
                                                        <select class="field-select" id="{{ $fieldId }}-target" name="target_id" required>
                                                            @foreach ($availableTargets as $target)
                                                                <option value="{{ $target->getKey() }}">{{ $target->tag }}（{{ $target->starts_on->format('Y/n/j') }}–{{ $target->ends_on->format('Y/n/j') }}）</option>
                                                            @endforeach
                                                        </select>
                                                        <button class="button button-secondary button-small" type="submit">綁定</button>
                                                    </form>
                                                @endif
                                                <form action="{{ route('clients.ad-campaigns.targets.store', [$client, $campaign]) }}" method="POST" class="spaced-top">
                                                    @csrf
                                                    <label class="field-label" for="{{ $fieldId }}-tag">建立新活動</label>
                                                    <input class="field-input" id="{{ $fieldId }}-tag" name="tag" type="text" maxlength="100" required value="{{ $hasOldInput ? old('tag', mb_substr($campaign->campaign_name, 0, 100)) : mb_substr($campaign->campaign_name, 0, 100) }}">
                                                    <label class="field-label" for="{{ $fieldId }}-platform">社群平台</label>
                                                    <select class="field-select" id="{{ $fieldId }}-platform" name="social_platform" required>
                                                        @foreach (\App\Http\Controllers\ClientAdCampaignController::SOCIAL_PLATFORMS as $platform => $platformLabel)
                                                            <option value="{{ $platform }}" @selected($hasOldInput && old('social_platform') === $platform)>{{ $platformLabel }}</option>
                                                        @endforeach
                                                    </select>
                                                    <label class="field-label" for="{{ $fieldId }}-starts">開始日</label>
                                                    <input class="field-input" id="{{ $fieldId }}-starts" name="starts_on" type="date" required value="{{ $hasOldInput ? old('starts_on', $campaign->spend_from_on->toDateString()) : $campaign->spend_from_on->toDateString() }}">
                                                    <label class="field-label" for="{{ $fieldId }}-ends">結束日</label>
                                                    <input class="field-input" id="{{ $fieldId }}-ends" name="ends_on" type="date" required value="{{ $hasOldInput ? old('ends_on', $defaultEndsOn) : $defaultEndsOn }}">
                                                    <p class="field-help">社群平台用於對應公開貼文；互動目標先設為 1。</p>
                                                    <button class="button button-secondary button-small" type="submit">建立並綁定</button>
                                                </form>
                                            </details>
                                        @endif
                                        @if ($row['status'] !== \App\Services\ClientAdCampaignCoverage::STATUS_MANAGED)
                                            <form action="{{ route('clients.ad-campaigns.update', [$client, $campaign]) }}" method="POST" class="inline-form">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="ignored" value="{{ $campaign->isIgnored() ? '0' : '1' }}">
                                                <button class="button button-quiet button-small" type="submit">{{ $campaign->isIgnored() ? '取消忽略' : '忽略' }}</button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
