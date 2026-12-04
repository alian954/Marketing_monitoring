<?php

namespace App\Models;

use Database\Factories\WorkspaceMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['owner_user_id', 'member_user_id', 'role', 'client_scope', 'permissions', 'accepted_at', 'revoked_at'])]
class WorkspaceMembership extends Model
{
    public const ROLE_READ_ONLY = 'read_only';

    public const ROLE_EDITOR = 'editor';

    public const CLIENT_SCOPE_ALL = 'all';

    public const CLIENT_SCOPE_SELECTED = 'selected';

    /** @use HasFactory<WorkspaceMembershipFactory> */
    use HasFactory;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function memberUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_user_id');
    }

    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'workspace_membership_clients')->withTimestamps();
    }

    public function roleLabel(): string
    {
        return $this->role === self::ROLE_EDITOR ? '可編輯' : '唯讀';
    }

    /**
     * Whether this member may use a permission group. Owners grant every group until they customize them,
     * and read-only members never write regardless of their groups.
     */
    public function hasPermission(string $permission): bool
    {
        return $this->permissions === null || in_array($permission, $this->permissions, true);
    }

    public function permissionSummary(): string
    {
        if ($this->role !== self::ROLE_EDITOR) {
            return '僅檢視';
        }

        if ($this->permissions === null) {
            return '全部功能';
        }

        $labels = collect(config('workspace_permissions'))
            ->filter(fn (array $definition, string $permission): bool => in_array($permission, $this->permissions, true))
            ->pluck('label');

        return $labels->isEmpty() ? '無編輯權限' : $labels->implode('、');
    }

    public function clientScopeLabel(): string
    {
        return $this->client_scope === self::CLIENT_SCOPE_SELECTED ? '指定客戶' : '全部客戶';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'permissions' => 'array',
        ];
    }
}
