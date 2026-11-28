<?php

namespace App\Models;

use Database\Factories\StatusPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

#[Fillable(['setting_key', 'title', 'public_token', 'public_token_hash', 'is_published', 'locale'])]
class StatusPage extends Model
{
    /** @use HasFactory<StatusPageFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::addGlobalScope(new AuthenticatedWorkspaceScope);

        static::creating(static function (StatusPage $statusPage): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $statusPage->forceFill(['user_id' => $user->workspaceOwnerId()]);
            } elseif (is_numeric($statusPage->user_id)) {
                $user = User::query()->find((int) $statusPage->user_id);
            }

            if ($user instanceof User && $statusPage->workspace_id === null) {
                $workspaceId = $user->currentWorkspace()?->getKey();

                if ($workspaceId !== null) {
                    $statusPage->forceFill(['workspace_id' => $workspaceId]);
                }
            }
        });
    }

    protected $hidden = ['user_id', 'workspace_id', 'public_token', 'public_token_hash'];

    protected function casts(): array
    {
        return [
            'public_token' => 'encrypted',
            'is_published' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(StatusPageSubscription::class);
    }
}
