<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hapus kolom users.is_demo secara aman setelah seluruh kode & cleanup akun demo selesai.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'is_demo')) {
            if (Schema::hasIndex('users', 'users_is_demo_status_role_idx')) {
                Schema::table('users', function (Blueprint $table): void {
                    $table->dropIndex('users_is_demo_status_role_idx');
                });
            }

            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_demo');
            });
        }
    }

    /**
     * Kembalikan kolom users.is_demo bila rollback diperlukan.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'is_demo')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_demo')->default(false)->after('status');
                $table->index(['is_demo', 'status', 'role'], 'users_is_demo_status_role_idx');
            });
        }
    }
};
