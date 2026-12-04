<?php

namespace App\Models;

use App\Services\WebhookEventRecorder;
use Carbon\CarbonImmutable;
use Database\Factories\ClientTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A unit of agency work for one client, created by hand or from a monitoring incident,
 * marketing alert, ad delivery issue or AI insight, and tracked until it is done.
 */
#[Fillable(['title', 'description', 'status', 'priority', 'due_on', 'assignee_user_id', 'created_by_user_id', 'source_type', 'source_id', 'source_reference', 'completed_at', 'client_visible', 'time_spent_minutes', 'due_reminded_on'])]
class ClientTask extends Model
{
    public const STATUS_TODO = 'todo';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_DONE = 'done';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const STATUSES = [
        self::STATUS_TODO => '待處理',
        self::STATUS_IN_PROGRESS => '處理中',
        self::STATUS_IN_REVIEW => '待確認',
        self::STATUS_DONE => '已完成',
        self::STATUS_CANCELLED => '已取消',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = [self::STATUS_TODO, self::STATUS_IN_PROGRESS, self::STATUS_IN_REVIEW];

    public const PRIORITY_URGENT = 'urgent';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_MEDIUM = 'medium';

    public const PRIORITY_LOW = 'low';

    /** @var array<string, string> */
    public const PRIORITIES = [
        self::PRIORITY_URGENT => '緊急',
        self::PRIORITY_HIGH => '高',
        self::PRIORITY_MEDIUM => '中',
        self::PRIORITY_LOW => '低',
    ];

    public const SOURCE_INCIDENT = 'incident';

    public const SOURCE_MARKETING_ALERT_EVENT = 'marketing_alert_event';

    public const SOURCE_AD_DELIVERY_ISSUE = 'ad_delivery_issue';

    public const SOURCE_MARKETING_INSIGHT = 'marketing_insight';

    /** @var array<string, string> */
    public const SOURCES = [
        self::SOURCE_INCIDENT => '網站監測事件',
        self::SOURCE_MARKETING_ALERT_EVENT => '行銷警示',
        self::SOURCE_AD_DELIVERY_ISSUE => '廣告投放問題',
        self::SOURCE_MARKETING_INSIGHT => 'AI 行銷洞察',
    ];

    /** @use HasFactory<ClientTaskFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * Only tasks of clients the signed-in user can see are bound, so editing an ID in the URL
     * cannot reach another client's or another workspace's task.
     */
    protected static function booted(): void
    {
        static::created(static fn (ClientTask $task) => app(WebhookEventRecorder::class)->taskCreated($task));
        static::forceDeleting(static function (ClientTask $task): void {
            $task->attachments()->get()->each->delete();
        });
        static::updated(static function (ClientTask $task): void {
            if ($task->wasChanged('status')) {
                app(WebhookEventRecorder::class)->taskStatusChanged($task, $task->getOriginal('status'));
            }
        });
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return self::query()
            ->visibleToCurrentUser()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    /**
     * @param  Builder<ClientTask>  $query
     * @return Builder<ClientTask>
     */
    public function scopeVisibleToCurrentUser(Builder $query): Builder
    {
        return $query->whereIn('client_id', Client::query()->select('id'));
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClientTaskAttachment::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClientTaskActivity::class);
    }

    /**
     * @param  Builder<ClientTask>  $query
     * @return Builder<ClientTask>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * @param  Builder<ClientTask>  $query
     * @return Builder<ClientTask>
     */
    public function scopeOverdue(Builder $query, CarbonImmutable $today): Builder
    {
        return $query->open()->whereNotNull('due_on')->where('due_on', '<', $today->toDateString());
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isOverdue(CarbonImmutable $today): bool
    {
        return $this->isOpen() && $this->due_on !== null && $this->due_on->lt($today->startOfDay());
    }

    public function timeSpentLabel(): string
    {
        return $this->time_spent_minutes > 0 ? rtrim(rtrim(number_format($this->time_spent_minutes / 60, 2), '0'), '.').' 小時' : '—';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function sourceLabel(): ?string
    {
        return $this->source_type === null ? null : (self::SOURCES[$this->source_type] ?? null);
    }

    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'completed_at' => 'immutable_datetime',
            'client_visible' => 'boolean',
            'time_spent_minutes' => 'integer',
            'due_reminded_on' => 'immutable_date',
        ];
    }
}
