<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The last observed status and budget of an ad account or linked campaign, compared on every delivery check
 * to detect changes made on the ad platform.
 */
#[Fillable(['source', 'subject_key', 'subject_name', 'status', 'budget_amount', 'budget_type', 'observed_at'])]
class ClientAdCampaignState extends Model
{
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected function casts(): array
    {
        return [
            'budget_amount' => 'decimal:4',
            'observed_at' => 'immutable_datetime',
        ];
    }
}
