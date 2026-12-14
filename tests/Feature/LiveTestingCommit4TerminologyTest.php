<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\UserRole;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LiveTestingCommit4TerminologyTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_request_status_labels_and_subtitles_match_actual_status(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
        $produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);

        $this->assertSame('Disetujui, Menunggu Diterima Produksi', MaterialRequestStatus::ApprovedWaitingDelivery->label());

        $cases = [
            MaterialRequestStatus::Pending->value => 'Status: Menunggu Verifikasi',
            MaterialRequestStatus::ApprovedWaitingDelivery->value => 'Status: Disetujui Menunggu Diterima',
            MaterialRequestStatus::PartiallyFulfilled->value => 'Status: Terpenuhi Sebagian',
            MaterialRequestStatus::Fulfilled->value => 'Status: Terpenuhi',
            MaterialRequestStatus::Rejected->value => 'Status: Ditolak',
        ];

        foreach ($cases as $statusValue => $expectedSubtitle) {
            $mr = MaterialRequest::create([
                'requested_by' => $produksi->id,
                'request_date' => Carbon::today()->toDateString(),
                'status' => $statusValue,
            ]);

            $resp = $this->actingAs($gudang)->get(route('material-requests.show', $mr));
            $resp->assertOk();
            $resp->assertSee($expectedSubtitle);

            if ($statusValue !== MaterialRequestStatus::Fulfilled->value) {
                $resp->assertDontSee('Seluruh bahan baku yang diminta telah diserahkan dan diterima Produksi.');
            }
        }
    }

    public function test_material_receipts_header_does_not_render_literal_amp_entity(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);

        $response = $this->actingAs($admin)->get(route('material-receipts.index'));

        $response->assertOk();
        $response->assertSee('Pengadaan &amp; Penerimaan', false);
        $response->assertDontSee('&amp;amp;', false);
    }

    public function test_order_and_customer_forms_use_diterima_and_penerimaan_terminology_without_mbg(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);

        $this->actingAs($admin)
            ->get(route('catering-orders.create'))
            ->assertOk()
            ->assertSee('Tanggal Diterima / Acara')
            ->assertDontSee('Tanggal Pengiriman / Acara');

        $this->actingAs($admin)
            ->get(route('customers.create'))
            ->assertOk()
            ->assertSee('Alamat Penerimaan / Acara Katering')
            ->assertDontSee('Alamat Pengiriman');

        $this->actingAs($owner)
            ->get(route('owner.nutrition.index'))
            ->assertOk()
            ->assertSee('Target Katering')
            ->assertDontSee('MBG');

        // Cek migration normalisasi MBG -> Katering pada tabel products
        $p = Product::create([
            'name' => 'Bento Sekolah MBG Uji Migrasi',
            'category' => 'Paket Utama',
            'selling_price' => 25000,
            'is_active' => true,
        ]);

        $migration = require database_path('migrations/2026_12_15_020000_replace_mbg_with_katering_in_master_products.php');
        $migration->up();

        $this->assertSame('Bento Sekolah Katering Uji Migrasi', $p->fresh()->name);
    }
}
