<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A screenshot of a monitored page and how much it differs from the approved baseline.
 */
#[Fillable(['status', 'path', 'diff_path', 'width', 'height', 'difference_percent', 'selector_found', 'form_count', 'http_status', 'error', 'captured_at'])]
class MonitorVisualSnapshot extends Model
{
    public const STATUS_BASELINE = 'baseline';

    public const STATUS_UNCHANGED = 'unchanged';

    public const STATUS_CHANGED = 'changed';

    public const STATUS_FAILED = 'failed';

    /** @var array<string, string> */
    public const STATUSES = [
        self::STATUS_BASELINE => '基準畫面',
        self::STATUS_UNCHANGED => '無明顯變化',
        self::STATUS_CHANGED => '畫面變更',
        self::STATUS_FAILED => '截圖失敗',
    ];

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_CHANGED, self::STATUS_FAILED => 'badge-critical',
            self::STATUS_BASELINE => 'badge-pending',
            default => 'badge-completed',
        };
    }

    protected function casts(): array
    {
        return [
            'difference_percent' => 'decimal:2',
            'selector_found' => 'boolean',
            'captured_at' => 'immutable_datetime',
        ];
    }
}
