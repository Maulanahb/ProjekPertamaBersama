<?php

namespace Database\Seeders;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\IngredientStockTransaction;
use App\Models\MarketPriceNote;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Seeder demo pelengkap (non-destruktif & idempoten) untuk staging/develop dan local/testing.
 *
 * Aman dijalankan sesudah HerminaPilotSeeder (staging) maupun PtMasDemoSeeder (lokal)
 * tanpa menyentuh produksi dan tanpa menimpa akun, transaksi, kontrak, atau stok riil.
 */
class PtMasDemoSupplementSeeder extends Seeder
{
    public const string ORDER_PREFIX = 'SO-DEMO-SUP-';

    public const string NOTA_PREFIX = 'NT-DEMO-SUP-';

    public const string INTAKE_PREFIX = 'DEMO-SUP-PO-';

    public const string INVOICE_PREFIX = 'INV-DEMO-SUP-';

    public const string RECEIPT_PREFIX = 'RC-DEMO-SUP-';

    public const string PURCHASE_ORDER_PREFIX = 'PO-DEMO-SUP-';

    public const string NOTE_MARKER = '[Demo Rapat]';

    public const string EXPENSE_MARKER = '[Demo Rapat]';

    public const string PRICE_LOG_MARKER = '[Demo Rapat]';

    public const string SKU_MARKER = '[Demo Rapat]';

    /** @var list<string> */
    private const array PREFERRED_HERMINA_CODES = ['HTKP', 'HKPN', 'HPSN', 'HBBD'];

    /**
     * Katalog inti pelengkap (hanya dibuat jika SKU belum ada di database).
     *
     * @var array<string, array{name: string, unit: string, category: string, sell: float, cost: float}>
     */
    private const array CORE_CATALOG = [
        'ayam' => [
            'name' => 'ayam dada/paha',
            'unit' => 'kg',
            'category' => 'Hewani & Frozen',
            'sell' => 42500.0,
            'cost' => 34000.0,
        ],
        'tomat' => [
            'name' => 'tomat',
            'unit' => 'kg',
            'category' => 'Sayur & Buah',
            'sell' => 22000.0,
            'cost' => 18500.0,
        ],
        'tempe' => [
            'name' => 'tempe',
            'unit' => 'kg',
            'category' => 'Bahan Pokok & Kering',
            'sell' => 18000.0,
            'cost' => 14400.0,
        ],
        'telor' => [
            'name' => 'telor ayam',
            'unit' => 'kg',
            'category' => 'Hewani & Frozen',
            'sell' => 32000.0,
            'cost' => 26900.0,
        ],
        'cabe' => [
            'name' => 'cabe rawit merah',
            'unit' => 'kg',
            'category' => 'Bumbu & Rempah',
            'sell' => 90000.0,
            'cost' => 74700.0,
        ],
        'bawang_merah' => [
            'name' => 'bawang merah',
            'unit' => 'kg',
            'category' => 'Bumbu & Rempah',
            'sell' => 40000.0,
            'cost' => 32000.0,
        ],
        'sawi' => [
            'name' => 'sawi hijau',
            'unit' => 'kg',
            'category' => 'Sayur & Buah',
            'sell' => 23500.0,
            'cost' => 20700.0,
        ],
        'bawang_putih' => [
            'name' => 'bawang putih',
            'unit' => 'kg',
            'category' => 'Bumbu & Rempah',
            'sell' => 42000.0,
            'cost' => 34000.0,
        ],
    ];

    /**
     * SKU stok menipis opsional (hanya dibuat jika belum ada SKU aktif berstatus low-stock).
     *
     * @var list<array{name: string, unit: string, category: string, minimum_stock: float, current_stock: float, sell: float, cost: float}>
     */
    private const array LOW_STOCK_FALLBACK_SKUS = [
        [
            'name' => 'daun seledri lokal',
            'unit' => 'ikat',
            'category' => 'Sayur & Buah',
            'minimum_stock' => 15.0,
            'current_stock' => 4.0,
            'sell' => 6500.0,
            'cost' => 4500.0,
        ],
        [
            'name' => 'jahe merah segar',
            'unit' => 'kg',
            'category' => 'Bumbu & Rempah',
            'minimum_stock' => 10.0,
            'current_stock' => 3.0,
            'sell' => 36000.0,
            'cost' => 28000.0,
        ],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            throw new RuntimeException(
                'PtMasDemoSupplementSeeder hanya boleh dijalankan di environment local, testing, atau staging.'
            );
        }

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $today = $now->copy()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();
        $prevMonthStart = $monthStart->copy()->subMonth();
        $prevMonthEnd = $prevMonthStart->copy()->endOfMonth();
        $nextMonthStart = $monthStart->copy()->addMonth();
        $nextMonthEnd = $nextMonthStart->copy()->endOfMonth();

