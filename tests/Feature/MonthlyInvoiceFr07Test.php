<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyInvoiceFr07Test extends TestCase
{
    use RefreshDatabase;

    public function test_issue_date_cannot_precede_the_last_actual_delivery_across_all_attached_notes(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['payment_term_days' => 45]);
        foreach (['2026-12-14' => null, '2026-12-10' => '2026-12-18 18:30:00'] as $schedule => $actual) {
            SupplyOrder::query()->create([
                'order_number' => 'SO-'.$schedule, 'customer_id' => $rs->id,
                'order_date' => '2026-12-09', 'delivery_date' => $schedule, 'delivered_at' => $actual,
                'status' => 'delivered', 'total_sell_amount' => 100000,
            ]);
        }

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-12',
        ])->assertSessionHasNoErrors();
        $invoice = MonthlyInvoice::sole();
        $this->get(route('monthly-invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page
            ->where('invoice.orders.0.realization_date', null)
            ->where('invoice.orders.0.scheduled_delivery_date', '2026-12-14')
            ->where('invoice.orders.1.realization_date', '2026-12-18')
            ->where('invoice.orders.1.scheduled_delivery_date', '2026-12-10')
        );
        $issue = route('monthly-invoices.issue', $invoice);
        foreach (['2026-11-01', '2026-12-17'] as $date) {
            $this->post($issue, ['issue_date' => $date])->assertSessionHasErrors('issue_date');
            $this->assertTrue($invoice->refresh()->isDraft());
            $this->assertNull($invoice->issued_at);
        }

        $this->post($issue, ['issue_date' => '2026-12-18'])->assertSessionHas('success');
        $this->assertSame('2027-02-01', $invoice->refresh()->due_date->toDateString());
    }

    public function test_zero_day_term_at_issue_survives_later_customer_changes(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $rs = Customer::factory()->create(['payment_term_days' => 30]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-TERM', 'customer_id' => $rs->id, 'order_date' => '2026-12-09',
            'delivery_date' => '2026-12-14', 'delivered_at' => '2026-12-15 10:00:00',
            'status' => 'delivered', 'total_sell_amount' => 100000,
        ]);
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-12',
        ])->assertSessionHasNoErrors();
        $invoice = MonthlyInvoice::sole();
        $rs->update(['payment_term_days' => 0]);
        $this->post(route('monthly-invoices.issue', $invoice), ['issue_date' => '2026-12-16'])->assertSessionHas('success');
        $rs->update(['payment_term_days' => 45]);
        $this->assertSame(0, $invoice->refresh()->resolvedPaymentTermDays());
        $this->assertSame('2026-12-16', $invoice->due_date->toDateString());
    }

    public function test_billing_counters_only_include_ready_notes_from_active_hospitals_in_the_requested_month(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create();
        $inactive = Customer::factory()->create(['is_active' => false]);
        foreach ([
            ['delivered_at' => '2026-12-01', 'delivery_date' => '2026-11-30'],
            ['delivery_date' => '2026-11-30'],
            ['delivery_date' => '2026-11-29'],
            ['status' => 'confirmed'],
            ['status' => 'preparing'],
            ['billing_dispute_reason' => 'Selisih berat'],
            ['customer_id' => $inactive->id],
        ] as $index => $attributes) {
            SupplyOrder::query()->create($attributes + [
                'order_number' => 'SO-COUNT-'.$index, 'customer_id' => $rs->id,
                'order_date' => '2026-11-28', 'delivery_date' => '2026-12-02',
                'status' => 'delivered', 'total_sell_amount' => 100000,
            ]);
        }

        $this->actingAs($admin)->get('/supply-orders')->assertInertia(fn (Assert $page) => $page->where('stats.unbilled_nota', 1));
        $this->get('/admin/margin?period=2026-11')->assertInertia(fn (Assert $page) => $page->where('summary.unbilled_notas', 2));
        $this->get('/admin/margin?period=2026-12')->assertInertia(fn (Assert $page) => $page->where('summary.unbilled_notas', 1));
        $this->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-12',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, MonthlyInvoice::sole()->nota_count);
        $this->get('/supply-orders')->assertInertia(fn (Assert $page) => $page->where('stats.unbilled_nota', 0));
    }

    public function test_selection_classifies_all_nota_states_and_prevents_empty_invoice(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['payment_term_days' => 30]);
        $otherRs = Customer::factory()->create();

        $existingInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202602-0001',
            'customer_id' => $rs->id,
            'billing_period' => '2026-02',
            'issue_date' => '2026-02-10',
            'due_date' => '2026-03-12',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 100000,
            'nota_count' => 1,
            'created_by' => $admin->id,
        ]);

        SupplyOrder::query()->create([
            'order_number' => 'SO-CANCEL', 'nota_number' => 'NT-CANCEL', 'customer_id' => $rs->id,
            'order_date' => '2026-02-01', 'delivery_date' => '2026-02-05', 'status' => 'cancelled', 'total_sell_amount' => 50000,
        ]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-BILLED', 'nota_number' => 'NT-BILLED', 'customer_id' => $rs->id,
            'order_date' => '2026-02-01', 'delivery_date' => '2026-02-06', 'status' => 'delivered',
            'monthly_invoice_id' => $existingInvoice->id, 'total_sell_amount' => 100000,
        ]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-DISPUTE', 'nota_number' => 'NT-DISPUTE', 'customer_id' => $rs->id,
            'order_date' => '2026-02-02', 'delivery_date' => '2026-02-07', 'status' => 'delivered',
            'billing_dispute_reason' => 'Selisih qty retur 2 kg', 'total_sell_amount' => 200000,
        ]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-CONF', 'nota_number' => 'NT-CONF', 'customer_id' => $rs->id,
            'order_date' => '2026-02-03', 'delivery_date' => '2026-02-08', 'status' => 'confirmed', 'total_sell_amount' => 300000,
        ]);

        // Tidak ada nota eligible -> generate tidak boleh membuat invoice kosong
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id,
            'billing_period' => '2026-02',
        ])->assertSessionHas('warning');
        $this->assertSame(1, MonthlyInvoice::query()->count());

        // Tambah 1 nota eligible + 1 nota RS lain (tidak boleh ikut)
        $eligible = SupplyOrder::query()->create([
            'order_number' => 'SO-OK', 'nota_number' => 'NT-OK', 'customer_id' => $rs->id,
            'order_date' => '2026-02-04', 'delivery_date' => '2026-02-09', 'status' => 'delivered', 'total_sell_amount' => 450000,
        ]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-OTHER', 'nota_number' => 'NT-OTHER', 'customer_id' => $otherRs->id,
            'order_date' => '2026-02-04', 'delivery_date' => '2026-02-09', 'status' => 'delivered', 'total_sell_amount' => 999999,
        ]);

        $this->actingAs($admin)
            ->get(route('monthly-invoices.index', ['customer_id' => $rs->id, 'billing_period' => '2026-02']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MonthlyInvoices/Index')
                ->where('selection.eligible_count', 1)
                ->where('selection.eligible_total', 450000)
                ->where('selection.cancelled_count', 1)
                ->where('selection.already_billed_count', 1)
                ->where('selection.disputed_count', 1)
                ->where('selection.not_delivered_count', 1)
                ->where('selection.orders.3.reason', 'Pesanan masih berstatus Siap Disiapkan, belum berstatus Terkirim.')
                ->where('selection.orders.4.id', $eligible->id)
            );
    }

    public function test_draft_refresh_multi_period_prices_dispute_block_and_drill_down_links(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['payment_term_days' => 14]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam', 'unit' => 'kg', 'standard_price' => 30000, 'selling_price' => 40000]);

        $janPeriodId = DB::table('price_periods')->insertGetId([
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            'prices' => json_encode([$ayam->id => ['name' => 'Ayam', 'unit' => 'kg', 'price' => 40000]]),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $febPeriodId = DB::table('price_periods')->insertGetId([
            'starts_on' => '2026-02-01',
            'ends_on' => '2026-02-28',
            'prices' => json_encode([$ayam->id => ['name' => 'Ayam', 'unit' => 'kg', 'price' => 44000]]),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $intake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'pdf',
            'status' => 'approved',
            'external_po_number' => 'PO-JAN-31',
        ]);

        // UAT-02: PO 31 Jan kirim 1 Feb mempertahankan harga Januari (40.000)
        $orderJanPrice = SupplyOrder::query()->create([
            'order_number' => 'SO-JAN-PRICE', 'nota_number' => 'NT-JAN-PRICE',
            'customer_id' => $rs->id, 'intake_id' => $intake->id, 'external_po_number' => 'PO-JAN-31',
            'order_date' => '2026-01-31', 'delivery_date' => '2026-02-01', 'status' => 'delivered',
            'total_sell_amount' => 400000, 'total_cost_amount' => 300000,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderJanPrice->id, 'price_period_id' => $janPeriodId, 'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam', 'unit' => 'kg', 'quantity' => 10, 'delivered_quantity' => 10,
            'unit_sell_price' => 40000, 'unit_cost_price' => 30000, 'subtotal_sell' => 400000, 'subtotal_cost' => 300000,
        ]);

        // PO 2 Feb kirim 3 Feb memakai harga Februari (44.000)
        $orderFebPrice = SupplyOrder::query()->create([
            'order_number' => 'SO-FEB-PRICE', 'nota_number' => 'NT-FEB-PRICE',
            'customer_id' => $rs->id, 'order_date' => '2026-02-02', 'delivery_date' => '2026-02-03', 'status' => 'delivered',
            'total_sell_amount' => 440000, 'total_cost_amount' => 300000,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderFebPrice->id, 'price_period_id' => $febPeriodId, 'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam', 'unit' => 'kg', 'quantity' => 10, 'delivered_quantity' => 10,
            'unit_sell_price' => 44000, 'unit_cost_price' => 30000, 'subtotal_sell' => 440000, 'subtotal_cost' => 300000,
        ]);

        // Rekap -> draf memuat 2 nota dengan total 840.000 (harga tiap periode dipertahankan)
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-02',
        ])->assertRedirect();

        $draft = MonthlyInvoice::query()->sole();
        $this->assertSame(MonthlyInvoice::STATUS_DRAFT, $draft->status);
        $this->assertSame(2, $draft->nota_count);
        $this->assertEquals(840000.0, (float) $draft->total_amount);

        // Rekap ulang tanpa nota baru tidak menggandakan nota atau membuat draf baru
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-02',
        ])->assertSessionHas('warning');
        $this->assertSame(1, MonthlyInvoice::query()->count());

        // Tandai 1 nota berselisih saat masih di dalam draf -> penerbitan wajib ditolak
        $this->actingAs($admin)->patch(route('supply-orders.billing-dispute', $orderFebPrice), [
            'billing_dispute_reason' => 'Timbangan RS berbeda 0,5 kg',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.issue', $draft))
            ->assertSessionHasErrors('invoice');
        $this->assertSame(MonthlyInvoice::STATUS_DRAFT, $draft->refresh()->status);

        // Tambah 1 nota baru, refresh draf -> nota berselisih dilepas, nota baru masuk
        $orderNew = SupplyOrder::query()->create([
            'order_number' => 'SO-FEB-NEW', 'nota_number' => 'NT-FEB-NEW',
            'customer_id' => $rs->id, 'order_date' => '2026-02-05', 'delivery_date' => '2026-02-06', 'status' => 'delivered',
            'total_sell_amount' => 100000, 'total_cost_amount' => 70000,
        ]);

        $this->actingAs($admin)->post(route('monthly-invoices.refresh-draft', $draft))
            ->assertSessionHas('success');

        $draft->refresh();
        $this->assertSame(2, $draft->nota_count);
        $this->assertEquals(500000.0, (float) $draft->total_amount);
        $this->assertNull($orderFebPrice->refresh()->monthly_invoice_id);
        $this->assertSame($draft->id, $orderNew->refresh()->monthly_invoice_id);

        // Drill-down US-08 ke order, nota PDF, dan sumber intake PO + periode harga
        $this->actingAs($admin)
            ->get(route('monthly-invoices.show', $draft))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MonthlyInvoices/Show')
                ->where('invoice.orders.0.order_url', route('supply-orders.show', $orderJanPrice))
                ->where('invoice.orders.0.nota_pdf_url', route('supply-orders.nota-pdf', $orderJanPrice))
                ->where('invoice.orders.0.intake_url', route('order-intakes.review', $intake))
                ->where('invoice.orders.0.price_period_labels.0', '2026-01-01 s.d. 2026-01-31')
            );
    }

    public function test_duplicate_deduction_with_new_operation_id_keeps_original_corrected_total(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $invoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202602-0040', 'customer_id' => Customer::factory()->create()->id,
            'billing_period' => '2026-02', 'issue_date' => '2026-02-10', 'due_date' => '2026-03-12',
            'status' => MonthlyInvoice::STATUS_DRAFT, 'total_amount' => 161000, 'nota_count' => 1, 'created_by' => $owner->id,
        ]);
        $url = route('monthly-invoices.corrections.store', $invoice);
        $payload = ['delta_amount' => -10000, 'reason' => 'Retur bahan'];
        $this->actingAs($owner)->post($url, $payload + ['operation_id' => 'retur-1'])->assertSessionHas('success');
        $this->post($url, $payload + ['operation_id' => 'retur-2'])->assertSessionHasErrors('reason');
        $this->assertSame(151000.0, (float) $invoice->refresh()->total_amount);
    }

    public function test_issue_sent_overdue_corrections_proof_mismatch_and_paid_lifecycle(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 2, 28)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['payment_term_days' => 10]);
        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-LIFE-01', 'nota_number' => 'NT-LIFE-01', 'customer_id' => $rs->id,
            'order_date' => '2026-02-20', 'delivery_date' => '2026-02-21', 'status' => 'delivered',
            'total_sell_amount' => 1000000, 'total_cost_amount' => 800000,
        ]);

        // 1. Draf tidak dihitung sebagai piutang
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-02',
        ])->assertRedirect();
        $invoice = MonthlyInvoice::query()->sole();

        $this->actingAs($admin)->get(route('monthly-invoices.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('billingSummary.draft_count', 1)
                ->where('billingSummary.receivable_count', 0)
                ->where('billingSummary.receivable_total', 0)
            );

        // 2. Terbitkan -> piutang timbul 1x, due_date = issue_date + 10 hari
        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-02-28',
        ])->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame(MonthlyInvoice::STATUS_ISSUED, $invoice->status);
        $this->assertSame('2026-03-10', $invoice->due_date->toDateString());
        $this->assertSame(10, $invoice->payment_term_days);
        $this->assertSame($admin->id, $invoice->issued_by);

        // 3. Unduh PDF tidak mengubah status ke Terkirim
        $this->actingAs($admin)->get(route('monthly-invoices.pdf', $invoice))->assertOk();
        $this->assertSame(MonthlyInvoice::STATUS_ISSUED, $invoice->refresh()->status);

        // 4. Tandai Terkirim (idempoten)
        $this->actingAs($admin)->post(route('monthly-invoices.mark-sent', $invoice), [
            'sent_note' => 'Dikirim via WA ke keuangan RS',
        ])->assertSessionHas('success');
        $firstSentAt = $invoice->refresh()->sent_at;
        $this->assertSame(MonthlyInvoice::STATUS_SENT, $invoice->status);

        $this->travel(1)->day();
        $this->actingAs($admin)->post(route('monthly-invoices.mark-sent', $invoice))
            ->assertSessionHas('info');
        $this->assertTrue($firstSentAt->equalTo($invoice->refresh()->sent_at));

        // 5. Koreksi pasca-terbit (-50.000) tidak mengubah nilai nota asli dan mencatat audit
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => -50000,
            'reason' => 'Potongan klaim sayur layu yang disetujui',
            'operation_id' => 'life-corr-1',
        ])->assertSessionHas('success');

        $invoice->refresh();
        $this->assertEquals(-50000.0, (float) $invoice->adjustment_amount);
        $this->assertEquals(950000.0, (float) $invoice->total_amount);
        $this->assertEquals(1000000.0, (float) $order->refresh()->total_sell_amount);

        // 6. Lewat jatuh tempo -> flag overdue aktif tanpa mengubah total tagihan
        $this->travelTo(now()->setDate(2026, 3, 15)->startOfDay());
        $this->actingAs($admin)->get(route('monthly-invoices.show', $invoice))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('invoice.is_overdue', true)
                ->where('invoice.overdue_days', 5)
                ->where('invoice.total_amount', 950000)
            );

        // 7. Unggah bukti saja -> file tersimpan privat, status TETAP sent (belum lunas), tampil di filter awaiting_verification
        $proofFile = UploadedFile::fake()->create('bukti-transfer.pdf', 120, 'application/pdf');
        $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $invoice), [
            'payment_proof' => $proofFile,
        ])->assertSessionHas('info');

        $invoice->refresh();
        $this->assertSame(MonthlyInvoice::STATUS_SENT, $invoice->status);
        $this->assertNotNull($invoice->payment_proof_path);
        Storage::disk('local')->assertExists($invoice->payment_proof_path);
        $this->actingAs($admin)->get(route('monthly-invoices.payment-proof', $invoice))->assertOk();

        $this->actingAs($admin)->get(route('monthly-invoices.index', ['status' => 'awaiting_verification']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'awaiting_verification')
                ->where('billingSummary.awaiting_verification_count', 1)
                ->where('billingSummary.awaiting_verification_total', 950000)
                ->has('invoices', 1)
                ->where('invoices.0.id', $invoice->id)
                ->where('invoices.0.awaiting_payment_verification', true)
                ->where('invoices.0.has_payment_mismatch', false)
            );

        // 8. Nominal bayar tidak cocok -> status tetap belum lunas + catat payment_check_note & audit & muncul di ringkasan/daftar
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
            'paid_date' => '2026-03-15',
            'paid_amount' => 900000,
            'payment_reference' => 'TRF-SALAH-01',
        ])->assertSessionHas('warning');

        $invoice->refresh();
        $this->assertSame(MonthlyInvoice::STATUS_SENT, $invoice->status);
        $this->assertNotNull($invoice->payment_check_note);

        $this->actingAs($admin)->get(route('monthly-invoices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('billingSummary.payment_mismatch_count', 1)
                ->where('invoices.0.has_payment_mismatch', true)
                ->where('invoices.0.payment_check_note', $invoice->payment_check_note)
            );

        // 9. Nominal cocok -> Lunas, piutang berkurang 1x, koreksi ditolak setelah lunas
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
            'paid_date' => '2026-03-15',
            'paid_amount' => 950000,
            'payment_reference' => 'TRF-OK-01',
        ])->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame(MonthlyInvoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(950000.0, (float) $invoice->paid_amount);
        $this->assertNull($invoice->payment_check_note);
        $this->assertFalse($invoice->isOverdue());

        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => 10000,
            'reason' => 'Coba ubah setelah lunas',
            'operation_id' => 'life-corr-after-paid',
        ])->assertSessionHasErrors('invoice');

        // Pengulangan pelunasan bersifat idempoten
        $this->travel(1)->day();
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
            'paid_date' => '2026-03-16',
            'paid_amount' => 950000,
        ])->assertSessionHas('info');

        $this->actingAs($admin)->get(route('monthly-invoices.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('billingSummary.receivable_count', 0)
                ->where('billingSummary.overdue_count', 0)
                ->where('billingSummary.paid_count', 1)
                ->where('billingSummary.paid_total', 950000)
            );
    }

    public function test_role_isolation_blocks_gudang_and_hides_drafts_and_private_proofs_from_customers(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create();
        $rsB = Customer::factory()->create();
        $userA = User::factory()->customer($rsA->id)->create();
        $userB = User::factory()->customer($rsB->id)->create();

        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-ISO-A', 'nota_number' => 'NT-ISO-A', 'customer_id' => $rsA->id,
            'order_date' => '2026-02-01', 'delivery_date' => '2026-02-05', 'status' => 'delivered',
            'total_sell_amount' => 300000, 'total_cost_amount' => 210000,
        ]);

        $draftA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202602-0100', 'customer_id' => $rsA->id, 'billing_period' => '2026-02',
            'issue_date' => '2026-02-10', 'due_date' => '2026-03-12', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_DRAFT, 'total_amount' => 300000, 'nota_count' => 1, 'created_by' => $admin->id,
        ]);
        $orderA->update(['monthly_invoice_id' => $draftA->id]);

        $proofPath = 'payment-proofs/secret-proof.pdf';
        Storage::disk('local')->put($proofPath, '%PDF-1.4 fake');
        $finalA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202602-0101', 'customer_id' => $rsA->id, 'billing_period' => '2026-02',
            'issue_date' => '2026-02-10', 'due_date' => '2026-02-20', 'payment_term_days' => 10,
            'status' => MonthlyInvoice::STATUS_SENT, 'total_amount' => 500000, 'nota_count' => 1,
            'payment_proof_path' => $proofPath, 'payment_proof_name' => 'secret-proof.pdf', 'created_by' => $admin->id,
        ]);

        // Gudang dilarang akses seluruh rute invoice & penanda selisih tagihan
        $this->actingAs($gudang)->get(route('monthly-invoices.index'))->assertForbidden();
        $this->actingAs($gudang)->post(route('monthly-invoices.generate'), ['customer_id' => $rsA->id, 'billing_period' => '2026-02'])->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.show', $finalA))->assertForbidden();
        $this->actingAs($gudang)->post(route('monthly-invoices.issue', $draftA))->assertForbidden();
        $this->actingAs($gudang)->post(route('monthly-invoices.mark-sent', $finalA))->assertForbidden();
        $this->actingAs($gudang)->post(route('monthly-invoices.corrections.store', $finalA), ['delta_amount' => 1000, 'reason' => 'Test'])->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.payment-proof', $finalA))->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.pdf', $finalA))->assertForbidden();
        $this->actingAs($gudang)->patch(route('supply-orders.billing-dispute', $orderA), ['billing_dispute_reason' => 'Test'])->assertForbidden();

        // RS A tidak melihat draf di dashboard, daftar order, detail order, daftar invoice, maupun PDF draf
        $this->actingAs($userA)->get(route('monthly-invoices.pdf', $draftA))->assertForbidden();
        $this->actingAs($userA)->get(route('monthly-invoices.payment-proof', $finalA))->assertForbidden();
        $this->actingAs($userA)->get(route('portal.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.unpaid_invoices_total', 500000)
                ->where('recentOrders.0.monthly_invoice_id', null)
                ->where('recentOrders.0.invoice_number', null)
            );
        $this->actingAs($userA)->get(route('portal.orders.show', $orderA))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.monthly_invoice_id', null)
                ->where('order.invoice_pdf_url', null)
            );
        $this->actingAs($userA)->get(route('portal.invoices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('invoices', 1)
                ->where('invoices.0.id', $finalA->id)
                ->where('invoices.0.awaiting_payment_verification', true)
                ->where('invoices.0.has_payment_mismatch', false)
                ->missing('invoices.0.notes')
                ->missing('invoices.0.payment_proof_url')
                ->missing('invoices.0.audit_trail')
            );

        // RS A bisa unduh PDF invoice final miliknya tanpa bocor modal/biaya; RS B tetap 403
        $pdfRes = $this->actingAs($userA)->get(route('monthly-invoices.pdf', $finalA));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
        $this->actingAs($userB)->get(route('monthly-invoices.pdf', $finalA))->assertForbidden();
    }

    public function test_review_fixes_cover_inactive_rs_realization_date_scheduler_idempotency_top_zero_and_pdf_contents(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 2, 1)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $inactiveRs = Customer::factory()->inactive()->create();
        $inactiveRsUser = User::factory()->customer($inactiveRs->id)->create();
        $inactiveInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202602-0900', 'customer_id' => $inactiveRs->id, 'billing_period' => '2026-02',
            'issue_date' => '2026-02-01', 'due_date' => '2026-02-01', 'payment_term_days' => 0,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'total_amount' => 100000, 'nota_count' => 1, 'created_by' => $admin->id,
        ]);

        // H1: RS nonaktif ditolak 403 saat unduh PDF meski akun user aktif
        $this->actingAs($inactiveRsUser)->get(route('monthly-invoices.pdf', $inactiveInvoice))->assertForbidden();

        // M3 & H3: TOP 0 hari (COD) dan bulan realisasi memakai delivered_at bila tersedia
        $rs = Customer::factory()->create(['payment_term_days' => 0]);
        $rolledOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-ROLL-01', 'nota_number' => 'NT-ROLL-01', 'customer_id' => $rs->id,
            'order_date' => '2026-01-30', 'delivery_date' => '2026-01-31',
            'delivered_at' => '2026-02-01 09:00:00', 'status' => 'delivered',
            'total_sell_amount' => 250000, 'total_cost_amount' => 175000,
        ]);

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-01',
        ])->assertSessionHas('warning');

        // H4: Scheduler command membuat draf otomatis dengan actor sistem (created_by = null) secara idempoten
        $this->artisan('ptmas:generate-monthly-invoice-drafts', ['period' => '2026-02'])
            ->assertSuccessful();
        $this->artisan('ptmas:generate-monthly-invoice-drafts', ['period' => '2026-02'])
            ->assertSuccessful();

        $draft = MonthlyInvoice::query()->where('customer_id', $rs->id)->sole();
        $this->assertNull($draft->created_by);
        $this->assertSame(MonthlyInvoice::STATUS_DRAFT, $draft->status);
        $this->assertSame(0, $draft->payment_term_days);
        $this->assertSame('2026-02-01', $draft->due_date->toDateString());
        $this->assertSame($draft->id, $rolledOrder->refresh()->monthly_invoice_id);

        // M2: refresh-draft menolak bila seluruh nota dilepas (draf tidak boleh kosong)
        $this->actingAs($admin)->patch(route('supply-orders.billing-dispute', $rolledOrder), [
            'billing_dispute_reason' => 'Cek ulang qty aktual',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.refresh-draft', $draft))
            ->assertSessionHasErrors('invoice');
        $this->assertSame($draft->id, $rolledOrder->refresh()->monthly_invoice_id);

        // Clear dispute lalu koreksi idempoten (H2) & koreksi positif kedua (audit append-only)
        $this->actingAs($admin)->patch(route('supply-orders.billing-dispute', $rolledOrder), [
            'billing_dispute_reason' => null,
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $draft), [
            'delta_amount' => 25000, 'reason' => 'Tambahan biaya kemasan dingin', 'operation_id' => 'op-dup-1',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $draft), [
            'delta_amount' => 25000, 'reason' => 'Tambahan biaya kemasan dingin', 'operation_id' => 'op-dup-1',
        ])->assertSessionHas('info');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $draft), [
            'delta_amount' => 25000, 'reason' => 'Tambahan biaya kemasan dingin', 'operation_id' => 'op-new-id',
        ])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $draft), [
            'delta_amount' => 15000, 'reason' => 'Tambahan susulan disetujui', 'operation_id' => 'op-dup-2',
        ])->assertSessionHas('success');

        $draft->refresh();
        $this->assertEquals(290000.0, (float) $draft->total_amount);
        $correctionAudits = array_values(array_filter($draft->audit_trail, static fn (array $e): bool => ($e['type'] ?? '') === 'correction'));
        $this->assertCount(2, $correctionAudits);

        // M2: refresh-draft menolak bila total menjadi negatif
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $draft), [
            'delta_amount' => -200000, 'reason' => 'Koreksi sementara besar', 'operation_id' => 'op-neg-1',
        ])->assertSessionHas('success');
        $extraOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-EXTRA-01', 'nota_number' => 'NT-EXTRA-01', 'customer_id' => $rs->id,
            'order_date' => '2026-02-01', 'delivery_date' => '2026-02-01', 'status' => 'delivered',
            'total_sell_amount' => 50000, 'total_cost_amount' => 30000,
        ]);
        $this->actingAs($admin)->post(route('monthly-invoices.refresh-draft', $draft))->assertSessionHas('success');
        $this->actingAs($admin)->patch(route('supply-orders.billing-dispute', $rolledOrder), [
            'billing_dispute_reason' => 'Tahan nota utama',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.refresh-draft', $draft))
            ->assertSessionHasErrors('invoice');
        $this->assertSame($draft->id, $rolledOrder->refresh()->monthly_invoice_id);
        $this->assertSame($draft->id, $extraOrder->refresh()->monthly_invoice_id);

        // Kembalikan koreksi & dispute lalu uji idempotensi issue, M3 overdue TOP 0, M4 status sent & paid_date <= today
        $this->actingAs($admin)->patch(route('supply-orders.billing-dispute', $rolledOrder), [
            'billing_dispute_reason' => null,
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $draft), [
            'delta_amount' => 160000, 'reason' => 'Penyesuaian kembali', 'operation_id' => 'op-pos-restore',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.issue', $draft), [
            'issue_date' => '2026-02-01', 'notes' => 'Catatan internal admin rahasia',
        ])->assertSessionHas('success');
        $firstIssuedAt = $draft->refresh()->issued_at;
        $this->travel(1)->hour();
        $this->actingAs($admin)->post(route('monthly-invoices.issue', $draft), [
            'issue_date' => '2026-01-31',
        ])->assertSessionHas('info');
        $this->assertTrue($firstIssuedAt->equalTo($draft->refresh()->issued_at));
        $this->assertSame('2026-02-01', $draft->due_date->toDateString());
        $this->assertFalse($draft->isOverdue());

        // M4: pelunasan ditolak saat masih issued & ditolak saat tanggal bayar di masa depan
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $draft), [
            'paid_date' => '2026-02-01', 'paid_amount' => $draft->total_amount,
        ])->assertSessionHasErrors('invoice');

        $this->actingAs($admin)->post(route('monthly-invoices.mark-sent', $draft))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $draft), [
            'paid_date' => '2026-02-05', 'paid_amount' => $draft->total_amount,
        ])->assertSessionHasErrors('paid_date');

        // M3: besok (2 Feb) invoice TOP 0 menjadi overdue 1 hari tanpa ubah total
        $this->travelTo(now()->setDate(2026, 2, 2)->startOfDay());
        $this->assertTrue($draft->refresh()->isOverdue());
        $this->assertSame(1, $draft->overdueDays());

        // L2: ekstensi berbahaya dengan MIME palsu ditolak & tidak meninggalkan file di disk lokal
        $badFile = UploadedFile::fake()->create('bukti.php', 10, 'application/pdf');
        $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $draft), [
            'payment_proof' => $badFile,
        ])->assertSessionHasErrors('payment_proof');
        $this->assertSame([], Storage::disk('local')->allFiles('payment-proofs'));

        // L2: normalisasi nama unduhan mengikuti ekstensi tersimpan
        $goodProof = UploadedFile::fake()->create('transfer-rs.jpg', 50, 'image/jpeg');
        $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $draft), [
            'payment_proof' => $goodProof,
        ])->assertSessionHas('info');
        $proofDownload = $this->actingAs($admin)->get(route('monthly-invoices.payment-proof', $draft));
        $proofDownload->assertOk();
        $this->assertSame('nosniff', $proofDownload->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('.jpg', (string) $proofDownload->headers->get('Content-Disposition'));

        // Anti-leak isi HTML/PDF Blade: memuat tanggal realisasi aktual (01/02/2026) tanpa bocor modal/notes/bukti
        $draft->load(['customer', 'supplyOrders.items']);
        $rendered = view('pdf.ptmas-invoice', ['invoice' => $draft, 'printedAt' => now()])->render();
        $this->assertStringContainsString('01/02/2026', $rendered);
        $this->assertStringNotContainsString('Catatan internal admin rahasia', $rendered);
        $this->assertStringNotContainsString('175000', $rendered);
        $this->assertStringNotContainsString('transfer-rs.jpg', $rendered);
    }

    public function test_payment_proof_security_headers_and_paid_invoice_proof_immutability(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 4, 10)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Proof Guard', 'payment_term_days' => 14, 'is_active' => true]);

        SupplyOrder::query()->create([
            'order_number' => 'SO-PF-01', 'nota_number' => 'NT-PF-01', 'customer_id' => $rs->id,
            'source_type' => 'portal', 'order_date' => '2026-03-10', 'delivery_date' => '2026-03-12',
            'delivered_at' => '2026-03-12 09:00:00', 'status' => 'delivered',
            'total_sell_amount' => 250000, 'total_cost_amount' => 180000, 'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-03', 'notes' => 'Catatan internal rahasia',
        ])->assertRedirect();
        $invoice = MonthlyInvoice::query()->sole();

        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-03-31',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.mark-sent', $invoice))->assertSessionHas('success');

        // 1. Bukti PDF wajib diunduh sebagai attachment + header CSP sandbox & nosniff
        $pdfProof = UploadedFile::fake()->create('bukti-transfer.pdf', 30, 'application/pdf');
        $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $invoice), [
            'payment_proof' => $pdfProof,
        ])->assertSessionHas('info');

        $pdfDownload = $this->actingAs($admin)->get(route('monthly-invoices.payment-proof', $invoice))->assertOk();
        $this->assertStringContainsString('attachment', strtolower((string) $pdfDownload->headers->get('Content-Disposition')));
        $this->assertStringContainsString('.pdf', (string) $pdfDownload->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $pdfDownload->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'; sandbox", $pdfDownload->headers->get('Content-Security-Policy'));

        // 2. Bukti gambar tetap inline dengan CSP sandbox & nosniff
        $imgProof = UploadedFile::fake()->create('bukti-transfer.png', 20, 'image/png');
        $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $invoice), [
            'payment_proof' => $imgProof,
        ])->assertSessionHas('info');

        $imgResponse = $this->actingAs($admin)->get(route('monthly-invoices.payment-proof', $invoice))->assertOk();
        $this->assertStringContainsString('inline', strtolower((string) $imgResponse->headers->get('Content-Disposition')));
        $this->assertSame('nosniff', $imgResponse->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'; sandbox", $imgResponse->headers->get('Content-Security-Policy'));

        // 3. Setelah Lunas, unggah bukti ulang ditolak 422, bukti & audit lama tidak berubah, file baru dibersihkan
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
            'paid_date' => '2026-04-10', 'paid_amount' => 250000,
        ])->assertSessionHas('success');

        $paidInvoice = $invoice->fresh();
        $originalPath = $paidInvoice->payment_proof_path;
        $originalAuditCount = count($paidInvoice->audit_trail ?? []);

        $newProof = UploadedFile::fake()->create('timpa-bukti.pdf', 25, 'application/pdf');
        $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $paidInvoice), [
            'payment_proof' => $newProof,
        ])->assertSessionHasErrors('invoice');

        $paidInvoice->refresh();
        $this->assertSame($originalPath, $paidInvoice->payment_proof_path);
        $this->assertCount($originalAuditCount, $paidInvoice->audit_trail ?? []);
        $this->assertSame([$originalPath], Storage::disk('local')->allFiles('payment-proofs'));
    }

    public function test_discard_draft_detaches_disputed_orders_and_blocks_eligible_or_final_invoices(): void
    {
        $this->travelTo(now()->setDate(2026, 4, 1)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Discard Draft', 'payment_term_days' => 14, 'is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-DISC-01', 'nota_number' => 'NT-DISC-01', 'customer_id' => $rs->id,
            'source_type' => 'portal', 'order_date' => '2026-03-10', 'delivery_date' => '2026-03-12',
            'delivered_at' => '2026-03-12 09:00:00', 'status' => 'delivered',
            'total_sell_amount' => 180000, 'total_cost_amount' => 120000, 'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-03',
        ])->assertRedirect();
        $draft = MonthlyInvoice::query()->sole();

        // 1. Draf dengan nota layak kini boleh dibuang langsung -> nota kembali siap tagih & bukti file dibersihkan
        Storage::fake('local');
        $proofPath = 'monthly-invoices/proof-discard.pdf';
        Storage::disk('local')->put($proofPath, '%PDF-1.4 dummy');
        $draft->update(['payment_proof_path' => $proofPath, 'payment_proof_name' => 'proof-discard.pdf']);

        $this->actingAs($admin)->get(route('monthly-invoices.show', $draft))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('invoice.can_discard_draft', true));

        // 2. Gudang & Customer selalu ditolak 403
        $this->actingAs($gudang)->delete(route('monthly-invoices.discard-draft', $draft))->assertForbidden();
        $this->actingAs($customerUser)->delete(route('monthly-invoices.discard-draft', $draft))->assertForbidden();

        // 3. Buang draf eligible melepas nota kembali siap tagih dan menghapus file bukti
        $this->actingAs($admin)->delete(route('monthly-invoices.discard-draft', $draft))
            ->assertRedirect(route('monthly-invoices.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('monthly_invoices', ['id' => $draft->id]);
        $this->assertFalse(Storage::disk('local')->exists($proofPath));
        $order->refresh();
        $this->assertNull($order->monthly_invoice_id);
        $this->assertSame('NT-DISC-01', $order->nota_number);

        // 4. Buat ulang draf lalu tandai nota berselisih -> refreshDraft tolak, discardDraft tetap berhasil
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-03',
        ])->assertRedirect();
        $disputedDraft = MonthlyInvoice::query()->sole();

        $this->actingAs($admin)->patch(route('supply-orders.billing-dispute', $order), [
            'billing_dispute_reason' => 'Selisih berat timbang 2 kg',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.refresh-draft', $disputedDraft))
            ->assertSessionHasErrors('invoice');

        $this->actingAs($admin)->delete(route('monthly-invoices.discard-draft', $disputedDraft))
            ->assertRedirect(route('monthly-invoices.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('monthly_invoices', ['id' => $disputedDraft->id]);
        $order->refresh();
        $this->assertNull($order->monthly_invoice_id);
        $this->assertSame('Selisih berat timbang 2 kg', $order->billing_dispute_reason);

        // 5. Invoice final tidak pernah bisa dibuang lewat discard-draft
        $order->update(['billing_dispute_reason' => null]);
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-03',
        ])->assertRedirect();
        $finalInv = MonthlyInvoice::query()->sole();
        $this->actingAs($admin)->post(route('monthly-invoices.issue', $finalInv), [
            'issue_date' => '2026-03-31',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->get(route('monthly-invoices.show', $finalInv))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('invoice.can_discard_draft', false));

        $this->actingAs($admin)->delete(route('monthly-invoices.discard-draft', $finalInv))
            ->assertSessionHasErrors('invoice');
        $this->assertDatabaseHas('monthly_invoices', ['id' => $finalInv->id]);
    }

    public function test_qa_hardening_enforces_chronology_integer_ids_mandatory_operation_id_real_mime_and_consolidated_summary(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $rs1 = Customer::factory()->create(['name' => 'RS Chron 1', 'payment_term_days' => 14, 'is_active' => true]);
        $rs2 = Customer::factory()->create(['name' => 'RS Chron 2', 'payment_term_days' => 14, 'is_active' => true]);

        SupplyOrder::query()->create([
            'order_number' => 'SO-QA-C1', 'nota_number' => 'NT-QA-C1', 'customer_id' => $rs1->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'delivered_at' => '2026-12-11 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 500000, 'total_cost_amount' => 350000, 'created_by' => $admin->id,
        ]);

        // M-2: customer_id berbentuk array harus ditolak validasi integer (tidak cast jadi 1)
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => [$rs2->id], 'billing_period' => '2026-12',
        ])->assertSessionHasErrors('customer_id');
        $this->assertSame(0, MonthlyInvoice::query()->count());

        // Buat draf sah untuk rs1
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs1->id, 'billing_period' => '2026-12',
        ])->assertRedirect();
        $invoice = MonthlyInvoice::query()->sole();

        // M-3: koreksi tanpa operation_id wajib ditolak; reuse operation_id dengan payload berbeda ditolak konflik
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => 10000, 'reason' => 'Tanpa ID operasi',
        ])->assertSessionHasErrors('operation_id');

        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => 1000.00, 'reason' => 'Biaya kirim tambahan', 'operation_id' => 'qa-op-1',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => 1000.00, 'reason' => 'Biaya kirim tambahan', 'operation_id' => 'qa-op-1',
        ])->assertSessionHas('info');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => 1000.01, 'reason' => 'Biaya kirim tambahan', 'operation_id' => 'qa-op-1',
        ])->assertSessionHasErrors('operation_id');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => -20000, 'reason' => 'Nominal beda dengan ID sama', 'operation_id' => 'qa-op-1',
        ])->assertSessionHasErrors('operation_id');
        $this->assertEquals(501000.0, (float) $invoice->fresh()->total_amount);

        // M-1: issue_date masa depan ditolak; paid_date sebelum issue_date ditolak & bukti tidak tertinggal di disk
        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-12-21',
        ])->assertSessionHasErrors('issue_date');
        $this->assertSame(MonthlyInvoice::STATUS_DRAFT, $invoice->fresh()->status);

        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-12-20',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.mark-sent', $invoice))->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
            'paid_date' => '2026-12-19',
            'paid_amount' => 501000,
            'payment_proof' => UploadedFile::fake()->image('early-proof.png'),
        ])->assertSessionHasErrors('paid_date');
        $this->assertSame(MonthlyInvoice::STATUS_SENT, $invoice->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles('payment-proofs'));

        // Real finfo spoofed upload (PHP bermasker .pdf & SVG) ditolak pada kedua endpoint
        $tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ptmas_test_mime_'.uniqid();
        mkdir($tmpDir, 0777, true);
        try {
            $fakePdfPath = $tmpDir.DIRECTORY_SEPARATOR.'evil.pdf';
            file_put_contents($fakePdfPath, "<?php echo 'x'; ?>\n");
            $fakePdf = new UploadedFile($fakePdfPath, 'evil.pdf', 'application/pdf', UPLOAD_ERR_OK, true);
            $this->actingAs($admin)->post(route('monthly-invoices.payment-proof.upload', $invoice), [
                'payment_proof' => $fakePdf,
            ])->assertSessionHasErrors('payment_proof');

            $svgPath = $tmpDir.DIRECTORY_SEPARATOR.'bad.svg';
            file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
            $svgUpload = new UploadedFile($svgPath, 'bad.svg', 'image/svg+xml', UPLOAD_ERR_OK, true);
            $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
                'paid_date' => '2026-12-20', 'paid_amount' => 510000, 'payment_proof' => $svgUpload,
            ])->assertSessionHasErrors('payment_proof');
        } finally {
            foreach (glob($tmpDir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }

        // L-3: billingSummary terkonsolidasi menjadi 1 query -> /monthly-invoices berjalan <= 12 query
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('monthly-invoices.index', ['billing_period' => '2026-12']))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(12, count($queries), 'Daftar /monthly-invoices melebihi 12 query (aktual: '.count($queries).').');
    }
}
