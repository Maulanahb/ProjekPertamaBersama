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

        $activeAdmins = DB::table('users')
            ->where('role', 'admin')
            ->where('status', 'aktif')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(email) NOT LIKE ?', ['%.invalid'])
            ->orderBy('id');

        $configuredEmail = strtolower(trim((string) config('mitra.super_admin_email', '')));
        if ($configuredEmail !== '') {
            $adminId = (clone $activeAdmins)
                ->whereRaw('LOWER(email) = ?', [$configuredEmail])
                ->value('id');
        } else {
            // Promosi otomatis tanpa email eksplisit hanya bila tepat ada 1 kandidat admin aktif agar tidak salah akun.
            $candidateIds = (clone $activeAdmins)->limit(2)->pluck('id');
            $adminId = $candidateIds->count() === 1 ? $candidateIds->first() : null;
        }

        if ($adminId !== null) {
            DB::table('users')
                ->where('id', $adminId)
                ->where('role', 'admin')
                ->where('status', 'aktif')
                ->update(['role' => 'super_admin']);
        }
    }

    public function down(): void
    {
        // Sengaja no-op agar tidak menurunkan role super_admin yang sudah dibuat manual.
    }
};