        DB::transaction(function () use (
            $tz,
            $now,
            $today,
            $monthStart,
            $monthEnd,
            $prevMonthStart,
            $prevMonthEnd,
            $nextMonthStart,
            $nextMonthEnd,
        ): void {
            $actors = $this->resolveActors();
            $customers = $this->resolveTargetCustomers();
            $suppliers = $this->ensureSuppliers();
            $coreItems = $this->ensureCoreIngredients();
            $this->ensureLowStockVisibility();

            $customerAccounts = $this->resolveCustomerAccounts($customers, $actors['admin']);
            $this->ensureGlobalAndDraftPricePeriods(
                customers: $customers,
                coreItems: $coreItems,
                owner: $actors['owner'],
                today: $today,
                monthStart: $monthStart,
                monthEnd: $monthEnd,
                prevMonthStart: $prevMonthStart,
                prevMonthEnd: $prevMonthEnd,
                nextMonthStart: $nextMonthStart,
                nextMonthEnd: $nextMonthEnd,
            );

            $customerMenus = $this->resolveCustomerPriceMenus($customers, $coreItems, $today);
            $prevCustomerMenus = $this->resolveCustomerPriceMenus($customers, $coreItems, $prevMonthStart, $customerMenus);

            $confirmedReceipts = $this->seedPurchaseReceipts(
                coreItems: $coreItems,
                suppliers: $suppliers,
                owner: $actors['owner'],
                gudang: $actors['gudang'],
                today: $today,
                prevMonthStart: $prevMonthStart,
                tz: $tz,
            );
            $this->seedPendingReceipts(
                coreItems: $coreItems,
                suppliers: $suppliers,
                owner: $actors['owner'],
                today: $today,
            );
            $this->seedMarketPriceNotes(
                coreItems: $coreItems,
                owner: $actors['owner'],
                today: $today,
                tz: $tz,
            );
            $this->seedIngredientPriceLogs(
                coreItems: $coreItems,
                owner: $actors['owner'],
                now: $now,
            );
            $this->seedVendorPurchaseOrders(
                coreItems: $coreItems,
                suppliers: $suppliers,
                owner: $actors['owner'],
                today: $today,
            );
            $this->seedReviewAndDraftIntakes(
                customers: $customers,
                customerAccounts: $customerAccounts,
                customerMenus: $customerMenus,
                now: $now,
                today: $today,
                monthStart: $monthStart,
            );

            $deliveredOrders = $this->seedOrdersAndInvoices(
                customers: $customers,
                customerAccounts: $customerAccounts,
                customerMenus: $customerMenus,
                prevCustomerMenus: $prevCustomerMenus,
                actors: $actors,
                now: $now,
                today: $today,
                monthStart: $monthStart,
                prevMonthStart: $prevMonthStart,
            );

            $this->seedOperationalExpenses(
                owner: $actors['owner'],
                today: $today,
                monthStart: $monthStart,
                prevMonthStart: $prevMonthStart,
            );
            $this->seedMonthlyTargets(
                owner: $actors['owner'],
                currentPeriod: $today->format('Y-m'),
                previousPeriod: $prevMonthStart->format('Y-m'),
            );
            $this->seedBalancedStockTransactions(
                deliveredOrders: $deliveredOrders,
                confirmedReceipts: $confirmedReceipts,
                gudang: $actors['gudang'],
            );
        });
    }

    /**
     * @return array{owner: User, admin: User, gudang: User}
     */
    private function resolveActors(): array
    {
        $owner = User::query()
            ->whereIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value])
            ->where('status', UserStatus::Aktif->value)
            ->orderByRaw("CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();

        if (! $owner instanceof User) {
            throw new RuntimeException(
                'Belum ada akun Super Admin/Admin aktif. Siapkan akun admin terlebih dahulu sebelum menjalankan PtMasDemoSupplementSeeder.'
            );
        }

        $admin = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('status', UserStatus::Aktif->value)
            ->orderBy('id')
            ->first() ?? $owner;

        $gudang = User::query()
            ->where('role', UserRole::Gudang->value)
            ->where('status', UserStatus::Aktif->value)
            ->orderBy('id')
            ->first() ?? $owner;

        return [
            'owner' => $owner,
            'admin' => $admin,
            'gudang' => $gudang,
        ];
    }

    /**
     * Pilih hingga 4 RS aktif secara deterministik (prioritas Hermina jika ada, lalu RS yang punya login Portal RS).
     *
     * @return list<Customer>
     */
    private function resolveTargetCustomers(): array
    {
        $activeCustomers = Customer::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($activeCustomers->isEmpty()) {
            throw new RuntimeException(
                'Belum ada Rumah Sakit aktif. Jalankan HerminaPilotSeeder atau PtMasDemoSeeder terlebih dahulu.'
            );
        }

        $customersWithLogin = User::query()
            ->where('role', UserRole::Customer->value)
            ->where('status', UserStatus::Aktif->value)
            ->whereNotNull('customer_id')
            ->pluck('customer_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->flip();

        $selected = [];
        $seenIds = [];

        foreach (self::PREFERRED_HERMINA_CODES as $code) {
            $match = $activeCustomers->first(
                static fn (Customer $customer): bool => strtoupper((string) $customer->nota_code) === $code
            );
            if ($match instanceof Customer && ! isset($seenIds[$match->id])) {
                $selected[] = $match;
                $seenIds[$match->id] = true;
            }
        }

        foreach ($activeCustomers as $customer) {
            if (count($selected) >= 4) {
                break;
            }
            if (! isset($seenIds[$customer->id]) && $customersWithLogin->has($customer->id)) {
                $selected[] = $customer;
                $seenIds[$customer->id] = true;
            }
        }

        foreach ($activeCustomers as $customer) {
            if (count($selected) >= 4) {
                break;
            }
            if (! isset($seenIds[$customer->id])) {
                $selected[] = $customer;
                $seenIds[$customer->id] = true;
            }
        }

        return $selected;
    }

    /**
     * @param  list<Customer>  $customers
     * @return array<int, User>
     */
    private function resolveCustomerAccounts(array $customers, User $fallback): array
    {
        $customerIds = array_map(static fn (Customer $customer): int => (int) $customer->id, $customers);
        $accounts = User::query()
            ->where('role', UserRole::Customer->value)
            ->where('status', UserStatus::Aktif->value)
            ->whereIn('customer_id', $customerIds)
            ->orderBy('id')
            ->get()
            ->keyBy('customer_id');

        $resolved = [];
        foreach ($customers as $customer) {
            $resolved[$customer->id] = $accounts->get($customer->id) ?? $fallback;
        }

        return $resolved;
    }

    /**
     * @return array{gadang: Supplier, rpa: Supplier, sembako: Supplier}
     */
    private function ensureSuppliers(): array
    {
        $specs = [
            'gadang' => [
                'name' => 'Pasar Induk Gadang (Sayur & Buah)',
                'phone' => '081234001001',
                'address' => 'Pasar Gadang Blok B, Malang',
            ],
            'rpa' => [
                'name' => 'RPA Berkah Unggas & Frozen',
                'phone' => '081234001002',
                'address' => 'Singosari, Kabupaten Malang',
            ],
            'sembako' => [
                'name' => 'UD Sumber Pangan Sembako',
                'phone' => '081234001003',
                'address' => 'Blimbing, Malang',
            ],
        ];

        $existingActive = Supplier::query()->where('is_active', true)->orderBy('id')->get();
        $resolved = [];

        foreach ($specs as $key => $spec) {
            $found = $existingActive->first(
                static fn (Supplier $supplier): bool => strcasecmp($supplier->name, $spec['name']) === 0
            );
            if ($found instanceof Supplier) {
                $resolved[$key] = $found;

                continue;
            }

            $trashed = Supplier::withTrashed()
                ->whereRaw('LOWER(name) = ?', [strtolower($spec['name'])])
                ->first();

            if ($trashed instanceof Supplier) {
                $resolved[$key] = $existingActive->first() ?? $trashed;

                continue;
            }

            $resolved[$key] = Supplier::query()->create([
                'name' => $spec['name'],
                'phone' => $spec['phone'],
                'address' => $spec['address'],
                'notes' => self::SKU_MARKER.' Pemasok contoh pelengkap demo.',
                'is_active' => true,
            ]);
        }

        return $resolved;
    }

    /**
     * Pakai SKU aktif yang sudah ada tanpa mengubah stok/harga; hanya buat SKU inti yang belum ada.
     *
     * @return array<string, Ingredient>
     */
    private function ensureCoreIngredients(): array
    {
        $resolved = [];
        $openingStock = 40.0;

        foreach (self::CORE_CATALOG as $key => $spec) {
            $existingActive = Ingredient::query()
                ->where('is_active', true)
                ->whereRaw('LOWER(name) = ?', [strtolower($spec['name'])])
                ->whereRaw('LOWER(unit) = ?', [strtolower($spec['unit'])])
                ->orderBy('id')
                ->first();

            if ($existingActive instanceof Ingredient) {
                $resolved[$key] = $existingActive;

                continue;
            }

            $anyExisting = Ingredient::withTrashed()
                ->whereRaw('LOWER(name) = ?', [strtolower($spec['name'])])
                ->whereRaw('LOWER(unit) = ?', [strtolower($spec['unit'])])
                ->first();

            if ($anyExisting instanceof Ingredient) {
                continue;
            }

            $resolved[$key] = Ingredient::query()->create([
                'name' => $spec['name'],
                'category' => $spec['category'],
                'unit' => $spec['unit'],
                'minimum_stock' => 10.0,
                'current_stock' => $openingStock,
                'standard_price' => $spec['cost'],
                'average_unit_cost' => round($spec['cost'], 4),
                'inventory_value' => round($openingStock * $spec['cost'], 2),
                'cost_incomplete' => false,
                'selling_price' => $spec['sell'],
                'notes' => self::SKU_MARKER.' SKU pelengkap demo rapat PT MAS.',
                'is_active' => true,
            ]);
        }

        $wortel = Ingredient::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(name) LIKE ?', ['wortel%'])
            ->whereRaw('LOWER(unit) = ?', ['kg'])
            ->orderBy('id')
            ->first();
        if ($wortel instanceof Ingredient) {
            $resolved['wortel'] = $wortel;
        }

        if ($resolved === []) {
            $fallback = Ingredient::query()->where('is_active', true)->orderBy('id')->first();
            if ($fallback instanceof Ingredient) {
                $resolved['fallback'] = $fallback;
            }
        }

        return $resolved;
    }

    /**
     * Tambahkan maksimal 2 SKU stok menipis baru HANYA jika belum ada SKU aktif berstatus low-stock.
     * Tidak pernah mengubah current_stock atau minimum_stock milik SKU yang sudah ada.
     */
    private function ensureLowStockVisibility(): void
    {
        if (Ingredient::query()->active()->lowStock()->exists()) {
            return;
        }

        foreach (self::LOW_STOCK_FALLBACK_SKUS as $spec) {
            $exists = Ingredient::withTrashed()
                ->whereRaw('LOWER(name) = ?', [strtolower($spec['name'])])
                ->whereRaw('LOWER(unit) = ?', [strtolower($spec['unit'])])
                ->exists();

            if ($exists) {
                continue;
            }

            Ingredient::query()->create([
                'name' => $spec['name'],
                'category' => $spec['category'],
                'unit' => $spec['unit'],
                'minimum_stock' => $spec['minimum_stock'],
                'current_stock' => $spec['current_stock'],
                'standard_price' => $spec['cost'],
                'average_unit_cost' => round($spec['cost'], 4),
                'inventory_value' => round($spec['current_stock'] * $spec['cost'], 2),
                'cost_incomplete' => false,
                'selling_price' => $spec['sell'],
                'notes' => self::SKU_MARKER.' Contoh SKU stok menipis untuk demo Gudang.',
                'is_active' => true,
            ]);
        }
    }

    /**
     * Pastikan acuan global (jika belum ada) untuk Dashboard Pemilik "Semua RS" serta 1 draf periode bulan depan.
     * Tidak pernah menimpa kontrak/periode harga yang sudah terbit.
     *
     * @param  list<Customer>  $customers
     * @param  array<string, Ingredient>  $coreItems
     */
    private function ensureGlobalAndDraftPricePeriods(
        array $customers,
        array $coreItems,
        User $owner,
        Carbon $today,
        Carbon $monthStart,
        Carbon $monthEnd,
        Carbon $prevMonthStart,
        Carbon $prevMonthEnd,
        Carbon $nextMonthStart,
        Carbon $nextMonthEnd,
    ): void {
        if (! Schema::hasTable('price_periods')) {
            return;
        }

        $todayIso = $today->toDateString();
        $hasPublishedGlobal = DB::table('price_periods')
            ->whereNull('customer_id')
            ->whereNotNull('published_at')
            ->where('starts_on', '<=', $todayIso)
            ->where('ends_on', '>=', $todayIso)
            ->exists();

        if (! $hasPublishedGlobal) {
            $globalPrices = $this->buildPriceMapForIngredients($coreItems);
            if ($globalPrices !== []) {
                DB::table('price_periods')->insert([
                    'customer_id' => null,
                    'starts_on' => $monthStart->toDateString(),
                    'ends_on' => $monthEnd->toDateString(),
                    'reference_start' => $prevMonthStart->toDateString(),
                    'reference_end' => $prevMonthEnd->toDateString(),
                    'prices' => json_encode($globalPrices, JSON_THROW_ON_ERROR),
                    'published_at' => now(),
                    'created_by' => $owner->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $primaryCustomer = $customers[0];
        $nextStartIso = $nextMonthStart->toDateString();
        $hasNextDraft = DB::table('price_periods')
            ->where('customer_id', $primaryCustomer->id)
            ->whereNull('published_at')
            ->where('starts_on', $nextStartIso)
            ->exists();

        if (! $hasNextDraft) {
            $draftPrices = PricePeriodService::pricesOn($todayIso, (int) $primaryCustomer->id);
            foreach ($this->buildPriceMapForIngredients($coreItems) as $ingId => $row) {
                if (! isset($draftPrices[$ingId])) {
                    $draftPrices[$ingId] = $row;
                }
            }

            if ($draftPrices !== []) {
                DB::table('price_periods')->insert([
                    'customer_id' => $primaryCustomer->id,
                    'starts_on' => $nextStartIso,
                    'ends_on' => $nextMonthEnd->toDateString(),
                    'reference_start' => $prevMonthStart->toDateString(),
                    'reference_end' => $prevMonthEnd->toDateString(),
                    'prices' => json_encode($draftPrices, JSON_THROW_ON_ERROR),
                    'published_at' => null,
                    'created_by' => $owner->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * @param  array<string, Ingredient>  $coreItems
     * @return array<int, array{name: string, unit: string, price: float}>
     */
    private function buildPriceMapForIngredients(array $coreItems): array
    {
        $catalogSellByKey = [];
        foreach (self::CORE_CATALOG as $spec) {
            $catalogSellByKey[strtolower($spec['name']).'|'.strtolower($spec['unit'])] = $spec['sell'];
        }

        $map = [];
        foreach ($coreItems as $ingredient) {
            $lookupKey = strtolower($ingredient->name).'|'.strtolower($ingredient->unit);
            $sell = (float) $ingredient->selling_price;
            if ($sell <= 0.0) {
                $sell = $catalogSellByKey[$lookupKey] ?? round(max(1000.0, (float) ($ingredient->average_unit_cost ?: $ingredient->standard_price)) * 1.25, -2);
            }

            $map[(int) $ingredient->id] = [
                'name' => $ingredient->name,
                'unit' => $ingredient->unit,
                'price' => round($sell, 2),
            ];
        }

        return $map;
    }

    /**
     * Kumpulkan daftar item kontrak aktif tiap RS agar seluruh PO & Nota selaras 100% dengan kontrak riil RS.
     *
     * @param  list<Customer>  $customers
     * @param  array<string, Ingredient>  $coreItems
     * @param  array<int, array{period_id: ?int, items: list<array{ingredient: Ingredient, sell: float, cost: float}>}>|null  $fallbackMenus
     * @return array<int, array{period_id: ?int, items: list<array{ingredient: Ingredient, sell: float, cost: float}>}>
     */
    private function resolveCustomerPriceMenus(
        array $customers,
        array $coreItems,
        Carbon $targetDate,
        ?array $fallbackMenus = null,
    ): array {
        $targetIso = $targetDate->toDateString();
        $coreIds = array_map(static fn (Ingredient $ing): int => (int) $ing->id, array_values($coreItems));
        $menus = [];

        foreach ($customers as $customer) {
            $periodId = null;
            $rawPrices = [];

            try {
                $quote = PricePeriodService::quote($targetIso, (int) $customer->id);
                $periodId = $quote->id;
                $rawPrices = $quote->prices;
            } catch (\Throwable) {
                $rawPrices = [];
            }

            if ($rawPrices === [] && $fallbackMenus !== null && isset($fallbackMenus[$customer->id])) {
                $menus[$customer->id] = $fallbackMenus[$customer->id];

                continue;
            }

            $entries = [];
            if ($rawPrices !== []) {
                $priceIds = array_map('intval', array_keys($rawPrices));
                $ingredients = Ingredient::query()
                    ->where('is_active', true)
                    ->whereIntegerInRaw('id', $priceIds)
                    ->get()
                    ->keyBy('id');

                // Prioritaskan SKU inti yang aktif agar harga beli & margin konsisten, lalu SKU kontrak lain
                $orderedIds = array_values(array_unique(array_merge(
                    array_values(array_intersect($coreIds, $priceIds)),
                    $priceIds,
                )));

                foreach ($orderedIds as $ingId) {
                    $ing = $ingredients->get($ingId);
                    if (! $ing instanceof Ingredient) {
                        continue;
                    }
                    $sell = round((float) ($rawPrices[$ingId]['price'] ?? $ing->selling_price), 2);
                    if ($sell <= 0.0) {
                        continue;
                    }
                    $cost = $this->resolveDemoUnitCost($ing, $sell);
                    $entries[] = [
                        'ingredient' => $ing,
                        'sell' => $sell,
                        'cost' => $cost,
                    ];

                    if (count($entries) >= 6) {
                        break;
                    }
                }
            }

            if ($entries === []) {
                foreach (array_slice(array_values($coreItems), 0, 4) as $ing) {
                    $sell = (float) $ing->selling_price > 0
                        ? round((float) $ing->selling_price, 2)
                        : round(max(10000.0, (float) $ing->standard_price * 1.25), 2);
                    $entries[] = [
                        'ingredient' => $ing,
                        'sell' => $sell,
                        'cost' => $this->resolveDemoUnitCost($ing, $sell),
                    ];
                }
            }

            $menus[$customer->id] = [
                'period_id' => $periodId,
                'items' => $entries,
            ];
        }

        return $menus;
    }

    private function resolveDemoUnitCost(Ingredient $ingredient, float $sellPrice): float
    {
        $avg = (float) ($ingredient->average_unit_cost ?? 0);
        if ($avg > 0.0) {
            return round($avg, 4);
        }

        $std = (float) ($ingredient->standard_price ?? 0);
        if ($std > 0.0) {
            return round($std, 4);
        }

        return round(max(1000.0, $sellPrice * 0.8), 4);
    }

    /**
     * Seed 15 nota belanja terkonfirmasi lintas bulan lalu + 30 hari terakhir (termasuk hari ini & multi-harga)
     * untuk menu Harga Beli (Per bahan, MA 7 hari, Belanja harian) dan Analisis Risiko FR-08.
     * Tidak mengubah stok atau harga master bahan.
     *
     * @param  array<string, Ingredient>  $coreItems
     * @param  array{gadang: Supplier, rpa: Supplier, sembako: Supplier}  $suppliers
     * @return list<MaterialReceipt>
     */
    private function seedPurchaseReceipts(
        array $coreItems,
        array $suppliers,
        User $owner,
        User $gudang,
        Carbon $today,
        Carbon $prevMonthStart,
        string $tz,
    ): array {
        $prevDate = static fn (int $day): string => $prevMonthStart
            ->copy()
            ->addDays(min($day - 1, $prevMonthStart->daysInMonth - 1))
            ->toDateString();
        $ago = static fn (int $days): string => $today->copy()->subDays($days)->toDateString();

        /** @var list<array{code: string, date: string, time: string, supplier: Supplier, notes: string, lines: list<array{key: string, qty: float, price: float}>}> $blueprints */
        $blueprints = [
            // 3 nota bulan lalu untuk acuan rata-rata tertimbang Harga Jual
            [
                'code' => self::RECEIPT_PREFIX.'001',
                'date' => $prevDate(4),
                'time' => '07:40:00',
                'supplier' => $suppliers['rpa'],
                'notes' => self::NOTE_MARKER.' Belanja bulan lalu batch 1 (acuan kontrak).',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 12.0, 'price' => 34000.0],
                    ['key' => 'tempe', 'qty' => 16.0, 'price' => 13600.0],
                    ['key' => 'bawang_merah', 'qty' => 10.0, 'price' => 32000.0],
                    ['key' => 'tomat', 'qty' => 14.0, 'price' => 17200.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'002',
                'date' => $prevDate(13),
                'time' => '08:10:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja bulan lalu batch 2.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 18.0, 'price' => 35500.0],
                    ['key' => 'sawi', 'qty' => 15.0, 'price' => 19200.0],
                    ['key' => 'telor', 'qty' => 14.0, 'price' => 26400.0],
                    ['key' => 'wortel', 'qty' => 12.0, 'price' => 17500.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'003',
                'date' => $prevDate(22),
                'time' => '07:55:00',
                'supplier' => $suppliers['sembako'],
                'notes' => self::NOTE_MARKER.' Belanja bulan lalu batch 3.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 14.0, 'price' => 34800.0],
                    ['key' => 'cabe', 'qty' => 8.0, 'price' => 68000.0],
                    ['key' => 'bawang_putih', 'qty' => 10.0, 'price' => 33200.0],
                    ['key' => 'tomat', 'qty' => 12.0, 'price' => 17800.0],
                ],
            ],
            // Rentang 30 hari terakhir: padat untuk ayam/tempe, jeda >7 hari untuk telor, volatil untuk cabe/sawi
            [
                'code' => self::RECEIPT_PREFIX.'004',
                'date' => $ago(25),
                'time' => '07:35:00',
                'supplier' => $suppliers['rpa'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-25.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 14.0, 'price' => 34200.0],
                    ['key' => 'tempe', 'qty' => 15.0, 'price' => 13800.0],
                    ['key' => 'telor', 'qty' => 15.0, 'price' => 26800.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'005',
                'date' => $ago(21),
                'time' => '07:45:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-21.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 12.0, 'price' => 34600.0],
                    ['key' => 'tempe', 'qty' => 14.0, 'price' => 14000.0],
                    ['key' => 'tomat', 'qty' => 14.0, 'price' => 18000.0],
                    ['key' => 'telor', 'qty' => 12.0, 'price' => 27100.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'006',
                'date' => $ago(17),
                'time' => '08:00:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-17.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 16.0, 'price' => 14200.0],
                    ['key' => 'sawi', 'qty' => 14.0, 'price' => 20800.0],
                    ['key' => 'cabe', 'qty' => 7.0, 'price' => 71500.0],
                    ['key' => 'bawang_merah', 'qty' => 12.0, 'price' => 33800.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'007',
                'date' => $ago(13),
                'time' => '07:50:00',
                'supplier' => $suppliers['rpa'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-13.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 16.0, 'price' => 35000.0],
                    ['key' => 'tempe', 'qty' => 15.0, 'price' => 14400.0],
                    ['key' => 'tomat', 'qty' => 12.0, 'price' => 18400.0],
                    ['key' => 'wortel', 'qty' => 10.0, 'price' => 18200.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'008',
                'date' => $ago(10),
                'time' => '08:05:00',
                'supplier' => $suppliers['sembako'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-10 (telor kembali dibeli setelah jeda >7 hari).',
                'lines' => [
                    ['key' => 'telor', 'qty' => 16.0, 'price' => 27800.0],
                    ['key' => 'bawang_merah', 'qty' => 12.0, 'price' => 35200.0],
                    ['key' => 'bawang_putih', 'qty' => 10.0, 'price' => 34600.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'009',
                'date' => $ago(7),
                'time' => '07:45:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-7.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 15.0, 'price' => 35400.0],
                    ['key' => 'tempe', 'qty' => 14.0, 'price' => 14600.0],
                    ['key' => 'sawi', 'qty' => 12.0, 'price' => 22800.0],
                    ['key' => 'cabe', 'qty' => 8.0, 'price' => 78500.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'010',
                'date' => $ago(5),
                'time' => '07:50:00',
                'supplier' => $suppliers['rpa'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-5.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 14.0, 'price' => 35600.0],
                    ['key' => 'tempe', 'qty' => 16.0, 'price' => 14800.0],
                    ['key' => 'tomat', 'qty' => 12.0, 'price' => 18600.0],
                    ['key' => 'telor', 'qty' => 14.0, 'price' => 28200.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'011',
                'date' => $ago(3),
                'time' => '07:40:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja pasar rutin H-3.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 12.0, 'price' => 35900.0],
                    ['key' => 'tempe', 'qty' => 15.0, 'price' => 14900.0],
                    ['key' => 'bawang_merah', 'qty' => 10.0, 'price' => 36400.0],
                    ['key' => 'sawi', 'qty' => 12.0, 'price' => 23900.0],
                ],
            ],
            // 2 nota di hari yang sama (H-2) dengan harga berbeda untuk uji rata-rata tertimbang multi-harga
            [
                'code' => self::RECEIPT_PREFIX.'012',
                'date' => $ago(2),
                'time' => '07:15:00',
                'supplier' => $suppliers['rpa'],
                'notes' => self::NOTE_MARKER.' Belanja pagi H-2 (nota 1/2 di tanggal sama).',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 10.0, 'price' => 35200.0],
                    ['key' => 'tempe', 'qty' => 12.0, 'price' => 14600.0],
                    ['key' => 'cabe', 'qty' => 6.0, 'price' => 81500.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'013',
                'date' => $ago(2),
                'time' => '10:25:00',
                'supplier' => $suppliers['sembako'],
                'notes' => self::NOTE_MARKER.' Belanja susulan H-2 (nota 2/2 harga berbeda).',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 8.0, 'price' => 36800.0],
                    ['key' => 'tempe', 'qty' => 10.0, 'price' => 15300.0],
                    ['key' => 'tomat', 'qty' => 10.0, 'price' => 19000.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'014',
                'date' => $ago(1),
                'time' => '07:55:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja pasar kemarin.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 12.0, 'price' => 36100.0],
                    ['key' => 'tempe', 'qty' => 14.0, 'price' => 15100.0],
                    ['key' => 'telor', 'qty' => 14.0, 'price' => 28600.0],
                    ['key' => 'wortel', 'qty' => 10.0, 'price' => 18800.0],
                ],
            ],
            // Nota hari ini agar tab "Belanja harian" langsung terisi pada tanggal hari ini
            // (letakkan ayam terakhir agar otomatis terpilih pertama saat membuka tab Per bahan)
            [
                'code' => self::RECEIPT_PREFIX.'015',
                'date' => $ago(0),
                'time' => '07:30:00',
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Belanja pasar hari ini (siap tampil di Belanja harian).',
                'lines' => [
                    ['key' => 'wortel', 'qty' => 8.0, 'price' => 19000.0],
                    ['key' => 'sawi', 'qty' => 10.0, 'price' => 24200.0],
                    ['key' => 'cabe', 'qty' => 6.0, 'price' => 84500.0],
                    ['key' => 'bawang_putih', 'qty' => 8.0, 'price' => 35400.0],
                    ['key' => 'bawang_merah', 'qty' => 8.0, 'price' => 37200.0],
                    ['key' => 'telor', 'qty' => 10.0, 'price' => 28900.0],
                    ['key' => 'tomat', 'qty' => 10.0, 'price' => 19100.0],
                    ['key' => 'tempe', 'qty' => 12.0, 'price' => 15200.0],
                    ['key' => 'ayam', 'qty' => 10.0, 'price' => 36200.0],
                ],
            ],
        ];

        $created = [];

        foreach ($blueprints as $blueprint) {
            if (MaterialReceipt::withTrashed()->where('receipt_number', $blueprint['code'])->exists()) {
                continue;
            }

            $validLines = [];
            foreach ($blueprint['lines'] as $line) {
                $ingredient = $coreItems[$line['key']] ?? null;
                if ($ingredient instanceof Ingredient) {
                    $validLines[] = [
                        'ingredient' => $ingredient,
                        'qty' => $line['qty'],
                        'price' => $line['price'],
                    ];
                }
            }

            if ($validLines === []) {
                continue;
            }

            $confirmedAt = Carbon::createFromFormat('Y-m-d H:i:s', $blueprint['date'].' '.$blueprint['time'], $tz);

            $receipt = MaterialReceipt::query()->create([
                'supplier_id' => $blueprint['supplier']->id,
                'supplier_name_snapshot' => $blueprint['supplier']->name,
                'created_by' => $owner->id,
                'received_by' => $gudang->id,
                'confirmed_by' => $gudang->id,
                'confirmed_at' => $confirmedAt,
                'status' => MaterialReceiptStatus::Confirmed->value,
                'receipt_number' => $blueprint['code'],
                'receipt_date' => $blueprint['date'],
                'purchase_date' => $blueprint['date'],
                'notes' => $blueprint['notes'],
            ]);

            foreach ($validLines as $line) {
                MaterialReceiptDetail::query()->create([
                    'material_receipt_id' => $receipt->id,
                    'ingredient_id' => $line['ingredient']->id,
                    'ingredient_name_snapshot' => $line['ingredient']->name,
                    'quantity' => $line['qty'],
                    'unit' => $line['ingredient']->unit,
                    'unit_price' => $line['price'],
                    'condition' => MaterialCondition::Baik,
                ]);
            }

            $created[] = $receipt->load('details');
        }

        return $created;
    }

    /**
     * Seed 2 penerimaan fisik menunggu konfirmasi Gudang agar Beranda Gudang & tab Penerimaan terisi.
     *
     * @param  array<string, Ingredient>  $coreItems
     * @param  array{gadang: Supplier, rpa: Supplier, sembako: Supplier}  $suppliers
     */
    private function seedPendingReceipts(
        array $coreItems,
        array $suppliers,
        User $owner,
        Carbon $today,
    ): void {
        $pendingBlueprints = [
            [
                'code' => self::RECEIPT_PREFIX.'PEND-01',
                'date' => $today->toDateString(),
                'supplier' => $suppliers['rpa'],
                'notes' => self::NOTE_MARKER.' Kiriman pagi menunggu pemeriksaan fisik tim Gudang.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 15.0, 'price' => 36000.0],
                    ['key' => 'telor', 'qty' => 12.0, 'price' => 28800.0],
                ],
            ],
            [
                'code' => self::RECEIPT_PREFIX.'PEND-02',
                'date' => $today->copy()->subDay()->toDateString(),
                'supplier' => $suppliers['gadang'],
                'notes' => self::NOTE_MARKER.' Pengiriman sayur segar menunggu konfirmasi penerimaan.',
                'lines' => [
                    ['key' => 'tomat', 'qty' => 10.0, 'price' => 19000.0],
                    ['key' => 'bawang_merah', 'qty' => 8.0, 'price' => 36800.0],
                ],
            ],
        ];

        foreach ($pendingBlueprints as $blueprint) {
            if (MaterialReceipt::withTrashed()->where('receipt_number', $blueprint['code'])->exists()) {
                continue;
            }

            $validLines = [];
            foreach ($blueprint['lines'] as $line) {
                $ingredient = $coreItems[$line['key']] ?? null;
                if ($ingredient instanceof Ingredient) {
                    $validLines[] = [
                        'ingredient' => $ingredient,
                        'qty' => $line['qty'],
                        'price' => $line['price'],
                    ];
                }
            }

            if ($validLines === []) {
                continue;
            }

            $receipt = MaterialReceipt::query()->create([
                'supplier_id' => $blueprint['supplier']->id,
                'supplier_name_snapshot' => $blueprint['supplier']->name,
                'created_by' => $owner->id,
                'received_by' => null,
                'confirmed_by' => null,
                'confirmed_at' => null,
                'status' => MaterialReceiptStatus::PendingConfirmation->value,
                'receipt_number' => $blueprint['code'],
                'receipt_date' => $blueprint['date'],
                'purchase_date' => $blueprint['date'],
                'notes' => $blueprint['notes'],
            ]);

            foreach ($validLines as $line) {
                MaterialReceiptDetail::query()->create([
                    'material_receipt_id' => $receipt->id,
                    'ingredient_id' => $line['ingredient']->id,
                    'ingredient_name_snapshot' => $line['ingredient']->name,
                    'quantity' => $line['qty'],
                    'unit' => $line['ingredient']->unit,
                    'unit_price' => $line['price'],
                    'condition' => MaterialCondition::Baik,
                ]);
            }
        }
    }

    /**
     * Seed catatan harga pasar manual (termasuk 1 jejak koreksi 2 versi) tanpa menimpa catatan riil/lokal.
     *
     * @param  array<string, Ingredient>  $coreItems
     */
    private function seedMarketPriceNotes(
        array $coreItems,
        User $owner,
        Carbon $today,
        string $tz,
    ): void {
        if (! Schema::hasTable('market_price_notes')) {
            return;
        }

        if (MarketPriceNote::query()->where('reason', 'like', self::NOTE_MARKER.'%')->exists()) {
            return;
        }

        $blueprints = [
            [
                'key' => 'ayam',
                'date' => $today->copy()->subDays(4)->toDateString(),
                'entries' => [
                    [
                        'price' => 35800.0,
                        'reason' => self::NOTE_MARKER.' Survei penawaran RPA (hari tanpa nota beli).',
                        'offset_minutes' => 0,
                    ],
                ],
            ],
            [
                'key' => 'ayam',
                'date' => $today->toDateString(),
                'entries' => [
                    [
                        'price' => 36000.0,
                        'reason' => self::NOTE_MARKER.' Info harga potong pagi Pasar Gadang.',
                        'offset_minutes' => 0,
                    ],
                    [
                        'price' => 36400.0,
                        'reason' => self::NOTE_MARKER.' Koreksi penyesuaian stok RPA menjelang siang.',
                        'offset_minutes' => 30,
                    ],
                ],
            ],
            [
                'key' => 'bawang_merah',
                'date' => $today->copy()->subDay()->toDateString(),
                'entries' => [
                    [
                        'price' => 36500.0,
                        'reason' => self::NOTE_MARKER.' Harga lapak pagi pasar induk.',
                        'offset_minutes' => 0,
                    ],
                    [
                        'price' => 37400.0,
                        'reason' => self::NOTE_MARKER.' Koreksi kenaikan pasokan bawang Brebes.',
                        'offset_minutes' => 40,
                    ],
                ],
            ],
            [
                'key' => 'tomat',
                'date' => $today->copy()->subDays(3)->toDateString(),
                'entries' => [
                    [
                        'price' => 18900.0,
                        'reason' => self::NOTE_MARKER.' Survei kualitas tomat grade A untuk RS.',
                        'offset_minutes' => 0,
                    ],
                ],
            ],
        ];

        foreach ($blueprints as $blueprint) {
            $ingredient = $coreItems[$blueprint['key']] ?? null;
            if (! $ingredient instanceof Ingredient) {
                continue;
            }

            $unit = strtolower(trim((string) $ingredient->unit));
            $existsForSlot = MarketPriceNote::query()
                ->where('ingredient_id', $ingredient->id)
                ->where('unit', $unit)
                ->where('date', $blueprint['date'])
                ->exists();

            if ($existsForSlot) {
                continue;
            }

            $baseTime = Carbon::createFromFormat('Y-m-d H:i:s', $blueprint['date'].' 08:45:00', $tz);
            $previousId = null;

            foreach ($blueprint['entries'] as $entry) {
                $note = MarketPriceNote::query()->create([
                    'ingredient_id' => $ingredient->id,
                    'unit' => $unit,
                    'date' => $blueprint['date'],
                    'price' => round($entry['price'], 2),
                    'reason' => $entry['reason'],
                    'previous_id' => $previousId,
                    'initial_slot' => $previousId === null ? 1 : null,
                    'changed_by' => $owner->id,
                    'recorded_at' => $baseTime->copy()->addMinutes($entry['offset_minutes']),
                ]);
                $previousId = $note->id;
            }
        }
    }

    /**
     * @param  array<string, Ingredient>  $coreItems
     */
    private function seedIngredientPriceLogs(array $coreItems, User $owner, Carbon $now): void
    {
        if (IngredientPriceLog::query()->where('reason', 'like', self::PRICE_LOG_MARKER.'%')->exists()) {
            return;
        }

        $entries = [
            ['ayam', 34800.0, 36200.0, 2, 'Penyesuaian harga ayam potong RPA'],
            ['sawi', 20800.0, 24200.0, 3, 'Cuaca hujan menahan pasokan sawi hijau'],
            ['cabe', 74500.0, 84500.0, 4, 'Kenaikan harga cabe rawit pasar induk'],
            ['bawang_merah', 33800.0, 37200.0, 6, 'Pembaruan harga bawang merah harian'],
        ];

        foreach ($entries as [$key, $oldPrice, $newPrice, $daysAgo, $detail]) {
            $ingredient = $coreItems[$key] ?? null;
            if (! $ingredient instanceof Ingredient) {
                continue;
            }

            IngredientPriceLog::query()->create([
                'ingredient_id' => $ingredient->id,
                'price_type' => 'buy_market',
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'changed_by' => $owner->id,
                'reason' => self::PRICE_LOG_MARKER.' '.$detail,
                'recorded_at' => $now->copy()->subDays($daysAgo),
            ]);
        }
    }

    /**
     * @param  array<string, Ingredient>  $coreItems
     * @param  array{gadang: Supplier, rpa: Supplier, sembako: Supplier}  $suppliers
     */
    private function seedVendorPurchaseOrders(
        array $coreItems,
        array $suppliers,
        User $owner,
        Carbon $today,
    ): void {
        $poBlueprints = [
            [
                'number' => self::PURCHASE_ORDER_PREFIX.'001',
                'supplier' => $suppliers['rpa'],
                'order_date' => $today->toDateString(),
                'expected_date' => $today->copy()->addDay()->toDateString(),
                'status' => PurchaseOrderStatus::Ordered->value,
                'notes' => self::NOTE_MARKER.' PO pengadaan protein terjadwal untuk pengiriman besok.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 25.0, 'price' => 36000.0],
                    ['key' => 'telor', 'qty' => 18.0, 'price' => 28800.0],
                ],
            ],
            [
                'number' => self::PURCHASE_ORDER_PREFIX.'002',
                'supplier' => $suppliers['gadang'],
                'order_date' => $today->copy()->subDays(2)->toDateString(),
                'expected_date' => $today->toDateString(),
                'status' => PurchaseOrderStatus::PartiallyReceived->value,
                'notes' => self::NOTE_MARKER.' PO sayur & bumbu diterima bertahap.',
                'lines' => [
                    ['key' => 'tomat', 'qty' => 20.0, 'price' => 19000.0],
                    ['key' => 'bawang_merah', 'qty' => 14.0, 'price' => 36800.0],
                ],
            ],
            [
                'number' => self::PURCHASE_ORDER_PREFIX.'003',
                'supplier' => $suppliers['sembako'],
                'order_date' => $today->copy()->subDays(5)->toDateString(),
                'expected_date' => $today->copy()->subDays(4)->toDateString(),
                'status' => PurchaseOrderStatus::Received->value,
                'notes' => self::NOTE_MARKER.' PO bahan kering selesai diterima.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 24.0, 'price' => 14800.0],
                    ['key' => 'bawang_putih', 'qty' => 12.0, 'price' => 35000.0],
                ],
            ],
        ];

        foreach ($poBlueprints as $blueprint) {
            if (PurchaseOrder::withTrashed()->where('order_number', $blueprint['number'])->exists()) {
                continue;
            }

            $validLines = [];
            $total = 0.0;
            foreach ($blueprint['lines'] as $line) {
                $ingredient = $coreItems[$line['key']] ?? null;
                if (! $ingredient instanceof Ingredient) {
                    continue;
                }
                $subtotal = round($line['qty'] * $line['price'], 2);
                $total += $subtotal;
                $validLines[] = [
                    'ingredient' => $ingredient,
                    'qty' => $line['qty'],
                    'price' => $line['price'],
                    'subtotal' => $subtotal,
                ];
            }

            if ($validLines === []) {
                continue;
            }

            $po = PurchaseOrder::query()->create([
                'vendor_id' => $blueprint['supplier']->id,
                'created_by' => $owner->id,
                'order_number' => $blueprint['number'],
                'order_date' => $blueprint['order_date'],
                'expected_date' => $blueprint['expected_date'],
                'status' => $blueprint['status'],
                'notes' => $blueprint['notes'],
            ]);
            $po->forceFill(['total_amount' => round($total, 2)])->save();

            foreach ($validLines as $line) {
                PurchaseOrderDetail::query()->create([
                    'purchase_order_id' => $po->id,
                    'ingredient_id' => $line['ingredient']->id,
                    'quantity' => $line['qty'],
                    'unit' => $line['ingredient']->unit,
                    'price' => $line['price'],
                    'subtotal' => $line['subtotal'],
                ]);
            }
        }
    }

    /**
     * Seed 3 PO perlu tinjau (hari ini, besok dg selisih harga, dan lewat jadwal) + 2 draf Portal RS.
     *
     * @param  list<Customer>  $customers
     * @param  array<int, User>  $customerAccounts
     * @param  array<int, array{period_id: ?int, items: list<array{ingredient: Ingredient, sell: float, cost: float}>}>  $customerMenus
     */
    private function seedReviewAndDraftIntakes(
        array $customers,
        array $customerAccounts,
        array $customerMenus,
        Carbon $now,
        Carbon $today,
        Carbon $monthStart,
    ): void {
        $count = count($customers);
        $todayIso = $today->toDateString();
        $yesterdayIso = $today->copy()->subDay()->toDateString();
        $tomorrowIso = $today->copy()->addDay()->toDateString();
        $inTwoDaysIso = $today->copy()->addDays(2)->toDateString();

        $pickCustomer = static fn (int $slot): Customer => $customers[$slot % $count];

        $reviewBlueprints = [
            [
                'code' => self::INTAKE_PREFIX.'REV-01',
                'customer' => $pickCustomer(0),
                'source_type' => 'text',
                'nota_category' => 'Pasien',
                'order_date' => $todayIso,
                'delivery_date' => $todayIso,
                'created_at' => $this->clampedTimestampInCurrentMonth($now, $monthStart, 120),
                'price_discrepancy' => false,
                'notes' => self::NOTE_MARKER.' PO baru kirim hari ini, siap ditinjau dan disetujui.',
            ],
            [
                'code' => self::INTAKE_PREFIX.'REV-02',
                'customer' => $pickCustomer(1),
                'source_type' => 'pdf',
                'nota_category' => 'Karyawan',
                'order_date' => $todayIso,
                'delivery_date' => $tomorrowIso,
                'created_at' => $this->clampedTimestampInCurrentMonth($now, $monthStart, 90),
                'price_discrepancy' => true,
                'notes' => self::NOTE_MARKER.' PO besok dengan contoh selisih harga terhadap kontrak aktif.',
            ],
            [
                'code' => self::INTAKE_PREFIX.'REV-03',
                'customer' => $pickCustomer(2),
                'source_type' => 'excel',
                'nota_category' => 'Dokter',
                'order_date' => $this->safeOrderDateForCustomer($pickCustomer(2), $yesterdayIso, $todayIso),
                'delivery_date' => $yesterdayIso,
                'created_at' => $this->clampedTimestampInCurrentMonth($now, $monthStart, 180),
                'price_discrepancy' => false,
                'notes' => self::NOTE_MARKER.' PO melewati jadwal kirim agar prioritas antrean tinjau terlihat.',
            ],
        ];

        foreach ($reviewBlueprints as $blueprint) {
            if (OrderIntake::query()->where('external_po_number', $blueprint['code'])->exists()) {
                continue;
            }

            /** @var Customer $customer */
            $customer = $blueprint['customer'];
            $menu = $customerMenus[$customer->id]['items'];
            $selectedMenu = array_slice($menu, 0, min(3, count($menu)));

            $payloadItems = [];
            $textLines = ["Nomor PO: {$blueprint['code']}", "RS: {$customer->name}", "Tanggal Kirim: {$blueprint['delivery_date']}"];
            foreach ($selectedMenu as $index => $entry) {
                $qty = round(6.0 + ($index * 2.5), 1);
                $poUnitPrice = ($blueprint['price_discrepancy'] && $index === 0)
                    ? round(max(1000.0, $entry['sell'] - 2500.0), 2)
                    : null;

                $payloadItems[] = [
                    'raw_name' => $entry['ingredient']->name,
                    'ingredient_id' => $entry['ingredient']->id,
                    'quantity' => $qty,
                    'unit' => $entry['ingredient']->unit,
                    'po_unit_price' => $poUnitPrice,
                    'notes' => $poUnitPrice !== null ? 'Harga PO mengacu bulan sebelumnya' : null,
                ];
                $priceSuffix = $poUnitPrice !== null ? ' @Rp '.number_format($poUnitPrice, 0, ',', '.') : '';
                $textLines[] = "- {$entry['ingredient']->name} {$qty} {$entry['ingredient']->unit}{$priceSuffix}";
            }

            $submittedAt = $blueprint['created_at'];
            $intake = OrderIntake::query()->create([
                'customer_id' => $customer->id,
                'uploaded_by' => $customerAccounts[$customer->id]->id,
                'source_type' => $blueprint['source_type'],
                'parser_engine' => 'local_text_parser',
                'external_po_number' => $blueprint['code'],
                'nota_category' => $blueprint['nota_category'],
                'delivery_date' => $blueprint['delivery_date'],
                'raw_text' => implode("\n", $textLines),
                'file_hash' => hash('sha256', $blueprint['code']),
                'status' => 'needs_review',
                'parsed_payload' => [
                    'external_po_number' => $blueprint['code'],
                    'po_number' => $blueprint['code'],
                    'order_date' => $blueprint['order_date'],
                    'delivery_date' => $blueprint['delivery_date'],
                    'nota_category' => $blueprint['nota_category'],
                    'submitted_at' => $submittedAt->toIso8601String(),
                    'items' => $payloadItems,
                ],
                'notes' => $blueprint['notes'],
            ]);
            $intake->forceFill([
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
            ])->saveQuietly();
        }

        // 2 Draf Portal RS (customer_draft) agar Portal RS punya antrean "Draf PO belum dikirim"
        $draftSlots = $count >= 2 ? [0, 1] : [0];
        foreach ($draftSlots as $idx => $slot) {
            $code = sprintf('%sDRF-%02d', self::INTAKE_PREFIX, $idx + 1);
            if (OrderIntake::query()->where('external_po_number', $code)->exists()) {
                continue;
            }

            $customer = $pickCustomer($slot);
            $menu = $customerMenus[$customer->id]['items'];
            $selectedMenu = array_slice($menu, 0, min(2, count($menu)));
            $deliveryDate = $idx === 0 ? $tomorrowIso : $inTwoDaysIso;

            $payloadItems = [];
            $textLines = ["Draf PO Portal RS: {$code}", "Pengiriman: {$deliveryDate}"];
            foreach ($selectedMenu as $itemIdx => $entry) {
                $qty = round(5.0 + ($itemIdx * 3.0), 1);
                $payloadItems[] = [
                    'raw_name' => $entry['ingredient']->name,
                    'ingredient_id' => $entry['ingredient']->id,
                    'quantity' => $qty,
                    'unit' => $entry['ingredient']->unit,
                    'po_unit_price' => null,
                    'notes' => null,
                ];
                $textLines[] = "- {$entry['ingredient']->name} {$qty} {$entry['ingredient']->unit}";
            }

            OrderIntake::query()->create([
                'customer_id' => $customer->id,
                'uploaded_by' => $customerAccounts[$customer->id]->id,
                'source_type' => 'text',
                'parser_engine' => 'local_text_parser',
                'external_po_number' => $code,
                'nota_category' => 'Pasien',
                'delivery_date' => $deliveryDate,
                'raw_text' => implode("\n", $textLines),
                'file_hash' => hash('sha256', $code),
                'status' => 'customer_draft',
                'parsed_payload' => [
                    'external_po_number' => $code,
                    'po_number' => $code,
                    'order_date' => $todayIso,
                    'delivery_date' => $deliveryDate,
                    'nota_category' => 'Pasien',
                    'items' => $payloadItems,
                ],
                'notes' => self::NOTE_MARKER.' Draf PO Portal RS menunggu konfirmasi kirim dari RS.',
            ]);
        }
    }

    /**
     * Seed Supply Orders (antrean Belanja & Packing hari ini, overdue, upcoming, nota hari ini,
     * nota bulan berjalan & bulan lalu) beserta 7 Invoice Bulanan berbagai status (draft, issued, sent, paid, overdue).
     *
     * @param  list<Customer>  $customers
     * @param  array<int, User>  $customerAccounts
     * @param  array<int, array{period_id: ?int, items: list<array{ingredient: Ingredient, sell: float, cost: float}>}>  $customerMenus
     * @param  array<int, array{period_id: ?int, items: list<array{ingredient: Ingredient, sell: float, cost: float}>}>  $prevCustomerMenus
     * @param  array{owner: User, admin: User, gudang: User}  $actors
     * @return list<SupplyOrder>
     */
    private function seedOrdersAndInvoices(
        array $customers,
        array $customerAccounts,
        array $customerMenus,
        array $prevCustomerMenus,
        array $actors,
        Carbon $now,
        Carbon $today,
        Carbon $monthStart,
        Carbon $prevMonthStart,
    ): array {
        $count = count($customers);
        $pickCustomer = static fn (int $slot): Customer => $customers[$slot % $count];
        $currentPeriod = $today->format('Y-m');
        $previousPeriod = $prevMonthStart->format('Y-m');

        $clampCurrentDay = static function (int $daysBack) use ($today, $monthStart): Carbon {
            $candidate = $today->copy()->subDays($daysBack);

            return $candidate->lt($monthStart) ? $monthStart->copy() : $candidate;
        };

        $prevMonthDay = static fn (int $dayOfMonth): Carbon => $prevMonthStart
            ->copy()
            ->addDays(min($dayOfMonth - 1, $prevMonthStart->daysInMonth - 1));

        // 1. Antrean aktif Belanja & Packing / Gudang (5 order: 3 hari ini lintas RS, 1 overdue, 1 besok)
        $activeSpecs = [
            [
                'seq' => '01',
                'customer' => $pickCustomer(0),
                'status' => 'confirmed',
                'nota_category' => 'Pasien',
                'delivery_date' => $today->copy(),
                'partial_weigh' => false,
                'qty_scale' => 1.0,
            ],
            [
                'seq' => '02',
                'customer' => $pickCustomer(2),
                'status' => 'preparing',
                'nota_category' => 'Karyawan',
                'delivery_date' => $today->copy(),
                'partial_weigh' => true,
                'qty_scale' => 0.85,
            ],
            [
                'seq' => '03',
                'customer' => $pickCustomer(3),
                'status' => 'confirmed',
                'nota_category' => 'Pasien',
                'delivery_date' => $today->copy(),
                'partial_weigh' => false,
                'qty_scale' => 0.9,
            ],
            [
                'seq' => '04',
                'customer' => $pickCustomer(1),
                'status' => 'confirmed',
                'nota_category' => 'Dokter',
                'delivery_date' => $today->copy()->subDay(),
                'partial_weigh' => false,
                'qty_scale' => 0.75,
            ],
            [
                'seq' => '05',
                'customer' => $pickCustomer(0),
                'status' => 'confirmed',
                'nota_category' => 'Karyawan',
                'delivery_date' => $today->copy()->addDay(),
                'partial_weigh' => false,
                'qty_scale' => 1.0,
            ],
        ];

        foreach ($activeSpecs as $spec) {
            $this->createSupplyOrderIfMissing(
                seq: $spec['seq'],
                customer: $spec['customer'],
                uploader: $customerAccounts[$spec['customer']->id],
                menu: $customerMenus[$spec['customer']->id],
                actors: $actors,
                status: $spec['status'],
                notaCategory: $spec['nota_category'],
                deliveryDate: $spec['delivery_date'],
                deliveredAt: null,
                submittedAt: $this->clampedTimestampInCurrentMonth($now, $monthStart, 150),
                approvedAt: $this->clampedTimestampInCurrentMonth($now, $monthStart, 110),
                qtyScale: $spec['qty_scale'],
                shortWeight: false,
                partialWeigh: $spec['partial_weigh'],
                withCurrentMonthIntake: true,
            );
        }

        // 2. Nota Terkirim Bulan Berjalan (6 order lintas hari bulan ini, termasuk 2 nota hari ini)
        $timelineFunnelPaid = $this->buildFunnelTimeline($monthStart, $now, $clampCurrentDay(12));
        $timelineFunnelIssued = $this->buildFunnelTimeline($monthStart, $now, $clampCurrentDay(8));
        $timelineFunnelDraft = $this->buildFunnelTimeline($monthStart, $now, $clampCurrentDay(4));
        $timelineCurrentUnbilled = $this->buildFunnelTimeline($monthStart, $now, $clampCurrentDay(2));
        $timelineTodayA = $this->buildFunnelTimeline($monthStart, $now, $today);
        $timelineTodayB = $this->buildFunnelTimeline($monthStart, $now, $today);

        $deliveredCurrentSpecs = [
            // 2 Nota hari ini (unbilled -> langsung tampil di Nota Hari Ini & siap Generate Invoice)
            '06' => [
                'customer' => $pickCustomer(0),
                'nota_category' => 'Pasien',
                'date' => $today->copy(),
                'timeline' => $timelineTodayA,
                'qty_scale' => 1.4,
                'short_weight' => false,
            ],
            '07' => [
                'customer' => $pickCustomer(1),
                'nota_category' => 'Karyawan',
                'date' => $today->copy(),
                'timeline' => $timelineTodayB,
                'qty_scale' => 1.5,
                'short_weight' => true,
            ],
            // 1 Nota bulan ini -> Invoice PAID bulan ini (lengkapi OrderFunnel Stage 6: Lunas!)
            '08' => [
                'customer' => $pickCustomer(2),
                'nota_category' => 'Pasien',
                'date' => $timelineFunnelPaid['delivery_date'],
                'timeline' => $timelineFunnelPaid,
                'qty_scale' => 2.2,
                'short_weight' => false,
            ],
            // 1 Nota bulan ini -> Invoice ISSUED segera jatuh tempo (H+5)
            '09' => [
                'customer' => $pickCustomer(0),
                'nota_category' => 'Dokter',
                'date' => $timelineFunnelIssued['delivery_date'],
                'timeline' => $timelineFunnelIssued,
                'qty_scale' => 2.4,
                'short_weight' => false,
            ],
            // 1 Nota bulan ini -> Invoice DRAFT bulan ini
            '10' => [
                'customer' => $pickCustomer(3),
                'nota_category' => 'Pasien',
                'date' => $timelineFunnelDraft['delivery_date'],
                'timeline' => $timelineFunnelDraft,
                'qty_scale' => 1.8,
                'short_weight' => false,
            ],
            // 1 Nota bulan ini unbilled tambahan
            '11' => [
                'customer' => $pickCustomer(3),
                'nota_category' => 'Karyawan',
                'date' => $timelineCurrentUnbilled['delivery_date'],
                'timeline' => $timelineCurrentUnbilled,
                'qty_scale' => 1.6,
                'short_weight' => true,
            ],
        ];

        $ordersBySeq = [];
        $newlyDelivered = [];

        foreach ($deliveredCurrentSpecs as $seq => $spec) {
            $result = $this->createSupplyOrderIfMissing(
                seq: $seq,
                customer: $spec['customer'],
                uploader: $customerAccounts[$spec['customer']->id],
                menu: $customerMenus[$spec['customer']->id],
                actors: $actors,
                status: 'delivered',
                notaCategory: $spec['nota_category'],
                deliveryDate: $spec['date'],
                deliveredAt: $spec['timeline']['delivered_at'],
                submittedAt: $spec['timeline']['submitted_at'],
                approvedAt: $spec['timeline']['approved_at'],
                qtyScale: $spec['qty_scale'],
                shortWeight: $spec['short_weight'],
                partialWeigh: false,
                withCurrentMonthIntake: true,
            );
            $ordersBySeq[$seq] = $result['order'];
            if ($result['created']) {
                $newlyDelivered[] = $result['order'];
            }
        }

        // 3. Nota Terkirim Bulan Lalu (4 order, 1 per RS -> MoM Dashboard Pemilik & Portal RS)
        $deliveredPrevSpecs = [
            '12' => ['customer' => $pickCustomer(0), 'nota_category' => 'Pasien', 'day' => 6, 'qty_scale' => 2.1],
            '13' => ['customer' => $pickCustomer(1), 'nota_category' => 'Karyawan', 'day' => 14, 'qty_scale' => 2.0],
            '14' => ['customer' => $pickCustomer(2), 'nota_category' => 'Dokter', 'day' => 16, 'qty_scale' => 1.9],
            '15' => ['customer' => $pickCustomer(3), 'nota_category' => 'Pasien', 'day' => 21, 'qty_scale' => 1.7],
        ];

        foreach ($deliveredPrevSpecs as $seq => $spec) {
            $date = $prevMonthDay($spec['day']);
            $result = $this->createSupplyOrderIfMissing(
                seq: $seq,
                customer: $spec['customer'],
                uploader: $customerAccounts[$spec['customer']->id],
                menu: $prevCustomerMenus[$spec['customer']->id] ?? $customerMenus[$spec['customer']->id],
                actors: $actors,
                status: 'delivered',
                notaCategory: $spec['nota_category'],
                deliveryDate: $date,
                deliveredAt: $date->copy()->setTime(10, 30),
                submittedAt: $date->copy()->setTime(7, 30),
                approvedAt: $date->copy()->setTime(8, 30),
                qtyScale: $spec['qty_scale'],
                shortWeight: false,
                partialWeigh: false,
                withCurrentMonthIntake: false,
            );
            $ordersBySeq[$seq] = $result['order'];
            if ($result['created']) {
                $newlyDelivered[] = $result['order'];
            }
        }

        // 4. Seed 7 Monthly Invoices lintas status (paid bulan ini, issued due-soon, draft, paid bulan lalu, paid lintas bulan, sent overdue, sent due-soon)
        $currentPaidDate = $timelineFunnelPaid['paid_at']->copy()->startOfDay();
        $currentPaidIssueDate = $timelineFunnelPaid['issued_at']->copy()->startOfDay();
        $currentIssuedDate = $timelineFunnelIssued['issued_at']->copy()->startOfDay();
        $prevPaidCurrentDate = $clampCurrentDay(3);
        $prevPaidCurrentAt = $prevPaidCurrentDate->copy()->setTime(11, 15);
        if ($prevPaidCurrentAt->gt($now)) {
            $prevPaidCurrentAt = $now->copy();
        }

        $invoiceBlueprints = [
            // Current month PAID -> melengkapi Funnel Stage 6 + Kas Masuk bulan ini
            [
                'number' => self::INVOICE_PREFIX.'01',
                'order' => $ordersBySeq['08'],
                'billing_period' => $currentPeriod,
                'status' => MonthlyInvoice::STATUS_PAID,
                'issue_date' => $currentPaidIssueDate,
                'due_date' => $currentPaidIssueDate->copy()->addDays(30),
                'issued_at' => $timelineFunnelPaid['issued_at'],
                'sent_at' => $timelineFunnelPaid['sent_at'],
                'paid_date' => $currentPaidDate,
                'paid_at' => $timelineFunnelPaid['paid_at'],
                'payment_reference' => 'TRF-DEMO-SUP-01',
                'notes' => self::NOTE_MARKER.' Invoice termin 1 bulan berjalan (lunas).',
            ],
            // Current month ISSUED due soon (H+5) -> Piutang aktif & Segera Jatuh Tempo Portal RS
            [
                'number' => self::INVOICE_PREFIX.'02',
                'order' => $ordersBySeq['09'],
                'billing_period' => $currentPeriod,
                'status' => MonthlyInvoice::STATUS_ISSUED,
                'issue_date' => $currentIssuedDate,
                'due_date' => $today->copy()->addDays(5),
                'issued_at' => $timelineFunnelIssued['issued_at'],
                'sent_at' => null,
                'paid_date' => null,
                'paid_at' => null,
                'payment_reference' => null,
                'notes' => self::NOTE_MARKER.' Invoice terbit bulan berjalan (piutang segera jatuh tempo).',
            ],
            // Current month DRAFT -> tampil di ringkasan Draf admin, tersembunyi di Portal RS
            [
                'number' => self::INVOICE_PREFIX.'03',
                'order' => $ordersBySeq['10'],
                'billing_period' => $currentPeriod,
                'status' => MonthlyInvoice::STATUS_DRAFT,
                'issue_date' => $today->copy(),
                'due_date' => $today->copy()->addDays(30),
                'issued_at' => null,
                'sent_at' => null,
                'paid_date' => null,
                'paid_at' => null,
                'payment_reference' => null,
                'notes' => self::NOTE_MARKER.' Draf invoice bulan berjalan siap ditinjau dan diterbitkan.',
            ],
            // Previous month PAID in previous month -> baseline MoM Kas Masuk bulan lalu
            [
                'number' => self::INVOICE_PREFIX.'04',
                'order' => $ordersBySeq['12'],
                'billing_period' => $previousPeriod,
                'status' => MonthlyInvoice::STATUS_PAID,
                'issue_date' => $prevMonthDay(8),
                'due_date' => $prevMonthDay(8)->addDays(30),
                'issued_at' => $prevMonthDay(8)->setTime(11, 0),
                'sent_at' => $prevMonthDay(9)->setTime(9, 30),
                'paid_date' => $prevMonthDay(20),
                'paid_at' => $prevMonthDay(20)->setTime(14, 15),
                'payment_reference' => 'TRF-DEMO-SUP-04',
                'notes' => self::NOTE_MARKER.' Invoice periode bulan lalu (lunas di bulan lalu).',
            ],
            // Previous month PAID in current month -> Piutang bulan lalu & Kas Masuk bulan ini
            [
                'number' => self::INVOICE_PREFIX.'05',
                'order' => $ordersBySeq['13'],
                'billing_period' => $previousPeriod,
                'status' => MonthlyInvoice::STATUS_PAID,
                'issue_date' => $prevMonthDay(24),
                'due_date' => $prevMonthDay(24)->addDays(30),
                'issued_at' => $prevMonthDay(24)->setTime(13, 0),
                'sent_at' => $prevMonthDay(25)->setTime(10, 0),
                'paid_date' => $prevPaidCurrentDate,
                'paid_at' => $prevPaidCurrentAt,
                'payment_reference' => 'TRF-DEMO-SUP-05',
                'notes' => self::NOTE_MARKER.' Invoice periode bulan lalu (pelunasan diterima bulan ini).',
            ],
            // Previous month SENT OVERDUE (H-4) -> Piutang lewat jatuh tempo & Aging
            [
                'number' => self::INVOICE_PREFIX.'06',
                'order' => $ordersBySeq['14'],
                'billing_period' => $previousPeriod,
                'status' => MonthlyInvoice::STATUS_SENT,
                'issue_date' => $prevMonthDay(18),
                'due_date' => $today->copy()->subDays(4),
                'issued_at' => $prevMonthDay(18)->setTime(14, 0),
                'sent_at' => $prevMonthDay(19)->setTime(10, 15),
                'paid_date' => null,
                'paid_at' => null,
                'payment_reference' => null,
                'notes' => self::NOTE_MARKER.' Invoice terkirim melewati jatuh tempo untuk demo piutang & aging.',
            ],
            // Previous month SENT due soon (H+6) -> memastikan Customer 3 punya invoice final di Portal RS
            [
                'number' => self::INVOICE_PREFIX.'07',
                'order' => $ordersBySeq['15'],
                'billing_period' => $previousPeriod,
                'status' => MonthlyInvoice::STATUS_SENT,
                'issue_date' => $prevMonthDay(24),
                'due_date' => $today->copy()->addDays(6),
                'issued_at' => $prevMonthDay(24)->setTime(15, 0),
                'sent_at' => $prevMonthDay(25)->setTime(11, 0),
                'paid_date' => null,
                'paid_at' => null,
                'payment_reference' => null,
                'notes' => self::NOTE_MARKER.' Invoice terkirim periode bulan lalu (menunggu pelunasan).',
            ],
        ];

        foreach ($invoiceBlueprints as $blueprint) {
            $this->createMonthlyInvoiceIfMissing($blueprint, $actors['owner'], $actors['admin']);
        }

        return $newlyDelivered;
    }

    /**
     * @param  array{period_id: ?int, items: list<array{ingredient: Ingredient, sell: float, cost: float}>}  $menu
     * @param  array{owner: User, admin: User, gudang: User}  $actors
     * @return array{order: SupplyOrder, created: bool}
     */
    private function createSupplyOrderIfMissing(
        string $seq,
        Customer $customer,
        User $uploader,
        array $menu,
        array $actors,
        string $status,
        string $notaCategory,
        Carbon $deliveryDate,
        ?Carbon $deliveredAt,
        Carbon $submittedAt,
        Carbon $approvedAt,
        float $qtyScale,
        bool $shortWeight,
        bool $partialWeigh,
        bool $withCurrentMonthIntake,
    ): array {
        $orderNumber = self::ORDER_PREFIX.$seq;
        $notaNumber = self::NOTA_PREFIX.$seq;
        $externalPo = 'DEMO-SUP-SO-'.$seq;

        $existing = SupplyOrder::withTrashed()->where('order_number', $orderNumber)->first();
        if ($existing instanceof SupplyOrder) {
            return ['order' => $existing, 'created' => false];
        }

        $selectedEntries = array_slice($menu['items'], 0, min(3, count($menu['items'])));
        $orderDate = $deliveryDate->copy();
        $deliveryIso = $deliveryDate->toDateString();
        $orderDateIso = $orderDate->toDateString();

        $intakeId = null;
        if ($withCurrentMonthIntake) {
            $existingIntake = OrderIntake::query()->where('external_po_number', $externalPo)->first();
            if ($existingIntake instanceof OrderIntake) {
                $intakeId = $existingIntake->id;
            } else {
                $payloadItems = [];
                foreach ($selectedEntries as $idx => $entry) {
                    $qty = round((5.0 + ($idx * 3.0)) * $qtyScale, 1);
                    $payloadItems[] = [
                        'raw_name' => $entry['ingredient']->name,
                        'ingredient_id' => $entry['ingredient']->id,
                        'quantity' => $qty,
                        'unit' => $entry['ingredient']->unit,
                        'po_unit_price' => null,
                        'notes' => null,
                    ];
                }

                $intake = OrderIntake::query()->create([
                    'customer_id' => $customer->id,
                    'uploaded_by' => $uploader->id,
                    'reviewed_by' => $actors['admin']->id,
                    'reviewed_at' => $approvedAt,
                    'approved_by' => $actors['admin']->id,
                    'approved_at' => $approvedAt,
                    'source_type' => 'text',
                    'parser_engine' => 'local_text_parser',
                    'external_po_number' => $externalPo,
                    'nota_category' => $notaCategory,
                    'delivery_date' => $deliveryIso,
                    'raw_text' => "PO {$externalPo} - {$customer->name}",
                    'file_hash' => hash('sha256', $externalPo),
                    'status' => 'approved',
                    'parsed_payload' => [
                        'external_po_number' => $externalPo,
                        'po_number' => $externalPo,
                        'order_date' => $orderDateIso,
                        'delivery_date' => $deliveryIso,
                        'nota_category' => $notaCategory,
                        'submitted_at' => $submittedAt->toIso8601String(),
                        'items' => $payloadItems,
                    ],
                    'notes' => self::NOTE_MARKER.' Intake disetujui untuk alur pelengkap.',
                ]);
                $intake->forceFill([
                    'created_at' => $submittedAt,
                    'updated_at' => $approvedAt,
                ])->saveQuietly();
                $intakeId = $intake->id;
            }
        }

        $order = SupplyOrder::query()->create([
            'order_number' => $orderNumber,
            'nota_number' => $notaNumber,
            'nota_category' => $notaCategory,
            'customer_id' => $customer->id,
            'intake_id' => $intakeId,
            'external_po_number' => $externalPo,
            'source_type' => 'text',
            'order_date' => $orderDateIso,
            'delivery_date' => $deliveryIso,
            'status' => $status,
            'notes' => self::NOTE_MARKER.' Transaksi pelengkap demo rapat PT MAS.',
            'created_by' => $actors['admin']->id,
            'confirmed_by' => $actors['admin']->id,
            'confirmed_at' => $approvedAt,
            'delivered_at' => $deliveredAt,
            'delivered_by' => $deliveredAt !== null ? $actors['gudang']->id : null,
        ]);

        if ($intakeId !== null) {
            OrderIntake::query()->whereKey($intakeId)->update(['supply_order_id' => $order->id]);
        }

        foreach ($selectedEntries as $idx => $entry) {
            $qty = round((5.0 + ($idx * 3.0)) * $qtyScale, 1);
            $deliveredQty = null;

            if ($status === 'delivered') {
                $deliveredQty = ($shortWeight && $idx === 0)
                    ? round(max(0.5, $qty - 0.5), 3)
                    : $qty;
            } elseif ($partialWeigh && $idx === 0) {
                $deliveredQty = round(max(0.5, $qty * 0.6), 3);
            }

            $effectiveQty = $deliveredQty ?? $qty;
            $sell = $entry['sell'];
            $cost = $entry['cost'];

            SupplyOrderItem::query()->create([
                'supply_order_id' => $order->id,
                'price_period_id' => $menu['period_id'],
                'ingredient_id' => $entry['ingredient']->id,
                'raw_item_name' => $entry['ingredient']->name,
                'unit' => $entry['ingredient']->unit,
                'quantity' => $qty,
                'delivered_quantity' => $deliveredQty,
                'unit_sell_price' => $sell,
                'unit_cost_price' => round($cost, 2),
                'unit_cost_snapshot' => round($cost, 4),
                'is_cost_complete' => true,
                'subtotal_sell' => round($effectiveQty * $sell, 2),
                'subtotal_cost' => round($effectiveQty * $cost, 2),
            ]);
        }

        $order->recalculateTotals();
        $order->load('items');

        return ['order' => $order, 'created' => true];
    }

    /**
     * @param  array{
     *     number: string,
     *     order: SupplyOrder,
     *     billing_period: string,
     *     status: string,
     *     issue_date: Carbon,
     *     due_date: Carbon,
     *     issued_at: ?Carbon,
     *     sent_at: ?Carbon,
     *     paid_date: ?Carbon,
     *     paid_at: ?Carbon,
     *     payment_reference: ?string,
     *     notes: string
     * }  $blueprint
     */
    private function createMonthlyInvoiceIfMissing(array $blueprint, User $owner, User $admin): void
    {
        if (MonthlyInvoice::query()->where('invoice_number', $blueprint['number'])->exists()) {
            return;
        }

        $order = $blueprint['order'];
        if ($order->monthly_invoice_id !== null) {
            return;
        }

        $total = round((float) $order->total_sell_amount, 2);
        $termDays = max(1, (int) $blueprint['issue_date']->diffInDays($blueprint['due_date']));
        $status = $blueprint['status'];

        $auditTrail = [
            [
                'type' => 'draft_created',
                'at' => ($blueprint['issued_at'] ?? $blueprint['issue_date']->copy()->setTime(9, 0))->copy()->subMinutes(15)->toIso8601String(),
                'actor_id' => $admin->id,
                'actor_name' => $admin->name,
                'detail' => "Draf invoice disiapkan dari 1 nota terealisasi periode {$blueprint['billing_period']}.",
                'nota_count' => 1,
                'total_amount' => $total,
            ],
        ];

        if ($blueprint['issued_at'] instanceof Carbon) {
            $auditTrail[] = [
                'type' => 'issued',
                'at' => $blueprint['issued_at']->toIso8601String(),
                'actor_id' => $admin->id,
                'actor_name' => $admin->name,
                'detail' => "Invoice diterbitkan (1 nota, jatuh tempo {$blueprint['due_date']->toDateString()}). Piutang tercatat.",
                'total_amount' => $total,
                'issue_date' => $blueprint['issue_date']->toDateString(),
                'due_date' => $blueprint['due_date']->toDateString(),
            ];
        }

        if ($blueprint['sent_at'] instanceof Carbon) {
            $auditTrail[] = [
                'type' => 'sent',
                'at' => $blueprint['sent_at']->toIso8601String(),
                'actor_id' => $admin->id,
                'actor_name' => $admin->name,
                'detail' => 'Invoice dikirim ke pihak keuangan Rumah Sakit.',
            ];
        }

        if ($status === MonthlyInvoice::STATUS_PAID && $blueprint['paid_at'] instanceof Carbon && $blueprint['paid_date'] instanceof Carbon) {
            $auditTrail[] = [
                'type' => 'paid',
                'at' => $blueprint['paid_at']->toIso8601String(),
                'actor_id' => $owner->id,
                'actor_name' => $owner->name,
                'detail' => "Pelunasan diverifikasi lunas ({$blueprint['payment_reference']}) sebesar Rp ".number_format($total, 0, ',', '.').'.',
                'paid_date' => $blueprint['paid_date']->toDateString(),
                'paid_amount' => $total,
                'payment_reference' => $blueprint['payment_reference'],
            ];
        }

        $invoice = MonthlyInvoice::query()->create([
            'invoice_number' => $blueprint['number'],
            'customer_id' => $order->customer_id,
            'billing_period' => $blueprint['billing_period'],
            'issue_date' => $blueprint['issue_date']->toDateString(),
            'due_date' => $blueprint['due_date']->toDateString(),
            'payment_term_days' => $termDays,
            'status' => $status,
            'total_amount' => $total,
            'adjustment_amount' => 0.0,
            'nota_count' => 1,
            'issued_at' => $blueprint['issued_at'],
            'issued_by' => $blueprint['issued_at'] !== null ? $admin->id : null,
            'sent_at' => $blueprint['sent_at'],
            'sent_by' => $blueprint['sent_at'] !== null ? $admin->id : null,
            'paid_at' => $blueprint['paid_at'],
            'paid_date' => $blueprint['paid_date']?->toDateString(),
            'paid_amount' => $status === MonthlyInvoice::STATUS_PAID ? $total : null,
            'paid_by' => $status === MonthlyInvoice::STATUS_PAID ? $owner->id : null,
            'payment_reference' => $blueprint['payment_reference'],
            'notes' => $blueprint['notes'],
            'audit_trail' => $auditTrail,
            'created_by' => $admin->id,
        ]);

        $order->update(['monthly_invoice_id' => $invoice->id]);
    }

    private function seedOperationalExpenses(
        User $owner,
        Carbon $today,
        Carbon $monthStart,
        Carbon $prevMonthStart,
    ): void {
        if (OperationalExpense::query()->where('description', 'like', self::EXPENSE_MARKER.'%')->exists()) {
            return;
        }

        $clampCurrent = static function (int $daysBack) use ($today, $monthStart): string {
            $d = $today->copy()->subDays($daysBack);

            return ($d->lt($monthStart) ? $monthStart : $d)->toDateString();
        };
        $prevDate = static fn (int $day): string => $prevMonthStart
            ->copy()
            ->addDays(min($day - 1, $prevMonthStart->daysInMonth - 1))
            ->toDateString();

        $expenses = [
            [$clampCurrent(9), 'manpower', self::EXPENSE_MARKER.' Upah sortir, timbang & packing operasional RS', 450000.0],
            [$clampCurrent(4), 'transport', self::EXPENSE_MARKER.' BBM & tol armada kirim cold-box harian', 320000.0],
            [$clampCurrent(1), 'waste', self::EXPENSE_MARKER.' Susut sortir sayur segar pasca penerimaan pasar', 140000.0],
            [$prevDate(12), 'manpower', self::EXPENSE_MARKER.' Upah operasional timbang bulan lalu', 420000.0],
            [$prevDate(20), 'transport', self::EXPENSE_MARKER.' Distribusi armada antar-kota bulan lalu', 310000.0],
        ];

        foreach ($expenses as [$date, $category, $description, $amount]) {
            OperationalExpense::query()->create([
                'expense_date' => $date,
                'category' => $category,
                'description' => $description,
                'amount' => $amount,
                'created_by' => $owner->id,
            ]);
        }
    }

    private function seedMonthlyTargets(User $owner, string $currentPeriod, string $previousPeriod): void
    {
        if (! Schema::hasTable('monthly_targets')) {
            return;
        }

        $targets = [
            $currentPeriod => [
                'revenue' => 25000000.00,
                'margin_percent' => 18.00,
                'cash_in' => 15000000.00,
            ],
            $previousPeriod => [
                'revenue' => 22000000.00,
                'margin_percent' => 17.50,
                'cash_in' => 14000000.00,
            ],
        ];

        foreach ($targets as $period => $values) {
            if (DB::table('monthly_targets')->where('period', $period)->exists()) {
                continue;
            }

            DB::table('monthly_targets')->insert([
                'period' => $period,
                'revenue' => $values['revenue'],
                'margin_percent' => $values['margin_percent'],
                'cash_in' => $values['cash_in'],
                'updated_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Seed mutasi Kartu Stok dari pengiriman & penerimaan demo terbaru sambil memastikan saldo awal
     * per bahan tetap non-negatif tanpa mengubah current_stock riil.
     *
     * @param  list<SupplyOrder>  $deliveredOrders
     * @param  list<MaterialReceipt>  $confirmedReceipts
     */
    private function seedBalancedStockTransactions(
        array $deliveredOrders,
        array $confirmedReceipts,
        User $gudang,
    ): void {
        $affectedIds = [];
        foreach ($deliveredOrders as $order) {
            foreach ($order->items as $item) {
                if ($item->ingredient_id !== null) {
                    $affectedIds[(int) $item->ingredient_id] = true;
                }
            }
        }
        foreach ($confirmedReceipts as $receipt) {
            foreach ($receipt->details as $detail) {
                if ($detail->ingredient_id !== null) {
                    $affectedIds[(int) $detail->ingredient_id] = true;
                }
            }
        }

        if ($affectedIds === []) {
            return;
        }

        $ingredientIds = array_keys($affectedIds);
        $currentStocks = Ingredient::withTrashed()
            ->whereIntegerInRaw('id', $ingredientIds)
            ->pluck('current_stock', 'id')
            ->map(static fn (mixed $v): float => (float) $v)
            ->all();

        $netDeltaByIngredient = [];
        $existingTxs = IngredientStockTransaction::query()
            ->whereIntegerInRaw('ingredient_id', $ingredientIds)
            ->get(['ingredient_id', 'transaction_type', 'quantity']);

        foreach ($existingTxs as $tx) {
            $ingId = (int) $tx->ingredient_id;
            $qty = (float) $tx->quantity;
            $signed = match (strtolower((string) $tx->transaction_type)) {
                'in' => abs($qty),
                'out' => -abs($qty),
                default => $qty,
            };
            $netDeltaByIngredient[$ingId] = round(($netDeltaByIngredient[$ingId] ?? 0.0) + $signed, 3);
        }

        $existingDeltaByIngredient = $netDeltaByIngredient;
        $addedInByIngredient = [];

        foreach ($deliveredOrders as $order) {
            $txDate = $order->realizationDate()->toDateString();
            foreach ($order->items as $item) {
                $ingId = $item->ingredient_id !== null ? (int) $item->ingredient_id : null;
                $qty = round($item->effectiveQuantity(), 3);
                if ($ingId === null || $qty <= 0.0) {
                    continue;
                }

                $alreadyLogged = IngredientStockTransaction::withTrashed()
                    ->where('reference_type', 'supply_order')
                    ->where('reference_id', $order->id)
                    ->where('ingredient_id', $ingId)
                    ->exists();

                if ($alreadyLogged) {
                    continue;
                }

                IngredientStockTransaction::query()->create([
                    'ingredient_id' => $ingId,
                    'transaction_type' => 'out',
                    'quantity' => $qty,
                    'transaction_date' => $txDate,
                    'reference_type' => 'supply_order',
                    'reference_id' => $order->id,
                    'notes' => "Pengiriman {$order->order_number}",
                    'created_by' => $gudang->id,
                ]);
                $netDeltaByIngredient[$ingId] = round(($netDeltaByIngredient[$ingId] ?? 0.0) - $qty, 3);
            }
        }

        // Prioritaskan nota pembelian terbaru agar Kartu Stok halaman awal terisi tanpa saldo awal maupun berjalan negatif
        $recentReceipts = array_reverse($confirmedReceipts);
        foreach ($recentReceipts as $receipt) {
            $txDate = ($receipt->receipt_date ?? $receipt->purchase_date)?->toDateString() ?? today()->toDateString();
            foreach ($receipt->details as $detail) {
                $ingId = $detail->ingredient_id !== null ? (int) $detail->ingredient_id : null;
                $qty = round((float) $detail->quantity, 3);
                if ($ingId === null || $qty <= 0.0 || ! $detail->condition->isAccepted()) {
                    continue;
                }

                $alreadyLogged = IngredientStockTransaction::withTrashed()
                    ->where('reference_type', 'material_receipt')
                    ->where('reference_id', $receipt->id)
                    ->where('ingredient_id', $ingId)
                    ->exists();

                if ($alreadyLogged) {
                    continue;
                }

                $stock = (float) ($currentStocks[$ingId] ?? 0.0);
                $existingDelta = (float) ($existingDeltaByIngredient[$ingId] ?? 0.0);
                $projectedAddedIn = round(($addedInByIngredient[$ingId] ?? 0.0) + $qty, 3);
                $projectedDelta = round(($netDeltaByIngredient[$ingId] ?? 0.0) + $qty, 3);
                if (($stock - $projectedDelta) < 0.0 || ($stock - $existingDelta - $projectedAddedIn) < 0.0) {
                    continue;
                }

                IngredientStockTransaction::query()->create([
                    'ingredient_id' => $ingId,
                    'transaction_type' => 'in',
                    'quantity' => $qty,
                    'transaction_date' => $txDate,
                    'reference_type' => 'material_receipt',
                    'reference_id' => $receipt->id,
                    'notes' => "Penerimaan {$receipt->receipt_number}",
                    'created_by' => $gudang->id,
                ]);
                $netDeltaByIngredient[$ingId] = $projectedDelta;
                $addedInByIngredient[$ingId] = $projectedAddedIn;
            }
        }
    }

    private function safeOrderDateForCustomer(Customer $customer, string $preferredIso, string $fallbackIso): string
    {
        try {
            PricePeriodService::quote($preferredIso, (int) $customer->id);

            return $preferredIso;
        } catch (\Throwable) {
            return $fallbackIso;
        }
    }

    private function clampedTimestampInCurrentMonth(Carbon $now, Carbon $monthStart, int $minutesAgo): Carbon
    {
        $candidate = $now->copy()->subMinutes($minutesAgo);

        return $candidate->lt($monthStart) ? $monthStart->copy() : $candidate;
    }

    /**
     * Susun urutan timestamp kronologis valid dalam bulan berjalan (aman bahkan di tanggal 1 pagi).
     *
     * @return array{
     *     delivery_date: Carbon,
     *     submitted_at: Carbon,
     *     approved_at: Carbon,
     *     delivered_at: Carbon,
     *     issued_at: Carbon,
     *     sent_at: Carbon,
     *     paid_at: Carbon
     * }
     */
    private function buildFunnelTimeline(Carbon $monthStart, Carbon $now, Carbon $anchorDate): array
    {
        $effectiveAnchor = $anchorDate->lt($monthStart) ? $monthStart->copy() : $anchorDate->copy();
        $todayStart = $now->copy()->startOfDay();

        if ($effectiveAnchor->lt($todayStart)) {
            $submitted = $effectiveAnchor->copy()->setTime(7, 30);
            $approved = $effectiveAnchor->copy()->setTime(8, 30);
            $delivered = $effectiveAnchor->copy()->setTime(10, 30);
            $issued = $effectiveAnchor->copy()->addDay()->setTime(9, 0);
            if ($issued->gt($now)) {
                $issued = $now->copy();
            }
            $sent = $issued->copy()->addMinutes(30);
            if ($sent->gt($now)) {
                $sent = $now->copy();
            }
            $paid = $effectiveAnchor->copy()->addDays(2)->setTime(14, 0);
            if ($paid->gt($now)) {
                $paid = $now->copy();
            }
            if ($paid->lt($sent)) {
                $paid = $sent->copy();
            }

            return [
                'delivery_date' => $effectiveAnchor->copy()->startOfDay(),
                'submitted_at' => $submitted,
                'approved_at' => $approved,
                'delivered_at' => $delivered,
                'issued_at' => $issued,
                'sent_at' => $sent,
                'paid_at' => $paid,
            ];
        }

        // Hari berjalan (termasuk tanggal 1 awal bulan): bagi rentang [todayStart..now] secara monotonik
        $elapsedTodaySeconds = max(0, (int) $todayStart->diffInSeconds($now, false));
        $step = static fn (float $ratio): Carbon => $todayStart
            ->copy()
            ->addSeconds((int) floor($elapsedTodaySeconds * $ratio));

        return [
            'delivery_date' => $todayStart->copy(),
            'submitted_at' => $step(0.15),
            'approved_at' => $step(0.30),
            'delivered_at' => $step(0.50),
            'issued_at' => $step(0.68),
            'sent_at' => $step(0.80),
            'paid_at' => $step(0.95),
        ];
    }
}
