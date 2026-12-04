<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A successful or failed sign-in attempt, kept so users can spot sign-ins they do not recognize.
 * Failed attempts for unknown emails keep only a hash of the email.
 */
#[Fillable(['user_id', 'email_hash', 'guard', 'succeeded', 'ip_address', 'user_agent'])]
class LoginEvent extends Model
{
    public const UPDATED_AT = null;

    public const RETENTION_DAYS = 180;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A short readable description of the browser and operating system.
     */
    public function deviceLabel(): string
    {
        $agent = (string) $this->user_agent;
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => '其他瀏覽器',
        };
        $system = match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Linux') => 'Linux',
            default => '未知系統',
        };

        return $browser.'・'.$system;
    }

    protected function casts(): array
    {
        return ['succeeded' => 'boolean'];
    }
}
