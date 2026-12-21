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
        Schema::table('material_receipts', function (Blueprint $table) {
            $table->string('submission_key', 64)->nullable()->unique();
            $table->string('receipt_fingerprint', 64)->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('material_receipts', function (Blueprint $table) {
            $table->dropUnique(['submission_key']);
            $table->dropUnique(['receipt_fingerprint']);
            $table->dropColumn(['submission_key', 'receipt_fingerprint']);
        });
    }
};
