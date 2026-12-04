<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientApproval;
use App\Models\ClientPortalContact;
use App\Models\ClientReportShare;
use App\Models\ClientReportSnapshot;
use App\Models\ClientTask;
use App\Models\ClientTaskActivity;
use App\Services\ClientPortalMailer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The client portal. Every query is limited to the signed-in contact's own client.
 */
class PortalController extends Controller
{
    private const COMPLETED_TASK_DAYS = 30;

    public function __construct(private readonly ClientPortalMailer $mailer) {}

    public function home(Request $request): Response
    {
        $client = $this->client($request);
        $since = CarbonImmutable::now()->subDays(self::COMPLETED_TASK_DAYS);

        return $this->view('portal.home', $request, [
            'pendingApprovals' => $client->approvals()->with('currentVersion')
                ->awaitingClient()
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->orderByDesc('id')
                ->get(),
            'recentApprovals' => $client->approvals()
                ->where('status', '!=', ClientApproval::STATUS_PENDING)
                ->where('status', '!=', ClientApproval::STATUS_WITHDRAWN)
                ->orderByDesc('updated_at')
                ->limit(10)
                ->get(),
            'tasksAwaitingClient' => $client->tasks()
                ->where('client_visible', true)
                ->where('status', ClientTask::STATUS_IN_REVIEW)
                ->orderByDesc('updated_at')
                ->get(),
            'completedTasks' => $client->tasks()
                ->where('status', ClientTask::STATUS_DONE)
                ->where('completed_at', '>=', $since)
                ->orderByDesc('completed_at')
                ->limit(30)
                ->get(['id', 'title', 'completed_at']),
            'reports' => ClientReportSnapshot::query()
                ->whereIn('client_report_share_id', ClientReportShare::withoutGlobalScopes()
                    ->where('client_id', $client->getKey())
                    ->whereNull('revoked_at')
                    ->where(static fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->select('id'))
                ->orderByDesc('created_at')
                ->limit(20)
                ->get(['id', 'client_report_share_id', 'report_starts_on', 'report_ends_on', 'created_at']),
            'completedSinceDays' => self::COMPLETED_TASK_DAYS,
        ]);
    }

    public function showApproval(Request $request, int $approval): Response
    {
        $approval = $this->approval($request, $approval);

        return $this->view('portal.approval', $request, [
            'approval' => $approval,
            'versions' => $approval->versions()->orderByDesc('version')->get(),
            'events' => $approval->events()->with(['user:id,name', 'contact:id,name'])->orderByDesc('id')->limit(300)->get(),
        ]);
    }

    public function decideApproval(Request $request, int $approval): RedirectResponse
    {
        $approval = $this->approval($request, $approval);
        $contact = $this->contact($request);
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in([ClientApproval::STATUS_APPROVED, ClientApproval::STATUS_CHANGES_REQUESTED])],
            'version' => ['required', 'integer'],
            'body' => ['nullable', 'string', 'max:2000', 'required_if:decision,'.ClientApproval::STATUS_CHANGES_REQUESTED],
        ], [
            'decision.required' => '請選擇核准或要求修改。',
            'decision.in' => '所選決定無效。',
            'body.required_if' => '要求修改時請說明需要調整的地方。',
            'body.max' => '意見不得超過 2000 個字。',
        ]);

        if (! $approval->isPending() || (int) $validated['version'] !== $approval->current_version) {
            return redirect()->route('portal.approvals.show', $approval->getKey())
                ->withErrors(['decision' => '此項目已有新的版本或已處理，請重新檢視後再決定。']);
        }

        $body = trim((string) ($validated['body'] ?? ''));
        $event = DB::transaction(function () use ($approval, $contact, $validated, $body) {
            $approval->forceFill([
                'status' => $validated['decision'],
                'decided_at' => now(),
                'decided_by_contact_id' => $contact->getKey(),
            ])->save();

            return $approval->events()->create([
                'version' => $approval->current_version,
                'action' => $validated['decision'],
                'client_portal_contact_id' => $contact->getKey(),
                'body' => $body === '' ? null : $body,
            ]);
        });
        $event->setRelation('contact', $contact);
        $this->mailer->notifyApprovalDecided($approval, $event);

        return redirect()->route('portal.approvals.show', $approval->getKey())
            ->with('status', $validated['decision'] === ClientApproval::STATUS_APPROVED ? '已核准，感謝您的確認。' : '已送出修改意見。');
    }

    public function commentApproval(Request $request, int $approval): RedirectResponse
    {
        $approval = $this->approval($request, $approval);
        $validated = $request->validate(['body' => ['required', 'string', 'max:2000']], [
            'body.required' => '請輸入留言內容。',
            'body.max' => '留言不得超過 2000 個字。',
        ]);
        $body = trim($validated['body']);

        if ($body !== '') {
            $approval->events()->create([
                'version' => $approval->current_version,
                'action' => 'commented',
                'client_portal_contact_id' => $this->contact($request)->getKey(),
                'body' => $body,
            ]);
            $approval->touch();
        }

        return redirect()->route('portal.approvals.show', $approval->getKey())->with('status', '已送出留言。');
    }

    public function reviewTask(Request $request, int $task): RedirectResponse
    {
        $client = $this->client($request);
        $contact = $this->contact($request);
        $task = $client->tasks()
            ->where('client_visible', true)
            ->where('status', ClientTask::STATUS_IN_REVIEW)
            ->findOrFail($task);
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['confirm', 'return'])],
            'body' => ['nullable', 'string', 'max:2000', 'required_if:decision,return'],
        ], [
            'decision.required' => '請選擇確認或退回。',
            'decision.in' => '所選決定無效。',
            'body.required_if' => '退回時請說明需要調整的地方。',
            'body.max' => '意見不得超過 2000 個字。',
        ]);
        $body = trim((string) ($validated['body'] ?? ''));
        $isConfirmed = $validated['decision'] === 'confirm';
        $newStatus = $isConfirmed ? ClientTask::STATUS_DONE : ClientTask::STATUS_IN_PROGRESS;

        DB::transaction(function () use ($task, $contact, $newStatus, $body): void {
            $task->activities()->create([
                'client_portal_contact_id' => $contact->getKey(),
                'type' => ClientTaskActivity::TYPE_STATUS,
                'from_value' => $task->statusLabel(),
                'to_value' => ClientTask::STATUSES[$newStatus],
            ]);

            if ($body !== '') {
                $task->activities()->create([
                    'client_portal_contact_id' => $contact->getKey(),
                    'type' => ClientTaskActivity::TYPE_COMMENT,
                    'body' => $body,
                ]);
            }

            $task->forceFill([
                'status' => $newStatus,
                'completed_at' => $newStatus === ClientTask::STATUS_DONE ? now() : null,
            ])->save();
        });
        $this->mailer->notifyTaskReviewedByClient($task, $isConfirmed ? '確認完成' : '退回修改', $body === '' ? null : $body);

        return redirect()->route('portal.home')->with('status', $isConfirmed ? '已確認完成「'.$task->title.'」。' : '已退回「'.$task->title.'」並通知負責人。');
    }

    public function downloadReport(Request $request, int $snapshot): StreamedResponse
    {
        $client = $this->client($request);
        $reportSnapshot = ClientReportSnapshot::query()
            ->whereIn('client_report_share_id', ClientReportShare::withoutGlobalScopes()
                ->where('client_id', $client->getKey())
                ->whereNull('revoked_at')
                ->where(static fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->select('id'))
            ->findOrFail($snapshot);

        try {
            $csvContent = $reportSnapshot->csv_content;
        } catch (DecryptException) {
            abort(404);
        }

        abort_unless(is_string($csvContent) && hash_equals($reportSnapshot->csv_sha256, hash('sha256', $csvContent)), 404);

        $response = response()->streamDownload(
            static function () use ($csvContent): void {
                echo $csvContent;
            },
            'report-'.$reportSnapshot->getKey().'-'.($reportSnapshot->report_ends_on ?? $reportSnapshot->created_at)->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function client(Request $request): Client
    {
        $client = $request->attributes->get('portalClient');
        abort_unless($client instanceof Client, 401);

        return $client;
    }

    private function contact(Request $request): ClientPortalContact
    {
        $contact = $request->user('portal');
        abort_unless($contact instanceof ClientPortalContact, 401);

        return $contact;
    }

    private function approval(Request $request, int $approvalId): ClientApproval
    {
        return $this->client($request)->approvals()
            ->where('status', '!=', ClientApproval::STATUS_WITHDRAWN)
            ->findOrFail($approvalId);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function view(string $view, Request $request, array $data): Response
    {
        $client = $this->client($request);

        return response()
            ->view($view, $data + [
                'portalClient' => $client,
                'portalContact' => $this->contact($request),
                'brandName' => $client->portalBrandName(),
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
