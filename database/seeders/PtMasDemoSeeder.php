<?php

namespace Database\Seeders;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\CustomerItemAlias;
use App\Models\CustomerItemPrice;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class PtMasDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production') && ! filter_var(env('PTMAS_ALLOW_DEMO_SEED', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException('PtMasDemoSeeder diblokir di environment production. Set PTMAS_ALLOW_DEMO_SEED=true secara eksplisit bila benar-benar dibutuhkan.');
        }

        $catalogPath = database_path('seeders/data/pt_mas_catalog_des_2026.json');
        /** @var list<array{no: int, name: string, unit: string, raw_unit: string, category: string, selling_price: float, previous_selling_price: ?float, standard_price: float}> $catalog */
        $catalog = json_decode((string) file_get_contents($catalogPath), true, 512, JSON_THROW_ON_ERROR);

        // 1. Seed 4 Rumah Sakit klien PT MAS (sesuai wawancara: Malang, Kepanjen, Pasuruan, Bali)
        $hospitals = [
            [
                'name' => 'RSUD Dr. Saiful Anwar Malang',
                'phone' => '0341-362101',
                'email' => 'gizi@rsmalang.test',
                'address' => 'Jl. Jaksa Agung Suprapto No. 2, Klojen, Malang',
                'city' => 'Malang',
                'preferred_intake_channel' => 'image',
                'payment_term_days' => 30,
                'notes' => 'PO harian biasanya dikirim foto surat/grup WA instalasi gizi.',
            ],
            [
                'name' => 'RS Wava Husada Kepanjen',
                'phone' => '0341-393000',
                'email' => 'pengadaan@rskepanjen.test',
                'address' => 'Jl. Panglima Sudirman No. 99A, Kepanjen, Malang',
                'city' => 'Kepanjen',
                'preferred_intake_channel' => 'text',
                'payment_term_days' => 30,
                'notes' => 'PO rutin dikirim teks daftar belanja lewat grup WhatsApp.',
            ],
            [
                'name' => 'RSUD Bangil Pasuruan',
                'phone' => '0343-744900',
                'email' => 'logistik@rspasuruan.test',
                'address' => 'Jl. Raya Raci Bangil, Pasuruan',
                'city' => 'Pasuruan',
                'preferred_intake_channel' => 'pdf',
                'payment_term_days' => 45,
                'notes' => 'PO resmi diekspor otomatis dalam format PDF dari SIMRS.',
            ],
            [
                'name' => 'RS Kasih Ibu Denpasar Bali',
                'phone' => '0361-3003030',
                'email' => 'purchasing@rsbali.test',
                'address' => 'Jl. Teuku Umar No. 120, Denpasar, Bali',
                'city' => 'Denpasar',
                'preferred_intake_channel' => 'excel',
                'payment_term_days' => 30,
                'notes' => 'Pengiriman 2x seminggu; PO dikirim dalam format Excel rekap.',
            ],
        ];

        $customers = [];
        foreach ($hospitals as $h) {
            $customers[$h['city']] = Customer::withTrashed()->updateOrCreate(
                ['email' => $h['email']],
                array_merge($h, ['is_active' => true, 'deleted_at' => null]),
            );
        }

        // 2. Seed akun demo 4 aktor (Super Admin/Pemilik, Admin Operasional, Gudang, dan Customer RS)
        $admin = User::withTrashed()->updateOrCreate(
            ['email' => 'admin@ptmas.test'],
            [
                'name' => 'Pak Iwan (Super Admin & Pemilik PT MAS)',
                'password' => Hash::make('password123'),
                'role' => UserRole::SuperAdmin,
                'customer_id' => null,
                'status' => UserStatus::Aktif,
                'deleted_at' => null,
            ],
        );

        User::withTrashed()->updateOrCreate(
            ['email' => 'operasional@ptmas.test'],
            [
                'name' => 'Siti Aminah (Admin Operasional PT MAS)',
                'password' => Hash::make('password123'),
                'role' => UserRole::Admin,
                'customer_id' => null,
                'status' => UserStatus::Aktif,
                'deleted_at' => null,
            ],
        );

        $gudang = User::withTrashed()->updateOrCreate(
            ['email' => 'gudang@ptmas.test'],
            [
                'name' => 'Budi Santoso (Gudang PT MAS)',
                'password' => Hash::make('password123'),
                'role' => UserRole::Gudang,
                'customer_id' => null,
                'status' => UserStatus::Aktif,
                'deleted_at' => null,
            ],
        );

        $custMalang = User::withTrashed()->updateOrCreate(
            ['email' => 'customer@rsmalang.test'],
            [
                'name' => 'Instalasi Gizi RS Saiful Anwar',
                'password' => Hash::make('password123'),
                'role' => UserRole::Customer,
                'customer_id' => $customers['Malang']->id,
                'status' => UserStatus::Aktif,
                'deleted_at' => null,
            ],
        );

        User::withTrashed()->updateOrCreate(
            ['email' => 'customer@rspasuruan.test'],
            [
                'name' => 'Pengadaan RSUD Bangil Pasuruan',
                'password' => Hash::make('password123'),
                'role' => UserRole::Customer,
                'customer_id' => $customers['Pasuruan']->id,
                'status' => UserStatus::Aktif,
                'deleted_at' => null,
            ],
        );

        // 3. Seed Vendor/Pasar PT MAS
        $vendors = [
            ['name' => 'Pasar Induk Gadang (Sayur & Buah)', 'phone' => '081234001001', 'address' => 'Pasar Gadang Blok B, Malang'],
            ['name' => 'RPA Berkah Unggas & Frozen', 'phone' => '081234001002', 'address' => 'Singosari, Kabupaten Malang'],
            ['name' => 'UD Sumber Pangan Sembako', 'phone' => '081234001003', 'address' => 'Blimbing, Malang'],
        ];
        $vendorsByName = [];
        foreach ($vendors as $v) {
            $vendorsByName[$v['name']] = Supplier::withTrashed()->updateOrCreate(
                ['name' => $v['name']],
                array_merge($v, ['is_active' => true, 'deleted_at' => null]),
            );
        }

        // 4. Seed 294 SKU asli PT MAS (idempoten berdasar pasangan name + unit)
        $ingredientsByKey = [];
        foreach ($catalog as $row) {
            $stockBase = match ($row['unit']) {
                'kg' => 35.0,
                'ikat', 'sisir' => 25.0,
                default => 20.0,
            };

            $ingredient = Ingredient::withTrashed()->updateOrCreate(
                ['name' => $row['name'], 'unit' => $row['unit']],
                [
                    'category' => $row['category'],
                    'minimum_stock' => 10.0,
                    'current_stock' => $stockBase,
                    'standard_price' => $row['standard_price'],
                    'average_unit_cost' => $row['standard_price'] > 0 ? round((float) $row['standard_price'], 4) : null,
                    'inventory_value' => $row['standard_price'] > 0 ? round($stockBase * (float) $row['standard_price'], 2) : null,
                    'cost_incomplete' => $row['standard_price'] <= 0,
                    'selling_price' => $row['selling_price'],
                    'notes' => 'Katalog PT MAS DES 2026 (#'.$row['no'].', satuan asli: '.$row['raw_unit'].')',
                    'is_active' => true,
                    'deleted_at' => null,
                ],
            );

            $key = strtolower($row['name']).'|'.$row['unit'];
            $ingredientsByKey[$key] = $ingredient;
        }

        $findItem = static function (string $name, ?string $unit = null) use ($ingredientsByKey): ?Ingredient {
            $lower = strtolower($name);
            if ($unit !== null && isset($ingredientsByKey[$lower.'|'.$unit])) {
                return $ingredientsByKey[$lower.'|'.$unit];
            }
            foreach ($ingredientsByKey as $k => $ing) {
                if (str_starts_with($k, $lower.'|')) {
                    return $ing;
                }
            }

            return null;
        };

        $ayam = $findItem('ayam dada/paha', 'kg');
        $gurami = $findItem('gurami filet', 'kg');
        $sawi = $findItem('sawi hijau', 'kg');
        $bawangMerah = $findItem('bawang merah', 'kg');
        $bawangPutih = $findItem('bawang putih', 'kg');
        $bayam = $findItem('bayam', 'ikat');
        $slaIkat = $findItem('sla keriting', 'ikat');
        $brokoli = $findItem('brokoli', 'kg');
        $jagungFrozen = $findItem('Jagung manis frozen 1kg GF', 'kg');

        // 4b. Seed 1 periode harga jual terbit (FR-01) untuk bulan berjalan agar harga jual aktif & Analisis Risiko FR-08 terisi
        $periodStart = now()->startOfMonth()->toDateString();
        $periodEnd = now()->endOfMonth()->toDateString();
        if (Schema::hasTable('price_periods') && ! DB::table('price_periods')->whereNotNull('published_at')->where('starts_on', '<=', $periodEnd)->where('ends_on', '>=', $periodStart)->exists()) {
            $periodPrices = [];
            foreach ($ingredientsByKey as $ing) {
                $periodPrices[$ing->id] = [
                    'name' => $ing->name,
                    'unit' => $ing->unit,
                    'price' => round((float) $ing->selling_price, 2),
                ];
            }

            if ($periodPrices !== []) {
                DB::table('price_periods')->insert([
                    'starts_on' => $periodStart,
                    'ends_on' => $periodEnd,
                    'prices' => json_encode($periodPrices, JSON_THROW_ON_ERROR),
                    'published_at' => now(),
                    'created_by' => $admin->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 5. Seed harga kontrak khusus (contoh RS Bali punya kontrak khusus +Rp 1.500 untuk cold-chain luar kota)
        if ($ayam && $gurami) {
            CustomerItemPrice::updateOrCreate(
                [
                    'customer_id' => $customers['Denpasar']->id,
                    'ingredient_id' => $ayam->id,
                    'effective_period' => '2026-12',
                ],
                ['contract_price' => 44000, 'is_active' => true],
            );
            CustomerItemPrice::updateOrCreate(
                [
                    'customer_id' => $customers['Denpasar']->id,
                    'ingredient_id' => $gurami->id,
                    'effective_period' => '2026-12',
                ],
                ['contract_price' => 52000, 'is_active' => true],
            );
        }

        // 6. Seed Kamus Alias RS (agar demo langsung tunjukkan exact_alias vs fuzzy!)
        $aliasSeeds = [
            [$customers['Malang']->id, 'Selada Keriting', 'ikat', $slaIkat],
            [$customers['Malang']->id, 'Ayam Fillet Dada', 'kg', $ayam],
            [$customers['Pasuruan']->id, 'Ikan Gurami Fillet', 'kg', $gurami],
            [$customers['Kepanjen']->id, 'Brambang Merah', 'kg', $bawangMerah],
        ];
        foreach ($aliasSeeds as [$custId, $aliasName, $unitHint, $ing]) {
            if ($ing instanceof Ingredient) {
                CustomerItemAlias::updateOrCreate(
                    [
                        'customer_id' => $custId,
                        'normalized_alias' => CustomerItemAlias::normalize($aliasName),
                        'unit_hint' => $unitHint,
                    ],
                    [
                        'alias_name' => $aliasName,
                        'ingredient_id' => $ing->id,
                        'created_by' => $admin->id,
                    ],
                );
            }
        }

        // 7. Seed jejak fluktuasi harga beli pasar harian (untuk grafik Dashboard Margin Owner)
        if (IngredientPriceLog::query()->count() === 0) {
            $priceHistories = [
                [$ayam, 'buy_market', [33500, 34200, 35500, 36800, 36000], 'Fluktuasi harga ayam pasar Gadang'],
                [$gurami, 'buy_market', [37500, 39000, 41000, 42500, 42000], 'Kenaikan harga gurami pemasok'],
                [$sawi, 'buy_market', [13500, 15000, 17500, 19500, 19000], 'Cuaca hujan pengaruhi panen sawi'],
                [$bawangMerah, 'buy_market', [31000, 32500, 33000, 34500, 34000], 'Update harga harian pasar induk'],
            ];

            foreach ($priceHistories as [$ing, $type, $prices, $reason]) {
                if (! $ing instanceof Ingredient) {
                    continue;
                }
                $prev = $prices[0];
                foreach ($prices as $idx => $val) {
                    if ($idx === 0) {
                        continue;
                    }
                    IngredientPriceLog::create([
                        'ingredient_id' => $ing->id,
                        'price_type' => $type,
                        'old_price' => $prev,
                        'new_price' => $val,
                        'changed_by' => $admin->id,
                        'reason' => $reason,
                        'recorded_at' => now()->subDays((count($prices) - $idx) * 3),
                    ]);
                    $prev = $val;
                }
            }
        }

        // 8. Seed Beban Operasional (Manpower, Waste, Transport) untuk Laba Bersih Owner
        if (OperationalExpense::query()->count() === 0) {
            $expenses = [
                [now()->subDays(12)->toDateString(), 'manpower', 'Upah tenaga sortir, timbang & packing minggu 1-2', 2450000],
                [now()->subDays(7)->toDateString(), 'transport', 'BBM & tol armada cold-box Malang-Pasuruan-Kepanjen', 1350000],
                [now()->subDays(4)->toDateString(), 'waste', 'Susut & sortir sayur rusak pasca penerimaan pasar', 480000],
                [now()->subDays(2)->toDateString(), 'transport', 'Ekspedisi cold-chain pengiriman RS Denpasar Bali', 920000],
            ];
            foreach ($expenses as [$date, $cat, $desc, $amt]) {
                OperationalExpense::create([
                    'expense_date' => $date,
                    'category' => $cat,
                    'description' => $desc,
                    'amount' => $amt,
                    'created_by' => $admin->id,
                ]);
            }
        }

        // 8b. Seed penerimaan barang terkonfirmasi (FR-08.01/02) dengan variasi margin Aman, Perhatian, Waspada, dan Merugi
        if (
            MaterialReceipt::withTrashed()->count() === 0
            && $ayam && $gurami && $sawi && $bawangMerah && $bawangPutih && $bayam && $slaIkat && $brokoli && $jagungFrozen
        ) {
            $monthStart = now()->startOfMonth();
            $todayDay = max(1, (int) now()->format('d'));
            $demoDate = static fn (int $dayOfMonth): string => $monthStart
                ->copy()
                ->addDays(min($dayOfMonth - 1, $todayDay - 1))
                ->toDateString();

            $rpa = $vendorsByName['RPA Berkah Unggas & Frozen'] ?? null;
            $gadang = $vendorsByName['Pasar Induk Gadang (Sayur & Buah)'] ?? null;
            $sembako = $vendorsByName['UD Sumber Pangan Sembako'] ?? null;

            $receiptSeeds = [
                [
                    'number' => 'RC-DEMO-0001',
                    'supplier' => $rpa,
                    'date' => $demoDate(6),
                    'notes' => 'Penerimaan batch awal protein & frozen.',
                    'items' => [
                        [$ayam, 80.0, 34000.0],
                        [$gurami, 40.0, 41000.0],
                        [$jagungFrozen, 35.0, 45000.0],
                    ],
                ],
                [
                    'number' => 'RC-DEMO-0002',
                    'supplier' => $gadang,
                    'date' => $demoDate(8),
                    'notes' => 'Penerimaan batch awal sayur & bumbu.',
                    'items' => [
                        [$bawangMerah, 20.0, 33000.0],
                        [$sawi, 25.0, 19500.0],
                        [$bayam, 60.0, 2500.0],
                    ],
                ],
                [
                    'number' => 'RC-DEMO-0003',
                    'supplier' => $rpa,
                    'date' => $demoDate(14),
                    'notes' => 'Penerimaan ulang stok protein.',
                    'items' => [
                        [$ayam, 60.0, 35500.0],
                        [$gurami, 30.0, 43500.0],
                    ],
                ],
                [
                    'number' => 'RC-DEMO-0004',
                    'supplier' => $sembako,
                    'date' => $demoDate(15),
                    'notes' => 'Penerimaan ulang stok sayur & bumbu.',
                    'items' => [
                        [$bawangMerah, 20.0, 37000.0],
                        [$bawangPutih, 25.0, 34000.0],
                        [$sawi, 30.0, 24500.0],
                        [$brokoli, 30.0, 33500.0],
                        [$slaIkat, 40.0, 11200.0],
                    ],
                ],
            ];

            foreach ($receiptSeeds as $seed) {
                $supplier = $seed['supplier'];
                $receipt = MaterialReceipt::create([
                    'supplier_id' => $supplier?->id,
                    'supplier_name_snapshot' => $supplier?->name,
                    'created_by' => $admin->id,
                    'received_by' => $gudang->id,
                    'confirmed_by' => $gudang->id,
                    'confirmed_at' => $seed['date'].' 08:30:00',
                    'status' => MaterialReceiptStatus::Confirmed->value,
                    'receipt_number' => $seed['number'],
                    'receipt_date' => $seed['date'],
                    'purchase_date' => $seed['date'],
                    'notes' => $seed['notes'],
                ]);

                foreach ($seed['items'] as [$ing, $qty, $unitPrice]) {
                    /** @var Ingredient $ing */
                    MaterialReceiptDetail::create([
                        'material_receipt_id' => $receipt->id,
                        'ingredient_id' => $ing->id,
                        'ingredient_name_snapshot' => $ing->name,
                        'quantity' => $qty,
                        'unit' => $ing->unit,
                        'unit_price' => $unitPrice,
                        'condition' => MaterialCondition::Baik,
                    ]);
                }
            }
        }

        // 9. Seed Supply Orders & Nota + 1 Monthly Invoice agar Adegan 2 & 3 langsung hidup saat demo
        if (SupplyOrder::query()->count() === 0 && $ayam && $gurami && $sawi && $bawangMerah && $bayam && $slaIkat && $brokoli && $bawangPutih) {
            $createOrder = function (
                string $orderNo,
                ?string $notaNo,
                Customer $customer,
                string $extPo,
                string $sourceType,
                string $status,
                int $daysAgo,
                array $lines,
            ) use ($admin): SupplyOrder {
                $orderDate = now()->subDays($daysAgo)->toDateString();
                $deliveryDate = now()->subDays(max(0, $daysAgo - 1))->toDateString();

                $order = SupplyOrder::create([
                    'order_number' => $orderNo,
                    'nota_number' => $notaNo,
                    'customer_id' => $customer->id,
                    'external_po_number' => $extPo,
                    'source_type' => $sourceType,
                    'order_date' => $orderDate,
                    'delivery_date' => $deliveryDate,
                    'status' => $status,
                    'created_by' => $admin->id,
                    'confirmed_by' => $status !== 'pending' ? $admin->id : null,
                    'confirmed_at' => $status !== 'pending' ? now()->subDays($daysAgo) : null,
                    'delivered_at' => $status === 'delivered' ? now()->subDays(max(0, $daysAgo - 1)) : null,
                ]);

                foreach ($lines as [$ing, $qty, $delQty]) {
                    /** @var Ingredient $ing */
                    $sell = $ing->resolveContractPriceFor($customer->id, now()->format('Y-m'));
                    $cost = (float) $ing->standard_price;
                    $eff = $delQty ?? $qty;
                    SupplyOrderItem::create([
                        'supply_order_id' => $order->id,
                        'ingredient_id' => $ing->id,
                        'raw_item_name' => $ing->name,
                        'unit' => $ing->unit,
                        'quantity' => $qty,
                        'delivered_quantity' => $delQty,
                        'unit_sell_price' => $sell,
                        'unit_cost_price' => $cost,
                        'unit_cost_snapshot' => $cost > 0 ? round($cost, 4) : null,
                        'is_cost_complete' => $cost > 0,
                        'subtotal_sell' => round($eff * $sell, 2),
                        'subtotal_cost' => round($eff * $cost, 2),
                    ]);
                }

                $order->recalculateTotals();

                return $order;
            };

            // 2 Nota RS Pasuruan (delivered, BELUM masuk invoice -> siap klik 1 tombol "Generate Invoice Bulanan" saat demo!)
            $createOrder('SO-20261210-0001', 'NT-20261210-0001', $customers['Pasuruan'], 'PO/RSB/2026/12/011', 'pdf', 'delivered', 8, [
                [$ayam, 35.0, 35.2],
                [$gurami, 18.0, 18.0],
                [$sawi, 12.5, 12.5],
                [$bawangMerah, 8.0, 8.0],
            ]);
            $createOrder('SO-20261214-0002', 'NT-20261214-0002', $customers['Pasuruan'], 'PO/RSB/2026/12/019', 'pdf', 'delivered', 4, [
                [$ayam, 40.0, 40.0],
                [$brokoli, 15.0, 14.8],
                [$bawangPutih, 6.5, 6.5],
                [$bayam, 30.0, 30.0],
            ]);

            // 2 Nota RS Malang (1 sudah masuk Invoice contoh, 1 sedang disiapkan Gudang)
            $issuedTimestamp = now()->subDays(2);
            $invMalang = MonthlyInvoice::create([
                'invoice_number' => 'INV-202612-0001',
                'customer_id' => $customers['Malang']->id,
                'billing_period' => now()->format('Y-m'),
                'issue_date' => $issuedTimestamp->toDateString(),
                'due_date' => now()->addDays(28)->toDateString(),
                'payment_term_days' => 30,
                'status' => 'issued',
                'total_amount' => 0,
                'nota_count' => 1,
                'issued_at' => $issuedTimestamp,
                'issued_by' => $admin->id,
                'notes' => 'Rekap pengiriman termin 1 RS Saiful Anwar Malang',
                'created_by' => $admin->id,
            ]);

            $malangDone = $createOrder('SO-20261211-0003', 'NT-20261211-0003', $customers['Malang'], 'PO/RSSA/2026/12/011', 'image', 'delivered', 7, [
                [$ayam, 50.0, 50.0],
                [$slaIkat, 20.0, 20.0],
                [$sawi, 15.0, 15.0],
                [$bawangMerah, 10.0, 10.0],
            ]);
            $malangDone->update(['monthly_invoice_id' => $invMalang->id]);
            $malangTotal = round((float) $malangDone->total_sell_amount, 2);
            $invMalang->update([
                'total_amount' => $malangTotal,
                'nota_count' => 1,
                'audit_trail' => [
                    [
                        'type' => 'draft_created',
                        'at' => $issuedTimestamp->copy()->subHour()->toIso8601String(),
                        'actor_id' => $admin->id,
                        'actor_name' => $admin->name,
                        'detail' => 'Draf invoice disiapkan dari 1 nota terealisasi periode '.now()->format('Y-m').'.',
                        'nota_count' => 1,
                        'total_amount' => $malangTotal,
                    ],
                    [
                        'type' => 'issued',
                        'at' => $issuedTimestamp->toIso8601String(),
                        'actor_id' => $admin->id,
                        'actor_name' => $admin->name,
                        'detail' => 'Invoice diterbitkan (1 nota, jatuh tempo '.now()->addDays(28)->toDateString().', termin 30 hari). Piutang tercatat.',
                        'total_amount' => $malangTotal,
                        'issue_date' => $issuedTimestamp->toDateString(),
                        'due_date' => now()->addDays(28)->toDateString(),
                    ],
                ],
            ]);

            // 1 Order RS Kasih Ibu Denpasar Bali (delivered, termasuk contoh retur/susut perjalanan cold-chain agar BI Retur hidup)
            $createOrder('SO-20261215-0005', 'NT-20261215-0005', $customers['Denpasar'], 'PO/RSKI/2026/12/015', 'excel', 'delivered', 3, [
                [$ayam, 45.0, 45.0],
                [$gurami, 20.0, 20.0],
                [$sawi, 15.0, 13.5],
                [$jagungFrozen ?? $brokoli, 18.0, 18.0],
            ]);

            // 1 Order RS Kepanjen berstatus confirmed -> muncul di Antrean Kirim Gudang untuk demo timbang aktual
            $createOrder('SO-20261218-0004', 'NT-20261218-0004', $customers['Kepanjen'], 'PO/RSWH/2026/12/018', 'text', 'confirmed', 0, [
                [$ayam, 25.0, null],
                [$bayam, 25.0, null],
                [$bawangMerah, 5.5, null],
                [$jagungFrozen ?? $brokoli, 10.0, null],
            ]);
        }

        // 9b. Seed mutasi Kartu Stok dari penerimaan terkonfirmasi & pengiriman terkirim agar Kartu Stok sinkron
        if (IngredientStockTransaction::query()->count() === 0) {
            $receipts = MaterialReceipt::query()
                ->with('details')
                ->where('status', MaterialReceiptStatus::Confirmed->value)
                ->orderBy('receipt_date')
                ->orderBy('id')
                ->get();

            foreach ($receipts as $receipt) {
                foreach ($receipt->details as $detail) {
                    if (! $detail->ingredient_id || ! $detail->condition->isAccepted()) {
                        continue;
                    }

                    IngredientStockTransaction::create([
                        'ingredient_id' => $detail->ingredient_id,
                        'transaction_type' => 'in',
                        'quantity' => (float) $detail->quantity,
                        'transaction_date' => $receipt->receipt_date?->toDateString() ?? now()->toDateString(),
                        'reference_type' => 'material_receipt',
                        'reference_id' => $receipt->id,
                        'notes' => "Penerimaan {$receipt->receipt_number}",
                        'created_by' => $gudang->id,
                    ]);
                }
            }

            $deliveredOrders = SupplyOrder::query()
                ->with('items')
                ->where('status', 'delivered')
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->get();

            foreach ($deliveredOrders as $order) {
                foreach ($order->items as $item) {
                    if (! $item->ingredient_id) {
                        continue;
                    }

                    $qty = $item->effectiveQuantity();
                    if ($qty <= 0) {
                        continue;
                    }

                    IngredientStockTransaction::create([
                        'ingredient_id' => $item->ingredient_id,
                        'transaction_type' => 'out',
                        'quantity' => $qty,
                        'transaction_date' => $order->delivery_date->toDateString(),
                        'reference_type' => 'supply_order',
                        'reference_id' => $order->id,
                        'notes' => "Pengiriman {$order->order_number}",
                        'created_by' => $gudang->id,
                    ]);
                }
            }
        }

        // 10. Seed 1 Intake Pending Review siap demo Split-Screen langsung
        if (OrderIntake::query()->count() === 0 && $ayam && $sawi && $slaIkat && $gurami) {
            $sampleWa = "PO/RSSA/2026/12/025\nPengiriman besok pagi:\n- Ayam Fillet Dada 20 kg\n- Selada Keriting 10 ikat\n- Sawi Hijau 8,5 kg @16500\n- Ikan Gurami Fillet 12 kg\n- Parsley 4 ikat";
            OrderIntake::create([
                'customer_id' => $customers['Malang']->id,
                'uploaded_by' => $custMalang->id,
                'source_type' => 'text',
                'parser_engine' => 'local_text_parser',
                'external_po_number' => 'PO/RSSA/2026/12/025',
                'delivery_date' => now()->addDay()->toDateString(),
                'raw_text' => $sampleWa,
                'file_hash' => hash('sha256', $sampleWa),
                'status' => 'needs_review',
                'parsed_payload' => [
                    'external_po_number' => 'PO/RSSA/2026/12/025',
                    'delivery_date' => now()->addDay()->toDateString(),
                    'items' => [
                        ['raw_name' => 'Ayam Fillet Dada', 'quantity' => 20.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                        ['raw_name' => 'Selada Keriting', 'quantity' => 10.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => null],
                        ['raw_name' => 'Sawi Hijau', 'quantity' => 8.5, 'unit' => 'kg', 'po_unit_price' => 16500.0, 'notes' => 'PO memakai harga bulan lalu'],
                        ['raw_name' => 'Ikan Gurami Fillet', 'quantity' => 12.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                        ['raw_name' => 'Parsley', 'quantity' => 4.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => 'Pilih kecil/besar'],
                    ],
                ],
                'notes' => 'Contoh intake siap review untuk demo presentasi Selasa.',
            ]);
        }
    }
}
