<?php

namespace App\Http\Controllers\Auth;

use App\Enums\PasswordResetStatus;
use App\Http\Controllers\Controller;
use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Tampilkan halaman formulir pengajuan lupa password.
     * Sesuai UC-02: Lupa Password Langkah 1 & 2.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => is_string($request->session()->get('status'))
                ? $request->session()->get('status')
                : null,
        ]);
    }

    /**
     * Tangani pengajuan pemulihan password oleh pengguna dengan respons seragam
     * untuk mencegah enumerasi akun terdaftar.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Honeypot anti-bot: jika kolom tersembunyi terisi, kembalikan respons seragam tanpa memproses ke DB
        if (filled($request->input('website'))) {
            return back()->with('status', 'Jika alamat email tersebut terdaftar di sistem, permintaan pemulihan kata sandi telah diteruskan kepada Admin.');
        }

        $request->validate([
            'email' => ['required', 'string', 'email'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $normalizedEmail = Str::lower(trim((string) $request->input('email')));

        DB::transaction(function () use ($normalizedEmail): void {
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            if ($user?->isActive() && empty($user->google_id)) {
                // Catat permohonan pemulihan password hanya untuk akun non-Google (akun Google masuk lewat Google SSO)
                PasswordResetRequest::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'status' => PasswordResetStatus::Diajukan,
                    ],
                    [
                        'email' => $user->email,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        });

        return back()->with('status', 'Jika alamat email tersebut terdaftar di sistem, permintaan pemulihan kata sandi telah diteruskan kepada Admin.');
    }
}
