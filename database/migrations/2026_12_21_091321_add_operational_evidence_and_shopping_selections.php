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
        Schema::create('operational_evidence', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record_id');
            $table->string('path');
            $table->timestamp('created_at');
            $table->index(['kind', 'record_id']);
        });
        Schema::create('delivery_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->string('reason', 500);
            $table->json('changes');
            $table->timestamp('created_at');
        });
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->boolean('shopping_selected')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('supply_orders', fn (Blueprint $table) => $table->dropColumn('shopping_selected'));
        Schema::dropIfExists('delivery_corrections');
        Schema::dropIfExists('operational_evidence');
    }
};
