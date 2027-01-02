<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FourRoleIsolationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pastikan kunci sensitif tidak pernah muncul secara rekursif di payload array Inertia/JSON.
     *
     * @param  array<mixed>  $payload
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeys(array $payload, array $forbiddenKeys, string $path = ''): void
    {
        foreach ($payload as $key => $value) {
            $currentPath = $path === '' ? (string) $key : "{$path}.{$key}";
            if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
                $this->fail("Kunci terlarang '{$key}' ditemukan pada path '{$currentPath}'.");
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbiddenKeys, $currentPath);
            }
        }
    }

    public function test_operational_admin_is_blocked_from_owner_and_warehouse_routes_and_props(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Ayam Fillet Uji',
            'unit' => 'kg',
            'current_stock' => 25,
            'minimum_stock' => 5,
            'standard_price' => 35000,
            'selling_price' => 45000,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-ROLE-001',
            'nota_number' => '010127-HTKP',
            'customer_id' => $customer->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'status' => 'delivered',
            'total_sell_amount' => 450000,
            'total_cost_amount' => 350000,
            'created_by' => $owner->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 45000,
            'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000,
            'is_cost_complete' => true,
            'subtotal_sell' => 450000,
            'subtotal_cost' => 350000,
        ]);

        $invoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0001',
            'customer_id' => $customer->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-31',
            'due_date' => '2027-01-30',
            'status' => MonthlyInvoice::STATUS_SENT,
            'total_amount' => 450000,
            'nota_count' => 1,
            'created_by' => $owner->id,
        ]);

        $periodId = DB::table('price_periods')->insertGetId([
            'customer_id' => $customer->id,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'prices' => json_encode([$ingredient->id => ['name' => $ingredient->name, 'unit' => 'kg', 'price' => 45000]], JSON_THROW_ON_ERROR),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $intake = OrderIntake::query()->create([
            'customer_id' => $customer->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'delivery_date' => '2026-12-12',
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Ayam Fillet Uji', 'unit' => 'kg', 'quantity' => 5]]],
        ]);

        // 1. Rute khusus Super Admin & Gudang wajib 403 bagi Admin Operasional
        foreach ([
            ['GET', route('admin.users.index')],
            ['GET', route('admin.margin.index')],
            ['POST', route('admin.expenses.store')],
            ['POST', route('admin.market-prices.update')],
            ['POST', route('admin.price-periods.publish', $periodId)],
            ['POST', route('monthly-invoices.mark-paid', $invoice)],
            ['POST', route('order-intakes.ingredient', $intake)],
            ['GET', route('gudang.dashboard')],
            ['GET', route('shopping-list.index')],
            ['GET', route('material-receipts.index')],
            ['GET', route('material-receipts.create')],
            ['GET', route('stock-cards.index')],
            ['GET', route('stock-adjustments.create')],
            ['GET', route('purchase-orders.index')],
            ['GET', route('suppliers.index')],
            ['GET', route('reports.inventory')],
            ['GET', route('reports.stock-cards')],
            ['GET', route('reports.material-receipts')],
            ['GET', route('reports.purchase-orders')],
            ['GET', route('reports.suppliers')],
            ['POST', route('supply-orders.fulfill', $order)],
        ] as [$method, $url]) {
            $this->actingAs($admin)->call($method, $url)->assertForbidden();
        }

        // 2. Dashboard Admin Operasional: bebas seluruh kunci HPP/margin/laba/beban/audit harga beli
        $dashRes = $this->actingAs($admin)->get(route('admin.dashboard', ['period' => '2026-12']))->assertOk();
        $dashProps = $dashRes->viewData('page')['props'];
        $this->assertFalse($dashProps['canViewProfit']);
        $this->assertNoForbiddenKeys($dashProps['summary'], [
            'total_cogs', 'known_cogs', 'gross_profit', 'gross_margin_pct',
            'total_expenses', 'net_profit', 'net_margin_pct', 'operating_profit', 'operating_margin_pct',
            'period_purchases_total',
        ]);
        $this->assertNoForbiddenKeys($dashProps['revenueByHospital'], ['cogs', 'known_cogs', 'margin', 'margin_pct']);
        $this->assertNoForbiddenKeys($dashProps['topItems'], ['total_cost', 'total_margin', 'margin_pct']);
        $this->assertNull($dashProps['ownerReport']);
        $this->assertSame([], $dashProps['expenses']);
        $this->assertSame([], $dashProps['marketTrendAnalytics']);

        // 3. Katalog Bahan & Lookup untuk Admin Operasional: bebas stok & harga beli, tolak mutasi stok/beli
        $ingRes = $this->actingAs($admin)->get(route('ingredients.index'))->assertOk();
        $ingProps = $ingRes->viewData('page')['props'];
        $this->assertArrayNotHasKey('criticalCount', $ingProps);
        $this->assertNoForbiddenKeys($ingProps['ingredients']['data'], [
            'current_stock', 'minimum_stock', 'is_out_of_stock', 'is_low_stock', 'stock_deficit', 'standard_price',
        ]);

        $this->actingAs($admin)->post(route('ingredients.store'), [
            'name' => 'Bahan Baru Ditolak',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'standard_price' => 10000,
        ])->assertForbidden();

        // Admin Operasional tetap bisa tambah & edit metadata bahan tanpa mengirim stok/harga beli
        $this->actingAs($admin)->post(route('ingredients.store'), [
            'name' => 'Tempe Operasional Uji',
            'category' => 'Nabati',
            'unit' => 'pcs',
            'is_active' => true,
        ])->assertRedirect(route('ingredients.index'));

        $this->actingAs($admin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Ayam Fillet Uji',
            'category' => 'Hewani',
            'unit' => 'kg',
            'notes' => 'Catatan operasional',
            'is_active' => true,
        ])->assertRedirect(route('ingredients.index'));

        $this->assertEquals(25.0, (float) $ingredient->fresh()->current_stock);
        $this->assertEquals(5.0, (float) $ingredient->fresh()->minimum_stock);
        $this->assertEquals(35000.0, (float) $ingredient->fresh()->standard_price);

        // 4. Supply Orders untuk Admin Operasional: dapat harga jual, bebas HPP/margin & stok/alokasi gudang
        $soShowRes = $this->actingAs($admin)->get(route('supply-orders.show', $order))->assertOk();
        $soShowProps = $soShowRes->viewData('page')['props'];
        $this->assertTrue($soShowProps['canViewFinancials']);
        $this->assertFalse($soShowProps['canViewMargin']);
        $this->assertFalse($soShowProps['canFulfill']);
        $this->assertNoForbiddenKeys($soShowProps['order'], [
            'total_cost_amount', 'margin_amount', 'is_cost_complete', 'unit_cost_price', 'subtotal_cost',
            'sources', 'available_quantity', 'reserved_quantity',
        ]);
    }

    public function test_gudang_is_isolated_from_selling_prices_buy_prices_and_vendor_po_links(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Wortel Brastagi',
            'unit' => 'kg',
            'current_stock' => 30,
            'minimum_stock' => 5,
            'standard_price' => 12000,
            'selling_price' => 18000,
            'is_active' => true,
        ]);

        $po = PurchaseOrder::query()->create([
            'order_number' => 'PO-VEND-001',
            'vendor_id' => $supplier->id,
            'order_date' => '2026-12-10',
            'expected_date' => '2026-12-11',
            'status' => 'ordered',
            'total_amount' => 120000,
            'created_by' => $owner->id,
        ]);

        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-ROLE-001',
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-10',
            'receipt_date' => '2026-12-10',
            'status' => MaterialReceiptStatus::Confirmed,
            'notes' => 'Catatan harga rahasia owner',
            'created_by' => $owner->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now(),
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 10,
            'unit' => 'kg',
            'unit_price' => 12000,
            'condition' => MaterialCondition::Baik,
        ]);

        // Gudang bebas standard_price & selling_price pada katalog bahan & lookup
        $ingProps = $this->actingAs($gudang)->get(route('ingredients.index'))->assertOk()->viewData('page')['props'];
        $this->assertNoForbiddenKeys($ingProps['ingredients']['data'], ['standard_price', 'selling_price']);

        $lookupData = $this->actingAs($gudang)->getJson(route('lookup.ingredients', ['q' => 'Wortel']))->assertOk()->json('data');
        $this->assertNoForbiddenKeys($lookupData, ['standard_price', 'selling_price']);

        // Gudang tidak boleh menautkan penerimaan langsung ke PO Vendor milik Super Admin
        $this->actingAs($gudang)->post(route('material-receipts.store'), [
            'purchase_order_id' => $po->id,
            'receipt_date' => '2026-12-11',
            'items' => [
                ['ingredient_id' => $ingredient->id, 'unit' => 'kg', 'good_quantity' => 5, 'damaged_quantity' => 0],
            ],
        ])->assertSessionHasErrors('purchase_order_id');

        // Gudang dilarang akses modul RS & Owner
        foreach ([
            route('order-intakes.index'),
            route('admin.price-periods.index'),
            route('monthly-invoices.index'),
            route('admin.users.index'),
            route('admin.margin.index'),
            route('purchase-orders.index'),
        ] as $url) {
            $this->actingAs($gudang)->get($url)->assertForbidden();
        }
    }

    public function test_last_active_super_admin_cannot_be_demoted_deactivated_or_archived(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $otherAdmin = User::factory()->admin()->create();

        // Operational admin bukan pengganti super_admin terakhir
        $this->actingAs($owner)
            ->put(route('admin.users.update', $owner), [
                'name' => $owner->name,
                'email' => $owner->email,
                'role' => UserRole::Admin->value,
                'status' => UserStatus::Aktif->value,
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(UserRole::SuperAdmin, $owner->fresh()->role);
        $this->assertSame(UserRole::Admin, $otherAdmin->fresh()->role);

        $this->actingAs($owner)
            ->patch(route('admin.users.toggle-status', $owner))
            ->assertSessionHasErrors('status');

        $this->actingAs($owner)
            ->delete(route('admin.users.archive', $owner))
            ->assertSessionHasErrors('archive');

        // Email domain arsip (.invalid) ditolak pada form akun agar pemilik terakhir tidak bisa dinonaktifkan diam-diam.
        $this->actingAs($owner)
            ->put(route('admin.users.update', $owner), [
                'name' => $owner->name,
                'email' => 'owner@archived.invalid',
                'role' => UserRole::SuperAdmin->value,
                'status' => UserStatus::Aktif->value,
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_promote_existing_admins_migration_is_fail_closed_and_only_promotes_unambiguous_or_configured_active_admin(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create(['email' => 'inactive@ptmas.test']);
        $activeAdmin = User::factory()->admin()->create(['email' => 'owner@ptmas.test']);
        $secondAdmin = User::factory()->admin()->create(['email' => 'ops@ptmas.test']);

        $migration = require database_path('migrations/2026_12_28_000002_promote_existing_admins_to_super_admin.php');

        // Tanpa konfigurasi email dan ada >1 admin aktif (ambigu): jangan tebak siapa pemilik.
        config(['mitra.super_admin_email' => '']);
        $migration->up();
        $this->assertSame(UserRole::Admin, $inactiveAdmin->fresh()->role);
        $this->assertSame(UserRole::Admin, $activeAdmin->fresh()->role);
        $this->assertSame(UserRole::Admin, $secondAdmin->fresh()->role);

        // Email eksplisit yang tidak cocok dengan admin aktif: tetap gagal-tertutup (tidak mempromosikan akun lain).
        config(['mitra.super_admin_email' => 'salah-ketik@ptmas.test']);
        $migration->up();
        $this->assertSame(UserRole::Admin, $activeAdmin->fresh()->role);
        $this->assertSame(UserRole::Admin, $secondAdmin->fresh()->role);

        // Email eksplisit yang cocok dengan admin aktif: promosikan hanya akun tersebut secara idempoten.
        config(['mitra.super_admin_email' => 'owner@ptmas.test']);
        $migration->up();
        $this->assertSame(UserRole::Admin, $inactiveAdmin->fresh()->role);
        $this->assertSame(UserRole::SuperAdmin, $activeAdmin->fresh()->role);
        $this->assertSame(UserRole::Admin, $secondAdmin->fresh()->role);

        $migration->up();
        $this->assertSame(UserRole::Admin, $secondAdmin->fresh()->role);
    }

    public function test_promote_existing_admins_migration_auto_promotes_single_unambiguous_active_admin(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create(['email' => 'inactive@ptmas.test']);
        $soleActiveAdmin = User::factory()->admin()->create(['email' => 'sole@ptmas.test']);

        config(['mitra.super_admin_email' => '']);
        $migration = require database_path('migrations/2026_12_28_000002_promote_existing_admins_to_super_admin.php');
        $migration->up();

        $this->assertSame(UserRole::Admin, $inactiveAdmin->fresh()->role);
        $this->assertSame(UserRole::SuperAdmin, $soleActiveAdmin->fresh()->role);
    }

    public function test_operational_admin_ingredient_update_rejects_matching_hidden_buy_price_without_oracle(): void
    {
        $admin = User::factory()->admin()->create();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Gula Pasir',
            'unit' => 'kg',
            'standard_price' => 17500,
            'minimum_stock' => 12,
        ]);

        // Mengirim nilai yang sama persis dengan DB tetap harus ditolak 403 (bukan 302) agar tidak jadi oracle nilai rahasia.
        $this->actingAs($admin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Gula Pasir Premium',
            'unit' => 'kg',
            'standard_price' => 17500,
        ])->assertForbidden();

        $this->actingAs($admin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Gula Pasir Premium',
            'unit' => 'kg',
            'minimum_stock' => 12,
        ])->assertForbidden();
    }
}
