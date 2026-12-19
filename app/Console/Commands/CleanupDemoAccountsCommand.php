<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CleanupDemoAccountsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'foodflow:cleanup-demo-accounts
                            {--execute : Eksekusi pembersihan akun demo dalam satu transaksi (default: dry-run)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Inspect dan bersihkan akun demo secara aman (default: dry-run). Menonaktifkan & menganonimkan akun bila memiliki riwayat transaksi, atau menghapus bila bersih.';

    /** @var list<string> */
    private const KNOWN_DEMO_EMAILS = [
        'demo.admin@foodflow.test',
        'demo.gudang@foodflow.test',
        'demo.produksi@foodflow.test',
        'demo.owner@foodflow.test',
        'demo.inactive@foodflow.test',
        'admin@ptmas.test',
        'gudang@ptmas.test',
        'rsmalang@ptmas.test',
        'rskepanjen@ptmas.test',
        'rspasuruan@ptmas.test',
        'rsbali@ptmas.test',
    ];

    /** @var array<string, list<string>> */
    private const RELATION_TABLES = [
        'password_reset_requests' => ['user_id', 'processed_by'],
        'account_requests' => ['reviewed_by'],
        'catering_orders' => ['created_by'],
        'purchase_orders' => ['created_by'],
        'production_plans' => ['created_by'],
        'productions' => ['created_by'],
        'material_requests' => ['requested_by', 'verified_by'],
        'material_receipts' => ['created_by', 'confirmed_by', 'received_by'],
        'ingredient_stock_transactions' => ['created_by'],
        'production_material_usages' => ['created_by'],
        'order_intakes' => ['created_by', 'reviewed_by'],
        'supply_orders' => ['created_by', 'confirmed_by', 'fulfilled_by'],
        'monthly_invoices' => ['created_by', 'paid_by'],
        'operational_expenses' => ['created_by'],
        'ingredient_price_logs' => ['recorded_by'],
    ];

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');
        $hasIsDemoColumn = Schema::hasColumn('users', 'is_demo');

        $query = User::withTrashed()->where(function ($q) use ($hasIsDemoColumn): void {
            $q->whereIn('email', self::KNOWN_DEMO_EMAILS)
                ->orWhere('email', 'LIKE', 'demo.%@foodflow.test')
                ->orWhere('email', 'LIKE', '%@ptmas.test');

            if ($hasIsDemoColumn) {
                $q->orWhere('is_demo', true);
            }
        })->where('email', 'NOT LIKE', 'removed-demo-%@archived.invalid');

        $demoUsers = $query->orderBy('id')->get();

        if ($demoUsers->isEmpty()) {
            $this->info('Tidak ditemukan akun demo aktif atau sisa yang perlu dibersihkan.');
        } else {
            $rows = [];
            $plans = [];

            foreach ($demoUsers as $user) {
                $sessionCount = Schema::hasTable('sessions')
                    ? DB::table('sessions')->where('user_id', $user->id)->count()
                    : 0;

                $tokenCount = Schema::hasTable('personal_access_tokens')
                    ? DB::table('personal_access_tokens')
                        ->where('tokenable_type', User::class)
                        ->where('tokenable_id', $user->id)
                        ->count()
                    : 0;

                $relationSummary = $this->countUserRelations($user->id);
                $totalRelations = array_sum($relationSummary);
                $action = $totalRelations > 0
                    ? 'Nonaktifkan & Anonimkan (ada riwayat)'
                    : 'Hapus Permanen (0 riwayat)';

                $securityFlags = [];
                if (! empty($user->google_id)) {
                    $securityFlags[] = 'Google';
                }
                if (! empty($user->two_factor_secret)) {
                    $securityFlags[] = '2FA';
                }

                $rows[] = [
                    $user->id,
                    $user->email,
                    $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role,
                    $user->status instanceof \BackedEnum ? $user->status->value : (string) $user->status,
                    $sessionCount,
                    $tokenCount,
                    $totalRelations > 0
                        ? $totalRelations.' ('.collect($relationSummary)->filter()->map(fn ($c, $t) => "{$t}:{$c}")->implode(', ').')'
                        : '0',
                    $securityFlags !== [] ? implode('+', $securityFlags) : '-',
                    $action,
                ];

                $plans[] = [
                    'user' => $user,
                    'has_relations' => $totalRelations > 0,
                ];
            }

            $this->info('Daftar Akun Demo Teridentifikasi:');
            $this->table(
                ['ID', 'Email', 'Role', 'Status', 'Sesi', 'Token', 'Relasi Historis', 'Google/2FA', 'Tindakan'],
                $rows
            );

            if ($execute) {
                DB::transaction(function () use ($plans, $hasIsDemoColumn): void {
                    foreach ($plans as $plan) {
                        /** @var User $user */
                        $user = $plan['user'];

                        if (Schema::hasTable('sessions')) {
                            DB::table('sessions')->where('user_id', $user->id)->delete();
                        }

                        if (Schema::hasTable('personal_access_tokens')) {
                            DB::table('personal_access_tokens')
                                ->where('tokenable_type', User::class)
                                ->where('tokenable_id', $user->id)
                                ->delete();
                        }

                        if ($plan['has_relations']) {
                            $payload = [
                                'name' => 'Akun Terarsip #'.$user->id,
                                'email' => 'removed-demo-'.$user->id.'@archived.invalid',
                                'password' => Hash::make(Str::random(40)),
                                'status' => UserStatus::TidakAktif->value,
                                'google_id' => null,
                                'avatar' => null,
                                'remember_token' => null,
                                'two_factor_secret' => null,
                                'two_factor_recovery_codes' => null,
                                'two_factor_confirmed_at' => null,
                                'updated_at' => now(),
                            ];

                            if ($hasIsDemoColumn) {
                                $payload['is_demo'] = false;
                            }

                            DB::table('users')->where('id', $user->id)->update($payload);
                        } else {
                            $user->forceDelete();
                        }
                    }
                });

                $this->info(sprintf('Cleanup selesai dalam satu transaksi (%d akun demo diproses).', count($plans)));
            } else {
                $this->warn('MODE DRY-RUN: Tidak ada data akun/database yang diubah. Jalankan dengan --execute setelah backup database.');
            }
        }

        $this->reportResidualTestData();

        return self::SUCCESS;
    }

    /**
     * Hitung jumlah relasi historis milik user pada seluruh tabel operasional.
     *
     * @return array<string, int>
     */
    private function countUserRelations(int $userId): array
    {
        $counts = [];

        foreach (self::RELATION_TABLES as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $existingColumns = array_values(array_filter(
                $columns,
                fn (string $col): bool => Schema::hasColumn($table, $col)
            ));

            if ($existingColumns === []) {
                continue;
            }

            $count = DB::table($table)->where(function ($q) use ($existingColumns, $userId): void {
                foreach ($existingColumns as $idx => $col) {
                    if ($idx === 0) {
                        $q->where($col, $userId);
                    } else {
                        $q->orWhere($col, $userId);
                    }
                }
            })->count();

            if ($count > 0) {
                $counts[$table] = $count;
            }
        }

        return $counts;
    }

    /**
     * Laporkan sisa data fiktif pengujian (ID 55, PLN-20261213-0005, MR-0020, Arunika) secara read-only.
     */
    private function reportResidualTestData(): void
    {
        $findings = [];

        if (Schema::hasTable('ingredients')) {
            $arunikaIngredients = DB::table('ingredients')
                ->where('id', 55)
                ->orWhereRaw('LOWER(name) LIKE ?', ['%arunika%'])
                ->orderBy('id')
                ->get(['id', 'name', 'current_stock', 'is_active']);

            foreach ($arunikaIngredients as $ing) {
                $txCount = Schema::hasTable('ingredient_stock_transactions')
                    ? DB::table('ingredient_stock_transactions')->where('ingredient_id', $ing->id)->count()
                    : 0;
                $poCount = Schema::hasTable('purchase_order_details')
                    ? DB::table('purchase_order_details')->where('ingredient_id', $ing->id)->count()
                    : 0;
                $mrCount = Schema::hasTable('material_request_details')
                    ? DB::table('material_request_details')->where('ingredient_id', $ing->id)->count()
                    : 0;
                $recipeCount = Schema::hasTable('product_ingredients')
                    ? DB::table('product_ingredients')->where('ingredient_id', $ing->id)->count()
                    : 0;

                $relTotal = $txCount + $poCount + $mrCount + $recipeCount;
                $findings[] = [
                    'ingredients',
                    $ing->id,
                    $ing->name,
                    "stok={$ing->current_stock}, tx={$txCount}, po={$poCount}, mr={$mrCount}, resep={$recipeCount}",
                    $relTotal === 0 ? 'Aman dihapus/nonaktifkan manual' : 'Memiliki riwayat — sarankan nonaktifkan saja',
                ];
            }
        }

        if (Schema::hasTable('production_plans')) {
            $plan = DB::table('production_plans')
                ->where('plan_number', 'PLN-20261213-0005')
                ->first(['id', 'plan_number', 'status']);

            if ($plan) {
                $mrCount = Schema::hasTable('material_requests')
                    ? DB::table('material_requests')->where('production_plan_id', $plan->id)->count()
                    : 0;
                $findings[] = [
                    'production_plans',
                    $plan->id,
                    $plan->plan_number,
                    "status={$plan->status}, mr={$mrCount}",
                    $mrCount === 0 && $plan->status === 'draft'
                        ? 'Aman dihapus manual'
                        : 'Memiliki MR/status non-draft — batalkan/arsipkan manual',
                ];
            }
        }

        if (Schema::hasTable('material_requests')) {
            $mr = DB::table('material_requests')
                ->where('id', 20)
                ->first(['id', 'status', 'production_plan_id']);

            if ($mr) {
                $findings[] = [
                    'material_requests',
                    $mr->id,
                    'MR-0020',
                    "status={$mr->status}, plan_id=".($mr->production_plan_id ?? '-'),
                    strtolower((string) $mr->status) === 'pending'
                        ? 'Masih pending (belum potong stok) — aman ditolak/dihapus manual'
                        : 'Sudah diproses — pertahankan sebagai riwayat',
                ];
            }
        }

        if ($findings !== []) {
            $this->newLine();
            $this->info('Laporan Sisa Data Fiktif Pengujian (Read-Only, TIDAK dihapus otomatis):');
            $this->table(['Tabel', 'ID', 'Nama/Kode', 'Ringkasan Relasi', 'Rekomendasi'], $findings);
        }
    }
}
