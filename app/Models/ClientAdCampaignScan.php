<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The outcome of the latest ad-account campaign scan for one client and platform.
 */
#[Fillable(['source', 'last_succeeded_at', 'last_error'])]
class ClientAdCampaignScan extends Model
{
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected function casts(): array
    {
        return ['last_succeeded_at' => 'immutable_datetime'];
    }
}
