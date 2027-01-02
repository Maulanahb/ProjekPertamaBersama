<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\User;
use App\Rules\PasswordNotContainingEmail;
use App\Services\UserSessionRevocationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class HerminaCustomerLoginSeeder extends Seeder
{
    /**
     * Daftar 4 RS Hermina aktif beserta kredensial akun Portal RS.
     *
     * @var array<string, array{name: string, city: string, email: string}>
     */
    private const array HOSPITALS = [
        'HTKP' => [
            'name' => 'RS Hermina Tangkuban Perahu Malang',
            'city' => 'Malang',
            'email' => 'customer@htkp.test',
        ],
        'HKPN' => [
            'name' => 'RS Hermina Kepanjen Malang',
            'city' => 'Kepanjen',
            'email' => 'customer@hkpn.test',
        ],
        'HPSN' => [
            'name' => 'RS Hermina Pasuruan',
            'city' => 'Pasuruan',
            'email' => 'customer@hpsn.test',
        ],
        'HBBD' => [
            'name' => 'RS Hermina Badung Bali',
            'city' => 'Badung',
            'email' => 'customer@hbbd.test',
        ],
    ];

    /**
     * Buat atau sinkronkan akun login Portal RS untuk 4 RS Hermina aktif secara idempoten.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            throw new RuntimeException('HerminaCustomerLoginSeeder hanya boleh dijalankan di environment local, testing, atau staging.');
        }

        $configuredPassword = config('services.ptmas.dummy_customer_password');
        $hasConfiguredPassword = is_string($configuredPassword) && $configuredPassword !== '';
        $hashedPasswords = [];

        foreach (self::HOSPITALS as $code => $hospital) {
            $resolvedPassword = $hasConfiguredPassword ? $configuredPassword : Str::password(20);
            $validator = Validator::make([
                'email' => $hospital['email'],
                'password' => $resolvedPassword,
            ], [
                'email' => ['required', 'string', 'lowercase', 'email', 'doesnt_end_with:.invalid', 'max:255'],
                'password' => ['required', 'string', 'min:12', new PasswordNotContainingEmail($hospital['email'])],
            ]);

            if ($validator->fails()) {
                throw new RuntimeException(implode(' ', $validator->errors()->all()));
            }

            $hashedPasswords[$code] = Hash::make($resolvedPassword);
        }

        $revocation = app(UserSessionRevocationService::class);

        /** @var list<array{code: string, hospital: string, email: string, action: string}> $rows */
        $rows = DB::transaction(function () use ($hashedPasswords, $revocation): array {
            $summary = [];

            foreach (self::HOSPITALS as $code => $hospital) {
                $customer = Customer::withTrashed()
                    ->where('nota_code', $code)
                    ->lockForUpdate()
                    ->first();

                if ($customer === null) {
                    $customer = Customer::query()->create([
                        'nota_code' => $code,
                        'name' => $hospital['name'],
                        'city' => $hospital['city'],
                        'is_active' => true,
                    ]);
                } else {
                    if ($customer->trashed()) {
                        $customer->restore();
                    }

                    if (! $customer->is_active) {
                        $customer->forceFill(['is_active' => true])->save();
                    }
                }

                $user = User::withTrashed()
                    ->where('email', $hospital['email'])
                    ->lockForUpdate()
                    ->first();

                if ($user === null) {
                    $user = new User;
                    $user->forceFill([
                        'name' => $customer->name,
                        'email' => $hospital['email'],
                        'password' => $hashedPasswords[$code],
                        'role' => UserRole::Customer,
                        'customer_id' => $customer->id,
                        'status' => UserStatus::Aktif,
                        'email_verified_at' => now(),
                    ])->save();

                    $action = 'dibuat';
                } else {
                    if ($user->role !== UserRole::Customer) {
                        throw new RuntimeException("Email {$hospital['email']} sudah dipakai oleh role non-customer.");
                    }

                    if ($user->trashed()) {
                        $user->restore();
                    }

                    $user->forceFill([
                        'password' => $hashedPasswords[$code],
                        'role' => UserRole::Customer,
                        'customer_id' => $customer->id,
                        'status' => UserStatus::Aktif,
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ])->save();

                    $revocation->revokeAll($user);
                    $action = 'diperbarui';
                }

                $summary[] = [
                    'code' => $code,
                    'hospital' => $customer->name,
                    'email' => $user->email,
                    'action' => $action,
                ];
            }

            return $summary;
        });

        if ($this->command !== null) {
            $sourceLabel = $hasConfiguredPassword
                ? 'dari PTMAS_DUMMY_CUSTOMER_PASSWORD'
                : 'acak untuk setiap akun. Atur PTMAS_DUMMY_CUSTOMER_PASSWORD untuk menentukan sandi';

            $this->command->info('Akun login Portal RS (4 RS Hermina) siap digunakan:');
            foreach ($rows as $row) {
                $this->command->line(" - [{$row['code']}] {$row['hospital']} | {$row['email']} ({$row['action']})");
            }
            $this->command->line("Sandi {$sourceLabel}.");
            $this->command->line('Catatan: Ganti sandi kapan saja melalui Manajemen Akun (/admin/users) atau /profile.');
        }
    }
}
