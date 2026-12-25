<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderIntakeReviewDraftTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, float>  $prices
     */
    private function publishPeriod(User $admin, int $customerId, string $startsOn, string $endsOn, array $prices): int
    {
        return DB::table('price_periods')->insertGetId([
            'customer_id' => $customerId,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'prices' => json_encode(
                collect($prices)->mapWithKeys(static function (float $price, int $id): array {
                    $ing = Ingredient::findOrFail($id);

                    return [$id => ['name' => $ing->name, 'unit' => $ing->unit, 'price' => $price]];
                })->all(),
                JSON_THROW_ON_ERROR,
            ),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeys(array $data, array $forbiddenKeys, string $path = 'props'): void
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
                $this->fail("Field khusus Admin '{$key}' bocor di {$path}.{$key}");
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbiddenKeys, "{$path}.{$key}");
            }
        }
    }

    public function test_admin_a_saves_review_draft_and_admin_b_restores_all_fields_then_approves_with_distinct_actor_audit_trail(): void
    {
        $this->travelTo('2026-02-01 09:00:00');

        $adminA = User::factory()->admin()->create(['name' => 'Admin Pemeriksa A']);
        $adminB = User::factory()->admin()->create(['name' => 'Admin Penyetuju B']);
        $rs = Customer::factory()->create([
            'name' => 'RS Hermina Draft',
            'nota_code' => 'HDRF',
            'nota_categories' => ['Pasien', 'Dokter'],
            'is_active' => true,
        ]);
        $rsUser = User::factory()->customer($rs->id)->create(['name' => 'Staf RS Pengunggah']);

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Fillet',
            'unit' => 'kg',
            'current_stock' => 50,
            'standard_price' => 32000,
            'is_active' => true,
        ]);
        $sawiHijau = Ingredient::factory()->create([
            'name' => 'Sawi Hijau',
            'unit' => 'kg',
            'current_stock' => 30,
            'standard_price' => 14000,
            'is_active' => true,
        ]);
        $sawiPutih = Ingredient::factory()->create([
            'name' => 'Sawi Putih',
            'unit' => 'kg',
            'current_stock' => 25,
            'standard_price' => 12000,
            'is_active' => true,
        ]);

        $this->publishPeriod($adminA, $rs->id, '2026-01-01', '2026-01-31', [
            $ayam->id => 40000,
            $sawiHijau->id => 18000,
            $sawiPutih->id => 16000,
        ]);
        $febPeriodId = $this->publishPeriod($adminA, $rs->id, '2026-02-01', '2026-02-28', [
            $ayam->id => 45000,
            $sawiHijau->id => 20000,
            $sawiPutih->id => 17500,
        ]);

        // 1. Staf RS mengunggah dan mengirim PO -> status needs_review, uploaded_by = Staf RS
        $this->actingAs($rsUser)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'document_order_date' => '2026-01-31',
            'delivery_date' => '2026-02-02',
            'external_po_number' => 'PO-RS-ASLI-01',
            'nota_category' => 'Pasien',
            'raw_text' => "Ayam Fillet 5 kg\nSawi 3 kg",
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();
        $this->actingAs($rsUser)->post(route('portal.intakes.submit', $intake), [
            'delivery_date' => '2026-02-02',
            'nota_category' => 'Pasien',
            'notes' => 'Catatan asli dari RS',
            'items' => [
                ['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 5],
                ['raw_name' => 'Sawi', 'ingredient_id' => null, 'unit' => 'kg', 'quantity' => 3],
            ],
        ])->assertSessionHasNoErrors();

        $intake->refresh();
        $originalRawText = $intake->raw_text;
        $originalParsedPayload = $intake->parsed_payload;

        // 2. Admin A membuka review awal -> v1, belum ada draf tersimpan
        $this->actingAs($adminA)
            ->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.review_version', 1)
                ->where('intake.has_review_draft', false)
                ->where('intake.uploader_name', 'Staf RS Pengunggah')
                ->where('intake.reviewer_name', null)
                ->where('intake.approver_name', null)
            );

        // 3. Admin A menyimpan draf tinjauan (termasuk percobaan spoof aktor & status yang harus diabaikan server)
        $this->travelTo('2026-02-01 09:30:00');
        $this->actingAs($adminA)
            ->post(route('order-intakes.draft', $intake), [
                'review_version' => 1,
                'external_po_number' => 'PO-RS-REVISI-01',
                'nota_category' => 'Pasien',
                'delivery_date' => '2026-02-04',
                'corrected_order_date' => '2026-02-01',
                'order_date_correction_reason' => 'Mengikuti surat revisi RS',
                'notes' => 'Sawi menunggu konfirmasi dapur RS',
                'reviewed_by' => $adminB->id,
                'uploaded_by' => $adminB->id,
                'approved_by' => $adminB->id,
                'status' => 'approved',
                'items' => [
                    [
                        'raw_name' => 'Ayam Fillet Dada',
                        'ingredient_id' => $ayam->id,
                        'unit' => 'KG',
                        'quantity' => 7.5,
                        'po_unit_price' => 40000,
                        'nota_category' => 'Pasien',
                        'notes' => 'potong dadu',
                    ],
                    [
                        'raw_name' => 'Sawi',
                        'ingredient_id' => null,
                        'unit' => 'kg',
                        'quantity' => 3.25,
                        'po_unit_price' => null,
                        'nota_category' => 'Dokter',
                        'notes' => '[Perlu klarifikasi RS] Hijau atau putih?',
                    ],
                ],
            ])
            ->assertRedirect(route('order-intakes.review', $intake))
            ->assertSessionHas('success');

        $intake->refresh();
        // Status tetap needs_review, identitas penyimpan diambil dari sesi Admin A, tidak ada pesanan/nota/mutasi stok
        $this->assertSame('needs_review', $intake->status);
        $this->assertSame(2, $intake->reviewVersion());
        $this->assertTrue($intake->hasReviewDraft());
        $this->assertSame($rsUser->id, $intake->uploaded_by);
        $this->assertSame($adminA->id, $intake->reviewed_by);
        $this->assertNotNull($intake->reviewed_at);
        $this->assertNull($intake->approved_by);
        $this->assertNull($intake->approved_at);
        $this->assertNull($intake->supply_order_id);
        $this->assertDatabaseCount('supply_orders', 0);
        $this->assertDatabaseCount('ingredient_stock_transactions', 0);
        $this->assertEquals(50.0, (float) $ayam->fresh()->current_stock);

        // Sumber asli tidak terubah oleh penyimpanan draf
        $this->assertSame($originalRawText, $intake->raw_text);
        $this->assertSame($originalParsedPayload, $intake->parsed_payload);
        $this->assertSame('PO-RS-ASLI-01', $intake->external_po_number);
        $this->assertSame('2026-02-02', $intake->delivery_date?->toDateString());
        $this->assertSame('Catatan asli dari RS', $intake->notes);

        // 4. Admin B melihat identitas & waktu penyimpan terakhir di daftar antrean Admin
        $this->actingAs($adminB)
            ->get(route('order-intakes.index', ['status' => 'needs_review']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intakes.0.id', $intake->id)
                ->where('intakes.0.has_review_draft', true)
                ->where('intakes.0.review_version', 2)
                ->where('intakes.0.uploader_name', 'Staf RS Pengunggah')
                ->where('intakes.0.reviewer_name', 'Admin Pemeriksa A')
                ->where('intakes.0.approver_name', null)
                ->where('intakes.0.delivery_date', '2026-02-04')
                ->where('intakes.0.external_po_number', 'PO-RS-REVISI-01')
                ->where('intakes.0.items_count', 2)
                ->where('intakes.0.reviewed_at', static fn ($val): bool => is_string($val) && $val !== '')
            );

        // 5. Admin B membuka detail -> seluruh koreksi Admin A dipulihkan + kandidat Sawi tetap muncul
        $this->actingAs($adminB)
            ->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.review_version', 2)
                ->where('intake.has_review_draft', true)
                ->where('intake.uploader_name', 'Staf RS Pengunggah')
                ->where('intake.reviewer_name', 'Admin Pemeriksa A')
                ->where('intake.approver_name', null)
                ->where('intake.document_order_date', '2026-01-31')
                ->where('intake.order_date', '2026-01-31')
                ->where('intake.review_draft.external_po_number', 'PO-RS-REVISI-01')
                ->where('intake.review_draft.nota_category', 'Pasien')
                ->where('intake.review_draft.delivery_date', '2026-02-04')
                ->where('intake.review_draft.corrected_order_date', '2026-02-01')
                ->where('intake.review_draft.order_date_correction_reason', 'Mengikuti surat revisi RS')
                ->where('intake.review_draft.notes', 'Sawi menunggu konfirmasi dapur RS')
                ->where('matchedItems.0.raw_name', 'Ayam Fillet Dada')
                ->where('matchedItems.0.ingredient_id', $ayam->id)
                ->where('matchedItems.0.quantity', 7.5)
                ->where('matchedItems.0.unit', 'kg')
                ->where('matchedItems.0.nota_category', 'Pasien')
                ->where('matchedItems.0.notes', 'potong dadu')
                ->where('matchedItems.0.contract_price', 45000)
                ->where('matchedItems.1.raw_name', 'Sawi')
                ->where('matchedItems.1.ingredient_id', null)
                ->where('matchedItems.1.quantity', 3.25)
                ->where('matchedItems.1.nota_category', 'Dokter')
                ->where('matchedItems.1.notes', '[Perlu klarifikasi RS] Hijau atau putih?')
                ->where('matchedItems.1.match_status', 'fuzzy')
                ->has('matchedItems.1.candidates', 2)
            );

        // 6. Admin B menyelesaikan klarifikasi Sawi -> Sawi Hijau dan menyetujui dengan versi v2
        $this->travelTo('2026-02-01 10:15:00');
        $this->actingAs($adminB)
            ->post(route('order-intakes.approve', $intake), [
                'review_version' => 2,
                'external_po_number' => 'PO-RS-REVISI-01',
                'nota_category' => 'Pasien',
                'delivery_date' => '2026-02-04',
                'corrected_order_date' => '2026-02-01',
                'order_date_correction_reason' => 'Mengikuti surat revisi RS',
                'notes' => 'Sawi dikonfirmasi Sawi Hijau',
                'items' => [
                    [
                        'raw_name' => 'Ayam Fillet Dada',
                        'ingredient_id' => $ayam->id,
                        'unit' => 'kg',
                        'quantity' => 7.5,
                        'po_unit_price' => 40000,
                        'nota_category' => 'Pasien',
                        'notes' => 'potong dadu',
                    ],
                    [
                        'raw_name' => 'Sawi',
                        'ingredient_id' => $sawiHijau->id,
                        'unit' => 'kg',
                        'quantity' => 3.25,
                        'nota_category' => 'Dokter',
                        'notes' => 'Konfirmasi RS: Sawi Hijau',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $intake->refresh();
        $this->assertSame('approved', $intake->status);
        $this->assertSame(3, $intake->reviewVersion());
        $this->assertSame($rsUser->id, $intake->uploaded_by);
        $this->assertSame($adminA->id, $intake->reviewed_by);
        $this->assertSame($adminB->id, $intake->approved_by);
        $this->assertNotNull($intake->approved_at);

        $orders = SupplyOrder::query()->where('intake_id', $intake->id)->with('items')->orderBy('id')->get();
        $this->assertCount(2, $orders);
        $this->assertSame($febPeriodId, (int) $orders[0]->items->first()->price_period_id);
        $this->assertEquals(45000.0, (float) $orders[0]->items->first()->unit_sell_price);
        $this->assertEquals(20000.0, (float) $orders[1]->items->first()->unit_sell_price);

        // Daftar & detail Admin membedakan jelas: Pengunggah vs Penyimpan Draf vs Pemberi Persetujuan
        $this->actingAs($adminA)
            ->get(route('order-intakes.index', ['status' => 'approved']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intakes.0.uploader_name', 'Staf RS Pengunggah')
                ->where('intakes.0.reviewer_name', 'Admin Pemeriksa A')
                ->where('intakes.0.approver_name', 'Admin Penyetuju B')
                ->where('intakes.0.approved_at', static fn ($val): bool => is_string($val) && $val !== '')
            );

        $this->actingAs($adminA)
            ->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.uploader_name', 'Staf RS Pengunggah')
                ->where('intake.reviewer_name', 'Admin Pemeriksa A')
                ->where('intake.approver_name', 'Admin Penyetuju B')
            );
    }

    public function test_stale_draft_save_and_stale_approval_are_rejected_atomically_across_two_admin_sessions(): void
    {
        $this->travelTo('2026-02-05 08:00:00');

        $adminA = User::factory()->admin()->create(['name' => 'Admin Sesi A']);
        $adminB = User::factory()->admin()->create(['name' => 'Admin Sesi B']);
        $rs = Customer::factory()->create(['nota_code' => 'HCON', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'current_stock' => 100, 'is_active' => true]);
        $this->publishPeriod($adminA, $rs->id, '2026-02-01', '2026-02-28', [$ayam->id => 42000]);

        $intake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $adminA->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-CONC-01',
            'delivery_date' => '2026-02-06',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => 'PO-010226-HCON',
                'order_date' => '2026-02-05',
                'items' => [['raw_name' => 'Ayam Dada', 'quantity' => 5, 'unit' => 'kg']],
            ],
        ]);

        // 1. Admin A menyimpan draf dari v1 -> berhasil menjadi v2
        $this->actingAs($adminA)->post(route('order-intakes.draft', $intake), [
            'review_version' => 1,
            'delivery_date' => '2026-02-06',
            'notes' => 'Koreksi Admin A',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 10],
            ],
        ])->assertRedirect(route('order-intakes.review', $intake));

        $this->assertSame(2, $intake->fresh()->reviewVersion());

        // 2. Admin B mencoba menyimpan draf memakai versi lama v1 -> DITOLAK, draf Admin A tidak tertimpa
        $staleDraftRes = $this->actingAs($adminB)->post(route('order-intakes.draft', $intake), [
            'review_version' => 1,
            'delivery_date' => '2026-02-07',
            'notes' => 'Koreksi stale Admin B',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 99],
            ],
        ]);
        $staleDraftRes->assertSessionHasErrors('review_version');
        $this->assertStringContainsString('Admin Sesi A', session('errors')->first('review_version'));

        $intake->refresh();
        $this->assertSame(2, $intake->reviewVersion());
        $this->assertSame($adminA->id, $intake->reviewed_by);
        $this->assertSame('Koreksi Admin A', $intake->review_draft['notes']);
        $this->assertEquals(10.0, (float) $intake->review_draft['items'][0]['quantity']);

        // 3. Admin B mencoba menyetujui memakai versi lama v1 -> DITOLAK tanpa membuat pesanan
        $this->actingAs($adminB)->post(route('order-intakes.approve', $intake), [
            'review_version' => 1,
            'delivery_date' => '2026-02-06',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 99],
            ],
        ])->assertSessionHasErrors('review_version');
        $this->assertDatabaseCount('supply_orders', 0);

        // 4. Persetujuan tanpa review_version setelah ada draf (v > 1) juga DITOLAK
        $this->actingAs($adminB)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => '2026-02-06',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 10],
            ],
        ])->assertSessionHasErrors('review_version');
        $this->assertDatabaseCount('supply_orders', 0);

        // 5. Penolakan memakai versi lama v1 juga DITOLAK
        $this->actingAs($adminB)->post(route('order-intakes.reject', $intake), [
            'review_version' => 1,
            'notes' => 'Coba tolak dengan versi lama',
        ])->assertSessionHasErrors('review_version');
        $this->assertSame('needs_review', $intake->fresh()->status);

        // 6. Admin B memuat ulang (v2), lalu menyimpan pembaruan draf -> v3
        $this->actingAs($adminB)->post(route('order-intakes.draft', $intake), [
            'review_version' => 2,
            'delivery_date' => '2026-02-06',
            'notes' => 'Lanjutan Admin B',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 12],
            ],
        ])->assertRedirect(route('order-intakes.review', $intake));
        $this->assertSame(3, $intake->fresh()->reviewVersion());
        $this->assertSame($adminB->id, $intake->fresh()->reviewed_by);

        // 7. Admin A masih di v2 dan mencoba menyetujui -> DITOLAK karena sudah v3
        $this->actingAs($adminA)->post(route('order-intakes.approve', $intake), [
            'review_version' => 2,
            'delivery_date' => '2026-02-06',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 10],
            ],
        ])->assertSessionHasErrors('review_version');
        $this->assertDatabaseCount('supply_orders', 0);

        // 8. Admin B menyetujui dengan versi aktif v3 -> berhasil tepat sekali
        $this->actingAs($adminB)->post(route('order-intakes.approve', $intake), [
            'review_version' => 3,
            'delivery_date' => '2026-02-06',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 12],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('supply_orders', 1);
        $this->assertSame('approved', $intake->fresh()->status);
        $this->assertSame(4, $intake->fresh()->reviewVersion());
        $this->assertSame($adminB->id, $intake->fresh()->approved_by);

        // 9. Admin A mencoba menyetujui lagi dengan v3 -> DITOLAK & tidak membuat pesanan ganda
        $secondApproveRes = $this->actingAs($adminA)->post(route('order-intakes.approve', $intake), [
            'review_version' => 3,
            'delivery_date' => '2026-02-06',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 12],
            ],
        ]);
        $secondApproveRes->assertSessionHasErrors('review_version');
        $this->assertStringContainsString('Admin Sesi B', session('errors')->first('review_version'));
        $this->assertDatabaseCount('supply_orders', 1);

        // 10. Simpan draf setelah PO sudah disetujui -> DITOLAK
        $this->actingAs($adminA)->post(route('order-intakes.draft', $intake), [
            'review_version' => 4,
            'delivery_date' => '2026-02-06',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 12],
            ],
        ])->assertSessionHasErrors('review_version');
    }

    public function test_review_draft_server_validation_and_customer_draft_guard(): void
    {
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $inactiveIngredient = Ingredient::factory()->create(['name' => 'Bahan Nonaktif', 'unit' => 'kg', 'is_active' => false]);

        $customerDraft = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'source_type' => 'text',
            'status' => 'customer_draft',
            'parsed_payload' => ['items' => [['raw_name' => 'Beras', 'quantity' => 2, 'unit' => 'kg']]],
        ]);

        // Draf tinjauan Admin tidak boleh menyentuh customer_draft (404)
        $this->actingAs($admin)->post(route('order-intakes.draft', $customerDraft), [
            'review_version' => 1,
            'items' => [['raw_name' => 'Beras', 'quantity' => 2, 'unit' => 'kg']],
        ])->assertNotFound();

        $intake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => ['items' => []],
        ]);

        // Tanpa review_version -> error
        $this->actingAs($admin)->post(route('order-intakes.draft', $intake), [
            'items' => [],
        ])->assertSessionHasErrors('review_version');

        // Validasi qty <= 0, presisi > 3 desimal, SKU nonaktif, nota_category > 40, dan tanggal koreksi > tanggal kirim
        $this->actingAs($admin)->post(route('order-intakes.draft', $intake), [
            'review_version' => 1,
            'nota_category' => str_repeat('A', 41),
            'delivery_date' => '2026-02-05',
            'corrected_order_date' => '2026-02-06',
            'items' => [
                [
                    'raw_name' => 'Item Buruk',
                    'ingredient_id' => $inactiveIngredient->id,
                    'unit' => 'kg',
                    'quantity' => 1.2345,
                    'nota_category' => str_repeat('B', 41),
                ],
                [
                    'raw_name' => 'Item Nol',
                    'ingredient_id' => null,
                    'unit' => 'kg',
                    'quantity' => 0,
                ],
            ],
        ])->assertSessionHasErrors([
            'nota_category',
            'corrected_order_date',
            'items.0.ingredient_id',
            'items.0.quantity',
            'items.0.nota_category',
            'items.1.quantity',
        ]);
        $this->assertSame(1, $intake->fresh()->reviewVersion());

        // Baris belum lengkap (quantity null & ingredient_id null) valid disimpan sebagai draf kerja sementara
        $this->actingAs($admin)->post(route('order-intakes.draft', $intake), [
            'review_version' => 1,
            'delivery_date' => null,
            'items' => [
                [
                    'raw_name' => 'Item Menunggu Konfirmasi',
                    'ingredient_id' => null,
                    'unit' => '',
                    'quantity' => null,
                    'notes' => '[Perlu klarifikasi RS]',
                ],
            ],
        ])->assertRedirect(route('order-intakes.review', $intake));

        $this->actingAs($admin)
            ->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.review_version', 2)
                ->where('matchedItems.0.raw_name', 'Item Menunggu Konfirmasi')
                ->where('matchedItems.0.ingredient_id', null)
                ->where('matchedItems.0.quantity', 0)
                ->where('matchedItems.0.unit', '')
                ->where('matchedItems.0.notes', '[Perlu klarifikasi RS]')
            );
    }

    public function test_gudang_customer_guest_and_inactive_admin_cannot_access_or_see_admin_review_draft(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Rahasia Internal']);
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $otherRs = Customer::factory()->create(['is_active' => true]);
        $customer = User::factory()->customer($rs->id)->create(['name' => 'Staf RS Pemilik']);
        $otherCustomer = User::factory()->customer($otherRs->id)->create();
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);
        $this->publishPeriod($admin, $rs->id, '2026-02-01', '2026-02-28', [$ayam->id => 40000]);

        $intake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $customer->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-ISO-01',
            'nota_category' => 'Pasien',
            'delivery_date' => '2026-02-10',
            'notes' => 'Catatan asli RS',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => 'PO-010226-ISO',
                'document_order_date' => '2026-02-08',
                'order_date' => '2026-02-08',
                'items' => [['raw_name' => 'Ayam Fillet', 'quantity' => 5, 'unit' => 'kg']],
                'verified_items' => [[
                    'raw_name' => 'Ayam Fillet',
                    'ingredient_id' => $ayam->id,
                    'quantity' => 5,
                    'unit' => 'kg',
                    'nota_category' => 'Pasien',
                    'notes' => 'Asli dari portal',
                ]],
            ],
        ]);

        // Admin menyimpan draf internal dengan catatan & koreksi internal
        $this->actingAs($admin)->post(route('order-intakes.draft', $intake), [
            'review_version' => 1,
            'external_po_number' => 'PO-INTERNAL-DRAFT',
            'nota_category' => 'Dokter',
            'delivery_date' => '2026-02-12',
            'corrected_order_date' => '2026-02-07',
            'order_date_correction_reason' => 'Catatan internal margin admin',
            'notes' => 'Catatan draf khusus internal admin',
            'items' => [[
                'raw_name' => 'Ayam Fillet Internal',
                'ingredient_id' => $ayam->id,
                'unit' => 'kg',
                'quantity' => 19.5,
                'nota_category' => 'Dokter',
                'notes' => 'Koreksi internal rahasia',
            ]],
        ])->assertRedirect(route('order-intakes.review', $intake));

        $payload = [
            'review_version' => 2,
            'items' => [['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1]],
        ];

        // Tamu -> redirect ke login
        auth()->logout();
        $this->post(route('order-intakes.draft', $intake), $payload)->assertRedirect(route('login'));

        // Admin nonaktif -> diblokir middleware active
        $this->actingAs($inactiveAdmin)->post(route('order-intakes.draft', $intake), $payload)->assertRedirect(route('login'));

        // Gudang -> 403 di semua endpoint OrderIntakes termasuk draft
        $this->actingAs($gudang)->get(route('order-intakes.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('order-intakes.review', $intake))->assertForbidden();
        $this->actingAs($gudang)->post(route('order-intakes.draft', $intake), $payload)->assertForbidden();
        $this->actingAs($gudang)->post(route('order-intakes.approve', $intake), $payload + ['delivery_date' => '2026-02-10'])->assertForbidden();
        $this->actingAs($gudang)->post(route('order-intakes.reject', $intake), ['review_version' => 2])->assertForbidden();

        // Customer (pemilik RS & RS lain) -> 403 di semua endpoint OrderIntakes Admin
        foreach ([$customer, $otherCustomer] as $cust) {
            $this->actingAs($cust)->get(route('order-intakes.index'))->assertForbidden();
            $this->actingAs($cust)->get(route('order-intakes.review', $intake))->assertForbidden();
            $this->actingAs($cust)->post(route('order-intakes.draft', $intake), $payload)->assertForbidden();
            $this->actingAs($cust)->post(route('order-intakes.approve', $intake), $payload + ['delivery_date' => '2026-02-10'])->assertForbidden();
            $this->actingAs($cust)->post(route('order-intakes.reject', $intake), ['review_version' => 2])->assertForbidden();
        }

        // Portal RS pemilik membuka PO needs_review -> TIDAK BOLEH melihat draf tinjauan Admin maupun identitas petugas Admin
        $portalRes = $this->actingAs($customer)
            ->get(route('portal.intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.external_po_number', 'PO-ISO-01')
                ->where('intake.nota_category', 'Pasien')
                ->where('intake.delivery_date', '2026-02-10')
                ->where('intake.order_date', '2026-02-08')
                ->where('intake.notes', 'Catatan asli RS')
                ->where('matchedItems.0.quantity', 5)
                ->where('matchedItems.0.notes', 'Asli dari portal')
            );

        $props = $portalRes->viewData('page')['props'];
        $this->assertNoForbiddenKeys($props, [
            'review_draft',
            'review_version',
            'has_review_draft',
            'reviewed_by',
            'reviewed_at',
            'reviewer_name',
            'approved_by',
            'approved_at',
            'approver_name',
            'uploader_name',
        ]);
        $portalRes->assertDontSee('Admin Rahasia Internal');
        $portalRes->assertDontSee('Catatan draf khusus internal admin');
        $portalRes->assertDontSee('PO-INTERNAL-DRAFT');
    }
}
