<?php

namespace App\Services;

use App\Enums\AccountRequestStatus;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PasswordResetStatus;
use App\Models\SupplyOrder;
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
        $isDropdownRole = $role !== 'admin' && $totalMenuItems > 8;

        /** @var list<string> $migratedRoutes */
        $migratedRoutes = config('inertia_migration.migrated_routes', []);
        $dashboardRoute = $user->getDashboardRoute();
        $currentBillingPeriod = now((string) config('app.timezone', 'Asia/Jakarta'))->format('Y-m');

        $groups = [];

        foreach ($rawGroups as $group) {
            $title = (string) ($group['title'] ?? '');
            $items = [];
            $groupActive = false;

            foreach (($group['items'] ?? []) as $rawItem) {
                $resolvedRoute = $this->resolveFirstRoute($rawItem['route'] ?? []);
                $query = is_array($rawItem['query'] ?? null) ? $rawItem['query'] : [];
                if ($resolvedRoute === 'monthly-invoices.index' && ! isset($query['billing_period'])) {
                    $query['billing_period'] = $currentBillingPeriod;
                }
                $active = $this->isRouteActive($resolvedRoute, $dashboardRoute, $request, $query);

                if ($active) {
                    $groupActive = true;
                }

                $badgeKey = array_key_exists('badgeKey', $rawItem)
                    ? $rawItem['badgeKey']
                    : $resolvedRoute;

                $items[] = [
                    'label' => (string) ($rawItem['label'] ?? ''),
                    'icon' => (string) ($rawItem['icon'] ?? 'grid'),
                    'routeName' => $resolvedRoute,
                    'badgeKey' => is_string($badgeKey) ? $badgeKey : null,
                    'href' => $resolvedRoute !== null ? route($resolvedRoute, $query) : null,
                    'active' => $active,
                    'available' => $resolvedRoute !== null,
                    'isInertia' => $resolvedRoute !== null && in_array($resolvedRoute, $migratedRoutes, true),
                ];
            }

            $groups[] = [
                'title' => $title,
                'isDropdown' => array_key_exists('collapsible', $group)
                    ? (bool) $group['collapsible']
                    : ($isDropdownRole && $title !== 'Utama'),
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

        if ($role === 'customer') {
            return [];
        }

        $receiptPendingVals = MaterialReceiptStatus::pendingValues();
        $receiptPendingIn = implode(',', array_fill(0, count($receiptPendingVals), '?'));
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $today = $now->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();

        if ($role === 'admin') {
            $todayStart = $now->copy()->startOfDay()->toDateTimeString();
            $tomorrowStart = $now->copy()->addDay()->startOfDay()->toDateTimeString();
            $monthStartDate = $now->copy()->startOfMonth()->toDateString();
            $nextMonthStartDate = $now->copy()->startOfMonth()->addMonth()->toDateString();
            $monthStartTs = $now->copy()->startOfMonth()->startOfDay()->toDateTimeString();
            $nextMonthStartTs = $now->copy()->startOfMonth()->addMonth()->startOfDay()->toDateTimeString();

            $row = DB::selectOne(
                "SELECT
                    (SELECT COUNT(*) FROM account_requests WHERE status = ?) AS account_requests,
                    (SELECT COUNT(*) FROM password_reset_requests WHERE status = ?) AS password_resets,
                    (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS material_receipts,
                    (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS low_ingredients,
                    (SELECT COUNT(*) FROM order_intakes WHERE status = 'needs_review') AS pending_intakes,
                    (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status IN ('confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ?) AS shopping_today,
                    (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status IN ('confirmed', 'preparing')) AS fulfillment_orders,
                    (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status = 'delivered' AND ((delivered_at IS NOT NULL AND delivered_at >= ? AND delivered_at < ?) OR (delivered_at IS NULL AND delivery_date >= ? AND delivery_date < ?))) AS nota_today,
                    (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status = 'delivered' AND monthly_invoice_id IS NULL AND (billing_dispute_reason IS NULL OR TRIM(billing_dispute_reason) = '') AND EXISTS (SELECT 1 FROM customers WHERE customers.id = supply_orders.customer_id AND customers.deleted_at IS NULL AND customers.is_active = ?) AND ((delivered_at IS NOT NULL AND delivered_at >= ? AND delivered_at < ?) OR (delivered_at IS NULL AND delivery_date >= ? AND delivery_date < ?))) AS unbilled_current_month",
                array_merge(
                    [AccountRequestStatus::Diajukan->value, PasswordResetStatus::Diajukan->value],
                    $receiptPendingVals,
                    [true, $today, $tomorrow, $todayStart, $tomorrowStart, $today, $tomorrow, true, $monthStartTs, $nextMonthStartTs, $monthStartDate, $nextMonthStartDate],
                ),
            );

            return array_filter([
                'admin.users.index' => (int) ($row->account_requests ?? 0) + (int) ($row->password_resets ?? 0),
                'admin.account-requests.index' => (int) ($row->account_requests ?? 0),
                'admin.password-resets.index' => (int) ($row->password_resets ?? 0),
                'material-receipts.index' => (int) ($row->material_receipts ?? 0),
                'ingredients.index' => (int) ($row->low_ingredients ?? 0),
                'order-intakes.index' => (int) ($row->pending_intakes ?? 0),
                'shopping-list.index' => (int) ($row->shopping_today ?? 0),
                'supply-orders.index' => (int) ($row->fulfillment_orders ?? 0),
                'supply-orders.nota' => (int) ($row->nota_today ?? 0),
                'monthly-invoices.index' => (int) ($row->unbilled_current_month ?? 0),
            ], static fn (int $count): bool => $count > 0);
        }

        if ($role === 'gudang') {
            $row = DB::selectOne(
                "SELECT
                    (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS material_receipts,
                    (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS low_ingredients,
                    (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status IN ('confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ?) AS shopping_today,
                    (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status IN ('confirmed', 'preparing')) AS fulfillment_orders",
                array_merge($receiptPendingVals, [true, $today, $tomorrow]),
            );

            return array_filter([
                'material-receipts.index' => (int) ($row->material_receipts ?? 0),
                'ingredients.index' => (int) ($row->low_ingredients ?? 0),
                'shopping-list.index' => (int) ($row->shopping_today ?? 0),
                'supply-orders.index' => (int) ($row->fulfillment_orders ?? 0),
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
     * Tentukan status aktif item menu.
     *
     * @param  array<string, string>  $query
     */
    private function isRouteActive(?string $routeName, string $dashboardRoute, Request $request, array $query = []): bool
    {
        if ($routeName === null) {
            return false;
        }

        if ($routeName === 'shopping-list.index') {
            if ($request->routeIs('shopping-list.*')) {
                return true;
            }
            if ($request->user()?->isAdmin()) {
                if ($request->routeIs('supply-orders.index') && $request->query('tab') === 'timbang') {
                    return true;
                }
                if ($request->routeIs('supply-orders.show')) {
                    $order = $request->route('supplyOrder');
                    if ($order instanceof SupplyOrder && in_array($order->status, ['confirmed', 'preparing'], true)) {
                        return true;
                    }
                }
            }

            return false;
        }

        if ($routeName === 'supply-orders.index' && isset($query['tab'])) {
            if ($query['tab'] === 'nota' && $request->routeIs('monthly-invoices.*')) {
                return true;
            }
            if ($request->routeIs('supply-orders.index')) {
                if ($query['tab'] === 'nota') {
                    return $request->query('tab') !== 'timbang';
                }

                return $request->query('tab') === $query['tab'];
            }
            if ($request->routeIs('supply-orders.show')) {
                $order = $request->route('supplyOrder');
                if ($order instanceof SupplyOrder) {
                    return $query['tab'] === 'nota'
                        ? $order->status === 'delivered'
                        : in_array($order->status, ['confirmed', 'preparing'], true);
                }
            }

            return false;
        }

        if ($routeName === 'admin.users.index') {
            return $request->routeIs('admin.users.*', 'customers.*', 'admin.account-requests.*', 'admin.password-resets.*');
        }

        if ($routeName === 'dashboard') {
            return $request->routeIs('dashboard')
                || $request->routeIs($dashboardRoute)
                || $request->routeIs('admin.margin.index');
        }

        if ($routeName === 'stock-cards.index') {
            return $request->routeIs('stock-cards.*', 'stock-adjustments.*');
        }

        if ($routeName === 'portal.dashboard' || $routeName === 'portal.catalog') {
            return $request->routeIs($routeName);
        }

        if ($routeName === 'portal.orders.create') {
            return $request->routeIs('portal.orders.create', 'portal.intakes.*');
        }

        if ($routeName === 'portal.orders.index') {
            return $request->routeIs('portal.orders.index', 'portal.orders.show');
        }

        if (! str_contains($routeName, '.')) {
            return $request->routeIs($routeName);
        }

        return $request->routeIs(Str::beforeLast($routeName, '.').'.*');
    }
}
