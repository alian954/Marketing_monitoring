<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\WorkspaceMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the permission groups an owner granted to an editor member (config/workspace_permissions.php).
 * Owners, read-only members and editors without customized permissions are not affected here.
 */
class EnforceWorkspaceMemberPermissions
{
    /** @var list<string> */
    private const ALWAYS_ALLOWED_ROUTES = ['social-engagement-targets.report.utm-link-preview'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $membership = $user instanceof User ? $user->workspaceMembership : null;

        if (! $membership instanceof WorkspaceMembership
            || $membership->role !== WorkspaceMembership::ROLE_EDITOR
            || $membership->permissions === null
            || $request->routeIs(...self::ALWAYS_ALLOWED_ROUTES)) {
            return $next($request);
        }

        foreach (config('workspace_permissions') as $permission => $definition) {
            if ($membership->hasPermission($permission) || ! $request->routeIs(...$definition['routes'])) {
                continue;
            }

            if (! $request->isMethodSafe() || $definition['restricts_viewing']) {
                abort(403, '你的角色沒有「'.$definition['label'].'」權限，請聯絡組織擁有者。');
            }
        }

        return $next($request);
    }
}
