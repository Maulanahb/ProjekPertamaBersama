<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationalNavigationFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $node
     */
    private function assertNoForbiddenPriceKeys(array $node, string $path = 'props'): void
    {
        $forbidden = [
            'standard_price',
            'unit_price',
            'unit_cost_price',
            'unit_cost_snapshot',
            'cost_price',
            'subtotal_cost',
            'total_cost_amount',
            'average_unit_cost',
            'margin_amount',
            'gross_margin_pct',
            'monthly_invoice_id',
        ];

        foreach ($node as $key => $val) {
            if (is_string($key) && in_array($key, $forbidden, true)) {
                $this->fail("Field sensitif '{$key}' bocor ke Gudang pada {$path}.{$key}");
            }
            if (is_array($val)) {
                $this->assertNoForbiddenPriceKeys($val, "{$path}.{$key}");
            }
        }
    }

    public function test_overdue_order_intakes_filter_and_r402_back_link_safety(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Uji Terlambat', 'is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();

        $overdueOlder = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-LATE-01',
            'delivery_date' => '2026-12-22',
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Ayam', 'quantity' => 5, 'unit' => 'kg']]],
        ]);
        $overdueNewer = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-LATE-02',
            'delivery_date' => '2026-12-24',
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Tahu', 'quantity' => 5, 'unit' => 'kg']]],
        ]);
        OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-TODAY-01',
            'delivery_date' => '2026-12-25',
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Tempe', 'quantity' => 5, 'unit' => 'kg']]],
        ]);
        OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-LATE-APPROVED',
            'delivery_date' => '2026-12-20',
            'status' => 'approved',
            'parsed_payload' => ['items' => [['raw_name' => 'Beras', 'quantity' => 5, 'unit' => 'kg']]],
        ]);

        // Isolasi peran: Gudang & Customer 403
        $this->actingAs($gudang)->get('/order-intakes?status=needs_review&overdue=1')->assertForbidden();
        $this->actingAs($customerUser)->get('/order-intakes?status=needs_review&overdue=1')->assertForbidden();

        // Hanya PO needs_review yang lewat jadwal kirim dan urut paling terlambat lebih dulu
        $this->actingAs($admin)
            ->get('/order-intakes?status=needs_review&overdue=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderIntakes/Index')
                ->where('filters.status', 'needs_review')
                ->where('filters.overdue', true)
                ->where('filters.sort', 'delivery_date')
                ->where('filters.dir', 'asc')
                ->has('intakes', 2)
                ->where('intakes.0.id', $overdueOlder->id)
                ->where('intakes.1.id', $overdueNewer->id)
            );

        // R4-02: overdue=1 ikut terjaga di backUrl dan redirect, parameter eksternal dibuang
        $expectedBack = route('order-intakes.index', ['status' => 'needs_review', 'overdue' => 1], false);
        $this->actingAs($admin)
            ->get(route('order-intakes.review', [
                'orderIntake' => $overdueOlder,
                'status' => 'needs_review',
                'overdue' => 1,
                'return' => 'https://evil.example/phish',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('backUrl', $expectedBack));

        $this->actingAs($admin)
            ->post(route('order-intakes.reject', ['orderIntake' => $overdueOlder, 'status' => 'needs_review', 'overdue' => 1]), [
                'review_version' => 1,
                'notes' => 'Batal karena kadaluarsa',
            ])
            ->assertRedirect(route('order-intakes.index', ['status' => 'needs_review', 'overdue' => 1]));
    }

    public function test_supply_order_show_evaluates_exact_stock_sufficiency_focused_shopping_url_and_safe_back_contexts(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Konteks Navigasi', 'is_active' => true]);

        // Stok ada (3 kg > 0) tetapi KURANG dari kebutuhan (10 kg) -> TIDAK boleh disimpulkan cukup
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 3, 'standard_price' => 32000, 'is_active' => true]);
        $ikan = Ingredient::factory()->create(['name' => 'Ikan Gurami', 'unit' => 'kg', 'current_stock' => 5, 'standard_price' => 40000, 'is_active' => true]);

        $intake = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'external_po_number' => 'PO-CAMPURAN-88',
            'delivery_date' => '2026-12-26',
            'status' => 'approved',
        ]);

        $order1 = SupplyOrder::create([
            'order_number' => 'SO-NAV-01',
            'nota_number' => 'NT-NAV-01',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'intake_id' => $intake->id,
            'external_po_number' => 'PO-CAMPURAN-88',
            'source_type' => 'manual',
            'order_date' => '2026-12-25',
            'delivery_date' => '2026-12-26',
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order1->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 450000,
        ]);

        // Saudara split dari intake yang sama dengan 2 baris SKU sama (3 + 3 = 6 kg > 5 kg stok -> tetap tidak cukup!)
        $order2 = SupplyOrder::create([
            'order_number' => 'SO-NAV-02',
            'nota_number' => 'NT-NAV-02',
            'nota_category' => 'Dokter',
            'customer_id' => $rs->id,
            'intake_id' => $intake->id,
            'external_po_number' => 'PO-CAMPURAN-88',
            'source_type' => 'manual',
            'order_date' => '2026-12-25',
            'delivery_date' => '2026-12-26',
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order2->id,
            'ingredient_id' => $ikan->id,
            'raw_item_name' => 'Ikan Gurami A',
            'unit' => 'kg',
            'quantity' => 3,
            'unit_sell_price' => 52000,
            'subtotal_sell' => 156000,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order2->id,
            'ingredient_id' => $ikan->id,
            'raw_item_name' => 'Ikan Gurami B',
            'unit' => 'kg',
            'quantity' => 3,
            'unit_sell_price' => 52000,
            'subtotal_sell' => 156000,
        ]);

        $expectedSplitShoppingUrl = route('shopping-list.index', [
            'from' => '2026-12-26',
            'to' => '2026-12-26',
            'focus_intake' => $intake->id,
            'search' => 'PO-CAMPURAN-88',
        ]);

        // 1. Stok 3 kg < 10 kg -> is_sufficient false, shoppingListUrl menyorot intake campuran + tanggal kirim
        $this->actingAs($admin)
            ->get(route('supply-orders.show', $order1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stockSufficiency.is_sufficient', false)
                ->where('stockSufficiency.shortfall_items_count', 1)
                ->where('shoppingListUrl', $expectedSplitShoppingUrl)
                ->has('order.sibling_orders', 1)
            );

        // 2. Dua baris SKU sama (3 + 3 = 6 > 5 kg) tetap terdeteksi kurang
        $this->actingAs($admin)
            ->get(route('supply-orders.show', $order2))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stockSufficiency.is_sufficient', false)
                ->where('stockSufficiency.shortfall_items_count', 1)
            );

        // 3. Setelah stok 12 kg >= 10 kg -> is_sufficient true
        $ayam->update(['current_stock' => 12]);
        $this->actingAs($admin)
            ->get(route('supply-orders.show', $order1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stockSufficiency.is_sufficient', true)
                ->where('stockSufficiency.shortfall_items_count', 0)
            );

        // 4. Back context valid: Belanja dengan filter, Beranda Gudang, Antrean PO (Admin saja)
        $this->actingAs($gudang)
            ->get(route('supply-orders.show', [
                'supplyOrder' => $order1,
                'from' => 'shopping-list',
                'sl_from' => '2026-12-26',
                'sl_to' => '2026-12-26',
                'sl_search' => 'PO-CAMPURAN-88',
                'sl_focus_intake' => $intake->id,
            ]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($intake): void {
                $page->where('backUrl', route('shopping-list.index', [
                    'from' => '2026-12-26',
                    'to' => '2026-12-26',
                    'search' => 'PO-CAMPURAN-88',
                    'focus_intake' => $intake->id,
                ]))
                    ->where('backLabel', 'Kembali ke Belanja');
                $this->assertNoForbiddenPriceKeys($page->toArray()['props']);
            });

        $this->actingAs($gudang)
            ->get(route('supply-orders.show', ['supplyOrder' => $order1, 'from' => 'gudang-dashboard']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', route('gudang.dashboard'))
                ->where('backLabel', 'Kembali ke Beranda Gudang')
            );

        // Gudang tidak boleh mendapat backUrl ke rute khusus Admin (order-intakes / monthly-invoices) atau URL eksternal
        $this->actingAs($gudang)
            ->get(route('supply-orders.show', ['supplyOrder' => $order1, 'from' => 'order-intakes', 'oi_status' => 'needs_review']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('backUrl', route('supply-orders.index')));

        $this->actingAs($gudang)
            ->get(route('supply-orders.show', ['supplyOrder' => $order1, 'from' => 'monthly-invoices', 'mi_status' => 'overdue']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('backUrl', route('supply-orders.index')));

        $this->actingAs($admin)
            ->get(route('supply-orders.show', [
                'supplyOrder' => $order1,
                'from' => 'https://evil.example/phish',
                'return' => '//evil.example',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('backUrl', route('supply-orders.index')));
    }

    public function test_shopping_list_focus_adaptive_readiness_and_role_isolation(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $today = '2026-12-25';
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Belanja Adaptif', 'is_active' => true]);

        $ayamKurang = Ingredient::factory()->create(['name' => 'Ayam Kurang', 'unit' => 'kg', 'current_stock' => 3, 'standard_price' => 30000, 'is_active' => true]);
        $ikanCukup = Ingredient::factory()->create(['name' => 'Ikan Cukup', 'unit' => 'kg', 'current_stock' => 10, 'standard_price' => 42000, 'is_active' => true]);
        $tahuOpnameTurun = Ingredient::factory()->create(['name' => 'Tahu Susut', 'unit' => 'kg', 'current_stock' => 4, 'standard_price' => 12000, 'is_active' => true]);

        // Order 1: ada stok (3 kg), tetapi butuh 10 kg (sisa beli 10 kg) -> ready_to_weigh false, stock_sufficient false
        $orderNeedBuy = SupplyOrder::create([
            'order_number' => 'SO-SL-01',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderNeedBuy->id,
            'ingredient_id' => $ayamKurang->id,
            'raw_item_name' => 'Ayam Kurang',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 42000,
            'subtotal_sell' => 420000,
        ]);

        // Order 2: seluruh kebutuhan dicadangkan (5/5) dan stok fisik 10 >= 5 -> ready_to_weigh true
        $orderReady = SupplyOrder::create([
            'order_number' => 'SO-SL-02',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $readyItem = SupplyOrderItem::create([
            'supply_order_id' => $orderReady->id,
            'ingredient_id' => $ikanCukup->id,
            'raw_item_name' => 'Ikan Cukup',
            'unit' => 'kg',
            'quantity' => 5,
            'unit_sell_price' => 50000,
            'subtotal_sell' => 250000,
        ]);
        $readyItem->forceFill(['reserved_quantity' => 5])->save();

        // Order 3: cadangan 8/8 (remaining = 0), tetapi stok fisik tinggal 4 kg -> TIDAK boleh ready_to_weigh
        $orderShortPhysical = SupplyOrder::create([
            'order_number' => 'SO-SL-03',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $shortItem = SupplyOrderItem::create([
            'supply_order_id' => $orderShortPhysical->id,
            'ingredient_id' => $tahuOpnameTurun->id,
            'raw_item_name' => 'Tahu Susut',
            'unit' => 'kg',
            'quantity' => 8,
            'unit_sell_price' => 18000,
            'subtotal_sell' => 144000,
        ]);
        $shortItem->forceFill(['reserved_quantity' => 8])->save();

        $res = $this->actingAs($gudang)
            ->get(route('shopping-list.index', [
                'from' => $today,
                'to' => $today,
                'search' => 'SO-SL-02',
                'focus_order' => $orderReady->id,
            ]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($orderNeedBuy, $orderReady, $orderShortPhysical): void {
                $page->component('ShoppingList/Index')
                    ->where('initialSearch', 'SO-SL-02')
                    ->where('focusOrderId', $orderReady->id)
                    ->has('rows', 3);

                $byId = collect($page->toArray()['props']['rows'])->keyBy('id');
                $this->assertFalse($byId[$orderNeedBuy->id]['stock_sufficient']);
                $this->assertFalse($byId[$orderNeedBuy->id]['ready_to_weigh']);
                $this->assertSame(1, $byId[$orderNeedBuy->id]['remaining_buy_lines_count']);

                $this->assertTrue($byId[$orderReady->id]['stock_sufficient']);
                $this->assertTrue($byId[$orderReady->id]['ready_to_weigh']);
                $this->assertSame(0, $byId[$orderReady->id]['remaining_buy_lines_count']);

                $this->assertFalse($byId[$orderShortPhysical->id]['stock_sufficient']);
                $this->assertFalse($byId[$orderShortPhysical->id]['ready_to_weigh']);
            });

        $this->assertNoForbiddenPriceKeys($res->viewData('page')['props']);
        // Pastikan GET tidak mengubah stok atau pilihan PO
        $this->assertEquals(3.0, (float) $ayamKurang->fresh()->current_stock);
        $this->assertNull($orderNeedBuy->fresh()->shopping_selected);
    }

    public function test_procurement_receipt_stock_card_context_chain_and_gudang_po_isolation(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $today = '2026-12-25';
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $supplier = Supplier::factory()->create(['name' => 'CV Pemasok Uji', 'is_active' => true]);
        $rs = Customer::factory()->create(['name' => 'RS Rantai Belanja', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'current_stock' => 0, 'standard_price' => 34000, 'is_active' => true]);

        $po = PurchaseOrder::create([
            'order_number' => 'PO-CHAIN-001',
            'vendor_id' => $supplier->id,
            'order_date' => $today,
            'expected_date' => $today,
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $admin->id,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $ayam->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 34000,
            'subtotal' => 680000,
        ]);

        $order = SupplyOrder::create([
            'order_number' => 'SO-CHAIN-01',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Dada',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 450000,
        ]);

        // 1. Gudang 403 di PO Vendor & tidak boleh dapat backUrl ke PO Vendor atau izin purchase-orders.view
        $this->actingAs($gudang)->get(route('purchase-orders.show', $po))->assertForbidden();
        $this->actingAs($gudang)
            ->get(route('material-receipts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', fn ($perms): bool => (bool) ($perms['purchase-orders.view'] ?? false) === false)
            );

        // 2. Admin buka create receipt dari ShoppingList -> store -> redirect membawa konteks Belanja + focus order
        $shoppingContext = [
            'from' => 'shopping-list',
            'sl_from' => $today,
            'sl_to' => $today,
            'sl_focus_order' => $order->id,
        ];
        $this->actingAs($admin)
            ->get(route('material-receipts.create', $shoppingContext))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('flowContext.from', 'shopping-list')
                ->where('backUrl', route('shopping-list.index', ['from' => $today, 'to' => $today, 'focus_order' => $order->id]))
            );

        $storeRes = $this->actingAs($admin)->post(route('material-receipts.store', $shoppingContext), [
            'supplier_id' => $supplier->id,
            'purchase_date' => $today,
            'receipt_date' => $today,
            'items' => [[
                'ingredient_id' => $ayam->id,
                'bought' => 15,
                'good_quantity' => 15,
                'damaged_quantity' => 0,
                'damaged_condition' => MaterialCondition::Rusak->value,
                'unit' => 'kg',
                'unit_price' => 34000,
            ]],
        ]);
        $receiptFromShopping = MaterialReceipt::query()->latest('id')->firstOrFail();
        $storeRes->assertRedirect(route('material-receipts.show', ['materialReceipt' => $receiptFromShopping, ...$shoppingContext]));

        // 3. Gudang konfirmasi receipt -> redirect membawa konteks, related_order = $order, tanpa harga beli!
        $this->actingAs($gudang)
            ->post(route('material-receipts.confirm', ['materialReceipt' => $receiptFromShopping, ...$shoppingContext]), [
                'confirmation_notes' => 'Barang lengkap & segar',
            ])
            ->assertRedirect(route('material-receipts.show', ['materialReceipt' => $receiptFromShopping, ...$shoppingContext]));

        $gudangShowRes = $this->actingAs($gudang)
            ->get(route('material-receipts.show', ['materialReceipt' => $receiptFromShopping, ...$shoppingContext]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewPrices', false)
                ->where('nextActions.related_order.id', $order->id)
                ->where('nextActions.related_order.order_number', 'SO-CHAIN-01')
                ->where('backUrl', route('shopping-list.index', ['from' => $today, 'to' => $today, 'focus_order' => $order->id]))
            );
        $this->assertNoForbiddenPriceKeys($gudangShowRes->viewData('page')['props']);

        // 4. Penerimaan dari daftar umum (tanpa alokasi & tanpa konteks Belanja) TIDAK boleh mengarang related_order!
        $generalReceipt = MaterialReceipt::create([
            'receipt_number' => 'RC-GEN-001',
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'receipt_date' => $today,
            'purchase_date' => $today,
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now(),
        ]);
        MaterialReceiptDetail::create([
            'material_receipt_id' => $generalReceipt->id,
            'ingredient_id' => $ayam->id,
            'ingredient_name_snapshot' => $ayam->name,
            'quantity' => 10,
            'unit' => 'kg',
            'unit_price' => 34000,
            'condition' => MaterialCondition::Baik,
        ]);

        // Gudang membuka receipt dengan param from=purchase-order -> diblokir, fallback ke daftar penerimaan, related_order null
        $this->actingAs($gudang)
            ->get(route('material-receipts.show', [
                'materialReceipt' => $generalReceipt,
                'from' => 'purchase-order',
                'po_id' => $po->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', route('material-receipts.index'))
                ->where('nextActions.related_order', null)
                ->where('nextActions.stock_cards_url', route('stock-cards.index', [
                    'transaction_type' => 'in',
                    'from' => 'material-receipt',
                    'receipt_id' => $generalReceipt->id,
                    'from_date' => $today,
                    'to_date' => $today,
                    'ingredient_id' => $ayam->id,
                ]))
            );

        // 5. Kartu Stok menerima konteks penerimaan tanpa mengarang orderContext
        $this->actingAs($gudang)
            ->get(route('stock-cards.index', [
                'transaction_type' => 'in',
                'from' => 'material-receipt',
                'receipt_id' => $generalReceipt->id,
                'from_date' => $today,
                'to_date' => $today,
                'ingredient_id' => $ayam->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receiptContext.id', $generalReceipt->id)
                ->where('receiptContext.receipt_number', 'RC-GEN-001')
                ->where('orderContext', null)
            );

        // 6. Admin di PO Vendor menerima status receipt & backUrl aman saat datang dari Penerimaan
        $this->actingAs($admin)
            ->get(route('purchase-orders.show', ['purchaseOrder' => $po, 'from' => 'material-receipts']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', route('material-receipts.index'))
                ->where('order.material_receipts.0.status', 'confirmed')
            );
    }

    public function test_monthly_invoice_preserves_filter_context_keeps_list_independent_and_isolates_gudang(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-25 10:00:00');
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha Tagihan', 'payment_term_days' => 14, 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta Piutang', 'payment_term_days' => 7, 'is_active' => true]);

        $orderA = SupplyOrder::create([
            'order_number' => 'SO-INV-A1',
            'nota_number' => 'NT-INV-A1',
            'customer_id' => $rsA->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-12',
            'delivered_at' => '2026-12-12 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 250000,
            'total_cost_amount' => 180000,
            'created_by' => $admin->id,
        ]);

        $orderB = SupplyOrder::create([
            'order_number' => 'SO-INV-B1',
            'nota_number' => 'NT-INV-B1',
            'customer_id' => $rsB->id,
            'source_type' => 'manual',
            'order_date' => '2026-11-05',
            'delivery_date' => '2026-11-06',
            'delivered_at' => '2026-11-06 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 300000,
            'total_cost_amount' => 210000,
            'created_by' => $admin->id,
        ]);

        // Buat & terbitkan invoice RS B (Nov 2026) sehingga status overdue di Des 2026
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rsB->id,
            'billing_period' => '2026-11',
        ])->assertRedirect();
        $invB = MonthlyInvoice::where('customer_id', $rsB->id)->sole();
        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invB), [
            'issue_date' => '2026-11-10',
        ])->assertSessionHas('success');

        // 1. Daftar invoice (status=overdue) tetap terpisah dari Seleksi Nota (RS A / 2026-12)
        $this->actingAs($admin)
            ->get(route('monthly-invoices.index', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
                'status' => 'overdue',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.customer_id', (string) $rsA->id)
                ->where('filters.billing_period', '2026-12')
                ->where('filters.status', 'overdue')
                ->where('selection.customer_id', $rsA->id)
                ->where('selection.eligible_count', 1)
                ->has('invoices', 1)
                ->where('invoices.0.id', $invB->id)
            );

        // 2. Membuka invB membawa backUrl persis kembali ke status=overdue + seleksi RS A / 2026-12
        $expectedBack = route('monthly-invoices.index', [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'status' => 'overdue',
        ]);
        $this->actingAs($admin)
            ->get(route('monthly-invoices.show', [
                'monthlyInvoice' => $invB,
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
                'status' => 'overdue',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', $expectedBack)
                ->where('backLabel', 'Kembali ke Daftar')
            );

        // 3. Membuka dari SupplyOrder show membawa backUrl ke pesanan terkait
        $this->actingAs($admin)
            ->get(route('monthly-invoices.show', [
                'monthlyInvoice' => $invB,
                'from' => 'supply-order',
                'order_id' => $orderB->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', route('supply-orders.show', $orderB))
                ->where('backLabel', 'Kembali ke Pesanan')
            );

        // 4. Generate draft & discard draft dengan query konteks menjaga filter saat redirect
        $returnQuery = ['customer_id' => $rsA->id, 'billing_period' => '2026-12', 'status' => 'overdue'];
        $genRes = $this->actingAs($admin)->post(route('monthly-invoices.generate', $returnQuery), [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
        ]);
        $draftA = MonthlyInvoice::where('customer_id', $rsA->id)->sole();
        $genRes->assertRedirect(route('monthly-invoices.show', ['monthlyInvoice' => $draftA, ...$returnQuery]));

        $this->actingAs($admin)
            ->delete(route('monthly-invoices.discard-draft', ['monthlyInvoice' => $draftA, ...$returnQuery]))
            ->assertRedirect(route('monthly-invoices.index', $returnQuery));

        // 5. Gudang 403 di invoice, tetapi dapat mengunduh Surat Jalan PDF tanpa harga
        $this->actingAs($gudang)->get(route('monthly-invoices.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.show', $invB))->assertForbidden();
        $this->actingAs($gudang)->get(route('supply-orders.nota-pdf', $orderA))->assertOk();
    }

    public function test_material_receipt_create_prefills_only_unfulfilled_shopping_focus_items_with_blank_actuals_and_isolates_gudang(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $today = '2026-12-25';
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Prefill Belanja', 'is_active' => true]);

        $intake = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'external_po_number' => 'PO-RS-R413',
            'delivery_date' => $today,
            'status' => 'approved',
        ]);

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet Prefill', 'unit' => 'kg', 'current_stock' => 4, 'standard_price' => 33000, 'is_active' => true]);
        $ikan = Ingredient::factory()->create(['name' => 'Ikan Sudah Cukup', 'unit' => 'kg', 'current_stock' => 10, 'standard_price' => 41000, 'is_active' => true]);
        $wortel = Ingredient::factory()->create(['name' => 'Wortel Beda Satuan', 'unit' => 'kg', 'current_stock' => 1, 'standard_price' => 12000, 'is_active' => true]);
        $nonaktif = Ingredient::factory()->create(['name' => 'Daun Nonaktif', 'unit' => 'pcs', 'current_stock' => 0, 'standard_price' => 5000, 'is_active' => false]);

        $order = SupplyOrder::create([
            'order_number' => 'SO-R413-01',
            'customer_id' => $rs->id,
            'intake_id' => $intake->id,
            'external_po_number' => 'PO-RS-R413',
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);

        $ayamLine1 = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet A',
            'unit' => 'kg',
            'quantity' => 5.25,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 236250,
        ]);
        $ayamLine1->forceFill(['reserved_quantity' => 2])->save();

        $ayamLine2 = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet B',
            'unit' => 'kilogram',
            'quantity' => 3.5,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 157500,
        ]);
        $ayamLine2->forceFill(['reserved_quantity' => 0.75])->save();

        $reservedLine = $ayamLine1->replicate();
        $reservedLine->forceFill(['quantity' => 1, 'reserved_quantity' => 1, 'subtotal_sell' => 45000])->save();

        $fulfilledLine = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ikan->id,
            'raw_item_name' => 'Ikan Sudah Cukup',
            'unit' => 'kg',
            'quantity' => 5,
            'unit_sell_price' => 52000,
            'subtotal_sell' => 260000,
        ]);
        $fulfilledLine->forceFill(['reserved_quantity' => 5])->save();

        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $wortel->id,
            'raw_item_name' => 'Wortel Ikat',
            'unit' => 'ikat',
            'quantity' => 4,
            'unit_sell_price' => 15000,
            'subtotal_sell' => 60000,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $nonaktif->id,
            'raw_item_name' => 'Daun Nonaktif',
            'unit' => 'pcs',
            'quantity' => 2,
            'unit_sell_price' => 7000,
            'subtotal_sell' => 14000,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => null,
            'raw_item_name' => 'Bumbu Racik Belum Cocok',
            'unit' => 'bks',
            'quantity' => 1,
            'unit_sell_price' => 9000,
            'subtotal_sell' => 9000,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => null,
            'raw_item_name' => 'Bumbu Racik Belum Cocok',
            'unit' => 'bks',
            'quantity' => 2,
            'unit_sell_price' => 9000,
            'subtotal_sell' => 18000,
        ]);

        $query = [
            'from' => 'shopping-list',
            'sl_from' => $today,
            'sl_to' => $today,
            'sl_focus_order' => $order->id,
            'sl_focus_intake' => $intake->id,
        ];

        $this->actingAs($gudang)
            ->get(route('material-receipts.create', $query))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('material-receipts.create', $query))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Create')
                ->where('selectedPoId', null)
                ->has('initialItems', 1)
                ->where('initialItems.0', [
                    'ingredient_id' => (string) $ayam->id,
                    'bought' => '',
                    'good_quantity' => '',
                    'damaged_quantity' => '',
                    'damaged_condition' => MaterialCondition::Rusak->value,
                    'unit' => 'kg',
                    'unit_price' => '',
                    'notes' => '',
                ])
                ->where('focusOrderContext.order_id', $order->id)
                ->where('focusOrderContext.order_number', 'SO-R413-01')
                ->where('focusOrderContext.external_po_number', 'PO-RS-R413')
                ->where('focusOrderContext.customer_name', $rs->name)
                ->where('focusOrderContext.delivery_date', $today)
                ->where('focusOrderContext.lines_count', 1)
                ->where('focusOrderContext.skipped_names', [
                    $wortel->name,
                    $nonaktif->name,
                    'Bumbu Racik Belum Cocok',
                ])
                ->where('focusOrderContext.remaining_by_ingredient', [
                    (string) $ayam->id => [
                        'need' => 9.75,
                        'reserved' => 3.75,
                        'remaining' => 6,
                        'unit' => 'kg',
                    ],
                ])
            );

        $this->assertSame(4.0, (float) $ayam->fresh()->current_stock);
        $this->assertSame(10.0, (float) $ikan->fresh()->current_stock);
        $this->assertSame(2.0, (float) $ayamLine1->fresh()->reserved_quantity);
        $this->assertSame(0.75, (float) $ayamLine2->fresh()->reserved_quantity);
        $this->assertDatabaseCount('ingredient_stock_transactions', 0);
        $this->assertDatabaseCount('material_receipts', 0);
    }

    public function test_material_receipt_create_shopping_focus_prefill_fallbacks_and_edge_contexts(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $today = '2026-12-25';
        $admin = User::factory()->admin()->create();
        $supplier = Supplier::factory()->create(['name' => 'CV Pemasok Fallback', 'is_active' => true]);
        $rs = Customer::factory()->create(['name' => 'RS Fallback Prefill', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fallback', 'unit' => 'kg', 'current_stock' => 0, 'standard_price' => 34000, 'is_active' => true]);

        $intakeA = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'external_po_number' => 'PO-FALLBACK-A',
            'delivery_date' => $today,
            'status' => 'approved',
        ]);
        $intakeB = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'external_po_number' => 'PO-FALLBACK-B',
            'delivery_date' => $today,
            'status' => 'approved',
        ]);

        $po = PurchaseOrder::create([
            'order_number' => 'PO-VENDOR-FB-01',
            'vendor_id' => $supplier->id,
            'order_date' => $today,
            'expected_date' => $today,
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $admin->id,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $ayam->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 34000,
            'subtotal' => 680000,
        ]);

        $activeOrder = SupplyOrder::create([
            'order_number' => 'SO-FB-ACTIVE',
            'customer_id' => $rs->id,
            'intake_id' => $intakeA->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $activeOrder->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fallback',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 450000,
        ]);

        $overdueOrder = SupplyOrder::create([
            'order_number' => 'SO-FB-OVERDUE',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-22',
            'delivery_date' => '2026-12-23',
            'status' => 'preparing',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $overdueOrder->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fallback',
            'unit' => 'kg',
            'quantity' => 4,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 180000,
        ]);

        $completedOrder = SupplyOrder::create([
            'order_number' => 'SO-FB-DONE',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'delivered_at' => '2026-12-25 08:00:00',
            'status' => 'delivered',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $completedOrder->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fallback',
            'unit' => 'kg',
            'quantity' => 8,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 360000,
        ]);

        $fulfilledOrder = SupplyOrder::create([
            'order_number' => 'SO-FB-FULFILLED',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $fulfilledLine = SupplyOrderItem::create([
            'supply_order_id' => $fulfilledOrder->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fallback',
            'unit' => 'kg',
            'quantity' => 3,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 135000,
        ]);
        $fulfilledLine->forceFill(['reserved_quantity' => 3])->save();

        // Fallback: PO vendor tetap didahulukan tanpa prefill Belanja
        $this->actingAs($admin)
            ->get(route('material-receipts.create', [
                'purchase_order_id' => $po->id,
                'from' => 'shopping-list',
                'sl_from' => $today,
                'sl_to' => $today,
                'sl_focus_order' => $activeOrder->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('selectedPoId', $po->id)
                ->has('initialItems', 0)
                ->where('focusOrderContext', null)
            );

        // Fallback: tanpa konteks, tanpa sl_focus_order, pesanan selesai, intake tidak cocok, luar rentang tanggal, overdue vs hari ini
        $emptyFallbackQueries = [
            [],
            ['from' => 'shopping-list', 'sl_from' => $today, 'sl_to' => $today],
            ['from' => 'shopping-list', 'sl_from' => $today, 'sl_to' => $today, 'sl_focus_order' => $completedOrder->id],
            ['from' => 'shopping-list', 'sl_from' => $today, 'sl_to' => $today, 'sl_focus_order' => $activeOrder->id, 'sl_focus_intake' => $intakeB->id],
            ['from' => 'shopping-list', 'sl_from' => '2026-12-26', 'sl_to' => '2026-12-27', 'sl_focus_order' => $activeOrder->id],
            ['from' => 'shopping-list', 'sl_overdue' => 1, 'sl_focus_order' => $activeOrder->id],
        ];
        foreach ($emptyFallbackQueries as $query) {
            $this->actingAs($admin)
                ->get(route('material-receipts.create', $query))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('initialItems', 0)
                    ->where('focusOrderContext', null)
                );
        }

        // Konteks sl_overdue=1 dan sl_all=1 valid untuk pesanan preparing yang lewat jadwal kirim
        foreach ([[
            'from' => 'shopping-list',
            'sl_overdue' => 1,
            'sl_focus_order' => $overdueOrder->id,
        ], [
            'from' => 'shopping-list',
            'sl_all' => 1,
            'sl_focus_order' => $overdueOrder->id,
        ]] as $query) {
            $this->actingAs($admin)
                ->get(route('material-receipts.create', $query))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('initialItems', 1)
                    ->where('focusOrderContext.order_id', $overdueOrder->id)
                    ->where('initialItems.0.bought', '')
                    ->where('initialItems.0.good_quantity', '')
                    ->where('initialItems.0.unit_price', '')
                );
        }

        // Pesanan aktif yang seluruh barisnya sudah tercukupi: tidak memuat baris, banner tetap menunjukkan lines_count 0
        $this->actingAs($admin)
            ->get(route('material-receipts.create', [
                'from' => 'shopping-list',
                'sl_from' => $today,
                'sl_to' => $today,
                'sl_focus_order' => $fulfilledOrder->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('initialItems', 0)
                ->where('focusOrderContext.order_id', $fulfilledOrder->id)
                ->where('focusOrderContext.lines_count', 0)
                ->where('focusOrderContext.remaining_by_ingredient', [])
            );

        $this->assertSame(0.0, (float) $ayam->fresh()->current_stock);
        $this->assertDatabaseCount('ingredient_stock_transactions', 0);
        $this->assertDatabaseCount('material_receipts', 0);
    }
}
