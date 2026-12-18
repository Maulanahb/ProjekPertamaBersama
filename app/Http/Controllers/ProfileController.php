<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\TotpService;
use BackedEnum;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Route;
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
            'admin' => 'Admin & Owner PT MAS',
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
                'canDeleteAccount' => $roleValue === 'admin',
                'canViewUsers' => Route::has('admin.users.index'),
            ],
            'status' => is_string($request->session()->get('status'))
                ? $request->session()->get('status')
                : null,
            'twoFactor' => [
                'canUse' => $canUseTwoFactor,
                'enabled' => $canUseTwoFactor && $user->hasTwoFactorEnabled(),
                'pending' => $canUseTwoFactor && $user->hasPendingTwoFactorSetup(),
                'confirmedAtFormatted' => $canUseTwoFactor && $user->two_factor_confirmed_at
                    ? $user->two_factor_confirmed_at->timezone('Asia/Jakarta')->format('d M Y, H:i')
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
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
