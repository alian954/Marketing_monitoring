<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question about one client's marketing data, or an analysis across all clients, answered by AI from
 * the platform's own numbers.
 */
#[Fillable(['workspace_owner_user_id', 'client_id', 'requested_by_user_id', 'kind', 'question', 'input_payload', 'status', 'content', 'error_message', 'model', 'input_tokens', 'output_tokens', 'from_on', 'to_on', 'completed_at'])]
#[Hidden(['input_payload'])]
class MarketingAiRequest extends Model
{
    public const KIND_QUESTION = 'question';

    public const KIND_PORTFOLIO = 'portfolio';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const PENDING_MINUTES = 15;

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * @param  Builder<MarketingAiRequest>  $query
     * @return Builder<MarketingAiRequest>
     */
    public function scopeForWorkspace(Builder $query, int $workspaceOwnerUserId): Builder
    {
        return $query->where('workspace_owner_user_id', $workspaceOwnerUserId);
    }

    public static function monthlyCount(int $workspaceOwnerUserId): int
    {
        return self::query()
            ->forWorkspace($workspaceOwnerUserId)
            ->where('created_at', '>=', now('Asia/Taipei')->startOfMonth()->utc())
            ->where('status', '!=', self::STATUS_FAILED)
            ->count();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING && $this->created_at?->greaterThan(now()->subMinutes(self::PENDING_MINUTES));
    }

    protected function casts(): array
    {
        return [
            'input_payload' => 'encrypted:array',
            'content' => 'array',
            'from_on' => 'immutable_date',
            'to_on' => 'immutable_date',
            'completed_at' => 'immutable_datetime',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }
}
