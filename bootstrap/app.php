<?php

use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutBlockedUser;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Хостовый nginx терминирует HTTPS и проксирует на контейнер по HTTP.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            SetLocale::class,
            HandleInertiaRequests::class,
            LogoutBlockedUser::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Язык ответов приложению — раньше проверки токена и лимитов, чтобы их сообщения тоже переводились.
        $middleware->api(prepend: [SetApiLocale::class]);

        $middleware->alias([
            'permission' => EnsurePermission::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Для действий из интерфейса (Inertia) «нет прав» показываем всплывающим сообщением, а не страницей ошибки.
        $exceptions->render(function (Throwable $e, Request $request) {
            $forbidden = $e instanceof AuthorizationException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);

            if ($forbidden && $request->header('X-Inertia') && ! $request->isMethod('GET')) {
                return back()->with('error', $e->getMessage() ?: __('crm.errors.forbidden'));
            }

            return null;
        });

        // Страницы и переходы Inertia (не JSON и не API): ошибки показываем оформленной страницей,
        // а не голым «404 Not Found». Устаревшая сессия и лимит запросов — сообщением на той же странице.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            $status = $response->getStatusCode();

            if (in_array($status, [419, 429], true) && $request->header('X-Inertia')) {
                return back()->with('error', __($status === 419 ? 'crm.errors.expired' : 'crm.errors.too_many'));
            }

            if (! in_array($status, [403, 404, 500, 503], true)) {
                return $response;
            }

            // Для разработчика 500 и 503 остаются страницей с трассировкой.
            if ($status >= 500 && config('app.debug')) {
                return $response;
            }

            return Inertia::render('Error', [
                'status' => $status,
                // Гость пришёл по QR-коду или ссылке на заказ: ему подсказываем, что делать, а не «на главную».
                'guest' => $request->is('t/*', 'o/*', 'r/*', 'book', 'delivery'),
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
