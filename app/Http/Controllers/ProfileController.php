<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\TotpService;
use App\Services\UserSessionRevocationService;
use BackedEnum;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(public TotpService $totp) {}

    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $roleValue = $user->role instanceof BackedEnum ? (string) $user->role->value : (string) $user->role;
        $roleLabel = [
            'super_admin' => 'Super Admin (Pemilik)',
            'admin' => 'Admin Operasional',
            'gudang' => 'Staf Gudang & Pengiriman',
            'customer' => 'Portal Rumah Sakit',
        ][$roleValue] ?? ucfirst($roleValue);

        $canUseTwoFactor = $user->canUseTwoFactor();
        $formattedSecret = null;
        $provisioningUri = null;
        $remainingRecoveryCodes = 0;
        $twoFactorStatus = null;
        $recoveryCodes = [];

        if ($canUseTwoFactor) {
            if ($user->hasPendingTwoFactorSetup()) {
                $secret = (string) $user->two_factor_secret;
                $formattedSecret = $this->totp->formatSecret($secret);
                $provisioningUri = $this->totp->getProvisioningUri($user, $secret);
            }

            $remainingRecoveryCodes = is_array($user->two_factor_recovery_codes)
                ? count($user->two_factor_recovery_codes)
                : 0;

            $sessionTwoFactorStatus = $request->session()->get('two_factor_status');
            $twoFactorStatus = is_string($sessionTwoFactorStatus) ? $sessionTwoFactorStatus : null;

            $sessionCodes = $request->session()->get('two_factor_recovery_codes');
            if (is_array($sessionCodes)) {
                $recoveryCodes = array_values(array_map('strval', $sessionCodes));
            }
        }

        return Inertia::render('Profile/Edit', [
            'profileUser' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $roleValue,
                'roleLabel' => $roleLabel,
                'emailVerified' => $user->hasVerifiedEmail(),
                'mustVerifyEmail' => $user instanceof MustVerifyEmail,
                'canDeleteAccount' => $user->isSuperAdmin(),
                'canViewUsers' => $user->isSuperAdmin() && Route::has('admin.users.index'),
            ],
            'status' => is_string($request->session()->get('status'))
                ? $request->session()->get('status')
                : null,
            'twoFactor' => [
                'canUse' => $canUseTwoFactor,
                'enabled' => $canUseTwoFactor && $user->hasTwoFactorEnabled(),
                'pending' => $canUseTwoFactor && $user->hasPendingTwoFactorSetup(),
                'confirmedAtFormatted' => $canUseTwoFactor && $user->two_factor_confirmed_at
                    ? $user->two_factor_confirmed_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i')
                    : null,
                'formattedSecret' => $formattedSecret,
                'provisioningUri' => $provisioningUri,
                'remainingRecoveryCodes' => $remainingRecoveryCodes,
                'status' => $twoFactorStatus,
                'recoveryCodes' => $recoveryCodes,
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
            $user->google_id = null;
            $user->avatar = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request, UserSessionRevocationService $revocation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat menghapus akun sendiri.');

        $request->validateWithBag('userDeletion', [
            'password' => ['bail', 'required', 'string', 'current_password'],
        ]);

        DB::transaction(function () use ($user, $revocation): void {
            $adminIds = User::notArchived()
                ->where('role', UserRole::SuperAdmin)
                ->where('status', UserStatus::Aktif)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            abort_unless($adminIds->contains($user->id), 403);
            if ($adminIds->count() < 2) {
                throw ValidationException::withMessages([
                    'password' => 'Akun Super Admin aktif terakhir tidak dapat dihapus.',
                ])->errorBag('userDeletion');
            }

            $user->update(['status' => UserStatus::TidakAktif]);
            $revocation->revokeAll($user);
            $user->delete();
        });

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return Redirect::route('welcome');
    }
}
