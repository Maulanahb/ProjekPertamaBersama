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

    private const SOURCE = 'cf3d4e3f5a1ad7b2032a28befae9aa26a517cd4d9e7b3d1747be42589e7575c8';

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
            $draft = null;
            $prices = null;
            foreach ($periods as $period) {
                if ($period->starts_on !== '2026-12-01' || $period->ends_on !== '2026-12-31') {
                    throw new RuntimeException('Periode HTKP bertumpang tindih.');
                }
                $rows = json_decode($period->prices, true, 512, JSON_THROW_ON_ERROR);
                $digest = $this->fingerprint($rows);
                if ($period->published_at && ! in_array($digest, [self::TARGET, '8978c0b9d783f85d8d476ff970e66e3f8b62fdaa7f71a309737b413ac88f050f'], true)) {
                    throw new RuntimeException('Harga HTKP berubah. Periksa sebelum mengganti.');
                }
                if ($digest === self::TARGET) {
                    if ($period->published_at) {
                        $this->command?->info('HTKP Desember 2026 sudah terbit (515).');

                        return;
                    }
                    $draft = $period->id;
                    $prices = $rows;
                }
            }

            if (! $prices) {
                $source = DB::table('price_periods')->where('customer_id', Customer::where('nota_code', 'HPSN')->sole()->id)
                    ->where('starts_on', '2026-12-01')->where('ends_on', '2026-12-31')->whereNotNull('published_at')->lockForUpdate()->sole();
                $prices = json_decode($source->prices, true, 512, JSON_THROW_ON_ERROR);
                $prices = array_map(static fn (array $row): array => [
                    'name' => $row['name'], 'unit' => $row['unit'], 'price' => $row['price'],
                ], $prices);
                if ($this->fingerprint($prices) === self::SOURCE) {
                    /** Dua harga Excel dibulatkan naik satu sen dibanding data demo. */
                    foreach ($prices as $id => $row) {
                        if (in_array(mb_strtolower(trim($row['name'])), ['udang', 'fermipan 11 g'], true)) {
                            $prices[$id]['price'] = round($row['price'] + 0.01, 2);
                        }
                    }
                }
            }
            if (count($prices) !== 515 || $this->fingerprint($prices) !== self::TARGET
                || Ingredient::whereIn('id', array_keys($prices))->where('is_active', true)->count() !== 515) {
                throw new RuntimeException('Katalog tidak sesuai Excel HTKP.');
            }
            DB::table('price_periods')->whereIn('id', $periods->pluck('id'))->whereNotNull('published_at')
                ->update(['published_at' => null, 'updated_at' => now()]);
            if ($draft) {
                DB::table('price_periods')->where('id', $draft)->update(['published_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('price_periods')->insert([
                    'customer_id' => $customer->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
                    'prices' => json_encode($prices, JSON_THROW_ON_ERROR), 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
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
