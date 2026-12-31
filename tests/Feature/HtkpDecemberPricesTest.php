<?php

namespace Tests\Feature;

use App\Models\Customer;
use Database\Seeders\PublishHtkpDecemberPricesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HtkpDecemberPricesTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_contract_remains_published_without_staging_key(): void
    {
        $customer = Customer::factory()->create(['nota_code' => 'HTKP', 'is_active' => true]);
        $id = DB::table('price_periods')->insertGetId([
            'customer_id' => $customer->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'prices' => '[]', 'published_at' => now(),
        ]);
        try {
            $this->seed(PublishHtkpDecemberPricesSeeder::class);
            $this->fail('Kontrak yang berubah harus ditolak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Kunci impor staging tidak tersedia', $exception->getMessage());
        }
        $this->assertNotNull(DB::table('price_periods')->where('id', $id)->value('published_at'));
    }
}
