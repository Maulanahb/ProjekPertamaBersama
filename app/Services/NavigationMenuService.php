<?php

namespace App\Services;

use App\Enums\AccountRequestStatus;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PasswordResetStatus;
use App\Models\User;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class NavigationMenuService
{
    /**
     * Susun struktur menu navigasi sidebar berdasarkan role user dari config/menu.php.
     *
     * @return array{
     *     isDropdownRole: bool,
     *     groups: list<array{
     *         title: string,
     *         isDropdown: bool,
     *         active: bool,
     *         items: list<array{
     *             label: string,
     *             icon: string,
     *             routeName: string|null,
     *             href: string|null,
     *             active: bool,
     *             available: bool,
     *             isInertia: bool
     *         }>
     *     }>
     * }
     */
    public function forUser(?User $user, Request $request): array
    {
        if (! $user instanceof User) {
            return [
                'isDropdownRole' => false,
                'groups' => [],
            ];
        }

        $role = $user->role instanceof BackedEnum ? (string) $user->role->value : (string) $user->role;
        $rawGroups = config("menu.{$role}", []);

        if (! is_array($rawGroups)) {
            $rawGroups = [];
        }

        $totalMenuItems = collect($rawGroups)->sum(
            static fn (array $group): int => count($group['items'] ?? [])
        );
        $isDropdownRole = $totalMenuItems > 6;

        /** @var list<string> $migratedRoutes */
        $migratedRoutes = config('inertia_migration.migrated_routes', []);
        $dashboardRoute = $user->getDashboardRoute();

        $groups = [];

        foreach ($rawGroups as $group) {
            $title = (string) ($group['title'] ?? '');
            $items = [];
            $groupActive = false;

            foreach (($group['items'] ?? []) as $rawItem) {
                $resolvedRoute = $this->resolveFirstRoute($rawItem['route'] ?? []);
                $active = $this->isRouteActive($resolvedRoute, $dashboardRoute, $request);

                if ($active) {
                    $groupActive = true;
                }

                $items[] = [
                    'label' => (string) ($rawItem['label'] ?? ''),
                    'icon' => (string) ($rawItem['icon'] ?? 'grid'),
                    'routeName' => $resolvedRoute,
                    'href' => $resolvedRoute !== null ? route($resolvedRoute) : null,
                    'active' => $active,
                    'available' => $resolvedRoute !== null,
                    'isInertia' => $resolvedRoute !== null && in_array($resolvedRoute, $migratedRoutes, true),
                ];
            }

            $groups[] = [
                'title' => $title,
                'isDropdown' => $isDropdownRole && $title !== 'Utama',
                'active' => $groupActive,
                'items' => $items,
            ];
        }

        return [
            'isDropdownRole' => $isDropdownRole,
            'groups' => $groups,
        ];
    }

    /**
     * Hitung ringkasan badge pending untuk sidebar tiap role dalam satu query konsolidasi.
     * Dimuat via Inertia::defer() agar tidak menambah beban query render awal halaman.
     *
     * @return array<string, int>
     */
    public function pendingBadgesForUser(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $role = $user->role instanceof BackedEnum ? (string) $user->role->value : (string) $user->role;

        if ($role === 'owner') {
            return [];
        }

        $receiptPendingVals = MaterialReceiptStatus::pendingValues();
        $receiptPendingIn = implode(',', array_fill(0, count($receiptPendingVals), '?'));
        $requestPendingVals = [
            'pending',
            'approved_waiting_delivery',
            'partially_fulfilled',
            'submitted',
            'requested',
            'menunggu',
        ];
        $requestPendingIn = implode(',', array_fill(0, count($requestPendingVals), '?'));

        if ($role === 'admin') {
            $row = DB::selectOne(
                "SELECT
                    (SELECT COUNT(*) FROM account_requests WHERE status = ?) AS account_requests,
                    (SELECT COUNT(*) FROM password_reset_requests WHERE status = ?) AS password_resets,
                    (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS material_receipts,
                    (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS low_ingredients",
                array_merge(
                    [AccountRequestStatus::Diajukan->value, PasswordResetStatus::Diajukan->value],
                    $receiptPendingVals,
                    [true],
                ),
            );

            return array_filter([
                'admin.account-requests.index' => (int) ($row->account_requests ?? 0),
                'admin.password-resets.index' => (int) ($row->password_resets ?? 0),
                'material-receipts.index' => (int) ($row->material_receipts ?? 0),
                'ingredients.index' => (int) ($row->low_ingredients ?? 0),
            ], static fn (int $count): bool => $count > 0);
        }

        if ($role === 'gudang') {
            $row = DB::selectOne(
                "SELECT
                    (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status IN ({$requestPendingIn})) AS material_requests,
                    (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS material_receipts,
                    (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS low_ingredients",
                array_merge($requestPendingVals, $receiptPendingVals, [true]),
            );

            return array_filter([
                'material-requests.index' => (int) ($row->material_requests ?? 0),
                'material-receipts.index' => (int) ($row->material_receipts ?? 0),
                'ingredients.index' => (int) ($row->low_ingredients ?? 0),
            ], static fn (int $count): bool => $count > 0);
        }

        if ($role === 'produksi') {
            $row = DB::selectOne(
                "SELECT (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status IN ({$requestPendingIn})) AS material_requests",
                $requestPendingVals,
            );

            return array_filter([
                'material-requests.index' => (int) ($row->material_requests ?? 0),
            ], static fn (int $count): bool => $count > 0);
        }

        return [];
    }

    /**
     * Resolve nama route pertama yang terdaftar dari kandidat string atau array.
     *
     * @param  string|list<string>  $candidates
     */
    private function resolveFirstRoute(string|array $candidates): ?string
    {
        foreach ((array) $candidates as $name) {
            if (is_string($name) && Route::has($name)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Tentukan status aktif item menu mengikuti aturan sidebar.blade.php eksisting.
     */
    private function isRouteActive(?string $routeName, string $dashboardRoute, Request $request): bool
    {
        if ($routeName === null) {
            return false;
        }

        if ($routeName === 'dashboard') {
            return $request->routeIs('dashboard') || $request->routeIs($dashboardRoute);
        }

        if (! str_contains($routeName, '.')) {
            return $request->routeIs($routeName);
        }

        return $request->routeIs(Str::beforeLast($routeName, '.').'.*');
    }
}
