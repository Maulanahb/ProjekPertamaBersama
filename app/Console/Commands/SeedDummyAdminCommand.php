<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Rules\PasswordNotContainingEmail;
use App\Services\UserSessionRevocationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SeedDummyAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ptmas:seed-dummy-admin
                            {--name=Admin Operasional : Nama tampilan akun Admin biasa dummy}
                            {--email=admin.ops@ptmas.test : Email akun dummy (bisa diganti nanti melalui /profile)}
                            {--password= : Password awal opsional (fallback ke PTMAS_DUMMY_ADMIN_PASSWORD atau generate acak 20 karakter)}
                            {--force-password : Paksa reset password & cabut sesi aktif jika akun sudah ada}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Buat atau sinkronkan akun dummy Admin Operasional (role admin, tanpa akses gudang/laba/manajemen akun) secara idempoten untuk lingkungan lokal/dev/staging.';

    public function handle(UserSessionRevocationService $revocation): int
    {
        if (app()->environment('production')) {
            $this->error('Perintah ptmas:seed-dummy-admin diblokir di environment production.');

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name'));
        $email = strtolower(trim((string) $this->option('email')));
        $forcePassword = (bool) $this->option('force-password');

        $rawOptionPassword = $this->option('password');
        $rawConfigPassword = config('services.ptmas.dummy_admin_password');

        $explicitPassword = is_string($rawOptionPassword) && $rawOptionPassword !== ''
            ? $rawOptionPassword
            : (is_string($rawConfigPassword) && $rawConfigPassword !== '' ? $rawConfigPassword : null);

        $generatedPassword = false;
        $resolvedPassword = $explicitPassword;
        if ($resolvedPassword === null) {
            $resolvedPassword = Str::password(20);
            $generatedPassword = true;
        }

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $resolvedPassword,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'doesnt_end_with:.invalid', 'max:255'],
            'password' => ['required', 'string', 'min:12', new PasswordNotContainingEmail($email)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        /** @var array{action: 'created'|'updated', password_applied: bool, user: User} $result */
        $result = DB::transaction(function () use ($name, $email, $resolvedPassword, $forcePassword, $revocation): array {
            $existing = User::withTrashed()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($existing === null) {
                $user = new User;
                $user->forceFill([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($resolvedPassword),
                    'role' => UserRole::Admin,
                    'customer_id' => null,
                    'status' => UserStatus::Aktif,
                    'email_verified_at' => now(),
                ])->save();

                return [
                    'action' => 'created',
                    'password_applied' => true,
                    'user' => $user,
                ];
            }

            if ($existing->trashed()) {
                $existing->restore();
            }

            $updates = [
                'name' => $name,
                'role' => UserRole::Admin,
                'customer_id' => null,
                'status' => UserStatus::Aktif,
            ];

            if ($existing->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }

            $passwordApplied = false;
            if ($forcePassword) {
                $updates['password'] = Hash::make($resolvedPassword);
                $passwordApplied = true;
            }

            $existing->forceFill($updates)->save();

            if ($passwordApplied) {
                $revocation->revokeAll($existing);
            }

            return [
                'action' => 'updated',
                'password_applied' => $passwordApplied,
                'user' => $existing,
            ];
        });

        $user = $result['user'];
        $statusLabel = $result['action'] === 'created'
            ? 'Akun dummy Admin Operasional berhasil dibuat.'
            : 'Akun dummy Admin Operasional sudah ada dan disinkronkan (idempoten).';

        $this->info($statusLabel);
        $this->line("Nama   : {$user->name}");
        $this->line("Email  : {$user->email}");
        $this->line('Role   : admin');
        $this->line('Status : aktif');

        if ($result['password_applied']) {
            $sourceNote = $generatedPassword ? ' (acak sekali tampil)' : ' (dari opsi/env)';
            $this->line("Sandi  : {$resolvedPassword}{$sourceNote}");
        } else {
            $this->line('Sandi  : tidak diubah (gunakan --force-password bila ingin mereset sandi).');
        }

        $this->line('Catatan: Ganti nama, email, dan sandi akun ini kapan saja melalui menu Profil (/profile).');

        return self::SUCCESS;
    }
}
