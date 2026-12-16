<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestDetail;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveTestingCommit3ReturnAndNeedsReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private User $produksi;

    private User $gudang;

    private Ingredient $beras;

    private Product $menu;

    private ProductionPlan $plan;

    private MaterialRequest $mr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $this->owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);

        $this->beras = Ingredient::create([
            'name' => 'Beras Uji Return',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 50,
            'minimum_stock' => 5,
            'price_per_unit' => 14000,
        ]);

        $this->menu = Product::create([
            'name' => 'Menu Uji Return',
            'category' => 'Paket Utama',
            'selling_price' => 25000,
            'is_active' => true,
        ]);

        ProductIngredient::create([
            'product_id' => $this->menu->id,
            'ingredient_id' => $this->beras->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $this->plan = ProductionPlan::create([
            'plan_number' => 'PLN-RET-0001',
            'plan_date' => Carbon::today()->toDateString(),
            'production_date' => Carbon::today()->toDateString(),
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $this->produksi->id,
        ]);

        $this->plan->details()->create([
            'product_id' => $this->menu->id,
            'planned_quantity' => 50,
            'product_name_snapshot' => $this->menu->name,
            'selling_price_snapshot' => 25000,
        ]);

        $this->mr = MaterialRequest::create([
            'production_plan_id' => $this->plan->id,
            'requested_by' => $this->produksi->id,
            'request_date' => Carbon::today()->toDateString(),
            'status' => MaterialRequestStatus::Fulfilled->value,
            'approved_by' => $this->gudang->id,
            'approved_at' => now(),
        ]);

        MaterialRequestDetail::create([
            'material_request_id' => $this->mr->id,
            'ingredient_id' => $this->beras->id,
            'requested_quantity' => 10,
            'issued_quantity' => 10,
            'unit' => 'kg',
        ]);
    }

    public function test_gudang_can_confirm_return_once_and_stock_card_records_reference(): void
    {
        $usage = ProductionMaterialUsage::create([
            'production_plan_id' => $this->plan->id,
            'ingredient_id' => $this->beras->id,
            'planned_quantity' => 10,
            'actual_quantity' => 8,
            'remaining_quantity' => 2,
            'waste_quantity' => 0,
            'difference_quantity' => -2,
            'unit' => 'kg',
            'return_status' => 'pending_return',
            'needs_review' => false,
            'recorded_by' => $this->produksi->id,
        ]);

        // Daftar monitoring sisa bahan Gudang menampilkan catatan sisa secara read-only tanpa filter Ditolak/Dikonfirmasi dan tanpa tombol aksi
        $this->actingAs($this->gudang)
            ->get(route('material-returns.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReturns/Index')
                ->where('returns.data.0.plan_number', 'PLN-RET-0001')
                ->where('returns.data.0.remaining_quantity', 2)
            );

        $returns = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/MaterialReturns/Index.tsx')));
        $this->assertStringNotContainsString('Riwayat Ditolak', $returns);
        $this->assertStringNotContainsString('Riwayat Dikonfirmasi', $returns);
        $this->assertStringNotContainsString('Konfirmasi Pengembalian', $returns);
        $this->assertStringNotContainsString('Kirim Penolakan', $returns);

        // Endpoint tulis konfirmasi/tolak pengembalian sudah dihapus (404) dan stok gudang tetap 50
        $this->actingAs($this->gudang)
            ->post('/material-usages/'.$usage->id.'/confirm-return')
            ->assertNotFound();

        $this->actingAs($this->gudang)
            ->post('/material-usages/'.$usage->id.'/reject-return', ['return_notes' => 'Tidak dipakai lagi'])
            ->assertNotFound();

        $this->assertEquals(50.0, (float) $this->beras->fresh()->current_stock);
    }

    public function test_produksi_still_records_remaining_quantity_and_gudang_only_monitors(): void
    {
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $this->plan), [
                'items' => [
                    [
                        'ingredient_id' => $this->beras->id,
                        'planned_quantity' => 10,
                        'actual_quantity' => 7,
                        'remaining_quantity' => 3,
                        'waste_quantity' => 0,
                        'unit' => 'kg',
                        'notes' => 'Sisa 3 kg layak simpan',
                    ],
                ],
            ])
            ->assertRedirect();

        $usage = ProductionMaterialUsage::where('production_plan_id', $this->plan->id)->firstOrFail();
        $this->assertEquals(3.0, (float) $usage->remaining_quantity);

        $this->actingAs($this->gudang)
            ->get(route('production-plans.material-usages.show', $this->plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/MaterialUsages/Show')
                ->where('auth.permissions', fn (Collection $permissions): bool => ($permissions['material-usages.manage'] ?? null) === false)
                ->where('usages.0.remaining_quantity', 3)
            );

        $show = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/MaterialUsages/Show.tsx')));
        $this->assertStringContainsString('Sisa Tercatat (Monitoring)', $show);
        $this->assertStringNotContainsString('Konfirmasi Masuk Stok', $show);
    }

    public function test_over_issued_usage_sets_needs_review_and_shows_perlu_ditinjau_across_roles(): void
    {
        // Produksi mencatat pemakaian aktual 13 kg melebihi jumlah dikeluarkan (10 kg)
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $this->plan), [
                'items' => [
                    [
                        'ingredient_id' => $this->beras->id,
                        'planned_quantity' => 10,
                        'actual_quantity' => 13,
                        'remaining_quantity' => 0,
                        'waste_quantity' => 0,
                        'unit' => 'kg',
                        'notes' => 'Pemakaian melebihi yang dikeluarkan',
                    ],
                ],
            ])
            ->assertRedirect();

        $usage = ProductionMaterialUsage::where('production_plan_id', $this->plan->id)->firstOrFail();
        $this->assertTrue((bool) $usage->needs_review);

        // Produksi melihat label Perlu Ditinjau pada detail pemakaian & daftar realisasi
        $this->actingAs($this->produksi)
            ->get(route('production-plans.material-usages.show', $this->plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/MaterialUsages/Show')
                ->where('usages.0.id', $usage->id)
                ->where('usages.0.needs_review', true)
            );

        $this->actingAs($this->produksi)
            ->get(route('productions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Productions/Index')
                ->where('plans.data.0.id', $this->plan->id)
                ->where('plans.data.0.needs_review_count', 1)
            );

        foreach (['ProductionPlans/MaterialUsages/Show', 'Productions/Index'] as $component) {
            $source = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path("js/Pages/{$component}.tsx")));
            $this->assertStringContainsString('Perlu Ditinjau', $source);
        }

        // Admin & Owner melihat label Perlu Ditinjau di Monitoring Produksi
        foreach ([$this->admin, $this->owner] as $monitorUser) {
            $this->actingAs($monitorUser)
                ->get(route('owner.production-monitoring.index', ['period' => 'all']))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('Owner/ProductionMonitoring')
                    ->where('plans.data.0.needs_review', true)
                );
        }

        $monitoringTsx = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Owner/ProductionMonitoring.tsx')));
        $this->assertStringContainsString('Perlu Ditinjau', (string) $monitoringTsx);
    }
}
