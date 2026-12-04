@extends('layouts.portal')

@section('title', $approval->title.'｜審核')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('portal.home') }}">客戶專區</a><span aria-hidden="true">/</span>
        <span aria-current="page">{{ $approval->title }}</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $approval->title }}</h1>
            <p class="page-description">
                {{ $approval->typeLabel() }}・第 {{ $approval->current_version }} 版・<span class="badge {{ $approval->statusBadgeClass() }}">{{ $approval->statusLabel() }}</span>
                @if ($approval->due_on !== null)・希望回覆日期 {{ $approval->due_on->format('Y/n/j') }}@endif
            </p>
        </div>
    </div>

    @if ($approval->isPending())
        <section class="panel spaced-top" aria-labelledby="approval-decision-title">
            <div class="panel-header">
                <h2 id="approval-decision-title" class="panel-title">您的決定</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('portal.approvals.decision', $approval->id) }}" method="POST" aria-labelledby="approval-decision-title">
                    @csrf
                    <input type="hidden" name="version" value="{{ $approval->current_version }}">
                    <div class="field-group">
                        <label class="field-label" for="approval-decision-body">意見（要求修改時必填）</label>
                        <textarea class="field-textarea{{ $errors->has('body') ? ' is-invalid' : '' }}" id="approval-decision-body" name="body" rows="4" maxlength="2000">{{ old('body') }}</textarea>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit" name="decision" value="approved">核准第 {{ $approval->current_version }} 版</button>
                        <button class="button button-secondary" type="submit" name="decision" value="changes_requested">要求修改</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    @include('approvals.partials.history')

    <section class="panel spaced-top" aria-labelledby="approval-comment-title">
        <div class="panel-header">
            <h2 id="approval-comment-title" class="panel-title">留言</h2>
        </div>
        <div class="panel-body">
            <form action="{{ route('portal.approvals.comments', $approval->id) }}" method="POST" aria-labelledby="approval-comment-title">
                @csrf
                <div class="field-group">
                    <label class="field-label" for="approval-comment-body">留言內容</label>
                    <textarea class="field-textarea" id="approval-comment-body" name="body" rows="3" maxlength="2000" required></textarea>
                </div>
                <div class="form-actions">
                    <button class="button button-secondary" type="submit">送出留言</button>
                </div>
            </form>
        </div>
    </section>
@endsection
