@extends('layouts.app')

@section('title', '工作任務')

@section('content')
    @php
        use App\Models\ClientTask;

        $priorityBadges = [
            ClientTask::PRIORITY_URGENT => 'badge-critical',
            ClientTask::PRIORITY_HIGH => 'badge-warning',
            ClientTask::PRIORITY_MEDIUM => 'badge-stale',
            ClientTask::PRIORITY_LOW => 'badge-paused',
        ];
        $statusBadges = [
            ClientTask::STATUS_TODO => 'badge-pending',
            ClientTask::STATUS_IN_PROGRESS => 'badge-stale',
            ClientTask::STATUS_IN_REVIEW => 'badge-warning',
            ClientTask::STATUS_DONE => 'badge-completed',
            ClientTask::STATUS_CANCELLED => 'badge-cancelled',
        ];
        $filterQuery = array_filter([
            'client_id' => $filters['client_id'],
            'assignee' => $filters['assignee'],
            'status' => $filters['status'],
            'priority' => $filters['priority'],
            'due' => $filters['due'],
            'show_closed' => $filters['show_closed'] ? 1 : null,
        ], static fn ($value) => $value !== null);
        $viewLabels = ['board' => '看板', 'list' => '列表', 'calendar' => '日曆'];
        $selectedClientId = old('client_id', $filters['client_id']);
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <span aria-current="page">工作任務</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">工作任務</h1>
            <p class="page-description">把網站監測事件、行銷警示、廣告投放問題與 AI 改善建議轉成任務，指派負責人並追蹤到完成。刪除的任務可在<a href="{{ route('trash.index') }}">回收桶</a>還原。</p>
        </div>
        <div class="heading-actions" role="group" aria-label="檢視方式">
            @foreach ($viewLabels as $viewKey => $viewLabel)
                <a class="button {{ $view === $viewKey ? 'button-primary' : 'button-secondary' }}" href="{{ route('tasks.index', [...$filterQuery, 'view' => $viewKey]) }}" @if ($view === $viewKey) aria-current="page" @endif>{{ $viewLabel }}</a>
            @endforeach
        </div>
    </div>


    <section class="stat-grid task-stat-grid" aria-label="任務摘要">
        <article class="stat-card">
            <div class="stat-topline"><span class="stat-label">未完成</span></div>
            <strong class="stat-value">{{ number_format($summary['open']) }}</strong>
        </article>
        <article class="stat-card">
            <div class="stat-topline"><span class="stat-label">已逾期</span></div>
            <strong class="stat-value">{{ number_format($summary['overdue']) }}</strong>
            @if ($summary['overdue'] > 0)
                <p class="stat-hint"><a href="{{ route('tasks.index', ['due' => 'overdue', 'view' => 'list']) }}">查看逾期任務</a></p>
            @endif
        </article>
        <article class="stat-card">
            <div class="stat-topline"><span class="stat-label">指派給我</span></div>
            <strong class="stat-value">{{ number_format($summary['mine']) }}</strong>
            <p class="stat-hint"><a href="{{ route('tasks.index', ['assignee' => 'me', 'view' => $view]) }}">只看我的任務</a></p>
        </article>
        <article class="stat-card">
            <div class="stat-topline"><span class="stat-label">待確認</span></div>
            <strong class="stat-value">{{ number_format($summary['in_review']) }}</strong>
        </article>
    </section>

    <section class="panel" aria-labelledby="task-filter-title">
        <div class="panel-header">
            <h2 id="task-filter-title" class="panel-title">篩選</h2>
        </div>
        <div class="panel-body">
            <form action="{{ route('tasks.index') }}" method="GET" class="task-filter-form">
                <input type="hidden" name="view" value="{{ $view }}">
                @if ($view === 'calendar')
                    <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                @endif
                <div class="field-group">
                    <label class="field-label" for="task-filter-client">客戶</label>
                    <select class="field-select" id="task-filter-client" name="client_id">
                        <option value="">全部客戶</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected($filters['client_id'] === $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field-group">
                    <label class="field-label" for="task-filter-assignee">負責人</label>
                    <select class="field-select" id="task-filter-assignee" name="assignee">
                        <option value="">全部</option>
                        <option value="me" @selected($filters['assignee'] === 'me')>我</option>
                        <option value="none" @selected($filters['assignee'] === 'none')>尚未指派</option>
                        @foreach ($assignees as $assignee)
                            <option value="{{ $assignee->id }}" @selected($filters['assignee'] === $assignee->id)>{{ $assignee->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field-group">
                    <label class="field-label" for="task-filter-status">狀態</label>
                    <select class="field-select" id="task-filter-status" name="status">
                        <option value="">未完成與近 7 天完成</option>
                        @foreach (ClientTask::STATUSES as $status => $label)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field-group">
                    <label class="field-label" for="task-filter-priority">優先級</label>
                    <select class="field-select" id="task-filter-priority" name="priority">
                        <option value="">全部</option>
                        @foreach (ClientTask::PRIORITIES as $priority => $label)
                            <option value="{{ $priority }}" @selected($filters['priority'] === $priority)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field-group">
                    <label class="field-label" for="task-filter-due">期限</label>
                    <select class="field-select" id="task-filter-due" name="due">
                        <option value="">全部</option>
                        <option value="overdue" @selected($filters['due'] === 'overdue')>已逾期</option>
                        <option value="today" @selected($filters['due'] === 'today')>今天到期</option>
                        <option value="week" @selected($filters['due'] === 'week')>7 天內到期</option>
                        <option value="none" @selected($filters['due'] === 'none')>未設期限</option>
                    </select>
                </div>
                <div class="field-group task-filter-check">
                    <label class="checkbox-label"><input type="checkbox" name="show_closed" value="1" @checked($filters['show_closed'])> 包含所有已完成與已取消</label>
                </div>
                <div class="form-actions">
                    <button class="button button-secondary" type="submit">套用篩選</button>
                    <a class="button button-quiet" href="{{ route('tasks.index', ['view' => $view]) }}">清除</a>
                </div>
            </form>
        </div>
    </section>

    @if ($tasks->count() >= $listLimit)
        <p class="field-help spaced-top">只顯示前 {{ number_format($listLimit) }} 項任務，請以篩選縮小範圍。</p>
    @endif

    @if ($view === 'board')
        <section class="task-board spaced-top" aria-label="任務看板">
            @foreach (ClientTask::STATUSES as $status => $statusLabel)
                @php $columnTasks = $tasks->where('status', $status); @endphp
                <section class="task-column" aria-labelledby="task-column-{{ $status }}">
                    <h2 id="task-column-{{ $status }}" class="task-column-title">{{ $statusLabel }} <span class="secondary-text">{{ number_format($columnTasks->count()) }}</span></h2>
                    @forelse ($columnTasks as $task)
                        <article class="task-card{{ $task->isOverdue($today) ? ' is-overdue' : '' }}">
                            <a class="task-card-title" href="{{ route('tasks.show', $task) }}">{{ $task->title }}</a>
                            <p class="task-card-meta">{{ $task->client->name }}</p>
                            <div class="task-card-tags">
                                <span class="badge {{ $priorityBadges[$task->priority] ?? 'badge-unknown' }}">{{ $task->priorityLabel() }}</span>
                                @if ($task->due_on !== null)
                                    <span class="badge {{ $task->isOverdue($today) ? 'badge-critical' : 'badge-stale' }}"><time datetime="{{ $task->due_on->toDateString() }}">{{ $task->isOverdue($today) ? '逾期・' : '' }}{{ $task->due_on->format('n/j') }}</time></span>
                                @endif
                                @if ($task->sourceLabel() !== null)
                                    <span class="badge badge-paused">{{ $task->sourceLabel() }}</span>
                                @endif
                            </div>
                            <p class="task-card-meta">{{ $task->assignee?->name ?? '尚未指派' }}</p>
                            @if ($canManage)
                                <form action="{{ route('tasks.status.update', $task) }}" method="POST" class="task-card-status">
                                    @csrf
                                    @method('PATCH')
                                    <label class="sr-only" for="task-{{ $task->id }}-status">變更「{{ $task->title }}」的狀態</label>
                                    <select class="field-select field-select-small" id="task-{{ $task->id }}-status" name="status">
                                        @foreach (ClientTask::STATUSES as $optionStatus => $optionLabel)
                                            <option value="{{ $optionStatus }}" @selected($task->status === $optionStatus)>{{ $optionLabel }}</option>
                                        @endforeach
                                    </select>
                                    <button class="button button-quiet button-small" type="submit">更新</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="empty-copy task-column-empty">沒有任務</p>
                    @endforelse
                </section>
            @endforeach
        </section>
    @elseif ($view === 'list')
        <section class="panel spaced-top" aria-labelledby="task-list-title">
            <div class="panel-header">
                <h2 id="task-list-title" class="panel-title">任務列表</h2>
                <p class="panel-description">{{ number_format($tasks->count()) }} 項</p>
            </div>
            @if ($tasks->isEmpty())
                <p class="empty-copy panel-body">沒有符合條件的任務。</p>
            @else
                <div class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">任務的標題、客戶、狀態、優先級、期限與負責人</caption>
                        <thead>
                            <tr>
                                <th scope="col">任務</th>
                                <th scope="col">客戶</th>
                                <th scope="col">狀態</th>
                                <th scope="col">優先級</th>
                                <th scope="col">期限</th>
                                <th scope="col">負責人</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tasks as $task)
                                <tr>
                                    <th scope="row">
                                        <a href="{{ route('tasks.show', $task) }}">{{ $task->title }}</a>
                                        @if ($task->sourceLabel() !== null)
                                            <span class="secondary-text">來源：{{ $task->sourceLabel() }}</span>
                                        @endif
                                    </th>
                                    <td>{{ $task->client->name }}</td>
                                    <td><span class="badge {{ $statusBadges[$task->status] ?? 'badge-unknown' }}">{{ $task->statusLabel() }}</span></td>
                                    <td><span class="badge {{ $priorityBadges[$task->priority] ?? 'badge-unknown' }}">{{ $task->priorityLabel() }}</span></td>
                                    <td>
                                        @if ($task->due_on !== null)
                                            <time datetime="{{ $task->due_on->toDateString() }}">{{ $task->due_on->format('Y/n/j') }}</time>
                                            @if ($task->isOverdue($today))<strong class="task-overdue-label">已逾期</strong>@endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>{{ $task->assignee?->name ?? '尚未指派' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @else
        @php
            $tasksByDate = $tasks->groupBy(static fn ($task) => $task->due_on->toDateString());
            $gridStart = $month->startOfMonth()->startOfWeek(\Carbon\CarbonInterface::MONDAY);
            $gridEnd = $month->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SUNDAY);
        @endphp
        <section class="panel spaced-top" aria-labelledby="task-calendar-title">
            <div class="panel-header">
                <h2 id="task-calendar-title" class="panel-title">{{ $month->format('Y 年 n 月') }}到期任務</h2>
                <div class="toolbar">
                    <a class="button button-secondary button-small" href="{{ route('tasks.index', [...$filterQuery, 'view' => 'calendar', 'month' => $month->subMonth()->format('Y-m')]) }}">上個月</a>
                    <a class="button button-secondary button-small" href="{{ route('tasks.index', [...$filterQuery, 'view' => 'calendar']) }}">本月</a>
                    <a class="button button-secondary button-small" href="{{ route('tasks.index', [...$filterQuery, 'view' => 'calendar', 'month' => $month->addMonth()->format('Y-m')]) }}">下個月</a>
                </div>
            </div>
            <div class="task-calendar" role="table" aria-label="{{ $month->format('Y 年 n 月') }}任務日曆">
                <div class="task-calendar-row task-calendar-head" role="row">
                    @foreach (['一', '二', '三', '四', '五', '六', '日'] as $weekday)
                        <span role="columnheader">週{{ $weekday }}</span>
                    @endforeach
                </div>
                @for ($weekStart = $gridStart; $weekStart->lte($gridEnd); $weekStart = $weekStart->addWeek())
                    <div class="task-calendar-row" role="row">
                        @for ($offset = 0; $offset < 7; $offset++)
                            @php $day = $weekStart->addDays($offset); @endphp
                            <div class="task-calendar-day{{ $day->month !== $month->month ? ' is-outside' : '' }}{{ $day->equalTo($today) ? ' is-today' : '' }}" role="cell">
                                <time class="task-calendar-date" datetime="{{ $day->toDateString() }}">{{ $day->day }}</time>
                                @foreach ($tasksByDate->get($day->toDateString(), collect()) as $task)
                                    <a class="task-calendar-item{{ $task->isOverdue($today) ? ' is-overdue' : '' }}{{ $task->isOpen() ? '' : ' is-closed' }}" href="{{ route('tasks.show', $task) }}">{{ $task->client->name }}：{{ $task->title }}</a>
                                @endforeach
                            </div>
                        @endfor
                    </div>
                @endfor
            </div>
        </section>
    @endif

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="create-task-title">
            <div class="panel-header">
                <h2 id="create-task-title" class="panel-title">新增任務</h2>
            </div>
            <div class="panel-body">
                @if ($clients->isEmpty())
                    <p class="empty-copy">請先建立客戶。</p>
                @else
                    <form action="{{ route('tasks.store') }}" method="POST" aria-labelledby="create-task-title">
                        @csrf
                        <div class="form-grid">
                            <div class="field-group">
                                <label class="field-label" for="task-client">客戶</label>
                                <select class="field-select{{ $errors->has('client_id') ? ' is-invalid' : '' }}" id="task-client" name="client_id" required>
                                    @foreach ($clients as $client)
                                        <option value="{{ $client->id }}" @selected((string) $selectedClientId === (string) $client->id)>{{ $client->name }}</option>
                                    @endforeach
                                </select>
                                @error('client_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="field-group">
                                <label class="field-label" for="task-priority">優先級</label>
                                <select class="field-select{{ $errors->has('priority') ? ' is-invalid' : '' }}" id="task-priority" name="priority" required>
                                    @foreach (ClientTask::PRIORITIES as $priority => $label)
                                        <option value="{{ $priority }}" @selected(old('priority', ClientTask::PRIORITY_MEDIUM) === $priority)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('priority')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="field-group">
                                <label class="field-label" for="task-due-on">期限（選填）</label>
                                <input class="field-input{{ $errors->has('due_on') ? ' is-invalid' : '' }}" id="task-due-on" name="due_on" type="date" value="{{ old('due_on') }}">
                                @error('due_on')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="field-group">
                                <label class="field-label" for="task-assignee">負責人（選填）</label>
                                <select class="field-select{{ $errors->has('assignee_user_id') ? ' is-invalid' : '' }}" id="task-assignee" name="assignee_user_id">
                                    <option value="">尚未指派</option>
                                    @foreach ($assignees as $assignee)
                                        <option value="{{ $assignee->id }}" @selected((string) old('assignee_user_id') === (string) $assignee->id)>{{ $assignee->name }}</option>
                                    @endforeach
                                </select>
                                <p class="field-help">只能指派給可處理該客戶的成員。</p>
                                @error('assignee_user_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="task-title">標題</label>
                            <input class="field-input{{ $errors->has('title') ? ' is-invalid' : '' }}" id="task-title" name="title" type="text" maxlength="160" value="{{ old('title') }}" required placeholder="例：更換 Meta 疲乏素材">
                            @error('title')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="task-description">說明（選填）</label>
                            <textarea class="field-textarea{{ $errors->has('description') ? ' is-invalid' : '' }}" id="task-description" name="description" rows="3" maxlength="5000">{{ old('description') }}</textarea>
                            @error('description')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div class="form-actions">
                            <button class="button button-primary" type="submit">新增任務</button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
    @endif
@endsection
