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
            'catering_orders' => [
                'idx_catering_orders_delivery_status' => ['delivery_date', 'status'],
            ],
            'material_receipts' => [
                'idx_material_receipts_status_date' => ['status', 'receipt_date'],
            ],
            'customers' => [
                'idx_customers_active_name' => ['is_active', 'name'],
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
