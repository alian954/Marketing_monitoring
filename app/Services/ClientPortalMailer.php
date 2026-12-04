<?php

namespace App\Services;

use App\Mail\NotificationMessage;
use App\Models\ClientApproval;
use App\Models\ClientApprovalEvent;
use App\Models\ClientPortalContact;
use App\Models\ClientTask;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the client portal's emails: sign-in links to contacts, new approval requests and tasks waiting for
 * the client, and the client's decisions back to agency staff.
 */
class ClientPortalMailer
{
    public function sendLoginLink(ClientPortalContact $contact, bool $isInvitation): void
    {
        $client = $contact->client;
        $token = $contact->issueLoginToken();
        $brandName = $client->portalBrandName();

        $this->send($contact->email, new NotificationMessage(
            subjectLine: $isInvitation
                ? "[{$brandName}] 邀請您使用 {$client->name} 客戶專區"
                : "[{$brandName}] {$client->name} 客戶專區登入連結",
            heading: $isInvitation ? "{$contact->name} 您好，邀請您使用客戶專區" : '客戶專區登入連結',
            lines: [
                "您可以在 {$client->name} 的客戶專區查看成效報表、審核素材與確認已完成的工作。",
                '此連結 '.ClientPortalContact::LOGIN_TOKEN_MINUTES.' 分鐘內有效，只能使用一次。之後可在登入頁輸入此 Email 重新取得連結。',
            ],
            actionUrl: route('portal.login.token', $token),
            actionLabel: '登入客戶專區',
            footer: '如果您沒有申請登入，請忽略這封信。請勿轉寄此郵件。',
        ));
    }

    public function notifyApprovalSubmitted(ClientApproval $approval): void
    {
        $client = $approval->client;
        $brandName = $client->portalBrandName();

        foreach ($client->portalContacts()->active()->get() as $contact) {
            $this->send($contact->email, new NotificationMessage(
                subjectLine: "[{$brandName}] 待審核：{$approval->title}",
                heading: "有一項{$approval->typeLabel()}等待您審核",
                lines: [
                    "項目：{$approval->title}（第 {$approval->current_version} 版）",
                    $approval->due_on !== null ? '希望回覆日期：'.$approval->due_on->format('Y/n/j') : '請登入客戶專區查看內容並核准或提出修改意見。',
                ],
                actionUrl: route('portal.login'),
                actionLabel: '前往客戶專區',
            ));
        }
    }

    public function notifyApprovalDecided(ClientApproval $approval, ClientApprovalEvent $event): void
    {
        $email = $approval->createdBy?->email;

        if ($email === null) {
            return;
        }

        $this->send($email, new NotificationMessage(
            subjectLine: "[{$approval->client->name}] 客戶{$event->actionLabel()}：{$approval->title}",
            heading: "{$event->actorName()}{$event->actionLabel()}「{$approval->title}」",
            lines: array_values(array_filter([
                "版本：第 {$event->version} 版",
                $event->body !== null ? "意見：{$event->body}" : null,
            ])),
            actionUrl: route('approvals.show', $approval),
            actionLabel: '查看審核紀錄',
        ));
    }

    public function notifyTaskAwaitingClient(ClientTask $task): void
    {
        $client = $task->client;
        $brandName = $client->portalBrandName();

        foreach ($client->portalContacts()->active()->get() as $contact) {
            $this->send($contact->email, new NotificationMessage(
                subjectLine: "[{$brandName}] 請確認已完成的工作：{$task->title}",
                heading: '有一項工作等待您確認',
                lines: ["工作：{$task->title}", '請登入客戶專區確認結果，或退回並說明需要調整的地方。'],
                actionUrl: route('portal.login'),
                actionLabel: '前往客戶專區',
            ));
        }
    }

    public function notifyTaskReviewedByClient(ClientTask $task, string $decisionLabel, ?string $comment): void
    {
        $emails = collect([$task->assignee?->email, $task->createdBy?->email])->filter()->unique();

        foreach ($emails as $email) {
            $this->send($email, new NotificationMessage(
                subjectLine: "[{$task->client->name}] 客戶{$decisionLabel}：{$task->title}",
                heading: "客戶{$decisionLabel}「{$task->title}」",
                lines: array_values(array_filter([$comment !== null ? "客戶意見：{$comment}" : null])),
                actionUrl: route('tasks.show', $task),
                actionLabel: '查看任務',
            ));
        }
    }

    private function send(string $email, NotificationMessage $message): void
    {
        try {
            Mail::to($email)->send($message);
        } catch (Throwable $exception) {
            Log::warning('Client portal email could not be sent.', ['exception' => $exception::class]);
        }
    }
}
