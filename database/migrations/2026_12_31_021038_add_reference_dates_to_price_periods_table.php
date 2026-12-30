<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_periods', function (Blueprint $table): void {
            $table->date('reference_start')->nullable()->after('ends_on');
            $table->date('reference_end')->nullable()->after('reference_start');
        });
    }

    public function down(): void
    {
        Schema::table('price_periods', function (Blueprint $table): void {
            $table->dropColumn(['reference_start', 'reference_end']);
        });
    }
};
