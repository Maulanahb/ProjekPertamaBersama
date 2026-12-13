<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('material_requests') || ! Schema::hasColumn('material_requests', 'production_plan_id')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE material_requests ALTER COLUMN production_plan_id DROP NOT NULL');

            return;
        }

        Schema::table('material_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('production_plan_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Sengaja tidak memaksa NOT NULL kembali karena data permintaan mandiri yang sah
        // boleh memiliki production_plan_id bernilai NULL.
    }
};
