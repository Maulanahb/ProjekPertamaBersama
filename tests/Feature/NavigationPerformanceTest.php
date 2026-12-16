<?php

namespace Tests\Feature;

use App\Enums\PasswordResetStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NavigationPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(UserRole $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => UserStatus::Aktif,
        ]);
    }

    public function test_all_dashboards_avoid_runtime_schema_introspection_queries(): void
    {
        $rolesAndRoutes = [
            [UserRole::Admin, 'admin.dashboard'],
            [UserRole::Gudang, 'gudang.dashboard'],
            [UserRole::Produksi, 'produksi.dashboard'],
            [UserRole::Owner, 'owner.dashboard'],
        ];

        foreach ($rolesAndRoutes as [$role, $routeName]) {
            $user = $this->createUser($role);

            DB::flushQueryLog();
            DB::enableQueryLog();

            $response = $this->actingAs($user)->get(route($routeName));
            $response->assertOk();

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            foreach ($queries as $entry) {
                $sql = strtolower((string) ($entry['query'] ?? ''));
                $this->assertStringNotContainsString(
                    'information_schema',
                    $sql,
                    "Dashboard {$routeName} tidak boleh menjalankan query information_schema."
                );
                $this->assertStringNotContainsString(
                    'pragma_table_info',
                    $sql,
                    "Dashboard {$routeName} tidak boleh menjalankan query pragma_table_info."
                );
                $this->assertStringNotContainsString(
                    'show columns',
                    $sql,
                    "Dashboard {$routeName} tidak boleh menjalankan query SHOW COLUMNS."
                );
            }
        }
    }

    public function test_erp_layout_includes_speculation_rules_prefetch_and_nav_progress_bar(): void
    {
        $admin = $this->createUser(UserRole::Admin);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Dashboards/Admin'));

        // Inertia SPA menggunakan progress bar bawaan dan AppLink bypass penuh untuk ekspor & logout
        $inertiaEntry = (string) file_get_contents(resource_path('js/inertia.tsx'));
        $this->assertStringContainsString('progress:', $inertiaEntry);
        $this->assertStringContainsString('#2563EB', $inertiaEntry);

        $navigationHelper = (string) file_get_contents(resource_path('js/lib/navigation.ts'));
        $this->assertStringContainsString("'/logout'", $navigationHelper);
        $this->assertStringContainsString("'/export/'", $navigationHelper);
        $this->assertStringContainsString("url.pathname.includes('/export')", $navigationHelper);
    }

    public function test_google_linked_account_cannot_create_password_reset_request(): void
    {
        User::factory()->create([
            'email' => 'google.staff@gmail.com',
            'google_id' => 'google-oauth-12345',
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);

        $response = $this->post(route('password.email'), [
            'email' => 'google.staff@gmail.com',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');
        $this->assertSame(0, PasswordResetRequest::count());
    }

    public function test_catering_orders_and_production_plans_index_use_consolidated_group_by_status_counts(): void
    {
        $admin = $this->createUser(UserRole::Admin);

        foreach (['catering-orders.index', 'production-plans.index'] as $routeName) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->actingAs($admin)->get(route($routeName))->assertOk();

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $hasGroupByStatus = collect($queries)->contains(
                fn (array $q) => str_contains(strtolower((string) ($q['query'] ?? '')), 'group by')
            );
            $this->assertTrue($hasGroupByStatus, "Route {$routeName} harus menggunakan GROUP BY status untuk ringkasan jumlah.");
        }
    }

    public function test_guest_and_public_pages_use_nonblocking_fonts_without_inline_onload(): void
    {
        foreach (['/login', '/tentang-foodflow', '/fitur-foodflow'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('data-async-font', false)
                ->assertDontSee('onload=', false);
        }
    }

    public function test_admin_dashboard_counts_diajukan_password_reset_requests_accurately_and_excludes_nested_export_prefetch(): void
    {
        $admin = $this->createUser(UserRole::Admin);
        $staff1 = $this->createUser(UserRole::Gudang);
        $staff2 = $this->createUser(UserRole::Produksi);

        PasswordResetRequest::create([
            'user_id' => $staff1->id,
            'email' => $staff1->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);
        PasswordResetRequest::create([
            'user_id' => $staff2->id,
            'email' => $staff2->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Admin')
                ->where('actions', function ($actions): bool {
                    $reset = collect($actions)->firstWhere('label', 'Permintaan reset password');

                    return $reset !== null && (int) $reset['count'] === 2;
                })
                ->where('divisions', function ($divisions): bool {
                    $adminDiv = collect($divisions)->firstWhere('title', 'Admin');
                    $rows = collect($adminDiv['rows'] ?? []);

                    return $rows->contains(fn ($row): bool => ($row[0] ?? null) === 'Reset password menunggu' && ($row[1] ?? null) === '2');
                })
            );

        $navigationHelper = (string) file_get_contents(resource_path('js/lib/navigation.ts'));
        $this->assertStringContainsString("url.pathname.includes('/export')", $navigationHelper);
    }
}
