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
        Schema::create('receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_receipt_detail_id')->constrained()->restrictOnDelete();
            $table->foreignId('supply_order_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->foreignId('created_by')->constrained('users');
            $table->index('supply_order_item_id');
            $table->timestamps();
        });
        Schema::table('material_receipts', function (Blueprint $table) {
            $table->json('purchase_review')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipt_allocations');
        Schema::table('material_receipts', function (Blueprint $table) {
            $table->dropColumn('purchase_review');
        });
    }
};
