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

    public function test_production_is_blocked(): void
    {
        app()->instance('env', 'production');
        $this->expectException(RuntimeException::class);
        (new HerminaPilotSeeder)->run();
    }
}
