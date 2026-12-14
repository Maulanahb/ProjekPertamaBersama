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
        Schema::table('catering_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('catering_orders', 'backdate_reason')) {
                $table->string('backdate_reason', 500)->nullable()->after('notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catering_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('catering_orders', 'backdate_reason')) {
                $table->dropColumn('backdate_reason');
            }
        });
    }
};
