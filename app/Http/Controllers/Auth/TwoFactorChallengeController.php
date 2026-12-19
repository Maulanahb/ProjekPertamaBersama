<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorChallengeController extends Controller
{
    public function __construct(public TotpService $totp) {}

    /**
     * Tampilkan halaman tantangan verifikasi 2FA (kode 6 digit atau kode pemulihan).
     */
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $this->resolvePendingUser($request);

        if (! $user) {
            $this->clearChallengeSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi verifikasi dua faktor telah kedaluwarsa. Silakan masuk kembali.',
            ]);
        }

        return Inertia::render('Auth/TwoFactorChallenge', [
            'maskedEmail' => $this->maskEmail($user->email),
        ]);
    }

    /**
     * Verifikasi kode TOTP atau kode pemulihan sekali pakai dan selesaikan proses masuk.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->resolvePendingUser($request);

        if (! $user) {
            $this->clearChallengeSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi verifikasi dua faktor telah kedaluwarsa. Silakan masuk kembali.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $code = preg_replace('/\s+/', '', $validated['code'] ?? '') ?? '';
        $recoveryCode = strtoupper(trim((string) ($validated['recovery_code'] ?? '')));

        if ($code === '' && $recoveryCode === '') {
            return back()->withErrors([
                'code' => 'Masukkan kode 6 digit dari aplikasi Authenticator atau kode pemulihan Anda.',
            ]);
        }

        $usedRecoveryCode = $code === '';
        if ($usedRecoveryCode) {
            $user = $this->consumeRecoveryCode($user, $recoveryCode);
            if (! $user) {
                return back()->withErrors(['recovery_code' => 'Kode pemulihan tidak valid atau sudah pernah digunakan.']);
            }
        } elseif (! $this->totp->verifyCode((string) $user->two_factor_secret, $code)) {
            return back()->withErrors(['code' => 'Kode autentikasi 6 digit tidak valid atau sudah kedaluwarsa.']);
        } elseif (! Cache::add("totp:used:{$user->id}:{$code}", true, 120)) {
            return back()->withErrors(['code' => 'Kode autentikasi sudah digunakan. Tunggu kode berikutnya.']);
        }

        $intended = (string) $request->session()->get('two_factor.login.intended', '');
        $this->clearChallengeSession($request);

        Auth::login($user, remember: false);
        $request->session()->regenerate();
        $request->session()->save();

        $targetRoute = $user->canAccessIntendedPath($intended)
            ? $intended
            : route($user->getDashboardRoute(), absolute: false);

        $redirect = redirect()->to($targetRoute);

        if ($usedRecoveryCode) {
            $redirect->with('status', 'Berhasil masuk menggunakan kode pemulihan 2FA. Kode tersebut telah hangus; segera buat ulang kode pemulihan di Pengaturan Profil bila diperlukan.');
        }

        return $redirect;
    }

    /**
     * Batalkan tantangan 2FA dan kembali ke halaman masuk.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $this->clearChallengeSession($request);

        return redirect()->route('login');
    }

    private function consumeRecoveryCode(User $user, string $recoveryCode): ?User
    {
        return DB::transaction(function () use ($user, $recoveryCode): ?User {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);
            if (! $lockedUser || ! $lockedUser->isActive() || ! $lockedUser->hasTwoFactorEnabled()) {
                return null;
            }

            $codes = $lockedUser->two_factor_recovery_codes ?? [];
            foreach ($codes as $index => $storedCode) {
                if (hash_equals(strtoupper($storedCode), $recoveryCode)) {
                    unset($codes[$index]);
                    $lockedUser->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                    return $lockedUser;
                }
            }

            return null;
        });
    }

    private function resolvePendingUser(Request $request): ?User
    {
        $userId = $request->session()->get('two_factor.login.id');
        $expiresAt = (int) $request->session()->get('two_factor.login.expires_at', 0);

        if (empty($userId) || $expiresAt < now()->timestamp) {
            return null;
        }

        $user = User::find($userId);

        if (! $user || ! $user->isActive() || ! $user->hasTwoFactorEnabled()) {
            return null;
        }

        return $user;
    }

    private function clearChallengeSession(Request $request): void
    {
        $request->session()->forget([
            'two_factor.login.id',
            'two_factor.login.expires_at',
            'two_factor.login.intended',
        ]);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }

        [$local, $domain] = $parts;
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$domain;
    }
}
