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

    public function test_carry_seeder_falls_back_to_published_global_december_when_hospital_december_missing(): void
    {
        $customers = collect(['HTKP', 'HKPN', 'HPSN', 'HBBD'])
            ->map(fn (string $code): Customer => Customer::factory()->create([
                'nota_code' => $code,
                'is_active' => true,
            ]));

        $globalPrices = json_encode([
            1 => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 45000],
            2 => ['name' => 'Wortel', 'unit' => 'kg', 'price' => 12000],
        ], JSON_THROW_ON_ERROR);

        DB::table('price_periods')->insert([
            'customer_id' => null,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'prices' => $globalPrices,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(CarryDecemberHospitalPricesSeeder::class);
        $this->seed(CarryDecemberHospitalPricesSeeder::class);

        $rows = DB::table('price_periods')
            ->where('starts_on', '2027-01-01')
            ->where('ends_on', '2027-01-31')
            ->whereNotNull('customer_id')
            ->whereNotNull('published_at')
            ->get();

        $this->assertCount(4, $rows);
        $this->assertEqualsCanonicalizing(
            $customers->pluck('id')->all(),
            $rows->pluck('customer_id')->all(),
        );
        foreach ($rows as $row) {
            $this->assertSame(
                json_decode($globalPrices, true, 512, JSON_THROW_ON_ERROR),
                json_decode($row->prices, true, 512, JSON_THROW_ON_ERROR),
            );
        }
    }

    public function test_carry_seeder_does_not_overwrite_existing_published_january_contract(): void
    {
        $existingPrices = [1 => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 52000]];
        $decemberPrices = [1 => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 45000]];

        foreach (['HTKP', 'HKPN', 'HPSN', 'HBBD'] as $code) {
            $customer = Customer::factory()->create(['nota_code' => $code, 'is_active' => true]);
            DB::table('price_periods')->insert([
                'customer_id' => $customer->id,
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-31',
                'prices' => json_encode($decemberPrices, JSON_THROW_ON_ERROR),
                'published_at' => now(),
            ]);
            if ($code === 'HTKP') {
                DB::table('price_periods')->insert([
                    'customer_id' => $customer->id,
                    'starts_on' => '2027-01-01',
                    'ends_on' => '2027-01-31',
                    'prices' => json_encode($existingPrices, JSON_THROW_ON_ERROR),
                    'published_at' => now(),
                ]);
            }
        }

        $this->seed(CarryDecemberHospitalPricesSeeder::class);

        $rows = DB::table('price_periods')
            ->where('starts_on', '2027-01-01')
            ->whereNotNull('published_at')
            ->get();
        $htkpId = Customer::where('nota_code', 'HTKP')->value('id');

        $this->assertCount(4, $rows);
        $htkpRow = $rows->firstWhere('customer_id', $htkpId);
        $this->assertNotNull($htkpRow);
        $this->assertSame($existingPrices, json_decode($htkpRow->prices, true, 512, JSON_THROW_ON_ERROR));
    }
}
