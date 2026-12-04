<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A person at the client who signs in to the client portal with a one-time emailed link to review reports,
 * approve creative and confirm completed work. Contacts have no password.
 */
#[Fillable(['name', 'email', 'invited_by_user_id', 'login_token_hash', 'login_token_expires_at', 'last_login_at', 'revoked_at'])]
class ClientPortalContact extends Model implements AuthenticatableContract
{
    public const LOGIN_TOKEN_MINUTES = 30;

    protected $hidden = ['login_token_hash'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    /**
     * @param  Builder<ClientPortalContact>  $query
     * @return Builder<ClientPortalContact>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /**
     * Creates a new single-use sign-in token, replacing any earlier one, and returns it in plain text.
     */
    public function issueLoginToken(): string
    {
        $token = Str::random(64);

        $this->forceFill([
            'login_token_hash' => hash('sha256', $token),
            'login_token_expires_at' => now()->addMinutes(self::LOGIN_TOKEN_MINUTES),
        ])->save();

        return $token;
    }

    /**
     * The active contact whose unexpired sign-in token matches, or null.
     */
    public static function findByLoginToken(string $token): ?self
    {
        return self::query()
            ->active()
            ->where('login_token_hash', hash('sha256', $token))
            ->where('login_token_expires_at', '>', now())
            ->first();
    }

    public function getAuthIdentifierName(): string
    {
        return $this->getKeyName();
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }

    protected function casts(): array
    {
        return [
            'login_token_expires_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
