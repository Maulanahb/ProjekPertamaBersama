<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $customerUser;

    private Supplier $vendor;

    private Ingredient $ingredient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->customerUser = User::factory()->create(['role' => UserRole::Customer]);

        $this->vendor = Supplier::factory()->create([
            'name' => 'PT Agrikultur Nusantara',
            'is_active' => true,
        ]);

        $this->ingredient = Ingredient::factory()->create([
            'name' => 'Kentang Dieng Super',
            'unit' => 'kg',
            'current_stock' => 10,
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('material-receipts.index'))->assertRedirect(route('login'));
        $this->get(route('material-receipts.create'))->assertRedirect(route('login'));
    }

    public function test_only_admin_can_access_create_receipt_page_and_gudang_is_forbidden(): void
    {
        $operationalAdmin = User::factory()->admin()->create();
        $this->actingAs($operationalAdmin)
            ->get(route('material-receipts.create'))
            ->assertForbidden();

        $this->actingAs($this->gudang)
            ->get(route('material-receipts.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Create')
                ->has('purchaseOrders', 0)
                ->missing('activeIngredients.0.standard_price')
            );

        $this->actingAs($this->admin)
            ->get(route('material-receipts.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Create')
                ->where('selectedPoId', null)
                ->where('activeIngredients.0.name', $this->ingredient->name)
                ->where('conditions.0.value', 'rusak')
                ->missing('suppliers.0.email')
            );
    }

    public function test_customer_cannot_access_create_receipt_page(): void
    {
        $this->actingAs($this->customerUser)
            ->get(route('material-receipts.create'))
            ->assertForbidden();
    }

    public function test_gudang_can_record_physical_receipt_with_conditions(): void
    {
        $po = PurchaseOrder::create([
            'vendor_id' => $this->vendor->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-20261027-0001',
            'order_date' => now()->format('Y-m-d'),
            'expected_date' => now()->addDays(2)->format('Y-m-d'),
            'status' => PurchaseOrderStatus::Ordered,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 12000,
            'subtotal' => 240000,
        ]);

        $payload = [
            'purchase_order_id' => $po->id,
            'receipt_date' => now()->format('Y-m-d'),
            'notes' => 'Diterima dari ekspedisi truk sayur',
            'items' => [
                [
                    'ingredient_id' => $this->ingredient->id,
                    'quantity' => 18,
                    'unit' => 'kg',
                    'condition' => 'baik',
                    'notes' => '18 kg mulus',
                ],
                [
                    'ingredient_id' => $this->ingredient->id,
                    'quantity' => 2,
                    'unit' => 'kg',
                    'condition' => 'rusak',
                    'notes' => '2 kg busuk di jalan',
                ],
            ],
        ];

        $response = $this->actingAs($this->admin)
            ->post(route('material-receipts.store'), $payload);

        $response->assertRedirect();
        $this->assertDatabaseHas('material_receipts', [
            'purchase_order_id' => $po->id,
            'created_by' => $this->admin->id,
            'status' => 'pending_confirmation',
        ]);

        $receipt = MaterialReceipt::where('purchase_order_id', $po->id)->firstOrFail();

        // Stok dan PO belum berubah sebelum konfirmasi Gudang
        $this->assertEquals(PurchaseOrderStatus::Ordered, $po->fresh()->status);

        $this->actingAs($this->admin)->get(route('material-receipts.edit', $receipt))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Edit')
                ->where('receipt.purchase_order_id', $po->id)
                ->has('initialItems', 1)
                ->where('initialItems.0.good_quantity', 18)
                ->where('initialItems.0.damaged_quantity', 2)
                ->where('initialItems.0.damaged_condition', 'rusak')
            );

        // Gudang mengonfirmasi penerimaan
        $this->actingAs($this->gudang)
            ->post(route('material-receipts.confirm', $receipt))
            ->assertRedirect();

        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 18,
            'condition' => 'baik',
        ]);

        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 2,
            'condition' => 'rusak',
        ]);

        // PO status diperbarui menjadi Diterima Sebagian karena 2 kg rusak belum terpenuhi (P2-3)
        $this->assertEquals(PurchaseOrderStatus::PartiallyReceived, $po->fresh()->status);

        $this->actingAs($this->gudang)->get(route('material-receipts.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('pendingPurchaseOrders.0.order_number', $po->order_number)
                ->where('pendingPurchaseOrders.0.total_accepted', 18)
                ->where('pendingPurchaseOrders.0.total_remaining', 2)
                ->where('receipts.data.0.good_quantity', 18)
                ->where('receipts.data.0.damaged_quantity', 2)
            );

        $this->actingAs($this->admin)->get(route('material-receipts.create', ['purchase_order_id' => $po->id]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Create')
                ->where('selectedPoId', $po->id)
                ->where('purchaseOrders.0.vendor_id', $this->vendor->id)
                ->where('purchaseOrders.0.items.0.good_quantity', 2)
                ->where('purchaseOrders.0.items.0.unit_price', '12000')
            );

        $this->actingAs($this->admin)->get(route('material-receipts.show', $receipt))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Show')
                ->where('receipt.status', 'confirmed')
                ->where('receipt.confirmer_name', $this->gudang->name)
                ->where('receipt.po_number', $po->order_number)
                ->has('receipt.details', 2)
                ->missing('receipt.creator')
            );
    }

    public function test_receipt_index_prioritizes_pending_by_default_and_accepts_only_known_sort_columns(): void
    {
        foreach (['RC-Z' => 'pending_confirmation', 'RC-A' => 'confirmed', 'RC-B' => 'confirmed'] as $number => $status) {
            MaterialReceipt::create([
                'receipt_number' => $number,
                'receipt_date' => '2026-10-27',
                'status' => $status,
                'created_by' => $this->admin->id,
            ]);
        }

        $this->actingAs($this->gudang)->get(route('material-receipts.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReceipts/Index')
                ->where('statusCounts.pending_confirmation', 1)
                ->where('receipts.data.0.receipt_number', 'RC-Z')
                ->where('receipts.data.1.receipt_number', 'RC-B')
            );

        $this->get(route('material-receipts.index', ['sort' => 'receipt_number', 'dir' => 'asc']))
            ->assertInertia(fn (Assert $page): Assert => $page->where('receipts.data.0.receipt_number', 'RC-A'));
        $this->get(route('material-receipts.index', ['sort' => 'unknown', 'dir' => 'asc']))
            ->assertInertia(fn (Assert $page): Assert => $page->where('receipts.data.0.receipt_number', 'RC-Z'));
        $this->get(route('material-receipts.index', ['status' => 'confirmed', 'sort' => 'asc']))
            ->assertInertia(fn (Assert $page): Assert => $page->where('receipts.data.0.receipt_number', 'RC-A'));
    }

    public function test_backfill_command_creates_historical_receipt_without_modifying_current_stock(): void
    {
        $this->ingredient->update(['current_stock' => 50]);

        $po = PurchaseOrder::create([
            'vendor_id' => $this->vendor->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-20261130-0001',
            'order_date' => '2026-11-30',
            'expected_date' => '2026-12-01',
            'status' => PurchaseOrderStatus::Received,
            'total_amount' => 300000,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 15000,
            'subtotal' => 300000,
        ]);

        $this->assertDatabaseCount('material_receipts', 0);

        $this->artisan('purchase-orders:backfill-receipts')->assertSuccessful();

        $this->assertDatabaseCount('material_receipts', 1);
        $this->assertDatabaseHas('material_receipts', [
            'purchase_order_id' => $po->id,
        ]);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 20,
            'condition' => 'baik',
        ]);

        // Saldo stok tidak digandakan
        $this->assertEquals(50.0, (float) $this->ingredient->fresh()->current_stock);

        // Idempoten saat dijalankan ulang
        $this->artisan('purchase-orders:backfill-receipts')->assertSuccessful();
        $this->assertDatabaseCount('material_receipts', 1);
    }

    private function createPendingReceipt(): MaterialReceipt
    {
        $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'receipt_date' => '2026-10-27',
            'items' => [['ingredient_id' => $this->ingredient->id, 'good_quantity' => 5, 'unit' => 'kg']],
        ])->assertRedirect();

        return MaterialReceipt::sole();
    }

    public function test_rejection_shows_warehouse_audit_details_without_adding_stock(): void
    {
        $receipt = $this->createPendingReceipt();
        $url = route('material-receipts.show', $receipt);

        $this->actingAs($this->gudang)->post(route('material-receipts.reject', $receipt), [
            'rejection_reason' => 'Barang belum tiba',
        ])->assertRedirect($url)->assertSessionHas('status');

        $this->get($url)->assertInertia(fn (Assert $page): Assert => $page
            ->where('receipt.status', 'rejected')
            ->where('receipt.rejection_reason', 'Barang belum tiba')
            ->where('receipt.rejecter_name', $this->gudang->name)
            ->has('receipt.rejected_at')
        );
        $this->actingAs($this->admin)->get(route('material-receipts.edit', $receipt))->assertForbidden();
        $this->assertSame(10.0, (float) $this->ingredient->refresh()->current_stock);
        $this->assertDatabaseCount('ingredient_stock_transactions', 0);
    }

    public function test_cancellation_shows_admin_audit_details_without_adding_stock(): void
    {
        $receipt = $this->createPendingReceipt();
        $url = route('material-receipts.show', $receipt);

        $this->actingAs($this->admin)->patch(route('material-receipts.cancel', $receipt), [
            'cancellation_reason' => 'Draft ganda',
        ])->assertRedirect($url)->assertSessionHas('status');

        $this->get($url)->assertInertia(fn (Assert $page): Assert => $page
            ->where('receipt.status', 'cancelled')
            ->where('receipt.cancellation_reason', 'Draft ganda')
            ->where('receipt.canceller_name', $this->admin->name)
            ->has('receipt.cancelled_at')
        );
        $this->get(route('material-receipts.edit', $receipt))->assertForbidden();
        $this->assertSame(10.0, (float) $this->ingredient->refresh()->current_stock);
        $this->assertDatabaseCount('ingredient_stock_transactions', 0);
    }

    public function test_admin_can_record_standalone_receipt_and_gudang_confirms_to_add_stock(): void
    {
        $this->ingredient->update(['current_stock' => 0]);

        $response = $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'purchase_order_id' => null,
            'receipt_date' => now()->format('Y-m-d'),
            'notes' => 'Pembelian langsung pasar tanpa PO',
            'items' => [
                [
                    'ingredient_id' => $this->ingredient->id,
                    'quantity' => 5,
                    'unit' => 'kg',
                    'condition' => 'baik',
                    'notes' => 'Segar',
                ],
            ],
        ]);

        $response->assertRedirect();
        $receipt = MaterialReceipt::whereNull('purchase_order_id')->latest('id')->firstOrFail();

        $this->assertDatabaseHas('material_receipts', [
            'id' => $receipt->id,
            'purchase_order_id' => null,
            'created_by' => $this->admin->id,
            'status' => 'pending_confirmation',
        ]);
        $this->assertEquals(0.0, (float) $this->ingredient->fresh()->current_stock);

        // Gudang mengonfirmasi penerimaan langsung -> stok baru bertambah
        $this->actingAs($this->gudang)
            ->post(route('material-receipts.confirm', $receipt))
            ->assertRedirect();

        $this->assertEquals(5.0, (float) $this->ingredient->fresh()->current_stock);
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $this->ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 5,
            'reference_type' => 'material_receipt',
            'reference_id' => $receipt->id,
        ]);

        $this->get(route('stock-cards.index', ['ingredient_id' => $this->ingredient->id]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('transactions.data.0.source.label', $receipt->receipt_number)
                ->where('transactions.data.0.source.sub', 'Pembelian Pasar Langsung')
                ->where('transactions.data.0.source.href', route('material-receipts.show', $receipt))
                ->where('transactions.data.0.balance_after', 5)
            );
    }
}
