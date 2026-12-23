<?php

namespace App\Support\Auth;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware: `permission:crm.lead.read` (any listed key passes:
 * `permission:a,b`). Checks the user's permissions across all of their role
 * assignments; school-level row filtering happens in the queries.
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        foreach ($keys as $key) {
            if ($user->hasPermission($key)) {
                return $next($request);
            }
        }

        abort(403, __('messages.forbidden'));
    }
}
