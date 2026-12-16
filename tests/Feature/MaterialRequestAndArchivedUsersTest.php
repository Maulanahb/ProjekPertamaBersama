<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Ingredient;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialRequestAndArchivedUsersTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(UserRole $role, UserStatus $status = UserStatus::Aktif, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'status' => $status,
        ], $overrides));
    }

    public function test_01_standalone_material_request_without_production_plan_succeeds_and_invalid_plan_rejected(): void
    {
        $produksi = $this->createUser(UserRole::Produksi);
        $gudang = $this->createUser(UserRole::Gudang);
        $ingredient = Ingredient::create([
            'name' => 'Beras Uji Fiktif',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 25,
            'minimum_stock' => 5,
            'standard_price' => 14000,
            'is_active' => true,
        ]);

        // Form create menawarkan opsi "Tanpa Rencana Produksi (Permintaan Mandiri)"
        $createPage = $this->actingAs($produksi)->get(route('material-requests.create'));
        $createPage->assertOk();
        $createPage->assertInertia(fn (Assert $page): Assert => $page
            ->component('MaterialRequests/Create')
            ->has('productionPlans', 0)
        );
        $create = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/MaterialRequests/Create.tsx')));
        $this->assertStringContainsString('Tanpa Rencana Produksi (Permintaan Mandiri)', $create);

        // Submit tanpa production_plan_id -> berhasil (permintaan mandiri, bukan 500)
        $response = $this->actingAs($produksi)
            ->from(route('material-requests.create'))
            ->post(route('material-requests.store'), [
                'production_plan_id' => '',
                'request_date' => now()->toDateString(),
                'notes' => 'Tambahan beras mendadak',
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'requested_quantity' => 5,
                        'unit' => 'kg',
                    ],
                ],
            ]);

        $mr = MaterialRequest::firstOrFail();
        $response->assertRedirect(route('material-requests.show', $mr));
        $this->assertNull($mr->production_plan_id);
        $this->assertSame('pending', $mr->status);

        // Gudang dapat memverifikasi permintaan mandiri dan stok berkurang 5 kg
        $detail = $mr->details()->firstOrFail();
        $this->actingAs($gudang)->post(route('material-requests.verify', $mr), [
            'items' => [
                ['detail_id' => $detail->id, 'issued_quantity' => 5],
            ],
        ])->assertRedirect(route('material-requests.show', $mr));
        $this->assertEquals(20.0, (float) $ingredient->fresh()->current_stock);

        // Submit dengan production_plan_id tidak valid -> ditolak validasi, bukan 500
        $invalidResp = $this->actingAs($produksi)
            ->from(route('material-requests.create'))
            ->post(route('material-requests.store'), [
                'production_plan_id' => 999999,
                'request_date' => now()->toDateString(),
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'requested_quantity' => 1,
                        'unit' => 'kg',
                    ],
                ],
            ]);
        $invalidResp->assertRedirect(route('material-requests.create'));
        $invalidResp->assertSessionHasErrors('production_plan_id');
        $this->assertDatabaseCount('material_requests', 1);
    }

    public function test_02_material_request_with_production_plan_succeeds_and_gudang_can_verify_without_double_deduction(): void
    {
        $produksi = $this->createUser(UserRole::Produksi);
        $gudang = $this->createUser(UserRole::Gudang);
        $owner = $this->createUser(UserRole::Owner);

        $ingredient = Ingredient::create([
            'name' => 'Ayam Fillet Uji Fiktif',
            'category' => 'Protein',
            'unit' => 'kg',
            'current_stock' => 20,
            'minimum_stock' => 5,
            'standard_price' => 45000,
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Menu Uji Fiktif',
            'selling_price' => 30000,
            'is_active' => true,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-MR-001',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $produksi->id,
        ]);
        $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        // Unauthorized role (Owner & Gudang) cannot submit MR -> 403
        foreach ([$gudang, $owner] as $unauthorized) {
            $this->actingAs($unauthorized)->post(route('material-requests.store'), [
                'production_plan_id' => $plan->id,
                'request_date' => now()->toDateString(),
                'items' => [
                    ['ingredient_id' => $ingredient->id, 'requested_quantity' => 4, 'unit' => 'kg'],
                ],
            ])->assertForbidden();
        }

        // Produksi submits with valid plan -> succeeds & stock is NOT deducted yet
        $resp = $this->actingAs($produksi)->post(route('material-requests.store'), [
            'production_plan_id' => $plan->id,
            'request_date' => now()->toDateString(),
            'items' => [
                ['ingredient_id' => $ingredient->id, 'requested_quantity' => 4, 'unit' => 'kg'],
            ],
        ]);

        $mr = MaterialRequest::firstOrFail();
        $resp->assertRedirect(route('material-requests.show', $mr));
        $this->assertSame(ProductionPlanStatus::Draft, $plan->fresh()->status);
        $this->assertEquals(20.0, (float) $ingredient->fresh()->current_stock);

        // Gudang verifies -> stock deducted exactly once (-4 kg -> 16 kg)
        $detail = $mr->details()->firstOrFail();
        $this->actingAs($gudang)->post(route('material-requests.verify', $mr), [
            'items' => [
                ['detail_id' => $detail->id, 'issued_quantity' => 4],
            ],
        ])->assertRedirect(route('material-requests.show', $mr));

        $this->assertEquals(16.0, (float) $ingredient->fresh()->current_stock);
    }

    public function test_03_legacy_material_request_with_null_plan_remains_viewable_and_verifiable(): void
    {
        $gudang = $this->createUser(UserRole::Gudang);
        $produksi = $this->createUser(UserRole::Produksi);
        $ingredient = Ingredient::create([
            'name' => 'Garam Uji Fiktif',
            'category' => 'Bumbu',
            'unit' => 'kg',
            'current_stock' => 10,
            'minimum_stock' => 2,
            'standard_price' => 8000,
            'is_active' => true,
        ]);

        $legacyMr = MaterialRequest::create([
            'production_plan_id' => null,
            'requested_by' => $produksi->id,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
            'notes' => 'Data lama sebelum wajib rencana',
        ]);
        $legacyDetail = $legacyMr->details()->create([
            'ingredient_id' => $ingredient->id,
            'requested_quantity' => 2,
            'approved_quantity' => 0,
            'issued_quantity' => 0,
            'unit' => 'kg',
        ]);

        $this->actingAs($gudang)->get(route('material-requests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialRequests/Index')
                ->where('materialRequests.data.0.id', $legacyMr->id)
                ->where('materialRequests.data.0.plan_id', null)
            );

        $this->actingAs($gudang)->get(route('material-requests.show', $legacyMr))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialRequests/Show')
                ->where('materialRequest.id', $legacyMr->id)
                ->where('materialRequest.plan_id', null)
            );

        foreach (['Index', 'Show'] as $component) {
            $source = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path("js/Pages/MaterialRequests/{$component}.tsx")));
            $this->assertStringContainsString('Permintaan Mandiri (Tanpa Rencana)', $source);
        }

        $this->actingAs($gudang)->post(route('material-requests.verify', $legacyMr), [
            'items' => [
                ['detail_id' => $legacyDetail->id, 'issued_quantity' => 2],
            ],
        ])->assertRedirect(route('material-requests.show', $legacyMr));

        $this->assertEquals(8.0, (float) $ingredient->fresh()->current_stock);
    }

    public function test_04_kelola_staf_tabs_counts_search_scoping_and_archived_badges(): void
    {
        $admin = $this->createUser(UserRole::Admin, UserStatus::Aktif, ['name' => 'Admin Utama']);
        $activeStaff = $this->createUser(UserRole::Gudang, UserStatus::Aktif, ['name' => 'Staf Aktif Satu']);
        $inactiveStaff = $this->createUser(UserRole::Produksi, UserStatus::TidakAktif, ['name' => 'Staf Nonaktif Satu']);
        $archivedInvalid = $this->createUser(UserRole::Admin, UserStatus::TidakAktif, [
            'name' => 'Akun Terarsip #5',
            'email' => 'removed-demo-5@archived.invalid',
        ]);
        $softDeleted = $this->createUser(UserRole::Gudang, UserStatus::TidakAktif, [
            'name' => 'Staf SoftDelete',
            'email' => 'softdeleted@fiktif.id',
        ]);
        $softDeleted->delete();

        // Default tab is Aktif: shows active users ONLY, excludes inactive & archived
        $defaultResp = $this->actingAs($admin)->get(route('admin.users.index'));
        $defaultResp->assertOk();
        $defaultResp->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Index')
            ->where('activeTab', 'aktif')
            ->where('tabCounts', ['aktif' => 2, 'tidak_aktif' => 1, 'archived' => 2, 'all' => 5])
            ->has('users.data', 2)
            ->where('users.data', fn (Collection $users): bool => $users->pluck('id')->sort()->values()->all() === [$admin->id, $activeStaff->id])
        );

        // Search on Aktif/Nonaktif does NOT return archived users
        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'aktif', 'search' => 'Terarsip']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->has('users.data', 0));
        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'tidak_aktif', 'search' => 'Terarsip']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->has('users.data', 0));

        // Tab Terarsip shows BOTH archived accounts with badges and ONLY Pulihkan action (no Edit/Reset/Aktifkan)
        $archivedResp = $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'archived']));
        $archivedResp->assertOk();
        $archivedResp->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Index')
            ->where('activeTab', 'archived')
            ->has('users.data', 2)
            ->where('users.data', fn (Collection $users): bool => $users->every('is_archived', true)
                && $users->firstWhere('name', 'Akun Terarsip #5')['has_invalid_email'] === true
                && $users->firstWhere('name', 'Staf SoftDelete')['has_invalid_email'] === false)
        );
    }

    public function test_05_backend_rejects_direct_edit_reset_or_activate_on_archived_users(): void
    {
        $admin = $this->createUser(UserRole::Admin, UserStatus::Aktif);
        $archivedInvalid = $this->createUser(UserRole::Gudang, UserStatus::TidakAktif, [
            'name' => 'Akun Terarsip #6',
            'email' => 'removed-demo-6@archived.invalid',
        ]);
        $softDeleted = $this->createUser(UserRole::Produksi, UserStatus::TidakAktif, [
            'name' => 'Staf Terhapus',
            'email' => 'terhapus@fiktif.id',
        ]);
        $softDeleted->delete();

        foreach ([$archivedInvalid, $softDeleted] as $target) {
            $this->actingAs($admin)->get(route('admin.users.edit', $target))->assertForbidden();
            $this->actingAs($admin)->put(route('admin.users.update', $target), [
                'name' => 'Diubah',
                'email' => 'baru@fiktif.id',
                'role' => UserRole::Gudang->value,
                'status' => UserStatus::Aktif->value,
            ])->assertForbidden();
            $this->actingAs($admin)->patch(route('admin.users.toggle-status', $target))->assertForbidden();
            $this->actingAs($admin)->put(route('admin.users.reset-password', $target), [
                'mode' => 'auto',
            ])->assertForbidden();
        }
    }

    public function test_06_restore_archived_users_becomes_nonaktif_requires_valid_unique_email_for_invalid_and_activates_separately(): void
    {
        $admin = $this->createUser(UserRole::Admin, UserStatus::Aktif);
        $existingSoftDeleted = $this->createUser(UserRole::Gudang, UserStatus::TidakAktif, [
            'email' => 'sudah.dipakai@fiktif.id',
        ]);
        $existingSoftDeleted->delete();

        // 1. Soft-deleted user with valid email restores directly to TidakAktif (not Aktif)
        $softDeleted = $this->createUser(UserRole::Produksi, UserStatus::Aktif, [
            'name' => 'Staf Pulih',
            'email' => 'staf.pulih@fiktif.id',
        ]);
        $softDeleted->delete();

        $this->actingAs($admin)
            ->patch(route('admin.users.restore', $softDeleted))
            ->assertRedirect(route('admin.users.index', ['status' => UserStatus::TidakAktif->value]));

        $softDeleted->refresh();
        $this->assertFalse($softDeleted->trashed());
        $this->assertSame(UserStatus::TidakAktif, $softDeleted->status);

        // 2. Archived .invalid user requires new valid unique email (checking soft-deleted rows too)
        $archivedInvalid = $this->createUser(UserRole::Gudang, UserStatus::TidakAktif, [
            'name' => 'Akun Terarsip #6',
            'email' => 'removed-demo-6@archived.invalid',
        ]);

        // Missing email rejected
        $this->actingAs($admin)
            ->patch(route('admin.users.restore', $archivedInvalid), [])
            ->assertSessionHasErrors('email');

        // .invalid email rejected
        $this->actingAs($admin)
            ->patch(route('admin.users.restore', $archivedInvalid), ['email' => 'masih@test.invalid'])
            ->assertSessionHasErrors('email');

        // Email colliding with soft-deleted row rejected
        $this->actingAs($admin)
            ->patch(route('admin.users.restore', $archivedInvalid), ['email' => 'sudah.dipakai@fiktif.id'])
            ->assertSessionHasErrors('email');

        // Valid unique email restores as TidakAktif
        $this->actingAs($admin)
            ->patch(route('admin.users.restore', $archivedInvalid), ['email' => 'staf.baru@fiktif.id'])
            ->assertRedirect(route('admin.users.index', ['status' => UserStatus::TidakAktif->value]));

        $archivedInvalid->refresh();
        $this->assertSame('staf.baru@fiktif.id', $archivedInvalid->email);
        $this->assertSame(UserStatus::TidakAktif, $archivedInvalid->status);

        // Admin activates separately via toggleStatus
        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $archivedInvalid))
            ->assertRedirect();

        $this->assertSame(UserStatus::Aktif, $archivedInvalid->fresh()->status);
    }

    public function test_07_google_sso_status_is_consistent_between_user_index_and_edit(): void
    {
        $admin = $this->createUser(UserRole::Admin, UserStatus::Aktif);
        $connected = $this->createUser(UserRole::Gudang, UserStatus::Aktif, [
            'name' => 'Staf Google Terhubung',
            'google_id' => 'google-uid-123',
        ]);
        $ready = $this->createUser(UserRole::Produksi, UserStatus::Aktif, [
            'name' => 'Staf Siap Google',
            'google_id' => null,
        ]);
        $inactive = $this->createUser(UserRole::Owner, UserStatus::TidakAktif, [
            'name' => 'Staf Nonaktif Belum Tertaut',
            'google_id' => null,
        ]);

        foreach ([
            [$connected, 'Google Terhubung'],
            [$ready, 'Siap Google SSO'],
            [$inactive, 'Belum Tertaut'],
        ] as [$user, $label]) {
            $this->actingAs($admin)->get(route('admin.users.index', [
                'status' => $user->status->value,
                'search' => $user->name,
            ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->component('Admin/Users/Index')
                ->has('users.data', 1)
                ->where('users.data.0.google_sso.label', $label)
            );
            $this->actingAs($admin)->get(route('admin.users.edit', $user))
                ->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->component('Admin/Users/Edit')
                ->where('user.google_sso.label', $label)
                );
        }
    }

    public function test_08_robots_txt_has_no_demo_rules_and_sitemap_has_only_three_canonical_200_urls(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($robots);
        $this->assertStringNotContainsString('/demo/', $robots);
        $this->assertStringNotContainsString('/demo/switch/', $robots);
        $this->assertStringContainsString('Disallow: /admin/', $robots);
        $this->assertStringContainsString('Disallow: /login', $robots);

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        preg_match_all('/<loc>(.*?)<\/loc>/', $sitemap->getContent(), $matches);
        $this->assertCount(3, $matches[1]);

        foreach ($matches[1] as $url) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $this->assertContains($path, ['/', '/tentang-foodflow', '/fitur-foodflow']);
            $this->get($path)->assertOk();
        }
    }
}
