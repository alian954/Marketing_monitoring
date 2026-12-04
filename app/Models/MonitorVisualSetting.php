<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether a monitored page gets a daily screenshot, how much may change before it alerts, an optional
 * element (such as a lead form) that must stay visible, and the approved baseline screenshot.
 */
#[Fillable(['enabled', 'threshold_percent', 'required_selector', 'baseline_snapshot_id'])]
class MonitorVisualSetting extends Model
{
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function baseline(): BelongsTo
    {
        return $this->belongsTo(MonitorVisualSnapshot::class, 'baseline_snapshot_id');
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'threshold_percent' => 'decimal:2',
        ];
    }
}
