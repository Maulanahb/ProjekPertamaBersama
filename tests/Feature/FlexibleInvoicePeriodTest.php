<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\MarginAnalyticsService;
use App\Services\PtMas\MonthlyInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FlexibleInvoicePeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_month_drafts_only_collect_unbilled_orders_even_when_periods_overlap(): void
    {
        $customer = Customer::factory()->create();
        $first = $this->deliveredOrder($customer, '2026-12-15');
        $second = $this->deliveredOrder($customer, '2026-12-16');
        $service = app(MonthlyInvoiceService::class);

        $early = $service->generateForCustomerPeriod($customer->id, null, periodStart: '2026-12-01', periodEnd: '2026-12-15');
        $late = $service->generateForCustomerPeriod($customer->id, null, periodStart: '2026-12-16', periodEnd: '2026-12-31');

        $this->assertNotSame($early->id, $late->id);
        $this->assertSame('2026-12', $early->billing_period);
        $this->assertSame('2026-12', $late->billing_period);
        $this->assertSame($early->id, $service->inspectPeriodCandidates($customer->id, null, '2026-12-01', '2026-12-15')['existing_draft']['id']);
        $this->assertNull($service->inspectPeriodCandidates($customer->id, '2026-12')['existing_draft']);
        $this->assertNull($service->generateForCustomerPeriod($customer->id, null, periodStart: '2026-12-10', periodEnd: '2026-12-20'));

        $extra = $this->deliveredOrder($customer, '2026-12-14');
        $overlap = $service->generateForCustomerPeriod($customer->id, null, periodStart: '2026-12-10', periodEnd: '2026-12-20');
        $this->assertSame([$extra->id], $overlap->supplyOrders->modelKeys());
        $this->assertSame($early->id, $first->refresh()->monthly_invoice_id);
        $this->assertSame($late->id, $second->refresh()->monthly_invoice_id);

        $newOrder = $this->deliveredOrder($customer, '2026-12-01');
        $updated = $service->generateForCustomerPeriod($customer->id, null, periodStart: '2026-12-01', periodEnd: '2026-12-15');
        $this->assertSame($early->id, $updated->id);
        $this->assertSame($early->id, $newOrder->refresh()->monthly_invoice_id);
        $this->assertSame(2, $updated->nota_count);
        $this->assertDatabaseCount('monthly_invoices', 3);
    }

    public function test_cross_month_selection_refresh_issue_and_customer_portal_use_actual_delivery_dates(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $range = ['customer_id' => $customer->id, 'period_start' => '2026-11-20', 'period_end' => '2026-12-19'];
        $before = $this->deliveredOrder($customer, '2026-11-19');
        $start = $this->deliveredOrder($customer, '2026-11-20');
        $moved = $this->deliveredOrder($customer, '2026-11-21');
        $after = $this->deliveredOrder($customer, '2026-12-20');

        $this->actingAs($admin)->get(route('monthly-invoices.index', $range))->assertInertia(fn (Assert $page) => $page
            ->where('filters.billing_period', '2026-11')
            ->where('filters.period_start', '2026-11-20')
            ->where('filters.period_end', '2026-12-19')
            ->where('filters.is_custom_period', true)
            ->where('customers.0.unbilled_nota_count', 2)
            ->where('selection.eligible_count', 2)
            ->where('selection.period_start', '2026-11-20')
            ->where('selection.period_end', '2026-12-19')
            ->where('selection.period_label', '20 Nov 2026 s.d. 19 Des 2026')
            ->where('selection.is_custom_period', true)
        );
        $this->post(route('monthly-invoices.generate'), $range + ['notes' => 'Internal'])->assertSessionHas('success');
        $draft = MonthlyInvoice::sole();
        $this->get(route('monthly-invoices.show', $draft))->assertInertia(fn (Assert $page) => $page
            ->where('invoice.period_start', '2026-11-20')
            ->where('invoice.period_end', '2026-12-19')
            ->where('invoice.period_label', '20 Nov 2026 s.d. 19 Des 2026')
            ->where('invoice.is_custom_period', true)
        );

        $moved->update(['delivered_at' => '2026-11-19 23:59:59']);
        $this->post(route('monthly-invoices.issue', $draft))->assertSessionHasErrors('invoice');
        $this->assertTrue($draft->refresh()->isDraft());
        $end = $this->deliveredOrder($customer, '2026-12-22', '2026-12-19 23:59:59');
        $this->post(route('monthly-invoices.refresh-draft', $draft))->assertSessionHas('success');
        $this->assertSame($draft->id, $start->refresh()->monthly_invoice_id);
        $this->assertSame($draft->id, $end->refresh()->monthly_invoice_id);
        $this->assertNull($moved->refresh()->monthly_invoice_id);
        $this->assertNull($before->refresh()->monthly_invoice_id);
        $this->assertNull($after->refresh()->monthly_invoice_id);
        $this->post(route('monthly-invoices.issue', $draft))->assertSessionHas('success');
        $this->assertSame(MonthlyInvoice::STATUS_ISSUED, $draft->refresh()->status);

        $this->withoutVite();
        $this->get(route('monthly-invoices.print', $draft))
            ->assertOk()
            ->assertSee('20 Nov 2026 s.d. 19 Des 2026');
        $pdfHtml = view('pdf.ptmas-invoice', [
            'invoice' => $draft->load(['customer', 'supplyOrders.items']),
            'printedAt' => now(),
            'ownerSignatureDataUri' => null,
        ])->render();
        $this->assertStringContainsString('20 Nov 2026 s.d. 19 Des 2026', $pdfHtml);

        $this->actingAs(User::factory()->customer($customer->id)->create());
        $this->get(route('portal.invoices.index'))->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 1)
            ->where('invoices.0.billing_period', '2026-11')
            ->where('invoices.0.period_start', '2026-11-20')
            ->where('invoices.0.period_end', '2026-12-19')
            ->where('invoices.0.period_label', '20 Nov 2026 s.d. 19 Des 2026')
            ->where('invoices.0.is_custom_period', true)
            ->missing('invoices.0.notes')
        );
        $this->actingAs(User::factory()->customer(Customer::factory()->create()->id)->create())
            ->get(route('portal.invoices.index'))->assertInertia(fn (Assert $page) => $page->has('invoices', 0));
    }

    #[TestWith(['2026-12-10', '2026-12-09', 'period_end'])]
    #[TestWith(['2026-12-10', null, 'period_end'])]
    #[TestWith([null, '2026-12-10', 'period_start'])]
    #[TestWith(['2026-02-29', '2026-03-01', 'period_start'])]
    #[TestWith(['2024-01-01', '2025-01-01', 'period_end'])]
    public function test_invalid_ranges_cannot_generate_an_invoice_even_with_a_valid_month(?string $start, ?string $end, string $field): void
    {
        $customer = Customer::factory()->create();
        $order = $this->deliveredOrder($customer, '2026-12-10');
        $this->actingAs(User::factory()->admin()->create())->post(route('monthly-invoices.generate'), [
            'customer_id' => $customer->id, 'billing_period' => '2026-12',
            'period_start' => $start, 'period_end' => $end,
        ])->assertSessionHasErrors($field);
        $this->assertDatabaseCount('monthly_invoices', 0);
        $this->assertNull($order->refresh()->monthly_invoice_id);

        $this->expectException(ValidationException::class);
        app(MonthlyInvoiceService::class)->resolvePeriodWindow('2026-12', $start, $end);
    }

    public function test_invalid_preview_range_falls_back_to_the_requested_month_but_generation_requires_a_period(): void
    {
        $customer = Customer::factory()->create();
        $this->deliveredOrder($customer, '2024-02-29');
        $this->deliveredOrder($customer, '2024-03-01');
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('monthly-invoices.index', [
            'customer_id' => $customer->id, 'billing_period' => '2024-02',
            'period_start' => '2024-01-01', 'period_end' => '2025-01-01',
        ]))->assertInertia(fn (Assert $page) => $page
            ->where('filters.period_start', '2024-02-01')
            ->where('filters.period_end', '2024-02-29')
            ->where('filters.is_custom_period', false)
            ->where('customers.0.unbilled_nota_count', 1)
            ->where('selection.period_label', 'Februari 2024')
            ->where('selection.eligible_count', 1)
        );
        $this->post(route('monthly-invoices.generate'), ['customer_id' => $customer->id])
            ->assertSessionHasErrors('billing_period');
        $this->assertDatabaseCount('monthly_invoices', 0);
    }

    public function test_period_bounds_include_a_single_day_and_a_full_leap_year(): void
    {
        $service = app(MonthlyInvoiceService::class);
        $this->assertSame([
            'billing_period' => '2024-01', 'start' => '2024-01-01', 'end' => '2024-12-31', 'is_custom' => true,
        ], $service->resolvePeriodWindow(null, '2024-01-01', '2024-12-31'));
        $selection = $service->inspectPeriodCandidates(0, '2024-01', '2024-02-29', '2024-02-29');
        $this->assertSame('2024-02', $selection['billing_period']);
        $this->assertSame('29 Feb 2024', $selection['period_label']);
        $this->assertTrue($selection['is_custom_period']);
    }

    public function test_monthly_generation_and_an_explicit_full_month_reuse_the_same_legacy_draft(): void
    {
        $customer = Customer::factory()->create();
        $service = app(MonthlyInvoiceService::class);
        $this->deliveredOrder($customer, '2026-12-01');
        $draft = $service->generateForCustomerPeriod($customer->id, '2026-12');
        $this->assertSame('2026-12-01', $draft->period_start->toDateString());
        $this->assertSame('2026-12-31', $draft->period_end->toDateString());
        $draft->update(['period_start' => null, 'period_end' => null]);
        $this->assertSame('Desember 2026', $draft->periodLabel());
        $this->assertFalse($draft->isCustomPeriod());
        $this->assertNull($service->inspectPeriodCandidates($customer->id, null, '2026-12-01', '2026-12-15')['existing_draft']);
        $this->assertSame($draft->id, $service->inspectPeriodCandidates($customer->id, '2026-12')['existing_draft']['id']);

        $this->deliveredOrder($customer, '2026-12-31');
        $result = $service->generateForCustomerPeriod($customer->id, null, periodStart: '2026-12-01', periodEnd: '2026-12-31');
        $this->assertSame($draft->id, $result->id);
        $this->assertSame(2, $result->nota_count);
        $this->assertSame('2026-12-01', $result->period_start->toDateString());
        $this->assertSame('2026-12-31', $result->period_end->toDateString());
        $this->assertFalse($result->isCustomPeriod());
    }

    public function test_migration_backfills_valid_months_and_skips_invalid_legacy_values(): void
    {
        $migration = require database_path('migrations/2027_01_02_000001_add_flexible_period_dates_to_monthly_invoices_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('monthly_invoices', 'period_start'));
        $this->assertFalse(Schema::hasColumn('monthly_invoices', 'period_end'));
        $customer = Customer::factory()->create();
        foreach (['2024-02', '2024-13'] as $month) {
            MonthlyInvoice::query()->create([
                'customer_id' => $customer->id, 'invoice_number' => 'INV-'.$month, 'billing_period' => $month,
                'issue_date' => '2024-03-01', 'due_date' => '2024-03-31',
            ]);
        }

        $migration->up();
        $this->assertTrue(Schema::hasIndex('monthly_invoices', ['customer_id', 'period_start', 'period_end']));
        $this->assertDatabaseHas('monthly_invoices', ['billing_period' => '2024-02', 'period_start' => '2024-02-01', 'period_end' => '2024-02-29']);
        $this->assertDatabaseHas('monthly_invoices', ['billing_period' => '2024-13', 'period_start' => null, 'period_end' => null]);

        // Periode legacy tidak valid tidak boleh melempar exception atau salah menggeser bulan, dan penerbitan diblokir.
        $invalidMonth = MonthlyInvoice::query()->where('billing_period', '2024-13')->firstOrFail();
        $this->assertNull($invalidMonth->resolvedPeriodStart());
        $this->assertSame('2024-13', $invalidMonth->periodLabel());
        $this->assertFalse($invalidMonth->isCustomPeriod());

        $corrupt = MonthlyInvoice::query()->create([
            'customer_id' => $customer->id, 'invoice_number' => 'INV-CORRUPT', 'billing_period' => 'invalid',
            'issue_date' => '2024-03-01', 'due_date' => '2024-03-31',
        ]);
        $this->assertSame('invalid', $corrupt->periodLabel());
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('monthly-invoices.index'))
            ->assertOk();
    }

    public function test_cross_month_invoice_adjustment_is_preserved_in_margin_report_without_first_month_deliveries(): void
    {
        $customer = Customer::factory()->create(['is_active' => true, 'city' => null]);
        $owner = User::factory()->superAdmin()->create();
        $decemberOrder = $this->deliveredOrder($customer, '2026-12-05', '2026-12-05 08:00:00');
        $service = app(MonthlyInvoiceService::class);

        $draft = $service->generateForCustomerPeriod($customer->id, null, $owner, periodStart: '2026-11-20', periodEnd: '2026-12-19');
        $this->assertSame('2026-11', $draft->billing_period);
        $this->assertSame($draft->id, $decemberOrder->refresh()->monthly_invoice_id);
        $service->issue($draft, $owner, '2026-12-20');
        $service->recordCorrection($draft->fresh(), -15000, 'Diskon volume lintas bulan', $owner, 'corr-cross-month-1');

        $novReport = app(MarginAnalyticsService::class)->summary('2026-11');
        $this->assertSame(-15000.0, (float) $novReport['summary']['invoice_adjustment']);
        $this->assertSame('-', $novReport['ownerReport']['by_hospital'][0]['city']);
        $decReport = app(MarginAnalyticsService::class)->summary('2026-12');
        $this->assertSame(0.0, (float) $decReport['summary']['invoice_adjustment']);
    }

    public function test_supply_order_back_context_preserves_custom_invoice_date_range(): void
    {
        $customer = Customer::factory()->create(['is_active' => true]);
        $admin = User::factory()->admin()->create();
        $order = $this->deliveredOrder($customer, '2026-12-05', '2026-12-05 08:00:00');

        $this->actingAs($admin)
            ->get(route('supply-orders.show', [
                'supplyOrder' => $order->id,
                'from' => 'monthly-invoices',
                'mi_customer_id' => $customer->id,
                'mi_period' => '2026-11',
                'mi_period_start' => '2026-11-20',
                'mi_period_end' => '2026-12-19',
                'mi_status' => 'draft',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', route('monthly-invoices.index', [
                    'customer_id' => $customer->id,
                    'billing_period' => '2026-11',
                    'period_start' => '2026-11-20',
                    'period_end' => '2026-12-19',
                    'status' => 'draft',
                ]))
                ->where('originQuery.mi_period_start', '2026-11-20')
                ->where('originQuery.mi_period_end', '2026-12-19')
            );
    }

    private function deliveredOrder(Customer $customer, string $scheduled, ?string $actual = null): SupplyOrder
    {
        return SupplyOrder::query()->create([
            'order_number' => 'SO-'.$scheduled,
            'customer_id' => $customer->id,
            'order_date' => $scheduled,
            'delivery_date' => $scheduled,
            'delivered_at' => $actual,
            'status' => 'delivered',
            'total_sell_amount' => 100000,
        ]);
    }
}
