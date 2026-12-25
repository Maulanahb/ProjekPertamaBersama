<?php

namespace App\Http\Middleware;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\User;
use App\Services\NavigationMenuService;
use BackedEnum;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'adminFlowCounts' => fn (): ?array => ($request->user()?->isAdmin() && $this->isAdminFlowRoute($request))
                ? $this->resolveAdminFlowCounts()
                : null,
            'navBadges' => match (true) {
                $request->user() === null => [],
                $request->user()->isGudang() || $request->user()->isCustomer() => fn (): array => $this->navigationMenuService->pendingBadgesForUser($request->user()),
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
            'admin' => 'Admin & Pemilik',
            'gudang' => 'Staf Gudang',
            'customer' => 'Portal RS',
        ][$roleValue] ?? ucfirst($roleValue);

        $words = preg_split('/\s+/', trim($user->name)) ?: [];
        $initials = collect($words)
            ->filter(static fn (string $word): bool => $word !== '')
            ->take(2)
            ->map(static fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->join('');

        $isAdmin = $user->isAdmin();
        $isGudang = $user->isGudang();
        $isCustomer = $user->isCustomer();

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
                'ptmas.intake.manage' => $isAdmin,
                'ptmas.orders.view' => $isAdmin || $isGudang,
                'ptmas.orders.fulfill' => $isAdmin || $isGudang,
                'ptmas.invoices.manage' => $isAdmin,
                'ptmas.margin.view' => $isAdmin,
                'ptmas.prices.manage' => $isAdmin,
                'portal.access' => $isCustomer,
                'customers.view' => $isAdmin,
                'customers.create' => $isAdmin,
                'customers.update' => $isAdmin,
                'customers.toggle' => $isAdmin,
                'customers.delete' => $isAdmin,
                'suppliers.view' => $isAdmin || $isGudang,
                'suppliers.manage' => $isAdmin,
                'ingredients.view' => $isAdmin || $isGudang,
                'ingredients.manage' => $isAdmin,
                'admin.users.manage' => $isAdmin,
                'purchase-orders.view' => $isAdmin,
                'purchase-orders.manage' => $isAdmin,
                'material-receipts.view' => $isAdmin || $isGudang,
                'material-receipts.create' => $isAdmin,
                'material-receipts.confirm' => $isAdmin || $isGudang,
                'stock-cards.view' => $isAdmin || $isGudang,
                'stock-adjustments.create' => $isAdmin || $isGudang,
                'profile.edit' => Route::has('profile.edit'),
            ],
        ];
    }

    /**
     * Metadata aplikasi & tanggal operasional Indonesia untuk Topbar dan konteks angka alur.
     *
     * @return array{
     *     name: string,
     *     locale: string,
     *     timezone: string,
     *     operationalDate: string,
     *     operationalDateShort: string,
     *     operationalDateIso: string,
     *     operationalPeriod: string,
     *     operationalPeriodLabel: string,
     *     operationalPeriodFull: string,
     *     dashboardRoute: string|null,
     *     logoUrl: string|null
     * }
     */
    private function resolveAppMetadata(?User $user): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone)->locale('id');

        return [
            'name' => 'PT MAS Supply',
            'locale' => app()->getLocale(),
            'timezone' => $timezone,
            'operationalDate' => $now->translatedFormat('l, d F Y'),
            'operationalDateShort' => $now->translatedFormat('d M Y'),
            'operationalDateIso' => $now->toDateString(),
            'operationalPeriod' => $now->format('Y-m'),
            'operationalPeriodLabel' => $now->translatedFormat('M Y'),
            'operationalPeriodFull' => $now->translatedFormat('F Y'),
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

    private function isAdminFlowRoute(Request $request): bool
    {
        return $request->routeIs(
            'dashboard',
            'admin.dashboard',
            'admin.margin.*',
            'order-intakes.*',
            'shopping-list.*',
            'purchase-orders.*',
            'material-receipts.*',
            'stock-cards.*',
            'stock-adjustments.*',
            'supply-orders.*',
            'monthly-invoices.*',
        );
    }

    /**
     * Hitung ringkasan tugas tersisa pada tahap alur kerja Admin dalam satu query konsolidasi.
     * Setiap angka disamakan dengan cakupan default halaman tujuan.
     *
     * @return array{po_masuk: int, belanja: int, pembelian_vendor: int, penerimaan: int, timbang: int, nota: int, invoice: int}
     */
    private function resolveAdminFlowCounts(): array
    {
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $today = $now->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();
        $todayStart = $now->copy()->startOfDay()->toDateTimeString();
        $tomorrowStart = $now->copy()->addDay()->startOfDay()->toDateTimeString();
        $monthStartDate = $now->copy()->startOfMonth()->toDateString();
        $nextMonthStartDate = $now->copy()->startOfMonth()->addMonth()->toDateString();
        $monthStartTs = $now->copy()->startOfMonth()->startOfDay()->toDateTimeString();
        $nextMonthStartTs = $now->copy()->startOfMonth()->addMonth()->startOfDay()->toDateTimeString();
        $openPoStatuses = [
            PurchaseOrderStatus::Draft->value,
            PurchaseOrderStatus::Ordered->value,
            PurchaseOrderStatus::PartiallyReceived->value,
        ];
        $openPoIn = implode(',', array_fill(0, count($openPoStatuses), '?'));
        $receiptPendingVals = MaterialReceiptStatus::pendingValues();
        $receiptPendingIn = implode(',', array_fill(0, count($receiptPendingVals), '?'));

        $row = DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM order_intakes WHERE status = 'needs_review') AS po_masuk,
                (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status IN ('confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ?) AS belanja,
                (SELECT COUNT(*) FROM purchase_orders WHERE deleted_at IS NULL AND status IN ({$openPoIn})) AS pembelian_vendor,
                (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS penerimaan,
                (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status IN ('confirmed', 'preparing')) AS timbang,
                (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status = 'delivered' AND ((delivered_at IS NOT NULL AND delivered_at >= ? AND delivered_at < ?) OR (delivered_at IS NULL AND delivery_date >= ? AND delivery_date < ?))) AS nota,
                (SELECT COUNT(*) FROM supply_orders WHERE deleted_at IS NULL AND status = 'delivered' AND monthly_invoice_id IS NULL AND (billing_dispute_reason IS NULL OR TRIM(billing_dispute_reason) = '') AND EXISTS (SELECT 1 FROM customers WHERE customers.id = supply_orders.customer_id AND customers.deleted_at IS NULL AND customers.is_active = ?) AND ((delivered_at IS NOT NULL AND delivered_at >= ? AND delivered_at < ?) OR (delivered_at IS NULL AND delivery_date >= ? AND delivery_date < ?))) AS invoice",
            array_merge(
                [$today, $tomorrow],
                $openPoStatuses,
                $receiptPendingVals,
                [
                    $todayStart,
                    $tomorrowStart,
                    $today,
                    $tomorrow,
                    true,
                    $monthStartTs,
                    $nextMonthStartTs,
                    $monthStartDate,
                    $nextMonthStartDate,
                ],
            ),
        );

        return [
            'po_masuk' => (int) ($row->po_masuk ?? 0),
            'belanja' => (int) ($row->belanja ?? 0),
            'pembelian_vendor' => (int) ($row->pembelian_vendor ?? 0),
            'penerimaan' => (int) ($row->penerimaan ?? 0),
            'timbang' => (int) ($row->timbang ?? 0),
            'nota' => (int) ($row->nota ?? 0),
            'invoice' => (int) ($row->invoice ?? 0),
        ];
    }
}
