<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PricePeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_po_sequence_and_one_purpose_per_order_determine_document_numbers(): void
    {
        $this->travelTo('2026-12-22 10:00:00');
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HPSN', 'nota_categories' => ['Pasien']]);
        $other = Customer::factory()->create(['nota_code' => 'HKPN']);
        $item = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$item->id => 25000]);
        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id, 'source_type' => 'manual', 'nota_category' => 'Pasien',
        ])->assertSessionHasNoErrors();
        $draft = OrderIntake::sole();
        $this->assertSame('011226-HPSN', $draft->parsed_payload['po_number']);
        $this->assertNull($draft->delivery_date);
        $this->assertSame('021226-HPSN', OrderIntake::poNumber($rs));
        $this->assertSame('011226-HKPN', OrderIntake::poNumber($other));
        $this->post(route('order-intakes.approve', $draft), [
            'delivery_date' => '2026-12-23', 'order_date' => '2026-12-01', 'nota_category' => 'Pasien',
            'items' => [['raw_name' => $item->name, 'ingredient_id' => $item->id, 'unit' => 'kg', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $order = SupplyOrder::sole();
        $this->assertSame('011226-HPSN', $order->order_number);
        $this->assertSame('011226-HPSN-Pasien', $order->nota_number);
        $this->assertSame('Pasien', $order->nota_category);
        $this->assertSame('2026-12-22', $order->order_date->toDateString());
        $this->travelTo('2027-01-01 10:00:00');
        $this->assertSame('010127-HPSN', OrderIntake::poNumber($rs));
    }

    public function test_admin_adds_new_goods_only_to_the_po_period_without_changing_existing_prices(): void
    {
        $item = Ingredient::create(['name' => 'Ayam', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $draft = OrderIntake::create(['customer_id' => Customer::factory()->create()->id, 'source_type' => 'manual', 'status' => 'needs_review']);
        $url = route('order-intakes.ingredient', $draft);
        $data = ['name' => 'Selada Romaine', 'category' => 'Sayuran', 'unit' => 'kg', 'selling_price' => 25000, 'order_date' => '2027-01-05'];
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post('/admin/price-periods', ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prices' => [$item->id => 42000]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->post($url, ['order_date' => '2027-01-08'] + $data)->assertSessionHasErrors('order_date');
        $this->assertDatabaseMissing('ingredients', ['name' => $data['name']]);
        $this->post($url, $data)->assertRedirect(route('order-intakes.review', $draft));
        $new = Ingredient::where('name', $data['name'])->sole();
        $period = PricePeriodService::forDate($data['order_date']);
        $this->assertSame(25000.0, $period->price($new->id, 'kg'));
        $this->assertSame(42000.0, $period->price($item->id, 'kg'));
        $this->post($url, $data)->assertSessionHasErrors('name');
        $this->assertDatabaseCount('customer_item_aliases', 0);
        $this->assertDatabaseCount('supply_orders', 0);
    }

    public function test_gap_checks_latest_past_period_and_never_uses_future_prices(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $item = Ingredient::factory()->create(['unit' => 'kg', 'selling_price' => 30000, 'is_active' => true]);
        foreach ([1 => 41000, 2 => 42000, 3 => 44000] as $month => $amount) {
            $this->post('/admin/price-periods', ['starts_on' => "2027-0{$month}-01", 'ends_on' => "2027-0{$month}-07", 'prices' => [$item->id => $amount]])->assertSessionHasNoErrors();
            $this->post("/admin/price-periods/{$month}/publish")->assertSessionHasNoErrors();
        }
        $this->getJson('/admin/price-periods/lookup?date=2026-12-31')->assertUnprocessable();
        $this->getJson('/admin/price-periods/lookup?date=2027-02-09')->assertJsonPath('fallback', 'period-2');
        $draft = OrderIntake::create(['customer_id' => Customer::factory()->create()->id, 'source_type' => 'text', 'status' => 'needs_review']);
        $url = route('order-intakes.approve', $draft);
        $data = ['order_date' => '2027-02-09', 'delivery_date' => '2027-03-01', 'items' => [['ingredient_id' => $item->id, 'quantity' => 2, 'raw_name' => 'Ayam', 'unit' => 'kg']]];
        $this->post($url, $data)->assertSessionHasErrors('confirmed_price_source');
        $this->post($url, $data + ['confirmed_price_source' => 'period-1'])->assertSessionHasErrors('confirmed_price_source');
        $this->assertDatabaseCount('supply_orders', 0);
        $this->post($url, $data + ['confirmed_price_source' => 'period-2'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supply_order_items', ['price_period_id' => 2, 'unit_sell_price' => 42000, 'subtotal_sell' => 84000]);
    }

    public function test_pending_order_retains_previous_price_after_a_new_publication(): void
    {
        $this->travelTo(Carbon::parse('2027-01-09 10:00'));
        $admin = User::factory()->superAdmin()->create();
        $item = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->actingAs($admin)->post('/admin/price-periods', ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prices' => [$item->id => 41000]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->createPendingOrder(User::factory()->customer(Customer::factory()->create()->id)->create(), $item, 3, '2027-01-10');
        $order = SupplyOrder::sole();
        $this->actingAs($admin)->post('/admin/price-periods', ['starts_on' => '2027-01-08', 'ends_on' => '2027-01-14', 'prices' => [$item->id => 45000]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/2/publish')->assertSessionHasNoErrors();
        $url = route('supply-orders.confirm', $order);
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertDatabaseHas('supply_order_items', ['price_period_id' => 1, 'unit_sell_price' => 41000]);
    }

    public function test_original_po_date_controls_price_even_after_month_changes(): void
    {
        $this->travelTo('2026-12-31 10:00:00');
        $admin = User::factory()->superAdmin()->create();
        $item = Ingredient::create(['name' => 'Ayam', 'category' => 'Hewani', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $this->actingAs($admin);
        foreach ([1 => 42500, 2 => 44000] as $month => $amount) {
            $this->post('/admin/price-periods', ['starts_on' => "2027-0{$month}-01", 'ends_on' => "2027-0{$month}-07", 'prices' => [$item->id => $amount]])->assertSessionHasNoErrors();
            $this->post("/admin/price-periods/{$month}/publish")->assertSessionHasNoErrors();
        }
        $intake = OrderIntake::create(['customer_id' => Customer::factory()->create()->id, 'source_type' => 'text', 'status' => 'needs_review']);
        $url = route('order-intakes.approve', $intake);
        $data = ['delivery_date' => '2027-02-02', 'items' => [['ingredient_id' => $item->id, 'quantity' => 2, 'raw_name' => 'Ayam', 'unit' => 'kg', 'unit_sell_price' => 1]]];
        $this->post($url, $data)->assertSessionHasErrors('order_date');
        $this->post($url, $data + ['order_date' => '2027-01-07'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supply_order_items', ['price_period_id' => 1, 'unit_sell_price' => 42500, 'subtotal_sell' => 85000]);
    }

    public function test_admin_publishes_inclusive_prices_and_conflicting_draft_is_preserved(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $item = Ingredient::create(['name' => 'Ayam', 'category' => 'Hewani', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $data = ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prices' => [$item->id => 42500]];
        $this->actingAs(User::factory()->create(['role' => UserRole::Gudang]))->post('/admin/price-periods', $data)->assertForbidden();
        $this->actingAs($admin)->post('/admin/price-periods', $data)->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->get('/admin/price-periods/1/pdf')->assertOk();
        $data['starts_on'] = '2027-01-07';
        $data['ends_on'] = '2027-01-14';
        $this->post('/admin/price-periods', $data)->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/2/publish')->assertSessionHasErrors('period');
        $this->assertDatabaseHas('price_periods', ['id' => 2, 'published_at' => null]);
        $this->assertSame(42500.0, PricePeriodService::forDate('2027-01-07')->price($item->id, 'kg'));
        $this->expectException(ValidationException::class);
        PricePeriodService::forDate('2027-01-08');
    }

    public function test_per_hospital_price_periods_and_hermina_nota_number_format(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $item = Ingredient::create(['name' => 'ayam dada', 'category' => 'Hewani', 'unit' => 'kg', 'current_stock' => 50, 'minimum_stock' => 10, 'is_active' => true]);

        $htkp = Customer::factory()->create(['name' => 'RS Hermina Tangkuban Perahu Malang', 'nota_code' => 'HTKP', 'nota_categories' => null]);
        $hkpn = Customer::factory()->create(['name' => 'RS Hermina Kepanjen Malang', 'nota_code' => 'HKPN', 'nota_categories' => null]);
        $hpsn = Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'nota_categories' => ['Pasien', 'Karyawan', 'Dokter', 'Marketing']]);
        $hbbd = Customer::factory()->create(['name' => 'RS Hermina Badung Bali', 'nota_code' => 'HBBD', 'nota_categories' => ['Pasien', 'Karyawan']]);

        $this->actingAs($admin);
        $this->post('/admin/price-periods', ['customer_id' => $htkp->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'prices' => [$item->id => 42500]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();

        $this->post('/admin/price-periods', ['customer_id' => $hbbd->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'prices' => [$item->id => 52000]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/2/publish')->assertSessionHasNoErrors();

        $this->assertSame(42500.0, PricePeriodService::quote('2026-12-22', $htkp->id)->price($item->id, 'kg'));
        $this->assertSame(52000.0, PricePeriodService::quote('2026-12-22', $hbbd->id)->price($item->id, 'kg'));

        $dec = Carbon::parse('2026-12-22');
        $nota1 = SupplyOrder::generateNotaNumber($htkp, null, $dec);
        $this->assertSame('011226-HTKP', $nota1);
        SupplyOrder::create([
            'order_number' => 'SO-TEST-1', 'nota_number' => $nota1, 'customer_id' => $htkp->id,
            'source_type' => 'manual', 'order_date' => '2026-12-22', 'delivery_date' => '2026-12-22', 'status' => 'confirmed',
        ]);
        $this->assertSame('021226-HTKP', SupplyOrder::generateNotaNumber($htkp, null, $dec));

        $this->assertSame('011226-HKPN', SupplyOrder::generateNotaNumber($hkpn, null, $dec));

        $notaHpsn1 = SupplyOrder::generateNotaNumber($hpsn, 'Pasien', $dec);
        $this->assertSame('011226-HPSN-Pasien', $notaHpsn1);
        SupplyOrder::create([
            'order_number' => 'SO-TEST-2', 'nota_number' => $notaHpsn1, 'nota_category' => 'Pasien', 'customer_id' => $hpsn->id,
            'source_type' => 'manual', 'order_date' => '2026-12-22', 'delivery_date' => '2026-12-22', 'status' => 'confirmed',
        ]);
        $this->assertSame('021226-HPSN-Marketing', SupplyOrder::generateNotaNumber($hpsn, 'Marketing', $dec));

        $this->assertSame('011226-HBBD-Karyawan', SupplyOrder::generateNotaNumber($hbbd, 'Karyawan', $dec));

        // Ekspor Excel & CSV format PT MAS (khusus Admin)
        $xlsxRes = $this->actingAs($admin)->get('/admin/price-periods/2/export?format=xlsx');
        $xlsxRes->assertOk();
        $this->assertStringContainsString('Update-Harga-PT-MAS-HBBD-2026-12.xlsx', (string) $xlsxRes->headers->get('Content-Disposition'));

        $csvRes = $this->actingAs($admin)->get('/admin/price-periods/2/export?format=csv');
        $csvRes->assertOk();
        $this->assertStringContainsString('Ruko Griya Maharaja AR5', $csvRes->streamedContent());
        $this->assertStringContainsString('RS Hermina Badung Bali (HBBD)', $csvRes->streamedContent());

        $this->actingAs(User::factory()->gudang()->create())->get('/admin/price-periods/2/export')->assertForbidden();
    }
}
