<?php

namespace App\Models;

use App\Enums\UserRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'google_id', 'avatar', 'password', 'role', 'status', 'is_demo'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'is_demo' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isGudang(): bool
    {
        return $this->role === UserRole::Gudang;
    }

    public function isProduksi(): bool
    {
        return $this->role === UserRole::Produksi;
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Aktif;
    }

    public function isDemo(): bool
    {
        return (bool) $this->is_demo;
    }

    /**
     * Hanya akun demo Admin yang aktif yang berhak memulai sesi Demo Role Switcher.
     */
    public function canInitiateDemoRoleSwitcher(): bool
    {
        return $this->isDemo() && $this->isActive() && $this->isAdmin();
    }

    /**
     * Hanya Admin dan Owner yang berhak mengaktifkan autentikasi dua faktor (2FA).
     */
    public function canUseTwoFactor(): bool
    {
        return $this->isAdmin() || $this->isOwner();
    }

    /**
     * Apakah 2FA telah diaktifkan dan dikonfirmasi untuk akun ini.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->canUseTwoFactor()
            && ! empty($this->two_factor_secret)
            && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Apakah 2FA sedang menunggu konfirmasi kode pertama dari aplikasi Authenticator.
     */
    public function hasPendingTwoFactorSetup(): bool
    {
        return $this->canUseTwoFactor()
            && ! empty($this->two_factor_secret)
            && $this->two_factor_confirmed_at === null;
    }

    /**
     * The model's default values for attributes.
     * Default role sengaja tidak di-set agar tidak ada user yang
     * mendapatkan akses Admin secara tidak sengaja. Role wajib
     * di-set secara eksplisit saat membuat user baru.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => UserStatus::Aktif,
        'is_demo' => false,
    ];

    /**
     * Dapatkan rute dashboard sesuai role user.
     */
    public function getDashboardRoute(): string
    {
        return match ($this->role) {
            UserRole::Gudang => 'gudang.dashboard',
            UserRole::Produksi => 'produksi.dashboard',
            UserRole::Owner => 'owner.dashboard',
            default => 'admin.dashboard',
        };
    }

    /**
     * Pastikan URL intended pasca-login tidak mengarahkan user ke prefix dashboard role lain (mencegah 403).
     */
    public function canAccessIntendedPath(?string $intendedUrl): bool
    {
        if (empty($intendedUrl)) {
            return false;
        }

        $path = '/'.ltrim((string) (parse_url($intendedUrl, PHP_URL_PATH) ?? ''), '/');

        if ($path === '/' || str_starts_with($path, '/login') || str_starts_with($path, '/logout') || str_starts_with($path, '/auth/google') || str_starts_with($path, '/two-factor-challenge')) {
            return false;
        }

        if (str_starts_with($path, '/admin')) {
            return $this->isAdmin();
        }

        if (str_starts_with($path, '/gudang')) {
            return $this->isGudang();
        }

        if (str_starts_with($path, '/produksi')) {
            return $this->isProduksi();
        }

        if (str_starts_with($path, '/owner/production-monitoring') || str_starts_with($path, '/owner/reports')) {
            return $this->isAdmin() || $this->isOwner();
        }

        if (str_starts_with($path, '/owner')) {
            return $this->isOwner();
        }

        return true;
    }

    /**
     * Permintaan reset password yang diajukan oleh pengguna ini.
     *
     * @return HasMany<PasswordResetRequest, $this>
     */
    public function passwordResetRequests(): HasMany
    {
        return $this->hasMany(PasswordResetRequest::class);
    }
}
