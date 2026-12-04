<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One PageSpeed Insights measurement of a monitored page: the lab Lighthouse result and, when Google has
 * enough real-user data, the Chrome UX Report field values.
 */
#[Fillable(['strategy', 'performance_score', 'lcp_ms', 'cls', 'tbt_ms', 'fcp_ms', 'field_lcp_ms', 'field_cls', 'field_inp_ms', 'field_category', 'error', 'measured_at'])]
class MonitorWebVital extends Model
{
    public const RATING_GOOD = 'good';

    public const RATING_NEEDS_IMPROVEMENT = 'needs_improvement';

    public const RATING_POOR = 'poor';

    /** @var array<string, string> */
    public const RATING_LABELS = [
        self::RATING_GOOD => '良好',
        self::RATING_NEEDS_IMPROVEMENT => '待改善',
        self::RATING_POOR => '不佳',
    ];

    /**
     * Google's Core Web Vitals thresholds: [good at most, poor above].
     *
     * @var array<string, array{float, float}>
     */
    public const THRESHOLDS = [
        'lcp' => [2500, 4000],
        'cls' => [0.1, 0.25],
        'inp' => [200, 500],
    ];

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public static function rating(string $metric, int|float|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        [$good, $poor] = self::THRESHOLDS[$metric];
        $value = (float) $value;

        return match (true) {
            $value <= $good => self::RATING_GOOD,
            $value <= $poor => self::RATING_NEEDS_IMPROVEMENT,
            default => self::RATING_POOR,
        };
    }

    public static function ratingBadgeClass(?string $rating): string
    {
        return match ($rating) {
            self::RATING_GOOD => 'badge-completed',
            self::RATING_NEEDS_IMPROVEMENT => 'badge-warning',
            self::RATING_POOR => 'badge-critical',
            default => 'badge-stale',
        };
    }

    /**
     * The value used for each Core Web Vital: real-user data when available, otherwise the lab value.
     *
     * @return array{lcp: int|null, cls: float|null, inp: int|null, source: string}
     */
    public function coreValues(): array
    {
        $hasField = $this->field_lcp_ms !== null || $this->field_inp_ms !== null;

        return [
            'lcp' => $this->field_lcp_ms ?? $this->lcp_ms,
            'cls' => $this->field_cls !== null ? (float) $this->field_cls : ($this->cls === null ? null : (float) $this->cls),
            'inp' => $this->field_inp_ms,
            'source' => $hasField ? '真實使用者' : '實驗室模擬',
        ];
    }

    protected function casts(): array
    {
        return [
            'performance_score' => 'integer',
            'lcp_ms' => 'integer',
            'cls' => 'decimal:3',
            'tbt_ms' => 'integer',
            'fcp_ms' => 'integer',
            'field_lcp_ms' => 'integer',
            'field_cls' => 'decimal:3',
            'field_inp_ms' => 'integer',
            'measured_at' => 'immutable_datetime',
        ];
    }
}
