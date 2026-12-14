<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            $hasDuplicates = DB::table('production_plans')
                ->select('catering_order_id')
                ->whereNotNull('catering_order_id')
                ->whereNull('deleted_at')
                ->where('status', '!=', 'cancelled')
                ->groupBy('catering_order_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if (! $hasDuplicates) {
                DB::statement(
                    "CREATE UNIQUE INDEX IF NOT EXISTS production_plans_active_catering_order_unique
                     ON production_plans (catering_order_id)
                     WHERE catering_order_id IS NOT NULL AND status <> 'cancelled' AND deleted_at IS NULL"
                );

                return;
            }
        }

        Schema::table('production_plans', function (Blueprint $table): void {
            $table->index(['catering_order_id', 'status'], 'production_plans_order_status_idx');
        });
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS production_plans_active_catering_order_unique');
        }

        Schema::table('production_plans', function (Blueprint $table): void {
            try {
                $table->dropIndex('production_plans_order_status_idx');
            } catch (Throwable) {
                // Index mungkin tidak ada bila unique index parsial yang aktif.
            }
        });
    }
};
