<?php

namespace App\Models;

use App\Services\WebhookEventRecorder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change detected on an ad platform, such as a paused campaign or a new daily budget, with an optional
 * note explaining who made it and why.
 */
#[Fillable(['social_engagement_target_id', 'source', 'subject_key', 'subject_name', 'change_type', 'from_value', 'to_value', 'change_percent', 'note', 'noted_by_user_id', 'detected_at'])]
class ClientAdChangeLog extends Model
{
    public const TYPE_ACCOUNT_STATUS = 'account_status';

    public const TYPE_STATUS = 'status';

    public const TYPE_BUDGET = 'budget';

    public const TYPE_NAME = 'name';

    /** @var array<string, string> */
    public const TYPES = [
        self::TYPE_ACCOUNT_STATUS => '帳戶狀態',
        self::TYPE_STATUS => '活動狀態',
        self::TYPE_BUDGET => '預算',
        self::TYPE_NAME => '活動名稱',
    ];

    /** @var array<string, string> */
    public const SOURCES = [
        'google_ads' => 'Google Ads',
        'meta_marketing' => 'Meta Ads',
    ];

    protected static function booted(): void
    {
        static::created(static fn (ClientAdChangeLog $change) => app(WebhookEventRecorder::class)->adChangeDetected($change));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(SocialEngagementTarget::class, 'social_engagement_target_id');
    }

    public function notedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'noted_by_user_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->change_type] ?? $this->change_type;
    }

    /**
     * A one-line description such as "已暫停 → 投放中" or "日預算 +20%".
     */
    public function summary(): string
    {
        $change = ($this->from_value ?? '—').' → '.($this->to_value ?? '—');

        if ($this->change_type === self::TYPE_BUDGET && $this->change_percent !== null) {
            $percent = (float) $this->change_percent;
            $signedPercent = ($percent > 0 ? '+' : '').rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.').'%';

            return $this->from_value === $this->to_value ? $this->to_value.' '.$signedPercent : $change.'（'.$signedPercent.'）';
        }

        return $change;
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    protected function casts(): array
    {
        return [
            'change_percent' => 'decimal:2',
            'detected_at' => 'immutable_datetime',
        ];
    }
}
