<?php

namespace App\Services;

use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps a history of sign-in attempts. Recording never blocks a sign-in.
 */
class LoginEventRecorder
{
    public function recordSuccess(User $user, string $guard, Request $request): void
    {
        $this->record($user, null, $guard, true, $request);
    }

    public function recordFailure(?User $user, string $email, string $guard, Request $request): void
    {
        $this->record($user, $user === null ? hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key')) : null, $guard, false, $request);
    }

    private function record(?User $user, ?string $emailHash, string $guard, bool $succeeded, Request $request): void
    {
        try {
            LoginEvent::query()->create([
                'user_id' => $user?->getKey(),
                'email_hash' => $emailHash,
                'guard' => mb_substr($guard, 0, 20),
                'succeeded' => $succeeded,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Login event could not be recorded.', ['exception' => $exception::class]);
        }
    }
}
