<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mengganti istilah "MBG" menjadi "Katering" pada nama master produk aktif/existing
     * tanpa mengubah snapshot historis pada production_plan_details.
     */
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        $products = DB::table('products')
            ->where('name', 'like', '%MBG%')
            ->get(['id', 'name']);

        foreach ($products as $product) {
            $updatedName = preg_replace('/\bMBG\b/u', 'Katering', (string) $product->name) ?? (string) $product->name;
            $updatedName = preg_replace('/\s{2,}/', ' ', trim($updatedName)) ?? trim($updatedName);

            if ($updatedName !== $product->name) {
                DB::table('products')
                    ->where('id', $product->id)
                    ->update(['name' => $updatedName]);
            }
        }
    }

    public function down(): void
    {
        // Tidak membalikkan normalisasi terminologi agar data master tetap konsisten.
    }
};
