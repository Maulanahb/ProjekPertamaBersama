<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Ingredient;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PublishHtkpDecemberPricesSeeder extends Seeder
{
    private const TARGET = '86de6c76462565f54e0245ccac4dadf593c687537a17e7efb4a408bbd9cbc286';

    public function run(): void
    {
        if (! app()->environment('local', 'testing') && ! (app()->environment('staging') && getenv('PTMAS_HTKP') === 'develop'
            && DB::getDriverName() === 'pgsql' && preg_match('/(^|[_-])(dev|develop|staging)([_-]|$)/i', DB::getDatabaseName()))) {
            throw new RuntimeException('Hanya untuk data demo develop atau lokal.');
        }

        DB::transaction(function (): void {
            $customer = Customer::where('nota_code', 'HTKP')->where('is_active', true)->lockForUpdate()->sole();
            $periods = DB::table('price_periods')->where('customer_id', $customer->id)
                ->where('starts_on', '<=', '2026-12-31')->where('ends_on', '>=', '2026-12-01')->lockForUpdate()->get();
            foreach ($periods as $period) {
                if (! $period->published_at) {
                    continue;
                }
                if ($period->starts_on !== '2026-12-01' || $period->ends_on !== '2026-12-31') {
                    throw new RuntimeException('Periode HTKP bertumpang tindih.');
                }
                if ($this->fingerprint(json_decode($period->prices, true, 512, JSON_THROW_ON_ERROR)) === self::TARGET) {
                    $this->command?->info('HTKP Desember 2026 sudah terbit (515).');

                    return;
                }
            }

            $keyPath = storage_path('app/.htkp-dec-2026.key');
            if (! app()->environment('staging') || ! is_file($keyPath)) {
                throw new RuntimeException('Kunci impor staging tidak tersedia.');
            }
            $encrypted = file_get_contents(database_path('seeders/data/htkp-dec-2026.sealed'));
            $plain = sodium_crypto_box_seal_open($encrypted, file_get_contents($keyPath));
            if ($plain === false) {
                throw new RuntimeException('Katalog terenkripsi tidak valid.');
            }
            $rows = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
            if (count($rows) !== 515 || $this->fingerprint($rows) !== self::TARGET) {
                throw new RuntimeException('Katalog tidak sesuai Excel HTKP.');
            }

            $catalog = Ingredient::where('is_active', true)->orderBy('id')->lockForUpdate()
                ->get(['id', 'name', 'unit'])->keyBy(fn (Ingredient $item): string => mb_strtolower(trim($item->name).'|'.trim($item->unit)));
            $prices = [];
            foreach ($rows as $row) {
                $key = mb_strtolower(trim($row['name']).'|'.trim($row['unit']));
                $item = $catalog->get($key) ?? Ingredient::create([
                    'name' => $row['name'], 'unit' => $row['unit'], 'is_active' => true,
                    'current_stock' => 0, 'minimum_stock' => 0,
                ]);
                $prices[$item->id] = $row;
            }
            if (count($prices) !== 515) {
                throw new RuntimeException('Pemetaan bahan tidak lengkap.');
            }

            DB::table('price_periods')->whereIn('id', $periods->pluck('id'))->whereNotNull('published_at')
                ->update(['published_at' => null, 'updated_at' => now()]);
            DB::table('price_periods')->insert([
                'customer_id' => $customer->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
                'prices' => json_encode($prices, JSON_THROW_ON_ERROR), 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->command?->info('HTKP Desember 2026 terbit (515).');
        });
    }

    /** @param array<int,array{name:string,unit:string,price:float}> $prices */
    private function fingerprint(array $prices): string
    {
        $rows = [];
        foreach ($prices as $row) {
            $rows[] = mb_strtolower(trim($row['name']).'|'.trim($row['unit'])).'|'.number_format($row['price'], 2, '.', '');
        }
        sort($rows, SORT_STRING);

        return hash('sha256', implode("\n", $rows));
    }
}
