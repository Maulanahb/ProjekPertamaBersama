<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountRequestStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveAccountRequest;
use App\Models\AccountRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AccountRequestController extends Controller
{
    private const ALREADY_PROCESSED_MESSAGE = 'Pengajuan akun ini sudah pernah diproses sebelumnya.';

    /**
     * Tampilkan daftar permohonan pembuatan akun staf operasional.
     */
    public function index(Request $request): InertiaResponse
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
                $baseQuery->where(function (Builder $q) use ($search, $like): void {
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

        return Inertia::render('Admin/AccountRequests/Index', [
            'requests' => $requests->through(fn (AccountRequest $item): array => [
                ...$item->only(['id', 'name', 'email', 'phone', 'notes']),
                'requested_role' => $item->requested_role->value,
                'status' => $item->status->value,
                'is_pending' => $item->isPending(),
                'created_at_formatted' => $item->created_at->locale('id')->translatedFormat('d M Y, H:i'),
                'created_at_relative' => $item->created_at->locale('id')->diffForHumans(),
                'processor_name' => $item->processor?->name,
                'processed_at_formatted' => $item->processed_at?->locale('id')->translatedFormat('d M Y, H:i'),
                'admin_notes' => $item->admin_notes,
            ]),
            'statuses' => collect(AccountRequestStatus::cases())->mapWithKeys(fn (AccountRequestStatus $option): array => [$option->value => $option->label()]),
            'roles' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $option): array => [$option->value => $option->label()]),
            'pendingCount' => $pendingCount,
            'filters' => ['status' => $statusFilter, 'search' => $search],
        ]);
    }

    /**
     * Setujui pengajuan dan buat akun staf aktif pada sistem.
     */
    public function approve(ApproveAccountRequest $request, AccountRequest $accountRequest): RedirectResponse
    {
        $validated = $request->validated();
        $isGoogleOnly = ($validated['auth_mode'] ?? 'hybrid') === 'google_only';
        $rawPassword = $isGoogleOnly ? Str::password(32) : (string) $validated['password'];
        $defaultAdminNote = $isGoogleOnly
            ? 'Akun staf diaktifkan dengan mode Google SSO oleh Admin.'
            : 'Akun staf telah dibuat dan diaktifkan oleh Admin.';
        $adminNotes = trim((string) ($validated['notes'] ?? ''));
        $normalizedEmail = Str::lower(trim($accountRequest->email));
        $applicantName = $accountRequest->name;

        try {
            $error = DB::transaction(function () use (
                $accountRequest,
                &$normalizedEmail,
                &$applicantName,
                $validated,
                $request,
                $rawPassword,
                $adminNotes,
                $defaultAdminNote
            ): ?string {
                $locked = AccountRequest::query()->lockForUpdate()->findOrFail($accountRequest->id);

                if (! $locked->isPending()) {
                    return self::ALREADY_PROCESSED_MESSAGE;
                }

                $normalizedEmail = Str::lower(trim($locked->email));
                $applicantName = $locked->name;

                $emailExists = User::withTrashed()
                    ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->lockForUpdate()
                    ->first(['id']) !== null;

                if ($emailExists) {
                    return "Email {$normalizedEmail} sudah terdaftar pada data pengguna sistem.";
                }

                $updated = AccountRequest::query()
                    ->whereKey($locked->id)
                    ->where('status', AccountRequestStatus::Diajukan->value)
                    ->update([
                        'status' => AccountRequestStatus::Disetujui->value,
                        'processed_by' => $request->user()->id,
                        'admin_notes' => $adminNotes !== '' ? $adminNotes : $defaultAdminNote,
                        'processed_at' => now(),
                    ]);

                if ($updated === 0) {
                    return self::ALREADY_PROCESSED_MESSAGE;
                }

                User::create([
                    'name' => $locked->name,
                    'email' => $normalizedEmail,
                    'password' => Hash::make($rawPassword),
                    'role' => $validated['role'],
                    'status' => UserStatus::Aktif,
                ]);

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            return redirect()
                ->route('admin.account-requests.index')
                ->with('error', "Email {$normalizedEmail} sudah terdaftar pada data pengguna sistem.");
        }

        if ($error !== null) {
            return redirect()
                ->route('admin.account-requests.index')
                ->with('error', $error);
        }

        $successMessage = $isGoogleOnly
            ? "Pengajuan akun Google SSO untuk {$applicantName} ({$normalizedEmail}) berhasil disetujui. Staf dapat langsung masuk memakai tombol Masuk dengan Google."
            : "Pengajuan akun untuk {$applicantName} ({$normalizedEmail}) berhasil disetujui dan diaktifkan.";

        return redirect()
            ->route('admin.account-requests.index')
            ->with('status', $successMessage);
    }

    /**
     * Tolak permohonan pembuatan akun staf dengan catatan Admin.
     */
    public function reject(Request $request, AccountRequest $accountRequest): RedirectResponse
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

        $adminNotes = trim((string) ($validated['notes'] ?? ''));

        $result = DB::transaction(function () use ($accountRequest, $request, $adminNotes): array {
            $locked = AccountRequest::query()->lockForUpdate()->findOrFail($accountRequest->id);

            if (! $locked->isPending()) {
                return ['error' => self::ALREADY_PROCESSED_MESSAGE];
            }

            $updated = AccountRequest::query()
                ->whereKey($locked->id)
                ->where('status', AccountRequestStatus::Diajukan->value)
                ->update([
                    'status' => AccountRequestStatus::Ditolak->value,
                    'processed_by' => $request->user()->id,
                    'admin_notes' => $adminNotes !== '' ? $adminNotes : 'Pengajuan akun belum dapat disetujui oleh Admin.',
                    'processed_at' => now(),
                ]);

            if ($updated === 0) {
                return ['error' => self::ALREADY_PROCESSED_MESSAGE];
            }

            return ['email' => $locked->email];
        });

        if (isset($result['error'])) {
            return redirect()
                ->route('admin.account-requests.index')
                ->with('error', $result['error']);
        }

        return redirect()
            ->route('admin.account-requests.index')
            ->with('status', "Pengajuan akun untuk {$result['email']} telah ditolak.");
    }
}
