<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientApproval;
use App\Models\User;
use App\Services\ClientPortalMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClientApprovalController extends Controller
{
    private const LIST_LIMIT = 200;

    private const MAX_OPEN_APPROVALS_PER_CLIENT = 500;

    /** @var array<string, string> */
    private const VALIDATION_MESSAGES = [
        'client_id.required' => '請選擇客戶。',
        'client_id.integer' => '所選客戶無效。',
        'title.required' => '請輸入審核項目名稱。',
        'title.max' => '名稱不得超過 160 個字。',
        'type.required' => '請選擇類型。',
        'type.in' => '所選類型無效。',
        'description.max' => '說明不得超過 5000 個字。',
        'asset_url.url' => '連結格式無效。',
        'asset_url.max' => '連結不得超過 2048 個字。',
        'asset_url.starts_with' => '連結必須以 https:// 或 http:// 開頭。',
        'due_on.date_format' => '日期格式無效。',
        'due_on.after_or_equal' => '日期超出可設定範圍。',
        'due_on.before_or_equal' => '日期超出可設定範圍。',
        'body.required' => '請輸入留言內容。',
        'body.max' => '留言不得超過 2000 個字。',
    ];

    public function __construct(private readonly ClientPortalMailer $mailer) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $clientId = is_string($request->query('client_id')) && ctype_digit($request->query('client_id')) ? (int) $request->query('client_id') : null;
        $status = is_string($request->query('status')) && array_key_exists($request->query('status'), ClientApproval::STATUSES) ? $request->query('status') : null;
        $query = ClientApproval::query()
            ->whereIn('client_id', Client::query()->select('id'))
            ->when($clientId !== null, static fn ($query) => $query->where('client_id', $clientId))
            ->when($status !== null, static fn ($query) => $query->where('status', $status));

        return response()
            ->view('approvals.index', [
                'approvals' => (clone $query)->with(['client:id,name', 'createdBy:id,name'])
                    ->orderByRaw("case status when 'changes_requested' then 0 when 'pending' then 1 else 2 end")
                    ->orderByDesc('updated_at')
                    ->limit(self::LIST_LIMIT)
                    ->get(),
                'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
                'filters' => ['client_id' => $clientId, 'status' => $status],
                'counts' => ClientApproval::query()
                    ->whereIn('client_id', Client::query()->select('id'))
                    ->selectRaw('status, count(*) as aggregate')
                    ->groupBy('status')
                    ->pluck('aggregate', 'status'),
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'client_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', Rule::in(array_keys(ClientApproval::TYPES))],
            ...$this->versionRules(),
            'due_on' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
        ], self::VALIDATION_MESSAGES);
        $client = Client::query()->find((int) $validated['client_id']);

        if (! $client instanceof Client) {
            return back()->withErrors(['client_id' => '所選客戶無效。'])->withInput();
        }

        if ($client->approvals()->whereIn('status', [ClientApproval::STATUS_PENDING, ClientApproval::STATUS_CHANGES_REQUESTED])->count() >= self::MAX_OPEN_APPROVALS_PER_CLIENT) {
            return back()->withErrors(['title' => '此客戶進行中的審核項目已達上限，請先結案舊項目。'])->withInput();
        }

        $approval = DB::transaction(function () use ($client, $user, $validated): ClientApproval {
            /** @var ClientApproval $approval */
            $approval = $client->approvals()->create([
                'title' => trim($validated['title']),
                'type' => $validated['type'],
                'status' => ClientApproval::STATUS_PENDING,
                'current_version' => 1,
                'due_on' => $validated['due_on'] ?? null,
                'created_by_user_id' => $user->getKey(),
            ]);
            $this->createVersion($approval, $user, $validated, 'submitted');

            return $approval;
        });
        $this->mailer->notifyApprovalSubmitted($approval);

        return redirect()->route('approvals.show', $approval)->with('status', $this->submittedMessage($client));
    }

    public function show(Request $request, ClientApproval $approval): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $approval->load(['client:id,name', 'createdBy:id,name', 'decidedBy:id,name']);

        return response()
            ->view('approvals.show', [
                'approval' => $approval,
                'versions' => $approval->versions()->with('createdBy:id,name')->orderByDesc('version')->get(),
                'events' => $approval->events()->with(['user:id,name', 'contact:id,name'])->orderByDesc('id')->limit(300)->get(),
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
                'hasPortalContacts' => $approval->client->portalContacts()->active()->exists(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function storeVersion(Request $request, ClientApproval $approval): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($approval->isClosed(), 409, '此審核項目已結案。');

        $validated = $request->validate($this->versionRules(), self::VALIDATION_MESSAGES);

        DB::transaction(function () use ($approval, $user, $validated): void {
            $approval->forceFill([
                'current_version' => $approval->current_version + 1,
                'status' => ClientApproval::STATUS_PENDING,
                'decided_at' => null,
                'decided_by_contact_id' => null,
            ])->save();
            $this->createVersion($approval, $user, $validated, 'resubmitted');
        });
        $this->mailer->notifyApprovalSubmitted($approval);

        return redirect()->route('approvals.show', $approval)->with('status', '已送出第 '.$approval->current_version.' 版。');
    }

    public function storeComment(Request $request, ClientApproval $approval): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate(['body' => ['required', 'string', 'max:2000']], self::VALIDATION_MESSAGES);
        $body = trim($validated['body']);

        if ($body === '') {
            return back()->withErrors(['body' => '請輸入留言內容。']);
        }

        $approval->events()->create(['version' => $approval->current_version, 'action' => 'commented', 'user_id' => $user->getKey(), 'body' => $body]);
        $approval->touch();

        return redirect()->route('approvals.show', $approval)->with('status', '已新增留言。');
    }

    public function withdraw(Request $request, ClientApproval $approval): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($approval->isClosed(), 409, '此審核項目已結案。');

        DB::transaction(function () use ($approval, $user): void {
            $approval->forceFill(['status' => ClientApproval::STATUS_WITHDRAWN])->save();
            $approval->events()->create(['version' => $approval->current_version, 'action' => 'withdrawn', 'user_id' => $user->getKey()]);
        });

        return redirect()->route('approvals.show', $approval)->with('status', '已撤回審核。');
    }

    public function destroy(Request $request, ClientApproval $approval): RedirectResponse
    {
        $approval->forceFill(['deleted_by_user_id' => $request->user()?->getAuthIdentifier()])->saveQuietly();
        $approval->delete();

        return redirect()->route('approvals.index')->with('status', '已將審核項目「'.$approval->title.'」移到回收桶，'.TrashController::RETENTION_DAYS.' 天內可還原。');
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function versionRules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:5000'],
            'asset_url' => ['nullable', 'string', 'max:2048', 'url', 'starts_with:https://,http://'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function createVersion(ClientApproval $approval, User $user, array $validated, string $action): void
    {
        $description = trim((string) ($validated['description'] ?? ''));
        $assetUrl = trim((string) ($validated['asset_url'] ?? ''));

        $approval->versions()->create([
            'version' => $approval->current_version,
            'description' => $description === '' ? null : $description,
            'asset_url' => $assetUrl === '' ? null : $assetUrl,
            'created_by_user_id' => $user->getKey(),
        ]);
        $approval->events()->create(['version' => $approval->current_version, 'action' => $action, 'user_id' => $user->getKey()]);
    }

    private function submittedMessage(Client $client): string
    {
        return $client->portalContacts()->active()->exists()
            ? '已送出審核並通知客戶專區聯絡人。'
            : '已建立審核項目。此客戶尚未邀請客戶專區聯絡人，請先邀請客戶才能審核。';
    }
}
