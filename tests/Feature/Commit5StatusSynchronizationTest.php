<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestDetail;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Commit5StatusSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $produksi;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
    }

    public function test_processing_is_blocked_without_plan_or_when_mr_is_pending_partial_or_rejected_with_exact_shortage_message(): void
    {
        $customer = Customer::factory()->create(['name' => 'PT Sinkron Fiktif']);
        $beras = Ingredient::factory()->create(['name' => 'Beras', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);

        $today = now()->toDateString();
        $order = CateringOrder::create([
            'order_number' => 'ORD-SYNC-001',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'total_amount' => 1000000,
            'created_by' => $this->admin->id,
        ]);

        // 1. Belum ada Rencana Produksi -> ditolak di UI & backend
        $this->actingAs($this->admin)->get(route('catering-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('materialReadiness.ready', false)
                ->where('materialReadiness.reason', fn ($r): bool => str_contains((string) $r, 'Rencana produksi untuk pesanan ini belum dibuat'))
            );
        $this->assertStringContainsString(
            'Bahan Belum',
            (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'))
        );

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $order->fresh()->status);

        // 2. Ada rencana Draft, belum ada MR -> ditolak
        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-SYNC-001',
            'catering_order_id' => $order->id,
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $this->produksi->id,
        ]);

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $order->fresh()->status);

        // 3. Ada MR tetapi masih Partially Fulfilled (kekurangan Beras 2 kg, Ayam 5 kg) -> pesan eksak!
        $mr = MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $this->produksi->id,
            'request_date' => $today,
            'status' => MaterialRequestStatus::PartiallyFulfilled->value,
        ]);
        MaterialRequestDetail::create([
            'material_request_id' => $mr->id,
            'ingredient_id' => $beras->id,
            'requested_quantity' => 10,
            'issued_quantity' => 8, // kurang 2 kg
            'unit' => 'kg',
        ]);
        MaterialRequestDetail::create([
            'material_request_id' => $mr->id,
            'ingredient_id' => $ayam->id,
            'requested_quantity' => 5,
            'issued_quantity' => 0, // kurang 5 kg
            'unit' => 'kg',
        ]);

        $this->actingAs($this->admin)->get(route('catering-orders.show', $order))
            ->assertOk()
            ->assertSee('Belum dapat diproses. Kekurangan: Beras 2 kg, Ayam 5 kg.');

        $resp = $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing']);
        $resp->assertSessionHasErrors([
            'status' => 'Belum dapat diproses. Kekurangan: Beras 2 kg, Ayam 5 kg.',
        ]);
        $this->assertSame('confirmed', $order->fresh()->status);

        // Tidak boleh bypass lewat endpoint edit/update juga!
        $this->actingAs($this->admin)
            ->put(route('catering-orders.update', $order), [
                'delivery_date' => $today,
                'status' => 'processing',
            ])
            ->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $order->fresh()->status);

        // 4. MR Ditolak -> tetap ditolak
        $mr->update(['status' => MaterialRequestStatus::Rejected->value]);
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_processing_succeeds_after_mr_fulfilled_and_atomically_sets_plan_to_in_progress_then_realization_completes_both(): void
    {
        $customer = Customer::factory()->create(['name' => 'PT Siap Masak Fiktif']);
        $ingredient = Ingredient::factory()->create(['name' => 'Beras Siap Fiktif', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Paket Siap Fiktif', 'is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $today = now()->toDateString();
        $order = CateringOrder::create([
            'order_number' => 'ORD-SYNC-002',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'total_amount' => 1500000,
            'created_by' => $this->admin->id,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-SYNC-002',
            'catering_order_id' => $order->id,
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $this->produksi->id,
        ]);
        $detail = ProductionPlanDetail::create(array_merge([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 50,
        ], ProductionPlanDetail::buildSnapshotAttributes($product, 50)));

        // Produksi ajukan MR -> Gudang penuhi penuh -> MR Fulfilled & Plan otomatis Scheduled
        $this->actingAs($this->produksi)->post(route('production-plans.material-requests.store', $plan))->assertRedirect();
        $mr = MaterialRequest::where('production_plan_id', $plan->id)->firstOrFail();
        $mrDetail = $mr->details()->firstOrFail();

        $this->actingAs($this->gudang)->post(route('material-requests.verify', $mr), [
            'items' => [['detail_id' => $mrDetail->id, 'issued_quantity' => 10.0]],
        ])->assertRedirect();

        $this->assertEquals(MaterialRequestStatus::Fulfilled, $mr->fresh()->resolvedStatus());
        $this->assertEquals(ProductionPlanStatus::Scheduled, $plan->fresh()->status);

        // Admin ubah Pesanan ke Diproses -> berhasil & Plan otomatis menjadi Sedang Dimasak (in_progress)!
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertEquals(ProductionPlanStatus::InProgress, $plan->fresh()->status);

        // Idempotent repeat: kirim processing kedua kali aman tanpa error atau efek ganda
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertRedirect()
            ->assertSessionHas('info');
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertEquals(ProductionPlanStatus::InProgress, $plan->fresh()->status);

        // Produksi isi realisasi penuh -> Plan Selesai & Order otomatis Selesai (delivered)
        $this->actingAs($this->produksi)
            ->post(route('production-plans.realization.store', $plan), [
                'production_date' => $today,
                'items' => [['detail_id' => $detail->id, 'actual_quantity' => 50]],
            ])
            ->assertRedirect(route('productions.index'));

        $this->assertEquals(ProductionPlanStatus::Completed, $plan->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_illegal_status_jumps_are_rejected(): void
    {
        $customer = Customer::factory()->create();
        $today = now()->toDateString();

        $pendingOrder = CateringOrder::create([
            'order_number' => 'ORD-JUMP-001',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'pending',
            'total_amount' => 500000,
            'created_by' => $this->admin->id,
        ]);

        // Pending tidak boleh lompat langsung ke processing atau delivered
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $pendingOrder), ['status' => 'processing'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $pendingOrder), ['status' => 'delivered'])
            ->assertSessionHasErrors('status');
        $this->assertSame('pending', $pendingOrder->fresh()->status);

        // Confirmed tidak boleh lompat langsung ke delivered
        $pendingOrder->update(['status' => 'confirmed']);
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $pendingOrder), ['status' => 'delivered'])
            ->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $pendingOrder->fresh()->status);
    }
}
