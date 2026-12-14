<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return array<string, array<string, list<string>>>
     */
    private function indexDefinitions(): array
    {
        return [
            'production_plans' => [
                'idx_production_plans_date_status' => ['production_date', 'status'],
                'idx_production_plans_order_status' => ['catering_order_id', 'status'],
            ],
            'production_material_usages' => [
                'idx_material_usages_plan_ing' => ['production_plan_id', 'ingredient_id'],
                'idx_material_usages_return_status' => ['return_status'],
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexDefinitions() as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $indexes): void {
                foreach ($indexes as $indexName => $columns) {
                    $allExist = collect($columns)->every(fn (string $col): bool => Schema::hasColumn($tableName, $col));
                    if ($allExist && ! Schema::hasIndex($tableName, $indexName)) {
                        $table->index($columns, $indexName);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexDefinitions() as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $indexes): void {
                foreach (array_keys($indexes) as $indexName) {
                    if (Schema::hasIndex($tableName, $indexName)) {
                        $table->dropIndex($indexName);
                    }
                }
            });
        }
    }
};
