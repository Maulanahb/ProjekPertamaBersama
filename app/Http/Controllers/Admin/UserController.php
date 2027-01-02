<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Customer;
use App\Models\User;
use App\Services\UserSessionRevocationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class UserController extends Controller
{
    public function __construct(private readonly UserSessionRevocationService $revocation) {}

    /**
     * Tampilkan daftar pengguna dengan tab Aktif (default), Nonaktif, Terarsip, dan Semua.
     * Sesuai UC-22: Mengelola Data Pengguna dan Hak Akses.
     */
    public function index(Request $request): InertiaResponse
    {
        $rawStatus = $request->filled('status') ? trim((string) $request->string('status')) : 'aktif';
        $activeTab = in_array($rawStatus, ['aktif', 'tidak_aktif', 'archived', 'all'], true)
            ? $rawStatus
            : 'aktif';

        $applySearchAndRole = function (Builder $q) use ($request): void {
            if ($request->filled('search')) {
                $search = $request->string('search')->trim();
                $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $q->where(function (Builder $sq) use ($search, $like): void {
                    $sq->where('name', $like, "%{$search}%")
                        ->orWhere('email', $like, "%{$search}%");
                });
            }

            if ($request->filled('role')) {
                $q->where('role', $request->string('role'));
            }
        };

        // Hitungan tiap tab konsisten dengan filter search & role aktif
        $tabCounts = [
            'aktif' => User::notArchived()->where('status', UserStatus::Aktif)->tap($applySearchAndRole)->count(),
            'tidak_aktif' => User::notArchived()->where('status', UserStatus::TidakAktif)->tap($applySearchAndRole)->count(),
            'archived' => User::archived()->tap($applySearchAndRole)->count(),
            'all' => User::withTrashed()->tap($applySearchAndRole)->count(),
        ];

        $query = match ($activeTab) {
            'tidak_aktif' => User::notArchived()->where('status', UserStatus::TidakAktif),
            'archived' => User::archived(),
            'all' => User::withTrashed(),
            default => User::notArchived()->where('status', UserStatus::Aktif),
        };

        $applySearchAndRole($query);

        $allowedSorts = ['name', 'role', 'status', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'created_at';
        $dir = match ($request->query('dir')) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => $sort === 'created_at' ? 'desc' : 'asc',
        };

        $users = $query->with('customer:id,name')->orderBy($sort, $dir)->orderBy('id', 'desc')->paginate(10)->withQueryString()
            ->through(fn (User $user): array => $this->serializeUser($user));

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $option): array => [$option->value => $option->label()]),
            'generatedPassword' => session('generated_password'),
            'generatedPasswordUser' => session('generated_password_user'),
            'activeTab' => $activeTab,
            'tabCounts' => $tabCounts,
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'role' => (string) $request->query('role', ''),
                'status' => $activeTab,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    /**
     * Tampilkan form registrasi akun baru oleh Admin.
     * Sesuai UC-21: Register Akun.
     */
    public function create(): InertiaResponse
    {
        return Inertia::render('Admin/Users/Create', [
            'roles' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $option): array => [$option->value => $option->label()]),
            'statuses' => collect(UserStatus::cases())->mapWithKeys(fn (UserStatus $option): array => [$option->value => $option->label()]),
            'customers' => Customer::query()->active()->orderBy('name')->get(['id', 'name', 'city']),
        ]);
    }

    /**
     * Simpan akun pengguna baru ke database.
     * Mendukung 4 peran PT MAS (Super Admin, Admin Operasional, Gudang, Portal RS).
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $isGoogleOnly = ($validated['auth_mode'] ?? 'hybrid') === 'google_only';
        $rawPassword = $isGoogleOnly ? Str::password(32) : $validated['password'];
        $customerId = $validated['role'] === UserRole::Customer->value
            ? (int) ($validated['customer_id'] ?? 0) ?: null
            : null;

        User::create([
            'name' => $validated['name'],
            'email' => Str::lower($validated['email']),
            'password' => Hash::make($rawPassword),
            'role' => $validated['role'],
            'customer_id' => $customerId,
            'status' => $validated['status'] ?? UserStatus::Aktif,
        ]);

        $message = $isGoogleOnly
            ? "Akun Google SSO ({$validated['email']}) berhasil didaftarkan. Staf dapat langsung masuk memakai tombol Masuk dengan Google."
            : 'Akun pengguna berhasil didaftarkan.';

        return redirect()
            ->route('admin.users.index')
            ->with('status', $message);
    }

    /**
     * Tampilkan form edit pengguna.
     */
    public function edit(User $user): InertiaResponse
    {
        $this->abortIfArchived($user);
        $user->load('customer:id,name');

        return Inertia::render('Admin/Users/Edit', [
            'user' => $this->serializeUser($user),
            'roles' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $option): array => [$option->value => $option->label()]),
            'statuses' => collect(UserStatus::cases())->mapWithKeys(fn (UserStatus $option): array => [$option->value => $option->label()]),
            'customers' => Customer::query()->active()->orderBy('name')->get(['id', 'name', 'city']),
        ]);
    }

    /**
     * @return array{
     *     id: int, name: string, email: string, role: ?string, customer_id: ?int, customer_name: ?string, status: ?string,
     *     is_archived: bool, has_invalid_email: bool, archived_at_formatted: ?string,
     *     created_at_formatted: ?string, google_sso: array{code: string, label: string, description: string}
     * }
     */
    private function serializeUser(User $user): array
    {
        return [
            ...$user->only(['id', 'name', 'email']),
            'role' => $user->role?->value,
            'customer_id' => $user->customer_id,
            'customer_name' => $user->customer?->name,
            'status' => $user->status?->value,
            'is_archived' => $user->isArchived(),
            'has_invalid_email' => $user->hasInvalidArchiveEmail(),
            'archived_at_formatted' => $user->archivedAt()?->format('d/m/Y H:i'),
            'created_at_formatted' => $user->created_at?->format('d/m/Y, H:i'),
            'google_sso' => $user->googleSsoStatus(),
        ];
    }

    /**
     * Perbarui data pengguna.
     * Sesuai UC-22: Mengelola Data Pengguna dan Hak Akses.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->abortIfArchived($user);

        $validated = $request->validated();

        // Mencegah admin menonaktifkan dirinya sendiri
        if ($user->id === $request->user()->id && $validated['status'] === UserStatus::TidakAktif->value) {
            return back()->withErrors([
                'status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
            ]);
        }

        $normalizedEmail = Str::lower($validated['email']);
        $emailChanged = Str::lower($user->email) !== $normalizedEmail;
        $hadGoogleLink = $user->google_id !== null;

        $payload = [
            'name' => $validated['name'],
            'email' => $normalizedEmail,
            'role' => $validated['role'],
            'customer_id' => $validated['role'] === UserRole::Customer->value
                ? ((int) ($validated['customer_id'] ?? 0) ?: null)
                : null,
            'status' => $validated['status'],
        ];

        if ($emailChanged && $hadGoogleLink) {
            $payload['google_id'] = null;
            $payload['avatar'] = null;
        }

        $lockError = DB::transaction(function () use ($user, $payload): ?string {
            ['locked' => $locked, 'otherActiveOwners' => $otherActiveOwners] = $this->lockTargetAndActiveSuperAdmins($user);
            $this->abortIfArchived($locked);

            $wouldLoseSuperAdmin = $locked->isSuperAdmin()
                && $locked->isActive()
                && ($payload['status'] === UserStatus::TidakAktif->value
                    || $payload['role'] !== UserRole::SuperAdmin->value
                    || str_ends_with($payload['email'], '.invalid'));

            if ($wouldLoseSuperAdmin && $otherActiveOwners === 0) {
                return 'Tidak dapat menonaktifkan atau mengubah peran Super Admin aktif terakhir agar sistem tidak kehilangan pemilik akses penuh.';
            }

            $locked->update($payload);
            if ($locked->wasChanged(['email', 'role', 'customer_id', 'status'])) {
                $this->revocation->revokeAll($locked);
            }

            return null;
        });

        if ($lockError !== null) {
            return back()->withErrors(['status' => $lockError]);
        }

        $user->refresh();

        $message = ($emailChanged && $hadGoogleLink)
            ? "Data pengguna {$user->name} berhasil diperbarui. Tautan Google SSO lama dilepas otomatis karena alamat email berubah."
            : "Data pengguna {$user->name} berhasil diperbarui.";

        return redirect()
            ->route('admin.users.index')
            ->with('status', $message);
    }

    /**
     * Putuskan tautan Google SSO pada akun pengguna tertentu.
     */
    public function unlinkGoogle(User $user): RedirectResponse
    {
        $this->abortIfArchived($user);

        if ($user->google_id === null) {
            return back()->with('status', "Akun {$user->name} belum tertaut ke Google SSO.");
        }

        DB::transaction(function () use ($user): void {
            /** @var User $locked */
            $locked = User::withTrashed()->lockForUpdate()->findOrFail($user->id);
            $this->abortIfArchived($locked);

            $locked->update(['google_id' => null, 'avatar' => null]);
            $this->revocation->revokeAll($locked);
        });

        return redirect()
            ->route('admin.users.edit', $user)
            ->with('status', "Tautan Google SSO untuk {$user->name} berhasil diputus. Staf dapat menautkan ulang saat login berikutnya.");
    }

    /**
     * Toggle status aktif / tidak aktif pengguna.
     * Sesuai UC-22 Alur Alternatif 7a: Akun dinonaktifkan / diaktifkan.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $this->abortIfArchived($user);

        if ($user->id === $request->user()->id) {
            return back()->withErrors([
                'status' => 'Anda tidak dapat mengubah status akun Anda sendiri.',
            ]);
        }

        $result = DB::transaction(function () use ($user): array {
            ['locked' => $locked, 'otherActiveOwners' => $otherActiveOwners] = $this->lockTargetAndActiveSuperAdmins($user);
            $this->abortIfArchived($locked);
            $newStatus = $locked->isActive() ? UserStatus::TidakAktif : UserStatus::Aktif;

            if ($newStatus === UserStatus::TidakAktif && $locked->isSuperAdmin() && $otherActiveOwners === 0) {
                return ['error' => 'Tidak dapat menonaktifkan Super Admin aktif terakhir agar sistem tidak kehilangan pemilik akses penuh.'];
            }

            if ($newStatus === UserStatus::Aktif && $locked->hasInvalidArchiveEmail()) {
                return ['error' => 'Akun dengan email arsip (.invalid) tidak dapat diaktifkan sebelum email diganti dengan alamat yang valid.'];
            }

            $locked->update(['status' => $newStatus]);
            $this->revocation->revokeAll($locked);

            return ['status' => $newStatus];
        });

        if (isset($result['error'])) {
            return back()->withErrors(['status' => $result['error']]);
        }

        /** @var UserStatus $newStatus */
        $newStatus = $result['status'];

        Log::info('admin.user.status_toggled', [
            'actor_id' => $request->user()->id,
            'target_user_id' => $user->id,
            'new_status' => $newStatus->value,
            'ip' => $request->ip(),
        ]);

        $statusText = $newStatus === UserStatus::Aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.users.index', ['status' => $newStatus->value])
            ->with('status', "Akun {$user->name} berhasil {$statusText}.");
    }

    /**
     * Arsipkan akun staf berstatus Nonaktif (soft delete) dengan pencabutan sesi & token aktif.
     */
    public function archive(Request $request, User $user): RedirectResponse
    {
        $this->abortIfArchived($user);

        if ($user->id === $request->user()->id) {
            return back()->withErrors([
                'archive' => 'Anda tidak dapat mengarsipkan akun Anda sendiri.',
            ]);
        }

        $validated = $request->validate([
            'archive_reason' => ['nullable', 'string', 'max:500'],
        ], [
            'archive_reason.max' => 'Alasan pengarsipan maksimal 500 karakter.',
        ]);

        $reason = trim((string) ($validated['archive_reason'] ?? ''));

        $lockError = DB::transaction(function () use ($user, $request, $reason): ?string {
            ['locked' => $locked, 'otherActiveOwners' => $otherActiveOwners] = $this->lockTargetAndActiveSuperAdmins($user);
            $this->abortIfArchived($locked);

            if ($locked->isActive()) {
                return 'Akun aktif tidak dapat langsung diarsipkan. Nonaktifkan akun terlebih dahulu sebelum mengarsipkan.';
            }

            if ($locked->isSuperAdmin() && $otherActiveOwners === 0) {
                return 'Tidak dapat mengarsipkan akun Super Admin ini karena sistem harus memiliki minimal satu Super Admin aktif.';
            }

            $this->revocation->revokeAll($locked);

            $locked->forceFill([
                'status' => UserStatus::TidakAktif,
                'archived_by' => $request->user()->id,
                'archive_reason' => $reason !== '' ? $reason : null,
            ])->save();

            // Soft delete agar seluruh riwayat transaksi/audit tetap terjaga
            $locked->delete();

            return null;
        });

        if ($lockError !== null) {
            return back()->withErrors(['archive' => $lockError]);
        }

        Log::info('admin.user.archived', [
            'actor_id' => $request->user()->id,
            'target_user_id' => $user->id,
            'target_email' => $user->email,
            'target_role' => $user->role?->value,
            'archive_reason' => $reason !== '' ? $reason : null,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('admin.users.index', ['status' => 'archived'])
            ->with('status', "Akun {$user->name} berhasil diarsipkan. Riwayat operasional tetap disimpan dan akun hanya dapat dipulihkan melalui tab Terarsip.");
    }

    /**
     * Pulihkan akun terarsip (soft-deleted atau email .invalid) ke status Nonaktif.
     * Admin wajib mengaktifkan akun secara terpisah setelah memeriksa email/Google/2FA.
     */
    public function restore(Request $request, User $user): RedirectResponse
    {
        if (! $user->isArchived()) {
            return back()->withErrors([
                'restore' => 'Akun tersebut tidak berstatus terarsip.',
            ]);
        }

        $needsNewEmail = $user->hasInvalidArchiveEmail();
        $newEmail = null;

        if ($needsNewEmail) {
            $validated = $request->validate([
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($user->id),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (str_ends_with(strtolower(trim((string) $value)), '.invalid')) {
                            $fail('Alamat email baru tidak boleh menggunakan domain arsip (.invalid).');
                        }
                    },
                ],
            ], [
                'email.required' => 'Alamat email baru wajib diisi untuk memulihkan akun dengan email arsip (.invalid).',
                'email.email' => 'Format alamat email baru tidak valid.',
                'email.unique' => 'Alamat email tersebut sudah digunakan oleh akun lain (termasuk akun terarsip).',
            ]);

            $newEmail = Str::lower(trim((string) $validated['email']));
        }

        $oldEmail = (string) $user->email;

        DB::transaction(function () use ($user, $newEmail): void {
            if ($user->trashed()) {
                $user->restore();
            }

            $payload = [
                'status' => UserStatus::TidakAktif,
                'archived_by' => null,
                'archive_reason' => null,
            ];

            if ($newEmail !== null) {
                $payload['email'] = $newEmail;
                $payload['google_id'] = null;
                $payload['avatar'] = null;
            }

            $user->update($payload);
        });

        Log::info('admin.user.restored', [
            'actor_id' => $request->user()->id,
            'target_user_id' => $user->id,
            'old_email' => $oldEmail,
            'new_email' => $newEmail ?? $oldEmail,
            'role' => $user->role?->value,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('admin.users.index', ['status' => UserStatus::TidakAktif->value])
            ->with('status', "Akun {$user->name} berhasil dipulihkan dalam status Nonaktif. Periksa email, Google SSO, dan 2FA sebelum mengaktifkan akun secara terpisah.");
    }

    /**
     * Reset password pengguna oleh Admin.
     * Sesuai UC-22 Alur Alternatif 5a & UC-02 Alur Normal 7.
     */
    public function resetPassword(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        $this->abortIfArchived($user);
        $isAuto = $request->input('mode') === 'auto';
        $plainPassword = $isAuto ? $this->generateTemporaryPassword() : (string) $request->validated('password');

        DB::transaction(function () use ($user, $plainPassword): void {
            /** @var User $locked */
            $locked = User::withTrashed()->lockForUpdate()->findOrFail($user->id);
            $this->abortIfArchived($locked);

            $locked->update(['password' => Hash::make($plainPassword)]);
            $this->revocation->revokeAll($locked);
        });

        $redirect = redirect()
            ->route('admin.users.index')
            ->with('status', "Kata sandi untuk pengguna {$user->name} berhasil direset.");

        if ($isAuto) {
            $redirect
                ->with('generated_password', $plainPassword)
                ->with('generated_password_user', "{$user->name} ({$user->email})");
        }

        return $redirect;
    }

    /**
     * Tolak aksi edit, reset sandi, lepas Google, atau aktivasi langsung pada akun terarsip.
     */
    private function abortIfArchived(User $user): void
    {
        if ($user->isArchived()) {
            abort(403, 'Akun terarsip tidak dapat diedit, direset kata sandinya, diarsipkan ulang, atau diaktifkan langsung. Gunakan aksi Pulihkan terlebih dahulu.');
        }
    }

    /**
     * Kunci akun target bersama seluruh Super Admin aktif dalam satu urutan ID konsisten
     * untuk mencegah deadlock maupun race condition penghapusan pemilik terakhir.
     *
     * @return array{locked: User, otherActiveOwners: int}
     */
    private function lockTargetAndActiveSuperAdmins(User $targetUser): array
    {
        $lockedUsers = User::withTrashed()
            ->where(function (Builder $query) use ($targetUser): void {
                $query->whereKey($targetUser->id)
                    ->orWhere(function (Builder $activeOwner): void {
                        $activeOwner->notArchived()
                            ->where('role', UserRole::SuperAdmin)
                            ->where('status', UserStatus::Aktif);
                    });
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        /** @var User $locked */
        $locked = $lockedUsers->firstWhere('id', $targetUser->id)
            ?? User::withTrashed()->lockForUpdate()->findOrFail($targetUser->id);

        $otherActiveOwners = $lockedUsers
            ->filter(static fn (User $candidate): bool => $candidate->id !== $targetUser->id
                && ! $candidate->isArchived()
                && $candidate->isSuperAdmin()
                && $candidate->isActive())
            ->count();

        return [
            'locked' => $locked,
            'otherActiveOwners' => $otherActiveOwners,
        ];
    }

    /**
     * Hasilkan kata sandi sementara 12 karakter acak yang kuat (huruf besar, kecil, dan angka).
     */
    private function generateTemporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $all = $upper.$lower.$digits;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];

        for ($i = 0; $i < 6; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
