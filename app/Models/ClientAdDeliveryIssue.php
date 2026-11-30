<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An ad account, campaign or ad that the platform is currently not delivering normally.
 */
#[Fillable(['social_engagement_target_id', 'source', 'issue_key', 'status', 'message', 'first_detected_at', 'last_detected_at', 'resolved_at'])]
class ClientAdDeliveryIssue extends Model
{
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(SocialEngagementTarget::class, 'social_engagement_target_id');
    }

    /**
     * @param  Builder<ClientAdDeliveryIssue>  $query
     * @return Builder<ClientAdDeliveryIssue>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    protected function casts(): array
    {
        return [
            'first_detected_at' => 'immutable_datetime',
            'last_detected_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
