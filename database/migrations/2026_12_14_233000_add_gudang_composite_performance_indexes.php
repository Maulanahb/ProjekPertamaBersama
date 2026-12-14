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
            'material_requests' => [
                'idx_material_requests_status_date' => ['status', 'request_date'],
                'idx_material_requests_plan_status' => ['production_plan_id', 'status'],
            ],
            'ingredient_stock_transactions' => [
                'idx_stock_tx_ing_date_id' => ['ingredient_id', 'transaction_date', 'id'],
                'idx_stock_tx_ref' => ['reference_type', 'reference_id'],
            ],
            'purchase_orders' => [
                'idx_purchase_orders_mr_id' => ['material_request_id'],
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
