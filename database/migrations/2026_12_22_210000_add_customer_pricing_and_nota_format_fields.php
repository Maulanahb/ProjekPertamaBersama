<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_periods', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->after('id')->constrained('customers')->nullOnDelete();
            $table->index(['customer_id', 'starts_on']);
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->string('nota_code', 20)->nullable()->after('city');
            $table->json('nota_categories')->nullable()->after('nota_code');
        });

        Schema::table('order_intakes', function (Blueprint $table): void {
            $table->string('nota_category', 40)->nullable()->after('external_po_number');
        });

        Schema::table('supply_orders', function (Blueprint $table): void {
            $table->string('nota_category', 40)->nullable()->after('nota_number');
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table): void {
            $table->dropColumn('nota_category');
        });

        Schema::table('order_intakes', function (Blueprint $table): void {
            $table->dropColumn('nota_category');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['nota_code', 'nota_categories']);
        });

        Schema::table('price_periods', function (Blueprint $table): void {
            $table->dropIndex(['customer_id', 'starts_on']);
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
