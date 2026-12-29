<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\MaterialReceiptService;
use App\Services\NavigationMenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationalV4V5HandoffTest extends TestCase
{
    use RefreshDatabase;

    private function publishCustomerPeriod(User $actor, Customer $customer, array $prices): int
    {
        return DB::table('price_periods')->insertGetId([
            'customer_id' => $customer->id,
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
            'published_at' => now(),
            'created_by' => $actor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeys(array $node, array $forbiddenKeys, string $path = 'props'): void
    {
        foreach ($node as $key => $value) {
            if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
                $this->fail("Kunci terlarang '{$key}' bocor di {$path}.{$key}");
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbiddenKeys, "{$path}.{$key}");
            }
        }
    }

    public function test_save_draft_redirects_to_queue_with_filters_and_errors_stay(): void
    {
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $intake = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'delivery_date' => today()->addDay()->toDateString(),
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Ayam', 'quantity' => 5, 'unit' => 'kg']]],
        ]);

        $query = [
            'status' => 'needs_review',
            'overdue' => 1,
            'search' => 'Hermina',
            'customer_id' => $rs->id,
            'sort' => 'delivery_date',
            'dir' => 'asc',
            'page' => 2,
            'view' => 'all',
        ];

        $this->actingAs($admin)
            ->from(route('order-intakes.review', ['orderIntake' => $intake, ...$query]))
            ->post(route('order-intakes.draft', ['orderIntake' => $intake, ...$query]), [
                'review_version' => 1,
                'items' => [['raw_name' => 'Ayam', 'ingredient_id' => null, 'unit' => 'kg', 'quantity' => 0]],
            ])
            ->assertRedirect(route('order-intakes.review', ['orderIntake' => $intake, ...$query]))
            ->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($admin)
            ->post(route('order-intakes.draft', ['orderIntake' => $intake, ...$query]), [
                'review_version' => 1,
                'delivery_date' => today()->addDay()->toDateString(),
                'items' => [['raw_name' => 'Ayam', 'ingredient_id' => null, 'unit' => 'kg', 'quantity' => 5, 'notes' => '[Perlu klarifikasi RS] Catatan asli']],
            ])
            ->assertRedirect(route('order-intakes.index', $query))
            ->assertSessionHas('success');

        $this->assertSame('[Perlu klarifikasi RS] Catatan asli', $intake->fresh()->review_draft['items'][0]['notes']);
    }

    public function test_admin_and_super_admin_handoff_to_gudang_notifications_and_read_isolation(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Pemilik']);
        $admin = User::factory()->admin()->create(['name' => 'Admin Handoff']);
        $gudang = User::factory()->gudang()->create(['name' => 'Staf Gudang']);
        $otherGudang = User::factory()->gudang()->create(['name' => 'Staf Gudang 2']);
        $rs = Customer::factory()->create(['name' => 'RS Hermina Pandanaran', 'nota_code' => 'HPDN', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);
        $this->publishCustomerPeriod($superAdmin, $rs, [$ayam->id => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 45000]]);

        $tomorrow = today()->addDay()->toDateString();
        $intake = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rs, true),
                'input_date' => today()->toDateString(),
                'order_date' => today()->toDateString(),
                'items' => [],
            ],
        ]);

        // Admin Operasional Setujui & Kirim ke Gudang -> kembali ke antrean PO dengan notice RS & PO
        $this->actingAs($admin)
            ->post(route('order-intakes.approve', ['orderIntake' => $intake, 'status' => 'needs_review']), [
                'delivery_date' => $tomorrow,
                'next_step' => 'queue',
                'items' => [['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 5]],
            ])
            ->assertRedirect(route('order-intakes.index', ['status' => 'needs_review']))
            ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, 'RS Hermina Pandanaran') && str_contains($msg, 'Gudang'));

        $this->actingAs($admin)->get('/shopping-list')->assertForbidden();

        // PO besok muncul pada badge sidebar Gudang & upcomingCount
        $gudangBadges = app(NavigationMenuService::class)->pendingBadgesForUser($gudang);
        $this->assertSame(1, $gudangBadges['shopping-list.index'] ?? null);
        $this->actingAs($gudang)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('upcomingCount', 1));

        // Gudang menerima notifikasi bebas harga jual
        $notif = $gudang->fresh()->unreadNotifications()->firstOrFail();
        $this->assertSame('po_sent_to_warehouse', $notif->data['kind']);
        $this->assertStringNotContainsString('45000', json_encode($notif->data));
        $this->assertStringNotContainsString('45.000', json_encode($notif->data));

        // Super Admin juga menerima notifikasi handoff (bukan aktor)
        $this->assertSame(1, $superAdmin->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $admin->fresh()->unreadNotifications()->count());

        // Isolasi mark-read antar pengguna: Gudang 2 tidak boleh menandai notifikasi Gudang 1
        $this->actingAs($otherGudang)
            ->post(route('notifications.read', $notif->id))
            ->assertNotFound();
        $this->assertNull($notif->fresh()->read_at);

        // Gudang 1 menandai dibaca -> redirect ke shopping-list PO terkait
        $order = SupplyOrder::where('intake_id', $intake->id)->firstOrFail();
        $this->actingAs($gudang)
            ->post(route('notifications.read', $notif->id))
            ->assertRedirect($notif->data['url']);
        $this->assertNotNull($notif->fresh()->read_at);

        // Super Admin dapat memilih Setujui & Langsung Belanja
        $intake2 = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $superAdmin->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rs, true),
                'input_date' => today()->toDateString(),
                'order_date' => today()->toDateString(),
                'items' => [],
            ],
        ]);
        $this->actingAs($superAdmin)
            ->post(route('order-intakes.approve', $intake2), [
                'delivery_date' => today()->toDateString(),
                'next_step' => 'shopping',
                'items' => [['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2]],
            ])
            ->assertRedirectContains('/shopping-list')
            ->assertRedirectContains('order_id=');

        // Gudang menyelesaikan packing -> Admin & Super Admin menerima notifikasi packing_completed
        $line = $order->items()->sole();
        $this->actingAs($gudang)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'handoff-pack-1',
                'purchase_date' => today()->toDateString(),
                'realization_date' => today()->toDateString(),
                'weight_confirmed' => true,
                'items' => [['id' => $line->id, 'bought_quantity' => 0, 'delivered_quantity' => 5, 'unit_buy_price' => 0]],
            ])
            ->assertRedirect();

        $adminNotif = $admin->fresh()->unreadNotifications()->firstOrFail();
        $this->assertSame('packing_completed', $adminNotif->data['kind']);
        $this->assertStringContainsString('RS Hermina Pandanaran', $adminNotif->data['message']);
        $this->actingAs($admin)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $admin->fresh()->unreadNotifications()->count());
        // Dua PO disetujui (intake RS + intake2 Super Admin), keduanya tidak terhapus oleh read-all Admin
        $this->assertSame(2, $otherGudang->fresh()->unreadNotifications()->count());
    }

    public function test_merged_stock_purchase_mode_isolates_prices_and_consolidates_sidebar(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::factory()->create(['name' => 'Toko Berkah', 'is_active' => true]);
        $minyak = Ingredient::factory()->create(['name' => 'Minyak Goreng', 'unit' => 'liter', 'standard_price' => 17000, 'selling_price' => 21000, 'is_active' => true]);

        $receipt = app(MaterialReceiptService::class)->createDraft([
            'supplier_id' => $vendor->id,
            'purchase_date' => today()->toDateString(),
            'receipt_date' => today()->toDateString(),
            'items' => [['ingredient_id' => $minyak->id, 'unit' => 'liter', 'bought' => 10, 'good_quantity' => 10, 'damaged_quantity' => 0, 'unit_price' => 18000]],
        ], $superAdmin);
        $this->assertNotNull($receipt->id);

        $superLabels = collect(config('menu.super_admin'))->flatMap(fn (array $g): array => array_column($g['items'], 'label'))->all();
        $gudangLabels = collect(config('menu.gudang'))->flatMap(fn (array $g): array => array_column($g['items'], 'label'))->all();
        $this->assertNotContains('Pembelian Bahan Baku', $superLabels);
        $this->assertNotContains('Vendor', $superLabels);
        $this->assertContains('Persediaan', $superLabels);
        $this->assertContains('Riwayat Transaksi', $superLabels);
        $this->assertContains('Manajemen Akun', $superLabels);
        $this->assertNotContains('Pembelian Bahan Baku', $gudangLabels);
        $this->assertNotContains('Vendor', $gudangLabels);
        $this->assertSame(['Beranda', 'Belanja & Packing', 'Persediaan', 'Cetak Laporan'], $gudangLabels);

        $this->actingAs($admin)->get('/shopping-list?mode=stock')->assertForbidden();

        $this->actingAs($superAdmin)
            ->get('/shopping-list?mode=stock')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'stock')
                ->has('purchaseForm.suppliers', 1)
                ->where('recentReceipts.0.total_amount', 180000)
            );

        $gudangRes = $this->actingAs($gudang)
            ->get('/shopping-list?mode=stock')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'stock')
                ->where('purchaseForm.purchaseOrders', [])
                ->has('recentReceipts', 1)
            );

        $this->assertNoForbiddenKeys($gudangRes->viewData('page')['props'], [
            'standard_price', 'selling_price', 'unit_sell_price', 'unit_price', 'total_amount', 'margin_amount', 'cost_price', 'unit_cost_price',
        ]);
    }

    public function test_option_b_surplus_checked_unchecked_draft_zero_negative_prior_alloc_and_idempotency(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Option B', 'nota_code' => 'OPTB', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        $makeOrder = function (string $code, float $qty) use ($superAdmin, $rs, $ayam, $today): array {
            $order = SupplyOrder::create([
                'order_number' => $code,
                'nota_number' => 'NT-'.$code,
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'order_date' => $today,
                'delivery_date' => $today,
                'status' => 'confirmed',
                'created_by' => $superAdmin->id,
            ]);
            $line = SupplyOrderItem::create([
                'supply_order_id' => $order->id,
                'ingredient_id' => $ayam->id,
                'raw_item_name' => 'Ayam Dada',
                'unit' => 'kg',
                'quantity' => $qty,
                'unit_sell_price' => 40000,
                'subtotal_sell' => round($qty * 40000, 2),
            ]);

            return [$order, $line];
        };

        // 1. Draft menyimpan pilihan unchecked (remainder_action = waste) tanpa mengubah stok atau membuat nota
        [$oDraft, $lDraft] = $makeOrder('OPTB-1', 20);
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oDraft), [
            'mode' => 'draft',
            'version' => 1,
            'purchase_date' => $today,
            'realization_date' => $today,
            'items' => [[
                'id' => $lDraft->id,
                'bought_quantity' => 21,
                'delivered_quantity' => 20.1,
                'unit_buy_price' => 35000,
                'remainder_action' => 'waste',
            ]],
        ])->assertSessionHas('success');

        $this->assertEquals(0.0, (float) $ayam->refresh()->current_stock);
        $this->assertDatabaseCount('material_receipts', 0);
        $this->actingAs($gudang)->get('/shopping-list')->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.packing_draft.items.0.bought_quantity', 21)
            ->where('rows.0.packing_draft.items.0.delivered_quantity', 20.1)
            ->where('rows.0.packing_draft.items.0.unit_buy_price', 35000)
            ->where('rows.0.packing_draft.items.0.remainder_action', 'waste')
        );

        // 2. Finalize unchecked (Simpan sisa ke inventori OFF) -> 0.9 kg dicatat non-stok untuk audit/biaya, stok akhir 0
        $payloadWaste = [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'optb-waste-1',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lDraft->id,
                'bought_quantity' => 21,
                'delivered_quantity' => 20.1,
                'unit_buy_price' => 35000,
                'remainder_action' => 'waste',
            ]],
        ];
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oDraft), $payloadWaste)->assertRedirect();
        $this->assertNull($oDraft->refresh()->packing_draft);
        $this->assertEquals(0.0, (float) $ayam->refresh()->current_stock);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $ayam->id,
            'condition' => 'rusak',
            'quantity' => 0.9,
        ]);

        // Duplicate submission -> idempoten, tidak menambah receipt/mutasi lagi
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oDraft), $payloadWaste)->assertSessionHas('info');
        $this->assertDatabaseCount('material_receipts', 1);

        // 3. Finalize checked (Simpan sisa ke inventori ON) -> 0.9 kg masuk inventori
        [$oStock, $lStock] = $makeOrder('OPTB-2', 20);
        $this->actingAs($superAdmin)->post(route('shopping-list.complete-packing', $oStock), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'optb-stock-1',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lStock->id,
                'bought_quantity' => 21,
                'delivered_quantity' => 20.1,
                'unit_buy_price' => 35000,
                'remainder_action' => 'stock',
            ]],
        ])->assertRedirect();
        $this->assertEquals(0.9, (float) $ayam->refresh()->current_stock);

        // 4. Zero surplus (20 vs 20) dan negative surplus (beli 19.1, kirim 20 pakai stok 0.9) -> tidak ada waste & stok akhir 0
        [$oNeg, $lNeg] = $makeOrder('OPTB-3', 20);
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oNeg), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'optb-neg-1',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lNeg->id,
                'bought_quantity' => 19.1,
                'delivered_quantity' => 20,
                'unit_buy_price' => 35000,
                'remainder_action' => 'waste',
            ]],
        ])->assertRedirect();
        $this->assertEquals(0.0, (float) $ayam->refresh()->current_stock);
        $this->assertSame(1, DB::table('material_receipt_details')->where('ingredient_id', $ayam->id)->where('condition', 'rusak')->count());

        // 5. Prior allocation (5 kg sudah dialokasikan): beli 21, kirim 20.1 unchecked -> stok lama 5 kg TIDAK terhapus!
        $receiptService = app(MaterialReceiptService::class);
        $r1 = $receiptService->createDraft([
            'purchase_date' => $today,
            'receipt_date' => $today,
            'items' => [['ingredient_id' => $ayam->id, 'unit' => 'kg', 'bought' => 5, 'good_quantity' => 5, 'damaged_quantity' => 0, 'unit_price' => 34000]],
        ], $superAdmin);
        $r1Confirmed = $receiptService->confirmReceipt($r1, $gudang);
        [$oPrior, $lPrior] = $makeOrder('OPTB-4', 20);
        DB::table('receipt_allocations')->insert([
            'material_receipt_detail_id' => $r1Confirmed->details()->where('condition', 'baik')->sole()->id,
            'supply_order_item_id' => $lPrior->id,
            'quantity' => 5,
            'created_by' => $superAdmin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $lPrior->forceFill(['reserved_quantity' => 5])->save();

        $this->actingAs($superAdmin)->post(route('shopping-list.complete-packing', $oPrior), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'optb-prior-1',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lPrior->id,
                'bought_quantity' => 21,
                'delivered_quantity' => 20.1,
                'unit_buy_price' => 35000,
                'remainder_action' => 'waste',
            ]],
        ])->assertRedirect();

        $this->assertEquals(5.0, (float) $ayam->refresh()->current_stock);
        $this->assertEquals(20.1, (float) DB::table('receipt_allocations')->where('supply_order_item_id', $lPrior->id)->sum('quantity'));
        // reserved_quantity mengikuti invarian <= quantity PO (20.0) di seluruh aplikasi
        $this->assertEquals(20.0, (float) $lPrior->refresh()->reserved_quantity);
    }

    public function test_ai_ui_copy_has_no_provider_branding_while_ai_endpoint_still_works(): void
    {
        foreach ([
            resource_path('js/Pages/OrderIntakes/Index.tsx'),
            resource_path('js/Pages/OrderIntakes/Review.tsx'),
            resource_path('js/Components/Forms/OrderRevision.tsx'),
            resource_path('js/Pages/CustomerPortal/ReviewIntake.tsx'),
            resource_path('js/Components/Shopping/BelanjaPackingWorkspace.tsx'),
        ] as $path) {
            $contents = file_get_contents($path);
            $this->assertNotFalse($contents);
            $this->assertStringNotContainsString('Pindai dengan Gemini', $contents);
            $this->assertStringNotContainsString('Baca dengan Gemini', $contents);
            $this->assertStringNotContainsString('Gemini Flash AI', $contents);
        }

        $workspace = file_get_contents(resource_path('js/Components/Shopping/BelanjaPackingWorkspace.tsx'));
        $this->assertNotFalse($workspace);
        $this->assertStringContainsString('Simpan sisa ke inventori', $workspace);
        $this->assertStringNotContainsString('Susut / rusak', $workspace);
        $this->assertStringContainsString('Tambah Nota', $workspace);
        $this->assertStringContainsString('Unggah Nota', $workspace);
        $this->assertStringContainsString('Diproses…', $workspace);
        $this->assertStringNotContainsString('Tambah Nota AI', $workspace);
        $this->assertStringNotContainsString('pembaca nota AI', $workspace);
        $this->assertStringContainsString('Gunakan stok tersedia untuk semua bahan', $workspace);

        $shoppingPage = file_get_contents(resource_path('js/Pages/ShoppingList/Index.tsx'));
        $this->assertNotFalse($shoppingPage);
        $this->assertStringNotContainsString('Sedang Dibuka', $shoppingPage);
        $this->assertStringNotContainsString('nota AI', $shoppingPage);

        $receiptForm = file_get_contents(resource_path('js/Pages/MaterialReceipts/ReceiptForm.tsx'));
        $this->assertNotFalse($receiptForm);
        $this->assertStringNotContainsString('dengan AI', $receiptForm);
        $this->assertStringNotContainsString('tanpa AI', $receiptForm);
        $this->assertStringNotContainsString('Hentikan AI', $receiptForm);

        // Pastikan fungsi AI /gemini tetap aktif
        config([
            'services.ai.provider' => 'gemini',
            'services.gemini.api_key' => 'fake',
            'services.orcarouter.api_key' => '',
        ]);
        Http::fakeSequence()
            ->push(['candidates' => []])
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'items' => [['raw_name' => 'Wortel', 'quantity' => 3, 'unit' => 'kg']],
            ])]]]]]]);

        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $intake = OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
        ]);

        $this->actingAs($admin)
            ->post(route('order-intakes.gemini', $intake), ['raw_text' => 'Wortel 3 kg'])
            ->assertSessionHasErrors(['raw_text' => 'Pembaca otomatis belum berhasil membaca barang. Periksa pesan, coba lagi atau lanjutkan input manual.']);

        $this->actingAs($admin)
            ->post(route('order-intakes.gemini', $intake), ['raw_text' => 'Wortel 3 kg'])
            ->assertRedirect(route('order-intakes.review', $intake));

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame('Wortel', $intake->fresh()->parsed_payload['items'][0]['raw_name']);
    }

    public function test_unified_stock_allocation_examples_competing_release_and_draft_isolation(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Unified', 'nota_code' => 'UNIF', 'is_active' => true]);
        $today = today()->toDateString();

        $makeOrder = function (string $code, array $items) use ($superAdmin, $rs, $today): array {
            $order = SupplyOrder::create([
                'order_number' => $code,
                'nota_number' => 'NT-'.$code,
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'order_date' => $today,
                'delivery_date' => $today,
                'status' => 'confirmed',
                'created_by' => $superAdmin->id,
            ]);
            $lines = [];
            foreach ($items as [$ing, $qty, $sellPrice]) {
                $lines[] = SupplyOrderItem::create([
                    'supply_order_id' => $order->id,
                    'ingredient_id' => $ing->id,
                    'raw_item_name' => $ing->name,
                    'unit' => $ing->unit,
                    'quantity' => $qty,
                    'unit_sell_price' => $sellPrice,
                    'subtotal_sell' => round($qty * $sellPrice, 2),
                ]);
            }

            return [$order, $lines];
        };

        // 1. Admin operasional tetap diblokir
        $this->actingAs($admin)->get('/shopping-list')->assertForbidden();

        // 2. Contoh 1 (Super Admin): need 25, available 6.3 -> buy 20, send 25, surplus 1.3 (checked=stock -> 1.3)
        $daging = Ingredient::factory()->create(['name' => 'Daging Sapi', 'unit' => 'kg', 'current_stock' => 6.3, 'is_active' => true]);
        [$oEx1Keep, [$lEx1Keep]] = $makeOrder('UNIF-1A', [[$daging, 25, 130000]]);
        $this->actingAs($superAdmin)->post(route('shopping-list.complete-packing', $oEx1Keep), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-1a',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lEx1Keep->id,
                'use_stock' => true,
                'selected_stock_quantity' => 6.3,
                'bought_quantity' => 20,
                'delivered_quantity' => 25,
                'unit_buy_price' => 110000,
                'remainder_action' => 'stock',
            ]],
        ])->assertRedirect();
        $this->assertEqualsWithDelta(1.3, (float) $daging->refresh()->current_stock, 0.001);

        // 3. Contoh 1 (Gudang): need 25, available 6.3 -> buy 20, send 25, surplus 1.3 (unchecked=waste -> receipt rusak 1.3, stock 0)
        $daging2 = Ingredient::factory()->create(['name' => 'Daging Sapi B', 'unit' => 'kg', 'current_stock' => 6.3, 'is_active' => true]);
        [$oEx1Waste, [$lEx1Waste]] = $makeOrder('UNIF-1B', [[$daging2, 25, 130000]]);
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oEx1Waste), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-1b',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lEx1Waste->id,
                'use_stock' => true,
                'selected_stock_quantity' => 6.3,
                'bought_quantity' => 20,
                'delivered_quantity' => 25,
                'unit_buy_price' => 110000,
                'remainder_action' => 'waste',
            ]],
        ])->assertRedirect();
        $this->assertEqualsWithDelta(0.0, (float) $daging2->refresh()->current_stock, 0.001);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $daging2->id,
            'condition' => 'baik',
            'quantity' => 18.7,
        ]);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $daging2->id,
            'condition' => 'rusak',
            'quantity' => 1.3,
        ]);

        // 4. Contoh 2 (Zero purchase): need 6.5, available 35 -> use 6.5, buy 0 (tanpa harga pasar), sisa stok 28.5, tanpa receipt baru
        $receiptCountBefore = DB::table('material_receipts')->count();
        $ikan = Ingredient::factory()->create(['name' => 'Ikan Dori', 'unit' => 'kg', 'current_stock' => 35, 'is_active' => true]);
        [$oEx2, [$lEx2]] = $makeOrder('UNIF-2', [[$ikan, 6.5, 65000]]);
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oEx2), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-2',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lEx2->id,
                'use_stock' => true,
                'selected_stock_quantity' => 6.5,
                'bought_quantity' => 0,
                'delivered_quantity' => 6.5,
                'unit_buy_price' => 0,
                'remainder_action' => 'stock',
            ]],
        ])->assertRedirect();
        $this->assertEqualsWithDelta(28.5, (float) $ikan->refresh()->current_stock, 0.001);
        $this->assertSame($receiptCountBefore, DB::table('material_receipts')->count());

        // 5. Surplus dari porsi selected stock saat unchecked: tidak memotong stok tak terkait (28.5 tetap aman!)
        $ikan2 = Ingredient::factory()->create(['name' => 'Ikan Kakap', 'unit' => 'kg', 'current_stock' => 35, 'is_active' => true]);
        [$oStockWaste, [$lStockWaste]] = $makeOrder('UNIF-3', [[$ikan2, 6.5, 70000]]);
        $this->actingAs($superAdmin)->post(route('shopping-list.complete-packing', $oStockWaste), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-3',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lStockWaste->id,
                'use_stock' => true,
                'selected_stock_quantity' => 6.5,
                'bought_quantity' => 2,
                'delivered_quantity' => 5,
                'unit_buy_price' => 50000,
                'remainder_action' => 'waste',
            ]],
        ])->assertRedirect();
        // Beli 2 -> seluruh 2 masuk rusak; stok dipakai 6.5, dikirim 5 -> 1.5 dicatat supply_order_waste; stok akhir 28.5
        $this->assertEqualsWithDelta(28.5, (float) $ikan2->refresh()->current_stock, 0.001);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $ikan2->id,
            'condition' => 'rusak',
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $ikan2->id,
            'reference_type' => 'supply_order_waste',
            'reference_id' => $oStockWaste->id,
            'transaction_type' => 'out',
            'quantity' => 1.5,
        ]);

        // 6. Uncheck (use_stock=false) tidak boleh diam-diam mengambil stok gudang, dan draft tidak mengubah stok fisik
        $kentang = Ingredient::factory()->create(['name' => 'Kentang', 'unit' => 'kg', 'current_stock' => 10, 'is_active' => true]);
        [$oGuard, [$lGuard]] = $makeOrder('UNIF-4', [[$kentang, 10, 20000]]);
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oGuard), [
            'mode' => 'draft',
            'version' => 1,
            'purchase_date' => $today,
            'realization_date' => $today,
            'items' => [[
                'id' => $lGuard->id,
                'use_stock' => false,
                'selected_stock_quantity' => 0,
                'bought_quantity' => 10,
                'delivered_quantity' => null,
                'unit_buy_price' => 15000,
                'remainder_action' => 'stock',
            ]],
        ])->assertSessionHas('success');
        $this->assertEqualsWithDelta(10.0, (float) $kentang->refresh()->current_stock, 0.001);
        $this->actingAs($gudang)->get('/shopping-list')->assertInertia(fn (Assert $page) => $page
            ->where('rows', function ($rows) use ($oGuard): bool {
                $target = collect($rows)->firstWhere('id', $oGuard->id);

                return $target !== null
                    && $target['packing_draft']['items'][0]['use_stock'] === false
                    && (float) $target['packing_draft']['items'][0]['selected_stock_quantity'] === 0.0;
            })
        );
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oGuard), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-4-fail',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lGuard->id,
                'use_stock' => false,
                'selected_stock_quantity' => 0,
                'bought_quantity' => 0,
                'delivered_quantity' => 5,
                'unit_buy_price' => 0,
                'remainder_action' => 'stock',
            ]],
        ])->assertSessionHas('error');
        $this->assertEqualsWithDelta(10.0, (float) $kentang->refresh()->current_stock, 0.001);

        // 7. SKU sama pada dua baris satu PO tidak boleh memakai ganda
        [$oDupSku, [$lDupA, $lDupB]] = $makeOrder('UNIF-5', [[$kentang, 7, 20000], [$kentang, 6, 20000]]);
        $this->actingAs($superAdmin)->post(route('shopping-list.complete-packing', $oDupSku), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-5-fail',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [
                ['id' => $lDupA->id, 'use_stock' => true, 'selected_stock_quantity' => 7, 'bought_quantity' => 0, 'delivered_quantity' => 7, 'unit_buy_price' => 0, 'remainder_action' => 'stock'],
                ['id' => $lDupB->id, 'use_stock' => true, 'selected_stock_quantity' => 6, 'bought_quantity' => 0, 'delivered_quantity' => 6, 'unit_buy_price' => 0, 'remainder_action' => 'stock'],
            ],
        ])->assertSessionHas('error');
        $this->assertEqualsWithDelta(10.0, (float) $kentang->refresh()->current_stock, 0.001);

        // 8. Kompetisi antar-PO & pelepasan cadangan/alokasi lama saat uncheck
        $receiptService = app(MaterialReceiptService::class);
        $rec = $receiptService->createDraft([
            'purchase_date' => $today,
            'receipt_date' => $today,
            'items' => [['ingredient_id' => $kentang->id, 'unit' => 'kg', 'bought' => 6, 'good_quantity' => 6, 'damaged_quantity' => 0, 'unit_price' => 14000]],
        ], $superAdmin);
        $rec = $receiptService->confirmReceipt($rec, $gudang); // stok jadi 16
        $detailId = $rec->details()->where('condition', 'baik')->sole()->id;
        [$oRel1, [$lRel1]] = $makeOrder('UNIF-6A', [[$kentang, 6, 20000]]);
        [$oRel2, [$lRel2]] = $makeOrder('UNIF-6B', [[$kentang, 12, 20000]]);
        DB::table('receipt_allocations')->insert([
            'material_receipt_detail_id' => $detailId,
            'supply_order_item_id' => $lRel1->id,
            'quantity' => 6,
            'created_by' => $superAdmin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $lRel1->forceFill(['reserved_quantity' => 6])->save();

        // PO kedua hanya boleh memakai sku_pool = 16 - 6 = 10
        $this->actingAs($gudang)->get('/shopping-list')->assertInertia(fn (Assert $page) => $page
            ->where('rows', function ($rows) use ($oRel2): bool {
                $target = collect($rows)->firstWhere('id', $oRel2->id);

                return $target !== null && (float) $target['lines'][0]['sku_pool'] === 10.0;
            })
        );
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oRel2), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-6b-fail',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lRel2->id,
                'use_stock' => true,
                'selected_stock_quantity' => 12,
                'bought_quantity' => 0,
                'delivered_quantity' => 12,
                'unit_buy_price' => 0,
                'remainder_action' => 'stock',
            ]],
        ])->assertSessionHas('error');

        // Uncheck pada PO pertama melepas alokasi 6 kg sehingga stok fisik tetap 16 kg
        $this->actingAs($gudang)->post(route('shopping-list.complete-packing', $oRel1), [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'unif-6a-release',
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $lRel1->id,
                'use_stock' => false,
                'selected_stock_quantity' => 0,
                'bought_quantity' => 6,
                'delivered_quantity' => 6,
                'unit_buy_price' => 15000,
                'remainder_action' => 'stock',
            ]],
        ])->assertRedirect();
        $this->assertEqualsWithDelta(16.0, (float) $kentang->refresh()->current_stock, 0.001);
        $this->assertSame(0.0, (float) DB::table('receipt_allocations')->where('material_receipt_detail_id', $detailId)->where('supply_order_item_id', $lRel1->id)->sum('quantity'));

        // Pastikan response Gudang bebas harga jual/kontrak/margin/HPP
        $gudangPage = $this->actingAs($gudang)->get('/shopping-list')->assertOk();
        $this->assertNoForbiddenKeys($gudangPage->viewData('page')['props'], [
            'standard_price', 'selling_price', 'unit_sell_price', 'margin_amount', 'cost_price', 'unit_cost_price',
        ]);
    }
}
