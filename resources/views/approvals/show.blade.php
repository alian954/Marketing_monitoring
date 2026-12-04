@extends('layouts.app')

@section('title', $approval->title.'｜素材審核')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('approvals.index') }}">素材審核</a><span aria-hidden="true">/</span>
        <span aria-current="page">{{ $approval->title }}</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $approval->title }}</h1>
            <p class="page-description">
                {{ $approval->client->name }}・{{ $approval->typeLabel() }}・第 {{ $approval->current_version }} 版・<span class="badge {{ $approval->statusBadgeClass() }}">{{ $approval->statusLabel() }}</span>
                @if ($approval->decidedBy !== null && $approval->decided_at !== null)
                    ・{{ $approval->decidedBy->name }} 於 {{ $approval->decided_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }} 決定
                @endif
            </p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('clients.portal.index', $approval->client) }}">客戶專區設定</a>
            <a class="button button-secondary" href="{{ route('approvals.index', ['client_id' => $approval->client_id]) }}">此客戶的審核</a>
        </div>
    </div>

    @unless ($hasPortalContacts)
        <div class="alert alert-warning spaced-top" role="status">
            <p>此客戶尚未邀請客戶專區聯絡人，客戶目前無法審核。請到<a href="{{ route('clients.portal.index', $approval->client) }}">客戶專區設定</a>邀請聯絡人。</p>
        </div>
    @endunless

    @if ($canManage && ! $approval->isClosed())
        <section class="panel spaced-top" aria-labelledby="approval-version-title">
            <div class="panel-header">
                <div>
                    <h2 id="approval-version-title" class="panel-title">送出新版本</h2>
                    <p class="panel-description">依客戶意見修改後送出第 {{ $approval->current_version + 1 }} 版，狀態會改回「待客戶審核」並再次通知客戶。</p>
                </div>
            </div>
            <div class="panel-body">
                <form action="{{ route('approvals.versions.store', $approval) }}" method="POST" aria-labelledby="approval-version-title">
                    @csrf
                    <div class="field-group">
                        <label class="field-label" for="approval-version-asset-url">預覽連結（選填）</label>
                        <input class="field-input" id="approval-version-asset-url" name="asset_url" type="url" maxlength="2048" value="{{ old('asset_url') }}">
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="approval-version-description">修改說明（選填）</label>
                        <textarea class="field-textarea" id="approval-version-description" name="description" rows="3" maxlength="5000">{{ old('description') }}</textarea>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">送出第 {{ $approval->current_version + 1 }} 版</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    @include('approvals.partials.history')

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="approval-comment-title">
            <div class="panel-header">
                <h2 id="approval-comment-title" class="panel-title">留言</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('approvals.comments.store', $approval) }}" method="POST" aria-labelledby="approval-comment-title">
                    @csrf
                    <div class="field-group">
                        <label class="field-label" for="approval-comment-body">留言內容（客戶看得到）</label>
                        <textarea class="field-textarea" id="approval-comment-body" name="body" rows="3" maxlength="2000" required></textarea>
                    </div>
                    <div class="form-actions">
                        <button class="button button-secondary" type="submit">送出留言</button>
                    </div>
                </form>
                <div class="form-actions spaced-top">
                    @unless ($approval->isClosed())
                        <form action="{{ route('approvals.withdraw', $approval) }}" method="POST" class="inline-form" data-confirm="確定撤回這項審核？客戶將無法再核准。">
                            @csrf
                            @method('PATCH')
                            <button class="button button-quiet button-small" type="submit">撤回審核</button>
                        </form>
                    @endunless
                    <form action="{{ route('approvals.destroy', $approval) }}" method="POST" class="inline-form" data-confirm="確定刪除這項審核？會移到回收桶，30 天內可還原。">
                        @csrf
                        @method('DELETE')
                        <button class="button button-quiet button-small" type="submit">刪除</button>
                    </form>
                </div>
            </div>
        </section>
    @endif
@endsection
