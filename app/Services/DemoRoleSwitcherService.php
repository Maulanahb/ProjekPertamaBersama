<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class DemoRoleSwitcherService
{
    public const SESSION_KEY = 'demo_switcher';

    /**
     * Whitelist peran yang diizinkan untuk Demo Role Switcher.
     *
     * @return list<string>
     */
    public static function allowedRoles(): array
    {
        return [
            UserRole::Admin->value,
            UserRole::Gudang->value,
            UserRole::Produksi->value,
            UserRole::Owner->value,
        ];
    }

    /**
     * Label singkat konsisten untuk banner & notifikasi Mode Demo.
     */
    public static function shortLabel(UserRole $role): string
    {
        return match ($role) {
            UserRole::Admin => 'Admin',
            UserRole::Gudang => 'Gudang',
            UserRole::Produksi => 'Produksi',
            UserRole::Owner => 'Owner',
        };
    }

    /**
     * Apakah feature flag DEMO_ROLE_SWITCHER aktif.
     */
    public function isEnabled(): bool
    {
        return filter_var(config('demo.role_switcher', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Apakah sesi switcher sedang aktif (sudah pernah berpindah dari akun demo awal).
     */
    public function hasActiveSession(Request $request): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        return $request->session()->get(self::SESSION_KEY.'.active') === true
            && $this->resolveOriginalUser($request) !== null;
    }

    /**
     * Ambil & validasi ulang akun demo original yang memulai sesi switcher.
     * Harus masih ada, is_demo=true, aktif, dan berperan Admin.
     */
    public function resolveOriginalUser(Request $request): ?User
    {
        $originalId = $request->session()->get(self::SESSION_KEY.'.original_user_id');
        if (! is_numeric($originalId)) {
            return null;
        }

        $cacheKey = self::SESSION_KEY.'.resolved_original_user.'.(int) $originalId;
        if ($request->attributes->has($cacheKey)) {
            $cached = $request->attributes->get($cacheKey);

            return $cached instanceof User ? $cached : null;
        }

        $original = User::query()
            ->whereKey((int) $originalId)
            ->where('is_demo', true)
            ->where('status', UserStatus::Aktif)
            ->where('role', UserRole::Admin)
            ->first();

        $request->attributes->set($cacheKey, $original);

        return $original;
    }

    /**
     * Verifikasi apakah user saat ini berhak memulai atau melanjutkan Demo Role Switcher.
     * Hanya demo.admin aktif yang boleh memulai; akun demo lain hanya boleh melanjutkan bila
     * membawa sesi switcher valid dari demo.admin.
     */
    public function canUseSwitcher(?User $user, Request $request): bool
    {
        if (! $this->isEnabled() || $user === null || ! $user->isDemo() || ! $user->isActive()) {
            return false;
        }

        if ($user->canInitiateDemoRoleSwitcher()) {
            return true;
        }

        return $this->hasActiveSession($request);
    }

    /**
     * Cari akun demo tujuan secara ketat: tepat satu akun is_demo=true, aktif, dan role sesuai.
     * Akun asli (is_demo=false) dan akun nonaktif tidak pernah dapat terpilih.
     *
     * @return array{user: ?User, error: ?string}
     */
    public function resolveTargetDemoUser(UserRole $targetRole): array
    {
        $candidates = User::query()
            ->where('is_demo', true)
            ->where('status', UserStatus::Aktif)
            ->where('role', $targetRole)
            ->get();

        if ($candidates->isEmpty()) {
            return [
                'user' => null,
                'error' => 'Akun demo aktif untuk peran '.self::shortLabel($targetRole).' tidak ditemukan.',
            ];
        }

        if ($candidates->count() > 1) {
            return [
                'user' => null,
                'error' => 'Terdapat lebih dari satu akun demo aktif untuk peran '.self::shortLabel($targetRole).'. Perpindahan dibatalkan demi keamanan.',
            ];
        }

        return [
            'user' => $candidates->first(),
            'error' => null,
        ];
    }

    /**
     * Pindahkan sesi autentikasi ke akun demo target menggunakan Auth::login() + regenerate().
     * Tidak pernah mengubah kolom users.role di database.
     *
     * @return array{ok: bool, user?: User, message: string}
     */
    public function switchToRole(Request $request, UserRole $targetRole): array
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        $originalUser = $this->resolveOriginalUser($request);
        if ($originalUser === null) {
            if (! $currentUser->canInitiateDemoRoleSwitcher()) {
                return [
                    'ok' => false,
                    'message' => 'Sesi perpindahan peran demo tidak valid.',
                ];
            }
            $originalUser = $currentUser;
        }

        $resolved = $this->resolveTargetDemoUser($targetRole);
        if ($resolved['user'] === null) {
            return [
                'ok' => false,
                'message' => (string) $resolved['error'],
            ];
        }

        /** @var User $targetUser */
        $targetUser = $resolved['user'];
        $fromUserId = $currentUser->id;
        $fromRole = $currentUser->role?->value ?? '';

        Auth::guard('web')->login($targetUser, false);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        $request->session()->put(self::SESSION_KEY, [
            'original_user_id' => $originalUser->id,
            'active' => true,
        ]);

        Log::info('demo_role_switcher.switched', [
            'original_user_id' => $originalUser->id,
            'from_user_id' => $fromUserId,
            'target_user_id' => $targetUser->id,
            'from_role' => $fromRole,
            'to_role' => $targetUser->role?->value,
            'ip' => $request->ip(),
            'switched_at' => now()->toIso8601String(),
        ]);

        return [
            'ok' => true,
            'user' => $targetUser,
            'message' => 'Mode demo: Anda sekarang sebagai '.self::shortLabel($targetRole).'.',
        ];
    }

    /**
     * Kembalikan sesi autentikasi ke akun demo Admin awal setelah validasi ulang.
     *
     * @return array{ok: bool, user?: User, message: string}
     */
    public function returnToOriginal(Request $request): array
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        $originalUser = $this->resolveOriginalUser($request);
        if ($originalUser === null) {
            $request->session()->forget(self::SESSION_KEY);

            return [
                'ok' => false,
                'message' => 'Akun Demo Admin awal tidak lagi valid atau tidak aktif.',
            ];
        }

        $fromUserId = $currentUser->id;
        $fromRole = $currentUser->role?->value ?? '';

        Auth::guard('web')->login($originalUser, false);
        $request->session()->regenerate();
        $request->session()->forget(['url.intended', self::SESSION_KEY]);

        Log::info('demo_role_switcher.returned', [
            'original_user_id' => $originalUser->id,
            'from_user_id' => $fromUserId,
            'target_user_id' => $originalUser->id,
            'from_role' => $fromRole,
            'to_role' => $originalUser->role?->value,
            'ip' => $request->ip(),
            'switched_at' => now()->toIso8601String(),
        ]);

        return [
            'ok' => true,
            'user' => $originalUser,
            'message' => 'Mode demo: Anda kembali sebagai '.self::shortLabel($originalUser->role).'.',
        ];
    }
}
