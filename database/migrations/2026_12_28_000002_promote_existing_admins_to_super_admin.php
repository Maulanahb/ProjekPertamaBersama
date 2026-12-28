<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        // Pada database eksisting yang belum memiliki super_admin, promosikan admin lama agar pemilik tidak terkunci.
        $hasSuperAdmin = DB::table('users')->where('role', 'super_admin')->exists();
        if (! $hasSuperAdmin) {
            DB::table('users')
                ->where('role', 'admin')
                ->update(['role' => 'super_admin']);
        }
    }

    public function down(): void
    {
        // Sengaja no-op agar tidak menurunkan role super_admin yang sudah dibuat manual.
    }
};
