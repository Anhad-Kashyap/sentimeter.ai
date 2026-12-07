<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route to admin accounts.
 *
 * Only admins may delete users and their content. Teachers keep read and
 * acknowledge access through the `teacher` middleware.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Only admins can do that.');
        }

        return $next($request);
    }
}
