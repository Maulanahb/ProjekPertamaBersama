<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\NavigationMenuService;
use BackedEnum;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * Root template terpisah khusus Inertia agar tidak memuat app.js / Alpine.js.
     *
     * @var string
     */
    protected $rootView = 'inertia';

    public function __construct(
        private readonly NavigationMenuService $navigationMenuService,
    ) {}

    /**
     * Web Crypto API (crypto.subtle) hanya tersedia pada secure context (HTTPS atau loopback).
     * Mengaktifkan encryptHistory di HTTP non-loopback (mis. http://foodflow.test) dapat membuat
     * antrean history Inertia v3 menggantung permanen dan memblokir navigasi SPA.
     */
    public static function supportsHistoryEncryption(Request $request): bool
    {
        return $request->isSecure()
            || in_array(strtolower($request->getHost()), ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Tangani request Inertia termasuk enkripsi history untuk sesi terautentikasi & 2FA.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            ($request->user() !== null || $request->routeIs('two-factor.*'))
            && self::supportsHistoryEncryption($request)
        ) {
            Inertia::encryptHistory();
        }

        return parent::handle($request, $next);
    }

    /**
     * Tentukan asset version saat ini.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Shared props default yang dikirim ke setiap halaman Inertia.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn (): array => $this->resolveAuth($request->user()),
            'app' => fn (): array => $this->resolveAppMetadata($request->user()),
            'navigation' => fn (): array => $this->navigationMenuService->forUser($request->user(), $request),
            'navBadges' => match (true) {
                $request->user() === null || $request->user()->isCustomer() => [],
                $request->user()->isGudang() => fn (): array => $this->navigationMenuService->pendingBadgesForUser($request->user()),
                default => Inertia::defer(
                    fn (): array => $this->navigationMenuService->pendingBadgesForUser($request->user()),
                    'nav-badges',
                ),
            },
            'flash' => fn (): array => $this->resolveFlash($request),
            'migratedRoutes' => fn (): array => array_values((array) config('inertia_migration.migrated_routes', [])),
        ];
    }

    /**
     * Serialisasi eksplisit profil user & izin agar tidak pernah membocorkan secret 2FA atau token.
     *
     * @return array{
     *     user: array{
     *         id: int,
     *         name: string,
     *         email: string,
     *         role: string,
     *         roleLabel: string,
     *         customerId: int|null,
     *         initial: string,
     *         initials: string
     *     }|null,
     *     permissions: array<string, bool>
     * }
     */
    private function resolveAuth(?User $user): array
    {
        if (! $user instanceof User) {
            return [
                'user' => null,
                'permissions' => [],
            ];
        }

        $roleValue = $user->role instanceof BackedEnum ? (string) $user->role->value : (string) $user->role;
        $roleLabel = [
            'super_admin' => 'Super Admin (Pemilik)',
            'admin' => 'Admin Operasional',
            'gudang' => 'Staf Gudang',
            'customer' => 'Portal RS',
        ][$roleValue] ?? ucfirst($roleValue);

        $words = preg_split('/\s+/', trim($user->name)) ?: [];
        $initials = collect($words)
            ->filter(static fn (string $word): bool => $word !== '')
            ->take(2)
            ->map(static fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->join('');

        $isSuperAdmin = $user->isSuperAdmin();
        $isAdmin = $user->isAdmin();
        $isGudang = $user->isGudang();
        $isCustomer = $user->isCustomer();
        $canAccessWarehouse = $user->canAccessWarehouse();

        return [
            'user' => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $roleValue,
                'roleLabel' => $roleLabel,
                'customerId' => $user->customer_id,
                'initial' => Str::upper(Str::substr($user->name, 0, 1)),
                'initials' => $initials !== '' ? $initials : Str::upper(Str::substr($user->name, 0, 1)),
            ],
            'permissions' => [
                'warehouse.access' => $canAccessWarehouse,
                'ptmas.intake.manage' => $isAdmin,
                'ptmas.orders.view' => $isAdmin || $isGudang,
                'ptmas.orders.fulfill' => $canAccessWarehouse,
                'ptmas.invoices.manage' => $isAdmin,
                'ptmas.invoices.mark_paid' => $isSuperAdmin,
                'ptmas.margin.view' => $isSuperAdmin,
                'ptmas.prices.manage' => $isAdmin,
                'ptmas.prices.publish' => $isSuperAdmin,
                'ptmas.market_price.input' => $user->canInputMarketPrice(),
                'portal.access' => $isCustomer,
                'customers.view' => $isAdmin,
                'customers.create' => $isAdmin,
                'customers.update' => $isAdmin,
                'customers.toggle' => $isAdmin,
                'customers.delete' => $isAdmin,
                'suppliers.view' => $canAccessWarehouse,
                'suppliers.manage' => $isSuperAdmin,
                'ingredients.view' => $isAdmin || $isGudang,
                'ingredients.manage' => $isAdmin,
                'ingredients.stock.view' => $canAccessWarehouse,
                'ingredients.buy_price.view' => $isSuperAdmin,
                'admin.users.manage' => $isSuperAdmin,
                'purchase-orders.view' => $isSuperAdmin,
                'purchase-orders.manage' => $isSuperAdmin,
                'material-receipts.view' => $canAccessWarehouse,
                'material-receipts.create' => $canAccessWarehouse,
                'material-receipts.confirm' => $canAccessWarehouse,
                'material-receipts.edit' => $isSuperAdmin,
                'stock-cards.view' => $canAccessWarehouse,
                'stock-adjustments.create' => $canAccessWarehouse,
                'profile.edit' => Route::has('profile.edit'),
            ],
        ];
    }

    /**
     * Metadata aplikasi & tanggal operasional Indonesia untuk Topbar.
     *
     * @return array{
     *     name: string,
     *     locale: string,
     *     timezone: string,
     *     operationalDate: string,
     *     operationalDateShort: string,
     *     dashboardRoute: string|null,
     *     logoUrl: string|null
     * }
     */
    private function resolveAppMetadata(?User $user): array
    {
        $now = now()->locale('id');

        return [
            'name' => 'PT MAS Supply',
            'locale' => app()->getLocale(),
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
            'operationalDate' => $now->translatedFormat('l, d F Y'),
            'operationalDateShort' => $now->translatedFormat('d M Y'),
            'dashboardRoute' => $user instanceof User ? $user->getDashboardRoute() : null,
            'logoUrl' => null,
        ];
    }

    /**
     * Flash message umum lintas halaman.
     *
     * @return array{
     *     success: string|null,
     *     warning: string|null,
     *     error: string|null,
     *     info: string|null,
     *     status: string|null
     * }
     */
    private function resolveFlash(Request $request): array
    {
        if (! $request->hasSession()) {
            return [
                'success' => null,
                'warning' => null,
                'error' => null,
                'info' => null,
                'status' => null,
            ];
        }

        $session = $request->session();

        return [
            'success' => is_string($session->get('success')) ? $session->get('success') : null,
            'warning' => is_string($session->get('warning')) ? $session->get('warning') : null,
            'error' => is_string($session->get('error'))
                ? $session->get('error')
                : (is_string($session->get('danger')) ? $session->get('danger') : null),
            'info' => is_string($session->get('info')) ? $session->get('info') : null,
            'status' => is_string($session->get('status')) ? $session->get('status') : null,
        ];
    }
}
