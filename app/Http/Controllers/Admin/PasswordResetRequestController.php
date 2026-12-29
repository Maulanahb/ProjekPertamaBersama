<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PasswordResetStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProcessPasswordResetRequest;
use App\Models\PasswordResetRequest;
use App\Models\User;
use App\Services\UserSessionRevocationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PasswordResetRequestController extends Controller
{
    private const ALREADY_PROCESSED_MESSAGE = 'Permintaan pemulihan ini sudah diproses.';

    /**
     * Tampilkan daftar seluruh permohonan pemulihan kata sandi.
     * Sesuai UC-02 Langkah 6.
     */
    public function index(Request $request): InertiaResponse
    {
        $query = PasswordResetRequest::with(['user:id,name,role,google_id', 'processor:id,name'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->trim();
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function (Builder $q) use ($search, $like): void {
                $q->where('email', $like, "%{$search}%")
                    ->orWhereHas('user', function (Builder $uq) use ($search, $like): void {
                        $uq->where('name', $like, "%{$search}%");
                    });
            });
        }

        $requests = $query->paginate(10)->withQueryString();

        $pendingCount = PasswordResetRequest::where('status', PasswordResetStatus::Diajukan)->count();

        return Inertia::render('Admin/PasswordResets/Index', [
            'requests' => $requests->through(fn (PasswordResetRequest $item): array => [
                ...$item->only(['id', 'email']),
                'name' => $item->user?->name,
                'role_label' => $item->user?->role?->label(),
                'google_connected' => ! empty($item->user?->google_id),
                'status' => $item->status->value,
                'is_pending' => $item->isPending(),
                'created_at_formatted' => $item->created_at->locale('id')->translatedFormat('d M Y, H:i'),
                'created_at_relative' => $item->created_at->locale('id')->diffForHumans(),
                'processor_name' => $item->processor?->name,
                'processed_at_formatted' => $item->processed_at?->locale('id')->translatedFormat('d M Y, H:i'),
                'admin_notes' => $item->admin_notes,
            ]),
            'generatedPassword' => session('generated_password'),
            'generatedPasswordUser' => session('generated_password_user'),
            'statuses' => collect(PasswordResetStatus::cases())->mapWithKeys(fn (PasswordResetStatus $option): array => [$option->value => $option->label()]),
            'pendingCount' => $pendingCount,
            'filters' => [
                'status' => (string) $request->query('status', ''),
                'search' => (string) $request->query('search', ''),
            ],
        ]);
    }

    /**
     * Admin menyetujui dan membuat kata sandi baru untuk pengguna.
     * Sesuai UC-02 Langkah 7 & 8.
     */
    public function approve(ProcessPasswordResetRequest $request, PasswordResetRequest $passwordReset, UserSessionRevocationService $revocation): RedirectResponse
    {
        $validated = $request->validated();
        $isAuto = ($validated['mode'] ?? 'manual') === 'auto';
        $plainPassword = $isAuto ? $this->generateTemporaryPassword() : (string) $validated['password'];

        $user = DB::transaction(function () use ($request, $passwordReset, $validated, $isAuto, $plainPassword, $revocation): User {
            $reset = PasswordResetRequest::query()->lockForUpdate()->findOrFail($passwordReset->id);
            if (! $reset->isPending()) {
                throw ValidationException::withMessages(['status' => self::ALREADY_PROCESSED_MESSAGE]);
            }

            $user = $reset->user()->lockForUpdate()->first();
            if (! $user || $user->isArchived()) {
                throw ValidationException::withMessages(['status' => 'Akun pengguna tidak ditemukan atau telah diarsipkan.']);
            }

            $updated = PasswordResetRequest::query()
                ->whereKey($reset->id)
                ->where('status', PasswordResetStatus::Diajukan->value)
                ->update([
                    'status' => PasswordResetStatus::Selesai->value,
                    'processed_by' => $request->user()->id,
                    'admin_notes' => $validated['notes'] ?? ($isAuto ? 'Kata sandi sementara dibuat otomatis oleh sistem.' : 'Kata sandi baru telah dibuatkan oleh Admin.'),
                    'processed_at' => now(),
                ]);

            if ($updated === 0) {
                throw ValidationException::withMessages(['status' => self::ALREADY_PROCESSED_MESSAGE]);
            }

            $user->update(['password' => Hash::make($plainPassword)]);
            $revocation->revokeAll($user);

            return $user;
        });

        $redirect = redirect()
            ->route('admin.password-resets.index')
            ->with('status', "Permintaan pemulihan untuk pengguna {$user->name} berhasil diselesaikan. Kata sandi baru telah aktif.");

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

    /**
     * Admin menolak permohonan pemulihan kata sandi.
     * Sesuai UC-02 Alur Alternatif 7a.
     */
    public function reject(Request $request, PasswordResetRequest $passwordReset): RedirectResponse
    {
        $validated = $request->validate(
            [
                'notes' => ['nullable', 'string', 'max:500'],
            ],
            [
                'notes.string' => 'Alasan penolakan harus berupa teks.',
                'notes.max' => 'Alasan penolakan tidak boleh lebih dari :max karakter.',
            ],
        );

        $email = DB::transaction(function () use ($request, $passwordReset, $validated): string {
            $reset = PasswordResetRequest::query()->lockForUpdate()->findOrFail($passwordReset->id);
            if (! $reset->isPending()) {
                throw ValidationException::withMessages(['status' => self::ALREADY_PROCESSED_MESSAGE]);
            }

            $updated = PasswordResetRequest::query()
                ->whereKey($reset->id)
                ->where('status', PasswordResetStatus::Diajukan->value)
                ->update([
                    'status' => PasswordResetStatus::Gagal->value,
                    'processed_by' => $request->user()->id,
                    'admin_notes' => $validated['notes'] ?? 'Permintaan belum dapat diproses oleh Admin.',
                    'processed_at' => now(),
                ]);

            if ($updated === 0) {
                throw ValidationException::withMessages(['status' => self::ALREADY_PROCESSED_MESSAGE]);
            }

            return $reset->email;
        });

        return redirect()
            ->route('admin.password-resets.index')
            ->with('status', "Permintaan pemulihan untuk email {$email} telah ditolak/dibatalkan.");
    }
}
