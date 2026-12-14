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
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'material_request_id')) {
                $table->foreignId('material_request_id')
                    ->nullable()
                    ->after('vendor_id')
                    ->constrained('material_requests')
                    ->nullOnDelete();
            }
        });

        Schema::table('material_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('material_requests', 'approved_by')) {
                $table->foreignId('approved_by')
                    ->nullable()
                    ->after('requested_by')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('material_requests', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('purchase_orders', 'material_request_id')) {
                $table->dropConstrainedForeignId('material_request_id');
            }
        });

        Schema::table('material_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('material_requests', 'approved_by')) {
                $table->dropConstrainedForeignId('approved_by');
            }
            if (Schema::hasColumn('material_requests', 'approved_at')) {
                $table->dropColumn('approved_at');
            }
        });
    }
};
