<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request through only for authenticated customers.
 *
 * - Guests are redirected to the login page (the intended URL is remembered).
 * - Authenticated admins receive HTTP 403: they have their own area.
 */
class CustomerMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort_if($request->expectsJson(), 401);

            return redirect()->guest(route('login'));
        }

        if (! $user->hasRole(UserRole::Customer)) {
            abort(403, 'This area is restricted to customers.');
        }

        return $next($request);
    }
}
