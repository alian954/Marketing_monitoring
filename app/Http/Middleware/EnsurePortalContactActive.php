<?php

namespace App\Http\Middleware;

use App\Models\Client;
use App\Models\ClientPortalContact;
use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a client contact out of the portal once their access was revoked, their client was deleted or the
 * agency's organization is no longer active.
 */
class EnsurePortalContactActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $contact = Auth::guard('portal')->user();
        $client = $contact instanceof ClientPortalContact
            ? Client::withoutGlobalScopes()->find($contact->client_id)
            : null;

        if (! $contact instanceof ClientPortalContact
            || ! $contact->isActive()
            || ! $client instanceof Client
            || ! Organization::isAccessibleForOwner($client->user_id === null ? null : (int) $client->user_id)) {
            Auth::guard('portal')->logout();
            $request->session()->regenerateToken();

            return redirect()->route('portal.login')->with('status', '客戶專區權限已失效，請聯絡負責的代理商。');
        }

        $request->attributes->set('portalClient', $client);

        return $next($request);
    }
}
