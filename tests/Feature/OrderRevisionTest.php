<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\MonthlyInvoiceService;
use App\Services\PtMas\OrderRevisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_draft_tracks_approved_revisions_without_billing_or_exposing_preparation(): void
    {
        $rs = Customer::factory()->create();
        $user = User::factory()->customer($rs->id)->create();
        $admin = User::factory()->superAdmin()->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true, 'current_stock' => 50]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->createPendingOrder($user, $rice, 20, today()->toDateString());
        $order = SupplyOrder::sole();
        $line = $order->items()->sole();
        $draft = route('supply-orders.draft-nota-pdf', $order);
        $this->get($draft)->assertNotFound();
        $this->actingAs($admin)->post(route('supply-orders.confirm', $order))->assertSessionHas('success');
        $this->actingAs(User::factory()->customer(Customer::factory()->create()->id)->create())->get($draft)->assertForbidden();
        $check = function (int $version) use ($draft, $user): void {
            $response = $this->actingAs($user)->get($draft)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString("DRAF-v{$version}-", $response->headers->get('Content-Disposition'));
        };
        $check(1);
        $this->post(route('revisions.store', $order), ['message' => 'Tambah 5 kg', 'version' => 1, 'changes' => [['line' => $line->id, 'action' => 'add', 'quantity' => 5]]])->assertSessionHasNoErrors();
        $check(1);
        $this->actingAs($admin)->post("/supply-orders/{$order->id}/revisions/1/approve")->assertSessionHasNoErrors();
        $payload = ['version' => 2, 'status' => 'preparing', 'items' => [['id' => $line->id, 'delivered_quantity' => 23]]];
        $this->post(route('supply-orders.fulfill', $order), $payload)->assertSessionHas('success');
        $check(2);
        $this->get(route('portal.orders.show', $order))->assertInertia(fn ($p) => $p->where('order.draft_nota_url', $draft)->where('order.nota_pdf_url', null)->where('order.total_sell_amount', 300000)->where('order.items.0.delivered_quantity', null));
        $this->assertNull(app(MonthlyInvoiceService::class)->generateForCustomerPeriod($rs->id, today()->format('Y-m'), $admin));
        $this->assertEquals(50, $rice->refresh()->current_stock);
        $payload['status'] = 'delivered';
        $payload['weight_confirmed'] = true;
        $this->actingAs($admin)->post(route('supply-orders.fulfill', $order), $payload)->assertSessionHas('success');
        $this->actingAs($user)->get($draft)->assertNotFound();
        $this->get(route('supply-orders.nota-pdf', $order))->assertOk();
        $this->assertEquals(276000, $order->refresh()->total_sell_amount);
    }

    public function test_admin_checks_ai_preview_and_can_replace_an_item_without_changing_the_original_period(): void
    {
        $user = User::factory()->customer(Customer::factory()->create()->id)->create();
        [$rice, $egg] = Ingredient::factory()->count(2)->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$rice->id => 12000, $egg->id => 27000]);
        $this->createPendingOrder($user, $rice, 20, today()->toDateString());
        $order = SupplyOrder::sole();
        $line = $order->items()->sole();
        $url = "/supply-orders/{$order->id}/revisions";
        $this->get(route('portal.orders.show', $order))->assertOk()->assertInertia(fn ($page) => $page->where('revision.version', 1)->missing('revision.lines.0.unit_cost_price'));
        $this->postJson("$url/interpret", ['message' => 'jadi 5 kg'])->assertForbidden();
        config(['services.gemini.api_key' => 'test']);
        $answer = fn (string $unit) => ['candidates' => [['content' => ['parts' => [['text' => json_encode(['changes' => [['line' => $line->id, 'unit' => $unit, 'action' => 'set', 'quantity' => 5]]])]]]]]];
        Http::fakeSequence()->push($answer('kg'))->push($answer('pcs'));
        $this->actingAs(User::factory()->superAdmin()->create())->postJson("$url/interpret", ['message' => 'jadi 5 kg'])->assertOk()->assertJsonPath('changes.0.delta', -15);
        $this->postJson("$url/interpret", ['message' => 'jadi 5 pcs'])->assertUnprocessable();
        $this->assertDatabaseCount('order_revisions', 0);
        $this->post($url, ['version' => 1, 'message' => 'Ganti beras dengan telur 2 kg', 'changes' => [
            ['line' => $line->id, 'action' => 'cancel'], ['line' => -$egg->id, 'action' => 'add', 'quantity' => 2],
        ]])->assertSessionHasNoErrors();
        $this->post("$url/1/approve")->assertSessionHasNoErrors();
        $this->assertEquals($egg->id, $order->items()->sole()->ingredient_id);
        $this->assertEquals(54000, $order->refresh()->total_sell_amount);
    }

    public function test_revision_is_scoped_versioned_and_applied_once_at_original_price(): void
    {
        $rs = Customer::factory()->create();
        $user = User::factory()->customer($rs->id)->create();
        $admin = User::factory()->superAdmin()->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->createPendingOrder($user, $rice, 20, today()->toDateString());
        $order = SupplyOrder::sole();
        $line = $order->items()->sole();
        $url = "/supply-orders/{$order->id}/revisions";
        $data = ['version' => 1, 'message' => 'Tambah 5 kg', 'changes' => [['line' => $line->id, 'action' => 'add', 'quantity' => 5]]];
        $this->actingAs(User::factory()->customer(Customer::factory()->create()->id)->create())->post($url, $data)->assertForbidden();
        $this->actingAs($user)->post($url, $data)->assertSessionHasNoErrors();
        $this->assertEquals(20, $line->refresh()->quantity);
        $this->post("$url/1/approve")->assertForbidden();
        $this->actingAs($admin)->post("$url/1/approve")->assertSessionHasNoErrors();
        $this->assertEquals(25, $line->refresh()->quantity);
        $this->assertEquals(300000, $order->refresh()->total_sell_amount);
        $this->post("$url/1/approve")->assertSessionHasErrors('revision');
        $this->post($url, $data)->assertSessionHasErrors('revision');
        $data['version'] = 2;
        $data['changes'][0]['action'] = 'subtract';
        $data['changes'][0]['quantity'] = 26;
        $this->post($url, $data)->assertSessionHasErrors('revision');
        $data['changes'][0]['quantity'] = 5;
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post("$url/2/reject", ['reason' => 'Belum jelas'])->assertSessionHasNoErrors();
        $this->assertEquals(25, $line->refresh()->quantity);
        $this->assertSame('rejected', DB::table('order_revisions')->find(2)->status);
        $service = app(OrderRevisionService::class);
        $decision = $service->view($order, true)['history']->first();
        $this->assertSame($admin->name, $decision['decision_actor']);
        $this->assertNotNull($decision['decided_at']);
        $this->assertArrayNotHasKey('decision_actor', $service->view($order, false)['history']->first());
        $order->update(['status' => 'delivered']);
        $this->post($url, $data)->assertSessionHasErrors('revision');
    }

    public function test_two_hospitals_with_different_prices_keep_original_period_prices_on_revision_after_period_change(): void
    {
        $this->travelTo('2027-01-15 09:00:00');
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Kontrak A', 'nota_code' => 'RSKA', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Kontrak B', 'nota_code' => 'RSKB', 'is_active' => true]);
        $userA = User::factory()->customer($rsA->id)->create();
        $userB = User::factory()->customer($rsB->id)->create();

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'standard_price' => 31000, 'is_active' => true]);
        $telur = Ingredient::factory()->create(['name' => 'Telur Ayam', 'unit' => 'kg', 'standard_price' => 21000, 'is_active' => true]);

        $publishPeriod = function (int $customerId, string $start, string $end, float $ayamPrice, float $telurPrice) use ($admin, $ayam, $telur): int {
            $id = DB::table('price_periods')->insertGetId([
                'customer_id' => $customerId,
                'starts_on' => $start,
                'ends_on' => $end,
                'prices' => json_encode([
                    $ayam->id => ['name' => $ayam->name, 'unit' => 'kg', 'price' => $ayamPrice],
                    $telur->id => ['name' => $telur->name, 'unit' => 'kg', 'price' => $telurPrice],
                ], JSON_THROW_ON_ERROR),
                'published_at' => now(),
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        };

        // Periode Januari 2027 berbeda untuk RS A vs RS B
        $janA = $publishPeriod($rsA->id, '2027-01-01', '2027-01-31', 40000, 26000);
        $janB = $publishPeriod($rsB->id, '2027-01-01', '2027-01-31', 45000, 29000);

        foreach ([[$rsA, 'PO-RSA-JAN'], [$rsB, 'PO-RSB-JAN']] as [$rs, $poNum]) {
            $this->actingAs($admin)->post(route('order-intakes.store'), [
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'external_po_number' => $poNum,
                'delivery_date' => '2027-01-16',
            ])->assertSessionHasNoErrors();
            $intake = OrderIntake::query()->where('customer_id', $rs->id)->latest('id')->firstOrFail();
            $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
                'delivery_date' => '2027-01-16',
                'items' => [[
                    'raw_name' => $ayam->name,
                    'ingredient_id' => $ayam->id,
                    'unit' => 'kg',
                    'quantity' => 10,
                ]],
            ])->assertSessionHasNoErrors();
        }

        $orderA = SupplyOrder::query()->where('customer_id', $rsA->id)->sole();
        $orderB = SupplyOrder::query()->where('customer_id', $rsB->id)->sole();
        $lineA = $orderA->items()->sole();
        $lineB = $orderB->items()->sole();

        // Periode berganti ke Februari 2027 dengan harga naik jauh
        $this->travelTo('2027-02-05 09:00:00');
        $publishPeriod($rsA->id, '2027-02-01', '2027-02-28', 52000, 34000);
        $publishPeriod($rsB->id, '2027-02-01', '2027-02-28', 58000, 38000);

        // Portal RS A menampilkan tanggal asal, periode asal, dan harga katalog periode asal tanpa cost_price
        $this->actingAs($userA)
            ->get(route('portal.orders.show', $orderA))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('revision.order_date', '2027-01-15')
                ->where('revision.current_total', 400000)
                ->where('revision.price_period.id', $janA)
                ->where('revision.price_period.starts_on', '2027-01-01')
                ->where('revision.price_period.ends_on', '2027-01-31')
                ->where('revision.price_period.scope', 'customer')
                ->where('revision.catalog.0.price', 26000)
                ->missing('revision.lines.0.unit_cost_price')
            );

        // Gudang tidak menerima payload revision sama sekali
        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $orderA))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('revision', null));

        // Revisi RS A setelah periode berganti: Ayam +2 kg & tambah Telur 3 kg -> tetap harga Jan RS A
        $this->actingAs($userA)->post("/supply-orders/{$orderA->id}/revisions", [
            'version' => 1,
            'message' => 'Tambah ayam 2 kg dan telur 3 kg',
            'changes' => [
                ['line' => $lineA->id, 'action' => 'add', 'quantity' => 2],
                ['line' => -$telur->id, 'action' => 'add', 'quantity' => 3],
            ],
        ])->assertSessionHasNoErrors();
        $revA = DB::table('order_revisions')->where('supply_order_id', $orderA->id)->sole()->id;
        $this->actingAs($admin)->post("/supply-orders/{$orderA->id}/revisions/{$revA}/approve")->assertSessionHasNoErrors();

        $orderA->refresh()->load('items');
        $this->assertEquals(558000.0, (float) $orderA->total_sell_amount);
        $this->assertEquals(40000.0, (float) $orderA->items->firstWhere('ingredient_id', $ayam->id)->unit_sell_price);
        $this->assertEquals(26000.0, (float) $orderA->items->firstWhere('ingredient_id', $telur->id)->unit_sell_price);
        $this->assertSame([$janA], $orderA->items->pluck('price_period_id')->unique()->values()->all());

        // Revisi RS B setelah periode berganti: Ayam +2 kg & tambah Telur 3 kg -> tetap harga Jan RS B
        $this->actingAs($userB)->post("/supply-orders/{$orderB->id}/revisions", [
            'version' => 1,
            'message' => 'Tambah ayam 2 kg dan telur 3 kg',
            'changes' => [
                ['line' => $lineB->id, 'action' => 'add', 'quantity' => 2],
                ['line' => -$telur->id, 'action' => 'add', 'quantity' => 3],
            ],
        ])->assertSessionHasNoErrors();
        $revB = DB::table('order_revisions')->where('supply_order_id', $orderB->id)->sole()->id;
        $this->actingAs($admin)->post("/supply-orders/{$orderB->id}/revisions/{$revB}/approve")->assertSessionHasNoErrors();

        $orderB->refresh()->load('items');
        $this->assertEquals(627000.0, (float) $orderB->total_sell_amount);
        $this->assertEquals(45000.0, (float) $orderB->items->firstWhere('ingredient_id', $ayam->id)->unit_sell_price);
        $this->assertEquals(29000.0, (float) $orderB->items->firstWhere('ingredient_id', $telur->id)->unit_sell_price);
        $this->assertSame([$janB], $orderB->items->pluck('price_period_id')->unique()->values()->all());
    }
}
