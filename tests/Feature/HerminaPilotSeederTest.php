<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use Database\Seeders\HerminaPilotSeeder;
use Database\Seeders\PtMasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HerminaPilotSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_pilot_extends_existing_demo_once_without_changing_existing_logins(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $this->seed(PtMasDemoSeeder::class);
        $this->assertDatabaseMissing('ingredients', ['cost_incomplete' => true]);
        $this->assertDatabaseMissing('supply_order_items', ['is_cost_complete' => false]);
        $existing = User::orderBy('id')->pluck('password', 'id');
        $orders = SupplyOrder::count();

        $this->seed(HerminaPilotSeeder::class);
        $stocks = Ingredient::orderBy('id')->pluck('current_stock', 'id');
        $this->seed(HerminaPilotSeeder::class);

        $hospitals = Customer::whereIn('nota_code', ['HTKP', 'HKPN', 'HPSN', 'HBBD'])->pluck('id');
        $this->assertCount(4, $hospitals);
        $this->assertSame(4, User::whereIn('customer_id', $hospitals)->where('role', 'customer')->distinct()->count('customer_id'));
        $this->assertSame(4, DB::table('price_periods')->whereIn('customer_id', $hospitals)->count());
        $this->assertSame(4, SupplyOrder::whereIn('customer_id', $hospitals)->where('status', 'delivered')->count());
        $this->assertSame($orders + 4, SupplyOrder::count());
        $this->assertSame(27500.0, (float) SupplyOrder::where('external_po_number', 'DEMO-HERMINA-HPSN')->sole()->total_sell_amount);
        $this->assertSame(33125.0, (float) SupplyOrder::where('external_po_number', 'DEMO-HERMINA-HBBD')->sole()->total_sell_amount);
        $this->assertEquals($existing, User::whereIn('id', $existing->keys())->orderBy('id')->pluck('password', 'id'));
        $this->assertEquals($stocks, Ingredient::orderBy('id')->pluck('current_stock', 'id'));
    }

    public function test_standalone_pilot_delivers_with_complete_costs_and_current_prices(): void
    {
        $this->travelTo('2027-02-15 09:00:00');
        User::factory()->admin()->create();

        $this->seed(HerminaPilotSeeder::class);

        $this->assertSame(4, DB::table('price_periods')->where('starts_on', '2027-02-01')->where('ends_on', '2027-02-28')->count());
        $orders = SupplyOrder::with('items.ingredient')->get();
        $this->assertCount(4, $orders);
        foreach ($orders as $order) {
            $item = $order->items->sole();
            $ingredient = $item->ingredient;
            $this->assertFalse($ingredient->cost_incomplete);
            $this->assertGreaterThan(0, (float) $ingredient->standard_price);
            $this->assertSame((float) $ingredient->standard_price, (float) $ingredient->average_unit_cost);
            $this->assertSame((float) $ingredient->current_stock * (float) $ingredient->average_unit_cost, (float) $ingredient->inventory_value);
            $this->assertTrue($item->is_cost_complete);
            $this->assertSame($ingredient->average_unit_cost, $item->unit_cost_snapshot);
        }
    }

    public function test_production_is_blocked(): void
    {
        app()->instance('env', 'production');
        $this->expectException(RuntimeException::class);
        (new HerminaPilotSeeder)->run();
    }
}
