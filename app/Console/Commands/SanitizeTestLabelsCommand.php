<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SanitizeTestLabelsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'foodflow:sanitize-test-labels
                            {--execute : Jalankan perubahan dalam satu transaksi database (default: dry-run tanpa mengubah data)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Memindai dan menyamarkan label pengujian (TEST/BUGTEST/AUDIT/Muse/Claude) secara aman dan idempoten (default: dry-run)';

    private const TEST_LABEL_REGEX = '/\b(bugtest|test[\s_-]*(audit|qa|muse|recheck|switcher)|muse|claude)\b|^test$/i';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $execute = (bool) $this->option('execute');
        $plan = $this->buildSanitizationPlan();

        if (empty($plan)) {
            $this->info('Tidak ditemukan record berlabel pengujian yang perlu disanitasi.');

            return self::SUCCESS;
        }

        $this->table(
            ['Tabel', 'ID', 'Kolom', 'Nilai Lama', 'Nilai Baru'],
            array_map(fn (array $row): array => [
                $row['table'],
                $row['id'],
                $row['column'],
                mb_strimwidth((string) $row['old'], 0, 50, '...'),
                mb_strimwidth((string) $row['new'], 0, 50, '...'),
            ], $plan)
        );

        $this->line('Total perubahan teridentifikasi: '.count($plan).' field.');

        if (! $execute) {
            $this->warn('MODE DRY-RUN: Tidak ada data database yang diubah. Jalankan dengan --execute setelah backup database.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plan): void {
            $grouped = [];
            foreach ($plan as $item) {
                $grouped[$item['table']][$item['id']][$item['column']] = $item['new'];
            }

            foreach ($grouped as $table => $rowsById) {
                foreach ($rowsById as $id => $updates) {
                    DB::table($table)->where('id', $id)->update($updates);
                }
            }
        });

        $this->info('Sanitasi selesai dalam satu transaksi database ('.count($plan).' field diperbarui).');

        return self::SUCCESS;
    }

    /**
     * Susun rencana sanitasi deterministik dan idempoten menggunakan nama fiktif natural.
     *
     * @return list<array{table: string, id: int, column: string, old: string, new: string}>
     */
    public function buildSanitizationPlan(): array
    {
        $plan = [];

        // 1. Ingredients: category, name, notes
        if (Schema::hasTable('ingredients')) {
            $rows = DB::table('ingredients')->whereNull('deleted_at')->orderBy('id')->get(['id', 'name', 'category', 'notes']);
            foreach ($rows as $row) {
                if ($this->matchesTestLabel($row->category)) {
                    $plan[] = [
                        'table' => 'ingredients',
                        'id' => (int) $row->id,
                        'column' => 'category',
                        'old' => (string) $row->category,
                        'new' => $this->inferSafeCategory((string) $row->name),
                    ];
                }
                if ($this->matchesTestLabel($row->name)) {
                    $plan[] = [
                        'table' => 'ingredients',
                        'id' => (int) $row->id,
                        'column' => 'name',
                        'old' => (string) $row->name,
                        'new' => 'Bahan Dapur Standar #'.$row->id,
                    ];
                }
                if ($this->matchesTestLabel($row->notes)) {
                    $plan[] = [
                        'table' => 'ingredients',
                        'id' => (int) $row->id,
                        'column' => 'notes',
                        'old' => (string) $row->notes,
                        'new' => 'Stok bahan operasional dapur katering',
                    ];
                }
            }
        }

        // 2. Vendors (Supplier): name, address, email, notes
        if (Schema::hasTable('vendors')) {
            $cols = array_values(array_filter(['id', 'name', 'address', 'email', 'notes'], fn (string $c): bool => Schema::hasColumn('vendors', $c)));
            $q = DB::table('vendors');
            if (Schema::hasColumn('vendors', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            foreach ($q->orderBy('id')->get($cols) as $row) {
                if (isset($row->name) && $this->matchesTestLabel($row->name)) {
                    $plan[] = [
                        'table' => 'vendors',
                        'id' => (int) $row->id,
                        'column' => 'name',
                        'old' => (string) $row->name,
                        'new' => 'CV Mitra Pangan Fiktif #'.$row->id,
                    ];
                }
                if (isset($row->address) && $this->matchesTestLabel($row->address)) {
                    $plan[] = [
                        'table' => 'vendors',
                        'id' => (int) $row->id,
                        'column' => 'address',
                        'old' => (string) $row->address,
                        'new' => 'Jl. Melati Raya No. '.$row->id.', Kota Kediri',
                    ];
                }
                if (isset($row->email) && $this->matchesTestLabel($row->email)) {
                    $plan[] = [
                        'table' => 'vendors',
                        'id' => (int) $row->id,
                        'column' => 'email',
                        'old' => (string) $row->email,
                        'new' => 'mitra'.$row->id.'@contoh-katering.invalid',
                    ];
                }
                if (isset($row->notes) && $this->matchesTestLabel($row->notes)) {
                    $plan[] = [
                        'table' => 'vendors',
                        'id' => (int) $row->id,
                        'column' => 'notes',
                        'old' => (string) $row->notes,
                        'new' => 'Mitra pemasok bahan dapur reguler',
                    ];
                }
            }
        }

        // 3. Customers: name, address, email, notes
        if (Schema::hasTable('customers')) {
            $cols = array_values(array_filter(['id', 'name', 'address', 'email', 'notes'], fn (string $c): bool => Schema::hasColumn('customers', $c)));
            $q = DB::table('customers');
            if (Schema::hasColumn('customers', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            foreach ($q->orderBy('id')->get($cols) as $row) {
                if (isset($row->name) && $this->matchesTestLabel($row->name)) {
                    $plan[] = [
                        'table' => 'customers',
                        'id' => (int) $row->id,
                        'column' => 'name',
                        'old' => (string) $row->name,
                        'new' => 'Klien Katering Nusantara #'.$row->id,
                    ];
                }
                if (isset($row->address) && $this->matchesTestLabel($row->address)) {
                    $plan[] = [
                        'table' => 'customers',
                        'id' => (int) $row->id,
                        'column' => 'address',
                        'old' => (string) $row->address,
                        'new' => 'Jl. Kenanga No. '.$row->id.', Kota Kediri',
                    ];
                }
                if (isset($row->email) && $this->matchesTestLabel($row->email)) {
                    $plan[] = [
                        'table' => 'customers',
                        'id' => (int) $row->id,
                        'column' => 'email',
                        'old' => (string) $row->email,
                        'new' => 'klien'.$row->id.'@contoh-katering.invalid',
                    ];
                }
                if (isset($row->notes) && $this->matchesTestLabel($row->notes)) {
                    $plan[] = [
                        'table' => 'customers',
                        'id' => (int) $row->id,
                        'column' => 'notes',
                        'old' => (string) $row->notes,
                        'new' => 'Pelanggan katering acara terjadwal',
                    ];
                }
            }
        }

        // 4. Products: name, description
        if (Schema::hasTable('products')) {
            $q = DB::table('products');
            if (Schema::hasColumn('products', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            foreach ($q->orderBy('id')->get(['id', 'name', 'description']) as $row) {
                if ($this->matchesTestLabel($row->name)) {
                    $plan[] = [
                        'table' => 'products',
                        'id' => (int) $row->id,
                        'column' => 'name',
                        'old' => (string) $row->name,
                        'new' => 'Paket Menu Nusantara #'.$row->id,
                    ];
                }
                if ($this->matchesTestLabel($row->description)) {
                    $plan[] = [
                        'table' => 'products',
                        'id' => (int) $row->id,
                        'column' => 'description',
                        'old' => (string) $row->description,
                        'new' => 'Paket hidangan katering harian standar dapur.',
                    ];
                }
            }
        }

        // 5. Catatan operasional (catering_orders, production_plans, purchase_orders, ingredient_stock_transactions)
        $noteTables = [
            'catering_orders' => 'Pesanan katering terjadwal',
            'production_plans' => 'Jadwal produksi dapur sentral',
            'purchase_orders' => 'Pengadaan rutin stok gudang',
            'ingredient_stock_transactions' => 'Catatan mutasi operasional gudang',
        ];
        foreach ($noteTables as $table => $replacement) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'notes')) {
                continue;
            }
            $q = DB::table($table);
            if (Schema::hasColumn($table, 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            foreach ($q->orderBy('id')->get(['id', 'notes']) as $row) {
                if ($this->matchesTestLabel($row->notes)) {
                    $plan[] = [
                        'table' => $table,
                        'id' => (int) $row->id,
                        'column' => 'notes',
                        'old' => (string) $row->notes,
                        'new' => $replacement,
                    ];
                }
            }
        }

        return $plan;
    }

    private function matchesTestLabel(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }

        return preg_match(self::TEST_LABEL_REGEX, trim($value)) === 1;
    }

    private function inferSafeCategory(string $ingredientName): string
    {
        $lower = mb_strtolower($ingredientName);

        if (preg_match('/ayam|daging|ikan|telur|tahu|tempe|udang/', $lower) === 1) {
            return 'Protein';
        }
        if (preg_match('/sayur|wortel|buncis|sawi|bayam|tomat|kubis|tauge/', $lower) === 1) {
            return 'Sayuran';
        }
        if (preg_match('/bawang|cabai|garam|gula|kecap|lada|jahe|kunyit|bumbu/', $lower) === 1) {
            return 'Bumbu';
        }
        if (preg_match('/kotak|box|plastik|kemasan|sendok|tisu/', $lower) === 1) {
            return 'Kemasan';
        }

        return 'Bahan Pokok';
    }
}
