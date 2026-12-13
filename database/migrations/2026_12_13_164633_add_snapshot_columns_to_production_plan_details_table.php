<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('production_plan_details', function (Blueprint $table): void {
            if (! Schema::hasColumn('production_plan_details', 'product_name_snapshot')) {
                $table->string('product_name_snapshot')->nullable()->after('product_id');
            }
            if (! Schema::hasColumn('production_plan_details', 'selling_price_snapshot')) {
                $table->decimal('selling_price_snapshot', 15, 2)->nullable()->after('product_name_snapshot');
            }
            if (! Schema::hasColumn('production_plan_details', 'recipe_snapshot')) {
                $table->json('recipe_snapshot')->nullable()->after('planned_quantity');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_plan_details', function (Blueprint $table): void {
            $cols = array_values(array_filter(
                ['product_name_snapshot', 'selling_price_snapshot', 'recipe_snapshot'],
                fn (string $c): bool => Schema::hasColumn('production_plan_details', $c)
            ));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
