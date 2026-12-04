@extends('layouts.app')

@section('title', $task->title.'｜工作任務')

@section('content')
    @php
        use App\Models\ClientTask;
        use App\Models\ClientTaskActivity;

        $selectedAssignee = (string) old('assignee_user_id', $task->assignee_user_id);
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('tasks.index') }}">工作任務</a><span aria-hidden="true">/</span>
        <span aria-current="page">{{ $task->title }}</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $task->title }}</h1>
            <p class="page-description">
                {{ $task->client->name }}・{{ $task->statusLabel() }}・優先級 {{ $task->priorityLabel() }}
                @if ($task->due_on !== null)
                    ・期限 <time datetime="{{ $task->due_on->toDateString() }}">{{ $task->due_on->format('Y/n/j') }}</time>
                    @if ($task->isOverdue($today))<strong class="task-overdue-label">已逾期</strong>@endif
                @endif
            </p>
        </div>
        <div class="heading-actions">
            @if ($sourceUrl !== null)
                <a class="button button-secondary" href="{{ $sourceUrl }}">查看來源：{{ $task->sourceLabel() }}</a>
            @endif
            <a class="button button-secondary" href="{{ route('tasks.index', ['client_id' => $task->client_id]) }}">此客戶的任務</a>
        </div>
    </div>

    <div class="task-detail-grid">
        <div>
            <section class="panel" aria-labelledby="task-detail-title">
                <div class="panel-header">
                    <h2 id="task-detail-title" class="panel-title">任務內容</h2>
                </div>
                <div class="panel-body">
                    @if ($canManage)
                        <form action="{{ route('tasks.update', $task) }}" method="POST" aria-labelledby="task-detail-title">
                            @csrf
                            @method('PATCH')
                            <div class="field-group">
                                <label class="field-label" for="task-title">標題</label>
                                <input class="field-input{{ $errors->has('title') ? ' is-invalid' : '' }}" id="task-title" name="title" type="text" maxlength="160" value="{{ old('title', $task->title) }}" required>
                                @error('title')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="form-grid">
                                <div class="field-group">
                                    <label class="field-label" for="task-status">狀態</label>
                                    <select class="field-select" id="task-status" name="status" required>
                                        @foreach (ClientTask::STATUSES as $status => $label)
                                            <option value="{{ $status }}" @selected(old('status', $task->status) === $status)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('status')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                <div class="field-group">
                                    <label class="field-label" for="task-priority">優先級</label>
                                    <select class="field-select" id="task-priority" name="priority" required>
                                        @foreach (ClientTask::PRIORITIES as $priority => $label)
                                            <option value="{{ $priority }}" @selected(old('priority', $task->priority) === $priority)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('priority')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                <div class="field-group">
                                    <label class="field-label" for="task-due-on">期限</label>
                                    <input class="field-input{{ $errors->has('due_on') ? ' is-invalid' : '' }}" id="task-due-on" name="due_on" type="date" value="{{ old('due_on', $task->due_on?->toDateString()) }}">
                                    @error('due_on')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                <div class="field-group">
                                    <label class="field-label" for="task-time-spent">累計工時（小時）</label>
                                    <input class="field-input{{ $errors->has('time_spent_hours') ? ' is-invalid' : '' }}" id="task-time-spent" name="time_spent_hours" type="number" min="0" max="10000" step="0.25" value="{{ old('time_spent_hours', $task->time_spent_minutes > 0 ? round($task->time_spent_minutes / 60, 2) : '') }}">
                                    @error('time_spent_hours')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                <div class="field-group">
                                    <label class="field-label" for="task-assignee">負責人</label>
                                    <select class="field-select{{ $errors->has('assignee_user_id') ? ' is-invalid' : '' }}" id="task-assignee" name="assignee_user_id">
                                        <option value="">尚未指派</option>
                                        @foreach ($assignees as $assignee)
                                            <option value="{{ $assignee->id }}" @selected($selectedAssignee === (string) $assignee->id)>{{ $assignee->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('assignee_user_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div class="field-group">
                                <label class="field-label" for="task-description">說明</label>
                                <textarea class="field-textarea{{ $errors->has('description') ? ' is-invalid' : '' }}" id="task-description" name="description" rows="6" maxlength="5000">{{ old('description', $task->description) }}</textarea>
                                @error('description')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="field-group">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="client_visible" value="1" @checked(old('client_visible', $task->client_visible))>
                                    讓客戶在客戶專區確認這項工作
                                </label>
                                <p class="field-help">
                                    勾選後，任務改為「待確認」時會通知客戶專區聯絡人，客戶可確認完成或退回修改。
                                    @unless ($hasPortalContacts)
                                        此客戶尚未邀請聯絡人，請先到<a href="{{ route('clients.portal.index', $task->client) }}">客戶專區設定</a>邀請。
                                    @endunless
                                </p>
                            </div>
                            <p class="field-help">改為「待確認」代表已處理、等待主管或客戶確認；確認後改為「已完成」，若需重做可退回「處理中」。</p>
                            <div class="form-actions">
                                <button class="button button-primary" type="submit">儲存變更</button>
                            </div>
                        </form>
                    @else
                        <dl class="task-detail-list">
                            <dt>負責人</dt><dd>{{ $task->assignee?->name ?? '尚未指派' }}</dd>
                            <dt>說明</dt><dd class="task-description">{{ $task->description ?? '—' }}</dd>
                        </dl>
                    @endif
                </div>
            </section>

            <section class="panel spaced-top" aria-labelledby="task-attachments-title">
                <div class="panel-header">
                    <h2 id="task-attachments-title" class="panel-title">附件</h2>
                </div>
                <div class="panel-body">
                    @if ($attachments->isEmpty())
                        <p class="empty-copy">尚無附件。</p>
                    @else
                        <ul class="insight-task-list">
                            @foreach ($attachments as $attachment)
                                <li>
                                    <a href="{{ route('tasks.attachments.download', [$task, $attachment->id]) }}">{{ $attachment->original_name }}</a>
                                    <span class="secondary-text">{{ $attachment->sizeLabel() }}・{{ $attachment->user?->name ?? '—' }}・{{ $attachment->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</span>
                                    @if ($canManage)
                                        <form action="{{ route('tasks.attachments.destroy', [$task, $attachment->id]) }}" method="POST" class="inline-form" data-confirm="確定刪除附件「{{ $attachment->original_name }}」？">
                                            @csrf
                                            @method('DELETE')
                                            <button class="button button-quiet button-small" type="submit" aria-label="刪除附件：{{ $attachment->original_name }}">刪除</button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($canManage)
                        <form action="{{ route('tasks.attachments.store', $task) }}" method="POST" enctype="multipart/form-data" class="spaced-top" aria-labelledby="task-attachments-title">
                            @csrf
                            <div class="field-group">
                                <label class="field-label" for="task-attachment">上傳檔案</label>
                                <input class="field-input{{ $errors->has('attachment') ? ' is-invalid' : '' }}" id="task-attachment" name="attachment" type="file" accept=".{{ implode(',.', \App\Models\ClientTaskAttachment::ALLOWED_EXTENSIONS) }}" required>
                                <p class="field-help">單檔 10 MB 以內，每個任務最多 {{ \App\Models\ClientTaskAttachment::MAX_PER_TASK }} 個。</p>
                                @error('attachment')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="form-actions">
                                <button class="button button-secondary" type="submit">上傳</button>
                            </div>
                        </form>
                    @endif
                </div>
            </section>

            <section class="panel spaced-top" aria-labelledby="task-activity-title">
                <div class="panel-header">
                    <h2 id="task-activity-title" class="panel-title">留言與歷程</h2>
                </div>
                <div class="panel-body">
                    @if ($canManage)
                        <form action="{{ route('tasks.comments.store', $task) }}" method="POST" aria-labelledby="task-activity-title">
                            @csrf
                            <div class="field-group">
                                <label class="field-label" for="task-comment">新增留言</label>
                                <textarea class="field-textarea{{ $errors->has('body') ? ' is-invalid' : '' }}" id="task-comment" name="body" rows="3" maxlength="2000" required>{{ old('body') }}</textarea>
                                @error('body')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="form-actions">
                                <button class="button button-secondary" type="submit">送出留言</button>
                            </div>
                        </form>
                    @endif

                    @if ($activities->isEmpty())
                        <p class="empty-copy">尚無紀錄。</p>
                    @else
                        <ol class="task-activity-list">
                            @foreach ($activities as $activity)
                                <li class="task-activity{{ $activity->type === ClientTaskActivity::TYPE_COMMENT ? ' is-comment' : '' }}">
                                    <p class="task-activity-meta">
                                        <strong>{{ $activity->actorName() }}</strong>
                                        <span>{{ $activity->summary() }}</span>
                                        @if ($activity->type === ClientTaskActivity::TYPE_CREATED && $activity->to_value !== null)
                                            <span>（來源：{{ $activity->to_value }}）</span>
                                        @endif
                                        <time class="secondary-text" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time>
                                    </p>
                                    @if ($activity->body !== null)
                                        <p class="task-description">{{ $activity->body }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </section>
        </div>

        <aside class="panel task-detail-aside" aria-labelledby="task-meta-title">
            <div class="panel-header">
                <h2 id="task-meta-title" class="panel-title">資訊</h2>
            </div>
            <div class="panel-body">
                <dl class="task-detail-list">
                    <dt>客戶</dt><dd>{{ $task->client->name }}</dd>
                    <dt>來源</dt><dd>{{ $task->sourceLabel() ?? '手動建立' }}</dd>
                    <dt>累計工時</dt><dd>{{ $task->timeSpentLabel() }}</dd>
                    <dt>建立者</dt><dd>{{ $task->createdBy?->name ?? '—' }}</dd>
                    <dt>建立時間</dt><dd><time datetime="{{ $task->created_at->toIso8601String() }}">{{ $task->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time></dd>
                    @if ($task->completed_at !== null)
                        <dt>完成時間</dt><dd><time datetime="{{ $task->completed_at->toIso8601String() }}">{{ $task->completed_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time></dd>
                    @endif
                </dl>
                @if ($canManage)
                    <form action="{{ route('tasks.destroy', $task) }}" method="POST" class="spaced-top" data-confirm="確定刪除這項任務？任務會移到回收桶，30 天內可還原。">
                        @csrf
                        @method('DELETE')
                        <button class="button button-quiet button-small" type="submit">刪除任務</button>
                    </form>
                @endif
            </div>
        </aside>
    </div>
@endsection
