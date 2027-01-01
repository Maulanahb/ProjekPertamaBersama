<?php

namespace Tests\Feature;

use App\Models\Customer;
use Database\Seeders\CarryDecemberHospitalPricesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HospitalJanuaryPricesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_published_prices_carry_forward_per_hospital_once(): void
    {
        foreach (['HTKP', 'HKPN', 'HPSN', 'HBBD'] as $code) {
            $customer = Customer::factory()->create(['nota_code' => $code, 'is_active' => true]);
            DB::table('price_periods')->insert(['customer_id' => $customer->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
                'prices' => json_encode([1 => ['price' => $customer->id * 100]], JSON_THROW_ON_ERROR), 'published_at' => now()]);
        }
        $this->seed(CarryDecemberHospitalPricesSeeder::class);
        $this->seed(CarryDecemberHospitalPricesSeeder::class);
        $rows = DB::table('price_periods')->where('starts_on', '2027-01-01')->whereNotNull('published_at')->get();
        $this->assertCount(4, $rows);
        foreach ($rows as $row) {
            $this->assertSame($row->customer_id * 100, json_decode($row->prices, true)[1]['price']);
        }
    }
}
