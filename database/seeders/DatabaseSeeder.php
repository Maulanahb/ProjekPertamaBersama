<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed database PT MAS Hospital Raw-Food Supply (294 SKU, 4 RS, 3 aktor).
     */
    public function run(): void
    {
        $this->call([
            PtMasDemoSeeder::class,
        ]);
    }
}
