<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingredients', function (Blueprint $table): void {
            if (! Schema::hasColumn('ingredients', 'average_unit_cost')) {
                $table->decimal('average_unit_cost', 14, 4)->nullable()->after('standard_price');
            }

            if (! Schema::hasColumn('ingredients', 'inventory_value')) {
                $table->decimal('inventory_value', 16, 2)->nullable()->after('average_unit_cost');
            }

            if (! Schema::hasColumn('ingredients', 'cost_incomplete')) {
                $table->boolean('cost_incomplete')->default(false)->after('inventory_value');
            }
        });

        Schema::table('supply_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('supply_order_items', 'unit_cost_snapshot')) {
                $table->decimal('unit_cost_snapshot', 14, 4)->nullable()->after('unit_cost_price');
            }

            if (! Schema::hasColumn('supply_order_items', 'is_cost_complete')) {
                $table->boolean('is_cost_complete')->default(true)->after('subtotal_cost');
            }
        });

        if (Schema::hasTable('material_receipts')) {
            Schema::table('material_receipts', function (Blueprint $table): void {
                if (! Schema::hasColumn('material_receipts', 'purchase_date')) {
                    $table->date('purchase_date')->nullable()->after('receipt_date');
                }
            });

            if (! Schema::hasIndex('material_receipts', 'material_receipts_purchase_date_idx')) {
                Schema::table('material_receipts', function (Blueprint $table): void {
                    $table->index('purchase_date', 'material_receipts_purchase_date_idx');
                });
            }
        }

        if (Schema::hasTable('monthly_invoices') && ! Schema::hasIndex('monthly_invoices', 'monthly_invoices_status_paid_date_idx')) {
            Schema::table('monthly_invoices', function (Blueprint $table): void {
                $table->index(['status', 'paid_date'], 'monthly_invoices_status_paid_date_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('monthly_invoices') && Schema::hasIndex('monthly_invoices', 'monthly_invoices_status_paid_date_idx')) {
            Schema::table('monthly_invoices', function (Blueprint $table): void {
                $table->dropIndex('monthly_invoices_status_paid_date_idx');
            });
        }

        if (Schema::hasTable('material_receipts')) {
            if (Schema::hasIndex('material_receipts', 'material_receipts_purchase_date_idx')) {
                Schema::table('material_receipts', function (Blueprint $table): void {
                    $table->dropIndex('material_receipts_purchase_date_idx');
                });
            }

            if (Schema::hasColumn('material_receipts', 'purchase_date')) {
                Schema::table('material_receipts', function (Blueprint $table): void {
                    $table->dropColumn('purchase_date');
                });
            }
        }

        Schema::table('supply_order_items', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                'unit_cost_snapshot',
                'is_cost_complete',
            ], static fn (string $col): bool => Schema::hasColumn('supply_order_items', $col)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('ingredients', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                'average_unit_cost',
                'inventory_value',
                'cost_incomplete',
            ], static fn (string $col): bool => Schema::hasColumn('ingredients', $col)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
