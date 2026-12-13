<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class E2ETestUserSeeder extends Seeder
{
    /**
     * Akun demo khusus testing otomatis E2E dan demonstrasi aplikasi.
     * Idempoten: bila akun sudah ada, tidak mereset password yang tersimpan.
     */
    public function run(): void
    {
        $demoAccounts = [
            [
                'name' => 'Demo Admin FoodFlow',
                'email' => 'demo.admin@foodflow.test',
                'role' => UserRole::Admin,
                'status' => UserStatus::Aktif,
                'is_demo' => true,
            ],
            [
                'name' => 'Demo Staff Gudang',
                'email' => 'demo.gudang@foodflow.test',
                'role' => UserRole::Gudang,
                'status' => UserStatus::Aktif,
                'is_demo' => true,
            ],
            [
                'name' => 'Demo Staff Produksi',
                'email' => 'demo.produksi@foodflow.test',
                'role' => UserRole::Produksi,
                'status' => UserStatus::Aktif,
                'is_demo' => true,
            ],
            [
                'name' => 'Demo Owner Manager',
                'email' => 'demo.owner@foodflow.test',
                'role' => UserRole::Owner,
                'status' => UserStatus::Aktif,
                'is_demo' => true,
            ],
            [
                'name' => 'Demo Akun Nonaktif',
                'email' => 'demo.inactive@foodflow.test',
                'role' => UserRole::Gudang,
                'status' => UserStatus::TidakAktif,
                'is_demo' => false,
            ],
        ];

        foreach ($demoAccounts as $account) {
            $existing = User::withTrashed()
                ->where('email', $account['email'])
                ->first();

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }

                $existing->update([
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'status' => $account['status'],
                    'is_demo' => $account['is_demo'],
                ]);
            } else {
                User::create([
                    ...$account,
                    'password' => Hash::make('password123'),
                ]);
            }
        }
    }
}
