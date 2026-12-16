<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountRequestStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StoreAccountRequest;
use App\Models\AccountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountRequestController extends Controller
{
    /**
     * Tampilkan formulir pengajuan akun staf operasional untuk ditinjau Admin.
     */
    public function create(Request $request): Response
    {
        $prefilledName = trim((string) $request->query('name', ''));
        $prefilledEmail = trim((string) $request->query('email', ''));

        return Inertia::render('Auth/AccountRequest', [
            'prefilledName' => $prefilledName,
            'prefilledEmail' => $prefilledEmail,
            'roles' => array_map(
                static fn (UserRole $role): array => [
                    'value' => $role->value,
                    'label' => $role->label(),
                ],
                [
                    UserRole::Gudang,
                    UserRole::Produksi,
                ],
            ),
            'status' => is_string($request->session()->get('status'))
                ? $request->session()->get('status')
                : null,
        ]);
    }

    /**
     * Simpan pengajuan akun staf baru dengan status menunggu persetujuan Admin.
     */
    public function store(StoreAccountRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        AccountRequest::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'requested_role' => $validated['requested_role'],
            'phone' => $validated['phone'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => AccountRequestStatus::Diajukan,
        ]);

        return redirect()
            ->route('account-request.create')
            ->with('status', 'Pengajuan akun staf berhasil dikirim. Admin FoodFlow akan meninjau permohonan dan mengaktifkan akun Anda.');
    }
}
