<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use App\Services\IngredientImportService;
use App\Services\MaterialReceiptService;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class PriorityBugsFixTest extends TestCase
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

    public function test_05_test_labels_are_rejected_in_ingredient_form_and_csv_import(): void
    {
        $admin = $this->createRealAdmin();

        $this->actingAs($admin)
            ->post(route('ingredients.store'), [
                'name' => 'Garam Dapur',
                'category' => 'BUGTEST',
                'unit' => 'kg',
                'min_stock' => 2,
                'current_stock' => 5,
                'standard_price' => 8000,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('category');

        $this->actingAs($admin)
            ->post(route('ingredients.store'), [
                'name' => 'TEST Muse Beras',
                'category' => 'Bahan Pokok',
                'unit' => 'kg',
                'min_stock' => 2,
                'current_stock' => 5,
                'standard_price' => 12000,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('name');

        $header = ['name', 'category', 'unit', 'current_stock', 'minimum_stock', 'price_per_unit'];
        $rows = [
            ['Beras Premium', 'Bahan Pokok', 'kg', '10', '2', '14000'],
            ['Bahan Anomali', 'TEST AUDIT KATEGORI', 'kg', '5', '1', '5000'],
            ['TEST Muse Cabai', 'Bumbu', 'kg', '3', '1', '30000'],
        ];

        $summary = app(IngredientImportService::class)->importRows($rows, $header, $admin->id);

        $this->assertSame(1, $summary['created']);
        $this->assertSame(2, $summary['skipped']);
        $this->assertDatabaseHas('ingredients', ['name' => 'Beras Premium']);
        $this->assertDatabaseMissing('ingredients', ['name' => 'Bahan Anomali']);
        $this->assertDatabaseMissing('ingredients', ['name' => 'TEST Muse Cabai']);
    }

    public function test_06_sanitize_test_labels_command_dry_run_execute_and_idempotency(): void
    {
        $ingredient = Ingredient::create([
            'name' => 'TEST Muse Bawang',
            'category' => 'BUGTEST',
            'unit' => 'kg',
            'current_stock' => 12.5,
            'min_stock' => 2,
            'standard_price' => 35000,
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'Supplier TEST Muse',
            'contact_person' => 'QA',
            'phone' => '081200001111',
            'address' => 'Jl. TEST Muse No. 1',
            'is_active' => true,
        ]);

        $cleanSupplier = Supplier::create([
            'name' => 'UD Pangan Asli',
            'contact_person' => 'Siti',
            'phone' => '081299990000',
            'address' => 'Jl. Brawijaya No. 9, Kediri',
            'is_active' => true,
        ]);

        // Dry-run must NOT mutate data
        Artisan::call('foodflow:sanitize-test-labels');
        $ingredient->refresh();
        $supplier->refresh();
        $this->assertSame('TEST Muse Bawang', $ingredient->name);
        $this->assertSame('BUGTEST', $ingredient->category);
        $this->assertSame('Supplier TEST Muse', $supplier->name);

        // Execute mode updates only verified test-labeled rows & preserves numeric/stock fields
        Artisan::call('foodflow:sanitize-test-labels', ['--execute' => true]);
        $ingredient->refresh();
        $supplier->refresh();
        $cleanSupplier->refresh();

        $this->assertStringNotContainsStringIgnoringCase('TEST', $ingredient->name);
        $this->assertStringNotContainsStringIgnoringCase('Muse', $ingredient->name);
        $this->assertSame('Bumbu', $ingredient->category);
        $this->assertEquals(12.5, (float) $ingredient->current_stock);
        $this->assertStringNotContainsStringIgnoringCase('TEST', $supplier->name);
        $this->assertStringNotContainsStringIgnoringCase('Muse', (string) $supplier->address);
        $this->assertSame('UD Pangan Asli', $cleanSupplier->name);

        // Second execute must be idempotent (0 changes)
        Artisan::call('foodflow:sanitize-test-labels', ['--execute' => true]);
        $output = Artisan::output();
        $this->assertStringContainsString('Tidak ditemukan record berlabel pengujian', $output);
    }

    public function test_07_production_plan_snapshots_protect_old_plans_from_recipe_and_price_changes(): void
    {
        $admin = $this->createRealAdmin();

        $ingredient = Ingredient::create([
            'name' => 'Daging Ayam Fillet',
            'category' => 'Protein',
            'unit' => 'kg',
            'current_stock' => 100,
            'min_stock' => 10,
            'standard_price' => 40000,
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Ayam Bakar Madu',
            'selling_price' => 28000,
            'is_active' => true,
        ]);

        $product->recipeItems()->create([
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.20,
            'unit' => 'kg',
        ]);

        $customer = Customer::factory()->create(['is_active' => true]);
        $order1 = CateringOrder::create([
            'order_number' => 'ORD-SNAP-001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 1400000,
            'created_by' => $admin->id,
        ]);
        $order1->details()->create([
            'product_id' => $product->id,
            'quantity' => 50,
            'unit_price' => 28000,
            'subtotal' => 1400000,
        ]);

        // Create Plan 1 (50 porsi -> 10 kg, Rp28.000)
        $this->actingAs($admin)->post(route('production-plans.store'), [
            'catering_order_id' => $order1->id,
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'planned_quantity' => 50],
            ],
        ])->assertRedirect();

        $plan1 = ProductionPlan::firstOrFail();

        // Change recipe 0.20 -> 0.25, selling_price 28000 -> 35000, product name
        $product->recipeItems()->first()->update(['quantity_per_unit' => 0.25]);
        $product->update(['selling_price' => 35000, 'name' => 'Ayam Bakar Madu Spesial']);

        // Old plan MUST keep 10 kg and Rp28.000 and original name
        $calc1 = app(ProductionIngredientCalculator::class)->calculateForPlan($plan1->fresh('details.product.recipeItems.ingredient'));
        $this->assertEquals(10.0, (float) $calc1['items'][0]['required_quantity']);
        $this->assertSame('Ayam Bakar Madu', $plan1->details()->first()->resolvedProductName());
        $this->assertEquals(28000.0, $plan1->details()->first()->resolvedSellingPrice());

        $order2 = CateringOrder::create([
            'order_number' => 'ORD-SNAP-002',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(2)->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 1750000,
            'created_by' => $admin->id,
        ]);
        $order2->details()->create([
            'product_id' => $product->id,
            'quantity' => 50,
            'unit_price' => 35000,
            'subtotal' => 1750000,
        ]);

        // New Plan 2 MUST use latest values (50 porsi -> 12.5 kg, Rp35.000)
        $this->actingAs($admin)->post(route('production-plans.store'), [
            'catering_order_id' => $order2->id,
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDays(2)->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'planned_quantity' => 50],
            ],
        ])->assertRedirect();

        $plan2 = ProductionPlan::orderByDesc('id')->firstOrFail();
        $calc2 = app(ProductionIngredientCalculator::class)->calculateForPlan($plan2->fresh('details.product.recipeItems.ingredient'));
        $this->assertEquals(12.5, (float) $calc2['items'][0]['required_quantity']);
        $this->assertEquals(35000.0, $plan2->details()->first()->resolvedSellingPrice());
    }

    public function test_08_locked_production_plan_cannot_be_edited_reverted_to_draft_or_deleted(): void
    {
        $admin = $this->createRealAdmin();
        $product = Product::create(['name' => 'Nasi Box Standar', 'selling_price' => 25000, 'is_active' => true]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-LOCK-0001',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $admin->id,
        ]);

        $detail = $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 20,
            'product_name_snapshot' => 'Nasi Box Standar',
            'selling_price_snapshot' => 25000,
            'recipe_snapshot' => [],
        ]);

        Production::create([
            'production_plan_detail_id' => $detail->id,
            'production_date' => now()->toDateString(),
            'actual_quantity' => 5,
            'created_by' => $admin->id,
        ]);

        // Plan has realization (actual_quantity > 0): cannot edit, revert to Draft, or delete
        $this->actingAs($admin)->get(route('production-plans.edit', $plan))->assertRedirect(route('production-plans.show', $plan));

        $this->actingAs($admin)->put(route('production-plans.update', $plan), [
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Draft->value,
            'items' => [
                ['product_id' => $product->id, 'planned_quantity' => 10],
            ],
        ])->assertRedirect(route('production-plans.show', $plan));

        $this->assertSame(ProductionPlanStatus::Scheduled, $plan->fresh()->status);

        $this->actingAs($admin)->delete(route('production-plans.destroy', $plan))
            ->assertRedirect();
        $this->assertDatabaseHas('production_plans', ['id' => $plan->id]);

        // Scheduled plan without realization also cannot be deleted (only Draft allowed)
        $scheduledPlan = ProductionPlan::create([
            'plan_number' => 'PLN-LOCK-0002',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $admin->id,
        ]);
        $this->actingAs($admin)->delete(route('production-plans.destroy', $scheduledPlan))
            ->assertRedirect();
        $this->assertDatabaseHas('production_plans', ['id' => $scheduledPlan->id]);
    }

    public function test_09_ingredient_csv_import_saves_price_creates_opening_stock_mutation_and_is_idempotent(): void
    {
        $admin = $this->createRealAdmin();

        $csv = implode("\n", [
            'name,category,unit,current_stock,minimum_stock,price_per_unit',
            'Minyak Goreng Sawit,Bahan Pokok,liter,25,5,18500',
        ]);

        $file1 = UploadedFile::fake()->createWithContent('bahan.csv', $csv);
        $this->actingAs($admin)
            ->from(route('ingredients.index'))
            ->post(route('ingredients.import'), ['csv' => $file1])
            ->assertRedirect(route('ingredients.index'));

        $ingredient = Ingredient::where('name', 'Minyak Goreng Sawit')->firstOrFail();
        $this->assertEquals(18500.0, (float) $ingredient->standard_price);
        $this->assertEquals(25.0, (float) $ingredient->current_stock);

        $this->assertSame(
            1,
            IngredientStockTransaction::where('ingredient_id', $ingredient->id)
                ->where('reference_type', 'initial_stock')
                ->count()
        );

        // Simulate stock movement before re-import
        $ingredient->update(['current_stock' => 20]);

        // Re-import same CSV: idempotent, no duplicate ingredient, no stock reset, no second Saldo Awal
        $file2 = UploadedFile::fake()->createWithContent('bahan.csv', $csv);
        $this->actingAs($admin)
            ->from(route('ingredients.index'))
            ->post(route('ingredients.import'), ['csv' => $file2])
            ->assertRedirect(route('ingredients.index'));

        $this->assertSame(1, Ingredient::where('name', 'Minyak Goreng Sawit')->count());
        $this->assertEquals(20.0, (float) $ingredient->fresh()->current_stock);
        $this->assertSame(
            1,
            IngredientStockTransaction::where('ingredient_id', $ingredient->id)
                ->where('reference_type', 'initial_stock')
                ->count()
        );
    }

    public function test_10_supplier_report_excludes_cancelled_purchase_orders(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);
        $supplier = Supplier::create([
            'name' => 'CV Berkah Pangan',
            'contact_person' => 'Andi',
            'phone' => '081234560000',
            'address' => 'Kediri',
            'is_active' => true,
        ]);
        $ingredient = Ingredient::create([
            'name' => 'Beras Putih',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 10,
            'min_stock' => 2,
            'standard_price' => 14000,
            'is_active' => true,
        ]);

        // Received PO = Rp210.000
        $poReceived = PurchaseOrder::create([
            'order_number' => 'PO-SUP-001',
            'vendor_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDay()->toDateString(),
            'status' => PurchaseOrderStatus::Received,
            'created_by' => $owner->id,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $poReceived->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 15,
            'unit' => 'kg',
            'price' => 14000,
            'subtotal' => 210000,
        ]);

        // Cancelled PO = Rp28.000 (MUST be excluded)
        $poCancelled = PurchaseOrder::create([
            'order_number' => 'PO-SUP-002',
            'vendor_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDay()->toDateString(),
            'status' => PurchaseOrderStatus::Cancelled,
            'created_by' => $owner->id,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $poCancelled->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 2,
            'unit' => 'kg',
            'price' => 14000,
            'subtotal' => 28000,
        ]);

        $resp = $this->actingAs($owner)->get(route('owner.reports.suppliers', [
            'from_date' => now()->subDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
        ]));

        $resp->assertOk();
        $resp->assertSee('210.000');
        $resp->assertDontSee('238.000');
    }

    public function test_11_partial_po_receipt_12kg_good_and_3kg_damaged_then_followup_3kg_closes_po(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
        $supplier = Supplier::create(['name' => 'UD Tani Makmur', 'is_active' => true]);
        $ingredient = Ingredient::create([
            'name' => 'Wortel Segar',
            'category' => 'Sayuran',
            'unit' => 'kg',
            'current_stock' => 0,
            'min_stock' => 5,
            'standard_price' => 10000,
            'is_active' => true,
        ]);

        $po = PurchaseOrder::create([
            'order_number' => 'PO-PARTIAL-001',
            'vendor_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDay()->toDateString(),
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $gudang->id,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 15,
            'unit' => 'kg',
            'price' => 10000,
            'subtotal' => 150000,
        ]);

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $service = app(MaterialReceiptService::class);

        // Receipt 1: 12 kg Baik + 3 kg Rusak (Admin draft -> Gudang konfirmasi)
        $draft1 = $service->createDraft([
            'purchase_order_id' => $po->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                [
                    'ingredient_id' => $ingredient->id,
                    'quantity' => 12,
                    'unit' => 'kg',
                    'condition' => MaterialCondition::Baik->value,
                ],
                [
                    'ingredient_id' => $ingredient->id,
                    'quantity' => 3,
                    'unit' => 'kg',
                    'condition' => MaterialCondition::Rusak->value,
                ],
            ],
        ], $admin);
        $service->confirmReceipt($draft1, $gudang);

        $this->assertEquals(12.0, (float) $ingredient->fresh()->current_stock);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $po->fresh()->status);

        $progress = $po->fresh()->receiptProgress();
        $this->assertEquals(3.0, (float) $progress['items'][$ingredient->id]['remaining']);

        // Follow-up Receipt 2: 3 kg Baik -> closes PO to Received
        $draft2 = $service->createDraft([
            'purchase_order_id' => $po->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                [
                    'ingredient_id' => $ingredient->id,
                    'quantity' => 3,
                    'unit' => 'kg',
                    'condition' => MaterialCondition::Baik->value,
                ],
            ],
        ], $admin);
        $service->confirmReceipt($draft2, $gudang);

        $this->assertEquals(15.0, (float) $ingredient->fresh()->current_stock);
        $this->assertSame(PurchaseOrderStatus::Received, $po->fresh()->status);
    }

    public function test_12_and_13_public_links_sitemap_200_whatsapp_no_landline_and_consistent_roles(): void
    {
        Config::set('mitra.whatsapp', '');

        $home = $this->get('/');
        $home->assertOk();
        $home->assertDontSee('wa.me/62341');
        $home->assertDontSee('Kasir, gudang, chef');

        $welcomeSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Public/Welcome.tsx')));
        $this->assertStringNotContainsString('Kasir, gudang, chef', (string) $welcomeSource);
        $this->assertStringContainsString('Admin, Gudang, Produksi, dan Owner', (string) $welcomeSource);

        $this->get('/tentang-foodflow')->assertOk();
        $this->get('/fitur-foodflow')->assertOk();
        $this->get('/fitur-erp-katering')->assertStatus(301)->assertRedirect('/fitur-foodflow');

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        preg_match_all('/<loc>(.*?)<\/loc>/', $sitemap->getContent(), $matches);
        $this->assertCount(3, $matches[1]);

        foreach ($matches[1] as $url) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $this->get($path)->assertOk();
        }
    }
}
