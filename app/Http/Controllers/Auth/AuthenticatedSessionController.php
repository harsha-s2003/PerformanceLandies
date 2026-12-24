<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $this->forgetIntendedUrlOutsideRoleArea($request);

        return redirect()->intended($request->user()->dashboardUrl());
    }

    /**
     * A guest who tried to open another role's area (e.g. a customer who
     * followed a link to /admin/...) would otherwise be sent there after
     * login and hit a 403. Drop such an intended URL so they land on
     * their own dashboard instead.
     */
    protected function forgetIntendedUrlOutsideRoleArea(Request $request): void
    {
        $intended = $request->session()->get('url.intended');

        if (! $intended) {
            return;
        }

        $path = trim((string) parse_url($intended, PHP_URL_PATH), '/');
        $ownPrefix = $request->user()->role->pathPrefix();

        foreach (UserRole::cases() as $role) {
            $prefix = $role->pathPrefix();

            if ($prefix !== $ownPrefix && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                $request->session()->forget('url.intended');

                return;
            }
        }
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
