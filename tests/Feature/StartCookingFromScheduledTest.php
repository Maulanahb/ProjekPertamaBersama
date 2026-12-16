<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StartCookingFromScheduledTest extends TestCase
{
    use RefreshDatabase;

    public function test_produksi_can_move_scheduled_plan_to_realization_and_sync_order_status(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $today = now()->toDateString();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['is_active' => true]);

        $order = CateringOrder::create([
            'order_number' => 'ORD-COOK-0001',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'total_amount' => 500000,
            'created_by' => $admin->id,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-COOK-0001',
            'catering_order_id' => $order->id,
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $produksi->id,
        ]);

        ProductionPlanDetail::create([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 50,
        ]);

        // Role lain ditolak 403
        foreach ([$admin, $gudang, $owner] as $nonProduksi) {
            $this->actingAs($nonProduksi)
                ->post(route('production-plans.start-cooking', $plan))
                ->assertForbidden();
        }

        // Detail rencana & tab Dijadwalkan di Realisasi menampilkan tombol pindah ke realisasi
        $this->actingAs($produksi)
            ->get(route('production-plans.show', $plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Show')
                ->where('plan.id', $plan->id)
                ->where('plan.status', 'scheduled')
                ->where('auth.permissions', fn (Collection $permissions): bool => ($permissions['production-plans.start-cooking'] ?? false) === true)
            );

        $this->actingAs($produksi)
            ->get(route('productions.index', ['status' => 'scheduled']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Productions/Index')
                ->where('filters.status', 'scheduled')
                ->where('plans.data.0.plan_number', 'PLN-COOK-0001')
                ->where('plans.data.0.status', 'scheduled')
                ->where('auth.permissions', fn (Collection $permissions): bool => ($permissions['productions.manage'] ?? false) === true)
            );

        foreach (['ProductionPlans/Show', 'Productions/Index'] as $component) {
            $source = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path("js/Pages/{$component}.tsx")));
            $this->assertStringContainsString('Mulai Masak', $source);
        }

        // Produksi memindahkan Dijadwalkan -> Sedang Dimasak & langsung diarahkan ke form Realisasi
        $this->actingAs($produksi)
            ->post(route('production-plans.start-cooking', $plan))
            ->assertRedirect(route('production-plans.realization.create', $plan));

        $this->assertEquals(ProductionPlanStatus::InProgress, $plan->fresh()->status);
        $this->assertSame('processing', $order->fresh()->status);

        // Idempoten: klik kedua kali tetap aman redirect ke form realisasi
        $this->actingAs($produksi)
            ->post(route('production-plans.start-cooking', $plan))
            ->assertRedirect(route('production-plans.realization.create', $plan));
    }

    public function test_draft_plan_cannot_be_moved_directly_to_realization(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $today = now()->toDateString();

        $draftPlan = ProductionPlan::create([
            'plan_number' => 'PLN-DRAFT-0001',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $produksi->id,
        ]);

        $this->actingAs($produksi)
            ->post(route('production-plans.start-cooking', $draftPlan))
            ->assertRedirect(route('production-plans.show', $draftPlan))
            ->assertSessionHas('warning');

        $this->assertEquals(ProductionPlanStatus::Draft, $draftPlan->fresh()->status);
    }
}
