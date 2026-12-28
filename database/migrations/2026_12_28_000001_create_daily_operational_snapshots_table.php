<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_operational_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->date('snapshot_date')->index();
            $table->string('scope_key', 32);
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->unsignedInteger('po_incoming_count')->default(0);
            $table->unsignedInteger('nota_final_count')->default(0);
            $table->decimal('revenue_amount', 16, 2)->default(0);
            $table->decimal('cogs_amount', 16, 2)->default(0);
            $table->decimal('gross_profit_amount', 16, 2)->default(0);
            $table->decimal('other_expense_amount', 16, 2)->default(0);
            $table->decimal('estimated_net_profit', 16, 2)->default(0);
            $table->decimal('inventory_value', 16, 2)->default(0);
            $table->unsignedInteger('low_stock_sku_count')->default(0);
            $table->boolean('is_cost_complete')->default(true);
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['snapshot_date', 'scope_key'], 'daily_snapshots_date_scope_unique');
            $table->index(['customer_id', 'snapshot_date'], 'daily_snapshots_customer_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_operational_snapshots');
    }
};
