<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\SwitchDemoRoleRequest;
use App\Services\DemoRoleSwitcherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DemoRoleSwitcherController extends Controller
{
    public function __construct(
        private readonly DemoRoleSwitcherService $switcher
    ) {}

    /**
     * Pindahkan akun demo aktif ke peran demo tujuan (POST /demo/switch-role).
     */
    public function switch(SwitchDemoRoleRequest $request): RedirectResponse
    {
        if (! $this->switcher->isEnabled()) {
            abort(403, 'Fitur Demo Role Switcher sedang dinonaktifkan.');
        }

        if (! $this->switcher->canUseSwitcher($request->user(), $request)) {
            abort(403, 'Anda tidak memiliki izin menggunakan Demo Role Switcher.');
        }

        $targetRole = UserRole::from((string) $request->validated('role'));
        $result = $this->switcher->switchToRole($request, $targetRole);

        if (! $result['ok']) {
            return redirect()
                ->route($request->user()->getDashboardRoute())
                ->with('error', $result['message']);
        }

        return redirect()
            ->route($result['user']->getDashboardRoute())
            ->with('success', $result['message']);
    }

    /**
     * Kembalikan sesi switcher ke akun Demo Admin awal (POST /demo/switch-role/return).
     */
    public function returnToOriginal(Request $request): RedirectResponse
    {
        if (! $this->switcher->isEnabled()) {
            abort(403, 'Fitur Demo Role Switcher sedang dinonaktifkan.');
        }

        if (! $this->switcher->hasActiveSession($request)) {
            abort(403, 'Tidak ada sesi Demo Role Switcher yang aktif.');
        }

        $result = $this->switcher->returnToOriginal($request);

        if (! $result['ok']) {
            return redirect()
                ->route($request->user()->getDashboardRoute())
                ->with('error', $result['message']);
        }

        return redirect()
            ->route($result['user']->getDashboardRoute())
            ->with('success', $result['message']);
    }
}
