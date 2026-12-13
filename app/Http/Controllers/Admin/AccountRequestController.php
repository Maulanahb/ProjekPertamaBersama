<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountRequestStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveAccountRequest;
use App\Models\AccountRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AccountRequestController extends Controller
{
    /**
     * Tampilkan daftar permohonan pembuatan akun staf operasional.
     */
    public function index(Request $request): View
    {
        $statusFilter = $request->filled('status') ? (string) $request->string('status') : '';
        $search = $request->filled('search') ? (string) $request->string('search')->trim() : '';

        $baseQuery = AccountRequest::query()
            ->select([
                'id',
                'name',
                'email',
                'requested_role',
                'phone',
                'notes',
                'status',
                'processed_by',
                'admin_notes',
                'processed_at',
                'created_at',
            ])
            ->with('processor:id,name')
            ->latest();

        if ($statusFilter !== '' || $search !== '') {
            if ($statusFilter !== '') {
                $baseQuery->where('status', $statusFilter);
            }

            if ($search !== '') {
                $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $baseQuery->where(function ($q) use ($search, $like): void {
                    $q->where('name', $like, "%{$search}%")
                        ->orWhere('email', $like, "%{$search}%")
                        ->orWhere('phone', $like, "%{$search}%");
                });
            }

            $requests = $baseQuery->paginate(10)->withQueryString();

            $pendingCount = ($statusFilter === AccountRequestStatus::Diajukan->value && $search === '')
                ? $requests->total()
                : AccountRequest::where('status', AccountRequestStatus::Diajukan)->count();
        } else {
            $perPage = 10;
            $page = Paginator::resolveCurrentPage();

            $stats = AccountRequest::query()
                ->selectRaw(
                    'COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count',
                    [AccountRequestStatus::Diajukan->value]
                )
                ->first();

            $totalCount = (int) ($stats->total_count ?? 0);
            $pendingCount = (int) ($stats->pending_count ?? 0);

            $items = $totalCount > 0
                ? $baseQuery->forPage($page, $perPage)->get()
                : collect();

            $requests = new LengthAwarePaginator(
                $items,
                $totalCount,
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
        }

        return view('admin.account-requests.index', [
            'requests' => $requests,
            'statuses' => AccountRequestStatus::cases(),
            'roles' => UserRole::cases(),
            'pendingCount' => $pendingCount,
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    /**
     * Setujui pengajuan dan buat akun staf aktif pada sistem.
     */
    public function approve(ApproveAccountRequest $request, AccountRequest $accountRequest): RedirectResponse
    {
        if (! $accountRequest->isPending()) {
            return redirect()
                ->route('admin.account-requests.index')
                ->with('error', 'Pengajuan akun ini sudah pernah diproses sebelumnya.');
        }

        $normalizedEmail = Str::lower($accountRequest->email);

        if (User::where('email', $normalizedEmail)->exists()) {
            return redirect()
                ->route('admin.account-requests.index')
                ->with('error', "Email {$normalizedEmail} sudah terdaftar pada data pengguna sistem.");
        }

        $validated = $request->validated();
        $isGoogleOnly = ($validated['auth_mode'] ?? 'hybrid') === 'google_only';
        $rawPassword = $isGoogleOnly ? Str::password(32) : $validated['password'];
        $defaultAdminNote = $isGoogleOnly
            ? 'Akun staf diaktifkan dengan mode Google SSO oleh Admin.'
            : 'Akun staf telah dibuat dan diaktifkan oleh Admin.';

        DB::transaction(function () use ($accountRequest, $normalizedEmail, $validated, $request, $rawPassword, $defaultAdminNote): void {
            User::create([
                'name' => $accountRequest->name,
                'email' => $normalizedEmail,
                'password' => Hash::make($rawPassword),
                'role' => $validated['role'],
                'status' => UserStatus::Aktif,
            ]);

            $accountRequest->update([
                'status' => AccountRequestStatus::Disetujui,
                'processed_by' => $request->user()->id,
                'admin_notes' => $validated['notes'] ?: $defaultAdminNote,
                'processed_at' => now(),
            ]);
        });

        $successMessage = $isGoogleOnly
            ? "Pengajuan akun Google SSO untuk {$accountRequest->name} ({$normalizedEmail}) berhasil disetujui. Staf dapat langsung masuk memakai tombol Masuk dengan Google."
            : "Pengajuan akun untuk {$accountRequest->name} ({$normalizedEmail}) berhasil disetujui dan diaktifkan.";

        return redirect()
            ->route('admin.account-requests.index')
            ->with('status', $successMessage);
    }

    /**
     * Tolak permohonan pembuatan akun staf dengan catatan Admin.
     */
    public function reject(Request $request, AccountRequest $accountRequest): RedirectResponse
    {
        if (! $accountRequest->isPending()) {
            return redirect()
                ->route('admin.account-requests.index')
                ->with('error', 'Pengajuan akun ini sudah pernah diproses sebelumnya.');
        }

        $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $accountRequest->update([
            'status' => AccountRequestStatus::Ditolak,
            'processed_by' => $request->user()->id,
            'admin_notes' => $request->input('notes') ?: 'Pengajuan akun belum dapat disetujui oleh Admin.',
            'processed_at' => now(),
        ]);

        return redirect()
            ->route('admin.account-requests.index')
            ->with('status', "Pengajuan akun untuk {$accountRequest->email} telah ditolak.");
    }
}
