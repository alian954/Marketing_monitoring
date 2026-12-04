<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Support\Collection;

/**
 * Lists the people a client's tasks can be assigned to: the workspace owner and every
 * active editor member whose client scope covers that client.
 */
class ClientTaskAssignees
{
    /**
     * @return Collection<int, User>
     */
    public function forClient(Client $client, User $actor): Collection
    {
        $ownerId = $actor->workspaceOwnerId();

        $memberIds = WorkspaceMembership::query()
            ->where('owner_user_id', $ownerId)
            ->where('role', WorkspaceMembership::ROLE_EDITOR)
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->where(static function ($query) use ($client): void {
                $query->where('client_scope', '!=', WorkspaceMembership::CLIENT_SCOPE_SELECTED)
                    ->orWhereNull('client_scope')
                    ->orWhereHas('clients', static fn ($clients) => $clients->whereKey($client->getKey()));
            })
            ->pluck('member_user_id');

        return User::query()
            ->whereIn('id', $memberIds->push($ownerId)->unique()->values())
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    /**
     * Everyone in the actor's workspace who can be assigned work, for filtering the task board.
     *
     * @return Collection<int, User>
     */
    public function forWorkspace(User $actor): Collection
    {
        $ownerId = $actor->workspaceOwnerId();

        $memberIds = WorkspaceMembership::query()
            ->where('owner_user_id', $ownerId)
            ->where('role', WorkspaceMembership::ROLE_EDITOR)
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->pluck('member_user_id');

        return User::query()
            ->whereIn('id', $memberIds->push($ownerId)->unique()->values())
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}
