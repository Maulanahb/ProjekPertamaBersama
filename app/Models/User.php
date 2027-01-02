<?php

namespace App\Models;

use App\Enums\UserRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'google_id', 'avatar', 'password', 'role', 'customer_id', 'status', 'archived_by', 'archive_reason'])]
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
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /**
     * Mencakup Super Admin (Pemilik) maupun Admin Operasional.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, [UserRole::SuperAdmin, UserRole::Admin], true);
    }

    public function isOperationalAdminOnly(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function canViewProfitAndMargin(): bool
    {
        return $this->isSuperAdmin();
    }

    public function canManageAccounts(): bool
    {
        return $this->isSuperAdmin();
    }

    public function canAccessWarehouse(): bool
    {
        return in_array($this->role, [UserRole::SuperAdmin, UserRole::Gudang], true);
    }

    public function canInputMarketPrice(): bool
    {
        return $this->canAccessWarehouse();
    }

    public function isGudang(): bool
    {
        return $this->role === UserRole::Gudang;
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    /**
     * Rumah sakit / klien yang terikat dengan akun portal customer ini.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isActive(): bool
    {
        return ! $this->isArchived() && $this->status === UserStatus::Aktif;
    }

    /**
     * Apakah email akun merupakan email arsip placeholder berakhiran .invalid.
     */
    public function hasInvalidArchiveEmail(): bool
    {
        return str_ends_with(strtolower((string) $this->email), '.invalid');
    }

    /**
     * Akun dianggap terarsip bila soft-deleted (deleted_at terisi) atau ber-email arsip .invalid.
     */
    public function isArchived(): bool
    {
        return $this->trashed() || $this->hasInvalidArchiveEmail();
    }

    /**
     * Tanggal pengarsipan akun (deleted_at bila soft-deleted, atau updated_at untuk arsip .invalid).
     */
    public function archivedAt(): ?Carbon
    {
        if ($this->deleted_at !== null) {
            return $this->deleted_at instanceof Carbon
                ? $this->deleted_at
                : Carbon::parse($this->deleted_at);
        }

        if ($this->hasInvalidArchiveEmail() && $this->updated_at !== null) {
            return $this->updated_at instanceof Carbon
                ? $this->updated_at
                : Carbon::parse($this->updated_at);
        }

        return null;
    }

    /**
     * Admin yang mengarsipkan akun ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * Satu sumber kebenaran status integrasi Google SSO untuk tampilan Daftar & Edit Kelola Staf.
     *
     * @return array{code: string, label: string, description: string}
     */
    public function googleSsoStatus(): array
    {
        if ($this->google_id !== null) {
            return [
                'code' => 'connected',
                'label' => 'Google Terhubung',
                'description' => 'Akun ini sudah tertaut ke profil Google SSO. Anda dapat memutus tautan jika staf berganti akun Google atau terjadi kesalahan penautan.',
            ];
        }

        if (! $this->isArchived() && $this->isActive()) {
            return [
                'code' => 'ready',
                'label' => 'Siap Google SSO',
                'description' => "Selama akun berstatus Aktif, staf dapat masuk memakai tombol Masuk dengan Google menggunakan email {$this->email}, dan tautan akan otomatis terhubung saat login pertama.",
            ];
        }

        return [
            'code' => 'unlinked',
            'label' => 'Belum Tertaut',
            'description' => 'Akun belum tertaut ke Google SSO dan tidak dapat masuk melalui Google selama berstatus Nonaktif atau Terarsip.',
        ];
    }

    /**
     * Scope khusus akun terarsip (soft-deleted atau email arsip .invalid).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeArchived(Builder $query): Builder
    {
        return $query->withTrashed()->where(function (Builder $q): void {
            $q->whereNotNull('deleted_at')
                ->orWhereRaw('LOWER(email) LIKE ?', ['%.invalid']);
        });
    }

    /**
     * Scope akun operasional non-arsip (bukan soft-deleted dan bukan email .invalid).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('deleted_at')
            ->whereRaw('LOWER(email) NOT LIKE ?', ['%.invalid']);
    }

    /**
     * Hanya Admin & Owner yang berhak mengaktifkan autentikasi dua faktor (2FA).
     */
    public function canUseTwoFactor(): bool
    {
        return $this->isAdmin();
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
    ];

    /**
     * Dapatkan rute dashboard sesuai role user.
     */
    public function getDashboardRoute(): string
    {
        return match ($this->role) {
            UserRole::SuperAdmin, UserRole::Admin => 'admin.dashboard',
            UserRole::Gudang => 'gudang.dashboard',
            UserRole::Customer => 'portal.dashboard',
            default => 'admin.dashboard',
        };
    }

    /**
     * Pastikan URL intended pasca-login tidak mengarahkan user ke prefix dashboard role lain (mencegah 403).
     */
    public function canAccessIntendedPath(?string $intendedUrl): bool
    {
        if (empty($intendedUrl) || str_starts_with($intendedUrl, '//') || str_contains($intendedUrl, '\\') || preg_match('/[\x00-\x20\x7f]/', $intendedUrl)) {
            return false;
        }

        $parts = parse_url($intendedUrl);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['scheme']) && (! in_array(strtolower($parts['scheme']), ['http', 'https'], true) || empty($parts['host']))) {
            return false;
        }

        if (isset($parts['host'])) {
            $appHost = (string) parse_url(config('app.url'), PHP_URL_HOST);
            if (strcasecmp($parts['host'], $appHost) !== 0 && strcasecmp($parts['host'], request()->getHost()) !== 0) {
                return false;
            }
        }

        $path = '/'.ltrim($parts['path'] ?? '', '/');

        if ($path === '/' || str_starts_with($path, '/login') || str_starts_with($path, '/logout') || str_starts_with($path, '/auth/google') || str_starts_with($path, '/two-factor-challenge')) {
            return false;
        }

        if (
            str_starts_with($path, '/admin/purchase-prices')
            || str_starts_with($path, '/admin/price-periods/purchase-reference')
            || str_starts_with($path, '/admin/price-periods/market-notes')
        ) {
            return $this->canAccessWarehouse();
        }

        if (
            str_starts_with($path, '/admin/users')
            || str_starts_with($path, '/admin/margin')
            || str_starts_with($path, '/admin/expenses')
            || str_starts_with($path, '/admin/market-prices')
            || str_starts_with($path, '/admin/account-requests')
            || str_starts_with($path, '/admin/password-resets')
            || str_starts_with($path, '/purchase-orders')
            || str_starts_with($path, '/reports/purchase-orders')
            || str_starts_with($path, '/reports/suppliers')
            || str_starts_with($path, '/operational-evidence')
        ) {
            return $this->isSuperAdmin();
        }

        if (str_starts_with($path, '/admin')) {
            return $this->isAdmin();
        }

        if (str_starts_with($path, '/stock-adjustments')) {
            return $this->isGudang();
        }

        if (
            str_starts_with($path, '/gudang')
            || str_starts_with($path, '/shopping-list')
            || str_starts_with($path, '/material-receipts')
            || str_starts_with($path, '/stock-cards')
            || str_starts_with($path, '/suppliers')
            || str_starts_with($path, '/reports/inventory')
            || str_starts_with($path, '/reports/stock-cards')
            || str_starts_with($path, '/reports/material-receipts')
        ) {
            return $this->canAccessWarehouse();
        }

        if (str_starts_with($path, '/portal')) {
            return $this->isCustomer();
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
