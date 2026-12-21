<?php

namespace TakahiroNago\AppFoundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a suspended user out on their next request. Guests pass through.
 * Expects an `is_active` attribute on the user and a route named `login`.
 * The message is a translation key, so an application can translate it in its lang/{locale}.json.
 */
class EnsureActiveUser
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => __('このアカウントは現在ご利用いただけません。'),
            ]);
        }

        return $next($request);
    }
}
