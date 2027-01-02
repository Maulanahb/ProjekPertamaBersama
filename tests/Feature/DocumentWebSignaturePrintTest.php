<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\MonthlyInvoiceExportService;
use App\Services\PtMas\OwnerSignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentWebSignaturePrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_nota_harian_web_print_renders_interactive_signature_canvas_and_enforces_role_isolation(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();

        $rsA = Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Hermina Badung Bali', 'nota_code' => 'HBBD', 'is_active' => true]);
        $custA = User::factory()->customer($rsA->id)->create();
        $custB = User::factory()->customer($rsB->id)->create();

        $ingredient = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'PO-011226-HPSN',
            'nota_number' => '011226-HPSN',
            'customer_id' => $rsA->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-20',
            'delivery_date' => '2026-12-21',
            'delivered_at' => '2026-12-21 08:30:00',
            'status' => 'delivered',
            'total_sell_amount' => 425000,
            'total_cost_amount' => 340000,
            'notes' => 'CATATAN INTERNAL PENGIRIMAN',
            'created_by' => $superAdmin->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 42500,
            'subtotal_sell' => 425000,
            'unit_cost_snapshot' => 34000,
            'subtotal_cost' => 340000,
            'notes' => 'CATATAN BARIS INTERNAL',
        ]);

        $this->actingAs($superAdmin)->get(route('admin.owner-signature.preset'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($admin)->get(route('admin.owner-signature.preset'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.owner-signature.preset'))->assertForbidden();
        $this->assertFileDoesNotExist(public_path('images/ttd-pak-iwan.png'));
        $this->assertFileDoesNotExist(public_path('images/ttd-pak-iwan.jpg'));
        auth()->logout();

        // Guest dialihkan ke login
        $this->get(route('supply-orders.nota-print', $order))->assertRedirect(route('login'));

        // Super Admin & Admin melihat harga, hanya pemilik dapat mengubah TTD Iwan
        foreach ([$superAdmin, $admin] as $actor) {
            $res = $this->actingAs($actor)->get(route('supply-orders.nota-print', $order));
            $res->assertOk();
            $res->assertSee('digitalSignatureApp', false);
            $res->assertSee('signatureCanvas', false);
            $res->assertSee('Iwan')->assertDontSee('Pak Iwan');
            $res->assertSee('RS Hermina Pasuruan');
            if ($actor->isSuperAdmin()) {
                $res->assertSee('Ttd Iwan');
            } else {
                $res->assertDontSee('Ttd Iwan')->assertDontSee('Ttd Otomatis');
            }
            $res->assertSee('Ttd Rumah Sakit');
            $res->assertSee('Rp 425.000');
            $res->assertSee('CATATAN INTERNAL PENGIRIMAN');
        }

        // Gudang: boleh cetak Surat Jalan tanpa TTD interaktif, 0 TTD tersimpan saat belum disimpan, dan 100% bebas harga jual/kontrak
        $gudangRes = $this->actingAs($gudang)->get(route('supply-orders.nota-print', $order));
        $gudangRes->assertOk();
        $gudangRes->assertSee('SURAT JALAN / PACKING LIST GUDANG');
        $gudangRes->assertDontSee('signatureCanvas', false)->assertDontSee('Ttd Iwan');
        $gudangRes->assertDontSee('alt="Tanda tangan Iwan"', false);
        $gudangRes->assertDontSee('data:image/png;base64,', false);
        $gudangRes->assertDontSee('Harga Kontrak');
        $gudangRes->assertDontSee('TOTAL NOTA');
        $gudangRes->assertDontSee('42.500');
        $gudangRes->assertDontSee('425.000');

        // Customer pemilik RS melihat nota tanpa catatan internal; Customer RS lain ditolak 403
        $custARes = $this->actingAs($custA)->get(route('supply-orders.nota-print', $order));
        $custARes->assertOk();
        $custARes->assertSee('Iwan');
        $custARes->assertSee('RS Hermina Pasuruan');
        $custARes->assertDontSee('CATATAN INTERNAL PENGIRIMAN');
        $custARes->assertDontSee('CATATAN BARIS INTERNAL');

        $this->actingAs($custB)->get(route('supply-orders.nota-print', $order))->assertForbidden();
    }

    public function test_invoice_bulanan_web_print_renders_interactive_signature_canvas_and_enforces_role_isolation(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();

        $rsA = Customer::factory()->create(['name' => 'RS Hermina Kepanjen Malang', 'nota_code' => 'HKPN', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Hermina Badung Bali', 'nota_code' => 'HBBD', 'is_active' => true]);
        $custA = User::factory()->customer($rsA->id)->create();
        $custB = User::factory()->customer($rsB->id)->create();

        $ingredient = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'is_active' => true]);

        $issuedInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0099',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-28',
            'due_date' => '2027-01-27',
            'payment_term_days' => 30,
            'nota_count' => 1,
            'total_amount' => 220000,
            'adjustment_amount' => 0,
            'status' => 'issued',
            'notes' => 'CATATAN RAHASIA ADMIN INVOICE',
            'created_by' => $superAdmin->id,
        ]);

        $draftInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0100',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-29',
            'due_date' => '2027-01-28',
            'payment_term_days' => 30,
            'nota_count' => 0,
            'total_amount' => 0,
            'adjustment_amount' => 0,
            'status' => 'draft',
            'created_by' => $superAdmin->id,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'PO-021226-HKPN',
            'nota_number' => '021226-HKPN',
            'customer_id' => $rsA->id,
            'monthly_invoice_id' => $issuedInvoice->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-20',
            'delivery_date' => '2026-12-21',
            'delivered_at' => '2026-12-21 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 220000,
            'total_cost_amount' => 180000,
            'created_by' => $superAdmin->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Wortel',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 22000,
            'subtotal_sell' => 220000,
            'unit_cost_snapshot' => 18000,
            'subtotal_cost' => 180000,
        ]);

        // Guest dialihkan ke login
        $this->get(route('monthly-invoices.print', $issuedInvoice))->assertRedirect(route('login'));
        $this->get(route('monthly-invoices.export.invoice-print', ['customer_id' => $rsA->id, 'billing_period' => '2026-12']))
            ->assertRedirect(route('login'));

        // Super Admin & Admin dapat membuka cetak web interaktif single & periode
        foreach ([$superAdmin, $admin] as $actor) {
            $single = $this->actingAs($actor)->get(route('monthly-invoices.print', $issuedInvoice));
            $single->assertOk();
            $single->assertSee('digitalSignatureApp', false);
            $single->assertSee('signatureCanvas', false);
            $single->assertSee('Iwan');
            $single->assertSee('RS Hermina Kepanjen Malang');
            $single->assertSee('220.000,00');
            $single->assertDontSee('CATATAN RAHASIA ADMIN INVOICE');

            $period = $this->actingAs($actor)->get(route('monthly-invoices.export.invoice-print', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
            ]));
            $period->assertOk();
            $period->assertSee('digitalSignatureApp', false);
            $period->assertSee('signatureCanvas', false);
            $period->assertSee('Iwan');
            $period->assertSee('RS Hermina Kepanjen Malang');
            $period->assertSee('021226-HKPN');
            $period->assertDontSee('CATATAN RAHASIA ADMIN INVOICE');
        }

        // Gudang dilarang mengakses cetak invoice bulanan
        $this->actingAs($gudang)->get(route('monthly-invoices.print', $issuedInvoice))->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
        ]))->assertForbidden();

        // Customer hanya boleh cetak invoice final miliknya sendiri
        $this->actingAs($custA)->get(route('monthly-invoices.print', $issuedInvoice))
            ->assertOk()
            ->assertSee('Iwan')
            ->assertSee('RS Hermina Kepanjen Malang');
        $this->actingAs($custA)->get(route('monthly-invoices.print', $draftInvoice))->assertForbidden();
        $this->actingAs($custB)->get(route('monthly-invoices.print', $issuedInvoice))->assertForbidden();
        $this->actingAs($custA)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
        ]))->assertForbidden();
    }

    public function test_owner_signature_endpoints_enforce_super_admin_guard_and_png_validation(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $customer = User::factory()->customer($rs->id)->create();

        $validPng = $this->makeValidSignatureDataUrl(120, 40);

        // Guest redirected
        $this->postJson(route('admin.owner-signature.store'), ['signature_data_url' => $validPng])
            ->assertUnauthorized();
        $this->deleteJson(route('admin.owner-signature.destroy'))
            ->assertUnauthorized();

        // Non super_admin blocked 403
        foreach ([$admin, $gudang, $customer] as $actor) {
            $this->actingAs($actor)
                ->postJson(route('admin.owner-signature.store'), ['signature_data_url' => $validPng])
                ->assertForbidden();
            $this->actingAs($actor)
                ->deleteJson(route('admin.owner-signature.destroy'))
                ->assertForbidden();
        }

        // Invalid payloads return 422
        $this->actingAs($superAdmin)
            ->postJson(route('admin.owner-signature.store'), ['signature_data_url' => 'data:image/jpeg;base64,'.base64_encode('fake')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signature_data_url');

        $this->actingAs($superAdmin)
            ->postJson(route('admin.owner-signature.store'), ['signature_data_url' => 'data:image/png;base64,'.base64_encode('not-a-png')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signature_data_url');

        // Too small PNG (10x10) rejected
        $tinyPng = $this->makeValidSignatureDataUrl(10, 10);
        $this->actingAs($superAdmin)
            ->postJson(route('admin.owner-signature.store'), ['signature_data_url' => $tinyPng])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signature_data_url');

        // Kondisi bawaan: kosong (siap tinta basah) hingga super_admin menyimpan PNG permanen
        $service = app(OwnerSignatureService::class);
        $this->assertNull($service->resolveDataUri());
        $this->assertFalse($service->hasCustomSignature());

        $this->actingAs($superAdmin)
            ->postJson(route('admin.owner-signature.store'), ['signature_data_url' => $validPng])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertTrue($service->hasCustomSignature());
        Storage::disk('local')->assertExists(OwnerSignatureService::STORAGE_PATH);
        $this->assertSame($validPng, $service->resolveDataUri());

        $this->actingAs($superAdmin)
            ->deleteJson(route('admin.owner-signature.destroy'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertFalse($service->hasCustomSignature());
        $this->assertNull($service->resolveDataUri());
    }

    public function test_pdf_and_web_print_embed_owner_signature_once_on_final_docs_and_keep_hospital_column_empty(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Signature Test', 'nota_code' => 'RSTT', 'is_active' => true]);
        $cust = User::factory()->customer($rs->id)->create();
        $ingredient = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'is_active' => true]);

        $customSigUri = $this->makeValidSignatureDataUrl(140, 48);
        $jsEscapedSigUri = str_replace('/', '\\/', $customSigUri);
        $jsEscapedSaveUrl = str_replace('/', '\\/', route('admin.owner-signature.store'));
        $service = app(OwnerSignatureService::class);

        $finalInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0777',
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-28',
            'due_date' => '2027-01-27',
            'payment_term_days' => 30,
            'nota_count' => 1,
            'total_amount' => 22770,
            'adjustment_amount' => 0,
            'status' => 'issued',
            'created_by' => $superAdmin->id,
        ]);

        $draftInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0778',
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-29',
            'due_date' => '2027-01-28',
            'payment_term_days' => 30,
            'nota_count' => 0,
            'total_amount' => 0,
            'adjustment_amount' => 0,
            'status' => 'draft',
            'created_by' => $superAdmin->id,
        ]);

        $finalOrder = SupplyOrder::query()->create([
            'order_number' => 'PO-071226-RSTT',
            'nota_number' => '071226-RSTT',
            'customer_id' => $rs->id,
            'monthly_invoice_id' => $finalInvoice->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-20',
            'delivery_date' => '2026-12-21',
            'delivered_at' => '2026-12-21 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 22770,
            'total_cost_amount' => 18000,
            'created_by' => $superAdmin->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $finalOrder->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Wortel',
            'unit' => 'kg',
            'quantity' => 1.035,
            'delivered_quantity' => 1.035,
            'unit_sell_price' => 22000,
            'subtotal_sell' => 22770,
            'unit_cost_snapshot' => 18000,
            'subtotal_cost' => 18630,
        ]);

        $draftOrder = SupplyOrder::query()->create([
            'order_number' => 'PO-081226-RSTT',
            'nota_number' => '081226-RSTT',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-22',
            'delivery_date' => '2026-12-23',
            'status' => 'confirmed',
            'total_sell_amount' => 22000,
            'created_by' => $superAdmin->id,
        ]);

        // 0. Kondisi bawaan (belum ada TTD tersimpan): PDF final & web print kosong (0 sign-img) di kolom Iwan maupun RS, namun memuat 1 kop logo base64
        $this->assertNull($service->resolveDataUri());
        $defaultNotaHtml = view('pdf.ptmas-nota', [
            'draft' => false,
            'version' => null,
            'internal' => true,
            'order' => $finalOrder->load(['customer', 'items.ingredient']),
            'showPrices' => true,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $service->resolveDataUri(),
        ])->render();
        $this->assertOwnerSignatureCount(0, $defaultNotaHtml);
        $this->assertOfficialPdfKop($defaultNotaHtml);
        $this->assertEmptyHospitalSignLine($defaultNotaHtml, $rs->name);

        $finalInvoice->load(['customer', 'supplyOrders.items.ingredient', 'supplyOrders.intake']);
        $defaultInvoiceHtml = view('pdf.ptmas-invoice', [
            'invoice' => $finalInvoice,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $service->resolveDataUri(),
        ])->render();
        $this->assertOwnerSignatureCount(0, $defaultInvoiceHtml);
        $this->assertOfficialPdfKop($defaultInvoiceHtml);
        $this->assertEmptyHospitalSignLine($defaultInvoiceHtml, $rs->name);

        foreach ([$admin, $cust] as $viewer) {
            $notaPrintRes = $this->actingAs($viewer)->get(route('supply-orders.nota-print', $finalOrder))
                ->assertOk()
                ->assertDontSee('data:image/png;base64,', false);
            $this->assertOfficialWebKop($notaPrintRes->getContent());
            $this->assertEmptyHospitalWebSigner($notaPrintRes->getContent(), $rs->name);
        }
        $invoicePrintRes = $this->actingAs($superAdmin)->get(route('monthly-invoices.print', $finalInvoice))
            ->assertOk()
            ->assertDontSee('data:image/png;base64,', false)
            ->assertSee('Hapus TTD Permanen');
        $this->assertOfficialWebKop($invoicePrintRes->getContent());
        $this->assertEmptyHospitalWebSigner($invoicePrintRes->getContent(), $rs->name);

        // Simpan TTD pemilik via endpoint super_admin
        $this->actingAs($superAdmin)
            ->postJson(route('admin.owner-signature.store'), ['signature_data_url' => $customSigUri])
            ->assertOk()
            ->assertJson(['ok' => true]);
        $resolvedAfterSave = $service->resolveDataUri();
        $this->assertSame($customSigUri, $resolvedAfterSave);

        // 1. TC-R5-NOTA-001: Final Nota PDF template renders owner sig ONCE & leaves RS empty
        $notaFinalHtml = view('pdf.ptmas-nota', [
            'draft' => false,
            'version' => null,
            'internal' => true,
            'order' => $finalOrder->load(['customer', 'items.ingredient']),
            'showPrices' => true,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOwnerSignatureCount(1, $notaFinalHtml);
        $this->assertOfficialPdfKop($notaFinalHtml);
        $this->assertEmptyHospitalSignLine($notaFinalHtml, $rs->name);
        $this->assertStringContainsString('src="'.$customSigUri.'"', $notaFinalHtml);

        // Actual PDF stream succeeds for admin & customer
        $this->actingAs($admin)->get(route('supply-orders.nota-pdf', $finalOrder))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($cust)->get(route('supply-orders.nota-pdf', $finalOrder))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // 2. TC-R5-NOTA-002: Draft Nota has NO owner signature, keeps empty 2-column signature block when showing prices
        $notaDraftHtml = view('pdf.ptmas-nota', [
            'draft' => true,
            'version' => 1,
            'internal' => true,
            'order' => $draftOrder->load(['customer', 'items.ingredient']),
            'showPrices' => true,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOwnerSignatureCount(0, $notaDraftHtml);
        $this->assertOfficialPdfKop($notaDraftHtml);
        $this->assertStringContainsString('Nilai mengikuti PO terakhir yang disetujui. Unduh ulang setelah revisi. Tagihan mengikuti nota final berdasarkan realisasi.', $notaDraftHtml);
        $this->assertStringContainsString('<table class="sign-table">', $notaDraftHtml);
        $this->assertStringContainsString('Iwan', $notaDraftHtml);
        $this->assertEmptyHospitalSignLine($notaDraftHtml, $rs->name);

        // Draft Surat Jalan Gudang: 0 prices, 0 owner signature images, no signature table
        $draftSuratJalanHtml = view('pdf.ptmas-nota', [
            'draft' => true,
            'version' => 1,
            'internal' => true,
            'order' => $draftOrder->load(['customer', 'items.ingredient']),
            'showPrices' => false,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOwnerSignatureCount(0, $draftSuratJalanHtml);
        $this->assertOfficialPdfKop($draftSuratJalanHtml);
        $this->assertStringNotContainsString('Harga Kontrak', $draftSuratJalanHtml);
        $this->assertStringNotContainsString('22.000', $draftSuratJalanHtml);
        $this->assertStringNotContainsString('<table class="sign-table">', $draftSuratJalanHtml);

        // Nota Customer PDF (internal = false) memuat kop resmi dan garis RS kosong
        $customerNotaHtml = view('pdf.ptmas-nota', [
            'draft' => false,
            'version' => null,
            'internal' => false,
            'order' => $finalOrder->load(['customer', 'items.ingredient']),
            'showPrices' => true,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOfficialPdfKop($customerNotaHtml);
        $this->assertEmptyHospitalSignLine($customerNotaHtml, $rs->name);
        $this->assertOwnerSignatureCount(1, $customerNotaHtml);

        // 3. TC-R5-NOTA-003: Gudang final Surat Jalan embeds saved owner signature read-only with 0 prices & 0 interactive controls
        $suratJalanHtml = view('pdf.ptmas-nota', [
            'draft' => false,
            'version' => null,
            'internal' => true,
            'order' => $finalOrder->load(['customer', 'items.ingredient']),
            'showPrices' => false,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOwnerSignatureCount(1, $suratJalanHtml);
        $this->assertStringContainsString('src="'.$customSigUri.'"', $suratJalanHtml);
        $this->assertOfficialPdfKop($suratJalanHtml);
        $this->assertEmptyHospitalSignLine($suratJalanHtml, $rs->name);
        $this->assertStringNotContainsString('Harga Kontrak', $suratJalanHtml);
        $this->assertStringNotContainsString('TOTAL NOTA', $suratJalanHtml);
        $this->assertStringNotContainsString('22.000', $suratJalanHtml);

        $this->actingAs($gudang)->get(route('supply-orders.nota-pdf', $finalOrder))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $gudangFinalPrint = $this->actingAs($gudang)->get(route('supply-orders.nota-print', $finalOrder))
            ->assertOk()
            ->assertSee('SURAT JALAN / PACKING LIST GUDANG')
            ->assertSee('alt="Tanda tangan Iwan"', false)
            ->assertSee('src="'.$customSigUri.'"', false)
            ->assertDontSee('signatureCanvas', false)
            ->assertDontSee('digitalSignatureApp', false)
            ->assertDontSee('Ttd Iwan')
            ->assertDontSee('Harga Kontrak')
            ->assertDontSee('TOTAL NOTA')
            ->assertDontSee('22.000');
        $this->assertSame(1, substr_count($gudangFinalPrint->getContent(), 'alt="Tanda tangan Iwan"'));

        // Draft Surat Jalan via controller tetap 0 TTD pemilik
        $this->actingAs($gudang)->get(route('supply-orders.nota-print', $draftOrder))
            ->assertOk()
            ->assertDontSee('alt="Tanda tangan Iwan"', false)
            ->assertDontSee($customSigUri, false);

        // 4. TC-R5-NOTA-004: Final Invoice PDF & Draft Invoice PDF
        $finalInvoice->load(['customer', 'supplyOrders.items.ingredient', 'supplyOrders.intake']);
        $invoiceFinalHtml = view('pdf.ptmas-invoice', [
            'invoice' => $finalInvoice,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOwnerSignatureCount(1, $invoiceFinalHtml);
        $this->assertOfficialPdfKop($invoiceFinalHtml);
        $this->assertEmptyHospitalSignLine($invoiceFinalHtml, $rs->name);
        $this->assertStringContainsString('src="'.$customSigUri.'"', $invoiceFinalHtml);

        $this->actingAs($admin)->get(route('monthly-invoices.pdf', $finalInvoice))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($cust)->get(route('monthly-invoices.pdf', $finalInvoice))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $draftInvoice->load(['customer', 'supplyOrders.items.ingredient', 'supplyOrders.intake']);
        $invoiceDraftHtml = view('pdf.ptmas-invoice', [
            'invoice' => $draftInvoice,
            'printedAt' => now(),
            'ownerSignatureDataUri' => null,
        ])->render();
        $this->assertOwnerSignatureCount(0, $invoiceDraftHtml);
        $this->assertOfficialPdfKop($invoiceDraftHtml);
        $this->assertEmptyHospitalSignLine($invoiceDraftHtml, $rs->name);

        // 5. TC-R5-NOTA-005: Period Invoice (draft banner hides sig; pure final period embeds sig ONCE)
        $mixedDataset = app(MonthlyInvoiceExportService::class)
            ->buildPeriodInvoiceDataset($rs->id, '2026-12');
        $this->assertTrue($mixedDataset['summary']['is_draft_banner']);
        $mixedPeriodHtml = view('pdf.ptmas-period-invoice', [
            'dataset' => $mixedDataset,
            'ownerSignatureDataUri' => null,
        ])->render();
        $this->assertOwnerSignatureCount(0, $mixedPeriodHtml);
        $this->assertOfficialPdfKop($mixedPeriodHtml);
        $this->assertEmptyHospitalSignLine($mixedPeriodHtml, $rs->name);
        $this->assertStringContainsString('REKAP TAGIHAN PERIODE (SEBAGIAN FINAL) — HANYA NOTA FINAL', $mixedPeriodHtml);
        $this->assertStringNotContainsString('REKAP TAGIHAN PERIODE (REKAP TAGIHAN PERIODE', $mixedPeriodHtml);
        $this->assertStringNotContainsString('((', $mixedPeriodHtml);

        $mixedPeriodPrintRes = $this->actingAs($superAdmin)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
        ]))->assertOk();
        $mixedPeriodPrintBody = (string) preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $mixedPeriodPrintRes->getContent());
        $this->assertStringContainsString('REKAP TAGIHAN PERIODE (SEBAGIAN FINAL) — HANYA NOTA FINAL', $mixedPeriodPrintBody);
        $this->assertStringNotContainsString('REKAP TAGIHAN PERIODE (REKAP TAGIHAN PERIODE', $mixedPeriodPrintBody);
        $this->assertStringNotContainsString('((', $mixedPeriodPrintBody);

        // Kondisi Belum Ada Nota Final: banner tidak boleh mengulang label atau kurung bersarang
        $emptyPeriodRs = Customer::factory()->create(['name' => 'RS Kosong Banner', 'nota_code' => 'RKSB', 'is_active' => true]);
        $emptyDataset = app(MonthlyInvoiceExportService::class)->buildPeriodInvoiceDataset($emptyPeriodRs->id, '2026-12');
        $this->assertTrue($emptyDataset['summary']['is_draft_banner']);
        $this->assertSame('Belum Ada Nota Final', $emptyDataset['summary']['document_status_label']);
        $emptyPeriodPdfHtml = view('pdf.ptmas-period-invoice', [
            'dataset' => $emptyDataset,
            'ownerSignatureDataUri' => null,
        ])->render();
        $this->assertStringContainsString('REKAP TAGIHAN PERIODE · BELUM ADA NOTA FINAL — HANYA NOTA FINAL', $emptyPeriodPdfHtml);
        $this->assertStringNotContainsString('REKAP TAGIHAN PERIODE (REKAP TAGIHAN PERIODE', $emptyPeriodPdfHtml);
        $this->assertStringNotContainsString('((', $emptyPeriodPdfHtml);
        $emptyPeriodPrintRes = $this->actingAs($superAdmin)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $emptyPeriodRs->id,
            'billing_period' => '2026-12',
        ]))->assertOk();
        $emptyPeriodPrintBody = (string) preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $emptyPeriodPrintRes->getContent());
        $this->assertStringContainsString('REKAP TAGIHAN PERIODE · BELUM ADA NOTA FINAL — HANYA NOTA FINAL', $emptyPeriodPrintBody);
        $this->assertStringNotContainsString('REKAP TAGIHAN PERIODE (REKAP TAGIHAN PERIODE', $emptyPeriodPrintBody);
        $this->assertStringNotContainsString('((', $emptyPeriodPrintBody);

        // Kondisi Draf / Siap Tagih: banner bersih tanpa kurung bersarang
        $readyDataset = $mixedDataset;
        $readyDataset['summary']['document_status_label'] = 'Rekap Tagihan Periode (Draf / Siap Tagih)';
        $readyPeriodPdfHtml = view('pdf.ptmas-period-invoice', [
            'dataset' => $readyDataset,
            'ownerSignatureDataUri' => null,
        ])->render();
        $this->assertStringContainsString('REKAP TAGIHAN PERIODE (DRAF / SIAP TAGIH) — HANYA NOTA FINAL', $readyPeriodPdfHtml);
        $this->assertStringNotContainsString('REKAP TAGIHAN PERIODE (REKAP TAGIHAN PERIODE', $readyPeriodPdfHtml);
        $this->assertStringNotContainsString('((', $readyPeriodPdfHtml);

        $draftInvoice->delete();
        $finalDataset = app(MonthlyInvoiceExportService::class)
            ->buildPeriodInvoiceDataset($rs->id, '2026-12');
        $this->assertFalse($finalDataset['summary']['is_draft_banner']);
        $periodHtml = view('pdf.ptmas-period-invoice', [
            'dataset' => $finalDataset,
            'ownerSignatureDataUri' => $resolvedAfterSave,
        ])->render();
        $this->assertOwnerSignatureCount(1, $periodHtml);
        $this->assertOfficialPdfKop($periodHtml);
        $this->assertEmptyHospitalSignLine($periodHtml, $rs->name);
        $this->assertStringContainsString('src="'.$customSigUri.'"', $periodHtml);

        // Rekap PO & Daftar Harga PDF ikut memakai kop resmi berbasis config/mitra.php
        $poRecapHtml = view('pdf.ptmas-po-recap', [
            'dataset' => app(MonthlyInvoiceExportService::class)->buildPeriodPoRecapDataset($rs->id, '2026-12'),
        ])->render();
        $this->assertOfficialPdfKop($poRecapHtml);
        $this->assertOwnerSignatureCount(0, $poRecapHtml);

        $pricePeriodHtml = view('pdf.price-period', [
            'period' => (object) ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
            'customer' => $rs,
            'monthLabel' => 'Desember 2026',
            'prices' => [['name' => 'Wortel', 'unit' => 'kg', 'price' => 22000]],
        ])->render();
        $this->assertOfficialPdfKop($pricePeriodHtml);
        $this->assertOwnerSignatureCount(0, $pricePeriodHtml);

        // Web print tetap persisten setelah reload bagi super_admin, admin, dan customer
        $periodPrintRes = $this->actingAs($superAdmin)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
        ]))
            ->assertOk()
            ->assertSee($jsEscapedSigUri, false)
            ->assertSee('Simpan Permanen (TTD Pemilik)')
            ->assertSee('Hapus TTD Permanen');
        $this->assertOfficialWebKop($periodPrintRes->getContent());
        $this->assertEmptyHospitalWebSigner($periodPrintRes->getContent(), $rs->name);

        $this->actingAs($superAdmin)->get(route('supply-orders.nota-print', $finalOrder))
            ->assertOk()
            ->assertSee($jsEscapedSigUri, false)
            ->assertSee('Simpan Permanen (TTD Pemilik)')
            ->assertSee('Hapus TTD Permanen')
            ->assertSee($jsEscapedSaveUrl, false);
        $this->actingAs($admin)->get(route('supply-orders.nota-print', $finalOrder))
            ->assertOk()
            ->assertSee($jsEscapedSigUri, false)
            ->assertDontSee($jsEscapedSaveUrl, false);
        $this->actingAs($cust)->get(route('supply-orders.nota-print', $finalOrder))
            ->assertOk()
            ->assertSee($jsEscapedSigUri, false)
            ->assertDontSee($jsEscapedSaveUrl, false);

        // 6. Setelah DELETE /admin/owner-signature -> kembali 0 <img> (kosong bersih)
        $this->actingAs($superAdmin)
            ->deleteJson(route('admin.owner-signature.destroy'))
            ->assertOk()
            ->assertJson(['ok' => true]);
        $this->assertNull($service->resolveDataUri());

        $notaAfterDeleteHtml = view('pdf.ptmas-nota', [
            'draft' => false,
            'version' => null,
            'internal' => true,
            'order' => $finalOrder->load(['customer', 'items.ingredient']),
            'showPrices' => true,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $service->resolveDataUri(),
        ])->render();
        $this->assertOwnerSignatureCount(0, $notaAfterDeleteHtml);

        $invoiceAfterDeleteHtml = view('pdf.ptmas-invoice', [
            'invoice' => $finalInvoice,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $service->resolveDataUri(),
        ])->render();
        $this->assertOwnerSignatureCount(0, $invoiceAfterDeleteHtml);

        $periodAfterDeleteHtml = view('pdf.ptmas-period-invoice', [
            'dataset' => $finalDataset,
            'ownerSignatureDataUri' => $service->resolveDataUri(),
        ])->render();
        $this->assertOwnerSignatureCount(0, $periodAfterDeleteHtml);

        $suratJalanAfterDeleteHtml = view('pdf.ptmas-nota', [
            'draft' => false,
            'version' => null,
            'internal' => true,
            'order' => $finalOrder->load(['customer', 'items.ingredient']),
            'showPrices' => false,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $service->resolveDataUri(),
        ])->render();
        $this->assertOwnerSignatureCount(0, $suratJalanAfterDeleteHtml);

        $this->actingAs($gudang)->get(route('supply-orders.nota-print', $finalOrder))
            ->assertOk()
            ->assertDontSee('alt="Tanda tangan Iwan"', false)
            ->assertDontSee($customSigUri, false);

        $this->actingAs($superAdmin)->get(route('supply-orders.nota-print', $finalOrder))
            ->assertOk()
            ->assertDontSee($jsEscapedSigUri, false);
        $this->actingAs($superAdmin)->get(route('monthly-invoices.print', $finalInvoice))
            ->assertOk()
            ->assertDontSee($jsEscapedSigUri, false);
    }

    private function assertOwnerSignatureCount(int $expected, string $html): void
    {
        $this->assertSame($expected, substr_count($html, 'class="sign-img"'));
        $this->assertSame($expected, substr_count($html, 'alt="Tanda tangan Iwan"'));
    }

    private function assertOfficialPdfKop(string $html): void
    {
        $markBytes = file_get_contents(public_path('images/logo-ptmas-mark.png'));
        $expectedMarkUri = 'data:image/png;base64,'.base64_encode((string) $markBytes);

        $this->assertSame(1, substr_count($html, 'class="kop-logo"'));
        $this->assertMatchesRegularExpression('/<img[^>]+src="data:image\/png;base64,[^"]+"[^>]+class="kop-logo"/', $html);
        $this->assertStringContainsString('src="'.$expectedMarkUri.'"', $html);
        $this->assertStringContainsString('PT. Manggala Areta Solusindo', $html);
        $this->assertStringContainsString('Ruko Griya Maharaja AR5', $html);
        $this->assertStringContainsString('+62 81 25 25 5334', $html);
        $this->assertStringContainsString('PT MAS Supply', $html);
    }

    private function assertOfficialWebKop(string $html): void
    {
        $this->assertStringContainsString('images/logo-ptmas-mark.png', $html);
        $this->assertStringContainsString('alt="Logo PT. Manggala Areta Solusindo"', $html);
        $this->assertStringContainsString('PT. Manggala Areta Solusindo', $html);
        $this->assertStringContainsString('Ruko Griya Maharaja AR5', $html);
        $this->assertStringContainsString('+62 81 25 25 5334', $html);
        $this->assertStringContainsString('PT MAS Supply', $html);
    }

    private function assertEmptyHospitalSignLine(string $html, string $hospitalName): void
    {
        $this->assertStringContainsString($hospitalName, $html);
        $this->assertStringContainsString('<div class="sign-line">( ............................................ )</div>', $html);
        $this->assertStringNotContainsString('<div class="sign-line">'.$hospitalName.'</div>', $html);
    }

    private function assertEmptyHospitalWebSigner(string $html, string $hospitalName): void
    {
        $this->assertStringContainsString($hospitalName, $html);
        $this->assertMatchesRegularExpression('/digitalSignatureApp\((?:&apos;|&#039;|\')Iwan(?:&apos;|&#039;|\'),\s*(?:&apos;|&#039;|\'){2},/', $html);
        $this->assertStringContainsString('( ............................................ )', $html);
    }

    private function makeValidSignatureDataUrl(int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        imagesavealpha($im, true);
        $bg = imagecolorallocatealpha($im, 0, 0, 0, 127);
        imagefill($im, 0, 0, $bg);
        $ink = imagecolorallocate($im, 30, 27, 75);
        imageline($im, 4, (int) ($height / 2), $width - 4, (int) ($height / 2), $ink);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return 'data:image/png;base64,'.base64_encode($bytes);
    }
}
