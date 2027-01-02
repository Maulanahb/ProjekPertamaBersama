<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('order_intakes', function (Blueprint $table): void {
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->index('submitted_at', 'order_intakes_submitted_at_index');
        });

        DB::table('order_intakes')
            ->where('status', '!=', 'customer_draft')
            ->whereNull('submitted_at')
            ->update(['submitted_at' => DB::raw('created_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_intakes', function (Blueprint $table): void {
            $table->dropIndex('order_intakes_submitted_at_index');
            $table->dropColumn('submitted_at');
        });
    }
};
