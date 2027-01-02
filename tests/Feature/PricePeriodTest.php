<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PricePeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_po_sequence_and_free_text_purpose_are_independent_of_nota_suffix(): void
    {
        $this->travelTo('2026-12-22 10:00:00');
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HPSN', 'nota_categories' => ['Pasien']]);
        $other = Customer::factory()->create(['nota_code' => 'HKPN']);
        $item = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$item->id => 25000]);
        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id, 'source_type' => 'manual', 'nota_category' => 'Dapur Utara',
        ])->assertSessionHasNoErrors();
        $draft = OrderIntake::sole();
        $this->assertSame('011226-HPSN', $draft->parsed_payload['po_number']);
        $this->assertNull($draft->delivery_date);
        $this->assertSame('021226-HPSN', OrderIntake::poNumber($rs));
        $this->assertSame('011226-HKPN', OrderIntake::poNumber($other));
        $this->post(route('order-intakes.approve', $draft), [
            'delivery_date' => '2026-12-23', 'order_date' => '2026-12-01', 'nota_category' => 'Dapur Barat',
            'items' => [['raw_name' => $item->name, 'ingredient_id' => $item->id, 'unit' => 'kg', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $order = SupplyOrder::sole();
        $this->assertSame('011226-HPSN', $order->order_number);
        $this->assertSame('011226-HPSN-Dapur-Barat', $order->nota_number);
        $this->assertSame('Dapur Barat', $order->nota_category);
        $this->assertSame('2026-12-22', $order->order_date->toDateString());
        $this->travelTo('2027-01-01 10:00:00');
        $this->assertSame('010127-HPSN', OrderIntake::poNumber($rs));
    }

    public function test_admin_can_fill_a_missing_po_price_without_overwriting_the_contract(): void
    {
        $rs = Customer::factory()->create();
        $priced = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $missing = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$priced->id => 25000]);
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('order-intakes.store'), [
            'customer_id' => $rs->id, 'source_type' => 'manual',
        ])->assertSessionHasNoErrors();
        $draft = OrderIntake::sole();
        $url = route('order-intakes.approve', $draft);
        $data = ['delivery_date' => today()->addDay()->toDateString(), 'items' => [
            ['raw_name' => $priced->name, 'ingredient_id' => $priced->id, 'unit' => 'kg', 'quantity' => 1, 'manual_price' => 1],
            ['raw_name' => $missing->name, 'ingredient_id' => $missing->id, 'unit' => 'kg', 'quantity' => 2],
        ]];
        $this->post($url, $data)->assertSessionHasErrors('items');
        $data['items'][1]['manual_price'] = 0;
        $this->post($url, $data)->assertSessionHasErrors('items.1.manual_price');
        $data['items'][1]['manual_price'] = 18000;
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame([$missing->id => 18000], $draft->refresh()->parsed_payload['manual_sell_prices']);
        $lines = SupplyOrder::sole()->items->keyBy('ingredient_id');
        $this->assertSame(25000.0, (float) $lines[$priced->id]->unit_sell_price);
        $this->assertSame(36000.0, (float) $lines[$missing->id]->subtotal_sell);
        $this->assertArrayNotHasKey($missing->id, PricePeriodService::pricesOn(today()->toDateString(), $rs->id));
    }

    public function test_only_owner_adds_new_goods_to_the_po_period_without_changing_existing_prices(): void
    {
        $item = Ingredient::create(['name' => 'Ayam', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $draft = OrderIntake::create(['customer_id' => Customer::factory()->create()->id, 'source_type' => 'manual', 'status' => 'needs_review']);
        $url = route('order-intakes.ingredient', $draft);
        $data = ['name' => 'Selada Romaine', 'category' => 'Sayuran', 'unit' => 'kg', 'selling_price' => 25000, 'order_date' => '2027-01-05'];
        $owner = User::factory()->superAdmin()->create();
        $this->actingAs($owner);
        $this->post('/admin/price-periods', ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prices' => [$item->id => 42000]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->admin()->create())->post($url, $data)->assertForbidden();
        $this->actingAs($owner);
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

    public function test_nota_number_suffix_uses_sanitized_peruntukan_without_category_fallback(): void
    {
        $dec = Carbon::parse('2026-12-22');
        $htkp = Customer::factory()->create(['nota_code' => 'HTKP', 'nota_categories' => null]);
        $hkpn = Customer::factory()->create(['nota_code' => 'HKPN', 'nota_categories' => null]);
        $hpsn = Customer::factory()->create(['nota_code' => 'HPSN', 'nota_categories' => ['Pasien', 'Karyawan', 'Dokter', 'Marketing']]);
        $hbbd = Customer::factory()->create(['nota_code' => 'HBBD', 'nota_categories' => ['Pasien', 'Karyawan']]);

        $this->assertSame('011226-HTKP', SupplyOrder::generateNotaNumber($htkp, null, $dec));
        $this->assertSame('011226-HKPN', SupplyOrder::generateNotaNumber($hkpn, null, $dec));

        // Tanpa peruntukan tidak fallback ke kategori pertama RS.
        $this->assertSame('011226-HPSN', SupplyOrder::generateNotaNumber($hpsn, null, $dec));
        // Kategori custom berspasi/simbol disanitasi rapi.
        $this->assertSame('011226-HPSN-Rawat-Inap-VIP', SupplyOrder::generateNotaNumber($hpsn, 'Rawat Inap / VIP', $dec));

        $first = SupplyOrder::generateNotaNumber($hpsn, 'Pasien', $dec);
        $this->assertSame('011226-HPSN-Pasien', $first);
        SupplyOrder::create([
            'order_number' => 'SO-SUFFIX-1', 'nota_number' => $first, 'nota_category' => 'Pasien', 'customer_id' => $hpsn->id,
            'source_type' => 'manual', 'order_date' => '2026-12-22', 'delivery_date' => '2026-12-22', 'status' => 'confirmed',
        ]);
        $this->assertSame('021226-HPSN-Marketing', SupplyOrder::generateNotaNumber($hpsn, 'Marketing', $dec));
        $this->assertSame('011226-HBBD-Karyawan', SupplyOrder::generateNotaNumber($hbbd, 'Karyawan', $dec));
    }

    public function test_manual_order_intake_approve_generates_all_ten_nota_suffix_variants_sequentially(): void
    {
        $this->travelTo('2026-12-22 10:00:00');
        $admin = User::factory()->superAdmin()->create();
        $item = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$item->id => 25000]);

        $customers = [
            'HTKP' => Customer::factory()->create(['name' => 'RS Hermina Tangkuban Perahu Malang', 'nota_code' => 'HTKP', 'nota_categories' => null]),
            'HKPN' => Customer::factory()->create(['name' => 'RS Hermina Kepanjen Malang', 'nota_code' => 'HKPN', 'nota_categories' => null]),
            'HPSN' => Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'nota_categories' => ['Pasien', 'Karyawan', 'Dokter', 'Marketing']]),
            'HBBD' => Customer::factory()->create(['name' => 'RS Hermina Badung Bali', 'nota_code' => 'HBBD', 'nota_categories' => ['Pasien', 'Karyawan']]),
        ];

        $cases = [
            ['code' => 'HTKP', 'category' => null, 'expected' => '011226-HTKP'],
            ['code' => 'HKPN', 'category' => null, 'expected' => '011226-HKPN'],
            ['code' => 'HPSN', 'category' => 'Pasien', 'expected' => '011226-HPSN-Pasien'],
            ['code' => 'HPSN', 'category' => 'Dokter', 'expected' => '021226-HPSN-Dokter'],
            ['code' => 'HPSN', 'category' => 'Karyawan', 'expected' => '031226-HPSN-Karyawan'],
            ['code' => 'HPSN', 'category' => 'Marketing', 'expected' => '041226-HPSN-Marketing'],
            ['code' => 'HPSN', 'category' => 'Rawat Inap / VIP', 'expected' => '051226-HPSN-Rawat-Inap-VIP'],
            ['code' => 'HPSN', 'category' => null, 'expected' => '061226-HPSN'],
            ['code' => 'HBBD', 'category' => 'Pasien', 'expected' => '011226-HBBD-Pasien'],
            ['code' => 'HBBD', 'category' => 'Karyawan', 'expected' => '021226-HBBD-Karyawan'],
        ];

        $generated = [];
        $this->actingAs($admin);

        foreach ($cases as $case) {
            $customer = $customers[$case['code']];
            $this->post('/order-intakes', [
                'customer_id' => $customer->id,
                'source_type' => 'manual',
                'delivery_date' => '2026-12-23',
                'nota_category' => $case['category'],
            ])->assertSessionHasNoErrors();

            $intake = OrderIntake::query()->latest('id')->firstOrFail();

            $this->post("/order-intakes/{$intake->id}/approve", [
                'delivery_date' => '2026-12-23',
                'order_date' => '2026-12-22',
                'nota_category' => $case['category'],
                'items' => [[
                    'raw_name' => $item->name,
                    'ingredient_id' => $item->id,
                    'unit' => 'kg',
                    'quantity' => 1,
                ]],
            ])->assertSessionHasNoErrors();

            $order = SupplyOrder::query()->where('intake_id', $intake->id)->sole();
            $this->assertSame($case['expected'], $order->nota_number);
            $generated[] = $order->nota_number;
        }

        $this->assertCount(10, array_unique($generated));
    }

    public function test_purchase_reference_previous_month_handles_year_rollover_same_day_units_empty_seven_skus_and_read_only(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();
        $vendor = Supplier::query()->create(['name' => 'Pasar Ref', 'is_active' => true]);

        $sameDaySku = Ingredient::query()->create(['name' => '01 Ayam Same Day', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 31111, 'is_active' => true]);
        $gramSku = Ingredient::query()->create(['name' => '02 Bawang Gram', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 32222, 'is_active' => true]);
        $mixedUnitSku = Ingredient::query()->create(['name' => '03 Sayur Mixed', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 33333, 'is_active' => true]);
        $onlyIncompatSku = Ingredient::query()->create(['name' => '04 Kemangi Ikat Only', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 34444, 'is_active' => true]);
        $emptySku = Ingredient::query()->create(['name' => '05 Rempah Kosong', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 35555, 'is_active' => true]);
        $sixthSku = Ingredient::query()->create(['name' => '06 Wortel Keenam', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 36666, 'is_active' => true]);
        $seventhSku = Ingredient::query()->create(['name' => '07 Kentang Ketujuh', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10, 'standard_price' => 37777, 'is_active' => true]);
        $inactiveSku = Ingredient::query()->create(['name' => '99 Nonaktif', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0, 'standard_price' => 1000, 'is_active' => false]);
        $deletedSku = Ingredient::query()->create(['name' => '98 Terhapus', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0, 'standard_price' => 1000, 'is_active' => true]);
        $deletedSku->delete();

        $mkReceipt = function (string $num, string $purchaseDate, string $receiptDate, MaterialReceiptStatus $status = MaterialReceiptStatus::Confirmed, ?string $confirmedAt = null) use ($vendor, $admin, $gudang): MaterialReceipt {
            return MaterialReceipt::query()->create([
                'receipt_number' => $num, 'supplier_id' => $vendor->id,
                'purchase_date' => $purchaseDate, 'receipt_date' => $receiptDate,
                'status' => $status, 'created_by' => $admin->id,
                'confirmed_by' => $status === MaterialReceiptStatus::Confirmed ? $gudang->id : null,
                'confirmed_at' => $confirmedAt,
            ]);
        };

        // Transaksi bulan sebelumnya (Nov 2026, meski diterima Des 2026) & bulan berikutnya (Jan 2027, meski diterima Des 2026) wajib dikecualikan
        $rcPrev = $mkReceipt('RC-PREV-NOV', '2026-11-30', '2026-12-02', MaterialReceiptStatus::Confirmed, '2026-12-02 08:00:00');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcPrev->id, 'ingredient_id' => $emptySku->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 19000, 'condition' => MaterialCondition::Baik]);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcPrev->id, 'ingredient_id' => $sameDaySku->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 21000, 'condition' => MaterialCondition::Baik]);

        $rcNext = $mkReceipt('RC-NEXT-JAN', '2027-01-01', '2026-12-31', MaterialReceiptStatus::Confirmed, '2026-12-31 08:00:00');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcNext->id, 'ingredient_id' => $emptySku->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 25000, 'condition' => MaterialCondition::Baik]);

        // Draf di bulan Des wajib dikecualikan
        $rcDraft = $mkReceipt('RC-DRAFT-DEC', '2026-12-10', '2026-12-10', MaterialReceiptStatus::PendingConfirmation);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcDraft->id, 'ingredient_id' => $emptySku->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 22000, 'condition' => MaterialCondition::Baik]);

        // Dua harga pada hari sama (2026-12-15): 2 kg @ 30.000 & 3 kg @ 35.000 -> min 30k, max 35k, rerata tertimbang 33k
        $rcSameA = $mkReceipt('RC-SD-1', '2026-12-15', '2026-12-15');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcSameA->id, 'ingredient_id' => $sameDaySku->id, 'quantity' => 2, 'unit' => 'kg', 'unit_price' => 30000, 'condition' => MaterialCondition::Baik]);
        $rcSameB = $mkReceipt('RC-SD-2', '2026-12-15', '2026-12-15');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcSameB->id, 'ingredient_id' => $sameDaySku->id, 'quantity' => 3, 'unit' => 'kg', 'unit_price' => 35000, 'condition' => MaterialCondition::Baik]);

        // Konversi gram -> kg: 500 gram @ Rp40/gram (= Rp40.000/kg, nilai 20.000) + 1,5 kg @ Rp32.000/kg (nilai 48.000) => avg 34.000/kg
        $rcGram = $mkReceipt('RC-GRAM', '2026-12-12', '2026-12-12', MaterialReceiptStatus::Confirmed, '2026-12-12 08:00:00');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcGram->id, 'ingredient_id' => $gramSku->id, 'quantity' => 500, 'unit' => 'gram', 'unit_price' => 40, 'condition' => MaterialCondition::Baik]);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcGram->id, 'ingredient_id' => $gramSku->id, 'quantity' => 1.5, 'unit' => 'kg', 'unit_price' => 32000, 'condition' => MaterialCondition::Baik]);

        // Campuran satuan kompatibel & tidak kompatibel (ikat vs kg) + khusus tidak kompatibel
        $rcUnit = $mkReceipt('RC-UNIT', '2026-12-18', '2026-12-18', MaterialReceiptStatus::Confirmed, '2026-12-18 08:00:00');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcUnit->id, 'ingredient_id' => $mixedUnitSku->id, 'quantity' => 2, 'unit' => 'kg', 'unit_price' => 28000, 'condition' => MaterialCondition::Baik]);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcUnit->id, 'ingredient_id' => $mixedUnitSku->id, 'quantity' => 1, 'unit' => 'ikat', 'unit_price' => 9000, 'condition' => MaterialCondition::Baik]);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcUnit->id, 'ingredient_id' => $onlyIncompatSku->id, 'quantity' => 3, 'unit' => 'ikat', 'unit_price' => 7000, 'condition' => MaterialCondition::Baik]);

        // SKU ke-6 dan SKU ke-7 (batas 6 grafik, SKU ke-7 wajib tetap bisa diperiksa)
        $rcEndDec = $mkReceipt('RC-DEC-END', '2026-12-31', '2027-01-02', MaterialReceiptStatus::Confirmed, '2027-01-02 08:00:00');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcEndDec->id, 'ingredient_id' => $sixthSku->id, 'quantity' => 4, 'unit' => 'kg', 'unit_price' => 14000, 'condition' => MaterialCondition::Baik]);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $rcEndDec->id, 'ingredient_id' => $seventhSku->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 18500, 'condition' => MaterialCondition::Baik]);

        // Satu kontrak terbit & draf yang tidak boleh berubah
        DB::table('price_periods')->insert([
            'customer_id' => $rs->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'prices' => json_encode([$sameDaySku->id => ['name' => $sameDaySku->name, 'unit' => 'kg', 'price' => 42000]], JSON_THROW_ON_ERROR),
            'published_at' => '2026-12-01 00:00:00', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $allSevenIds = [$sameDaySku->id, $gramSku->id, $mixedUnitSku->id, $onlyIncompatSku->id, $emptySku->id, $sixthSku->id, $seventhSku->id];
        $endpoint = route('admin.price-periods.purchase-reference');
        $query = ['starts_on' => '2027-01-01', 'ingredient_ids' => $allSevenIds];

        // Isolasi 4 role + tamu (super_admin & gudang untuk referensi beli harian; admin operasional & customer ditolak)
        $this->getJson($endpoint.'?'.http_build_query($query))->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create())->getJson($endpoint.'?'.http_build_query($query))->assertForbidden();
        $gudangRefJson = json_encode($this->actingAs($gudang)->getJson($endpoint.'?'.http_build_query($query))->assertOk()->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('selling_price', $gudangRefJson);
        $this->assertStringNotContainsString('standard_price', $gudangRefJson);
        $this->actingAs($customerUser)->getJson($endpoint.'?'.http_build_query($query))->assertForbidden();

        // Halaman indeks periode harga tidak boleh memuat harga beli
        $indexJson = json_encode($this->actingAs($admin)->get(route('admin.price-periods.index'))->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('standard_price', $indexJson);
        $this->assertStringNotContainsString('31111', $indexJson);
        $this->assertStringNotContainsString('weighted_avg_buy_price', $indexJson);

        // Validasi input
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => 'bukan-tanggal', 'ingredient_ids' => [$sameDaySku->id]]))->assertUnprocessable();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => []]))->assertUnprocessable();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => [$sameDaySku->id, $sameDaySku->id]]))->assertUnprocessable();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => ['abc']]))->assertUnprocessable();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => range(1, 101)]))->assertUnprocessable();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => [$inactiveSku->id]]))->assertUnprocessable();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => [$deletedSku->id]]))->assertUnprocessable();

        $beforePeriods = DB::table('price_periods')->get()->toJson();
        $beforeReceipts = DB::table('material_receipts')->count();
        $beforeOrders = DB::table('supply_orders')->count();

        $countTableQueries = static function (array $queries, string $table): int {
            return count(array_filter(
                $queries,
                static fn (array $q): bool => preg_match('/\bfrom\s+"?'.$table.'"?\b/i', (string) ($q['query'] ?? '')) === 1,
            ));
        };

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-01', 'ingredient_ids' => [$sameDaySku->id]]))->assertOk();
        $singleQueries = DB::getQueryLog();
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query($query))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame(1, $countTableQueries($queries, 'material_receipt_details'));
        $singleIngredientQueries = $countTableQueries($singleQueries, 'ingredients');
        $sevenIngredientQueries = $countTableQueries($queries, 'ingredients');
        $this->assertSame(2, $singleIngredientQueries);
        $this->assertSame($singleIngredientQueries, $sevenIngredientQueries);

        $res->assertJsonPath('reference_period', '2026-12')
            ->assertJsonPath('reference_start', '2026-12-01')
            ->assertJsonPath('reference_end', '2026-12-31')
            ->assertJsonPath('is_read_only', true)
            ->assertJsonMissingPath('note')
            ->assertJsonCount(7, 'items');

        $byId = collect($res->json('items'))->keyBy('ingredient_id');

        // 1. Same day two prices
        $sd = $byId[$sameDaySku->id];
        $this->assertTrue($sd['same_day_order_ambiguous']);
        $this->assertSame(['2026-12-15'], $sd['multi_price_dates']);
        $this->assertCount(1, $sd['daily_trend']);
        $this->assertSame('2026-12-15', $sd['daily_trend'][0]['date']);
        $this->assertEquals(30000, $sd['daily_trend'][0]['min_buy_price']);
        $this->assertEquals(35000, $sd['daily_trend'][0]['max_buy_price']);
        $this->assertEquals(33000, $sd['daily_trend'][0]['weighted_avg_buy_price']);
        $this->assertTrue($sd['daily_trend'][0]['is_multi_price']);
        $this->assertCount(2, $sd['transactions']);
        $this->assertEquals(30000, $sd['min_buy_price']);
        $this->assertEquals(35000, $sd['max_buy_price']);
        $this->assertEquals(33000, $sd['weighted_avg_buy_price']);
        $this->assertStringNotContainsString('2026-11-30', json_encode($sd['transactions']));

        // 2. Gram to kg conversion
        $gr = $byId[$gramSku->id];
        $this->assertEquals(32000, $gr['min_buy_price']);
        $this->assertEquals(40000, $gr['max_buy_price']);
        $this->assertEquals(34000, $gr['weighted_avg_buy_price']);
        $this->assertEquals(2, array_sum(array_column($gr['transactions'], 'normalized_quantity')));
        $this->assertSame(['2026-12-12'], $gr['multi_price_dates']);
        $this->assertCount(2, $gr['transactions']);

        // 3. Mixed compatible + incompatible unit
        $mix = $byId[$mixedUnitSku->id];
        $this->assertSame(1, $mix['comparable_lines_count']);
        $this->assertSame(1, $mix['incompatible_lines_count']);
        $this->assertSame([], $mix['multi_price_dates']);
        $this->assertCount(1, $mix['daily_trend']);
        $this->assertFalse($mix['daily_trend'][0]['is_multi_price']);
        $this->assertEquals(28000, $mix['min_buy_price']);
        $this->assertEquals(28000, $mix['max_buy_price']);
        $this->assertEquals(28000, $mix['weighted_avg_buy_price']);
        $this->assertCount(2, $mix['transactions']);

        // 4. Only incompatible unit
        $inc = $byId[$onlyIncompatSku->id];
        $this->assertSame(0, $inc['comparable_lines_count']);
        $this->assertSame(1, $inc['incompatible_lines_count']);
        $this->assertSame([], $inc['multi_price_dates']);
        $this->assertSame([], $inc['daily_trend']);
        $this->assertNull($inc['min_buy_price']);
        $this->assertNull($inc['max_buy_price']);
        $this->assertNull($inc['weighted_avg_buy_price']);
        $this->assertFalse($inc['transactions'][0]['comparable']);
        $this->assertNull($inc['transactions'][0]['normalized_unit_price']);

        // 5. Empty month (prior/next/draft excluded)
        $emp = $byId[$emptySku->id];
        $this->assertSame(0, $emp['period_transaction_count']);
        $this->assertSame([], $emp['transactions']);
        $this->assertSame([], $emp['multi_price_dates']);
        $this->assertSame([], $emp['daily_trend']);
        $this->assertNull($emp['min_buy_price']);
        $this->assertNull($emp['max_buy_price']);
        $this->assertNull($emp['weighted_avg_buy_price']);

        // 7. Seventh SKU (31 Des diterima 2 Jan tetap masuk Des 2026)
        $sev = $byId[$seventhSku->id];
        $this->assertSame(1, $sev['period_transaction_count']);
        $this->assertSame([], $sev['multi_price_dates']);
        $this->assertCount(1, $sev['daily_trend']);
        $this->assertSame('2026-12-31', $sev['daily_trend'][0]['date']);
        $this->assertEquals(18500, $sev['daily_trend'][0]['weighted_avg_buy_price']);
        $this->assertEquals(18500, $sev['min_buy_price']);
        $this->assertEquals(18500, $sev['max_buy_price']);
        $this->assertEquals(18500, $sev['weighted_avg_buy_price']);
        $this->assertSame('2026-12-31', $sev['transactions'][0]['purchase_date']);

        // Uji pergantian tanggal khusus: 2027-01-15 -> Des 2026, 2027-03-31 -> Feb 2027 (bukan Mar!)
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-01-15', 'ingredient_ids' => [$seventhSku->id]]))
            ->assertOk()
            ->assertJsonPath('reference_period', '2026-12')
            ->assertJsonPath('reference_start', '2026-12-01')
            ->assertJsonPath('reference_end', '2026-12-31');

        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query(['starts_on' => '2027-03-31', 'ingredient_ids' => [$seventhSku->id]]))
            ->assertOk()
            ->assertJsonPath('reference_period', '2027-02')
            ->assertJsonPath('reference_start', '2027-02-01')
            ->assertJsonPath('reference_end', '2027-02-28');

        // Jaminan baca-saja: tidak ada perubahan kontrak, penerimaan, atau pesanan
        $this->assertSame($beforePeriods, DB::table('price_periods')->get()->toJson());
        $this->assertSame($beforeReceipts, DB::table('material_receipts')->count());
        $this->assertSame($beforeOrders, DB::table('supply_orders')->count());
    }

    public function test_purchase_reference_marks_earlier_multi_price_dates_without_changing_main_analytics_latest(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Pasar Tren', 'is_active' => true]);
        $sku = Ingredient::query()->create([
            'name' => 'Cabai Merah Tren', 'unit' => 'kg', 'minimum_stock' => 0,
            'current_stock' => 10, 'standard_price' => 40000, 'is_active' => true,
        ]);

        $mkReceipt = static function (string $num, string $purchaseDate) use ($vendor, $admin, $gudang): MaterialReceipt {
            return MaterialReceipt::query()->create([
                'receipt_number' => $num, 'supplier_id' => $vendor->id,
                'purchase_date' => $purchaseDate, 'receipt_date' => $purchaseDate,
                'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id,
                'confirmed_by' => $gudang->id, 'confirmed_at' => $purchaseDate.' 08:00:00',
            ]);
        };

        // Multi-harga pada tanggal lebih awal (5 Des 2026): 1 kg @ 40.000 & 3 kg @ 48.000 -> rerata 46.000
        $earlyA = $mkReceipt('RC-EARLY-1', '2026-12-05');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $earlyA->id, 'ingredient_id' => $sku->id, 'quantity' => 1, 'unit' => 'kg', 'unit_price' => 40000, 'condition' => MaterialCondition::Baik]);
        $earlyB = $mkReceipt('RC-EARLY-2', '2026-12-05');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $earlyB->id, 'ingredient_id' => $sku->id, 'quantity' => 3, 'unit' => 'kg', 'unit_price' => 48000, 'condition' => MaterialCondition::Baik]);

        // Penerimaan dengan receipt_date di dalam bulan acuan tetapi purchase_date sesudah akhir bulan wajib dikecualikan di SQL maupun hasil akhir
        $postEndPurchase = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-POST-END-PURCHASE', 'supplier_id' => $vendor->id,
            'purchase_date' => '2027-01-02', 'receipt_date' => '2026-12-30',
            'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id,
            'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-30 09:00:00',
        ]);
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $postEndPurchase->id, 'ingredient_id' => $sku->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 99000, 'condition' => MaterialCondition::Baik]);

        // Satu harga pada tanggal terakhir (20 Des 2026): 2 kg @ 50.000
        $latest = $mkReceipt('RC-LATEST-1', '2026-12-20');
        MaterialReceiptDetail::query()->create(['material_receipt_id' => $latest->id, 'ingredient_id' => $sku->id, 'quantity' => 2, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik]);

        $res = $this->actingAs($admin)->getJson(route('admin.price-periods.purchase-reference').'?'.http_build_query([
            'starts_on' => '2027-01-01',
            'ingredient_ids' => [$sku->id],
        ]))->assertOk();

        $item = $res->json('items.0');
        $this->assertFalse($item['same_day_order_ambiguous']);
        $this->assertSame(['2026-12-05'], $item['multi_price_dates']);
        $this->assertCount(2, $item['daily_trend']);
        $this->assertSame('2026-12-05', $item['daily_trend'][0]['date']);
        $this->assertEquals(40000, $item['daily_trend'][0]['min_buy_price']);
        $this->assertEquals(48000, $item['daily_trend'][0]['max_buy_price']);
        $this->assertEquals(46000, $item['daily_trend'][0]['weighted_avg_buy_price']);
        $this->assertSame(2, $item['daily_trend'][0]['line_count']);
        $this->assertTrue($item['daily_trend'][0]['is_multi_price']);
        $this->assertSame('2026-12-20', $item['daily_trend'][1]['date']);
        $this->assertEquals(50000, $item['daily_trend'][1]['weighted_avg_buy_price']);
        $this->assertSame(1, $item['daily_trend'][1]['line_count']);
        $this->assertFalse($item['daily_trend'][1]['is_multi_price']);
        $this->assertCount(3, $item['transactions']);

        // Definisi latest pada analitik utama tidak berubah (tetap 50.000, tidak ambigu)
        $marginRes = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $riskItem = collect($marginRes->viewData('page')['props']['purchasePriceAnalytics']['items'])->firstWhere('ingredient_id', $sku->id);
        $this->assertNotNull($riskItem);
        $this->assertFalse($riskItem['same_day_order_ambiguous']);
        $this->assertEquals(50000, $riskItem['latest_buy_price']);
        $this->assertSame('2026-12-20', $riskItem['latest_buy_date']);
    }

    public function test_price_lookup_distinguishes_customer_contract_scope_from_global_fallback(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsContract = Customer::factory()->create(['name' => 'RS Khusus Kontrak', 'is_active' => true]);
        $rsGlobal = Customer::factory()->create(['name' => 'RS Ikut Umum', 'is_active' => true]);
        $userContract = User::factory()->customer($rsContract->id)->create();
        $userGlobal = User::factory()->customer($rsGlobal->id)->create();
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'is_active' => true]);

        $this->actingAs($admin);
        $this->post('/admin/price-periods', [
            'customer_id' => null,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'prices' => [$ayam->id => 39000],
        ])->assertSessionHasNoErrors();
        $globalId = (int) DB::table('price_periods')->whereNull('customer_id')->value('id');
        $this->post("/admin/price-periods/{$globalId}/publish")->assertSessionHasNoErrors();

        $this->post('/admin/price-periods', [
            'customer_id' => $rsContract->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'prices' => [$ayam->id => 43500],
        ])->assertSessionHasNoErrors();
        $customerId = (int) DB::table('price_periods')->where('customer_id', $rsContract->id)->value('id');
        $this->post("/admin/price-periods/{$customerId}/publish")->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->getJson(route('admin.price-periods.lookup', ['date' => '2027-01-15', 'customer_id' => $rsContract->id]))
            ->assertOk()
            ->assertJsonPath('scope', 'customer')
            ->assertJsonPath('customerId', $rsContract->id)
            ->assertJsonPath("prices.{$ayam->id}.price", 43500);

        $this->actingAs($admin)
            ->getJson(route('admin.price-periods.lookup', ['date' => '2027-01-15', 'customer_id' => $rsGlobal->id]))
            ->assertOk()
            ->assertJsonPath('scope', 'global')
            ->assertJsonPath('customerId', null)
            ->assertJsonPath("prices.{$ayam->id}.price", 39000);

        $this->actingAs($userContract)
            ->getJson('/portal/orders/intake-prices?date=2027-01-15')
            ->assertOk()
            ->assertHeader('X-Price-Scope', 'customer')
            ->assertJsonPath("{$ayam->id}.price", 43500);

        $this->actingAs($userGlobal)
            ->getJson('/portal/orders/intake-prices?date=2027-01-15')
            ->assertOk()
            ->assertHeader('X-Price-Scope', 'global')
            ->assertJsonPath("{$ayam->id}.price", 39000);
    }
}
