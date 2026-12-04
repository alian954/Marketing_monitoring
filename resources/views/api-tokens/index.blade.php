@extends('layouts.app')

@section('title', '資料 API')

@section('content')
    @php
        $baseUrl = url('/api/v1');
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <span aria-current="page">資料 API</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">資料 API</h1>
            <p class="page-description">建立 API 金鑰，讓 Looker Studio、Google Sheets（Apps Script）、Power BI 或自家系統讀取客戶的跨平台成效；也可讓 CRM、表單工具或 Zapier／Make 推送名單。金鑰預設只能讀取資料，權限與建立者相同。</p>
        </div>
    </div>

    @if (is_string($plainTextToken))
        <section class="panel spaced-top" aria-labelledby="api-token-created-title">
            <div class="panel-header">
                <h2 id="api-token-created-title" class="panel-title">新的 API 金鑰</h2>
            </div>
            <div class="panel-body">
                <p class="field-help">請立即複製並妥善保存，離開此頁後將無法再次查看。</p>
                <input class="field-input api-token-value" type="text" readonly value="{{ $plainTextToken }}" aria-label="新的 API 金鑰" spellcheck="false">
            </div>
        </section>
    @endif

    <section class="panel spaced-top" aria-labelledby="api-token-create-title">
        <div class="panel-header">
            <h2 id="api-token-create-title" class="panel-title">建立 API 金鑰</h2>
        </div>
        <div class="panel-body">
            <form action="{{ route('api-tokens.store') }}" method="POST" class="client-create-form" aria-labelledby="api-token-create-title">
                @csrf
                <div class="form-grid">
                    <div class="field-group">
                        <label class="field-label" for="api-token-name">名稱</label>
                        <input class="field-input{{ $errors->has('name') ? ' is-invalid' : '' }}" id="api-token-name" name="name" type="text" maxlength="80" required value="{{ old('name') }}" placeholder="例：Looker Studio 月報" @if ($errors->has('name')) aria-invalid="true" aria-describedby="api-token-name-error" @endif>
                        @error('name')<p id="api-token-name-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="api-token-expiry">有效期限</label>
                        <select class="field-input" id="api-token-expiry" name="expires_in">
                            @foreach ($expiryOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('expires_in', '90') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('expires_in')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                <label class="field-check spaced-top" for="api-token-lead-writes">
                    <input id="api-token-lead-writes" name="allows_lead_writes" type="checkbox" value="1" @checked(old('allows_lead_writes'))>
                    <span>允許寫入名單（CRM 或表單串接用，不會開放其他資料的修改）</span>
                </label>
                <div class="form-actions">
                    <button class="button button-primary" type="submit">建立金鑰</button>
                </div>
            </form>
        </div>
    </section>

    <section class="panel spaced-top" aria-labelledby="api-token-list-title">
        <div class="panel-header">
            <div>
                <h2 id="api-token-list-title" class="panel-title">已建立的金鑰</h2>
                <p class="panel-description">
                    今日請求 {{ number_format($usageToday) }}@if ($dailyLimit > 0) / {{ number_format($dailyLimit) }} 次（台北時間每日重置，超過時 API 會回應 429）@else 次@endif
                    @if ($dailyLimit > 0 && $usageToday >= $dailyLimit * 0.8)<span class="badge badge-warning">接近上限</span>@endif
                </p>
            </div>
        </div>
        @if ($tokens->isEmpty())
            <p class="empty-copy panel-body">尚未建立 API 金鑰。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">API 金鑰的名稱、建立者、最後使用時間、請求量與到期日</caption>
                    <thead>
                        <tr>
                            <th scope="col">名稱</th>
                            <th scope="col">建立者</th>
                            <th scope="col">最後使用</th>
                            <th scope="col" class="numeric">今日／近 30 天請求</th>
                            <th scope="col">到期</th>
                            <th scope="col"><span class="sr-only">操作</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tokens as $token)
                            <tr>
                                <th scope="row">{{ $token->name }}<span class="secondary-text">{{ $token->token_prefix }}…@if ($token->allows_lead_writes) · 可寫入名單@endif</span></th>
                                <td>{{ $token->user?->name ?? '—' }}</td>
                                <td>{{ $token->last_used_at?->timezone('Asia/Taipei')->format('Y/n/j H:i') ?? '尚未使用' }}</td>
                                <td class="numeric">
                                    {{ number_format($usageByToken->get($token->id)['today'] ?? 0) }}／{{ number_format($usageByToken->get($token->id)['last_30_days'] ?? 0) }}
                                    @if (($usageByToken->get($token->id)['rejected'] ?? 0) > 0)<span class="secondary-text">超量拒絕 {{ number_format($usageByToken->get($token->id)['rejected']) }}</span>@endif
                                </td>
                                <td>
                                    @if ($token->expires_at === null)
                                        不過期
                                    @else
                                        {{ $token->expires_at->timezone('Asia/Taipei')->format('Y/n/j') }}@if ($token->isExpired())（已過期）@endif
                                    @endif
                                </td>
                                <td>
                                    <form action="{{ route('api-tokens.destroy', $token) }}" method="POST" class="inline-form">
                                        @csrf
                                        @method('DELETE')
                                        <button class="button button-quiet button-small" type="submit" aria-label="撤銷金鑰：{{ $token->name }}">撤銷</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="api-docs-title">
        <div class="panel-header">
            <h2 id="api-docs-title" class="panel-title">使用方式</h2>
        </div>
        <div class="panel-body">
            <p class="field-help">在 HTTP 標頭加上 <code>Authorization: Bearer &lt;API 金鑰&gt;</code>。期間參數 <code>from</code>、<code>to</code> 格式為 YYYY-MM-DD，最多 92 天，預設為近 30 天；每分鐘最多 60 次請求。</p>
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">可用的 API 端點</caption>
                    <thead>
                        <tr>
                            <th scope="col">端點</th>
                            <th scope="col">說明</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row"><code>GET {{ $baseUrl }}/clients</code></th>
                            <td>可讀取的客戶清單。</td>
                        </tr>
                        <tr>
                            <th scope="row"><code>GET {{ $baseUrl }}/clients/{id}/summary</code></th>
                            <td>期間內各平台花費、轉換、ROAS、GA4、實際營收與 MER、月預算進度，並與前期比較。</td>
                        </tr>
                        <tr>
                            <th scope="row"><code>GET {{ $baseUrl }}/clients/{id}/daily-performance</code></th>
                            <td>每日各平台花費、轉換與實際營收；加上 <code>?format=csv</code> 可下載 CSV。</td>
                        </tr>
                        <tr>
                            <th scope="row"><code>POST {{ $baseUrl }}/clients/{id}/leads</code></th>
                            <td>需勾選「允許寫入名單」的金鑰。以 JSON 傳送 <code>{"leads": [...]}</code>，每次最多 500 筆；欄位有 <code>id</code>、<code>email</code>、<code>phone</code>（至少一項，Email 與電話只保存雜湊值）、<code>created_at</code>、<code>source</code>、<code>campaign</code>、<code>status</code>、<code>deal_value</code>、<code>won_at</code>、<code>gclid</code>、<code>currency</code>。同一名單重送會更新階段；已存在的名單可省略 <code>created_at</code>，只更新狀態與成交金額。</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
