<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a task's history: a comment, or a recorded change to its status, assignee, priority or due date.
 */
#[Fillable(['user_id', 'client_portal_contact_id', 'type', 'from_value', 'to_value', 'body'])]
class ClientTaskActivity extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CREATED = 'created';

    public const TYPE_COMMENT = 'comment';

    public const TYPE_STATUS = 'status';

    public const TYPE_ASSIGNEE = 'assignee';

    public const TYPE_PRIORITY = 'priority';

    public const TYPE_DUE_DATE = 'due_date';

    public const TYPE_DETAILS = 'details';

    public function task(): BelongsTo
    {
        return $this->belongsTo(ClientTask::class, 'client_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ClientPortalContact::class, 'client_portal_contact_id');
    }

    public function actorName(): string
    {
        if ($this->contact !== null) {
            return $this->contact->name.'（客戶）';
        }

        return $this->user?->name ?? '系統';
    }

    public function summary(): string
    {
        $from = $this->from_value ?? '—';
        $to = $this->to_value ?? '—';

        return match ($this->type) {
            self::TYPE_CREATED => '建立任務',
            self::TYPE_COMMENT => '留言',
            self::TYPE_STATUS => "狀態：{$from} → {$to}",
            self::TYPE_ASSIGNEE => "負責人：{$from} → {$to}",
            self::TYPE_PRIORITY => "優先級：{$from} → {$to}",
            self::TYPE_DUE_DATE => "期限：{$from} → {$to}",
            self::TYPE_DETAILS => '修改標題或說明',
            default => $this->type,
        };
    }
}
