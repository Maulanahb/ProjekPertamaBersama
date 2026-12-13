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
        if (! Schema::hasColumn('users', 'is_demo')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_demo')->default(false)->after('status');
                $table->index(['is_demo', 'status', 'role'], 'users_is_demo_status_role_idx');
            });
        }

        // Tandai secara idempoten hanya 4 akun demo aktif yang sudah ada (demo.inactive tetap is_demo=false).
        DB::table('users')
            ->whereIn('email', [
                'demo.admin@foodflow.test',
                'demo.gudang@foodflow.test',
                'demo.produksi@foodflow.test',
                'demo.owner@foodflow.test',
            ])
            ->where('status', 'aktif')
            ->update(['is_demo' => true]);

        DB::table('users')
            ->where('email', 'demo.inactive@foodflow.test')
            ->update(['is_demo' => false]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_demo')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_is_demo_status_role_idx');
                $table->dropColumn('is_demo');
            });
        }
    }
};
