@extends('layouts.app')

@section('title', '素材審核')

@section('content')
    @php
        use App\Models\ClientApproval;
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <span aria-current="page">素材審核</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">素材審核</h1>
            <p class="page-description">把廣告素材、文案、活動頁或報表送給客戶審核。客戶在客戶專區核准或要求修改，所有版本與意見都會保留。</p>
        </div>
    </div>

    <section class="stat-grid task-stat-grid" aria-label="審核摘要">
        @foreach (ClientApproval::STATUSES as $status => $label)
            <article class="stat-card">
                <div class="stat-topline"><span class="stat-label">{{ $label }}</span></div>
                <strong class="stat-value">{{ number_format((int) ($counts[$status] ?? 0)) }}</strong>
            </article>
        @endforeach
    </section>

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="create-approval-title">
            <div class="panel-header">
                <h2 id="create-approval-title" class="panel-title">送出審核</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('approvals.store') }}" method="POST" aria-labelledby="create-approval-title">
                    @csrf
                    <div class="form-grid">
                        <div class="field-group">
                            <label class="field-label" for="approval-client">客戶</label>
                            <select class="field-select" id="approval-client" name="client_id" required>
                                <option value="">選擇客戶</option>
                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}" @selected((string) old('client_id', $filters['client_id']) === (string) $client->id)>{{ $client->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="approval-type">類型</label>
                            <select class="field-select" id="approval-type" name="type" required>
                                @foreach (ClientApproval::TYPES as $type => $label)
                                    <option value="{{ $type }}" @selected(old('type') === $type)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="approval-due-on">希望回覆日期（選填）</label>
                            <input class="field-input" id="approval-due-on" name="due_on" type="date" value="{{ old('due_on') }}">
                        </div>
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="approval-title">名稱</label>
                        <input class="field-input" id="approval-title" name="title" type="text" maxlength="160" value="{{ old('title') }}" required placeholder="例：雙 11 Meta 動態廣告素材">
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="approval-asset-url">預覽連結（選填）</label>
                        <input class="field-input" id="approval-asset-url" name="asset_url" type="url" maxlength="2048" value="{{ old('asset_url') }}" placeholder="https://drive.google.com/…">
                        <p class="field-help">雲端硬碟、Figma、廣告預覽或測試站網址。請確認客戶有權限開啟。</p>
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="approval-description">說明（選填）</label>
                        <textarea class="field-textarea" id="approval-description" name="description" rows="3" maxlength="5000">{{ old('description') }}</textarea>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">送出審核</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    <section class="panel spaced-top" aria-labelledby="approval-list-title">
        <div class="panel-header">
            <h2 id="approval-list-title" class="panel-title">審核項目</h2>
            <form method="GET" action="{{ route('approvals.index') }}" class="task-filter-form" aria-label="篩選審核項目">
                <label class="sr-only" for="approval-filter-client">客戶</label>
                <select class="field-select" id="approval-filter-client" name="client_id">
                    <option value="">全部客戶</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected($filters['client_id'] === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
                <label class="sr-only" for="approval-filter-status">狀態</label>
                <select class="field-select" id="approval-filter-status" name="status">
                    <option value="">全部狀態</option>
                    @foreach (ClientApproval::STATUSES as $status => $label)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="button button-secondary button-small" type="submit">篩選</button>
            </form>
        </div>
        @if ($approvals->isEmpty())
            <p class="empty-copy panel-body">尚無審核項目。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">審核項目的客戶、類型、版本、狀態與回覆期限</caption>
                    <thead>
                        <tr>
                            <th scope="col">名稱</th>
                            <th scope="col">客戶</th>
                            <th scope="col">類型</th>
                            <th scope="col">版本</th>
                            <th scope="col">狀態</th>
                            <th scope="col">希望回覆</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($approvals as $approval)
                            <tr>
                                <th scope="row"><a href="{{ route('approvals.show', $approval) }}">{{ $approval->title }}</a></th>
                                <td>{{ $approval->client->name }}</td>
                                <td>{{ $approval->typeLabel() }}</td>
                                <td>第 {{ $approval->current_version }} 版</td>
                                <td><span class="badge {{ $approval->statusBadgeClass() }}">{{ $approval->statusLabel() }}</span></td>
                                <td>{{ $approval->due_on?->format('Y/n/j') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
