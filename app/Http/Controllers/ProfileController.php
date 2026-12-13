<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(public TotpService $totp) {}

    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $formattedSecret = null;
        $provisioningUri = null;

        if ($user->hasPendingTwoFactorSetup()) {
            $secret = (string) $user->two_factor_secret;
            $formattedSecret = $this->totp->formatSecret($secret);
            $provisioningUri = $this->totp->getProvisioningUri($user, $secret);
        }

        $remainingRecoveryCodes = is_array($user->two_factor_recovery_codes)
            ? count($user->two_factor_recovery_codes)
            : 0;

        return view('profile.edit', [
            'user' => $user,
            'twoFactorFormattedSecret' => $formattedSecret,
            'twoFactorProvisioningUri' => $provisioningUri,
            'twoFactorRemainingRecoveryCodes' => $remainingRecoveryCodes,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if ($user->isDemo()) {
            if (isset($validated['email']) && strcasecmp((string) $validated['email'], (string) $user->email) !== 0) {
                abort(403, 'Email akun demo tidak dapat diubah.');
            }

            $user->forceFill(['name' => $validated['name']])->save();

            return Redirect::route('profile.edit')->with('status', 'profile-updated');
        }

        $user->fill($validated);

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
