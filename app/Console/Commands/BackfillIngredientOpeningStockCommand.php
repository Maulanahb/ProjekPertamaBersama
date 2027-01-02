<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillIngredientOpeningStockCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'foodflow:backfill-ingredient-opening-stock
                            {--execute : Eksekusi pembuatan mutasi Saldo Awal dalam satu transaksi (default: dry-run)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill mutasi Saldo Awal untuk bahan baku berstok > 0 yang belum memiliki riwayat mutasi di Kartu Stok (default: dry-run).';

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');

        $ingredients = Ingredient::query()
            ->with('stockTransactions')
            ->orderBy('id')
            ->get();

        /** @var list<array{ingredient: Ingredient, stock: float, tx_count: int, date: string}> $toBackfill */
        $toBackfill = [];

        /** @var list<array{id: int, name: string, stock: float, tx_count: int, net: float, diff: float}> $anomalies */
        $anomalies = [];

        foreach ($ingredients as $ingredient) {
            $currentStock = (float) ($ingredient->current_stock ?? 0);
            $txs = $ingredient->stockTransactions;
            $txCount = $txs->count();

            if ($txCount === 0) {
                if ($currentStock > 0) {
                    $toBackfill[] = [
                        'ingredient' => $ingredient,
                        'stock' => $currentStock,
                        'tx_count' => 0,
                        'date' => ($ingredient->created_at ?? now())->toDateString(),
                    ];
                }

                continue;
            }

            $totalIn = (float) $txs->where('transaction_type', 'in')->sum('quantity');
            $totalOut = (float) $txs->where('transaction_type', 'out')->sum('quantity');
            $totalAdj = (float) $txs->where('transaction_type', 'adjustment')->sum('quantity');
            $net = round($totalIn - $totalOut + $totalAdj, 4);
            $diff = round($currentStock - $net, 4);

            if (abs($diff) >= 0.001) {
                $anomalies[] = [
                    'id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'stock' => $currentStock,
                    'tx_count' => $txCount,
                    'net' => $net,
                    'diff' => $diff,
                ];
            }
        }

        if ($toBackfill !== []) {
            $this->info('Kandidat Backfill Saldo Awal (riwayat mutasi kosong & stok > 0):');
            $this->table(
                ['ID', 'Nama Bahan', 'Stok Saat Ini', 'Jumlah Mutasi', 'Mutasi yang Akan Dibuat'],
                array_map(fn (array $item): array => [
                    $item['ingredient']->id,
                    $item['ingredient']->name,
                    rtrim(rtrim(number_format($item['stock'], 4, '.', ''), '0'), '.').' '.$item['ingredient']->unit,
                    $item['tx_count'],
                    sprintf(
                        'Saldo Awal +%s %s (0 -> %s, tgl %s)',
                        rtrim(rtrim(number_format($item['stock'], 4, '.', ''), '0'), '.'),
                        $item['ingredient']->unit,
                        rtrim(rtrim(number_format($item['stock'], 4, '.', ''), '0'), '.'),
                        $item['date']
                    ),
                ], $toBackfill)
            );
        } else {
            $this->info('Tidak ditemukan bahan berstok > 0 tanpa riwayat mutasi.');
        }

        if ($anomalies !== []) {
            $this->warn('Anomali Rekonsiliasi (memiliki mutasi tetapi saldo tidak sama dengan net mutasi — TIDAK diubah otomatis):');
            $this->table(
                ['ID', 'Nama Bahan', 'Stok Saat Ini', 'Jumlah Mutasi', 'Net Mutasi', 'Selisih'],
                array_map(fn (array $a): array => [
                    $a['id'],
                    $a['name'],
                    $a['stock'],
                    $a['tx_count'],
                    $a['net'],
                    $a['diff'],
                ], $anomalies)
            );
        }

        if (! $execute) {
            $this->warn('MODE DRY-RUN: Tidak ada data database yang diubah. Jalankan dengan --execute setelah backup database.');

            return self::SUCCESS;
        }

        if ($toBackfill === []) {
            return self::SUCCESS;
        }

        $actorId = User::query()
            ->whereIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value])
            ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END', [UserRole::SuperAdmin->value])
            ->orderBy('id')
            ->value('id') ?? User::query()->orderBy('id')->value('id');

        if ($actorId === null) {
            $this->error('Tidak ditemukan user valid untuk kolom created_by. Backfill dibatalkan.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($toBackfill, $actorId): void {
            foreach ($toBackfill as $item) {
                $ingredient = $item['ingredient'];
                // Idempotency guard di dalam transaksi
                if ($ingredient->stockTransactions()->exists()) {
                    continue;
                }

                IngredientStockTransaction::create([
                    'ingredient_id' => $ingredient->id,
                    'transaction_type' => 'in',
                    'quantity' => $item['stock'],
                    'reference_type' => 'initial_stock',
                    'reference_id' => $ingredient->id,
                    'transaction_date' => $item['date'],
                    'notes' => 'Saldo awal bahan baku (Backfill Kartu Stok)',
                    'created_by' => $actorId,
                ]);
            }
        });

        $this->info(sprintf('Backfill selesai dalam satu transaksi (%d mutasi Saldo Awal dibuat).', count($toBackfill)));

        return self::SUCCESS;
    }
}
