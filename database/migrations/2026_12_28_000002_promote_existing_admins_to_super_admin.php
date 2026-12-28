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
        if ($hasSuperAdmin) {
            return;
        }

        $admins = DB::table('users')->where('role', 'admin')->whereNull('deleted_at')
            ->whereRaw('LOWER(email) NOT LIKE ?', ['%.invalid'])->orderBy('id');
        $email = trim((string) env('PTMAS_SUPER_ADMIN_EMAIL', ''));
        $adminId = $email !== '' ? (clone $admins)->where('email', $email)->value('id') : null;
        $adminId ??= (clone $admins)->where('status', 'aktif')->value('id') ?? $admins->value('id');

        if ($adminId !== null) {
            DB::table('users')->where('id', $adminId)->where('role', 'admin')->update(['role' => 'super_admin']);
        }
    }

    public function down(): void
    {
        // Sengaja no-op agar tidak menurunkan role super_admin yang sudah dibuat manual.
    }
};
