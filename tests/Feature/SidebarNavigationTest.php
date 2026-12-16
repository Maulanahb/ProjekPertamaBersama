<?php

namespace Tests\Feature;

use App\Enums\AccountRequestStatus;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PasswordResetStatus;
use App\Enums\UserRole;
use App\Models\AccountRequest;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\PasswordResetRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sidebar_has_dropdown_accordion_controls(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->get(route($admin->getDashboardRoute()));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Admin')
                ->where('navigation.isDropdownRole', true)
                ->where('navigation.groups', function ($groups): bool {
                    $collection = collect($groups);
                    $titles = $collection->pluck('title')->all();
                    $hasDropdown = $collection->contains(fn ($g): bool => ($g['isDropdown'] ?? false) === true);

                    return $hasDropdown
                        && in_array('Master Data', $titles, true)
                        && in_array('Pengadaan', $titles, true);
                })
            );

        $erpLayoutTsx = (string) file_get_contents(resource_path('js/Layouts/ErpLayout.tsx'));
        $this->assertStringContainsString('data-sidebar-toggle="true"', $erpLayoutTsx);
    }

    public function test_produksi_sidebar_has_no_dropdown_when_items_less_than_six(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        $response = $this->actingAs($produksi)->get(route($produksi->getDashboardRoute()));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Produksi')
                ->where('navigation.isDropdownRole', false)
                ->where('navigation.groups', function ($groups): bool {
                    $collection = collect($groups);
                    $hasDropdown = $collection->contains(fn ($g): bool => ($g['isDropdown'] ?? false) === true);
                    $titles = $collection->pluck('title')->all();
                    $labels = $collection->flatMap(fn ($g) => collect($g['items'] ?? [])->pluck('label'))->all();

                    return ! $hasDropdown
                        && in_array('Dapur', $titles, true)
                        && in_array('Rencana Produksi', $labels, true)
                        && in_array('Realisasi Masak', $labels, true)
                        && in_array('Menu & Nilai Gizi', $labels, true);
                })
            );
    }

    public function test_owner_sidebar_has_no_dropdown_when_items_less_than_six(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $response = $this->actingAs($owner)->get(route($owner->getDashboardRoute()));

        $response->assertOk();
        // Role Owner memiliki 5 menu (< 6) sehingga TIDAK ada accordion dropdown button
        $response->assertDontSee('data-sidebar-toggle="true"', false);
        $response->assertSee('Pemantauan');
        $response->assertSee('Monitoring Produksi');
        $response->assertSee('Cetak Laporan');
    }

    public function test_gudang_sidebar_displays_all_inventory_and_report_menus(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);

        $response = $this->actingAs($gudang)->get(route($gudang->getDashboardRoute()));

        $response->assertOk();
        $response->assertSee('Persediaan');
        $response->assertSee('Pengadaan');
        $response->assertSee('Bahan Baku');
        $response->assertSee('Kartu Stok');
        $response->assertSee('Monitoring Sisa Bahan');
        $response->assertSee('Cetak Laporan');
    }

    public function test_deferred_nav_badges_return_pending_counts_per_role_without_breaking_initial_payload(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $produksi = User::factory()->produksi()->create();
        $owner = User::factory()->owner()->create();
        $supplier = Supplier::factory()->create();

        AccountRequest::factory()->create(['status' => AccountRequestStatus::Diajukan]);
        PasswordResetRequest::create([
            'user_id' => $gudang->id,
            'email' => $gudang->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);
        MaterialReceipt::create([
            'receipt_number' => 'RC-BADGE-01',
            'received_by' => $admin->id,
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'status' => MaterialReceiptStatus::PendingConfirmation->value,
        ]);
        MaterialRequest::factory()->create([
            'requested_by' => $produksi->id,
            'status' => 'pending',
        ]);
        Ingredient::factory()->lowStock(10)->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->missing('navBadges')
                ->loadDeferredProps('nav-badges', fn (Assert $reload): Assert => $reload
                    ->where('navBadges', fn ($badges): bool => (int) ($badges['admin.account-requests.index'] ?? 0) === 1
                        && (int) ($badges['admin.password-resets.index'] ?? 0) === 1
                        && (int) ($badges['material-receipts.index'] ?? 0) === 1
                        && (int) ($badges['ingredients.index'] ?? 0) === 1)
                )
            );

        $this->actingAs($gudang)
            ->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->missing('navBadges')
                ->loadDeferredProps('nav-badges', fn (Assert $reload): Assert => $reload
                    ->where('navBadges', fn ($badges): bool => (int) ($badges['material-requests.index'] ?? 0) === 1
                        && (int) ($badges['material-receipts.index'] ?? 0) === 1
                        && (int) ($badges['ingredients.index'] ?? 0) === 1)
                )
            );

        $this->actingAs($produksi)
            ->get(route('produksi.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->missing('navBadges')
                ->loadDeferredProps('nav-badges', fn (Assert $reload): Assert => $reload
                    ->where('navBadges', fn ($badges): bool => (int) ($badges['material-requests.index'] ?? 0) === 1)
                )
            );

        $this->actingAs($owner)
            ->get(route('owner.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->missing('navBadges')
                ->loadDeferredProps('nav-badges', fn (Assert $reload): Assert => $reload
                    ->where('navBadges', [])
                )
            );
    }

    public function test_erp_layout_wires_hover_prefetch_and_command_palette(): void
    {
        $erpLayout = (string) file_get_contents(resource_path('js/Layouts/ErpLayout.tsx'));
        $palette = (string) file_get_contents(resource_path('js/Components/Navigation/CommandPalette.tsx'));

        $this->assertStringContainsString('prefetch="hover"', $erpLayout);
        $this->assertStringContainsString('CommandPalette', $erpLayout);
        $this->assertStringContainsString('Buka pencarian cepat (Ctrl+K)', $erpLayout);
        $this->assertStringContainsString("route('lookup.ingredients'", $palette);
        $this->assertStringContainsString("route('lookup.products'", $palette);
    }
}
