<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Язык ответов приложению клиента — из заголовка Accept-Language: tk или ru, по умолчанию язык системы. */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $default = (string) config('app.locale');
        $supported = array_values(array_unique([$default, ...config('app.supported_locales', ['tk', 'ru'])]));

        app()->setLocale($request->getPreferredLanguage($supported) ?? $default);

        return $next($request);
    }
}
