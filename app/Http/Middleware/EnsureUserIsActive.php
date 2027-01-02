<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public const LOCKED_MESSAGE = 'Your account is locked. Please contact Super Admin.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->is_active) {
            return $next($request);
        }

        // Allow Super Admin to exit impersonation cleanly if the target account becomes locked.
        if (! ($request->is('api/*') || $request->expectsJson()) && $request->routeIs('auth.switch-back') && session()->has('impersonator_super_admin_id')) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            $token = $user->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return response()->json([
                'success' => false,
                'account_locked' => true,
                'message' => self::LOCKED_MESSAGE,
            ], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->withErrors(['email' => self::LOCKED_MESSAGE]);
    }
}
