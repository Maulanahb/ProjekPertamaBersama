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

    public function test_admin_adds_new_goods_only_to_the_po_period_without_changing_existing_prices(): void
    {
        $item = Ingredient::create(['name' => 'Ayam', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $draft = OrderIntake::create(['customer_id' => Customer::factory()->create()->id, 'source_type' => 'manual', 'status' => 'needs_review']);
        $url = route('order-intakes.ingredient', $draft);
        $data = ['name' => 'Selada Romaine', 'category' => 'Sayuran', 'unit' => 'kg', 'selling_price' => 25000, 'order_date' => '2027-01-05'];
        $this->actingAs(User::factory()->admin()->create());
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
        $this->actingAs(User::factory()->admin()->create());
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

    public function test_pending_catalog_order_retains_previous_price_after_a_new_publication(): void
    {
        $this->travelTo(Carbon::parse('2027-01-09 10:00'));
        $admin = User::factory()->admin()->create();
        $item = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->actingAs($admin)->post('/admin/price-periods', ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prices' => [$item->id => 41000]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->customer(Customer::factory()->create()->id)->create())
            ->post(route('portal.orders.store-catalog'), ['delivery_date' => '2027-01-10', 'items' => [['ingredient_id' => $item->id, 'quantity' => 3]]])->assertSessionHasNoErrors();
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
        $admin = User::factory()->admin()->create();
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
        $admin = User::factory()->create(['role' => UserRole::Admin]);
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
}
