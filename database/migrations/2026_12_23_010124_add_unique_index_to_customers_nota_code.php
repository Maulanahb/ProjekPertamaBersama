<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ubah string kosong/spasi legacy menjadi NULL agar tidak bentrok pada indeks unik.
        DB::table('customers')
            ->whereNotNull('nota_code')
            ->whereRaw("TRIM(nota_code) = ''")
            ->update(['nota_code' => null]);

        $duplicates = DB::table('customers')
            ->selectRaw('UPPER(TRIM(nota_code)) AS normalized_code')
            ->whereNotNull('nota_code')
            ->groupByRaw('UPPER(TRIM(nota_code))')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('normalized_code')
            ->all();

        if ($duplicates !== []) {
            $list = implode(', ', $duplicates);
            throw new RuntimeException("Tidak dapat menambahkan indeks unik pada customers.nota_code karena ditemukan kode duplikat: {$list}.");
        }

        DB::table('customers')
            ->whereNotNull('nota_code')
            ->select(['id', 'nota_code'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $normalized = Str::upper(trim((string) $row->nota_code));
                    if ($row->nota_code !== $normalized) {
                        DB::table('customers')
                            ->where('id', $row->id)
                            ->update(['nota_code' => $normalized]);
                    }
                }
            });

        Schema::table('customers', function (Blueprint $table): void {
            $table->unique('nota_code', 'customers_nota_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Catatan: normalisasi string kosong ke NULL dan huruf kapital tidak dikembalikan.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique('customers_nota_code_unique');
        });
    }
};
