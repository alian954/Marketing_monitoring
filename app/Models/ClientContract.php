<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ClientContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The service agreement with a client: its term, fees, included monthly hours and reports, and when to be
 * reminded about renewal.
 */
#[Fillable(['title', 'starts_on', 'ends_on', 'auto_renews', 'currency_code', 'monthly_fee', 'ad_management_fee_percent', 'monthly_service_hours', 'monthly_report_count', 'service_scope', 'notes', 'renewal_notice_days', 'renewal_reminded_at', 'created_by_user_id'])]
class ClientContract extends Model
{
    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRING = 'expiring';

    public const STATUS_ENDED = 'ended';

    /** @var array<string, string> */
    public const STATUSES = [
        self::STATUS_UPCOMING => '尚未開始',
        self::STATUS_ACTIVE => '執行中',
        self::STATUS_EXPIRING => '即將到期',
        self::STATUS_ENDED => '已結束',
    ];

    /** @use HasFactory<ClientContractFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * Binds only contracts of clients the signed-in member can see.
     */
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

    public function status(CarbonImmutable $today): string
    {
        return match (true) {
            $this->starts_on->greaterThan($today) => self::STATUS_UPCOMING,
            $this->ends_on !== null && $this->ends_on->lessThan($today) => self::STATUS_ENDED,
            $this->ends_on !== null && ! $this->auto_renews && $this->ends_on->subDays($this->renewal_notice_days)->lessThanOrEqualTo($today) => self::STATUS_EXPIRING,
            default => self::STATUS_ACTIVE,
        };
    }

    public function statusBadgeClass(CarbonImmutable $today): string
    {
        return match ($this->status($today)) {
            self::STATUS_EXPIRING => 'badge-warning',
            self::STATUS_ENDED => 'badge-cancelled',
            self::STATUS_UPCOMING => 'badge-pending',
            default => 'badge-completed',
        };
    }

    public function daysUntilEnd(CarbonImmutable $today): ?int
    {
        return $this->ends_on === null ? null : (int) $today->diffInDays($this->ends_on, false);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'auto_renews' => 'boolean',
            'monthly_fee' => 'decimal:2',
            'ad_management_fee_percent' => 'decimal:2',
            'monthly_service_hours' => 'decimal:1',
            'monthly_report_count' => 'integer',
            'renewal_notice_days' => 'integer',
            'renewal_reminded_at' => 'immutable_datetime',
        ];
    }
}
