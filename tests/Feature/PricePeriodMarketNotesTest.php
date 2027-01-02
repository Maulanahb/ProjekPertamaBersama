<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PricePeriodMarketNotesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 10:00:00');
    }

    private function createConfirmedReceipt(
        string $number,
        string $purchaseDate,
        Ingredient $ingredient,
        float $quantity,
        float $unitPrice,
        User $creator,
        User $confirmer,
    ): MaterialReceipt {
        $supplier = Supplier::query()->firstOrCreate(
            ['name' => 'Pasar Uji'],
            ['is_active' => true],
        );
        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => $number,
            'supplier_id' => $supplier->id,
            'purchase_date' => $purchaseDate,
            'receipt_date' => $purchaseDate,
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $creator->id,
            'confirmed_by' => $confirmer->id,
            'confirmed_at' => $purchaseDate.' 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => $quantity,
            'unit' => 'kg',
            'unit_price' => $unitPrice,
            'condition' => MaterialCondition::Baik,
        ]);

        return $receipt;
    }

    public function test_purchase_reference_custom_range_includes_market_notes_separate_from_purchases(): void
    {
        $owner = User::factory()->superAdmin()->create(['name' => 'Pak Iwan']);
        $gudang = User::factory()->gudang()->create();
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->customer()->create();

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Uji', 'unit' => 'kg', 'is_active' => true, 'standard_price' => 38000,
        ]);
        $telur = Ingredient::factory()->create([
            'name' => 'Telur Uji', 'unit' => 'kg', 'is_active' => true, 'standard_price' => 29000,
        ]);

        // Pembelian Des 2026: 2 Des @38.000 (dalam rentang kustom), 4 Des @50.000 (di luar rentang kustom 1-3 Des), Nov @30.000
        $this->createConfirmedReceipt('RC-NOV', '2026-11-20', $ayam, 10, 30000, $owner, $gudang);
        $this->createConfirmedReceipt('RC-DEC-2', '2026-12-02', $ayam, 10, 38000, $owner, $gudang);
        $this->createConfirmedReceipt('RC-DEC-4', '2026-12-04', $ayam, 5, 50000, $owner, $gudang);

        $masterBefore = (float) $ayam->fresh()->standard_price;

        $first = $this->actingAs($owner)->postJson(route('admin.price-periods.market-notes.store'), [
            'ingredient_id' => $ayam->id,
            'date' => '2026-12-02',
            'price' => 39500,
            'reason' => null,
            'previous_id' => null,
        ])->assertCreated()
            ->assertJsonPath('note.date', '2026-12-02')
            ->assertJsonPath('note.price', 39500)
            ->assertJsonPath('note.reason', null)
            ->assertJsonPath('note.changed_by', 'Pak Iwan')
            ->assertJsonPath('note.unit', 'kg');

        $firstId = (int) $first->json('note.id');

        $this->actingAs($owner)->postJson(route('admin.price-periods.market-notes.store'), [
            'ingredient_id' => $ayam->id,
            'date' => '2026-12-02',
            'price' => 40000,
            'reason' => 'Salah catat harga pasar',
            'previous_id' => $firstId,
        ])->assertCreated()
            ->assertJsonPath('note.price', 40000)
            ->assertJsonPath('note.reason', 'Salah catat harga pasar')
            ->assertJsonCount(2, 'market_notes')
            ->assertJsonPath('market_notes.0.price', 40000)
            ->assertJsonPath('market_notes.1.price', 39500);

        $this->actingAs($owner)->postJson(route('admin.price-periods.market-notes.store'), [
            'ingredient_id' => $ayam->id,
            'date' => '2026-12-03',
            'price' => 41000,
        ])->assertCreated();

        // Catatan manual tidak menimpa harga master maupun log harga beli master.
        $this->assertSame($masterBefore, (float) $ayam->fresh()->standard_price);
        $this->assertSame(0, IngredientPriceLog::query()->count());

        $endpoint = route('admin.price-periods.purchase-reference');

        // Rentang kustom inklusif 1-3 Des 2026.
        $custom = $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query([
            'starts_on' => '2026-12-02',
            'reference_start' => '2026-12-01',
            'reference_end' => '2026-12-03',
            'ingredient_ids' => [$ayam->id, $telur->id],
        ]))->assertOk()
            ->assertJsonPath('draft_starts_on', '2026-12-02')
            ->assertJsonPath('reference_period', '2026-12')
            ->assertJsonPath('reference_start', '2026-12-01')
            ->assertJsonPath('reference_end', '2026-12-03')
            ->assertJsonPath('is_read_only', true);

        $items = collect($custom->json('items'))->keyBy('ingredient_id');
        $ayamItem = $items[$ayam->id];
        $telurItem = $items[$telur->id];

        // Rata-rata pembelian hanya dari nota (10 kg @38.000), catatan pasar tidak menambah bobot.
        $this->assertEquals(38000, $ayamItem['weighted_avg_buy_price']);
        $this->assertSame(1, $ayamItem['period_transaction_count']);
        $this->assertCount(1, $ayamItem['transactions']);
        $this->assertEquals(10.0, $ayamItem['transactions'][0]['normalized_quantity']);
        $this->assertCount(1, $ayamItem['daily_trend']);
        $this->assertSame('2026-12-02', $ayamItem['daily_trend'][0]['date']);
        $this->assertEquals(38000, $ayamItem['daily_trend'][0]['weighted_avg_buy_price']);
        $this->assertEquals(10.0, $ayamItem['daily_trend'][0]['total_quantity']);
        $this->assertEquals(380000.0, $ayamItem['daily_trend'][0]['total_value']);
        $this->assertSame([], $telurItem['transactions']);
        $this->assertSame([], $telurItem['market_notes']);

        // Catatan pasar 2-3 Des, terbaru dahulu, koreksi menyimpan riwayat.
        $this->assertCount(3, $ayamItem['market_notes']);
        $this->assertSame('2026-12-03', $ayamItem['market_notes'][0]['date']);
        $this->assertEquals(41000, $ayamItem['market_notes'][0]['price']);
        $this->assertSame('2026-12-02', $ayamItem['market_notes'][1]['date']);
        $this->assertEquals(40000, $ayamItem['market_notes'][1]['price']);
        $this->assertSame('Salah catat harga pasar', $ayamItem['market_notes'][1]['reason']);
        $this->assertSame('2026-12-02', $ayamItem['market_notes'][2]['date']);
        $this->assertEquals(39500, $ayamItem['market_notes'][2]['price']);
        $this->assertSame('kg', $ayamItem['market_notes'][1]['unit']);
        $this->assertSame('Pak Iwan', $ayamItem['market_notes'][1]['changed_by']);
        $this->assertIsString($ayamItem['market_notes'][1]['recorded_at']);
        $this->assertArrayHasKey('id', $ayamItem['market_notes'][1]);

        // Layar harian: rentang kustom satu hari (2 Des).
        $day = $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query([
            'starts_on' => '2026-12-02',
            'reference_start' => '2026-12-02',
            'reference_end' => '2026-12-02',
            'ingredient_ids' => [$ayam->id],
        ]))->assertOk()
            ->assertJsonPath('reference_start', '2026-12-02')
            ->assertJsonPath('reference_end', '2026-12-02');

        $dayItem = $day->json('items.0');
        $this->assertCount(2, $dayItem['market_notes']);
        $this->assertCount(1, $dayItem['transactions']);
        $this->assertEquals(38000, $dayItem['weighted_avg_buy_price']);

        // Tanpa rentang kustom: tetap fallback bulan kalender sebelumnya (Des 2026 penuh).
        $fallback = $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query([
            'starts_on' => '2027-01-01',
            'ingredient_ids' => [$ayam->id],
        ]))->assertOk()
            ->assertJsonPath('reference_period', '2026-12')
            ->assertJsonPath('reference_start', '2026-12-01')
            ->assertJsonPath('reference_end', '2026-12-31');

        $fallbackItem = $fallback->json('items.0');
        $this->assertCount(2, $fallbackItem['transactions']);
        $this->assertCount(3, $fallbackItem['market_notes']);

        // Validasi pasangan rentang kustom.
        $base = ['starts_on' => '2026-12-02', 'ingredient_ids' => [$ayam->id]];
        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query($base + ['reference_start' => '2026-12-01']))->assertUnprocessable();
        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query($base + ['reference_end' => '2026-12-03']))->assertUnprocessable();
        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query($base + ['reference_start' => '2026-12-03', 'reference_end' => '2026-12-01']))->assertUnprocessable();
        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query($base + ['reference_start' => '2026-12-01', 'reference_end' => '2027-01-01']))->assertUnprocessable();
        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query($base + ['reference_start' => 'bukan-tanggal', 'reference_end' => '2026-12-03']))->assertUnprocessable();

        // Isolasi role: admin operasional & customer ditolak 403; gudang diizinkan membaca acuan harga beli harian.
        $this->actingAs($admin)->getJson($endpoint.'?'.http_build_query($base))->assertForbidden();
        $this->actingAs($gudang)->getJson($endpoint.'?'.http_build_query($base))->assertOk();
        $this->actingAs($customer)->getJson($endpoint.'?'.http_build_query($base))->assertForbidden();
    }

    public function test_market_note_store_validates_stale_previous_id_and_requires_reason_on_correction(): void
    {
        $owner = User::factory()->superAdmin()->create(['name' => 'Pemilik Uji']);
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = User::factory()->customer()->create();
        $sku = Ingredient::factory()->create(['name' => 'Cabai Uji', 'unit' => 'kg', 'is_active' => true, 'standard_price' => 55000]);
        $inactive = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => false]);
        $url = route('admin.price-periods.market-notes.store');

        $payload = ['ingredient_id' => $sku->id, 'date' => '2026-12-30', 'price' => 55000];

        // Isolasi role + tamu: admin operasional & customer ditolak 403; gudang diizinkan mencatat harga beli harian.
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->actingAs($admin)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($gudang)->postJson($url, ['ingredient_id' => $sku->id, 'date' => '2026-12-29', 'price' => 54000])->assertCreated();
        $this->actingAs($customer)->postJson($url, $payload)->assertForbidden();

        // Validasi input.
        $this->actingAs($owner)->postJson($url, ['ingredient_id' => $inactive->id, 'date' => '2026-12-30', 'price' => 10000])->assertUnprocessable();
        $this->actingAs($owner)->postJson($url, ['ingredient_id' => $sku->id, 'date' => '2027-01-01', 'price' => 10000])->assertUnprocessable();
        $this->actingAs($owner)->postJson($url, ['ingredient_id' => $sku->id, 'date' => '2026-12-30', 'price' => 0])->assertUnprocessable();
        $this->actingAs($owner)->postJson($url, ['ingredient_id' => $sku->id, 'date' => 'bukan-tanggal', 'price' => 10000])->assertUnprocessable();

        $created = $this->actingAs($owner)->postJson($url, $payload)
            ->assertCreated()
            ->assertJsonStructure([
                'note' => ['id', 'date', 'price', 'reason', 'changed_by', 'recorded_at', 'unit'],
                'market_notes' => [['id', 'date', 'price', 'reason', 'changed_by', 'recorded_at', 'unit']],
            ]);
        $firstId = (int) $created->json('note.id');

        // Catatan aktif kedua untuk bahan, satuan, dan tanggal yang sama ditolak.
        $this->actingAs($owner)->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('previous_id');

        // Koreksi wajib alasan.
        $this->actingAs($owner)->postJson($url, $payload + ['previous_id' => $firstId])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($owner)->postJson($url, $payload + ['previous_id' => $firstId, 'reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors('reason');

        // previous_id tidak dikenal / bukan catatan aktif ditolak.
        $this->actingAs($owner)->postJson($url, array_replace($payload, ['previous_id' => 999999, 'reason' => 'Koreksi']))->assertUnprocessable()->assertJsonValidationErrors('previous_id');
        $corrected = $this->actingAs($owner)->postJson($url, array_replace($payload, ['price' => 56000, 'previous_id' => $firstId, 'reason' => 'Harga naik']))->assertCreated();
        $this->assertSame(56000.0, (float) $corrected->json('note.price'));
        // firstId sudah digantikan; koreksi ulang dengan firstId dianggap stale.
        $this->actingAs($owner)->postJson($url, array_replace($payload, ['price' => 57000, 'previous_id' => $firstId, 'reason' => 'Koreksi basi']))->assertUnprocessable()->assertJsonValidationErrors('previous_id');

        $this->assertSame(2, DB::table('market_price_notes')->where('ingredient_id', $sku->id)->where('date', '2026-12-30')->count());
        $this->assertSame(3, DB::table('market_price_notes')->where('ingredient_id', $sku->id)->count());
        $this->assertSame(55000.0, (float) $sku->fresh()->standard_price);
        $this->assertSame(0, IngredientPriceLog::query()->count());
    }

    public function test_price_period_draft_reference_dates_are_owner_only_preserved_and_locked_when_published(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $sku = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $url = route('admin.price-periods.save');

        $base = [
            'customer_id' => null,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'prices' => [$sku->id => 42000],
        ];

        // Validasi rentang acuan pemilik.
        $this->actingAs($owner)->post($url, $base + ['reference_start' => '2026-12-01'])->assertSessionHasErrors('reference_end');
        $this->actingAs($owner)->post($url, $base + ['reference_end' => '2026-12-03'])->assertSessionHasErrors('reference_start');
        $this->actingAs($owner)->post($url, $base + ['reference_start' => '2026-12-03', 'reference_end' => '2026-12-01'])->assertSessionHasErrors('reference_end');
        $this->actingAs($owner)->post($url, $base + ['reference_start' => '2026-12-01', 'reference_end' => '2027-01-01'])->assertSessionHasErrors('reference_end');

        // Pemilik menyimpan draf dengan rentang acuan kustom.
        $this->actingAs($owner)->post($url, $base + [
            'reference_start' => '2026-12-01',
            'reference_end' => '2026-12-03',
        ])->assertSessionHasNoErrors();

        $periodId = (int) DB::table('price_periods')->value('id');
        $row = DB::table('price_periods')->find($periodId);
        $this->assertSame('2026-12-01', $row->reference_start);
        $this->assertSame('2026-12-03', $row->reference_end);

        // Pemilik melihat kolom acuan di halaman indeks.
        $ownerProps = $this->actingAs($owner)->get(route('admin.price-periods.index'))->assertOk()->viewData('page')['props'];
        $ownerPeriod = collect($ownerProps['periods'])->firstWhere('id', $periodId);
        $this->assertSame('2026-12-01', $ownerPeriod->reference_start);
        $this->assertSame('2026-12-03', $ownerPeriod->reference_end);

        // Admin tidak menerima kolom acuan.
        $adminProps = $this->actingAs($admin)->get(route('admin.price-periods.index'))->assertOk()->viewData('page')['props'];
        $adminPeriod = collect($adminProps['periods'])->firstWhere('id', $periodId);
        $this->assertFalse(property_exists($adminPeriod, 'reference_start'));
        $this->assertFalse(property_exists($adminPeriod, 'reference_end'));

        // Edit admin (tanpa / dengan field acuan) mempertahankan acuan pemilik.
        $this->actingAs($admin)->post($url, $base + [
            'id' => $periodId,
            'prices' => [$sku->id => 43000],
            'reference_start' => '2026-11-01',
            'reference_end' => '2026-11-30',
        ])->assertSessionHasNoErrors();
        $row = DB::table('price_periods')->find($periodId);
        $this->assertSame('2026-12-01', $row->reference_start);
        $this->assertSame('2026-12-03', $row->reference_end);

        // Draf baru oleh admin tidak menyimpan acuan meski dikirim.
        $this->actingAs($admin)->post($url, $base + [
            'starts_on' => '2027-02-01',
            'ends_on' => '2027-02-28',
            'reference_start' => '2026-12-01',
            'reference_end' => '2026-12-03',
        ])->assertSessionHasNoErrors();
        $adminDraft = DB::table('price_periods')->orderByDesc('id')->first();
        $this->assertNull($adminDraft->reference_start);
        $this->assertNull($adminDraft->reference_end);

        // Pemilik dapat mengosongkan acuan (kembali ke fallback bulan sebelumnya).
        $this->actingAs($owner)->post($url, $base + [
            'id' => $periodId,
            'reference_start' => null,
            'reference_end' => null,
        ])->assertSessionHasNoErrors();
        $row = DB::table('price_periods')->find($periodId);
        $this->assertNull($row->reference_start);
        $this->assertNull($row->reference_end);

        // Setel ulang lalu terbitkan: kontrak terbit terkunci.
        $this->actingAs($owner)->post($url, $base + [
            'id' => $periodId,
            'reference_start' => '2026-12-01',
            'reference_end' => '2026-12-03',
        ])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('admin.price-periods.publish', $periodId))->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($url, $base + [
            'id' => $periodId,
            'reference_start' => '2026-11-01',
            'reference_end' => '2026-11-30',
        ])->assertStatus(409);
        $row = DB::table('price_periods')->find($periodId);
        $this->assertSame('2026-12-01', $row->reference_start);
        $this->assertSame('2026-12-03', $row->reference_end);
        $this->assertNotNull($row->published_at);
    }

    public function test_purchase_prices_page_is_owner_only_has_sidebar_menu_and_redirects_legacy_daily_tab(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = User::factory()->customer()->create();

        $tempe = Ingredient::factory()->create([
            'name' => 'Tempe Uji',
            'unit' => 'kg',
            'is_active' => true,
            'standard_price' => 14500,
            'selling_price' => 19000,
        ]);
        $inactive = Ingredient::factory()->create([
            'name' => 'Tempe Nonaktif',
            'unit' => 'kg',
            'is_active' => false,
        ]);

        $url = route('admin.purchase-prices.index');

        // Isolasi akses: tamu dialihkan ke login; admin operasional dan customer ditolak 403; gudang diizinkan mencatat harga beli tanpa akses harga kontrak.
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($admin)->get($url)->assertForbidden();
        $this->actingAs($customer)->get($url)->assertForbidden();

        $gudangRes = $this->actingAs($gudang)->get($url)->assertOk();
        $gudangRes->assertInertia(fn ($page) => $page
            ->component('PurchasePrices/Index')
            ->where('isOwner', false)
            ->where('initialTab', 'item')
            ->has('catalog', 1)
            ->where('catalog.0.id', $tempe->id)
            ->missing('catalog.0.standard_price')
            ->missing('catalog.0.selling_price')
            ->where('navigation.groups', function ($groups): bool {
                $labels = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();

                return in_array('Harga Beli', $labels, true)
                    && ! in_array('Harga Jual / Kontrak', $labels, true);
            })
        );

        // Pemilik membuka Harga Beli: tab awal 'item', katalog aktif tanpa membocorkan standard_price/selling_price, sidebar aktif tepat di atas Harga Jual.
        $ownerRes = $this->actingAs($owner)->get($url)->assertOk();
        $ownerRes->assertInertia(fn ($page) => $page
            ->component('PurchasePrices/Index')
            ->where('isOwner', true)
            ->where('initialTab', 'item')
            ->where('initialIngredientId', null)
            ->has('catalog', 1)
            ->where('catalog.0.id', $tempe->id)
            ->where('catalog.0.name', 'Tempe Uji')
            ->where('catalog.0.unit', 'kg')
            ->missing('catalog.0.standard_price')
            ->missing('catalog.0.selling_price')
            ->where('navigation.groups.1.items.2.label', 'Harga Beli')
            ->where('navigation.groups.1.items.2.active', true)
            ->where('navigation.groups.1.items.3.label', 'Harga Jual / Kontrak')
            ->where('navigation.groups.1.items.3.active', false)
        );

        // Query tab=daily dan ingredient_id aktif diterima; ingredient nonaktif diabaikan.
        $this->actingAs($owner)
            ->get(route('admin.purchase-prices.index', ['tab' => 'daily', 'ingredient_id' => $tempe->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('initialTab', 'daily')
                ->where('initialIngredientId', $tempe->id)
            );

        $this->actingAs($owner)
            ->get(route('admin.purchase-prices.index', ['ingredient_id' => $inactive->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialIngredientId', null));

        // URL lama /admin/price-periods?tab=daily dialihkan ke Harga Beli untuk pemilik, tetap di Harga Jual untuk admin operasional.
        $this->actingAs($owner)
            ->get(route('admin.price-periods.index', ['tab' => 'daily']))
            ->assertRedirect(route('admin.purchase-prices.index', ['tab' => 'daily']));

        $this->actingAs($admin)
            ->get(route('admin.price-periods.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PricePeriods/Index')
                ->where('navigation.groups', function ($groups): bool {
                    $labels = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();

                    return ! in_array('Harga Beli', $labels, true);
                })
            );
    }

    public function test_market_note_chain_enforces_database_uniqueness_for_initial_and_correction_rows(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $sku = Ingredient::factory()->create(['name' => 'Bawang Chain Uji', 'unit' => 'kg', 'is_active' => true]);
        $url = route('admin.price-periods.market-notes.store');
        $date = '2026-12-28';

        $res1 = $this->actingAs($owner)->postJson($url, [
            'ingredient_id' => $sku->id,
            'date' => $date,
            'price' => 32000,
        ])->assertCreated();
        $note1Id = (int) $res1->json('note.id');
        $this->assertSame(1, (int) DB::table('market_price_notes')->where('id', $note1Id)->value('initial_slot'));

        $initialConflict = false;
        try {
            DB::transaction(static function () use ($sku, $date, $owner): void {
                DB::table('market_price_notes')->insert([
                    'ingredient_id' => $sku->id,
                    'unit' => 'kg',
                    'date' => $date,
                    'price' => 32500,
                    'reason' => null,
                    'previous_id' => null,
                    'initial_slot' => 1,
                    'changed_by' => $owner->id,
                    'recorded_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (QueryException) {
            $initialConflict = true;
        }
        $this->assertTrue($initialConflict, 'Insert baris awal duplikat dengan initial_slot=1 wajib ditolak unique constraint DB.');

        $res2 = $this->actingAs($owner)->postJson($url, [
            'ingredient_id' => $sku->id,
            'date' => $date,
            'price' => 33000,
            'reason' => 'Koreksi pertama',
            'previous_id' => $note1Id,
        ])->assertCreated();
        $note2Id = (int) $res2->json('note.id');
        $this->assertNull(DB::table('market_price_notes')->where('id', $note2Id)->value('initial_slot'));

        $branchConflict = false;
        try {
            DB::transaction(static function () use ($sku, $date, $note1Id, $owner): void {
                DB::table('market_price_notes')->insert([
                    'ingredient_id' => $sku->id,
                    'unit' => 'kg',
                    'date' => $date,
                    'price' => 33500,
                    'reason' => 'Cabang ilegal',
                    'previous_id' => $note1Id,
                    'initial_slot' => null,
                    'changed_by' => $owner->id,
                    'recorded_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (QueryException) {
            $branchConflict = true;
        }
        $this->assertTrue($branchConflict, 'Insert koreksi cabang pada previous_id yang sama wajib ditolak unique constraint DB.');

        $this->actingAs($owner)->postJson($url, [
            'ingredient_id' => $sku->id,
            'date' => $date,
            'price' => 34000,
            'reason' => 'Koreksi sah berurutan',
            'previous_id' => $note2Id,
        ])->assertCreated();
    }

    public function test_purchase_reference_and_draft_save_reject_custom_range_exceeding_366_days(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $sku = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $endpoint = route('admin.price-periods.purchase-reference');

        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query([
            'starts_on' => '2026-12-31',
            'reference_start' => '2025-12-30',
            'reference_end' => '2026-12-31',
            'ingredient_ids' => [$sku->id],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['reference_end']);

        $this->actingAs($owner)->getJson($endpoint.'?'.http_build_query([
            'starts_on' => '2026-12-31',
            'reference_start' => '2025-12-31',
            'reference_end' => '2026-12-31',
            'ingredient_ids' => [$sku->id],
        ]))->assertOk();

        $this->actingAs($owner)->post(route('admin.price-periods.save'), [
            'customer_id' => null,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'reference_start' => '2025-12-30',
            'reference_end' => '2026-12-31',
            'prices' => [$sku->id => 42000],
        ])->assertRedirect()->assertSessionHasErrors(['reference_end']);
    }

    public function test_purchase_prices_defaults_to_most_recently_purchased_active_ingredient_when_available(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $kosong = Ingredient::factory()->create(['name' => 'Aaaa Kosong', 'unit' => 'kg', 'is_active' => true]);
        $tempe = Ingredient::factory()->create(['name' => 'Zzzz Tempe', 'unit' => 'kg', 'is_active' => true]);

        $this->createConfirmedReceipt('RC-RECENT-TEMPE', '2026-12-29', $tempe, 12, 15000, $owner, $gudang);

        $this->actingAs($owner)
            ->get(route('admin.purchase-prices.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialIngredientId', $tempe->id));

        $this->actingAs($owner)
            ->get(route('admin.purchase-prices.index', ['ingredient_id' => $kosong->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialIngredientId', $kosong->id));
    }

    public function test_shopping_list_exposes_explicit_is_owner_prop_for_owner_only_links(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();

        $this->actingAs($owner)
            ->get(route('shopping-list.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('isOwner', true));

        $this->actingAs($gudang)
            ->get(route('shopping-list.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('isOwner', false));
    }
}
