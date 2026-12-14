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
        if (Schema::hasTable('material_requests')) {
            Schema::table('material_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('material_requests', 'rejected_by')) {
                    $table->foreignId('rejected_by')
                        ->nullable()
                        ->after('verified_by')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('material_requests', 'rejected_at')) {
                    $table->timestamp('rejected_at')
                        ->nullable()
                        ->after('rejected_by');
                }

                if (! Schema::hasColumn('material_requests', 'rejection_reason')) {
                    $table->text('rejection_reason')
                        ->nullable()
                        ->after('rejected_at');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'archived_by')) {
                    $table->foreignId('archived_by')
                        ->nullable()
                        ->after('deleted_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('users', 'archive_reason')) {
                    $table->text('archive_reason')
                        ->nullable()
                        ->after('archived_by');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('material_requests')) {
            Schema::table('material_requests', function (Blueprint $table) {
                if (Schema::hasColumn('material_requests', 'rejected_by')) {
                    $table->dropConstrainedForeignId('rejected_by');
                }
                if (Schema::hasColumn('material_requests', 'rejected_at')) {
                    $table->dropColumn('rejected_at');
                }
                if (Schema::hasColumn('material_requests', 'rejection_reason')) {
                    $table->dropColumn('rejection_reason');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'archived_by')) {
                    $table->dropConstrainedForeignId('archived_by');
                }
                if (Schema::hasColumn('users', 'archive_reason')) {
                    $table->dropColumn('archive_reason');
                }
            });
        }
    }
};
