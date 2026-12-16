<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RetestFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createRealAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Admin Asli',
            'email' => 'admin.asli@foodflow.id',
            'role' => UserRole::Admin,
            'status' => 'aktif',
        ]);
    }

    public function test_04_real_admin_sees_full_contacts_and_can_export_orders_and_suppliers(): void
    {
        $realAdmin = $this->createRealAdmin();
        $customer = Customer::create([
            'name' => 'PT Nusantara Fiktif',
            'phone' => '081222333444',
            'email' => 'pic@nusantara.example',
            'address' => 'Jl. Brawijaya No. 10, Kediri',
            'is_active' => true,
        ]);
        $supplier = Supplier::create([
            'name' => 'UD Pangan Mandiri',
            'phone' => '085777888999',
            'email' => 'order@panganmandiri.example',
            'address' => 'Jl. Dhoho No. 22, Kediri',
            'is_active' => true,
        ]);
        $order = CateringOrder::create([
            'order_number' => 'ORD-REAL-001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 150000,
            'created_by' => $realAdmin->id,
        ]);

        $this->actingAs($realAdmin)->get(route('catering-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Index')
                ->where('orders.data.0.customer.phone', '081222333444')
            );

        $this->actingAs($realAdmin)->get(route('catering-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.customer.phone', '081222333444')
                ->where('order.customer.address', 'Jl. Brawijaya No. 10, Kediri')
            );

        $this->actingAs($realAdmin)->get(route('suppliers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Suppliers/Index')
                ->where('suppliers.data.0.phone', '085777888999')
            );

        $this->actingAs($realAdmin)->get('/export/catering-orders/csv')->assertOk();
        $this->actingAs($realAdmin)->get('/export/suppliers/csv')->assertOk();
    }

    public function test_05_and_06_import_new_creates_opening_stock_zero_stock_creates_none_and_reimport_is_idempotent(): void
    {
        $admin = $this->createRealAdmin();

        $csv = implode("\n", [
            'name,category,unit,current_stock,minimum_stock,price_per_unit',
            'Beras Melati Arunika,Bahan Pokok,kg,3,1,13500',
            'Garam Halus Arunika,Bumbu,kg,0,1,5000',
        ]);

        $this->actingAs($admin)
            ->from(route('ingredients.index'))
            ->post(route('ingredients.import'), ['csv' => UploadedFile::fake()->createWithContent('import.csv', $csv)])
            ->assertRedirect(route('ingredients.index'));

        $beras = Ingredient::where('name', 'Beras Melati Arunika')->firstOrFail();
        $garam = Ingredient::where('name', 'Garam Halus Arunika')->firstOrFail();

        $this->assertEquals(13500.0, (float) $beras->standard_price);
        $this->assertEquals(3.0, (float) $beras->current_stock);
        $this->assertSame(1, IngredientStockTransaction::where('ingredient_id', $beras->id)->count());

        $totalIn = (float) IngredientStockTransaction::where('ingredient_id', $beras->id)->where('transaction_type', 'in')->sum('quantity');
        $totalOut = (float) IngredientStockTransaction::where('ingredient_id', $beras->id)->where('transaction_type', 'out')->sum('quantity');
        $this->assertEquals((float) $beras->current_stock, $totalIn - $totalOut);

        // Zero stock creates 0 mutations
        $this->assertSame(0, IngredientStockTransaction::where('ingredient_id', $garam->id)->count());

        // Re-import is idempotent
        $this->actingAs($admin)
            ->from(route('ingredients.index'))
            ->post(route('ingredients.import'), ['csv' => UploadedFile::fake()->createWithContent('import.csv', $csv)])
            ->assertRedirect(route('ingredients.index'));

        $this->assertSame(1, Ingredient::where('name', 'Beras Melati Arunika')->count());
        $this->assertEquals(3.0, (float) $beras->fresh()->current_stock);
        $this->assertSame(1, IngredientStockTransaction::where('ingredient_id', $beras->id)->count());
    }

    public function test_07_backfill_opening_stock_dry_run_execute_idempotent_and_reports_anomalies(): void
    {
        $admin = $this->createRealAdmin();

        $noTx = Ingredient::create([
            'name' => 'Minyak Kelapa Arunika',
            'category' => 'Bahan Pokok',
            'unit' => 'liter',
            'current_stock' => 2,
            'minimum_stock' => 1,
            'standard_price' => 21000,
            'is_active' => true,
        ]);

        $anomaly = Ingredient::create([
            'name' => 'Gula Pasir Anomali',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 10,
            'minimum_stock' => 2,
            'standard_price' => 16000,
            'is_active' => true,
        ]);

        IngredientStockTransaction::create([
            'ingredient_id' => $anomaly->id,
            'transaction_type' => 'in',
            'quantity' => 4,
            'transaction_date' => now()->toDateString(),
            'reference_type' => 'manual',
            'notes' => 'Mutasi parsial',
            'created_by' => $admin->id,
        ]);

        // Dry-run makes 0 DB changes and reports anomaly
        Artisan::call('foodflow:backfill-ingredient-opening-stock');
        $dryOutput = Artisan::output();
        $this->assertStringContainsString('Minyak Kelapa Arunika', $dryOutput);
        $this->assertStringContainsString('Gula Pasir Anomali', $dryOutput);
        $this->assertStringContainsString('MODE DRY-RUN', $dryOutput);
        $this->assertSame(0, IngredientStockTransaction::where('ingredient_id', $noTx->id)->count());

        // Execute creates 1 Saldo Awal for noTx and does NOT touch anomaly
        Artisan::call('foodflow:backfill-ingredient-opening-stock', ['--execute' => true]);
        $this->assertSame(1, IngredientStockTransaction::where('ingredient_id', $noTx->id)->where('reference_type', 'initial_stock')->count());
        $this->assertSame(1, IngredientStockTransaction::where('ingredient_id', $anomaly->id)->count());

        // Second execute is idempotent
        Artisan::call('foodflow:backfill-ingredient-opening-stock', ['--execute' => true]);
        $this->assertSame(1, IngredientStockTransaction::where('ingredient_id', $noTx->id)->count());
    }

    public function test_08_sitemap_contains_only_canonical_200_urls_and_no_404_routes(): void
    {
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $content = $sitemap->getContent();

        $this->assertStringNotContainsString('/menu-paket', $content);
        $this->assertStringNotContainsString('/cara-kerja', $content);
        $this->assertStringNotContainsString('/kontak', $content);

        preg_match_all('/<loc>(.*?)<\/loc>/', $content, $matches);
        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $url) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $this->get($path)->assertOk();
        }
    }

    public function test_09_production_plan_buttons_match_status_and_backend_enforces_state_machine(): void
    {
        $admin = $this->createRealAdmin();
        $product = Product::create(['name' => 'Paket Sehat Fiktif', 'selling_price' => 25000, 'is_active' => true]);

        $customer = Customer::factory()->create(['is_active' => true]);
        $order = CateringOrder::create([
            'order_number' => 'ORD-BTN-001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 500000,
            'created_by' => $admin->id,
        ]);
        $order->details()->create([
            'product_id' => $product->id,
            'quantity' => 20,
            'unit_price' => 25000,
            'subtotal' => 500000,
        ]);

        // New plan starts as Draft and can be deleted cleanly
        $this->actingAs($admin)->post(route('production-plans.store'), [
            'catering_order_id' => $order->id,
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'planned_quantity' => 20],
            ],
        ])->assertRedirect();

        $draftPlan = ProductionPlan::latest('id')->firstOrFail();
        $this->assertSame(ProductionPlanStatus::Draft, $draftPlan->status);
        $this->assertTrue($draftPlan->canEdit());
        $this->assertTrue($draftPlan->canDelete());
        $this->assertTrue($draftPlan->canSubmitMaterialRequest());

        $draftShow = $this->actingAs($admin)->get(route('production-plans.show', $draftPlan));
        $draftShow->assertOk();
        $draftShow->assertInertia(fn (Assert $page): Assert => $page
            ->component('ProductionPlans/Show')
            ->where('auth.permissions', fn (Collection $permissions): bool => ($permissions['production-plans.manage'] ?? false) === true)
            ->where('plan.status', 'draft')
            ->where('plan.can_delete', true)
            ->where('plan.can_edit', true)
        );

        $source = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Show.tsx')));
        $this->assertStringContainsString('canManage && plan.can_delete', $source);
        $this->assertStringContainsString('Hapus Rencana', $source);
        $this->assertStringContainsString('canManage && plan.can_edit', $source);
        $this->assertStringContainsString('Edit Rencana', $source);
        $this->assertStringContainsString('canManage && plan.can_submit_mr', $source);
        $this->assertStringContainsString('Ajukan ke Gudang', $source);

        // Completed and Cancelled plans hide Edit, Hapus, and Ajukan ke Gudang, and backend rejects submit
        foreach ([ProductionPlanStatus::Completed, ProductionPlanStatus::Cancelled] as $lockedStatus) {
            $lockedPlan = ProductionPlan::create([
                'plan_number' => 'PLN-ST-'.$lockedStatus->value,
                'plan_date' => now()->toDateString(),
                'production_date' => now()->toDateString(),
                'status' => $lockedStatus,
                'created_by' => $admin->id,
            ]);

            $this->assertFalse($lockedPlan->canEdit());
            $this->assertFalse($lockedPlan->canDelete());
            $this->assertFalse($lockedPlan->canSubmitMaterialRequest());

            $show = $this->actingAs($admin)->get(route('production-plans.show', $lockedPlan));
            $show->assertOk();
            $show->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Show')
                ->where('plan.status', $lockedStatus->value)
                ->where('plan.can_delete', false)
                ->where('plan.can_edit', false)
                ->where('plan.can_submit_mr', false)
            );

            $this->actingAs($admin)
                ->post(route('production-plans.material-requests.store', $lockedPlan))
                ->assertRedirect(route('production-plans.show', $lockedPlan))
                ->assertSessionHas('error');
        }
    }

    public function test_10_footer_build_is_hidden_for_admin(): void
    {
        Config::set('app.release_commit', 'fd244e9');

        $realAdmin = $this->createRealAdmin();

        $realResp = $this->actingAs($realAdmin)->get(route('admin.dashboard'));
        $realResp->assertOk();
        $realResp->assertDontSee('fd244e9');
    }
}
