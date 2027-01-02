<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\OrderFunnelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardBusinessIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_can_manage_monthly_targets_and_read_analytics(): void
    {
        $rs = Customer::factory()->create();
        $targets = ['period' => '2026-12', 'revenue' => 450000, 'margin_percent' => 11.25, 'cash_in' => null];
        foreach ([User::factory()->admin(), User::factory()->gudang(), User::factory()->customer($rs->id)] as $factory) {
            $this->actingAs($factory->create())->get('/admin/analytics')->assertForbidden();
            $this->put('/admin/analytics/targets', $targets)->assertForbidden();
        }
        $this->assertDatabaseCount('monthly_targets', 0);
        $owner = User::factory()->superAdmin()->create();
        $this->actingAs($owner)->put('/admin/analytics/targets', [
            'period' => '2026-13', 'margin_percent' => 101, 'revenue' => 0, 'cash_in' => 0.001,
        ])->assertSessionHasErrors(['period', 'margin_percent', 'revenue', 'cash_in']);
        $this->put('/admin/analytics/targets', $targets)->assertRedirect('/admin/analytics?period=2026-12');
        $this->assertDatabaseHas('monthly_targets', $targets + ['updated_by' => $owner->id]);
        $this->put('/admin/analytics/targets', ['margin_percent' => null, 'cash_in' => 250000] + $targets)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('monthly_targets', 1);
        $this->assertDatabaseHas('monthly_targets', ['margin_percent' => null, 'cash_in' => 250000]);
    }

    public function test_analytics_and_dashboard_share_period_but_company_targets_never_follow_an_rs_filter(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->startOfDay());
        $owner = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create();
        $other = Customer::factory()->create();
        foreach ([$rs, $other] as $hospital) {
            OrderIntake::create([
                'customer_id' => $hospital->id, 'uploaded_by' => $owner->id,
                'source_type' => 'text', 'status' => 'needs_review',
            ]);
        }

        $this->actingAs($owner)->put('/admin/analytics/targets', [
            'period' => '2026-12', 'revenue' => 200000, 'cash_in' => null, 'margin_percent' => 7.5,
        ])->assertSessionHasNoErrors();
        foreach (['dashboard', 'analytics', 'margin'] as $path) {
            $this->get('/admin/'.$path.'?period=2026-12')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('analyticsMode', $path !== 'dashboard')
                ->where('navigation.groups.0.items.0.active', true)
                ->where('monthlyTargets.revenue', 200000)
                ->where('monthlyTargets.margin_percent', 7.5)
                ->where('monthlyTargets.cash_in', null)
                ->where('biFunnel.0.count', 2)
                ->where('adminFlowCounts.po_masuk', 2));
        }
        $this->get('/admin/dashboard?period=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('monthlyTargets.revenue', null)
            ->where('biFunnel.0.count', 0));
        $this->get('/admin/dashboard?period=2026-12&comparison_customer_id='.$rs->id)->assertInertia(fn (Assert $page) => $page
            ->where('selectedCustomerId', null)
            ->where('contractComparison.customer_id', $rs->id)
            ->where('monthlyTargets.revenue', 200000)
            ->where('biFunnel.0.count', 2)
            ->where('adminFlowCounts.po_masuk', 2)
            ->where('summary.pending_intakes', 2));
        $this->get('/admin/dashboard?period=2026-12&customer_id='.$rs->id)->assertInertia(fn (Assert $page) => $page
            ->where('selectedCustomerId', $rs->id)
            ->where('contractComparison.customer_id', $rs->id)
            ->missing('monthlyTargets')
            ->where('biFunnel.0.count', 1)
            ->where('adminFlowCounts.po_masuk', 1)
            ->where('summary.pending_intakes', 1));
        $this->get('/admin/dashboard?period=2026-12&customer_id='.$rs->id.'&comparison_customer_id=')->assertInertia(fn (Assert $page) => $page
            ->where('selectedCustomerId', $rs->id)
            ->where('contractComparison.customer_id', null)
            ->missing('monthlyTargets')
            ->where('biFunnel.0.count', 1)
            ->where('adminFlowCounts.po_masuk', 1)
            ->where('summary.pending_intakes', 1));
        $this->actingAs(User::factory()->admin()->create())->get('/admin/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->missing('monthlyTargets')
                ->where('analyticsMode', false)
                ->where('biFunnel.0.count', 2)
                ->missing('biFinance.margin_percent')
                ->missing('biFinance.previous.profit'));
    }

    public function test_portal_po_enters_the_funnel_when_submitted_not_when_drafted(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 28)->startOfDay());
        $rs = Customer::factory()->create();
        $po = OrderIntake::create([
            'customer_id' => $rs->id, 'uploaded_by' => User::factory()->customer($rs->id)->create()->id,
            'source_type' => 'portal', 'status' => 'customer_draft',
        ]);
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(3, 0));
        $po->update([
            'status' => 'approved', 'approved_at' => now(),
            'parsed_payload' => ['submitted_at' => now()->subMinutes(90)->toIso8601String()],
        ]);
        $service = app(OrderFunnelService::class);
        $this->assertSame(0, $service->forPeriod('2026-11', null)[0]['count']);
        $this->assertSame(1.5, $service->forPeriod('2026-12', null)[1]['lead_hours']);
    }

    public function test_split_po_is_counted_once_and_requires_all_notes_to_be_paid(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->startOfDay());
        $owner = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create();
        $fields = ['customer_id' => $rs->id, 'uploaded_by' => $owner->id, 'source_type' => 'text'];
        $po = OrderIntake::create($fields + ['status' => 'approved', 'approved_at' => now()->addHours(2)]);
        OrderIntake::create($fields + ['status' => 'customer_draft']);
        OrderIntake::create($fields + ['status' => 'needs_review']);
        OrderIntake::create(['customer_id' => Customer::factory()->create()->id, 'status' => 'needs_review'] + $fields);
        $invoice = MonthlyInvoice::create([
            'invoice_number' => 'INV-BI', 'customer_id' => $rs->id, 'billing_period' => '2026-12',
            'issue_date' => '2027-01-01', 'due_date' => '2027-01-31', 'status' => 'paid',
            'issued_at' => '2027-01-01 01:00:00', 'paid_at' => '2027-01-03 01:00:00',
        ]);
        foreach ([4, 6] as $hour) {
            $order = SupplyOrder::create([
                'intake_id' => $po->id, 'order_number' => 'SO-BI-'.$hour, 'nota_number' => 'NT-BI-'.$hour,
                'status' => 'delivered', 'order_date' => today(), 'delivery_date' => today(),
                'created_by' => $owner->id, 'source_type' => 'portal', 'customer_id' => $rs->id,
                'delivered_at' => now()->addHours($hour), 'monthly_invoice_id' => $hour === 4 ? $invoice->id : null,
            ]);
        }
        $this->travelTo(now()->setDate(2027, 1, 5));
        $service = app(OrderFunnelService::class);
        $steps = $service->forPeriod('2026-12', $rs->id);
        $this->assertSame([2, 1, 1, 1, 0, 0], array_column($steps, 'count'));
        $this->assertSame(50.0, $steps[1]['conversion_percent']);
        $this->assertSame(2.0, $steps[1]['lead_hours']);
        $this->assertSame(4.0, $steps[2]['lead_hours']);
        $this->assertNull($steps[3]['lead_hours']);
        $this->assertNull($steps[5]['conversion_percent']);
        $order->update(['monthly_invoice_id' => $invoice->id]);
        $steps = $service->forPeriod('2026-12', null);
        $this->assertSame([3, 1, 1, 1, 1, 1], array_column($steps, 'count'));
        $this->assertSame(48.0, $steps[5]['lead_hours']);
        $this->assertSame(0, $service->forPeriod('2027-01', null)[0]['count']);
    }
}
