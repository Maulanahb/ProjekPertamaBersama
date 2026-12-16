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
     * Tangani request Inertia termasuk enkripsi history untuk sesi terautentikasi & 2FA.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null || $request->routeIs('two-factor.*')) {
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
            'navBadges' => Inertia::defer(
                fn (): array => $this->navigationMenuService->pendingBadgesForUser($request->user()),
                'nav-badges',
            ),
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
            'admin' => 'Admin',
            'gudang' => 'Staf Gudang',
            'produksi' => 'Staf Produksi',
            'owner' => 'Owner',
        ][$roleValue] ?? ucfirst($roleValue);

        $words = preg_split('/\s+/', trim($user->name)) ?: [];
        $initials = collect($words)
            ->filter(static fn (string $word): bool => $word !== '')
            ->take(2)
            ->map(static fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->join('');

        $isAdmin = $user->isAdmin();
        $isGudang = $user->isGudang();
        $isProduksi = $user->isProduksi();
        $isOwner = $user->isOwner();

        return [
            'user' => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $roleValue,
                'roleLabel' => $roleLabel,
                'initial' => Str::upper(Str::substr($user->name, 0, 1)),
                'initials' => $initials !== '' ? $initials : Str::upper(Str::substr($user->name, 0, 1)),
            ],
            'permissions' => [
                'customers.view' => $isAdmin,
                'customers.create' => $isAdmin,
                'customers.update' => $isAdmin,
                'customers.toggle' => $isAdmin,
                'customers.delete' => $isAdmin,
                'suppliers.view' => $isAdmin || $isGudang || $isOwner,
                'suppliers.manage' => $isAdmin,
                'ingredients.view' => $isAdmin || $isGudang || $isProduksi || $isOwner,
                'ingredients.manage' => $isAdmin || $isGudang,
                'products.view' => $isAdmin || $isGudang || $isProduksi || $isOwner,
                'products.manage' => $isProduksi,
                'admin.users.manage' => $isAdmin,
                'catering-orders.view' => $isAdmin || $isProduksi || $isGudang || $isOwner,
                'catering-orders.manage' => $isAdmin,
                'purchase-orders.view' => $isAdmin || $isGudang || $isOwner,
                'purchase-orders.manage' => $isAdmin || $isGudang,
                'material-receipts.view' => $isAdmin || $isGudang || $isOwner,
                'material-receipts.create' => $isAdmin,
                'material-receipts.confirm' => $isGudang,
                'stock-cards.view' => $isAdmin || $isGudang || $isOwner,
                'stock-adjustments.create' => $isGudang,
                'production-plans.view' => $isAdmin || $isProduksi || $isOwner,
                'production-plans.manage' => $isAdmin || $isProduksi,
                'production-plans.start-cooking' => $isProduksi,
                'material-requests.view' => $isAdmin || $isGudang || $isProduksi || $isOwner,
                'material-requests.create' => $isAdmin || $isProduksi,
                'material-requests.process' => $isAdmin || $isGudang,
                'productions.view' => $isAdmin || $isProduksi || $isOwner,
                'productions.manage' => $isProduksi,
                'material-usages.manage' => $isProduksi,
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
            'name' => (string) config('app.name', 'FoodFlow'),
            'locale' => app()->getLocale(),
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
            'operationalDate' => $now->translatedFormat('l, d F Y'),
            'operationalDateShort' => $now->translatedFormat('d M Y'),
            'dashboardRoute' => $user instanceof User ? $user->getDashboardRoute() : null,
            'logoUrl' => $this->resolveLogoUrl(),
        ];
    }

    /**
     * Flash message umum lintas halaman.
     * Sengaja TIDAK membaca google_notice / Cache::pull() atau two_factor_recovery_codes secara global.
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

    /**
     * Cari file logo brand pada public/images mengikuti brand-logo.blade.php.
     */
    private function resolveLogoUrl(): ?string
    {
        static $resolvedFile = false;

        if ($resolvedFile === false) {
            $resolvedFile = null;
            $dir = public_path('images');
            $names = is_dir($dir) ? array_map('basename', glob($dir.'/*') ?: []) : [];

            foreach (['svg', 'webp', 'png', 'jpg', 'jpeg'] as $ext) {
                foreach ($names as $name) {
                    if (strtolower($name) === 'logo.'.$ext) {
                        $resolvedFile = $name;

                        break 2;
                    }
                }
            }
        }

        return is_string($resolvedFile) ? asset('images/'.$resolvedFile) : null;
    }
}
