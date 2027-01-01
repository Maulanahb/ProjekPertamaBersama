<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_periods', function (Blueprint $table): void {
            if (! Schema::hasColumn('price_periods', 'reference_start')) {
                $table->date('reference_start')->nullable()->after('ends_on');
            }
            if (! Schema::hasColumn('price_periods', 'reference_end')) {
                $table->date('reference_end')->nullable()->after('reference_start');
            }
        });
    }

    public function down(): void
    {
        Schema::table('price_periods', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['reference_start', 'reference_end'],
                static fn (string $col): bool => Schema::hasColumn('price_periods', $col),
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
