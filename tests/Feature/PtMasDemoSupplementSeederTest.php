<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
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
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\OrderIntakeApprovalService;
use Database\Seeders\HerminaPilotSeeder;
use Database\Seeders\PtMasDemoSeeder;
use Database\Seeders\PtMasDemoSupplementSeeder;
use Database\Seeders\PurchasePriceLocalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class PtMasDemoSupplementSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_environment_is_strictly_blocked_while_staging_is_allowed(): void
    {
        $originalEnv = $this->app['env'];

        $this->app['env'] = 'production';
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('local, testing, atau staging');
            (new PtMasDemoSupplementSeeder)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_receipt_uses_restored_named_supplier_even_when_another_supplier_is_active(): void
    {
        User::factory()->superAdmin()->create();
        $this->seed(HerminaPilotSeeder::class);
        Supplier::factory()->create(['name' => 'Pemasok Lain', 'is_active' => true]);
        $supplier = Supplier::factory()->create(['name' => 'Pasar Induk Gadang (Sayur & Buah)', 'is_active' => false]);
        $supplier->delete();

        $this->seed(PtMasDemoSupplementSeeder::class);

        $supplier->refresh();
        $this->assertFalse($supplier->trashed());
        $this->assertTrue($supplier->is_active);
        $this->assertDatabaseHas('material_receipts', [
            'receipt_number' => PtMasDemoSupplementSeeder::RECEIPT_PREFIX.'002',
            'supplier_id' => $supplier->id,
        ]);
    }

    public function test_staging_environment_runs_safely_after_hermina_pilot_seeder(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 31, 9, 30, 0, $tz));

        User::factory()->superAdmin()->create();
        $this->seed(HerminaPilotSeeder::class);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'staging';
        try {
            (new PtMasDemoSupplementSeeder)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertGreaterThanOrEqual(
            15,
            SupplyOrder::query()->where('order_number', 'like', PtMasDemoSupplementSeeder::ORDER_PREFIX.'%')->count(),
        );
        $this->assertSame(
            7,
            MonthlyInvoice::query()->where('invoice_number', 'like', PtMasDemoSupplementSeeder::INVOICE_PREFIX.'%')->count(),
        );
    }

    public function test_supplement_after_hermina_pilot_populates_all_four_roles_without_overwriting_real_data(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 31, 9, 30, 0, $tz));

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();

        $this->seed(HerminaPilotSeeder::class);

        $existingPasswords = User::query()->orderBy('id')->pluck('password', 'id');
        $existingIngredientsSnapshot = Ingredient::query()
            ->orderBy('id')
            ->get(['id', 'current_stock', 'minimum_stock', 'standard_price', 'average_unit_cost', 'selling_price'])
            ->keyBy('id')
            ->toArray();
        $existingPricePeriods = DB::table('price_periods')
            ->orderBy('id')
            ->get(['id', 'customer_id', 'starts_on', 'ends_on', 'prices', 'published_at'])
            ->keyBy('id')
            ->map(static fn (object $row): array => (array) $row)
            ->toArray();
        $existingPilotOrders = SupplyOrder::query()
            ->where('external_po_number', 'like', 'DEMO-HERMINA-%')
            ->orderBy('id')
            ->pluck('total_sell_amount', 'id')
            ->toArray();

        $this->seed(PtMasDemoSupplementSeeder::class);

        // 1. Data riil/lama tidak tertimpa
        $this->assertEquals(
            $existingPasswords,
            User::query()->whereIn('id', $existingPasswords->keys())->orderBy('id')->pluck('password', 'id'),
        );
        foreach ($existingIngredientsSnapshot as $ingId => $before) {
            $after = Ingredient::query()->findOrFail($ingId);
            $this->assertSame((string) $before['current_stock'], (string) $after->current_stock);
            $this->assertSame((string) $before['minimum_stock'], (string) $after->minimum_stock);
            $this->assertSame((string) $before['standard_price'], (string) $after->standard_price);
            $this->assertSame((string) $before['selling_price'], (string) $after->selling_price);
        }
        foreach ($existingPricePeriods as $periodId => $before) {
            $after = (array) DB::table('price_periods')->where('id', $periodId)->first(['id', 'customer_id', 'starts_on', 'ends_on', 'prices', 'published_at']);
            $this->assertSame($before, $after);
        }
        $this->assertSame(
            $existingPilotOrders,
            SupplyOrder::query()->where('external_po_number', 'like', 'DEMO-HERMINA-%')->orderBy('id')->pluck('total_sell_amount', 'id')->toArray(),
        );
        $this->assertDatabaseMissing('supply_order_items', ['is_cost_complete' => false]);

        // 2. Super Admin (Pemilik): Dashboard BI, PO Tinjau, Belanja & Packing, Nota, Invoice, Harga Beli, Harga Jual, Riwayat, PO Vendor
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->where('canViewProfit', true)
                ->where('heroMetrics.revenue', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.profit', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.cogs', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.margin_pct', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.cash_in_total', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.receivables_total', fn ($v) => (float) $v > 0)
                ->where('biFinance.previous.revenue', fn ($v) => (float) $v > 0)
                ->where('biFinance.previous.cash_in_total', fn ($v) => (float) $v > 0)
                ->where('monthlyTargets.revenue', fn ($v) => (float) $v > 0)
                ->where('biFunnel.0.count', fn ($v) => (int) $v >= 10)
                ->where('biFunnel.5.count', fn ($v) => (int) $v >= 1)
                ->where('dailyTrend.points', fn ($pts) => count($pts) > 0)
                ->where('expenses', fn ($rows) => count($rows) >= 3)
                ->where('recentPriceLogs', fn ($rows) => count($rows) >= 4)
                ->where('purchasePriceAnalytics.active_price_period_label', fn ($v) => is_string($v) && $v !== '')
                ->where('purchasePriceAnalytics.items', fn ($rows) => count($rows) >= 5)
            );

        $this->actingAs($superAdmin)
            ->get(route('order-intakes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intakes', fn ($rows) => count($rows) >= 3)
            );

        $reviewIntake = OrderIntake::query()
            ->where('external_po_number', PtMasDemoSupplementSeeder::INTAKE_PREFIX.'REV-01')
            ->firstOrFail();
        $this->actingAs($superAdmin)
            ->get(route('order-intakes.review', $reviewIntake))
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get(route('shopping-list.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows', fn ($rows) => count($rows) >= 3)
                ->where('combinedTotals', fn ($rows) => count($rows) >= 1)
                ->where('overdueCount', fn ($v) => (int) $v >= 1)
                ->where('upcomingCount', fn ($v) => (int) $v >= 1)
            );

        $this->actingAs($superAdmin)
            ->get(route('supply-orders.index', ['tab' => 'nota']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders', fn ($rows) => count($rows) >= 2)
            );

        $this->actingAs($superAdmin)
            ->get(route('monthly-invoices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('billingSummary.draft_count', fn ($v) => (int) $v >= 1)
                ->where('billingSummary.receivable_count', fn ($v) => (int) $v >= 3)
                ->where('billingSummary.overdue_count', fn ($v) => (int) $v >= 1)
                ->where('billingSummary.paid_count', fn ($v) => (int) $v >= 3)
                ->where('invoices', fn ($rows) => count($rows) >= 7)
            );

        /** @var Ingredient $ayam */
        $ayam = Ingredient::query()->whereRaw('LOWER(name) = ?', ['ayam dada/paha'])->firstOrFail();
        $todayIso = now($tz)->toDateString();
        $start30Iso = now($tz)->subDays(29)->toDateString();

        $this->actingAs($superAdmin)
            ->get(route('admin.purchase-prices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchasePrices/Index')
                ->where('initialIngredientId', $ayam->id)
            );

        $this->actingAs($superAdmin)
            ->getJson(route('admin.price-periods.purchase-reference', [
                'starts_on' => $todayIso,
                'ingredient_ids' => [$ayam->id],
                'reference_start' => $start30Iso,
                'reference_end' => $todayIso,
            ]))
            ->assertOk()
            ->assertJsonPath('items.0.ingredient_id', $ayam->id)
            ->assertJson(fn ($json) => $json
                ->where('items.0.daily_trend', fn ($trend) => count($trend) >= 8)
                ->where('items.0.multi_price_dates', fn ($dates) => count($dates) >= 1)
                ->where('items.0.market_notes', fn ($notes) => count($notes) >= 3)
                ->etc()
            );

        $this->actingAs($superAdmin)
            ->getJson(route('admin.price-periods.purchase-reference', [
                'starts_on' => $todayIso,
                'ingredient_ids' => [$ayam->id],
            ]))
            ->assertOk()
            ->assertJson(fn ($json) => $json
                ->where('items.0.weighted_avg_buy_price', fn ($v) => (float) $v > 0)
                ->etc()
            );

        $this->actingAs($superAdmin)
            ->getJson(route('admin.price-periods.purchase-reference', [
                'starts_on' => $todayIso,
                'ingredient_ids' => [$ayam->id],
                'reference_start' => $todayIso,
                'reference_end' => $todayIso,
            ]))
            ->assertOk()
            ->assertJson(fn ($json) => $json
                ->where('items.0.transactions', fn ($txs) => count($txs) >= 1)
                ->etc()
            );

        $this->actingAs($superAdmin)
            ->get(route('admin.price-periods.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('periods', function ($periods): bool {
                    $list = collect($periods);

                    return $list->contains(static fn ($row): bool => ($row['published_at'] ?? null) !== null)
                        && $list->contains(static fn ($row): bool => ($row['published_at'] ?? null) === null && ! empty($row['reference_start']));
                })
            );

        $this->actingAs($superAdmin)->get(route('transaction-history.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('purchase-orders.index'))->assertOk();

        // 3. Admin Operasional: akses operasional RS tanpa kebocoran laba/margin/harga beli
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewProfit', false)
                ->where('heroMetrics.revenue', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.profit', null)
                ->where('expenses', [])
                ->where('purchasePriceAnalytics', null)
                ->where('ownerReport', null)
            );
        $this->actingAs($admin)->get(route('order-intakes.index'))->assertOk();
        $this->actingAs($admin)->get(route('supply-orders.index', ['tab' => 'nota']))->assertOk();
        $this->actingAs($admin)->get(route('monthly-invoices.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.price-periods.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.purchase-prices.index'))->assertForbidden();

        // 4. Gudang: stok menipis, penerimaan menunggu konfirmasi, antrean hari ini, kartu stok non-negatif, bebas harga jual
        $this->actingAs($gudang)
            ->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasGudang')
                ->where('stats.shopping_today_count', fn ($v) => (int) $v >= 3)
                ->where('stats.overdue_fulfillment_count', fn ($v) => (int) $v >= 1)
                ->where('stats.delivered_today', fn ($v) => (int) $v >= 2)
                ->where('stats.pending_receipts', fn ($v) => (int) $v >= 2)
                ->where('stats.low_stock_count', fn ($v) => (int) $v >= 2)
                ->where('deliveryQuality.total_delivered', fn ($v) => (int) $v >= 6)
            );

        $this->actingAs($gudang)
            ->get(route('shopping-list.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows', function ($rows): bool {
                    if (count($rows) < 3) {
                        return false;
                    }
                    foreach ($rows as $row) {
                        foreach ($row['lines'] as $line) {
                            if (array_key_exists('unit_sell_price', $line)) {
                                return false;
                            }
                        }
                    }

                    return true;
                })
            );

        $this->actingAs($gudang)
            ->get(route('material-receipts.index'))
            ->assertOk();

        $this->actingAs($gudang)
            ->get(route('stock-cards.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('transactions.data', function ($rows): bool {
                    if (count($rows) === 0) {
                        return false;
                    }
                    foreach ($rows as $row) {
                        if ($row['balance_after'] === null || (float) $row['balance_after'] < 0) {
                            return false;
                        }
                    }

                    return true;
                })
            );

        // 5. Portal RS: semua 4 akun RS Hermina terisi & terisolasi per customer_id tanpa bocor harga beli/draf invoice
        $herminaCustomers = Customer::query()
            ->whereIn('nota_code', ['HTKP', 'HKPN', 'HPSN', 'HBBD'])
            ->orderBy('id')
            ->get();
        $this->assertCount(4, $herminaCustomers);

        foreach ($herminaCustomers as $customer) {
            $portalUser = User::query()
                ->where('customer_id', $customer->id)
                ->where('role', 'customer')
                ->where('status', 'aktif')
                ->firstOrFail();

            $this->actingAs($portalUser)
                ->get(route('portal.dashboard'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('CustomerPortal/Dashboard')
                    ->where('customer.id', $customer->id)
                    ->where('spendAnalytics.current_spend', fn ($v) => (float) $v > 0)
                    ->where('spendAnalytics.previous_spend', fn ($v) => (float) $v > 0)
                    ->where('spendAnalytics.top_categories', fn ($rows) => count($rows) >= 1)
                    ->where('recentOrders', fn ($rows) => count($rows) >= 2)
                );

            $this->actingAs($portalUser)
                ->get(route('portal.orders.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('orders', function ($orders) use ($customer): bool {
                        if (count($orders) < 2) {
                            return false;
                        }
                        foreach ($orders as $order) {
                            if ((int) $order['customer_id'] !== (int) $customer->id) {
                                return false;
                            }
                        }

                        return true;
                    })
                );

            $this->actingAs($portalUser)
                ->get(route('portal.invoices.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('invoices', function ($invoices): bool {
                        if (count($invoices) < 1) {
                            return false;
                        }
                        foreach ($invoices as $invoice) {
                            if (($invoice['status'] ?? null) === MonthlyInvoice::STATUS_DRAFT) {
                                return false;
                            }
                        }

                        return true;
                    })
                );

            $this->actingAs($portalUser)
                ->get(route('portal.catalog'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('items.data', function ($items): bool {
                        if (count($items) < 1) {
                            return false;
                        }
                        foreach ($items as $item) {
                            if (array_key_exists('standard_price', $item) || array_key_exists('average_unit_cost', $item)) {
                                return false;
                            }
                        }

                        return true;
                    })
                );
        }
    }

    public function test_supplement_coexists_with_pt_mas_demo_seeder_local_purchase_prices_and_real_targets(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 31, 10, 0, 0, $tz));

        $this->seed(PtMasDemoSeeder::class);
        $this->seed(PurchasePriceLocalSeeder::class);

        $owner = User::query()->where('email', 'admin@ptmas.test')->firstOrFail();
        DB::table('monthly_targets')->insert([
            'period' => '2026-12',
            'revenue' => 99999999.00,
            'margin_percent' => 21.50,
            'cash_in' => 88888888.00,
            'updated_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var Ingredient $ayam */
        $ayam = Ingredient::query()->whereRaw('LOWER(name) = ?', ['ayam dada/paha'])->firstOrFail();
        $userNote = MarketPriceNote::query()->create([
            'ingredient_id' => $ayam->id,
            'unit' => 'kg',
            'date' => '2026-12-31',
            'price' => 36150.00,
            'reason' => 'Catatan riil pemilik hari ini',
            'previous_id' => null,
            'initial_slot' => 1,
            'changed_by' => $owner->id,
            'recorded_at' => now(),
        ]);

        $globalPublishedBefore = DB::table('price_periods')
            ->whereNull('customer_id')
            ->whereNotNull('published_at')
            ->count();
        $localReceiptBefore = MaterialReceipt::query()
            ->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')
            ->count();
        $ayamStockBefore = (string) $ayam->current_stock;

        $this->seed(PtMasDemoSupplementSeeder::class);

        // Target riil, catatan pasar riil, nota lokal, stok riil, dan periode harga global lama tetap utuh
        $targetRow = DB::table('monthly_targets')->where('period', '2026-12')->first();
        $this->assertSame(99999999.0, (float) $targetRow->revenue);
        $this->assertDatabaseHas('market_price_notes', [
            'id' => $userNote->id,
            'reason' => 'Catatan riil pemilik hari ini',
        ]);
        $this->assertSame(
            $localReceiptBefore,
            MaterialReceipt::query()->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')->count(),
        );
        $this->assertSame(
            $globalPublishedBefore,
            DB::table('price_periods')->whereNull('customer_id')->whereNotNull('published_at')->count(),
        );
        $this->assertSame($ayamStockBefore, (string) $ayam->fresh()->current_stock);

        // Seluruh akun demo lokal dapat mengakses halaman utamanya tanpa error
        $opsAdmin = User::query()->where('email', 'operasional@ptmas.test')->firstOrFail();
        $gudang = User::query()->where('email', 'gudang@ptmas.test')->firstOrFail();
        $custMalang = User::query()->where('email', 'customer@rsmalang.test')->firstOrFail();
        $custPasuruan = User::query()->where('email', 'customer@rspasuruan.test')->firstOrFail();

        $this->actingAs($owner)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($opsAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($gudang)->get(route('gudang.dashboard'))->assertOk();
        $this->actingAs($custMalang)->get(route('portal.dashboard'))->assertOk();
        $this->actingAs($custPasuruan)->get(route('portal.dashboard'))->assertOk();
    }

    public function test_rerun_is_idempotent_same_day_and_next_day_without_reverting_post_seed_changes(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 30, 10, 0, 0, $tz));

        $superAdmin = User::factory()->superAdmin()->create();
        $this->seed(HerminaPilotSeeder::class);
        $this->seed(PtMasDemoSupplementSeeder::class);

        $snapshotCounts = fn (): array => [
            'customers' => Customer::withTrashed()->count(),
            'users' => User::withTrashed()->count(),
            'suppliers' => Supplier::withTrashed()->count(),
            'ingredients' => Ingredient::withTrashed()->count(),
            'price_periods' => DB::table('price_periods')->count(),
            'order_intakes' => OrderIntake::query()->count(),
            'supply_orders' => SupplyOrder::withTrashed()->count(),
            'supply_order_items' => SupplyOrderItem::query()->count(),
            'monthly_invoices' => MonthlyInvoice::query()->count(),
            'material_receipts' => MaterialReceipt::withTrashed()->count(),
            'material_receipt_details' => MaterialReceiptDetail::withTrashed()->count(),
            'market_price_notes' => MarketPriceNote::query()->count(),
            'ingredient_price_logs' => IngredientPriceLog::query()->count(),
            'operational_expenses' => OperationalExpense::query()->count(),
            'monthly_targets' => DB::table('monthly_targets')->count(),
            'purchase_orders' => PurchaseOrder::withTrashed()->count(),
            'stock_transactions' => IngredientStockTransaction::withTrashed()->count(),
        ];

        $afterFirst = $snapshotCounts();

        // Simulasikan perubahan nyata pasca-seeding (user mengonfirmasi salah satu penerimaan)
        $pendingReceipt = MaterialReceipt::query()
            ->where('receipt_number', PtMasDemoSupplementSeeder::RECEIPT_PREFIX.'PEND-01')
            ->firstOrFail();
        $pendingReceipt->update([
            'status' => MaterialReceiptStatus::Confirmed->value,
            'confirmed_by' => $superAdmin->id,
            'confirmed_at' => now(),
        ]);

        // Rerun di hari yang sama
        $this->seed(PtMasDemoSupplementSeeder::class);
        $this->assertSame($afterFirst, $snapshotCounts());
        $this->assertSame(MaterialReceiptStatus::Confirmed->value, $pendingReceipt->fresh()->status);

        // Rerun di hari berikutnya
        $this->travelTo(Carbon::create(2026, 12, 31, 10, 0, 0, $tz));
        $this->seed(PtMasDemoSupplementSeeder::class);
        $this->assertSame($afterFirst, $snapshotCounts());
        $this->assertSame(MaterialReceiptStatus::Confirmed->value, $pendingReceipt->fresh()->status);
    }

    public function test_relative_dates_remain_valid_on_first_day_of_january(): void
    {
        $this->assertCrossMonthBoundaryValid('2027-01-01 09:00:00');
    }

    public function test_relative_dates_remain_valid_on_first_day_of_march_after_february(): void
    {
        $this->assertCrossMonthBoundaryValid('2027-03-01 08:30:00');
    }

    public function test_fallback_handles_single_active_hospital_without_crashing(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 31, 9, 0, 0, $tz));

        $superAdmin = User::factory()->superAdmin()->create();
        $hospital = Customer::factory()->create([
            'name' => 'RS Tunggal Uji',
            'city' => 'Malang',
            'nota_code' => 'RSTU',
            'is_active' => true,
        ]);
        $portalUser = User::factory()->customer($hospital->id)->create();

        $this->seed(PtMasDemoSupplementSeeder::class);

        $this->actingAs($superAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($portalUser)->get(route('portal.dashboard'))->assertOk();
        $this->actingAs($portalUser)->get(route('portal.invoices.index'))->assertOk();
    }

    public function test_seeded_needs_review_intake_can_be_approved_live_during_demo(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 31, 9, 30, 0, $tz));

        $superAdmin = User::factory()->superAdmin()->create();
        $this->seed(HerminaPilotSeeder::class);
        $this->seed(PtMasDemoSupplementSeeder::class);

        $intake = OrderIntake::query()
            ->where('external_po_number', PtMasDemoSupplementSeeder::INTAKE_PREFIX.'REV-01')
            ->firstOrFail();

        $payload = $intake->parsed_payload;
        $order = app(OrderIntakeApprovalService::class)->approve($intake, [
            'order_date' => $payload['order_date'],
            'delivery_date' => $payload['delivery_date'],
            'nota_category' => $payload['nota_category'],
            'po_number' => $payload['po_number'],
            'confirmed_price_source' => null,
            'items' => $payload['items'],
        ], $superAdmin);

        $this->assertSame('approved', $intake->fresh()->status);
        $this->assertSame('confirmed', $order->status);
        $this->assertGreaterThan(0, (float) $order->total_sell_amount);
    }

    public function test_missing_prerequisites_throw_clear_runtime_exception(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Super Admin/Admin aktif');

        (new PtMasDemoSupplementSeeder)->run();
    }

    private function assertCrossMonthBoundaryValid(string $timestamp): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::createFromFormat('Y-m-d H:i:s', $timestamp, $tz));

        $superAdmin = User::factory()->superAdmin()->create();
        $this->seed(HerminaPilotSeeder::class);
        $this->seed(PtMasDemoSupplementSeeder::class);

        foreach (MonthlyInvoice::query()->get() as $invoice) {
            $this->assertTrue(
                $invoice->due_date->greaterThanOrEqualTo($invoice->issue_date),
                "Invoice {$invoice->invoice_number} pada {$timestamp} memiliki due_date < issue_date.",
            );
        }

        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.cash_in_total', fn ($v) => (float) $v > 0)
                ->where('heroMetrics.receivables_total', fn ($v) => (float) $v > 0)
                ->where('biFinance.previous.revenue', fn ($v) => (float) $v > 0)
                ->where('biFunnel.0.count', fn ($v) => (int) $v >= 10)
                ->where('biFunnel.5.count', fn ($v) => (int) $v >= 1)
            );
    }
}
