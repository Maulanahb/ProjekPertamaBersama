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
        Schema::table('production_material_usages', function (Blueprint $table): void {
            if (! Schema::hasColumn('production_material_usages', 'remaining_quantity')) {
                $table->decimal('remaining_quantity', 10, 3)->default(0)->after('difference_quantity');
            }
            if (! Schema::hasColumn('production_material_usages', 'waste_quantity')) {
                $table->decimal('waste_quantity', 10, 3)->default(0)->after('remaining_quantity');
            }
            if (! Schema::hasColumn('production_material_usages', 'return_status')) {
                $table->string('return_status', 30)->default('none')->after('waste_quantity');
            }
            if (! Schema::hasColumn('production_material_usages', 'return_confirmed_by')) {
                $table->foreignId('return_confirmed_by')->nullable()->after('return_status')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('production_material_usages', 'return_confirmed_at')) {
                $table->timestamp('return_confirmed_at')->nullable()->after('return_confirmed_by');
            }
            if (! Schema::hasColumn('production_material_usages', 'return_notes')) {
                $table->text('return_notes')->nullable()->after('return_confirmed_at');
            }
            if (! Schema::hasColumn('production_material_usages', 'needs_review')) {
                $table->boolean('needs_review')->default(false)->after('return_notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_material_usages', function (Blueprint $table): void {
            if (Schema::hasColumn('production_material_usages', 'return_confirmed_by')) {
                $table->dropConstrainedForeignId('return_confirmed_by');
            }

            $dropCols = array_values(array_filter([
                'remaining_quantity',
                'waste_quantity',
                'return_status',
                'return_confirmed_at',
                'return_notes',
                'needs_review',
            ], fn (string $col): bool => Schema::hasColumn('production_material_usages', $col)));

            if ($dropCols !== []) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
