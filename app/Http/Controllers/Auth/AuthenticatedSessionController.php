<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\DemoRoleSwitcherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): View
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

        return view('auth.login', [
            'googleAlert' => $googleAlert,
            'googleError' => $googleError,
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
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->forget(['url.intended', DemoRoleSwitcherService::SESSION_KEY]);
        $request->session()->invalidate();

        $request->session()->regenerateToken();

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
