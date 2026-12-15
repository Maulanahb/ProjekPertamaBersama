<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveTestingCommit5UnifiedReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_roles_have_unified_report_hub_without_owner_label_leak(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif', 'name' => 'Admin Uji Laporan']);
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif', 'name' => 'Owner Uji Laporan']);
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif', 'name' => 'Gudang Uji Laporan']);
        $produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif', 'name' => 'Produksi Uji Laporan']);

        // Admin hub tidak boleh memuat kata "Owner"
        $this->actingAs($admin)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Pusat Cetak Laporan Operasional Admin')
            ->assertDontSee('(Owner)');

        // Gudang hub & print laporan stok/kartu stok/penerimaan/PO/MR
        $this->actingAs($gudang)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Pusat Cetak Laporan Gudang &amp; Persediaan', false)
            ->assertDontSee('Owner');

        foreach (['reports.inventory', 'reports.stock-cards', 'reports.material-receipts', 'reports.purchase-orders', 'reports.material-requests'] as $routeName) {
            $resp = $this->actingAs($gudang)->get(route($routeName));
            $resp->assertOk();
            $resp->assertSee('FOODFLOW');
            $resp->assertSee('Catering &amp; Logistics', false);
            $resp->assertSee('Sistem Informasi Manajemen Katering');
            $resp->assertSee('Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127');
            $resp->assertSee('Telp 0853-3477-2234');
            $resp->assertSee('Staff Gudang &amp; Persediaan', false);
            $resp->assertSee('Gudang Uji Laporan');
            $resp->assertDontSee('Owner / Manajemen');
        }

        // Produksi hub & print laporan rencana/realisasi/pemakaian bahan/MR
        $this->actingAs($produksi)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Pusat Cetak Laporan Produksi &amp; Dapur', false)
            ->assertDontSee('Owner');

        foreach (['reports.production-plans', 'reports.production', 'reports.material-usages', 'reports.material-requests'] as $routeName) {
            $resp = $this->actingAs($produksi)->get(route($routeName));
            $resp->assertOk();
            $resp->assertSee('FOODFLOW');
            $resp->assertSee('Catering &amp; Logistics', false);
            $resp->assertSee('Telp 0853-3477-2234');
            $resp->assertSee('Staff Produksi Dapur');
            $resp->assertSee('Produksi Uji Laporan');
            $resp->assertDontSee('Owner / Manajemen');
        }

        // Admin & Owner print laporan pesanan
        $this->actingAs($admin)->get(route('reports.orders'))
            ->assertOk()
            ->assertSee('FOODFLOW')
            ->assertSee('Catering &amp; Logistics', false)
            ->assertSee('Staff Operasional (Admin)')
            ->assertDontSee('Owner / Manajemen');

        $this->actingAs($owner)->get(route('reports.orders'))
            ->assertOk()
            ->assertSee('Owner / Manajemen');

        // Cross-role 403 tetap ketat: Gudang ditolak di laporan pesanan & rencana produksi; Produksi ditolak di laporan PO & kartu stok
        $this->actingAs($gudang)->get(route('reports.orders'))->assertForbidden();
        $this->actingAs($gudang)->get(route('reports.production-plans'))->assertForbidden();
        $this->actingAs($produksi)->get(route('reports.purchase-orders'))->assertForbidden();
        $this->actingAs($produksi)->get(route('reports.stock-cards'))->assertForbidden();
    }
}
