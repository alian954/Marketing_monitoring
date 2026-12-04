<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One submitted version of an approval request: what changed and where the client can review it.
 */
#[Fillable(['version', 'description', 'asset_url', 'created_by_user_id'])]
class ClientApprovalVersion extends Model
{
    public const UPDATED_AT = null;

    public function approval(): BelongsTo
    {
        return $this->belongsTo(ClientApproval::class, 'client_approval_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
