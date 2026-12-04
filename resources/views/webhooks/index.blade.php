@extends('layouts.app')

@section('title', 'Webhook')

@section('content')
    @php
        use App\Models\WebhookEndpoint;
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('api-tokens.index') }}">資料 API</a><span aria-hidden="true">/</span>
        <span aria-current="page">Webhook</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">Webhook</h1>
            <p class="page-description">事件發生時，系統會以 JSON POST 到您指定的 HTTPS 網址，可串接 CRM、Slack 工作流程、Zapier 或 Make。每次請求都帶有簽章，請用簽章金鑰驗證來源。</p>
        </div>
    </div>

    @if (session('webhookSecret'))
        <div class="alert alert-warning spaced-top" role="status">
            <p class="alert-title">簽章金鑰（只顯示這一次）</p>
            <p><code>{{ session('webhookSecret') }}</code></p>
        </div>
    @endif

    <section class="panel spaced-top" aria-labelledby="webhook-verify-title">
        <div class="panel-header">
            <h2 id="webhook-verify-title" class="panel-title">驗證方式</h2>
        </div>
        <div class="panel-body">
            <p>每次請求的標頭包含 <code>X-Webhook-Event</code>、<code>X-Webhook-Delivery</code>、<code>X-Webhook-Timestamp</code> 與 <code>X-Webhook-Signature</code>。簽章為 <code>sha256=</code> 加上以金鑰對「時間戳記 + . + 原始請求內容」計算的 HMAC-SHA256 十六進位值。請拒絕時間戳記超過 5 分鐘的請求，並以 <code>X-Webhook-Delivery</code> 去除重複。回應 2xx 視為成功，失敗會在 1 分鐘與 10 分鐘後重試，連續失敗 {{ WebhookEndpoint::DISABLE_AFTER_FAILURES }} 次會自動停用。</p>
        </div>
    </section>

    <section class="panel spaced-top" aria-labelledby="create-webhook-title">
        <div class="panel-header">
            <h2 id="create-webhook-title" class="panel-title">新增 Webhook</h2>
        </div>
        <div class="panel-body">
            <form action="{{ route('webhooks.store') }}" method="POST" aria-labelledby="create-webhook-title">
                @csrf
                <div class="form-grid">
                    <div class="field-group">
                        <label class="field-label" for="webhook-name">名稱</label>
                        <input class="field-input{{ $errors->has('name') ? ' is-invalid' : '' }}" id="webhook-name" name="name" type="text" maxlength="80" value="{{ old('name') }}" required placeholder="例：HubSpot 工作流程">
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="webhook-url">接收網址（HTTPS）</label>
                        <input class="field-input{{ $errors->has('url') ? ' is-invalid' : '' }}" id="webhook-url" name="url" type="url" maxlength="2048" value="{{ old('url') }}" required placeholder="https://example.com/webhooks/marketing">
                    </div>
                </div>
                <fieldset class="workspace-client-options">
                    <legend class="field-label">事件</legend>
                    @foreach (WebhookEndpoint::EVENTS as $event => $label)
                        <label class="workspace-role-option" for="webhook-event-{{ $loop->index }}">
                            <input id="webhook-event-{{ $loop->index }}" name="events[]" type="checkbox" value="{{ $event }}" @checked(in_array($event, old('events', []), true))>
                            <span><strong>{{ $label }}</strong><span class="secondary-text">{{ $event }}</span></span>
                        </label>
                    @endforeach
                </fieldset>
                <div class="form-actions">
                    <button class="button button-primary" type="submit">新增 Webhook</button>
                </div>
            </form>
        </div>
    </section>

    <section class="panel spaced-top" aria-labelledby="webhook-list-title">
        <div class="panel-header">
            <h2 id="webhook-list-title" class="panel-title">已設定的 Webhook</h2>
        </div>
        @if ($endpoints->isEmpty())
            <p class="empty-copy panel-body">尚未設定 Webhook。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">Webhook 名稱、網址、事件與狀態</caption>
                    <thead>
                        <tr><th scope="col">名稱</th><th scope="col">事件</th><th scope="col">狀態</th><th scope="col"><span class="sr-only">操作</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($endpoints as $endpoint)
                            <tr>
                                <th scope="row">{{ $endpoint->name }}<span class="secondary-text annotation-note">{{ $endpoint->url }}</span></th>
                                <td>{{ collect($endpoint->events)->map(fn (string $event): string => WebhookEndpoint::EVENTS[$event] ?? $event)->implode('、') }}</td>
                                <td>
                                    <span class="badge {{ $endpoint->active ? 'badge-completed' : 'badge-cancelled' }}">{{ $endpoint->active ? '啟用中' : '已停用' }}</span>
                                    @if ($endpoint->last_error !== null)
                                        <span class="secondary-text annotation-note">最近錯誤：{{ $endpoint->last_error }}（連續 {{ $endpoint->consecutive_failures }} 次）</span>
                                    @elseif ($endpoint->last_delivered_at !== null)
                                        <span class="secondary-text annotation-note">最近成功：{{ $endpoint->last_delivered_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <form action="{{ route('webhooks.test', $endpoint) }}" method="POST" class="inline-form">
                                        @csrf
                                        <button class="button button-secondary button-small" type="submit" aria-label="傳送測試事件到 {{ $endpoint->name }}">測試</button>
                                    </form>
                                    <form action="{{ route('webhooks.update', $endpoint) }}" method="POST" class="inline-form">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="active" value="{{ $endpoint->active ? '0' : '1' }}">
                                        <button class="button button-quiet button-small" type="submit">{{ $endpoint->active ? '停用' : '啟用' }}</button>
                                    </form>
                                    <form action="{{ route('webhooks.destroy', $endpoint) }}" method="POST" class="inline-form" data-confirm="確定刪除 Webhook「{{ $endpoint->name }}」？">
                                        @csrf
                                        @method('DELETE')
                                        <button class="button button-quiet button-small" type="submit">刪除</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="webhook-deliveries-title">
        <div class="panel-header">
            <h2 id="webhook-deliveries-title" class="panel-title">最近傳送紀錄</h2>
        </div>
        @if ($deliveries->isEmpty())
            <p class="empty-copy panel-body">尚無傳送紀錄。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">最近 50 筆 Webhook 傳送結果</caption>
                    <thead>
                        <tr><th scope="col">時間</th><th scope="col">Webhook</th><th scope="col">事件</th><th scope="col">結果</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($deliveries as $delivery)
                            <tr>
                                <td>{{ $delivery->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i:s') }}</td>
                                <td>{{ $delivery->endpoint?->name }}</td>
                                <td>{{ $delivery->event }}</td>
                                <td>
                                    <span class="badge {{ match ($delivery->status) { 'succeeded' => 'badge-completed', 'failed' => 'badge-critical', default => 'badge-pending' } }}">{{ match ($delivery->status) { 'succeeded' => '成功', 'failed' => '失敗', default => '等待重試' } }}</span>
                                    @if ($delivery->response_status !== null)<span class="secondary-text">HTTP {{ $delivery->response_status }}</span>@endif
                                    @if ($delivery->error !== null && $delivery->status !== 'succeeded')<span class="secondary-text">{{ $delivery->error }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
