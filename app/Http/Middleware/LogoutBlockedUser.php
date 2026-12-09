<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Заблокированный сотрудник выходит из системы при следующем же запросе.
 * Сеанс длится 12 часов и продлевается с каждым действием — без этого уволенный
 * сотрудник продолжал бы работать на уже открытом телефоне.
 */
class LogoutBlockedUser
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user === null || $user->is_active) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(401);
        }

        return redirect()->route('login')->withErrors(['login' => __('crm.auth.blocked')]);
    }
}
