<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Login API dan penerbitan Personal Access Token Sanctum untuk PT MAS & integrasi SIMRS.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', Str::lower(trim($credentials['email'])))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'message' => 'Kredensial tidak valid.',
            ], 401);
        }

        if (! $user->isActive()) {
            return response()->json([
                'message' => 'Akun dinonaktifkan oleh administrator.',
            ], 403);
        }

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Akun dengan autentikasi dua faktor (2FA) tidak dapat login API hanya dengan kata sandi.',
            ], 403);
        }

        if ($user->isCustomer()) {
            if (! $user->customer?->is_active) {
                return response()->json(['message' => 'Profil rumah sakit tidak tersedia atau nonaktif.'], 403);
            }

            $abilities = ['supply-orders:create'];
        } elseif ($user->isSuperAdmin()) {
            $abilities = ['ingredients:read', 'ingredients:write', 'stocks:adjust', 'supply-orders:create'];
        } elseif ($user->isOperationalAdminOnly()) {
            $abilities = ['ingredients:read', 'ingredients:write', 'supply-orders:create'];
        } else {
            $abilities = ['ingredients:read', 'stocks:adjust'];
        }

        $token = $user->createToken(
            'api-token',
            $abilities,
            now()->addDay()
        )->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => now()->addDay()->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }
}
