<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('production_material_usages')) {
            Schema::table('production_material_usages', function (Blueprint $table): void {
                $table->index(['return_status', 'updated_at'], 'pmu_return_status_updated_idx');
                $table->index(['needs_review', 'production_plan_id'], 'pmu_needs_review_plan_idx');
            });
        }

        if (Schema::hasTable('material_requests')) {
            Schema::table('material_requests', function (Blueprint $table): void {
                $table->index(['request_date', 'status'], 'mr_request_date_status_idx');
            });
        }

        if (Schema::hasTable('catering_orders')) {
            Schema::table('catering_orders', function (Blueprint $table): void {
                $table->index(['customer_id', 'status'], 'orders_customer_status_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('production_material_usages')) {
            Schema::table('production_material_usages', function (Blueprint $table): void {
                $table->dropIndex('pmu_return_status_updated_idx');
                $table->dropIndex('pmu_needs_review_plan_idx');
            });
        }

        if (Schema::hasTable('material_requests')) {
            Schema::table('material_requests', function (Blueprint $table): void {
                $table->dropIndex('mr_request_date_status_idx');
            });
        }

        if (Schema::hasTable('catering_orders')) {
            Schema::table('catering_orders', function (Blueprint $table): void {
                $table->dropIndex('orders_customer_status_idx');
            });
        }
    }
};
