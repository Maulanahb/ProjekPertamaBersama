<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\MonthlyInvoiceExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class MonthlyInvoicePeriodExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_super_admin_can_export_period_invoice_pdf_and_xlsx_with_exact_actual_qty_contract_price_and_corrections(): void
    {
        $this->travelTo('2026-12-28 10:00:00');

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Melati Malang', 'nota_code' => 'HMLT', 'payment_term_days' => 30, 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Sebelah Lain', 'nota_code' => 'HSBL', 'payment_term_days' => 30, 'is_active' => true]);

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'standard_price' => 31000, 'selling_price' => 42000]);
        $wortel = Ingredient::factory()->create(['name' => '=SUM(A1:A2) Wortel', 'unit' => 'kg', 'standard_price' => 9000, 'selling_price' => 15000]);
        $kentang = Ingredient::factory()->create(['name' => 'Kentang Dieng', 'unit' => 'kg', 'standard_price' => 11000, 'selling_price' => 18000]);

        // Nota final 1 (sudah masuk invoice issued dengan koreksi -15.000)
        $order1 = SupplyOrder::query()->create([
            'order_number' => 'SO-A-01',
            'nota_number' => '011226-HMLT',
            'nota_category' => 'Pasien',
            'external_po_number' => 'PO/HMLT/001',
            'customer_id' => $rsA->id,
            'order_date' => '2026-12-05',
            'delivery_date' => '2026-12-06',
            'delivered_at' => '2026-12-06 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 462000,
            'total_cost_amount' => 332300,
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order1->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => $ayam->name,
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 9.5,
            'unit_sell_price' => 42000,
            'unit_cost_price' => 31000,
            'subtotal_sell' => 399000,
            'subtotal_cost' => 294500,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order1->id,
            'ingredient_id' => $wortel->id,
            'raw_item_name' => $wortel->name,
            'unit' => 'kg',
            'quantity' => 5,
            'delivered_quantity' => 4.2,
            'unit_sell_price' => 15000,
            'unit_cost_price' => 9000,
            'subtotal_sell' => 63000,
            'subtotal_cost' => 37800,
        ]);

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'notes' => 'RAHASIA ADMIN INTERNAL',
        ])->assertRedirect();

        $invoice = MonthlyInvoice::query()->sole();
        $invoice->update(['payment_proof_name' => 'bukti-rahasia.jpg']);

        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => -15000,
            'reason' => 'Retur kemasan sobek',
            'operation_id' => 'op-exp-1',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-12-20',
        ])->assertSessionHas('success');

        // Nota final 2 (unbilled eligible di periode yang sama)
        $order2 = SupplyOrder::query()->create([
            'order_number' => 'SO-A-02',
            'nota_number' => '021226-HMLT',
            'nota_category' => 'Dokter',
            'external_po_number' => 'PO/HMLT/002',
            'customer_id' => $rsA->id,
            'order_date' => '2026-12-21',
            'delivery_date' => '2026-12-22',
            'delivered_at' => '2026-12-22 08:30:00',
            'status' => 'delivered',
            'total_sell_amount' => 112500,
            'total_cost_amount' => 68750,
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order2->id,
            'ingredient_id' => $kentang->id,
            'raw_item_name' => $kentang->name,
            'unit' => 'kg',
            'quantity' => 6,
            'delivered_quantity' => 6.25,
            'unit_sell_price' => 18000,
            'unit_cost_price' => 11000,
            'subtotal_sell' => 112500,
            'subtotal_cost' => 68750,
        ]);

        // Ubah harga katalog setelah PO dibuat — ekspor WAJIB tetap pakai harga kontrak tersimpan di item!
        $ayam->update(['selling_price' => 99999]);
        $kentang->update(['selling_price' => 88888]);

        // Pesanan non-final, batal, dan berselisih untuk RS A (WAJIB dikecualikan dari ekspor invoice)
        foreach ([
            ['order_number' => 'SO-PEND-A', 'nota_number' => null, 'status' => 'pending', 'total_sell_amount' => 500000],
            ['order_number' => 'SO-CONF-A', 'nota_number' => '031226-HMLT', 'status' => 'confirmed', 'total_sell_amount' => 600000],
            ['order_number' => 'SO-PREP-A', 'nota_number' => '041226-HMLT', 'status' => 'preparing', 'total_sell_amount' => 700000],
            ['order_number' => 'SO-CANC-A', 'nota_number' => '051226-HMLT', 'status' => 'cancelled', 'total_sell_amount' => 800000],
            ['order_number' => 'SO-DISP-A', 'nota_number' => '061226-HMLT', 'status' => 'delivered', 'delivered_at' => '2026-12-23 10:00:00', 'billing_dispute_reason' => 'Selisih berat', 'total_sell_amount' => 900000],
        ] as $attrs) {
            SupplyOrder::query()->create(array_merge([
                'customer_id' => $rsA->id,
                'order_date' => '2026-12-20',
                'delivery_date' => '2026-12-23',
                'created_by' => $admin->id,
            ], $attrs));
        }

        // Nota final milik RS B & bulan lain untuk RS A (WAJIB tidak bocor)
        SupplyOrder::query()->create([
            'order_number' => 'SO-OTHER-B',
            'nota_number' => '011226-HSBL',
            'customer_id' => $rsB->id,
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'delivered_at' => '2026-12-11 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 999000,
            'created_by' => $admin->id,
        ]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-NOV-A',
            'nota_number' => '011126-HMLT',
            'customer_id' => $rsA->id,
            'order_date' => '2026-11-10',
            'delivery_date' => '2026-11-11',
            'delivered_at' => '2026-11-11 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 333000,
            'created_by' => $admin->id,
        ]);

        // Verifikasi dataset & template HTML PDF
        $dataset = app(MonthlyInvoiceExportService::class)->buildPeriodInvoiceDataset($rsA->id, '2026-12');
        $this->assertSame(2, $dataset['summary']['nota_count']);
        $this->assertSame(3, $dataset['summary']['total_item_lines']);
        $this->assertEquals(574500.0, $dataset['summary']['nota_subtotal']);
        $this->assertEquals(-15000.0, $dataset['summary']['adjustment_total']);
        $this->assertEquals(559500.0, $dataset['summary']['grand_total']);

        $html = view('pdf.ptmas-period-invoice', ['dataset' => $dataset])->render();
        $this->assertStringContainsString('011226-HMLT', $html);
        $this->assertStringContainsString('021226-HMLT', $html);
        $this->assertStringContainsString('574.500,00', $html);
        $this->assertStringContainsString('-15.000,00', $html);
        $this->assertStringContainsString('559.500,00', $html);
        $this->assertStringContainsString('Retur kemasan sobek', $html);
        $this->assertStringContainsString('399.000,00', $html);
        $this->assertStringContainsString('63.000,00', $html);
        $this->assertStringContainsString('112.500,00', $html);
        $this->assertStringContainsString('9,5', $html);
        $this->assertStringContainsString('6,25', $html);
        $this->assertStringContainsString('Pak Iwan', $html);
        $this->assertStringContainsString('Pihak Rumah Sakit', $html);
        $this->assertStringContainsString($rsA->name, $html);
        foreach (['SO-PEND-A', 'SO-CONF-A', 'SO-PREP-A', 'SO-CANC-A', 'SO-DISP-A', 'SO-OTHER-B', '011226-HSBL', 'SO-NOV-A', 'RAHASIA ADMIN INTERNAL', 'bukti-rahasia.jpg', '31.000', '99.999', '88.888'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }

        // Uji unduhan PDF & XLSX oleh Admin dan Super Admin
        foreach ([$admin, $superAdmin] as $actor) {
            $pdfRes = $this->actingAs($actor)->get(route('monthly-invoices.export.invoice-pdf', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
            ]));
            $pdfRes->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
            $this->assertStringContainsString('no-store', (string) $pdfRes->headers->get('cache-control'));
            $this->assertSame('nosniff', $pdfRes->headers->get('x-content-type-options'));

            $xlsxRes = $this->actingAs($actor)->get(route('monthly-invoices.export.invoice-xlsx', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
            ]));
            $xlsxRes->assertOk();
            $this->assertSame(
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                $xlsxRes->headers->get('content-type'),
            );
            $this->assertSame('nosniff', $xlsxRes->headers->get('x-content-type-options'));

            $xlsxFile = $xlsxRes->baseResponse->getFile()->getPathname();
            $sheets = $this->readXlsxArchive($xlsxFile);
            $this->assertSame(['Ringkasan', 'Rekap PO', 'Rincian Barang'], array_keys($sheets));

            $allXml = implode("\n", $sheets);
            $this->assertStringContainsString('<v>574500</v>', $sheets['Ringkasan']);
            $this->assertStringContainsString('<v>-15000</v>', $sheets['Ringkasan']);
            $this->assertStringContainsString('<v>559500</v>', $sheets['Ringkasan']);
            $this->assertStringContainsString('Retur kemasan sobek', $sheets['Ringkasan']);
            $this->assertStringContainsString('011226-HMLT', $sheets['Rekap PO']);
            $this->assertStringContainsString('021226-HMLT', $sheets['Rekap PO']);
            $this->assertStringContainsString('<v>399000</v>', $sheets['Rincian Barang']);
            $this->assertStringContainsString('<v>63000</v>', $sheets['Rincian Barang']);
            $this->assertStringContainsString('<v>112500</v>', $sheets['Rincian Barang']);
            $this->assertStringContainsString('<v>9.5</v>', $sheets['Rincian Barang']);
            $this->assertStringContainsString('<v>6.25</v>', $sheets['Rincian Barang']);
            // Formula injection neutralization
            $this->assertStringContainsString('&apos;=SUM(A1:A2) Wortel', $sheets['Rincian Barang']);
            foreach (['SO-PEND-A', 'SO-CONF-A', 'SO-PREP-A', 'SO-CANC-A', 'SO-DISP-A', 'SO-OTHER-B', 'SO-NOV-A', 'RAHASIA ADMIN INTERNAL', 'bukti-rahasia.jpg', '31000', '99999'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $allXml);
            }
        }

        // Ekspor XLSX per satu dokumen invoice (hanya memuat order1 = 462000 - 15000 = 447000)
        $singleXlsxRes = $this->actingAs($admin)->get(route('monthly-invoices.xlsx', $invoice));
        $singleXlsxRes->assertOk();
        $singleSheets = $this->readXlsxArchive($singleXlsxRes->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('<v>462000</v>', $singleSheets['Ringkasan']);
        $this->assertStringContainsString('<v>-15000</v>', $singleSheets['Ringkasan']);
        $this->assertStringContainsString('<v>447000</v>', $singleSheets['Ringkasan']);
        $this->assertStringNotContainsString('021226-HMLT', $singleSheets['Rekap PO']);
    }

    public function test_admin_and_super_admin_can_export_all_po_recap_pdf_and_xlsx_including_unfinished_orders_separate_from_billing(): void
    {
        $this->travelTo('2026-12-28 10:00:00');

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Rekap Penuh', 'nota_code' => 'HRKP', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Lain Tidak Ikut', 'nota_code' => 'HLTN', 'is_active' => true]);
        $beras = Ingredient::factory()->create(['name' => 'Beras Premium', 'unit' => 'kg', 'standard_price' => 11000, 'selling_price' => 15000]);

        $ordersSpec = [
            ['order_number' => 'SO-DEL-1', 'nota_number' => '011226-HRKP', 'status' => 'delivered', 'delivered_at' => '2026-12-05 10:00:00', 'qty' => 10, 'deliv' => 9],
            ['order_number' => 'SO-PREP-1', 'nota_number' => '021226-HRKP', 'status' => 'preparing', 'delivered_at' => null, 'qty' => 8, 'deliv' => null],
            ['order_number' => 'SO-CONF-1', 'nota_number' => '031226-HRKP', 'status' => 'confirmed', 'delivered_at' => null, 'qty' => 6, 'deliv' => null],
            ['order_number' => 'SO-PEND-1', 'nota_number' => null, 'status' => 'pending', 'delivered_at' => null, 'qty' => 4, 'deliv' => null],
            ['order_number' => 'SO-CANC-1', 'nota_number' => '041226-HRKP', 'status' => 'cancelled', 'delivered_at' => null, 'qty' => 5, 'deliv' => null],
        ];

        foreach ($ordersSpec as $spec) {
            $order = SupplyOrder::query()->create([
                'order_number' => $spec['order_number'],
                'nota_number' => $spec['nota_number'],
                'customer_id' => $rsA->id,
                'order_date' => '2026-12-04',
                'delivery_date' => '2026-12-05',
                'delivered_at' => $spec['delivered_at'],
                'status' => $spec['status'],
                'total_sell_amount' => ($spec['deliv'] ?? $spec['qty']) * 15000,
                'total_cost_amount' => ($spec['deliv'] ?? $spec['qty']) * 11000,
                'created_by' => $admin->id,
            ]);
            SupplyOrderItem::query()->create([
                'supply_order_id' => $order->id,
                'ingredient_id' => $beras->id,
                'raw_item_name' => $beras->name,
                'unit' => 'kg',
                'quantity' => $spec['qty'],
                'delivered_quantity' => $spec['deliv'],
                'unit_sell_price' => 15000,
                'unit_cost_price' => 11000,
                'subtotal_sell' => ($spec['deliv'] ?? $spec['qty']) * 15000,
                'subtotal_cost' => ($spec['deliv'] ?? $spec['qty']) * 11000,
            ]);
        }

        // PO milik RS B (tidak boleh bocor)
        SupplyOrder::query()->create([
            'order_number' => 'SO-RSB-LEAK',
            'customer_id' => $rsB->id,
            'order_date' => '2026-12-04',
            'delivery_date' => '2026-12-05',
            'status' => 'confirmed',
            'total_sell_amount' => 777000,
            'created_by' => $admin->id,
        ]);

        $dataset = app(MonthlyInvoiceExportService::class)->buildPeriodPoRecapDataset($rsA->id, '2026-12');
        $this->assertSame(5, $dataset['summary']['total_po_count']);
        $this->assertSame(1, $dataset['summary']['delivered_count']);
        $this->assertSame(3, $dataset['summary']['open_count']);
        $this->assertSame(1, $dataset['summary']['cancelled_count']);
        $this->assertEquals(135000.0, $dataset['summary']['delivered_final_total']); // 9 * 15000
        $this->assertEquals(270000.0, $dataset['summary']['open_estimated_total']); // (8+6+4) * 15000
        $this->assertEquals(75000.0, $dataset['summary']['cancelled_estimated_total']); // 5 * 15000

        $html = view('pdf.ptmas-po-recap', ['dataset' => $dataset])->render();
        $this->assertStringContainsString('BUKAN DOKUMEN TAGIHAN / INVOICE', $html);
        foreach (['SO-DEL-1', 'SO-PREP-1', 'SO-CONF-1', 'SO-PEND-1', 'SO-CANC-1', 'Terkirim (Final)', 'Sedang Disiapkan', 'Siap Disiapkan', 'Menunggu Konfirmasi', 'Dibatalkan'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringNotContainsString('SO-RSB-LEAK', $html);
        $this->assertStringNotContainsString('11.000', $html);

        foreach ([$admin, $superAdmin] as $actor) {
            $pdfRes = $this->actingAs($actor)->get(route('monthly-invoices.export.po-recap-pdf', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
            ]));
            $pdfRes->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));

            $xlsxRes = $this->actingAs($actor)->get(route('monthly-invoices.export.po-recap-xlsx', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
            ]));
            $xlsxRes->assertOk();
            $this->assertSame(
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                $xlsxRes->headers->get('content-type'),
            );

            $sheets = $this->readXlsxArchive($xlsxRes->baseResponse->getFile()->getPathname());
            $this->assertSame(['Ringkasan PO', 'Daftar Semua PO', 'Rincian Barang PO'], array_keys($sheets));
            $this->assertStringContainsString('BUKAN DOKUMEN TAGIHAN / INVOICE', $sheets['Ringkasan PO']);
            foreach (['SO-DEL-1', 'SO-PREP-1', 'SO-CONF-1', 'SO-PEND-1', 'SO-CANC-1'] as $poNum) {
                $this->assertStringContainsString($poNum, $sheets['Daftar Semua PO']);
            }
            $this->assertStringNotContainsString('SO-RSB-LEAK', implode("\n", $sheets));
            $this->assertStringNotContainsString('<v>11000</v>', implode("\n", $sheets));
        }
    }

    public function test_role_isolation_and_parameter_validation_for_period_exports(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->create(['status' => 'tidak_aktif']);
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();

        $invoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0001',
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-20',
            'due_date' => '2027-01-19',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 100000,
            'nota_count' => 1,
            'created_by' => $admin->id,
        ]);

        $urls = [
            route('monthly-invoices.export.invoice-pdf', ['customer_id' => $rs->id, 'billing_period' => '2026-12']),
            route('monthly-invoices.export.invoice-xlsx', ['customer_id' => $rs->id, 'billing_period' => '2026-12']),
            route('monthly-invoices.export.po-recap-pdf', ['customer_id' => $rs->id, 'billing_period' => '2026-12']),
            route('monthly-invoices.export.po-recap-xlsx', ['customer_id' => $rs->id, 'billing_period' => '2026-12']),
            route('monthly-invoices.xlsx', $invoice),
        ];

        // Tamu -> 302 login
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // Gudang & Customer -> 403 Forbidden
        foreach ([$gudang, $customerUser] as $blocked) {
            foreach ($urls as $url) {
                $this->actingAs($blocked)->get($url)->assertForbidden();
            }
        }

        // Admin nonaktif -> diblokir middleware active
        $this->actingAs($inactiveAdmin)->get($urls[0])->assertRedirect(route('login'));

        // Validasi parameter buruk
        $this->actingAs($admin)->get(route('monthly-invoices.export.invoice-pdf', [
            'customer_id' => $rs->id,
            'billing_period' => '2026-13',
        ]))->assertSessionHasErrors('billing_period');

        $this->actingAs($admin)->get(route('monthly-invoices.export.po-recap-xlsx', [
            'customer_id' => 999999,
            'billing_period' => '2026-12',
        ]))->assertSessionHasErrors('customer_id');
    }

    public function test_belanja_packing_workspace_places_stock_checkbox_below_dibeli_and_master_checkbox_below_table(): void
    {
        $workspace = file_get_contents(resource_path('js/Components/Shopping/BelanjaPackingWorkspace.tsx'));
        $this->assertNotFalse($workspace);

        // Tidak ada kolom terpisah <th>Gunakan Stok</th>
        $this->assertDoesNotMatchRegularExpression('/<th[^>]*>\s*Gunakan Stok\s*<\/th>/', $workspace);

        // Checkbox per bahan dirender di dalam sel Dibeli (setelah input Dibeli & saran), bukan kolom sendiri
        $dibeliInputPos = strpos($workspace, 'aria-label={`Dibeli ${line.name}`}');
        $stockControlRenderPos = strpos($workspace, '{stockControl}', (int) $dibeliInputPos);
        $this->assertIsInt($dibeliInputPos);
        $this->assertIsInt($stockControlRenderPos);
        $this->assertGreaterThan($dibeliInputPos, $stockControlRenderPos);

        // Master checkbox massal ditempatkan SETELAH </table>
        $tableClosePos = strpos($workspace, '</table>');
        $masterCheckboxPos = strpos($workspace, 'Gunakan stok tersedia untuk semua bahan');
        $this->assertIsInt($tableClosePos);
        $this->assertIsInt($masterCheckboxPos);
        $this->assertGreaterThan($tableClosePos, $masterCheckboxPos);
    }

    /**
     * @return array<string, string>
     */
    private function readXlsxArchive(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Gagal membuka berkas XLSX hasil ekspor.');

        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $this->assertIsString($workbookXml);
        $wb = simplexml_load_string($workbookXml);
        $this->assertNotFalse($wb);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $sheetsNode = $wb->children($ns)->sheets;

        $result = [];
        $idx = 1;
        foreach ($sheetsNode->sheet as $sheet) {
            $name = (string) $sheet->attributes()['name'];
            $sheetXml = $zip->getFromName("xl/worksheets/sheet{$idx}.xml");
            $this->assertIsString($sheetXml);
            $result[$name] = $sheetXml;
            $idx++;
        }

        $zip->close();

        return $result;
    }
}
