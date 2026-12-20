<?php

namespace Tests;

use App\Models\Ingredient;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** @param array<int,int> $prices */
    protected function publishTestPrices(array $prices): void
    {
        $items = Ingredient::whereIn('id', array_keys($prices))->get();
        $rows = $items->mapWithKeys(fn ($item): array => [$item->id => ['name' => $item->name, 'unit' => $item->unit, 'price' => $prices[$item->id]]]);
        DB::table('price_periods')->insert([
            'starts_on' => '2026-01-01', 'ends_on' => '2030-12-31', 'published_at' => now(), 'prices' => $rows->toJson(),
        ]);
    }
}
