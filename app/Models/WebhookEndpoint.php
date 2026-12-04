<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An HTTPS address outside the platform that receives signed JSON events, such as a new task or an opened
 * incident, so CRMs, chat tools or automation services can react to them.
 */
#[Fillable(['workspace_owner_user_id', 'name', 'url', 'secret', 'events', 'active', 'consecutive_failures', 'last_delivered_at', 'last_response_status', 'last_error'])]
#[Hidden(['secret'])]
class WebhookEndpoint extends Model
{
    public const DISABLE_AFTER_FAILURES = 50;

    /** @var array<string, string> */
    public const EVENTS = [
        'task.created' => '新增工作任務',
        'task.status_changed' => '工作任務狀態變更',
        'approval.decided' => '客戶核准或要求修改',
        'incident.opened' => '網站監測事件發生',
        'incident.resolved' => '網站監測事件恢復',
        'marketing_alert.triggered' => '行銷警示觸發',
        'ad_change.detected' => '偵測到廣告異動',
        'visual_change.detected' => '頁面畫面或表單異常',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function subscribesTo(string $event): bool
    {
        return $this->active && in_array($event, $this->events, true);
    }

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'active' => 'boolean',
            'consecutive_failures' => 'integer',
            'last_delivered_at' => 'immutable_datetime',
            'last_response_status' => 'integer',
        ];
    }
}
