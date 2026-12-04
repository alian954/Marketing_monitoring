<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * How many API requests one token made on one Taipei calendar day, and how many were refused for exceeding
 * the workspace's daily quota.
 */
#[Fillable(['api_token_id', 'workspace_owner_user_id', 'used_on', 'request_count', 'rejected_count'])]
class ApiTokenDailyUsage extends Model
{
    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'api_token_id');
    }

    public static function record(ApiToken $token, string $date, bool $rejected): void
    {
        $column = $rejected ? 'rejected_count' : 'request_count';

        DB::table('api_token_daily_usages')->insertOrIgnore([
            'api_token_id' => $token->getKey(),
            'workspace_owner_user_id' => $token->workspace_owner_user_id,
            'used_on' => $date,
            'request_count' => 0,
            'rejected_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        self::query()
            ->where('api_token_id', $token->getKey())
            ->whereDate('used_on', $date)
            ->update([$column => DB::raw($column.' + 1'), 'updated_at' => now()]);
    }

    public static function workspaceRequestsOn(int $workspaceOwnerUserId, string $date): int
    {
        return (int) self::query()
            ->where('workspace_owner_user_id', $workspaceOwnerUserId)
            ->whereDate('used_on', $date)
            ->sum('request_count');
    }

    protected function casts(): array
    {
        return [
            'used_on' => 'immutable_date',
            'request_count' => 'integer',
            'rejected_count' => 'integer',
        ];
    }
}
