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
        if (! Schema::hasTable('catering_order_details')) {
            Schema::create('catering_order_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('catering_order_id')->constrained('catering_orders')->cascadeOnDelete();
                $product = $table->foreignId('product_id');
                if (Schema::getConnection()->getDriverName() === 'sqlite' || Schema::hasTable('products')) {
                    $product->constrained('products')->cascadeOnDelete();
                }
                $table->integer('quantity');
                $table->decimal('unit_price', 12, 2);
                $table->decimal('subtotal', 12, 2);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catering_order_details');
    }
};
