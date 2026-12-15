<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportRupiahFormattingTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_print_reports_and_ingredient_export_render_indonesian_rupiah_format(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $today = now()->toDateString();

        $customer = Customer::factory()->create(['name' => 'PT Rupiah Uji']);
        $supplier = Supplier::factory()->create(['name' => 'CV Pemasok Rupiah', 'is_active' => true]);

        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Pandan Wangi',
            'unit' => 'kg',
            'current_stock' => 25,
            'minimum_stock' => 5,
            'standard_price' => 16000,
            'is_active' => true,
        ]);

        CateringOrder::create([
            'order_number' => 'ORD-RP-0001',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'total_amount' => 1250000,
            'created_by' => $admin->id,
        ]);

        $po = PurchaseOrder::create([
            'order_number' => 'PO-RP-0001',
            'vendor_id' => $supplier->id,
            'order_date' => $today,
            'expected_date' => $today,
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $gudang->id,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 10,
            'unit' => 'kg',
            'price' => 16000,
            'subtotal' => 160000,
        ]);

        $receipt = MaterialReceipt::create([
            'receipt_number' => 'RC-RP-0001',
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'receipt_date' => $today,
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now(),
        ]);

        MaterialReceiptDetail::create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 10,
            'unit' => 'kg',
            'unit_price' => 16000,
            'condition' => MaterialCondition::Baik,
        ]);

        $range = ['from_date' => $today, 'to_date' => $today];

        // 1. Laporan Pesanan Katering
        $this->actingAs($owner)
            ->get(route('reports.orders', $range))
            ->assertOk()
            ->assertSee('Rp 1.250.000')
            ->assertSee('Total Nilai Pesanan Aktif');

        // 2. Laporan Purchase Order (sebelumnya bug supplier/po_number)
        $this->actingAs($gudang)
            ->get(route('reports.purchase-orders', $range))
            ->assertOk()
            ->assertSee('PO-RP-0001')
            ->assertSee('CV Pemasok Rupiah')
            ->assertSee('Rp 160.000')
            ->assertSee('Total Nilai PO Aktif');

        // 3. Laporan Penerimaan Bahan (sebelumnya bug po_number & belum ada nilai Rp)
        $this->actingAs($gudang)
            ->get(route('reports.material-receipts', $range))
            ->assertOk()
            ->assertSee('RC-RP-0001')
            ->assertSee('PO-RP-0001')
            ->assertSee('Rp 160.000')
            ->assertSee('Total Nilai Terkonfirmasi');

        // 4. Laporan Mutasi & Persediaan Stok (25 kg x Rp 16.000 = Rp 400.000)
        $this->actingAs($owner)
            ->get(route('reports.inventory', $range))
            ->assertOk()
            ->assertSee('Rp 16.000')
            ->assertSee('Rp 400.000')
            ->assertSee('Total Estimasi Nilai Persediaan');

        // 5. Laporan Mitra Supplier
        $this->actingAs($owner)
            ->get(route('owner.reports.suppliers', $range))
            ->assertOk()
            ->assertSee('Rp 160.000')
            ->assertSee('Total Nilai Belanja Semua Mitra');

        // 6. Cetak Ekspor Bahan Baku (sebelumnya bug last_purchase_price -> selalu '-')
        $this->actingAs($admin)
            ->get(route('export.data', ['module' => 'ingredients', 'format' => 'pdf', 'mode' => 'print']))
            ->assertOk()
            ->assertSee('Beras Pandan Wangi')
            ->assertSee('Rp 16.000');
    }
}
