<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_periods', function (Blueprint $table): void {
            $table->id();
            $table->date('starts_on')->index();
            $table->date('ends_on');
            $table->json('prices');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('supply_order_items', function (Blueprint $table): void {
            $table->foreignId('price_period_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('price_period_id');
        });
        Schema::dropIfExists('price_periods');
    }
};
