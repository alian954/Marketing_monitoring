<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientTask;
use App\Models\ClientTaskActivity;
use App\Models\ClientTaskAttachment;
use App\Models\User;
use App\Services\ClientPortalMailer;
use App\Services\ClientTaskAssignees;
use App\Services\ClientTaskSourceResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientTaskController extends Controller
{
    private const LIST_LIMIT = 300;

    private const MAX_OPEN_TASKS_PER_CLIENT = 1000;

    /** @var list<string> */
    private const VIEWS = ['board', 'list', 'calendar'];

    /** @var list<string> */
    private const DUE_FILTERS = ['overdue', 'today', 'week', 'none'];

    /** @var array<string, string> */
    private const VALIDATION_MESSAGES = [
        'client_id.required' => '請選擇客戶。',
        'client_id.integer' => '所選客戶無效。',
        'title.required' => '請輸入任務標題。',
        'title.max' => '任務標題不得超過 160 個字。',
        'description.max' => '說明不得超過 5000 個字。',
        'priority.required' => '請選擇優先級。',
        'priority.in' => '所選優先級無效。',
        'status.required' => '請選擇狀態。',
        'status.in' => '所選狀態無效。',
        'due_on.date_format' => '期限格式無效。',
        'due_on.after_or_equal' => '期限超出可設定範圍。',
        'due_on.before_or_equal' => '期限超出可設定範圍。',
        'assignee_user_id.integer' => '所選負責人無效。',
        'body.required' => '請輸入留言內容。',
        'body.max' => '留言不得超過 2000 個字。',
        'time_spent_hours.numeric' => '工時必須是數字。',
        'time_spent_hours.min' => '工時不可為負數。',
        'time_spent_hours.max' => '工時超出可記錄範圍。',
    ];

    public function __construct(
        private readonly ClientTaskAssignees $assignees,
        private readonly ClientTaskSourceResolver $sourceResolver,
        private readonly ClientPortalMailer $portalMailer,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $today = $this->today();
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'board';
        $clients = Client::query()->orderBy('name')->get(['id', 'name']);
        $filters = [
            'client_id' => $this->integerQuery($request, 'client_id'),
            'assignee' => $request->query('assignee') === 'me' || $request->query('assignee') === 'none'
                ? $request->query('assignee')
                : $this->integerQuery($request, 'assignee'),
            'status' => is_string($request->query('status')) && array_key_exists($request->query('status'), ClientTask::STATUSES) ? $request->query('status') : null,
            'priority' => is_string($request->query('priority')) && array_key_exists($request->query('priority'), ClientTask::PRIORITIES) ? $request->query('priority') : null,
            'due' => in_array($request->query('due'), self::DUE_FILTERS, true) ? $request->query('due') : null,
            'show_closed' => $request->boolean('show_closed'),
        ];
        $month = $this->calendarMonth($request, $today);

        $query = ClientTask::query()
            ->visibleToCurrentUser()
            ->with(['client:id,name', 'assignee:id,name']);
        $this->applyFilters($query, $filters, $user, $today);

        if ($view === 'calendar') {
            $query->whereNotNull('due_on')
                ->whereBetween('due_on', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]);
        }

        $tasks = $query
            ->orderByRaw('case when due_on is null then 1 else 0 end')
            ->orderBy('due_on')
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get();

        $visibleTasks = ClientTask::query()->visibleToCurrentUser();

        return response()
            ->view('tasks.index', [
                'tasks' => $tasks,
                'view' => $view,
                'filters' => $filters,
                'clients' => $clients,
                'assignees' => $this->assignees->forWorkspace($user),
                'today' => $today,
                'month' => $month,
                'listLimit' => self::LIST_LIMIT,
                'summary' => [
                    'open' => (clone $visibleTasks)->open()->count(),
                    'overdue' => (clone $visibleTasks)->overdue($today)->count(),
                    'mine' => (clone $visibleTasks)->open()->where('assignee_user_id', $user->getKey())->count(),
                    'in_review' => (clone $visibleTasks)->where('status', ClientTask::STATUS_IN_REVIEW)->count(),
                ],
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $client = $this->visibleClient($request->input('client_id'));

        if ($client === null) {
            return back()->withErrors(['client_id' => '所選客戶無效。'])->withInput();
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', 'string', Rule::in(array_keys(ClientTask::PRIORITIES))],
            'due_on' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'assignee_user_id' => ['nullable', 'integer'],
        ], self::VALIDATION_MESSAGES);

        $assigneeId = $this->validatedAssigneeId($client, $user, $validated['assignee_user_id'] ?? null);

        if ($assigneeId === false) {
            return back()->withErrors(['assignee_user_id' => '負責人必須是可處理此客戶的成員。'])->withInput();
        }

        if ($client->tasks()->open()->count() >= self::MAX_OPEN_TASKS_PER_CLIENT) {
            return back()->withErrors(['title' => '每個客戶最多可有 '.number_format(self::MAX_OPEN_TASKS_PER_CLIENT).' 項未完成任務。'])->withInput();
        }

        $task = $this->createTask($client, $user, [
            'title' => trim($validated['title']),
            'description' => $this->nullableText($validated['description'] ?? null),
            'priority' => $validated['priority'],
            'due_on' => $validated['due_on'] ?? null,
            'assignee_user_id' => $assigneeId,
        ]);

        return redirect()->route('tasks.show', $task)->with('status', '已建立任務。');
    }

    public function storeFromSource(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'client_id' => ['required', 'integer'],
            'source_type' => ['required', 'string', Rule::in(array_keys(ClientTask::SOURCES))],
            'source_id' => ['required', 'integer', 'min:1'],
            'recommendation' => ['nullable', 'integer', 'min:0', 'max:50'],
        ], self::VALIDATION_MESSAGES);

        $client = $this->visibleClient($validated['client_id']);
        $prefill = $client === null
            ? null
            : $this->sourceResolver->resolve(
                $client,
                $validated['source_type'],
                (int) $validated['source_id'],
                isset($validated['recommendation']) ? (int) $validated['recommendation'] : null,
            );

        abort_if($client === null || $prefill === null, 404);

        $existing = $client->tasks()
            ->withTrashed()
            ->where('source_type', $validated['source_type'])
            ->where('source_id', $validated['source_id'])
            ->where('source_reference', $prefill['source_reference'])
            ->first();

        if ($existing instanceof ClientTask && $existing->trashed()) {
            $existing->restore();
            $existing->forceFill(['deleted_by_user_id' => null])->saveQuietly();

            return redirect()->route('tasks.show', $existing)->with('status', '此項目的任務原本在回收桶，已還原。');
        }

        if ($existing instanceof ClientTask) {
            return redirect()->route('tasks.show', $existing)->with('status', '此項目已建立過任務。');
        }

        $task = $this->createTask($client, $user, [
            'title' => $prefill['title'],
            'description' => $prefill['description'],
            'priority' => $prefill['priority'],
            'due_on' => $prefill['priority'] === ClientTask::PRIORITY_URGENT ? $this->today()->toDateString() : null,
            'assignee_user_id' => $user->getKey(),
            'source_type' => $validated['source_type'],
            'source_id' => (int) $validated['source_id'],
            'source_reference' => $prefill['source_reference'],
        ]);

        return redirect()->route('tasks.show', $task)->with('status', '已從'.ClientTask::SOURCES[$validated['source_type']].'建立任務。');
    }

    public function show(Request $request, ClientTask $task): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $task->load(['client:id,name', 'assignee:id,name', 'createdBy:id,name']);

        return response()
            ->view('tasks.show', [
                'task' => $task,
                'activities' => $task->activities()->with(['user:id,name', 'contact:id,name'])->orderByDesc('id')->limit(200)->get(),
                'hasPortalContacts' => $task->client->portalContacts()->active()->exists(),
                'attachments' => $task->attachments()->with('user:id,name')->latest('id')->get(),
                'assignees' => $this->assignees->forClient($task->client, $user),
                'sourceUrl' => $this->sourceResolver->sourceUrl($task),
                'today' => $this->today(),
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, ClientTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'string', Rule::in(array_keys(ClientTask::STATUSES))],
            'priority' => ['required', 'string', Rule::in(array_keys(ClientTask::PRIORITIES))],
            'due_on' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'assignee_user_id' => ['nullable', 'integer'],
            'time_spent_hours' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ], self::VALIDATION_MESSAGES);

        $assigneeId = $this->validatedAssigneeId($task->client, $user, $validated['assignee_user_id'] ?? null);

        if ($assigneeId === false) {
            return back()->withErrors(['assignee_user_id' => '負責人必須是可處理此客戶的成員。'])->withInput();
        }

        $wasAwaitingClient = $this->isAwaitingClient($task);
        $clientVisible = $request->boolean('client_visible');

        DB::transaction(function () use ($task, $user, $validated, $assigneeId, $clientVisible): void {
            $title = trim($validated['title']);
            $description = $this->nullableText($validated['description'] ?? null);

            if ($title !== $task->title || $description !== $task->description) {
                $this->recordActivity($task, $user, ClientTaskActivity::TYPE_DETAILS);
            }

            if ($validated['priority'] !== $task->priority) {
                $this->recordActivity($task, $user, ClientTaskActivity::TYPE_PRIORITY, $task->priorityLabel(), ClientTask::PRIORITIES[$validated['priority']]);
            }

            $dueOn = $validated['due_on'] ?? null;

            if ($dueOn !== $task->due_on?->toDateString()) {
                $this->recordActivity($task, $user, ClientTaskActivity::TYPE_DUE_DATE, $task->due_on?->format('Y/n/j'), $dueOn === null ? null : CarbonImmutable::parse($dueOn)->format('Y/n/j'));
            }

            if ($assigneeId !== $task->assignee_user_id) {
                $this->recordActivity($task, $user, ClientTaskActivity::TYPE_ASSIGNEE, $task->assignee?->name, $assigneeId === null ? null : User::query()->whereKey($assigneeId)->value('name'));
            }

            $task->fill([
                'title' => $title,
                'description' => $description,
                'priority' => $validated['priority'],
                'due_on' => $dueOn,
                'assignee_user_id' => $assigneeId,
                'client_visible' => $clientVisible,
                'time_spent_minutes' => (int) round(((float) ($validated['time_spent_hours'] ?? 0)) * 60),
            ]);
            $this->applyStatus($task, $user, $validated['status']);
            $task->save();
        });
        $this->notifyClientWhenNewlyAwaiting($task, $wasAwaitingClient);

        return redirect()->route('tasks.show', $task)->with('status', '已更新任務。');
    }

    public function updateStatus(Request $request, ClientTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(ClientTask::STATUSES))],
        ], self::VALIDATION_MESSAGES);

        $wasAwaitingClient = $this->isAwaitingClient($task);

        DB::transaction(function () use ($task, $user, $validated): void {
            $this->applyStatus($task, $user, $validated['status']);
            $task->save();
        });
        $this->notifyClientWhenNewlyAwaiting($task, $wasAwaitingClient);

        return back()->with('status', '已將「'.$task->title.'」改為'.$task->statusLabel().'。');
    }

    public function storeComment(Request $request, ClientTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ], self::VALIDATION_MESSAGES);

        $body = trim($validated['body']);

        if ($body === '') {
            return back()->withErrors(['body' => '請輸入留言內容。']);
        }

        $this->recordActivity($task, $user, ClientTaskActivity::TYPE_COMMENT, body: $body);
        $task->touch();

        return redirect()->route('tasks.show', $task)->with('status', '已新增留言。');
    }

    public function storeAttachment(Request $request, ClientTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'attachment' => ['required', 'file', 'max:'.ClientTaskAttachment::MAX_KILOBYTES, 'extensions:'.implode(',', ClientTaskAttachment::ALLOWED_EXTENSIONS)],
        ], [
            'attachment.required' => '請選擇檔案。',
            'attachment.file' => '檔案上傳失敗，請重試。',
            'attachment.uploaded' => '檔案上傳失敗，請重試。',
            'attachment.max' => '檔案不可超過 10 MB。',
            'attachment.extensions' => '只能上傳 '.implode('、', ClientTaskAttachment::ALLOWED_EXTENSIONS).' 檔案。',
        ]);

        if ($task->attachments()->count() >= ClientTaskAttachment::MAX_PER_TASK) {
            return back()->withErrors(['attachment' => '每個任務最多 '.ClientTaskAttachment::MAX_PER_TASK.' 個附件。']);
        }

        $file = $validated['attachment'];
        $path = $file->store('task-attachments/'.$task->getKey(), ClientTaskAttachment::DISK);
        abort_if($path === false, 500, '檔案儲存失敗。');
        $originalName = mb_substr(str_replace(['/', '\\', "\0"], '_', $file->getClientOriginalName()), 0, 255);

        $task->attachments()->create([
            'user_id' => $user->getKey(),
            'original_name' => $originalName === '' ? 'attachment' : $originalName,
            'path' => $path,
            'mime_type' => mb_substr((string) $file->getMimeType(), 0, 100),
            'size_bytes' => (int) $file->getSize(),
        ]);
        $this->recordActivity($task, $user, ClientTaskActivity::TYPE_COMMENT, body: '上傳附件：'.$originalName);
        $task->touch();

        return redirect()->route('tasks.show', $task)->with('status', '已上傳附件。');
    }

    public function downloadAttachment(ClientTask $task, int $attachment): StreamedResponse
    {
        $taskAttachment = $task->attachments()->findOrFail($attachment);
        abort_unless(Storage::disk(ClientTaskAttachment::DISK)->exists($taskAttachment->path), 404);

        return Storage::disk(ClientTaskAttachment::DISK)->download($taskAttachment->path, $taskAttachment->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroyAttachment(ClientTask $task, int $attachment): RedirectResponse
    {
        $task->attachments()->findOrFail($attachment)->delete();

        return redirect()->route('tasks.show', $task)->with('status', '已刪除附件。');
    }

    public function destroy(Request $request, ClientTask $task): RedirectResponse
    {
        $task->forceFill(['deleted_by_user_id' => $request->user()?->getAuthIdentifier()])->saveQuietly();
        $task->delete();

        return redirect()->route('tasks.index')->with('status', '已將任務「'.$task->title.'」移到回收桶，'.TrashController::RETENTION_DAYS.' 天內可還原。');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTask(Client $client, User $user, array $attributes): ClientTask
    {
        return DB::transaction(function () use ($client, $user, $attributes): ClientTask {
            /** @var ClientTask $task */
            $task = $client->tasks()->create([
                ...$attributes,
                'status' => ClientTask::STATUS_TODO,
                'created_by_user_id' => $user->getKey(),
            ]);
            $this->recordActivity($task, $user, ClientTaskActivity::TYPE_CREATED, to: $task->sourceLabel());

            return $task;
        });
    }

    private function applyStatus(ClientTask $task, User $user, string $status): void
    {
        if ($status === $task->status) {
            return;
        }

        $this->recordActivity($task, $user, ClientTaskActivity::TYPE_STATUS, $task->statusLabel(), ClientTask::STATUSES[$status]);
        $task->status = $status;
        $task->completed_at = $status === ClientTask::STATUS_DONE ? now() : null;
    }

    private function isAwaitingClient(ClientTask $task): bool
    {
        return $task->client_visible && $task->status === ClientTask::STATUS_IN_REVIEW;
    }

    private function notifyClientWhenNewlyAwaiting(ClientTask $task, bool $wasAwaitingClient): void
    {
        if (! $wasAwaitingClient && $this->isAwaitingClient($task)) {
            $this->portalMailer->notifyTaskAwaitingClient($task);
        }
    }

    private function recordActivity(ClientTask $task, User $user, string $type, ?string $from = null, ?string $to = null, ?string $body = null): void
    {
        $task->activities()->create([
            'user_id' => $user->getKey(),
            'type' => $type,
            'from_value' => $from === null ? null : mb_substr($from, 0, 160),
            'to_value' => $to === null ? null : mb_substr($to, 0, 160),
            'body' => $body,
        ]);
    }

    /**
     * @return int|false|null False means the requested assignee cannot work on this client.
     */
    private function validatedAssigneeId(Client $client, User $actor, mixed $assigneeId): int|false|null
    {
        if ($assigneeId === null || $assigneeId === '') {
            return null;
        }

        $assigneeId = (int) $assigneeId;

        return $this->assignees->forClient($client, $actor)->contains('id', $assigneeId) ? $assigneeId : false;
    }

    private function visibleClient(mixed $clientId): ?Client
    {
        if (! is_numeric($clientId)) {
            return null;
        }

        return Client::query()->find((int) $clientId);
    }

    /**
     * @param  Builder<ClientTask>  $query
     * @param  array{client_id: ?int, assignee: int|string|null, status: ?string, priority: ?string, due: ?string, show_closed: bool}  $filters
     */
    private function applyFilters(Builder $query, array $filters, User $user, CarbonImmutable $today): void
    {
        $query->when($filters['client_id'] !== null, static fn (Builder $query) => $query->where('client_id', $filters['client_id']));

        match ($filters['assignee']) {
            null => null,
            'me' => $query->where('assignee_user_id', $user->getKey()),
            'none' => $query->whereNull('assignee_user_id'),
            default => $query->where('assignee_user_id', $filters['assignee']),
        };

        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        } elseif (! $filters['show_closed']) {
            $query->where(static function (Builder $query) use ($today): void {
                $query->open()->orWhere('completed_at', '>=', $today->subDays(7)->startOfDay()->utc());
            });
        }

        $query->when($filters['priority'] !== null, static fn (Builder $query) => $query->where('priority', $filters['priority']));

        match ($filters['due']) {
            'overdue' => $query->overdue($today),
            'today' => $query->whereDate('due_on', $today->toDateString()),
            'week' => $query->whereBetween('due_on', [$today->toDateString(), $today->addDays(6)->toDateString()]),
            'none' => $query->whereNull('due_on'),
            default => null,
        };
    }

    private function calendarMonth(Request $request, CarbonImmutable $today): CarbonImmutable
    {
        $month = $request->query('month');

        if (is_string($month) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/', $month) === 1) {
            return CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Taipei');
        }

        return $today->startOfMonth();
    }

    private function integerQuery(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    private function nullableText(?string $text): ?string
    {
        $text = $text === null ? '' : trim($text);

        return $text === '' ? null : $text;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Taipei')->startOfDay();
    }
}
