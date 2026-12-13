<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Standar validasi password aplikasi: Minimal 10 karakter, huruf besar & kecil, dan angka
        Password::defaults(function () {
            return Password::min(10)
                ->mixedCase()
                ->numbers();
        });

        // Batasi seluruh parameter ID model pada rute hanya boleh berupa angka agar ID non-numerik mengembalikan 404 (bukan 500)
        Route::patterns([
            'id' => '[0-9]+',
            'user' => '[0-9]+',
            'passwordReset' => '[0-9]+',
            'accountRequest' => '[0-9]+',
            'ingredient' => '[0-9]+',
            'supplier' => '[0-9]+',
            'customer' => '[0-9]+',
            'product' => '[0-9]+',
            'productionPlan' => '[0-9]+',
            'cateringOrder' => '[0-9]+',
            'purchaseOrder' => '[0-9]+',
            'materialReceipt' => '[0-9]+',
            'materialRequest' => '[0-9]+',
        ]);

        // Rate Limiter khusus alur autentikasi login (5 percobaan per menit per email ternormalisasi + IP, dan batas per IP)
        RateLimiter::for('login', function (Request $request) {
            $email = Str::transliterate(Str::lower(trim((string) $request->input('email'))));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(25)->by($request->ip()),
            ];
        });

        // Rate Limiter pengajuan lupa kata sandi (5 per menit per email ternormalisasi + IP, dan 10 per menit per IP)
        RateLimiter::for('password-reset', function (Request $request) {
            $email = Str::transliterate(Str::lower(trim((string) $request->input('email'))));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(10)->by($request->ip()),
            ];
        });

        // Rate Limiter pengajuan akun staf operasional dari halaman publik (10 per menit per IP)
        RateLimiter::for('account-request', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // Rate Limiter verifikasi tantangan 2FA (5 per menit per akun + IP, dan 15 per menit per IP)
        RateLimiter::for('two-factor', function (Request $request) {
            $pendingUserId = (string) $request->session()->get('two_factor.login.id', 'guest');

            return [
                Limit::perMinute(5)->by($pendingUserId.'|'.$request->ip()),
                Limit::perMinute(15)->by($request->ip()),
            ];
        });

        // Rate Limiter untuk REST API (60 request per menit per user / IP)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Rate Limiter untuk Demo Role Switcher (30 request per menit per user + IP)
        RateLimiter::for('demo-switch', function (Request $request) {
            $key = ($request->user()?->id ?: 'guest').'|'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        // Paksa skema HTTPS pada deployment cloud / reverse proxy Nginx agar Google OAuth callback selalu HTTPS
        if ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
