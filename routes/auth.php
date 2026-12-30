<?php

use App\Http\Controllers\Auth\AccountRequestController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\TwoFactorSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Registrasi publik dialihkan: Sesuai UC-21 & PRD, akun hanya dapat didaftarkan oleh Admin internal.
    Route::get('register', [AuthenticatedSessionController::class, 'redirectDisabledRegister'])
        ->name('register');

    Route::post('register', [AuthenticatedSessionController::class, 'redirectDisabledRegister']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.store');

    // Formulir pengajuan akun staf operasional oleh calon pengguna internal
    Route::get('account-request', [AccountRequestController::class, 'create'])
        ->name('account-request.create');

    Route::post('account-request', [AccountRequestController::class, 'store'])
        ->middleware('throttle:account-request')
        ->name('account-request.store');

    // Autentikasi Google via Laravel Socialite (SSO & Quick Login / Reset Bypass)
    Route::get('auth/google', [SocialiteController::class, 'redirectToGoogle'])
        ->name('auth.google');

    Route::get('auth/google/callback', [SocialiteController::class, 'handleGoogleCallback'])
        ->name('auth.google.callback');

    // Tantangan Verifikasi Dua Faktor (2FA TOTP untuk Admin & Owner)
    Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');

    Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:two-factor')
        ->name('two-factor.verify');

    Route::post('two-factor-challenge/cancel', [TwoFactorChallengeController::class, 'cancel'])
        ->name('two-factor.cancel');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:step-up');

    Route::put('password', [PasswordController::class, 'update'])
        ->middleware('throttle:step-up')
        ->name('password.update');

    // Pengaturan Autentikasi Dua Faktor (khusus Admin & Owner)
    Route::post('profile/two-factor/enable', [TwoFactorSettingsController::class, 'enable'])
        ->name('profile.two-factor.enable');
    Route::post('profile/two-factor/confirm', [TwoFactorSettingsController::class, 'confirm'])
        ->middleware('throttle:step-up')
        ->name('profile.two-factor.confirm');
    Route::post('profile/two-factor/recovery-codes', [TwoFactorSettingsController::class, 'regenerateRecoveryCodes'])
        ->middleware('throttle:step-up')
        ->name('profile.two-factor.recovery-codes');
    Route::delete('profile/two-factor', [TwoFactorSettingsController::class, 'destroy'])
        ->middleware('throttle:step-up')
        ->name('profile.two-factor.destroy');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
