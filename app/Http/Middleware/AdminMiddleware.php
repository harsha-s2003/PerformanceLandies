<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request through only for authenticated admins.
 *
 * - Guests are redirected to the login page (the intended URL is remembered).
 * - Authenticated non-admins receive HTTP 403.
 */
class AdminMiddleware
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

        if (! $user->hasRole(UserRole::Admin)) {
            abort(403, 'This area is restricted to administrators.');
        }

        return $next($request);
    }
}
