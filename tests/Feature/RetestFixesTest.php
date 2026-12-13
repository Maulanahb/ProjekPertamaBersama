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
use App\Services\DemoRoleSwitcherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RetestFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createDemoAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Demo Admin',
            'email' => 'demo.admin@foodflow.test',
            'role' => UserRole::Admin,
            'status' => 'aktif',
            'is_demo' => true,
        ]);
    }

    private function createRealAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Admin Asli',
            'email' => 'admin.asli@foodflow.id',
            'role' => UserRole::Admin,
            'status' => 'aktif',
            'is_demo' => false,
        ]);
    }

    public function test_01_demo_flag_false_parsing_hides_switcher_banner_and_rejects_endpoints_even_with_stale_session(): void
    {
        $demoAdmin = $this->createDemoAdmin();
        User::factory()->create([
            'name' => 'Demo Gudang',
            'email' => 'demo.gudang@foodflow.test',
            'role' => UserRole::Gudang,
            'status' => 'aktif',
            'is_demo' => true,
        ]);

        // Test all falsy string/boolean representations
        foreach ([false, 'false', '0', 'off', '', null] as $falsyValue) {
            Config::set('demo.role_switcher', $falsyValue);

            $resp = $this->actingAs($demoAdmin)
                ->withSession([
                    DemoRoleSwitcherService::SESSION_KEY => [
                        'original_user_id' => $demoAdmin->id,
                        'active' => true,
                    ],
                ])
                ->get(route('admin.dashboard'));

            $resp->assertOk();
            $resp->assertDontSee('demo-role-switcher-select');
            $resp->assertDontSee('Mode Demo — Role:');

            $this->actingAs($demoAdmin)
                ->post(route('demo.switch-role'), ['role' => UserRole::Gudang->value])
                ->assertForbidden();

            $this->actingAs($demoAdmin)
                ->withSession([
                    DemoRoleSwitcherService::SESSION_KEY => [
                        'original_user_id' => $demoAdmin->id,
                        'active' => true,
                    ],
                ])
                ->post(route('demo.switch-role.return'))
                ->assertForbidden();
        }

        // Flag true restores switcher from demo.admin
        Config::set('demo.role_switcher', true);
        $enabledResp = $this->actingAs($demoAdmin)->get(route('admin.dashboard'));
        $enabledResp->assertOk();
        $enabledResp->assertSee('demo-role-switcher-select');
        $enabledResp->assertSee('Mode Demo — Role:');

        $this->actingAs($demoAdmin)
            ->post(route('demo.switch-role'), ['role' => UserRole::Gudang->value])
            ->assertRedirect(route('gudang.dashboard'));
    }

    public function test_02_demo_cannot_see_customer_contacts_in_orders_detail_invoice_search_or_export(): void
    {
        $demoAdmin = $this->createDemoAdmin();
        $customer = Customer::create([
            'name' => 'Koperasi Arunika Sejahtera',
            'phone' => '081987654321',
            'email' => 'rahasia@arunika.example',
            'address' => 'Jl. Rahasia Merdeka No. 99, Kediri',
            'is_active' => true,
        ]);

        $order = CateringOrder::create([
            'order_number' => 'ORD-PRIV-001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 250000,
            'created_by' => $demoAdmin->id,
        ]);

        // Index hides phone & export buttons
        $index = $this->actingAs($demoAdmin)->get(route('catering-orders.index'));
        $index->assertOk();
        $index->assertSee('Koperasi Arunika Sejahtera');
        $index->assertDontSee('081987654321');
        $index->assertDontSee('rahasia@arunika.example');
        $index->assertDontSee('/export/catering-orders/excel');
        $index->assertDontSee('/export/catering-orders/pdf');

        // Probing phone via search does not return order
        $probe = $this->actingAs($demoAdmin)->get(route('catering-orders.index', ['search' => '081987654321']));
        $probe->assertOk();
        $probe->assertDontSee('ORD-PRIV-001');

        // Detail & embedded print invoice hide all PII
        $show = $this->actingAs($demoAdmin)->get(route('catering-orders.show', $order));
        $show->assertOk();
        $show->assertDontSee('081987654321');
        $show->assertDontSee('rahasia@arunika.example');
        $show->assertDontSee('Jl. Rahasia Merdeka No. 99, Kediri');

        // Direct export returns 403
        $this->actingAs($demoAdmin)->get('/export/catering-orders/excel')->assertForbidden();
        $this->actingAs($demoAdmin)->get('/export/catering-orders/pdf')->assertForbidden();
        $this->actingAs($demoAdmin)->get('/export/catering-orders/csv')->assertForbidden();
    }

    public function test_03_demo_cannot_see_supplier_contacts_or_create_edit_delete_export_suppliers(): void
    {
        $demoAdmin = $this->createDemoAdmin();
        $supplier = Supplier::create([
            'name' => 'CV Sinar Pangan Fiktif',
            'phone' => '085111222333',
            'email' => 'vendor@sinarpangan.example',
            'address' => 'Jl. Gudang Rahasia No. 88, Kediri',
            'is_active' => true,
        ]);

        $index = $this->actingAs($demoAdmin)->get(route('suppliers.index'));
        $index->assertOk();
        $index->assertSee('CV Sinar Pangan Fiktif');
        $index->assertDontSee('085111222333');
        $index->assertDontSee('vendor@sinarpangan.example');
        $index->assertDontSee('Jl. Gudang Rahasia No. 88, Kediri');
        $index->assertDontSee(route('suppliers.create'));
        $index->assertDontSee('/export/suppliers/excel');

        // Search probing phone does not match
        $probe = $this->actingAs($demoAdmin)->get(route('suppliers.index', ['search' => '085111222333']));
        $probe->assertOk();
        $probe->assertDontSee('CV Sinar Pangan Fiktif');

        // Show & supplier report mask contact
        $show = $this->actingAs($demoAdmin)->get(route('suppliers.show', $supplier));
        $show->assertOk();
        $show->assertDontSee('085111222333');
        $show->assertDontSee('vendor@sinarpangan.example');
        $show->assertDontSee(route('suppliers.edit', $supplier));

        $report = $this->actingAs($demoAdmin)->get(route('owner.reports.suppliers'));
        $report->assertOk();
        $report->assertDontSee('085111222333');
        $report->assertDontSee('Jl. Gudang Rahasia No. 88, Kediri');

        // Direct backend routes blocked 403
        $this->actingAs($demoAdmin)->get(route('suppliers.create'))->assertForbidden();
        $this->actingAs($demoAdmin)->post(route('suppliers.store'), ['name' => 'Baru Demo'])->assertForbidden();
        $this->actingAs($demoAdmin)->get(route('suppliers.edit', $supplier))->assertForbidden();
        $this->actingAs($demoAdmin)->delete(route('suppliers.destroy', $supplier))->assertForbidden();
        $this->actingAs($demoAdmin)->get('/export/suppliers/excel')->assertForbidden();
        $this->actingAs($demoAdmin)->get('/export/suppliers/pdf')->assertForbidden();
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
            ->assertSee('081222333444');

        $this->actingAs($realAdmin)->get(route('catering-orders.show', $order))
            ->assertOk()
            ->assertSee('081222333444')
            ->assertSee('Jl. Brawijaya No. 10, Kediri');

        $this->actingAs($realAdmin)->get(route('suppliers.index'))
            ->assertOk()
            ->assertSee('085777888999');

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

        // New plan starts as Draft and can be deleted cleanly
        $this->actingAs($admin)->post(route('production-plans.store'), [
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
        $draftShow->assertSee('Hapus Rencana');
        $draftShow->assertSee('Edit Rencana');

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
            $show->assertDontSee('Hapus Rencana');
            $show->assertDontSee('Edit Rencana');
            $show->assertDontSee('Ajukan ke Gudang');

            $this->actingAs($admin)
                ->post(route('production-plans.material-requests.store', $lockedPlan))
                ->assertRedirect(route('production-plans.show', $lockedPlan))
                ->assertSessionHas('error');
        }
    }

    public function test_10_footer_build_has_space_for_real_admin_and_is_hidden_for_demo_admin(): void
    {
        Config::set('app.release_commit', 'fd244e9');

        $realAdmin = $this->createRealAdmin();
        $demoAdmin = $this->createDemoAdmin();

        $realResp = $this->actingAs($realAdmin)->get(route('admin.dashboard'));
        $realResp->assertOk();
        $realResp->assertSee('build <span class="font-mono">fd244e9</span>', false);

        $demoResp = $this->actingAs($demoAdmin)->get(route('admin.dashboard'));
        $demoResp->assertOk();
        $demoResp->assertDontSee('fd244e9');
    }
}
