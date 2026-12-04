<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A submission, decision or comment on an approval request, by agency staff or a client contact.
 */
#[Fillable(['version', 'action', 'user_id', 'client_portal_contact_id', 'body'])]
class ClientApprovalEvent extends Model
{
    public const UPDATED_AT = null;

    /** @var array<string, string> */
    public const ACTIONS = [
        'submitted' => '送出審核',
        'resubmitted' => '送出修改版本',
        'approved' => '核准',
        'changes_requested' => '要求修改',
        'commented' => '留言',
        'withdrawn' => '撤回',
    ];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(ClientApproval::class, 'client_approval_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ClientPortalContact::class, 'client_portal_contact_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    public function actorName(): string
    {
        if ($this->contact !== null) {
            return $this->contact->name.'（客戶）';
        }

        return $this->user?->name ?? '系統';
    }

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
