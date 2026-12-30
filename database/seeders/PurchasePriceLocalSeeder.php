<?php

namespace Database\Seeders;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MarketPriceNote;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Seeder lokal-saja untuk menguji menu Harga Beli (Per bahan, MA 7 hari, Belanja harian)
 * serta acuan kontrak & simulasi margin tanpa mengubah stok atau harga master bahan.
 */
class PurchasePriceLocalSeeder extends Seeder
{
    public const RECEIPT_PREFIX = 'RC-LOCAL-PP-';

    public const NOTE_MARKER = '[Seed Lokal]';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'PurchasePriceLocalSeeder hanya boleh dijalankan pada environment local atau testing.'
            );
        }

        $owner = User::query()
            ->where('role', UserRole::SuperAdmin->value)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN email = 'admin@ptmas.test' THEN 0 ELSE 1 END")
            ->first();

        $gudang = User::query()
            ->where('role', UserRole::Gudang->value)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN email = 'gudang@ptmas.test' THEN 0 ELSE 1 END")
            ->first() ?? $owner;

        $requiredNames = [
            'tempe' => 'tempe',
            'ayam' => 'ayam dada/paha',
            'telor' => 'telor ayam',
            'cabe' => 'cabe rawit merah',
            'bawang' => 'bawang merah',
        ];

        /** @var array<string, Ingredient> $items */
        $items = [];
        foreach ($requiredNames as $key => $targetName) {
            $ingredient = Ingredient::query()
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(name) = ?', [$targetName])
                ->first();

            if ($ingredient instanceof Ingredient) {
                $items[$key] = $ingredient;
            }
        }

        if (! $owner instanceof User || ! $gudang instanceof User || count($items) < count($requiredNames)) {
            throw new \RuntimeException(
                'Prasyarat PurchasePriceLocalSeeder belum lengkap. Jalankan PtMasDemoSeeder terlebih dahulu pada DB lokal.'
            );
        }

        $suppliers = Supplier::query()
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        $gadang = $suppliers->first(static fn (Supplier $s): bool => str_contains(strtolower($s->name), 'gadang'))
            ?? $suppliers->first();
        $rpa = $suppliers->first(static fn (Supplier $s): bool => str_contains(strtolower($s->name), 'rpa') || str_contains(strtolower($s->name), 'unggas'))
            ?? $gadang;
        $sembako = $suppliers->first(static fn (Supplier $s): bool => str_contains(strtolower($s->name), 'sembako') || str_contains(strtolower($s->name), 'sumber'))
            ?? $gadang;

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz)->startOfDay();
        $dateAgo = static fn (int $days): string => $today->copy()->subDays($days)->toDateString();

        $prevMonthStart = $today->copy()->startOfMonth()->subMonth();
        $prevMonthDate = static fn (int $dayOfMonth): string => $prevMonthStart
            ->copy()
            ->addDays(min($dayOfMonth - 1, $prevMonthStart->daysInMonth - 1))
            ->toDateString();

        /** @var list<array{number: string, date: string, time: string, supplier: ?Supplier, notes: string, lines: list<array{key: string, qty: float, price: float}>}> $receiptBlueprints */
        $receiptBlueprints = [
            // Bulan lalu: contoh rata-rata tertimbang ayam (10x35rb + 50x40rb + 20x38rb = 38.875/kg) + bawang & tempe
            [
                'number' => self::RECEIPT_PREFIX.'001',
                'date' => $prevMonthDate(4),
                'time' => '07:45:00',
                'supplier' => $rpa,
                'notes' => 'Belanja uji bulan lalu batch 1 (contoh rata-rata tertimbang).',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 10.0, 'price' => 35000.0],
                    ['key' => 'tempe', 'qty' => 20.0, 'price' => 13200.0],
                    ['key' => 'bawang', 'qty' => 15.0, 'price' => 31500.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'002',
                'date' => $prevMonthDate(12),
                'time' => '08:15:00',
                'supplier' => $rpa,
                'notes' => 'Belanja uji bulan lalu batch 2 (volume besar ayam).',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 50.0, 'price' => 40000.0],
                    ['key' => 'tempe', 'qty' => 25.0, 'price' => 13600.0],
                    ['key' => 'bawang', 'qty' => 20.0, 'price' => 33000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'003',
                'date' => $prevMonthDate(21),
                'time' => '08:00:00',
                'supplier' => $rpa,
                'notes' => 'Belanja uji bulan lalu batch 3.',
                'lines' => [
                    ['key' => 'ayam', 'qty' => 20.0, 'price' => 38000.0],
                    ['key' => 'cabe', 'qty' => 12.0, 'price' => 64000.0],
                ],
            ],

            // Rentang 30 hari terakhir: tempe padat (12 hari), telor ayam berjeda >7 hari, cabe volatil, ayam & bawang
            [
                'number' => self::RECEIPT_PREFIX.'004',
                'date' => $dateAgo(27),
                'time' => '07:30:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal 27 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 20.0, 'price' => 13500.0],
                    ['key' => 'telor', 'qty' => 30.0, 'price' => 26500.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'005',
                'date' => $dateAgo(24),
                'time' => '07:40:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal 24 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 24.0, 'price' => 13800.0],
                    ['key' => 'telor', 'qty' => 25.0, 'price' => 27000.0],
                    ['key' => 'cabe', 'qty' => 10.0, 'price' => 62000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'006',
                'date' => $dateAgo(21),
                'time' => '08:00:00',
                'supplier' => $sembako,
                'notes' => 'Belanja uji lokal 21 hari lalu (sebelum jeda >7 hari telor).',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 18.0, 'price' => 14000.0],
                    ['key' => 'telor', 'qty' => 20.0, 'price' => 27200.0],
                    ['key' => 'bawang', 'qty' => 18.0, 'price' => 32500.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'007',
                'date' => $dateAgo(18),
                'time' => '07:50:00',
                'supplier' => $rpa,
                'notes' => 'Belanja uji lokal 18 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 22.0, 'price' => 13900.0],
                    ['key' => 'ayam', 'qty' => 45.0, 'price' => 35500.0],
                    ['key' => 'cabe', 'qty' => 8.0, 'price' => 68000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'008',
                'date' => $dateAgo(14),
                'time' => '08:10:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal 14 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 30.0, 'price' => 14200.0],
                    ['key' => 'ayam', 'qty' => 40.0, 'price' => 36500.0],
                    ['key' => 'bawang', 'qty' => 16.0, 'price' => 34000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'009',
                'date' => $dateAgo(11),
                'time' => '07:55:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal 11 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 26.0, 'price' => 14500.0],
                    ['key' => 'cabe', 'qty' => 12.0, 'price' => 75000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'010',
                'date' => $dateAgo(9),
                'time' => '08:20:00',
                'supplier' => $sembako,
                'notes' => 'Belanja uji lokal 9 hari lalu (telor kembali dibeli setelah jeda 12 hari).',
                'lines' => [
                    ['key' => 'telor', 'qty' => 35.0, 'price' => 28200.0],
                    ['key' => 'ayam', 'qty' => 50.0, 'price' => 37200.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'011',
                'date' => $dateAgo(8),
                'time' => '07:45:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal 8 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 20.0, 'price' => 14400.0],
                    ['key' => 'bawang', 'qty' => 14.0, 'price' => 35000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'012',
                'date' => $dateAgo(6),
                'time' => '07:35:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal 6 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 28.0, 'price' => 14700.0],
                    ['key' => 'telor', 'qty' => 30.0, 'price' => 28600.0],
                    ['key' => 'cabe', 'qty' => 10.0, 'price' => 81000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'013',
                'date' => $dateAgo(4),
                'time' => '08:05:00',
                'supplier' => $rpa,
                'notes' => 'Belanja uji lokal 4 hari lalu.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 25.0, 'price' => 14900.0],
                    ['key' => 'ayam', 'qty' => 55.0, 'price' => 38000.0],
                    ['key' => 'telor', 'qty' => 25.0, 'price' => 29000.0],
                ],
            ],
            // Dua nota di hari yang sama (2 hari lalu) dengan harga berbeda untuk uji multi-harga & rata-rata tertimbang harian
            [
                'number' => self::RECEIPT_PREFIX.'014',
                'date' => $dateAgo(2),
                'time' => '07:15:00',
                'supplier' => $gadang,
                'notes' => 'Belanja pagi uji lokal (nota 1/2 di hari yang sama).',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 25.0, 'price' => 14400.0],
                    ['key' => 'cabe', 'qty' => 6.0, 'price' => 85000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'015',
                'date' => $dateAgo(2),
                'time' => '10:30:00',
                'supplier' => $sembako,
                'notes' => 'Belanja susulan uji lokal (nota 2/2 di hari yang sama, harga berbeda).',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 15.0, 'price' => 15200.0],
                    ['key' => 'ayam', 'qty' => 35.0, 'price' => 38800.0],
                    ['key' => 'bawang', 'qty' => 15.0, 'price' => 36000.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'016',
                'date' => $dateAgo(1),
                'time' => '07:50:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal kemarin.',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 30.0, 'price' => 15100.0],
                    ['key' => 'telor', 'qty' => 40.0, 'price' => 29200.0],
                ],
            ],
            [
                'number' => self::RECEIPT_PREFIX.'017',
                'date' => $dateAgo(0),
                'time' => '07:40:00',
                'supplier' => $gadang,
                'notes' => 'Belanja uji lokal hari ini (muncul langsung di Belanja harian).',
                'lines' => [
                    ['key' => 'tempe', 'qty' => 32.0, 'price' => 15300.0],
                    ['key' => 'ayam', 'qty' => 45.0, 'price' => 39200.0],
                    ['key' => 'telor', 'qty' => 30.0, 'price' => 29500.0],
                    ['key' => 'cabe', 'qty' => 10.0, 'price' => 88000.0],
                    ['key' => 'bawang', 'qty' => 20.0, 'price' => 36500.0],
                ],
            ],
        ];

        /** @var list<array{key: string, date: string, entries: list<array{price: float, reason: string, offset_minutes: int}>}> $noteBlueprints */
        $noteBlueprints = [
            // Tempe pada hari tanpa nota (-3) agar segitiga catatan manual tampil terpisah di grafik
            [
                'key' => 'tempe',
                'date' => $dateAgo(3),
                'entries' => [
                    [
                        'price' => 14800.0,
                        'reason' => self::NOTE_MARKER.' Survei pengrajin tempe Pasar Gadang (hari tanpa nota).',
                        'offset_minutes' => 0,
                    ],
                ],
            ],
            // Tempe hari ini dengan jejak koreksi 2 versi (previous_id terhubung)
            [
                'key' => 'tempe',
                'date' => $dateAgo(0),
                'entries' => [
                    [
                        'price' => 15000.0,
                        'reason' => self::NOTE_MARKER.' Catatan survei pagi sebelum konfirmasi pemasok.',
                        'offset_minutes' => 0,
                    ],
                    [
                        'price' => 15400.0,
                        'reason' => self::NOTE_MARKER.' Koreksi harga pasar siang setelah kedelai naik.',
                        'offset_minutes' => 35,
                    ],
                ],
            ],
            // Cabe rawit kemarin dengan koreksi harga lonjakan pasar
            [
                'key' => 'cabe',
                'date' => $dateAgo(1),
                'entries' => [
                    [
                        'price' => 86500.0,
                        'reason' => self::NOTE_MARKER.' Info harga lapak pagi Pasar Induk.',
                        'offset_minutes' => 0,
                    ],
                    [
                        'price' => 89500.0,
                        'reason' => self::NOTE_MARKER.' Koreksi pasokan menyusut karena hujan.',
                        'offset_minutes' => 25,
                    ],
                ],
            ],
            // Ayam kemarin (catatan manual di hari tanpa nota ayam)
            [
                'key' => 'ayam',
                'date' => $dateAgo(1),
                'entries' => [
                    [
                        'price' => 39000.0,
                        'reason' => self::NOTE_MARKER.' Penawaran RPA untuk pengiriman esok hari.',
                        'offset_minutes' => 0,
                    ],
                ],
            ],
        ];

        DB::transaction(function () use ($receiptBlueprints, $noteBlueprints, $items, $owner, $gudang, $tz): void {
            foreach ($receiptBlueprints as $blueprint) {
                $supplier = $blueprint['supplier'];
                $confirmedAt = Carbon::createFromFormat('Y-m-d H:i:s', $blueprint['date'].' '.$blueprint['time'], $tz);

                $receipt = MaterialReceipt::withTrashed()->updateOrCreate(
                    ['receipt_number' => $blueprint['number']],
                    [
                        'supplier_id' => $supplier?->id,
                        'supplier_name_snapshot' => $supplier?->name ?? 'Pasar Induk Gadang (Uji Lokal)',
                        'created_by' => $owner->id,
                        'received_by' => $gudang->id,
                        'confirmed_by' => $gudang->id,
                        'confirmed_at' => $confirmedAt,
                        'status' => MaterialReceiptStatus::Confirmed->value,
                        'receipt_date' => $blueprint['date'],
                        'purchase_date' => $blueprint['date'],
                        'notes' => $blueprint['notes'],
                        'deleted_at' => null,
                    ],
                );

                // Ganti hanya rincian milik nota uji RC-LOCAL-PP-* agar idempoten saat dijalankan ulang
                MaterialReceiptDetail::withTrashed()
                    ->where('material_receipt_id', $receipt->id)
                    ->forceDelete();

                foreach ($blueprint['lines'] as $line) {
                    $ingredient = $items[$line['key']];
                    MaterialReceiptDetail::query()->create([
                        'material_receipt_id' => $receipt->id,
                        'ingredient_id' => $ingredient->id,
                        'ingredient_name_snapshot' => $ingredient->name,
                        'quantity' => $line['qty'],
                        'unit' => $ingredient->unit,
                        'unit_price' => $line['price'],
                        'condition' => MaterialCondition::Baik,
                    ]);
                }
            }

            self::deleteSeedNotesSafely();

            foreach ($noteBlueprints as $blueprint) {
                $ingredient = $items[$blueprint['key']];
                $unit = strtolower(trim((string) $ingredient->unit));

                $alreadyExists = MarketPriceNote::query()
                    ->where('ingredient_id', $ingredient->id)
                    ->where('unit', $unit)
                    ->where('date', $blueprint['date'])
                    ->exists();

                if ($alreadyExists) {
                    continue;
                }

                $baseRecordedAt = Carbon::createFromFormat('Y-m-d H:i:s', $blueprint['date'].' 09:00:00', $tz);
                $previousId = null;

                foreach ($blueprint['entries'] as $entry) {
                    $note = MarketPriceNote::query()->create([
                        'ingredient_id' => $ingredient->id,
                        'unit' => $unit,
                        'date' => $blueprint['date'],
                        'price' => round($entry['price'], 2),
                        'reason' => $entry['reason'],
                        'previous_id' => $previousId,
                        'initial_slot' => $previousId === null ? 1 : null,
                        'changed_by' => $owner->id,
                        'recorded_at' => $baseRecordedAt->copy()->addMinutes($entry['offset_minutes']),
                    ]);
                    $previousId = $note->id;
                }
            }
        });
    }

    /**
     * Hapus hanya nota RC-LOCAL-PP-* dan catatan [Seed Lokal]% yang tidak sedang dirujuk koreksi nyata pengguna.
     *
     * @return array{receipts: int, notes: int}
     */
    public static function cleanup(): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'Cleanup PurchasePriceLocalSeeder hanya boleh dijalankan pada environment local atau testing.'
            );
        }

        return DB::transaction(function (): array {
            $deletedNotes = self::deleteSeedNotesSafely();
            $receiptIds = MaterialReceipt::withTrashed()
                ->where('receipt_number', 'like', self::RECEIPT_PREFIX.'%')
                ->pluck('id')
                ->all();

            $deletedReceipts = 0;
            if ($receiptIds !== []) {
                MaterialReceiptDetail::withTrashed()
                    ->whereIntegerInRaw('material_receipt_id', $receiptIds)
                    ->forceDelete();

                $deletedReceipts = MaterialReceipt::withTrashed()
                    ->whereIntegerInRaw('id', $receiptIds)
                    ->forceDelete();
            }

            return [
                'receipts' => $deletedReceipts,
                'notes' => $deletedNotes,
            ];
        });
    }

    private static function deleteSeedNotesSafely(): int
    {
        $ids = MarketPriceNote::query()
            ->where('reason', 'like', self::NOTE_MARKER.'%')
            ->orderByDesc('id')
            ->pluck('id');

        $deleted = 0;
        foreach ($ids as $id) {
            if (MarketPriceNote::query()->where('previous_id', $id)->exists()) {
                continue;
            }
            $deleted += MarketPriceNote::query()->whereKey($id)->delete();
        }

        return $deleted;
    }
}
