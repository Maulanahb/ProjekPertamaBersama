<?php

namespace App\Services;

use App\Models\User;
use BackedEnum;
use Illuminate\Http\Request;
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
