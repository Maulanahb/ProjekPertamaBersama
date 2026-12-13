<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Tampilkan daftar seluruh pengguna dengan filter dan pencarian.
     * Sesuai UC-22: Mengelola Data Pengguna dan Hak Akses.
     */
    public function index(Request $request): View
    {
        $query = User::query();

        if ($request->filled('search')) {
            $search = $request->string('search')->trim();
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $users = $query->latest()->paginate(10)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => UserRole::cases(),
            'statuses' => UserStatus::cases(),
            'filters' => $request->only(['search', 'role', 'status']),
        ]);
    }

    /**
     * Tampilkan form registrasi akun baru oleh Admin.
     * Sesuai UC-21: Register Akun.
     */
    public function create(): View
    {
        return view('admin.users.create', [
            'roles' => UserRole::cases(),
            'statuses' => UserStatus::cases(),
        ]);
    }

    /**
     * Simpan akun pengguna baru ke database.
     * Sesuai UC-21: Register Akun (mendukung mode Hybrid & Khusus Google SSO).
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $isGoogleOnly = ($validated['auth_mode'] ?? 'hybrid') === 'google_only';
        $rawPassword = $isGoogleOnly ? Str::password(32) : $validated['password'];

        User::create([
            'name' => $validated['name'],
            'email' => Str::lower($validated['email']),
            'password' => Hash::make($rawPassword),
            'role' => $validated['role'],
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
     * Sesuai UC-22: Mengelola Data Pengguna dan Hak Akses.
     */
    public function edit(User $user): View
    {
        return view('admin.users.edit', [
            'user' => $user,
            'roles' => UserRole::cases(),
            'statuses' => UserStatus::cases(),
        ]);
    }

    /**
     * Perbarui data pengguna.
     * Sesuai UC-22: Mengelola Data Pengguna dan Hak Akses.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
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
            'status' => $validated['status'],
        ];

        if ($emailChanged && $hadGoogleLink) {
            $payload['google_id'] = null;
            $payload['avatar'] = null;
        }

        $user->update($payload);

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
        if ($user->google_id === null) {
            return back()->with('status', "Akun {$user->name} belum tertaut ke Google SSO.");
        }

        $user->update([
            'google_id' => null,
            'avatar' => null,
        ]);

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
        if ($user->id === $request->user()->id) {
            return back()->withErrors([
                'status' => 'Anda tidak dapat mengubah status akun Anda sendiri.',
            ]);
        }

        $newStatus = $user->isActive() ? UserStatus::TidakAktif : UserStatus::Aktif;
        $user->update(['status' => $newStatus]);

        $statusText = $newStatus === UserStatus::Aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Akun {$user->name} berhasil {$statusText}.");
    }

    /**
     * Reset password pengguna oleh Admin.
     * Sesuai UC-22 Alur Alternatif 5a & UC-02 Alur Normal 7.
     */
    public function resetPassword(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        $isAuto = $request->input('mode') === 'auto';
        $plainPassword = $isAuto ? $this->generateTemporaryPassword() : (string) $request->validated('password');

        $user->update([
            'password' => Hash::make($plainPassword),
        ]);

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
