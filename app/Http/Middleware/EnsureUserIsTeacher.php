<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route to staff accounts.
 *
 * Teachers and admins are permitted to see the review dashboard, a student's
 * transcript, or their analysis, because those surfaces expose another minor's
 * private wellbeing data.
 */
class EnsureUserIsTeacher
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->canReviewChats()) {
            abort(403, 'Only teachers and admins can review student chats.');
        }

        return $next($request);
    }
}
