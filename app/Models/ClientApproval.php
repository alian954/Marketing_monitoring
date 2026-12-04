<?php

namespace App\Models;

use App\Services\WebhookEventRecorder;
use Database\Factories\ClientApprovalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Creative, copy, a landing page or a report sent to the client for approval, with every version and
 * decision kept as history.
 */
#[Fillable(['title', 'type', 'status', 'current_version', 'due_on', 'created_by_user_id', 'decided_at', 'decided_by_contact_id'])]
class ClientApproval extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** @var array<string, string> */
    public const STATUSES = [
        self::STATUS_PENDING => '待客戶審核',
        self::STATUS_CHANGES_REQUESTED => '客戶要求修改',
        self::STATUS_APPROVED => '已核准',
        self::STATUS_WITHDRAWN => '已撤回',
    ];

    /** @var array<string, string> */
    public const TYPES = [
        'creative' => '廣告素材',
        'copy' => '貼文或文案',
        'landing_page' => '活動頁或網站',
        'ad_setup' => '廣告設定',
        'report' => '報表',
        'other' => '其他',
    ];

    /** @use HasFactory<ClientApprovalFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * Binds only approvals of clients the signed-in member can see.
     */
    protected static function booted(): void
    {
        static::updated(static function (ClientApproval $approval): void {
            if ($approval->wasChanged('status') && in_array($approval->status, [self::STATUS_APPROVED, self::STATUS_CHANGES_REQUESTED], true)) {
                app(WebhookEventRecorder::class)->approvalDecided($approval);
            }
        });
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return self::query()
            ->whereIn('client_id', Client::query()->select('id'))
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(ClientPortalContact::class, 'decided_by_contact_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ClientApprovalVersion::class);
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(ClientApprovalVersion::class)->ofMany('version', 'max');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ClientApprovalEvent::class);
    }

    /**
     * @param  Builder<ClientApproval>  $query
     * @return Builder<ClientApproval>
     */
    public function scopeAwaitingClient(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_WITHDRAWN], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'badge-completed',
            self::STATUS_CHANGES_REQUESTED => 'badge-warning',
            self::STATUS_WITHDRAWN => 'badge-cancelled',
            default => 'badge-pending',
        };
    }

    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'current_version' => 'integer',
        ];
    }
}
