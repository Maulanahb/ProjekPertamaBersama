<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('market_price_notes')) {
            return;
        }

        Schema::create('market_price_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->string('unit', 50);
            $table->date('date');
            $table->decimal('price', 15, 2);
            $table->string('reason', 500)->nullable();
            $table->foreignId('previous_id')->nullable()->constrained('market_price_notes')->restrictOnDelete();
            $table->unsignedTinyInteger('initial_slot')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(['ingredient_id', 'unit', 'date', 'initial_slot'], 'mpn_initial_slot_unique');
            $table->unique('previous_id', 'mpn_previous_id_unique');
            $table->index(['ingredient_id', 'date']);
            $table->index(['ingredient_id', 'unit', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_price_notes');
    }
};
