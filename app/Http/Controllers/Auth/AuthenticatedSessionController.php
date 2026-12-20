<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        $googleAlert = $request->session()->get('google_unauthorized');
        $googleError = null;

        $noticeToken = trim((string) $request->query('google_notice', ''));
        if ($noticeToken !== '') {
            $cachedNotice = Cache::pull("google_auth_notice:{$noticeToken}");
            if (is_array($cachedNotice)) {
                if (($cachedNotice['type'] ?? null) === 'unregistered' && ! $googleAlert) {
                    $googleAlert = $cachedNotice;
                } elseif (($cachedNotice['type'] ?? null) === 'error') {
                    $googleError = (string) ($cachedNotice['message'] ?? '');
                }
            }
        }

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => is_string($request->session()->get('status'))
                ? $request->session()->get('status')
                : null,
            'googleAlert' => is_array($googleAlert) ? [
                'email' => isset($googleAlert['email']) ? (string) $googleAlert['email'] : null,
                'name' => isset($googleAlert['name']) ? (string) $googleAlert['name'] : null,
                'message' => (string) ($googleAlert['message'] ?? ''),
                'has_pending_request' => (bool) ($googleAlert['has_pending_request'] ?? false),
            ] : null,
            'googleError' => $googleError !== '' ? $googleError : null,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        /** @var User $user */
        $user = $request->user();

        $intended = (string) $request->session()->pull('url.intended', '');
        $safeIntended = $user->canAccessIntendedPath($intended) ? $intended : '';

        if ($user->hasTwoFactorEnabled()) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put([
                'two_factor.login.id' => $user->id,
                'two_factor.login.expires_at' => now()->addMinutes(5)->timestamp,
                'two_factor.login.intended' => $safeIntended,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();

        return redirect()->to($safeIntended !== '' ? $safeIntended : route($user->getDashboardRoute(), absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): SymfonyResponse
    {
        Auth::guard('web')->logout();

        $request->session()->forget('url.intended');
        $request->session()->invalidate();

        $request->session()->regenerateToken();
        Inertia::clearHistory();

        if ($request->header('X-Inertia')) {
            return Inertia::location(route('login'));
        }

        return redirect()->route('welcome');
    }

    /**
     * Alihkan akses registrasi publik ke halaman login sesuai kebijakan akun internal (UC-21).
     */
    public function redirectDisabledRegister(): RedirectResponse
    {
        return redirect()->route('login');
    }
}
