<?php

namespace App\Http\Middleware;

use App\Support\AdminMenuAccess;
use Closure;
use Illuminate\Http\Request;

class EnsureAdminMenuAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! $user->canAccessAdmin()) {
            abort(403, 'Unauthorized');
        }

        $routeName = $request->route()?->getName();
        $requiredModules = AdminMenuAccess::requiredModulesForRoute($routeName);

        if ($requiredModules === null) {
            return $next($request);
        }

        // Preserve SEO-only safety restrictions on create/delete catalog & inquiry actions
        if ($user->isSeo() && AdminMenuAccess::isRestrictedForSeoRole($routeName)) {
            abort(403, 'You do not have permission to perform this action.');
        }

        // If landing on /admin (dashboard) without dashboard permission, redirect to first accessible page
        if ($routeName === 'admin.dashboard' && ! $user->canAccessAdminModule('dashboard')) {
            $fallback = AdminMenuAccess::defaultHomeRoute($user);
            if ($fallback !== 'admin.dashboard' && $fallback !== 'market.home') {
                return redirect()->route($fallback);
            }

            abort(403, 'You do not have permission to access this page.');
        }

        if (! $user->canAccessAnyAdminModule($requiredModules)) {
            abort(403, 'You do not have permission to access this page.');
        }

        return $next($request);
    }
}
