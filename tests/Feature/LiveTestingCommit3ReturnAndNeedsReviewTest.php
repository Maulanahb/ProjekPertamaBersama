<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestDetail;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

        // Daftar pengembalian Gudang menampilkan item pending + tombol Konfirmasi Pengembalian
        $this->actingAs($this->gudang)
            ->get(route('material-returns.index'))
            ->assertOk()
            ->assertSee('PLN-RET-0001')
            ->assertSee('Menunggu Konfirmasi Pengembalian')
            ->assertSee('Konfirmasi Pengembalian');

        // Role lain (Admin/Owner/Produksi) tidak bisa konfirmasi -> 403
        foreach ([$this->admin, $this->owner, $this->produksi] as $nonGudang) {
            $this->actingAs($nonGudang)
                ->post(route('material-usages.confirm-return', $usage))
                ->assertForbidden();
        }

        // Gudang konfirmasi -> stok bertambah tepat sekali (50 + 2 = 52) & Kartu Stok tercatat
        $this->actingAs($this->gudang)
            ->from(route('material-returns.index'))
            ->post(route('material-usages.confirm-return', $usage))
            ->assertRedirect(route('material-returns.index'));

        $this->assertEquals(52.0, (float) $this->beras->fresh()->current_stock);
        $this->assertSame('returned', $usage->fresh()->return_status);

        $tx = IngredientStockTransaction::where('reference_type', 'material_return')
            ->where('reference_id', $usage->id)
            ->first();
        $this->assertNotNull($tx);
        $this->assertEquals(2.0, (float) $tx->quantity);
        $this->assertStringContainsString('PLN-RET-0001', (string) $tx->notes);

        // Konfirmasi dobel ditolak backend & stok tidak bertambah kedua kali
        $this->actingAs($this->gudang)
            ->post(route('material-usages.confirm-return', $usage))
            ->assertSessionHasErrors('return_status');

        $this->assertEquals(52.0, (float) $this->beras->fresh()->current_stock);
        $this->assertSame(1, IngredientStockTransaction::where('reference_type', 'material_return')->where('reference_id', $usage->id)->count());
    }

    public function test_gudang_reject_return_requires_reason_and_does_not_change_stock(): void
    {
        $usage = ProductionMaterialUsage::create([
            'production_plan_id' => $this->plan->id,
            'ingredient_id' => $this->beras->id,
            'planned_quantity' => 10,
            'actual_quantity' => 7,
            'remaining_quantity' => 3,
            'waste_quantity' => 0,
            'difference_quantity' => -3,
            'unit' => 'kg',
            'return_status' => 'pending_return',
            'needs_review' => false,
            'recorded_by' => $this->produksi->id,
        ]);

        // Tanpa alasan -> ditolak
        $this->actingAs($this->gudang)
            ->post(route('material-usages.reject-return', $usage), ['return_notes' => ''])
            ->assertSessionHasErrors('return_notes');

        // Dengan alasan -> ditolak resmi, stok tetap 50
        $this->actingAs($this->gudang)
            ->post(route('material-usages.reject-return', $usage), ['return_notes' => 'Kemasan beras terbuka dan lembap'])
            ->assertRedirect();

        $this->assertEquals(50.0, (float) $this->beras->fresh()->current_stock);
        $this->assertSame('rejected_return', $usage->fresh()->return_status);
        $this->assertSame('Kemasan beras terbuka dan lembap', $usage->fresh()->return_notes);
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
            ->assertSee('Perlu Ditinjau');

        $this->actingAs($this->produksi)
            ->get(route('productions.index'))
            ->assertOk()
            ->assertSee('Perlu Ditinjau');

        // Admin & Owner melihat label Perlu Ditinjau di Monitoring Produksi
        foreach ([$this->admin, $this->owner] as $monitorUser) {
            $this->actingAs($monitorUser)
                ->get(route('owner.production-monitoring.index', ['period' => 'all']))
                ->assertOk()
                ->assertSee('Perlu Ditinjau');
        }
    }
}
