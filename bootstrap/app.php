<?php

use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Pipeline;
use Inertia\Inertia;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai hanya proxy/load balancer yang diketahui.
        // Nilai '*' memungkinkan attacker memalsukan header X-Forwarded-For
        // untuk bypass rate limiting. Gunakan IP spesifik di production.
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES', '127.0.0.1'),
            headers: Request::HEADER_X_FORWARDED_FOR |
                     Request::HEADER_X_FORWARDED_HOST |
                     Request::HEADER_X_FORWARDED_PORT |
                     Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'idempotent' => EnsureIdempotency::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->append(SecurityHeadersMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (HttpExceptionInterface $e, Request $request): ?Response {
            $status = $e->getStatusCode();
            if (! in_array($status, [403, 404], true)) {
                return null;
            }

            if ($request->is('api/*')) {
                return $status === 404 ? response()->json(['message' => 'Resource tidak ditemukan.'], 404) : null;
            }

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return null;
            }

            $render = static function (Request $request) use ($status, $e): Response {
                $user = $request->user();
                if ($user !== null && HandleInertiaRequests::supportsHistoryEncryption($request)) {
                    Inertia::encryptHistory();
                }

                return Inertia::render($status === 404 ? 'Errors/NotFound' : 'Errors/Forbidden', [
                    'status' => $status,
                    'requestedPath' => '/'.ltrim($request->path(), '/'),
                    'isAuthenticated' => $user !== null,
                    'userRoleLabel' => $user?->role?->label(),
                    'dashboardUrl' => route('dashboard'),
                    'loginUrl' => route('login'),
                    'homeUrl' => route('welcome'),
                    'logoUrl' => asset('images/logo.webp'),
                    'message' => $status === 404
                        ? 'Maaf, halaman yang Anda cari tidak tersedia, sudah dipindahkan, atau alamat URL yang dimasukkan kurang tepat.'
                        : ($e->getMessage() ?: 'Maaf, peran akun Anda tidak memiliki izin untuk membuka halaman atau tindakan ini.'),
                ])->rootView('inertia')->toResponse($request)->setStatusCode($status)->setVary('X-Inertia');
            };

            // URL tanpa rute tidak melewati middleware web yang memuat sesi pengguna.
            if (! $request->hasSession() && $request->hasCookie(config('session.cookie'))) {
                return Pipeline::send($request)->through([EncryptCookies::class, StartSession::class])->then($render);
            }

            return $render($request);
        });
    })->create();
