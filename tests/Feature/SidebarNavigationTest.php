<?php

namespace Tests\Feature;

use App\Enums\UserRole;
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
}
