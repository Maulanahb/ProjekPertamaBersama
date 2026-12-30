<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class PricePeriodImportPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_passes_selected_customer_id_only_for_valid_active_customer(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $active = Customer::factory()->create(['is_active' => true]);
        $inactive = Customer::factory()->create(['is_active' => false]);
        $deleted = Customer::factory()->create(['is_active' => true]);
        $deleted->delete();

        $this->actingAs($admin)
            ->get(route('admin.price-periods.index', ['customer_id' => $active->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PricePeriods/Index')
                ->where('selectedCustomerId', $active->id)
            );

        $this->actingAs($admin)
            ->get(route('admin.price-periods.index', ['customer_id' => $inactive->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedCustomerId', null));

        $this->actingAs($admin)
            ->get(route('admin.price-periods.index', ['customer_id' => $deleted->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedCustomerId', null));

        $this->actingAs($admin)
            ->get(route('admin.price-periods.index', ['customer_id' => 'invalid']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedCustomerId', null));

        $this->actingAs($admin)
            ->get(route('admin.price-periods.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedCustomerId', null));
    }

    public function test_import_preview_is_admin_only(): void
    {
        $customer = Customer::factory()->create(['is_active' => true]);
        $payload = [
            'file' => UploadedFile::fake()->createWithContent('harga.csv', "Nama barang,Satuan,Harga\nAyam Dada,kg,42000\n"),
            'customer_id' => $customer->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ];

        $this->postJson(route('admin.price-periods.import-preview'), $payload)->assertUnauthorized();

        $this->actingAs(User::factory()->gudang()->create())
            ->postJson(route('admin.price-periods.import-preview'), $payload)
            ->assertForbidden();

        $this->actingAs(User::factory()->customer($customer->id)->create())
            ->postJson(route('admin.price-periods.import-preview'), $payload)
            ->assertForbidden();
    }

    public function test_import_preview_validates_customer_and_dates_and_rejects_legacy_xls(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $inactive = Customer::factory()->create(['is_active' => false]);
        $active = Customer::factory()->create(['is_active' => true]);
        $deleted = Customer::factory()->create(['is_active' => true]);
        $deleted->delete();

        $csv = UploadedFile::fake()->createWithContent('harga.csv', "Nama barang,Satuan,Harga\nAyam Dada,kg,42000\n");

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => $csv,
            'customer_id' => $inactive->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['customer_id']);

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('harga.csv', "Nama barang,Satuan,Harga\nAyam Dada,kg,42000\n"),
            'customer_id' => $deleted->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['customer_id']);

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('harga.csv', "Nama barang,Satuan,Harga\nAyam Dada,kg,42000\n"),
            'customer_id' => $active->id,
            'starts_on' => '2027-02-01',
            'ends_on' => '2027-01-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['ends_on']);

        $legacyXls = UploadedFile::fake()->createWithContent(
            'Update-Harga.xls',
            "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 128),
        );

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => $legacyXls,
            'customer_id' => $active->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file'])
            ->assertJsonFragment([
                'file' => ['Format .xls (Excel lama) belum didukung. Simpan ulang berkas sebagai .xlsx atau .csv di Microsoft Excel / LibreOffice, lalu unggah kembali.'],
            ]);
    }

    public function test_csv_preview_handles_preamble_indonesian_prices_duplicates_aliases_and_does_not_write(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['is_active' => true]);
        $rsB = Customer::factory()->create(['is_active' => true]);

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'is_active' => true]);
        $seladaIkat = Ingredient::factory()->create(['name' => 'Selada Keriting', 'unit' => 'ikat', 'is_active' => true]);
        $seladaKg = Ingredient::factory()->create(['name' => 'Selada Keriting', 'unit' => 'kg', 'is_active' => true]);
        $bawang = Ingredient::factory()->create(['name' => 'Bawang Merah', 'unit' => 'kg', 'is_active' => true]);
        Ingredient::factory()->create(['name' => 'Bawang Putih', 'unit' => 'kg', 'is_active' => true]);
        Ingredient::factory()->create(['name' => 'bawang  putih', 'unit' => 'KG', 'is_active' => true]);

        CustomerItemAlias::create([
            'customer_id' => $rsA->id,
            'alias_name' => 'Dada Fillet RS A',
            'normalized_alias' => CustomerItemAlias::normalize('Dada Fillet RS A'),
            'unit_hint' => 'kg',
            'ingredient_id' => $ayam->id,
            'created_by' => $admin->id,
        ]);

        CustomerItemAlias::create([
            'customer_id' => $rsB->id,
            'alias_name' => 'Brambang Khusus RS B',
            'normalized_alias' => CustomerItemAlias::normalize('Brambang Khusus RS B'),
            'unit_hint' => 'kg',
            'ingredient_id' => $bawang->id,
            'created_by' => $admin->id,
        ]);

        $csvContent = "\xEF\xBB\xBF"
            ."PT MAS SUPPLY\n"
            ."Jl. Contoh;Kota\n"
            ."Update Harga;Januari 2027\n"
            ."\n"
            ."NO;Nama barang;Satuan;Desember 2026\n"
            ."1;Ayam Dada;KG;Rp 42.500,-\n"
            ."2;Dada Fillet RS A;kg;\"43.000,50\"\n"
            ."3;Brambang Khusus RS B;kg;28.000\n"
            ."4;Selada Keriting;ikat;5.000\n"
            ."5;Selada Keriting;kg;18.500\n"
            ."6;Selada Keriting;pcs;6.000\n"
            ."7;Bawang Putih;kg;32.000\n"
            ."8;Barang Baru;kg;0\n"
            ."9;Barang Rusak;kg;abc\n"
            ."10;Ayam Tanpa Satuan;;12.000\n"
            .";SAYURAN;;\n"
            .";Total;;\n";

        $beforePeriods = DB::table('price_periods')->count();
        $beforeIngredients = Ingredient::count();
        $beforeAliases = CustomerItemAlias::count();

        $res = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('update-harga.csv', $csvContent),
            'customer_id' => $rsA->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ]);

        $res->assertOk()
            ->assertJsonPath('sheets', ['CSV'])
            ->assertJsonPath('sheet', 0);

        $rows = $res->json('rows');
        $this->assertCount(10, $rows);

        // Row 6: Ayam Dada (duplicate with alias row 7)
        $this->assertSame(6, $rows[0]['row']);
        $this->assertSame('Ayam Dada', $rows[0]['name']);
        $this->assertSame('kg', $rows[0]['unit']);
        $this->assertSame(42500, $rows[0]['price']);
        $this->assertSame($ayam->id, $rows[0]['ingredient_id']);
        $this->assertContains('Duplikat dengan baris 7.', $rows[0]['issues']);

        // Row 7: RS A alias resolves to same ingredient -> duplicate with row 6
        $this->assertSame(7, $rows[1]['row']);
        $this->assertSame(43000.5, $rows[1]['price']);
        $this->assertSame($ayam->id, $rows[1]['ingredient_id']);
        $this->assertContains('Duplikat dengan baris 6.', $rows[1]['issues']);

        // Row 8: RS B alias must NOT match when importing for RS A
        $this->assertNull($rows[2]['ingredient_id']);
        $this->assertContains('Barang tidak ditemukan di katalog.', $rows[2]['issues']);

        // Row 9 & 10: unit disambiguation
        $this->assertSame($seladaIkat->id, $rows[3]['ingredient_id']);
        $this->assertSame([], $rows[3]['issues']);
        $this->assertSame($seladaKg->id, $rows[4]['ingredient_id']);
        $this->assertSame([], $rows[4]['issues']);

        // Row 11: unit mismatch
        $this->assertNull($rows[5]['ingredient_id']);
        $this->assertNotEmpty($rows[5]['issues']);

        // Row 12: ambiguous catalog duplicate name + unit
        $this->assertNull($rows[6]['ingredient_id']);
        $this->assertContains('Nama dan satuan ambigu (lebih dari satu bahan aktif cocok).', $rows[6]['issues']);

        // Row 13: zero price + unknown item
        $this->assertNull($rows[7]['price']);
        $this->assertContains('Harga harus lebih dari 0.', $rows[7]['issues']);

        // Row 14: non-numeric price
        $this->assertNull($rows[8]['price']);
        $this->assertContains('Format harga tidak valid.', $rows[8]['issues']);

        // Row 15: missing unit
        $this->assertSame('', $rows[9]['unit']);
        $this->assertNull($rows[9]['ingredient_id']);
        $this->assertContains('Satuan kosong.', $rows[9]['issues']);

        // Strictly read-only
        $this->assertSame($beforePeriods, DB::table('price_periods')->count());
        $this->assertSame($beforeIngredients, Ingredient::count());
        $this->assertSame($beforeAliases, CustomerItemAlias::count());

        // Out-of-bounds sheet on CSV
        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('update-harga.csv', $csvContent),
            'customer_id' => $rsA->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'sheet' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['sheet']);
    }

    public function test_xlsx_multi_sheet_and_excel_date_header_and_save_publish_reuse(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'is_active' => true]);
        $wortel = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'is_active' => true]);

        $tmpPath = tempnam(sys_get_temp_dir(), 'ptmas_test_xlsx_').'.xlsx';
        $this->buildTestWorkbook($tmpPath);

        try {
            $upload = new UploadedFile(
                $tmpPath,
                'Update-Harga-PT-MAS.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            // Sheet 0: r6 header (NO | BAHAN MAKANAN | SATUAN | HARGA)
            $res0 = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => $upload,
                'customer_id' => $rs->id,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-01-31',
            ]);

            $res0->assertOk()
                ->assertJsonPath('sheets', ['Januari 2027', 'Februari 2027'])
                ->assertJsonPath('sheet', 0);

            $rows0 = $res0->json('rows');
            $this->assertCount(1, $rows0);
            $this->assertSame(7, $rows0[0]['row']);
            $this->assertSame($ayam->id, $rows0[0]['ingredient_id']);
            $this->assertSame(42500, $rows0[0]['price']);
            $this->assertSame([], $rows0[0]['issues']);

            // Sheet 1: r14 header with Excel serial date cell in D14 & stray scratch table in R..S
            $upload2 = new UploadedFile(
                $tmpPath,
                'Update-Harga-PT-MAS.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $res1 = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => $upload2,
                'customer_id' => $rs->id,
                'starts_on' => '2027-02-01',
                'ends_on' => '2027-02-28',
                'sheet' => 1,
            ]);

            $res1->assertOk()
                ->assertJsonPath('sheet', 1);

            $rows1 = $res1->json('rows');
            $this->assertCount(2, $rows1);
            $this->assertSame(15, $rows1[0]['row']);
            $this->assertSame($wortel->id, $rows1[0]['ingredient_id']);
            $this->assertSame(16500, $rows1[0]['price']);
            $this->assertSame(['Duplikat dengan baris 16.'], $rows1[0]['issues']);

            // Row 16: Excel numeric cell with >2 decimals rounds cleanly with review warning
            $this->assertSame(16, $rows1[1]['row']);
            $this->assertSame(16500.33, $rows1[1]['price']);
            $this->assertSame(['Harga dibulatkan ke 2 angka desimal; harap periksa.', 'Duplikat dengan baris 15.'], $rows1[1]['issues']);

            // Out-of-bounds sheet index
            $upload3 = new UploadedFile(
                $tmpPath,
                'Update-Harga-PT-MAS.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => $upload3,
                'customer_id' => $rs->id,
                'starts_on' => '2027-02-01',
                'ends_on' => '2027-02-28',
                'sheet' => 5,
            ])->assertUnprocessable()->assertJsonValidationErrors(['sheet']);

            // Re-use existing save + publish flow with previewed prices
            $this->actingAs($admin)->post(route('admin.price-periods.save'), [
                'customer_id' => $rs->id,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-01-31',
                'prices' => [$rows0[0]['ingredient_id'] => $rows0[0]['price']],
            ])->assertSessionHasNoErrors();

            $periodId = (int) DB::table('price_periods')->value('id');
            $this->actingAs($admin)
                ->post(route('admin.price-periods.publish', ['id' => $periodId]))
                ->assertSessionHasNoErrors();

            $this->assertNotNull(DB::table('price_periods')->where('id', $periodId)->value('published_at'));
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_xlsx_pattern_one_row14_date_header_ignores_side_columns_blank_unit_and_rounds_price(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $bahanA = Ingredient::factory()->create(['name' => 'Bahan Uji Satu', 'unit' => 'kg', 'is_active' => true]);
        Ingredient::factory()->create(['name' => 'Bahan Uji Dua', 'unit' => 'kg', 'is_active' => true]);
        $bahanC = Ingredient::factory()->create(['name' => 'Bahan Uji Tiga', 'unit' => 'kg', 'is_active' => true]);

        $tmpPath = tempnam(sys_get_temp_dir(), 'ptmas_pola1_').'.xlsx';
        $this->buildPola1Workbook($tmpPath);

        try {
            $upload = new UploadedFile(
                $tmpPath,
                'Update harga PT MAS per Desember 2026.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $res = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => $upload,
                'customer_id' => $rs->id,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-01-31',
            ]);

            $res->assertOk()
                ->assertJsonPath('sheets', ['Desember 2026'])
                ->assertJsonPath('sheet', 0);

            $rows = $res->json('rows');
            $this->assertCount(3, $rows);

            // Baris 15: harga >2 desimal dibulatkan dengan peringatan; kolom R-V diabaikan.
            $this->assertSame(15, $rows[0]['row']);
            $this->assertSame('Bahan Uji Satu', $rows[0]['name']);
            $this->assertSame('kg', $rows[0]['unit']);
            $this->assertSame(39564.73, $rows[0]['price']);
            $this->assertSame($bahanA->id, $rows[0]['ingredient_id']);
            $this->assertSame(['Harga dibulatkan ke 2 angka desimal; harap periksa.'], $rows[0]['issues']);

            // Baris 16: satuan kosong di Excel ditandai.
            $this->assertSame(16, $rows[1]['row']);
            $this->assertSame('Bahan Uji Dua', $rows[1]['name']);
            $this->assertSame('', $rows[1]['unit']);
            $this->assertNull($rows[1]['ingredient_id']);
            $this->assertContains('Satuan kosong.', $rows[1]['issues']);

            // Baris 17: angka sisa di kolom R-V tidak menimpa harga utama.
            $this->assertSame(17, $rows[2]['row']);
            $this->assertSame('Bahan Uji Tiga', $rows[2]['name']);
            $this->assertSame('kg', $rows[2]['unit']);
            $this->assertSame(12000, $rows[2]['price']);
            $this->assertSame($bahanC->id, $rows[2]['ingredient_id']);
            $this->assertSame([], $rows[2]['issues']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_xlsx_pattern_two_multi_sheet_descriptive_units_and_same_name_different_packaging(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $bahanEmpat = Ingredient::factory()->create(['name' => 'Bahan Uji Empat', 'unit' => '25 kg', 'is_active' => true]);
        $bahanLima = Ingredient::factory()->create(['name' => 'Bahan Uji Lima', 'unit' => 'botol merek 385 ml', 'is_active' => true]);
        $bahanEnam = Ingredient::factory()->create(['name' => 'Bahan Uji Enam', 'unit' => 'pack/500 gram', 'is_active' => true]);

        $tmpPath = tempnam(sys_get_temp_dir(), 'ptmas_pola2_').'.xlsx';
        $this->buildPola2Workbook($tmpPath);

        try {
            $upload = new UploadedFile(
                $tmpPath,
                'Daftar-Harga-Mitra-Multi-Sheet.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $res = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => $upload,
                'customer_id' => $rs->id,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-01-31',
            ]);

            $res->assertOk()
                ->assertJsonPath('sheets', ['Desember 2026', 'Nov 2026'])
                ->assertJsonPath('sheet', 0);

            $rows = $res->json('rows');
            $this->assertCount(5, $rows);

            // Satuan deskriptif mempertahankan spasi yang terbaca.
            $this->assertSame(7, $rows[0]['row']);
            $this->assertSame('25 kg', $rows[0]['unit']);
            $this->assertSame($bahanEmpat->id, $rows[0]['ingredient_id']);

            $this->assertSame(8, $rows[1]['row']);
            $this->assertSame('botol merek 385 ml', $rows[1]['unit']);
            $this->assertSame($bahanLima->id, $rows[1]['ingredient_id']);

            $this->assertSame(9, $rows[2]['row']);
            $this->assertSame('pack/500 gram', $rows[2]['unit']);
            $this->assertSame($bahanEnam->id, $rows[2]['ingredient_id']);

            // Nama sama beda kemasan tidak ditandai duplikat satu sama lain.
            $this->assertSame('Kecap manis', $rows[3]['name']);
            $this->assertSame('botol merek 385 ml', $rows[3]['unit']);
            $this->assertSame('Kecap manis', $rows[4]['name']);
            $this->assertSame('refill merek 520 ml', $rows[4]['unit']);
            foreach ([$rows[3]['issues'], $rows[4]['issues']] as $issues) {
                foreach ($issues as $issue) {
                    $this->assertStringStartsNotWith('Duplikat dengan baris', $issue);
                }
            }

            // Pergantian sheet=1 membaca sheet kedua.
            $upload2 = new UploadedFile(
                $tmpPath,
                'Daftar-Harga-Mitra-Multi-Sheet.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $resSheet2 = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => $upload2,
                'customer_id' => $rs->id,
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-31',
                'sheet' => 1,
            ]);

            $resSheet2->assertOk()
                ->assertJsonPath('sheets', ['Desember 2026', 'Nov 2026'])
                ->assertJsonPath('sheet', 1);

            $rowsSheet2 = $resSheet2->json('rows');
            $this->assertCount(1, $rowsSheet2);
            $this->assertSame(7, $rowsSheet2[0]['row']);
            $this->assertSame('Bahan Uji Tujuh', $rowsSheet2[0]['name']);
            $this->assertSame('refill merek 520 ml', $rowsSheet2[0]['unit']);
            $this->assertSame(21000, $rowsSheet2[0]['price']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_legacy_xls_file_is_rejected_with_xlsx_or_csv_conversion_message(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);

        $legacyXls = UploadedFile::fake()->createWithContent(
            'Daftar-Harga-RS-Legacy.xls',
            "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 256),
        );

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => $legacyXls,
            'customer_id' => $rs->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file'])
            ->assertJsonFragment([
                'file' => ['Format .xls (Excel lama) belum didukung. Simpan ulang berkas sebagai .xlsx atau .csv di Microsoft Excel / LibreOffice, lalu unggah kembali.'],
            ]);
    }

    public function test_xlsx_rejects_xxe_doctype_and_path_traversal_targets(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);

        $xxePath = tempnam(sys_get_temp_dir(), 'ptmas_xxe_').'.xlsx';
        $traversalPath = tempnam(sys_get_temp_dir(), 'ptmas_trav_').'.xlsx';

        try {
            $zip = new ZipArchive;
            $zip->open($xxePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe "boom">]><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="S1" sheetId="1" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>');
            $zip->close();

            $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => new UploadedFile($xxePath, 'xxe.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'customer_id' => $rs->id,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-01-31',
            ])->assertUnprocessable()->assertJsonValidationErrors(['file']);

            $zip2 = new ZipArchive;
            $zip2->open($traversalPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip2->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Bad" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip2->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="../../etc/passwd"/></Relationships>');
            $zip2->close();

            $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
                'file' => new UploadedFile($traversalPath, 'trav.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'customer_id' => $rs->id,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-01-31',
            ])->assertUnprocessable()->assertJsonValidationErrors(['file']);
        } finally {
            @unlink($xxePath);
            @unlink($traversalPath);
        }
    }

    public function test_csv_rejects_binary_content_and_unclosed_quotes(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('bad.csv', "Nama,Satuan,Harga\x00\x01\x02"),
            'customer_id' => $rs->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('unclosed.csv', "Nama,Satuan,Harga\n\"Ayam Dada,kg,42000\n"),
            'customer_id' => $rs->id,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['file']);
    }

    public function test_two_hospitals_import_different_prices_for_same_item_and_draft_does_not_leak_until_published(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Uji A', 'nota_code' => 'RSUA', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Uji B', 'nota_code' => 'RSUB', 'is_active' => true]);
        $tomat = Ingredient::factory()->create(['name' => 'Tomat Merah', 'unit' => 'kg', 'selling_price' => 10000, 'is_active' => true]);

        $previewA = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('rs-a.csv', "Nama barang;Satuan;Harga\nTomat Merah;kg;15.000\n"),
            'customer_id' => $rsA->id,
            'starts_on' => '2027-03-01',
            'ends_on' => '2027-03-31',
        ])->assertOk();

        $previewB = $this->actingAs($admin)->postJson(route('admin.price-periods.import-preview'), [
            'file' => UploadedFile::fake()->createWithContent('rs-b.csv', "Nama barang;Satuan;Harga\nTomat Merah;kg;19.500\n"),
            'customer_id' => $rsB->id,
            'starts_on' => '2027-03-01',
            'ends_on' => '2027-03-31',
        ])->assertOk();

        $this->assertSame($tomat->id, $previewA->json('rows.0.ingredient_id'));
        $this->assertSame(15000, $previewA->json('rows.0.price'));
        $this->assertSame($tomat->id, $previewB->json('rows.0.ingredient_id'));
        $this->assertSame(19500, $previewB->json('rows.0.price'));

        // Save both as drafts first
        $this->actingAs($admin)->post(route('admin.price-periods.save'), [
            'customer_id' => $rsA->id,
            'starts_on' => '2027-03-01',
            'ends_on' => '2027-03-31',
            'prices' => [$tomat->id => $previewA->json('rows.0.price')],
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.price-periods.save'), [
            'customer_id' => $rsB->id,
            'starts_on' => '2027-03-01',
            'ends_on' => '2027-03-31',
            'prices' => [$tomat->id => $previewB->json('rows.0.price')],
        ])->assertSessionHasNoErrors();

        // Drafts must NOT be active in quote lookup yet
        $this->actingAs($admin)
            ->getJson(route('admin.price-periods.lookup', ['date' => '2027-03-10', 'customer_id' => $rsA->id]))
            ->assertUnprocessable();

        // Publish both periods
        $idA = (int) DB::table('price_periods')->where('customer_id', $rsA->id)->value('id');
        $idB = (int) DB::table('price_periods')->where('customer_id', $rsB->id)->value('id');

        $this->actingAs($admin)->post(route('admin.price-periods.publish', ['id' => $idA]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.price-periods.publish', ['id' => $idB]))->assertSessionHasNoErrors();

        // Each hospital gets its own isolated contract price
        $this->assertSame(15000.0, PricePeriodService::quote('2027-03-10', $rsA->id)->price($tomat->id, 'kg'));
        $this->assertSame(19500.0, PricePeriodService::quote('2027-03-10', $rsB->id)->price($tomat->id, 'kg'));
    }

    private function buildTestWorkbook(string $path): void
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
  <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Januari 2027" sheetId="1" r:id="rId1"/>
    <sheet name="Februari 2027" sheetId="2" r:id="rId2"/>
  </sheets>
</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/sheet2.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
  <Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="1">
    <numFmt numFmtId="181" formatCode="[$-809]dd\ mmmm\ yyyy;@"/>
  </numFmts>
  <cellXfs count="2">
    <xf numFmtId="0"/>
    <xf numFmtId="181" applyNumberFormat="1"/>
  </cellXfs>
</styleSheet>');

        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="11" uniqueCount="11">
  <si><t>PT MAS SUPPLY</t></si>
  <si><t>HARGA BAHAN MAKANAN</t></si>
  <si><t>NO</t></si>
  <si><t>BAHAN MAKANAN</t></si>
  <si><t>SATUAN</t></si>
  <si><t>HARGA</t></si>
  <si><r><t>Ayam </t></r><r><t>Dada</t></r><rPh><t>ignored</t></rPh></si>
  <si><t>kg</t></si>
  <si><t>NAMA BARANG</t></si>
  <si><t>Wortel</t></si>
  <si><t>Catatan Samping</t></si>
</sst>');

        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>
    <row r="2"><c r="A2" t="s"><v>0</v></c></row>
    <row r="5"><c r="A5" t="s"><v>1</v></c></row>
    <row r="6">
      <c r="A6" t="s"><v>2</v></c>
      <c r="B6" t="s"><v>3</v></c>
      <c r="C6" t="s"><v>4</v></c>
      <c r="D6" t="s"><v>5</v></c>
    </row>
    <row r="7">
      <c r="A7"><v>1</v></c>
      <c r="B7" t="s"><v>6</v></c>
      <c r="C7" t="s"><v>7</v></c>
      <c r="D7"><v>42500</v></c>
    </row>
  </sheetData>
</worksheet>');

        $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>
    <row r="7"><c r="B7" t="s"><v>0</v></c></row>
    <row r="14">
      <c r="A14" t="s"><v>2</v></c>
      <c r="B14" t="s"><v>8</v></c>
      <c r="C14" t="s"><v>4</v></c>
      <c r="D14" s="1"><v>46419</v></c>
    </row>
    <row r="15">
      <c r="A15"><v>1</v></c>
      <c r="B15" t="s"><v>9</v></c>
      <c r="C15" t="s"><v>7</v></c>
      <c r="D15"><v>16500</v></c>
      <c r="R15" t="s"><v>10</v></c>
      <c r="S15"><v>99999</v></c>
    </row>
    <row r="16">
      <c r="A16"><v>2</v></c>
      <c r="B16" t="s"><v>9</v></c>
      <c r="C16" t="s"><v>7</v></c>
      <c r="D16"><v>16500.3333333</v></c>
    </row>
  </sheetData>
</worksheet>');

        $zip->close();
    }

    private function buildPola1Workbook(string $path): void
    {
        $rows = implode('', [
            $this->xlsxInlineRow(1, ['A' => 'PT MAS SUPPLY']),
            $this->xlsxInlineRow(14, ['A' => 'NO', 'B' => 'Nama barang', 'C' => 'Satuan', 'D' => '01 December 2026']),
            $this->xlsxInlineRow(15, ['A' => 1, 'B' => 'Bahan Uji Satu', 'C' => 'kg', 'D' => 39564.731, 'R' => 111, 'S' => 222, 'T' => 333, 'U' => 444, 'V' => 555]),
            $this->xlsxInlineRow(16, ['A' => 2, 'B' => 'Bahan Uji Dua', 'D' => 14000, 'R' => 9, 'V' => 8]),
            $this->xlsxInlineRow(17, ['A' => 3, 'B' => 'Bahan Uji Tiga', 'C' => 'kg', 'D' => 12000, 'R' => 5, 'S' => 6, 'T' => 7, 'U' => 8, 'V' => 9]),
        ]);

        $this->buildWorkbookFromSheetXml($path, [['name' => 'Desember 2026', 'sheetXml' => $rows]]);
    }

    private function buildPola2Workbook(string $path): void
    {
        $sheet1 = implode('', [
            $this->xlsxInlineRow(6, ['A' => 'No', 'B' => 'Bahan Makanan', 'C' => 'Satuan', 'D' => 'Harga']),
            $this->xlsxInlineRow(7, ['A' => 1, 'B' => 'Bahan Uji Empat', 'C' => '25 kg', 'D' => 150000]),
            $this->xlsxInlineRow(8, ['A' => 2, 'B' => 'Bahan Uji Lima', 'C' => 'botol merek 385 ml', 'D' => 22000]),
            $this->xlsxInlineRow(9, ['A' => 3, 'B' => 'Bahan Uji Enam', 'C' => 'pack/500 gram', 'D' => 18000]),
            $this->xlsxInlineRow(10, ['A' => 4, 'B' => 'Kecap manis', 'C' => 'botol merek 385 ml', 'D' => 15000]),
            $this->xlsxInlineRow(11, ['A' => 5, 'B' => 'Kecap manis', 'C' => 'refill merek 520 ml', 'D' => 17000]),
        ]);
        $sheet2 = implode('', [
            $this->xlsxInlineRow(6, ['A' => 'No', 'B' => 'Bahan Makanan', 'C' => 'Satuan', 'D' => 'Harga']),
            $this->xlsxInlineRow(7, ['A' => 1, 'B' => 'Bahan Uji Tujuh', 'C' => 'refill merek 520 ml', 'D' => 21000]),
        ]);

        $this->buildWorkbookFromSheetXml($path, [
            ['name' => 'Desember 2026', 'sheetXml' => $sheet1],
            ['name' => 'Nov 2026', 'sheetXml' => $sheet2],
        ]);
    }

    /**
     * @param  array<string, string|int|float>  $cells
     */
    private function xlsxInlineRow(int $row, array $cells): string
    {
        $xml = '';
        foreach ($cells as $col => $value) {
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="'.$col.$row.'"><v>'.$value.'</v></c>';
            } else {
                $xml .= '<c r="'.$col.$row.'" t="inlineStr"><is><t>'.htmlspecialchars($value, ENT_XML1).'</t></is></c>';
            }
        }

        return '<row r="'.$row.'">'.$xml.'</row>';
    }

    /**
     * @param  list<array{name: string, sheetXml: string}>  $sheets
     */
    private function buildWorkbookFromSheetXml(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $sheetEntries = '';
        $sheetRels = '';
        foreach ($sheets as $idx => $sheet) {
            $num = $idx + 1;
            $sheetEntries .= '<sheet name="'.htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES).'" sheetId="'.$num.'" r:id="rId'.$num.'"/>';
            $sheetRels .= '<Relationship Id="rId'.$num.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$num.'.xml"/>';
            $zip->addFromString(
                'xl/worksheets/sheet'.$num.'.xml',
                '<?xml version="1.0" encoding="UTF-8"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheet['sheetXml'].'</sheetData></worksheet>',
            );
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheetEntries.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$sheetRels.'</Relationships>');
        $zip->close();
    }
}
