<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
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

    public function test_staff_can_record_purchases_without_exposing_catalog_prices_to_warehouse(): void
    {
        $this->actingAs($this->gudang)
            ->get(route('material-receipts.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->missing('activeIngredients.0.standard_price')->has('purchaseOrders', 0));

        $this->postJson(route('material-receipts.store'))->assertUnprocessable();
        $this->post(route('shopping-list.allocate'))->assertForbidden();
        $this->post(route('admin.price-periods.save'))->assertForbidden();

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

    public function test_deleting_a_vendor_with_direct_purchase_history_only_deactivates_it(): void
    {
        $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'supplier_id' => $this->vendor->id, 'receipt_date' => today()->toDateString(),
            'items' => [['ingredient_id' => $this->ingredient->id, 'unit_price' => 12000, 'quantity' => 2, 'unit' => 'kg', 'condition' => 'baik']],
        ])->assertSessionHasNoErrors();
        $this->delete(route('suppliers.destroy', $this->vendor))->assertRedirect(route('suppliers.index'));
        $this->assertNotSoftDeleted($this->vendor);
        $this->assertFalse($this->vendor->refresh()->is_active);
    }

    public function test_vendor_prices_use_confirmed_snapshots_and_stay_private(): void
    {
        $other = Supplier::factory()->create(['is_active' => true]);
        foreach ([[$this->vendor, 12000], [$this->vendor, 14000], [$other, 11000], [$this->vendor, 999]] as [$vendor, $price]) {
            $this->actingAs($this->admin)->post(route('material-receipts.store'), [
                'supplier_id' => $vendor->id, 'receipt_date' => today()->toDateString(),
                'items' => [['ingredient_id' => $this->ingredient->id, 'unit_price' => $price, 'quantity' => 2, 'unit' => 'kg', 'condition' => 'baik']],
            ])->assertSessionHasNoErrors();
            if ($price !== 999) {
                $this->actingAs($this->gudang)->post(route('material-receipts.confirm', MaterialReceipt::latest('id')->first()))->assertSessionHasNoErrors();
            }
        }
        $this->vendor->update(['name' => 'Nama Baru']);
        $this->ingredient->update(['name' => 'Kentang Baru', 'standard_price' => 99999]);
        $url = route('suppliers.show', $this->vendor);
        $this->actingAs($this->admin)->get($url)->assertInertia(fn (Assert $page): Assert => $page
            ->where('purchases.summary.total', 52000)
            ->where('purchases.prices.0.last.ingredient', 'Kentang Dieng Super')
            ->where('purchases.prices.0.last.vendor', 'PT Agrikultur Nusantara')
            ->where('purchases.prices.0.last.price', 14000)
            ->where('purchases.prices.0.previous', 12000)
            ->where('purchases.prices.0.other.price', 11000)
            ->has('purchases.receipts', 2));
        $this->actingAs($this->gudang)->get($url)->assertInertia(fn (Assert $page): Assert => $page->missing('purchases'));
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
    }

    public function test_operational_admin_is_blocked_from_direct_purchase_and_receipt_endpoints(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('material-receipts.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('material-receipts.store'), [
            'receipt_date' => today()->toDateString(),
            'items' => [['ingredient_id' => $this->ingredient->id, 'quantity' => 1, 'unit' => 'kg', 'condition' => 'baik']],
        ])->assertForbidden();
        $this->actingAs($admin)->postJson(route('material-receipts.vendors.store'), ['name' => 'Toko Terlarang'])->assertForbidden();
        $this->actingAs($admin)->postJson(route('material-receipts.interpret'), ['raw_text' => 'Beras 2kg'])->assertForbidden();

        // Gudang tetap dapat mencatat pembelian langsung tanpa riwayat pribadi khusus admin
        $vendor = $this->actingAs($this->gudang)->postJson(route('material-receipts.vendors.store'), ['name' => 'Toko '.$this->gudang->id])->assertCreated();
        $this->post(route('material-receipts.store'), [
            'supplier_id' => $vendor->json('id'),
            'receipt_date' => today()->toDateString(),
            'items' => [['ingredient_id' => $this->ingredient->id, 'quantity' => 2, 'unit' => 'kg', 'condition' => 'baik']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('material_receipts', ['created_by' => $this->gudang->id, 'supplier_id' => $vendor->json('id'), 'status' => 'pending_confirmation']);
        $this->actingAs($this->gudang)->get(route('material-receipts.create'))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->missing('personalHistory'));
    }

    public function test_staff_can_add_a_vendor_by_name_only_during_purchase(): void
    {
        foreach ([$this->admin, $this->gudang] as $user) {
            $name = 'Vendor '.$user->id;
            $this->actingAs($user)->postJson(route('material-receipts.vendors.store'), ['name' => $name, 'is_active' => false])
                ->assertCreated()->assertJsonPath('name', $name)->assertJsonStructure(['id']);
            $this->assertDatabaseHas('vendors', ['name' => $name, 'is_active' => true]);
            $this->postJson(route('material-receipts.vendors.store'), ['name' => $name])->assertUnprocessable();
        }

        $this->actingAs(User::factory()->admin()->create())->postJson(route('material-receipts.vendors.store'), ['name' => 'Vendor Admin'])->assertForbidden();
        $this->actingAs($this->customerUser)->postJson(route('material-receipts.vendors.store'), ['name' => 'X'])->assertForbidden();
    }

    public function test_customer_cannot_access_create_receipt_page(): void
    {
        $this->actingAs($this->customerUser)
            ->get(route('material-receipts.create'))
            ->assertForbidden();
    }

    #[TestWith(['admin'])]
    #[TestWith(['gudang'])]
    public function test_internal_staff_can_confirm_physical_receipt_with_conditions(string $role): void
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

        $confirmer = $role === 'admin' ? $this->admin : $this->gudang;
        $this->actingAs($confirmer)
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
                ->where('receipt.confirmer_name', $confirmer->name)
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

    public function test_gudang_can_interpret_receipt_with_prices_and_view_own_direct_receipt_evidence(): void
    {
        Storage::fake('local');

        $this->actingAs($this->gudang)
            ->postJson(route('material-receipts.interpret'), ['raw_text' => 'Ayam 5 kg @Rp36.000/kg'])
            ->assertOk()
            ->assertJsonPath('items.0.price', 36000);

        $evidenceFile = UploadedFile::fake()->image('nota-gudang.jpg');
        $this->actingAs($this->gudang)
            ->post(route('material-receipts.store'), [
                'purchase_order_id' => null,
                'receipt_date' => now()->format('Y-m-d'),
                'evidence' => $evidenceFile,
                'items' => [[
                    'ingredient_id' => $this->ingredient->id,
                    'bought' => 5,
                    'good_quantity' => 5,
                    'damaged_quantity' => 0,
                    'unit' => 'kg',
                    'unit_price' => 36000,
                ]],
            ])
            ->assertRedirect();

        $ownReceipt = MaterialReceipt::whereNull('purchase_order_id')->latest('id')->firstOrFail();
        $ownEvidenceId = (int) DB::table('operational_evidence')
            ->where('kind', 'receipt')
            ->where('record_id', $ownReceipt->id)
            ->value('id');
        $this->assertGreaterThan(0, $ownEvidenceId);

        $this->actingAs($this->gudang)
            ->get(route('material-receipts.show', $ownReceipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('canViewPrices', true)
                ->where('evidenceId', $ownEvidenceId)
                ->where('receipt.details.0.unit_price', 36000)
            );

        $this->actingAs($this->gudang)
            ->get(route('operational-evidence.download', $ownEvidenceId))
            ->assertOk();

        // Revision evidence remains forbidden for gudang
        $revisionPath = UploadedFile::fake()->image('revisi.jpg')->store('evidence/revision', 'local');
        $revisionEvidenceId = (int) DB::table('operational_evidence')->insertGetId([
            'kind' => 'revision',
            'record_id' => 999,
            'path' => $revisionPath,
            'created_at' => now(),
        ]);
        $this->actingAs($this->gudang)
            ->get(route('operational-evidence.download', $revisionEvidenceId))
            ->assertForbidden();

        // PO-vendor receipt evidence remains forbidden for gudang
        $po = PurchaseOrder::create([
            'order_number' => 'PO-VND-SEC-01',
            'vendor_id' => $this->vendor->id,
            'order_date' => now()->toDateString(),
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $this->admin->id,
        ]);
        $poReceipt = MaterialReceipt::create([
            'purchase_order_id' => $po->id,
            'receipt_number' => 'RCV-PO-SEC-01',
            'receipt_date' => now()->toDateString(),
            'status' => 'pending_confirmation',
            'created_by' => $this->admin->id,
            'received_by' => $this->gudang->id,
        ]);
        $poEvidencePath = UploadedFile::fake()->image('nota-po.jpg')->store('evidence/receipt', 'local');
        $poEvidenceId = (int) DB::table('operational_evidence')->insertGetId([
            'kind' => 'receipt',
            'record_id' => $poReceipt->id,
            'path' => $poEvidencePath,
            'created_at' => now(),
        ]);
        $this->actingAs($this->gudang)
            ->get(route('operational-evidence.download', $poEvidenceId))
            ->assertForbidden();
        $this->actingAs($this->gudang)
            ->get(route('material-receipts.show', $poReceipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('canViewPrices', false)
                ->where('evidenceId', null)
            );

        // Cross-owner standalone receipts (created by super_admin or another gudang user) must hide evidenceId and return 403 on download
        $otherGudang = User::factory()->create(['role' => UserRole::Gudang]);
        foreach ([$this->admin, $otherGudang] as $idx => $creator) {
            $otherReceipt = MaterialReceipt::create([
                'purchase_order_id' => null,
                'receipt_number' => "RCV-CROSS-0{$idx}",
                'receipt_date' => now()->toDateString(),
                'status' => 'confirmed',
                'created_by' => $creator->id,
                'received_by' => $creator->id,
                'confirmed_by' => $creator->id,
                'confirmed_at' => now(),
            ]);
            $otherPath = UploadedFile::fake()->image("cross-{$idx}.jpg")->store('evidence/receipt', 'local');
            $otherEvidenceId = (int) DB::table('operational_evidence')->insertGetId([
                'kind' => 'receipt',
                'record_id' => $otherReceipt->id,
                'path' => $otherPath,
                'created_at' => now(),
            ]);

            $this->actingAs($this->gudang)
                ->get(route('material-receipts.show', $otherReceipt))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('canViewPrices', false)
                    ->where('evidenceId', null)
                );
            $this->actingAs($this->gudang)
                ->get(route('operational-evidence.download', $otherEvidenceId))
                ->assertForbidden();
        }
    }

    public function test_single_person_can_save_and_confirm_direct_receipt_in_one_step(): void
    {
        $this->ingredient->update(['current_stock' => 2]);

        foreach ([$this->admin, $this->gudang] as $idx => $actor) {
            $this->actingAs($actor)
                ->post(route('material-receipts.store'), [
                    'purchase_order_id' => null,
                    'receipt_date' => now()->format('Y-m-d'),
                    'confirm_immediately' => true,
                    'items' => [[
                        'ingredient_id' => $this->ingredient->id,
                        'bought' => 3,
                        'good_quantity' => 3,
                        'damaged_quantity' => 0,
                        'unit' => 'kg',
                        'unit_price' => 15000 + ($idx * 1000),
                    ]],
                ])
                ->assertRedirect();

            $receipt = MaterialReceipt::latest('id')->firstOrFail();
            $this->assertSame('confirmed', $receipt->resolvedStatus()->value);
            $this->assertSame($actor->id, (int) $receipt->confirmed_by);
            $this->assertNotNull($receipt->confirmed_at);
            $this->assertDatabaseHas('ingredient_stock_transactions', [
                'ingredient_id' => $this->ingredient->id,
                'transaction_type' => 'in',
                'reference_type' => 'material_receipt',
                'reference_id' => $receipt->id,
            ]);
        }

        $this->assertEquals(8.0, (float) $this->ingredient->fresh()->current_stock);
    }

    public function test_gudang_dashboard_highlights_explicit_po_stock_shortfall_separately_from_minimum_stock(): void
    {
        $customer = Customer::factory()->create(['name' => 'RS Kurang Stok', 'is_active' => true]);
        $item = Ingredient::factory()->create([
            'name' => 'Beras Pandan Wangi',
            'unit' => 'kg',
            'current_stock' => 4,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);

        $order = SupplyOrder::create([
            'order_number' => 'SO-SHORT-001',
            'customer_id' => $customer->id,
            'source_type' => 'manual',
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->toDateString(),
            'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $item->id,
            'raw_item_name' => 'Beras Pandan Wangi',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 18000,
            'subtotal_sell' => 180000,
        ]);

        $this->actingAs($this->gudang)
            ->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('actionQueue', function ($queue): bool {
                    $entry = collect($queue)->first(fn (array $row): bool => str_contains((string) ($row['title'] ?? ''), 'Stok kurang untuk PO: Beras Pandan Wangi'));
                    if ($entry === null) {
                        return false;
                    }
                    $detail = (string) ($entry['detail'] ?? '');

                    return str_contains($detail, 'Kurang 6')
                        && str_contains($detail, 'tersedia 4')
                        && str_contains($detail, 'butuh 10');
                })
            );
    }
}
