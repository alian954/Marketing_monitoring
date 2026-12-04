@extends('layouts.portal')

@section('title', $portalClient->name.'｜客戶專區')

@section('content')
    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $portalClient->name }}｜客戶專區</h1>
            <p class="page-description">{{ $portalContact->name }} 您好。這裡可以審核 {{ $brandName }} 提交的素材與文案、確認已完成的工作，並下載成效報表。</p>
        </div>
    </div>

    <section class="stat-grid task-stat-grid" aria-label="專區摘要">
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">待您審核</span></div><strong class="stat-value">{{ number_format($pendingApprovals->count()) }}</strong></article>
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">待您確認的工作</span></div><strong class="stat-value">{{ number_format($tasksAwaitingClient->count()) }}</strong></article>
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">近 {{ $completedSinceDays }} 天完成工作</span></div><strong class="stat-value">{{ number_format($completedTasks->count()) }}</strong></article>
    </section>

    <section class="panel spaced-top" aria-labelledby="portal-approvals-title">
        <div class="panel-header">
            <h2 id="portal-approvals-title" class="panel-title">待您審核</h2>
        </div>
        @if ($pendingApprovals->isEmpty())
            <p class="empty-copy panel-body">目前沒有待審核的項目。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">待審核項目</caption>
                    <thead>
                        <tr><th scope="col">項目</th><th scope="col">類型</th><th scope="col">版本</th><th scope="col">希望回覆日期</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($pendingApprovals as $approval)
                            <tr>
                                <th scope="row"><a href="{{ route('portal.approvals.show', $approval->id) }}">{{ $approval->title }}</a></th>
                                <td>{{ $approval->typeLabel() }}</td>
                                <td>第 {{ $approval->current_version }} 版</td>
                                <td>{{ $approval->due_on?->format('Y/n/j') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="portal-tasks-title">
        <div class="panel-header">
            <div>
                <h2 id="portal-tasks-title" class="panel-title">待您確認的工作</h2>
                <p class="panel-description">確認後工作會結案；若需要調整，請退回並說明原因。</p>
            </div>
        </div>
        @if ($tasksAwaitingClient->isEmpty())
            <p class="empty-copy panel-body">目前沒有待確認的工作。</p>
        @else
            <ul class="task-activity-list panel-body">
                @foreach ($tasksAwaitingClient as $task)
                    <li class="task-activity">
                        <p class="task-activity-meta"><strong>{{ $task->title }}</strong></p>
                        @if ($task->description !== null)
                            <p class="task-description">{{ $task->description }}</p>
                        @endif
                        <form action="{{ route('portal.tasks.review', $task->id) }}" method="POST" aria-label="確認或退回：{{ $task->title }}">
                            @csrf
                            <div class="field-group">
                                <label class="field-label" for="task-review-body-{{ $task->id }}">意見（退回時必填）</label>
                                <textarea class="field-textarea" id="task-review-body-{{ $task->id }}" name="body" rows="2" maxlength="2000"></textarea>
                            </div>
                            <div class="form-actions">
                                <button class="button button-primary button-small" type="submit" name="decision" value="confirm">確認完成</button>
                                <button class="button button-secondary button-small" type="submit" name="decision" value="return">退回修改</button>
                            </div>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="portal-reports-title">
        <div class="panel-header">
            <h2 id="portal-reports-title" class="panel-title">成效報表</h2>
        </div>
        @if ($reports->isEmpty())
            <p class="empty-copy panel-body">目前沒有可下載的報表。</p>
        @else
            <ul class="insight-task-list panel-body">
                @foreach ($reports as $report)
                    <li>
                        <a href="{{ route('portal.reports.download', $report->id) }}">
                            @if ($report->report_starts_on !== null && $report->report_ends_on !== null)
                                {{ $report->report_starts_on->format('Y/n/j') }}－{{ $report->report_ends_on->format('Y/n/j') }} 成效報表
                            @else
                                {{ $report->created_at->timezone('Asia/Taipei')->format('Y/n/j') }} 成效報表
                            @endif
                        </a>
                        <span class="secondary-text">CSV</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="portal-completed-title">
        <div class="panel-header">
            <h2 id="portal-completed-title" class="panel-title">近 {{ $completedSinceDays }} 天完成的工作</h2>
        </div>
        @if ($completedTasks->isEmpty())
            <p class="empty-copy panel-body">尚無紀錄。</p>
        @else
            <ul class="insight-task-list panel-body">
                @foreach ($completedTasks as $task)
                    <li>{{ $task->title }} <span class="secondary-text">{{ $task->completed_at->timezone('Asia/Taipei')->format('Y/n/j') }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($recentApprovals->isNotEmpty())
        <section class="panel spaced-top" aria-labelledby="portal-history-title">
            <div class="panel-header">
                <h2 id="portal-history-title" class="panel-title">最近的審核紀錄</h2>
            </div>
            <ul class="insight-task-list panel-body">
                @foreach ($recentApprovals as $approval)
                    <li><a href="{{ route('portal.approvals.show', $approval->id) }}">{{ $approval->title }}</a> <span class="badge {{ $approval->statusBadgeClass() }}">{{ $approval->statusLabel() }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
