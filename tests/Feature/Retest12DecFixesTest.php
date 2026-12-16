<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Ingredient;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Retest12DecFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_excel_export_respects_search_and_status_filters_without_error(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Product::factory()->create(['name' => 'Ayam Bakar Madu', 'is_active' => true]);
        Product::factory()->create(['name' => 'Ayam Bakar Nonaktif', 'is_active' => false]);
        Product::factory()->create(['name' => 'Soto Lamongan', 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('export.data', [
            'module' => 'products',
            'format' => 'excel',
            'search' => 'Ayam Bakar',
            'status' => 'active',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('Ayam Bakar Madu', $content);
        $this->assertStringNotContainsString('Ayam Bakar Nonaktif', $content);
        $this->assertStringNotContainsString('Soto Lamongan', $content);
    }

    public function test_plan_without_recipe_is_marked_not_ready_and_blocks_material_request(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $product = Product::factory()->create(['name' => 'Menu Tanpa Resep']);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261212-0901',
            'plan_date' => '2026-12-12',
            'production_date' => '2026-12-12',
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $produksi->id,
        ]);

        ProductionPlanDetail::create([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        $calc = app(ProductionIngredientCalculator::class)->calculateForPlan($plan);
        $this->assertSame('missing_recipe', $calc['summary']['production_readiness']['status']);

        $this->actingAs($produksi)
            ->get(route('production-plans.show', $plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Show')
                ->where('auth.permissions', fn (Collection $permissions): bool => ($permissions['production-plans.manage'] ?? false) === true)
                ->where('plan.can_submit_mr', true)
                ->where('plan.missing_recipes.0.product_id', $product->id)
                ->where('calculation.summary.production_readiness.status', 'missing_recipe')
            );

        $show = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Show.tsx')));
        $this->assertStringContainsString('READY_MAP[summary.production_readiness.status]', $show);
        $this->assertStringContainsString("missing_recipe: ['warn', 'Resep Belum Lengkap']", $show);
        $this->assertStringContainsString('Lengkapi resep seluruh menu terlebih dahulu.', $show);

        $this->actingAs($produksi)
            ->post(route('production-plans.material-requests.store', $plan))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseCount('material_requests', 0);
    }

    public function test_completed_or_issued_plan_does_not_double_deduct_stock_projection_and_uses_consistent_category(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);

        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Uji Proyeksi',
            'category' => '',
            'unit' => 'kg',
            'current_stock' => 4.0,
            'minimum_stock' => 2.0,
        ]);

        $product = Product::factory()->create(['name' => 'Nasi Box Proyeksi']);
        $product->ingredients()->attach($ingredient->id, [
            'quantity_per_unit' => 0.1,
            'unit' => 'kg',
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261212-0902',
            'plan_date' => '2026-12-12',
            'production_date' => '2026-12-12',
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $produksi->id,
        ]);

        ProductionPlanDetail::create([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $produksi->id,
            'approved_by' => $gudang->id,
            'request_date' => '2026-12-12',
            'status' => 'approved',
        ]);

        $calc = app(ProductionIngredientCalculator::class)->calculateForPlan($plan);
        $item = $calc['items'][0];

        $this->assertTrue($calc['summary']['materials_already_issued']);
        $this->assertSame(4.0, $item['projected_ending_stock']);
        $this->assertSame('issued', $item['availability_status']);
        $this->assertSame('Umum', $item['ingredient_category']);
        $this->assertSame('Umum', $ingredient->category_label);
    }

    public function test_owner_dashboard_monitoring_and_production_report_share_single_month_definition_and_cooking_date(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0, 0, 'Asia/Jakarta'));

        try {
            $owner = User::factory()->create(['role' => UserRole::Owner]);
            $produksi = User::factory()->create(['role' => UserRole::Produksi]);
            $product = Product::factory()->create(['name' => 'Paket Periode Konsisten']);

            // Rencana dibuat 10 Des, dijadwalkan masak 14 Des (masih bulan Desember), direalisasikan 11 Des
            $plan = ProductionPlan::create([
                'plan_number' => 'PLN-20261214-0001',
                'plan_date' => '2026-12-10',
                'production_date' => '2026-12-14',
                'status' => ProductionPlanStatus::Completed,
                'created_by' => $produksi->id,
            ]);

            $detail = ProductionPlanDetail::create([
                'production_plan_id' => $plan->id,
                'product_id' => $product->id,
                'planned_quantity' => 10,
            ]);

            Production::create([
                'production_number' => 'PRD-20261211-0001',
                'production_plan_detail_id' => $detail->id,
                'created_by' => $produksi->id,
                'production_date' => '2026-12-11',
                'actual_quantity' => 10,
                'status' => 'completed',
            ]);

            // Rencana dijadwalkan 15 Des (belum dimasak)
            $scheduledPlan = ProductionPlan::create([
                'plan_number' => 'PLN-20261215-0001',
                'plan_date' => '2026-12-12',
                'production_date' => '2026-12-15',
                'status' => ProductionPlanStatus::Scheduled,
                'created_by' => $produksi->id,
            ]);
            ProductionPlanDetail::create([
                'production_plan_id' => $scheduledPlan->id,
                'product_id' => $product->id,
                'planned_quantity' => 20,
            ]);

            // Total Bulan Ini di ketiga halaman harus sama: target 30, realisasi 10
            $dashboard = $this->actingAs($owner)->get(route('owner.dashboard', ['periode' => 'month']));
            $dashboard->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('Dashboards/Owner')
                    ->where('metrics.0.caption', 'Pencapaian 33% dari target 30 porsi')
                );

            $monitoring = $this->actingAs($owner)->get(route('owner.production-monitoring.index', ['period' => 'this_month']));
            $monitoring->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('Owner/ProductionMonitoring')
                    ->where('totalPlannedPortions', 30)
                    ->where('scheduledActualPortions', 10)
                    ->where('scheduledBatchCount', 1)
                    ->where('inProgressBatchCount', 0)
                );

            $report = $this->actingAs($owner)->get(route('owner.reports.production', [
                'from_date' => '2026-12-01',
                'to_date' => '2026-12-31',
            ]));
            $report->assertOk()
                ->assertViewHas('totalPlanned', 30)
                ->assertViewHas('totalActual', 10)
                ->assertSee('14/12/2026')
                ->assertDontSee('10/12/2026');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_dashboard_active_users_excludes_inactive_accounts(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);
        User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => UserStatus::TidakAktif,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Admin')
                ->where('divisions', function ($divisions): bool {
                    $adminDiv = collect($divisions)->firstWhere('title', 'Admin');

                    return ($adminDiv['bar']['text'] ?? null) === '1 / 2';
                })
            );
    }

    public function test_purchase_order_preserves_created_at_time_component(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 25, 0, 'Asia/Jakarta'));

        try {
            $admin = User::factory()->create(['role' => UserRole::Admin]);
            $supplier = Supplier::factory()->create();

            $po = PurchaseOrder::create([
                'vendor_id' => $supplier->id,
                'created_by' => $admin->id,
                'order_number' => 'PO-TIME-0001',
                'order_date' => '2026-12-12',
                'status' => PurchaseOrderStatus::Ordered,
            ]);

            $this->assertSame('10:25', $po->fresh()->created_at->format('H:i'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_ui_copy_opname_format_nutrition_grid_auth_indonesian_and_hero_webp(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->get(route('pages.features-foodflow'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Public/Features'))
            ->assertDontSee('laporan keuangan');

        $featuresSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Public/Features.tsx')));
        $this->assertStringNotContainsString('laporan keuangan', (string) $featuresSource);
        $this->assertStringContainsString('laporan produksi, persediaan, supplier, dan gizi', (string) $featuresSource);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Public/Welcome')
                ->where('hero.mobile', fn ($src): bool => is_string($src) && str_contains($src, 'images/hero/katering-mobile.webp'))
                ->where('hero.image', fn ($src): bool => is_string($src) && str_contains($src, 'images/hero/katering.webp'))
            )
            ->assertSee('images/hero/katering-mobile.webp', false)
            ->assertSee('images/hero/katering.webp', false);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Auth/ForgotPassword'));
        $forgotSource = (string) file_get_contents(resource_path('js/Pages/Auth/ForgotPassword.tsx'));
        $this->assertStringContainsString('noValidate', $forgotSource);
        $this->assertStringContainsString('Alamat email wajib diisi.', $forgotSource);

        $this->get(route('account-request.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Auth/AccountRequest'));
        $accountRequestSource = (string) file_get_contents(resource_path('js/Pages/Auth/AccountRequest.tsx'));
        $this->assertStringContainsString('noValidate', $accountRequestSource);
        $this->assertStringContainsString('Nama lengkap wajib diisi.', $accountRequestSource);

        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        $this->actingAs($gudang)
            ->get(route('stock-adjustments.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('StockCards/Adjustment'));

        $adjSource = (string) file_get_contents(resource_path('js/Pages/StockCards/Adjustment.tsx'));
        $this->assertStringContainsString("Intl.NumberFormat('id-ID'", $adjSource);
        $this->assertStringContainsString('minimumFractionDigits: 2', $adjSource);

        $this->actingAs($produksi)
            ->get(route('products.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Products/Create'));

        $this->assertStringContainsString(
            'lg:grid-cols-3',
            (string) file_get_contents(resource_path('js/Pages/Products/Create.tsx'))
        );
    }

    public function test_material_request_search_handles_mr_code_format_and_searches_all_statuses_without_500(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261212-0914',
            'plan_date' => '2026-12-12',
            'production_date' => '2026-12-12',
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $produksi->id,
        ]);

        $mr = MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $produksi->id,
            'approved_by' => $gudang->id,
            'request_date' => '2026-12-12',
            'status' => 'approved',
        ]);

        $formattedCode = 'MR-'.str_pad((string) $mr->id, 4, '0', STR_PAD_LEFT);

        foreach ([$formattedCode, '#'.$formattedCode] as $search) {
            $this->actingAs($gudang)
                ->get(route('material-requests.index', ['search' => $search]))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('MaterialRequests/Index')
                    ->where('filters.search', $search)
                    ->where('filters.status', 'all')
                    ->where('materialRequests.data.0.code', '#'.$formattedCode)
                    ->where('materialRequests.data.0.plan_number', 'PLN-20261212-0914')
                );
        }
    }

    public function test_production_realization_search_finds_completed_plans_without_switching_tab(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        ProductionPlan::create([
            'plan_number' => 'PLN-20261212-DONE',
            'plan_date' => '2026-12-12',
            'production_date' => '2026-12-12',
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $produksi->id,
        ]);

        $this->actingAs($produksi)
            ->get(route('productions.index', ['search' => 'PLN-20261212-DONE']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Productions/Index')
                ->where('filters.status', 'all')
                ->where('plans.data.0.plan_number', 'PLN-20261212-DONE')
                ->where('plans.data.0.status', 'completed')
            );
    }

    public function test_legacy_products_export_url_redirects_and_opname_preselects_requested_ingredient(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->get('/products/export?format=excel&search=Ayam')
            ->assertRedirect(route('export.data', [
                'module' => 'products',
                'format' => 'excel',
                'search' => 'Ayam',
            ]));

        $firstIng = Ingredient::factory()->create(['name' => 'A Bawang Merah', 'category' => 'Bumbu', 'is_active' => true]);
        $targetIng = Ingredient::factory()->create(['name' => 'Z Beras Uji', 'category' => null, 'is_active' => true]);

        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->actingAs($gudang)
            ->get(route('stock-adjustments.create', ['ingredient_id' => $targetIng->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('StockCards/Adjustment')
                ->where('selectedIngredientId', $targetIng->id)
            );

        // Dropdown filter bahan memuat 'Umum' dan menyaring bahan dengan category null/kosong
        $this->actingAs($admin)
            ->get(route('ingredients.index', ['category' => 'Umum']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Index')
                ->where('ingredients.data', function ($items) use ($firstIng): bool {
                    $names = collect($items)->pluck('name');

                    return $names->contains('Z Beras Uji') && ! $names->contains($firstIng->name);
                })
                ->where('categories', fn ($cats): bool => collect($cats)->contains('Umum'))
            );
    }

    public function test_sitemap_urls_all_return_200_and_team_images_use_webp_with_spaced_footer_build(): void
    {
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $sitemap->assertDontSee('/menu-unggulan', false);

        preg_match_all('/<loc>([^<]+)<\/loc>/', (string) $sitemap->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? []);

        foreach ($matches[1] as $loc) {
            $path = (string) parse_url($loc, PHP_URL_PATH);
            $this->get($path === '' ? '/' : $path)->assertOk();
        }

        foreach (['chef', 'gudang', 'kasir', 'owner', 'tim'] as $slug) {
            $this->assertFileExists(public_path("images/tim/{$slug}.webp"));
            $this->assertFileDoesNotExist(public_path("images/tim/{$slug}.jpg"));
        }

        config(['app.release_commit' => '0e9423a']);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('0e9423a');
    }
}
