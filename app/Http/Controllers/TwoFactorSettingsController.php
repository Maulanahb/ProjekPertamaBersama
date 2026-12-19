<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TotpService;
use App\Services\UserSessionRevocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TwoFactorSettingsController extends Controller
{
    public function __construct(public TotpService $totp) {}

    /**
     * Mulai proses aktivasi 2FA (buat secret terenkripsi sementara sampai dikonfirmasi).
     */
    public function enable(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canUseTwoFactor(), 403, 'Autentikasi dua faktor hanya tersedia untuk akun Admin dan Owner.');

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit')->with('two_factor_status', 'Autentikasi dua faktor sudah aktif pada akun Anda.');
        }

        $user->forceFill([
            'two_factor_secret' => $this->totp->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('profile.edit')
            ->with('two_factor_status', 'Kunci autentikator telah dibuat. Masukkan kunci ke aplikasi Authenticator lalu konfirmasi kode 6 digit untuk mengaktifkan 2FA.');
    }

    /**
     * Konfirmasi kode 6 digit pertama dari aplikasi Authenticator untuk mengaktifkan 2FA.
     */
    public function confirm(Request $request, UserSessionRevocationService $revocation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canUseTwoFactor(), 403, 'Autentikasi dua faktor hanya tersedia untuk akun Admin dan Owner.');

        if (! $user->hasPendingTwoFactorSetup()) {
            return redirect()->route('profile.edit');
        }

        $validated = $request->validateWithBag('twoFactorConfirm', [
            'code' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Kode 6 digit dari aplikasi Authenticator wajib diisi.',
        ]);

        if (! $this->totp->verifyCode((string) $user->two_factor_secret, (string) $validated['code'])) {
            return redirect()->route('profile.edit')
                ->withErrors(['code' => 'Kode 6 digit tidak valid. Pastikan waktu perangkat Anda sinkron lalu coba lagi.'], 'twoFactorConfirm');
        }

        $recoveryCodes = $this->totp->generateRecoveryCodes();

        DB::transaction(function () use ($user, $recoveryCodes, $request, $revocation): void {
            $user->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => $recoveryCodes,
            ])->save();
            $revocation->revokeAll($user, $request->session()->getId());
        });

        return redirect()->route('profile.edit')
            ->with('two_factor_status', 'Autentikasi dua faktor (2FA) berhasil diaktifkan. Simpan kode pemulihan di tempat yang aman.')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    /**
     * Buat ulang daftar kode pemulihan 2FA sekali pakai.
     */
    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canUseTwoFactor(), 403, 'Autentikasi dua faktor hanya tersedia untuk akun Admin dan Owner.');

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        $request->validateWithBag('twoFactorRecovery', [
            'current_password' => ['bail', 'required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi untuk membuat ulang kode pemulihan.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
        ]);

        $recoveryCodes = $this->totp->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $recoveryCodes,
        ])->save();

        return redirect()->route('profile.edit')
            ->with('two_factor_status', 'Kode pemulihan 2FA baru telah dibuat. Kode lama tidak lagi berlaku.')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    /**
     * Nonaktifkan 2FA (memerlukan kata sandi saat ini bila sudah aktif) atau batalkan pengaturan yang belum selesai.
     */
    public function destroy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canUseTwoFactor(), 403, 'Autentikasi dua faktor hanya tersedia untuk akun Admin dan Owner.');

        if ($user->hasTwoFactorEnabled()) {
            $request->validateWithBag('twoFactorDisable', [
                'current_password' => ['bail', 'required', 'string', 'current_password'],
            ], [
                'current_password.required' => 'Kata sandi saat ini wajib diisi untuk menonaktifkan 2FA.',
                'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            ]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('profile.edit')
            ->with('two_factor_status', 'Autentikasi dua faktor (2FA) telah dinonaktifkan.');
    }
}
