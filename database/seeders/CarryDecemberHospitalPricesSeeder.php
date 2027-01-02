<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CarryDecemberHospitalPricesSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') && ! (app()->environment('staging')
            && getenv('PTMAS_JANUARY_PRICES') === 'develop' && DB::getDriverName() === 'pgsql'
            && preg_match('/(^|[_-])(dev|develop|staging)([_-]|$)/i', DB::getDatabaseName()))) {
            throw new RuntimeException('Hanya untuk data lokal dan develop.');
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (&$created, &$skipped): void {
            foreach (['HTKP', 'HKPN', 'HPSN', 'HBBD'] as $code) {
                $customer = Customer::where('nota_code', $code)->where('is_active', true)->lockForUpdate()->sole();
                $published = DB::table('price_periods')->where('customer_id', $customer->id)->whereNotNull('published_at');
                $december = (clone $published)->where('starts_on', '<=', '2026-12-31')
                    ->where('ends_on', '>=', '2026-12-31')
                    ->orderByDesc('starts_on')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();
                if ($december === null) {
                    $december = DB::table('price_periods')
                        ->whereNull('customer_id')
                        ->whereNotNull('published_at')
                        ->where('starts_on', '<=', '2026-12-31')
                        ->where('ends_on', '>=', '2026-12-31')
                        ->orderByDesc('starts_on')
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();
                }
                if ($december === null) {
                    throw new RuntimeException("Harga Desember 2026 terbit tidak ditemukan untuk {$code}.");
                }
                $prices = json_decode($december->prices, true, 512, JSON_THROW_ON_ERROR);
                if (! $prices) {
                    throw new RuntimeException('Harga Desember kosong.');
                }
                $january = (clone $published)->where('starts_on', '<=', '2027-01-31')
                    ->where('ends_on', '>=', '2027-01-01')->lockForUpdate()->get();
                foreach ($january as $period) {
                    if ($period->starts_on !== '2027-01-01' || $period->ends_on !== '2027-01-31') {
                        throw new RuntimeException('Periode Januari parsial harus ditinjau.');
                    }
                }
                if ($january->isNotEmpty()) {
                    $skipped++;

                    continue;
                }
                DB::table('price_periods')->insert([
                    'customer_id' => $customer->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31',
                    'prices' => $december->prices, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $created++;
            }
        });
        $this->command?->info("Kontrak RS Januari 2027: {$created} dibuat dari Desember 2026, {$skipped} dilewati (sudah ada).");
    }
}
