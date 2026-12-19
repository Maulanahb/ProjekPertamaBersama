<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\PasswordNotContainingEmail;
use App\Services\UserSessionRevocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request, UserSessionRevocationService $revocation): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'password' => [
                'required',
                Password::defaults(),
                new PasswordNotContainingEmail($request->user()?->email),
                'confirmed',
            ],
        ]);

        DB::transaction(function () use ($request, $validated, $revocation): void {
            $user = $request->user();
            $user->update(['password' => Hash::make($validated['password'])]);
            $revocation->revokeAll($user, $request->session()->getId());
        });
        $request->session()->regenerate(true);

        return back()->with('status', 'password-updated');
    }
}
