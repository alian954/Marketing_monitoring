<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AppLocale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in users get the language they chose (Traditional Chinese until they choose);
 * guests get their browser's preferred language.
 * Public pages that belong to a client (shared reports, status pages) override this with their own setting.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = $user instanceof User
            ? AppLocale::normalize($user->locale)
            : AppLocale::fromRequest($request);

        app()->setLocale($locale);

        return $next($request);
    }
}
