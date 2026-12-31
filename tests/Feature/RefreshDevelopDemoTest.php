<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Database\Seeders\HerminaPilotSeeder;
use Database\Seeders\PtMasDemoSupplementSeeder;
use Database\Seeders\PtMasE2eSeeder;
use Database\Seeders\RefreshDevelopDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class RefreshDevelopDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_replaces_old_orders_keeps_spreadsheets_and_populates_both_months(): void
    {
        $this->travelTo('2027-01-01 09:00:00');
        Storage::fake('local');
        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        User::factory()->admin()->create();
        $this->seed(HerminaPilotSeeder::class);
        $this->seed(PtMasE2eSeeder::class);

        $excel = SupplyOrder::where('external_po_number', 'DEMO-HERMINA-HKPN')->sole();
        $excel->intake->update(['source_type' => 'excel', 'original_filename' => 'pesanan.xlsx']);
        $excel->update(['source_type' => 'excel']);
        $excelItem = $excel->items()->sole();
        $excelItemAttrs = $excelItem->getAttributes();

        // Buat tagihan campuran (1 nota Excel + 1 nota non-Excel) & alokasi penerimaan untuk nota Excel
        $companion = SupplyOrder::where('external_po_number', 'DEMO-HERMINA-HPSN')->sole();
        $companion->update(['customer_id' => $excel->customer_id]);
        $mixedInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-MIXED-EXCEL-01',
            'customer_id' => $excel->customer_id,
            'billing_period' => '2027-01',
            'issue_date' => '2027-01-01',
            'due_date' => '2027-01-31',
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => (float) $excel->total_sell_amount + (float) $companion->total_sell_amount,
            'nota_count' => 2,
            'issued_at' => now(),
            'issued_by' => $owner->id,
            'created_by' => $owner->id,
        ]);
        $excel->update(['monthly_invoice_id' => $mixedInvoice->id]);
        $companion->update(['monthly_invoice_id' => $mixedInvoice->id]);

        $allocatedReceipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-KEEP-EXCEL-01',
            'receipt_date' => '2027-01-01',
            'purchase_date' => '2027-01-01',
            'status' => MaterialReceiptStatus::Confirmed->value,
            'created_by' => $owner->id,
            'received_by' => $gudang->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now(),
        ]);
        $allocatedDetail = MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $allocatedReceipt->id,
            'ingredient_id' => $excelItem->ingredient_id,
            'quantity' => 5,
            'unit' => $excelItem->unit,
            'unit_price' => 18000,
            'condition' => MaterialCondition::Baik,
        ]);
        DB::table('receipt_allocations')->insert([
            'material_receipt_detail_id' => $allocatedDetail->id,
            'supply_order_item_id' => $excelItem->id,
            'quantity' => 2,
            'created_by' => $gudang->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Nota pembelian dummy + transaksi stok bercapital 'MaterialReceipt' wajib dibersihkan
        $dummyReceipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-DUMMY-OLD-01',
            'receipt_date' => '2027-01-01',
            'purchase_date' => '2027-01-01',
            'status' => MaterialReceiptStatus::Confirmed->value,
            'created_by' => $owner->id,
            'received_by' => $gudang->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now(),
        ]);
        $dummyStockTx = IngredientStockTransaction::query()->create([
            'ingredient_id' => $excelItem->ingredient_id,
            'transaction_type' => 'in',
            'quantity' => 10,
            'transaction_date' => '2027-01-01',
            'reference_type' => 'MaterialReceipt',
            'reference_id' => $dummyReceipt->id,
            'notes' => 'Dummy receipt kapital',
            'created_by' => $gudang->id,
        ]);

        $unapproved = OrderIntake::where('external_po_number', PtMasE2eSeeder::R4_02_PREFIX.'001')->sole();
        $unapproved->update(['original_filename' => 'Pesanan RS.XLSX']);
        $legacy = SupplyOrder::where('external_po_number', 'DEMO-HERMINA-HTKP')->sole();
        $legacy->items()->update(['unit_cost_price' => 0, 'unit_cost_snapshot' => null, 'is_cost_complete' => false, 'subtotal_cost' => 0]);
        $previousPrices = DB::table('price_periods')->pluck('prices', 'id');
        $passwords = User::pluck('password', 'id');
        $stock = Ingredient::pluck('current_stock', 'id');

        $this->actingAs($owner)->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('heroMetrics.is_cost_complete', false));
        $this->seed(RefreshDevelopDemoSeeder::class);

        $this->assertDatabaseMissing('supply_orders', ['id' => $legacy->id]);
        $this->assertDatabaseMissing('material_receipts', ['id' => $dummyReceipt->id]);
        $this->assertDatabaseMissing('ingredient_stock_transactions', ['id' => $dummyStockTx->id]);
        $this->assertSame(1, OrderIntake::where('external_po_number', 'like', PtMasE2eSeeder::R4_02_PREFIX.'%')->count());
        $this->assertModelExists($unapproved);
        $this->assertModelExists($excel->intake);
        $this->assertModelExists($companion);
        $this->assertModelExists($mixedInvoice);
        $this->assertModelExists($allocatedReceipt);
        $this->assertSame($excelItemAttrs, $excel->refresh()->items()->sole()->getAttributes());
        $this->assertEquals($passwords, User::whereKey($passwords->keys())->pluck('password', 'id'));
        $this->assertEquals($stock, Ingredient::whereKey($stock->keys())->pluck('current_stock', 'id'));
        $this->assertEquals($previousPrices, DB::table('price_periods')->whereIn('id', $previousPrices->keys())->pluck('prices', 'id'));
        $this->assertNotEmpty(Storage::disk('local')->allFiles('demo-backups'));

        $prevMonthOrder = SupplyOrder::where('order_number', PtMasDemoSupplementSeeder::ORDER_PREFIX.'12')->sole();
        $prevMonthPeriodId = $prevMonthOrder->items()->firstOrFail()->price_period_id;
        $this->assertSame('2026-12-01', DB::table('price_periods')->where('id', $prevMonthPeriodId)->value('starts_on'));

        foreach (['2026-12', '2027-01'] as $period) {
            $this->assertTrue(DB::table('material_receipts')->where('status', 'confirmed')->whereBetween('purchase_date', [$period.'-01', $period.'-31'])->exists());
            $this->assertTrue(DB::table('price_periods')->whereNotNull('customer_id')->whereNotNull('published_at')->where('starts_on', $period.'-01')->exists());
            $this->assertTrue(DB::table('price_periods')->whereNull('customer_id')->whereNotNull('published_at')->where('starts_on', $period.'-01')->exists());
            $this->actingAs($owner)->get(route('admin.dashboard', ['period' => $period]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('heroMetrics.is_cost_complete', true)
                    ->where('heroMetrics.profit', fn (mixed $profit): bool => is_numeric($profit))
                    ->where('heroMetrics.revenue', fn (mixed $revenue): bool => $revenue > 0));
        }
    }

    public function test_refresh_is_blocked_outside_testing_and_explicit_develop_deployment(): void
    {
        foreach (['production', 'local', 'staging'] as $environment) {
            app()->instance('env', $environment);
            try {
                (new RefreshDevelopDemoSeeder)->run();
                $this->fail("Refresh di {$environment} wajib ditolak.");
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('staging', $error->getMessage());
            }
        }
    }
}
