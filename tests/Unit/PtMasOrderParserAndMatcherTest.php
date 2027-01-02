<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Models\CustomerItemAlias;
use App\Models\CustomerItemPrice;
use App\Models\Ingredient;
use App\Services\PtMas\GeminiOrderParser;
use App\Services\PtMas\LocalTextOrderParser;
use App\Services\PtMas\OrderIntakeParserService;
use App\Services\PtMas\OrderItemMatcherService;
use App\Services\PtMas\SpreadsheetOrderParser;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class PtMasOrderParserAndMatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_typo_quantity_is_kept_for_review_without_guessing(): void
    {
        Http::preventStrayRequests();
        config(['services.gemini.api_key' => 'fake']);
        $text = "23/12/2026\n- dada ayam 50okg\n- beras 6 kg";
        foreach ([(new LocalTextOrderParser)->parse($text), app(OrderIntakeParserService::class)->parse('text', null, $text)] as $parsed) {
            $this->assertCount(2, $parsed['items']);
            $this->assertSame('dada ayam', $parsed['items'][0]['raw_name']);
            $this->assertEquals(0, $parsed['items'][0]['quantity']);
            $this->assertStringContainsString('50okg', implode(' ', $parsed['warnings']));
            $this->assertEquals(6, $parsed['items'][1]['quantity']);
        }
    }

    public function test_prefixed_xlsx_preserves_shared_and_inline_strings_and_decimal_quantity(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'po_');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $zip->addFromString('xl/sharedStrings.xml', '<x:sst xmlns:x="'.$ns.'"><x:si><x:t>Ayam</x:t></x:si></x:sst>');
            $zip->addFromString('xl/worksheets/sheet1.xml', <<<XML
                <x:worksheet xmlns:x="{$ns}"><x:sheetData>
                <x:row><x:c r="A1" t="inlineStr"><x:is><x:t>ITEM</x:t></x:is></x:c><x:c r="B1" t="inlineStr"><x:is><x:t>QTY</x:t></x:is></x:c><x:c r="C1" t="inlineStr"><x:is><x:t>SATUAN</x:t></x:is></x:c></x:row>
                <x:row><x:c r="A2" t="s"><x:v>0</x:v></x:c><x:c r="B2"><x:v>15.5</x:v></x:c><x:c r="C2" t="inlineStr"><x:is><x:t>kg</x:t></x:is></x:c></x:row>
                <x:row><x:c r="A3" t="inlineStr"><x:is><x:t>Sawi</x:t></x:is></x:c><x:c r="B3"><x:v>4</x:v></x:c><x:c r="C3" t="inlineStr"><x:is><x:t>kg</x:t></x:is></x:c></x:row>
                </x:sheetData></x:worksheet>
                XML);
            $zip->close();
            $items = (new SpreadsheetOrderParser)->parse($path)['items'];
            $this->assertSame(['Ayam', 'Sawi'], array_column($items, 'raw_name'));
            $this->assertEquals([15.5, 4], array_column($items, 'quantity'));
        } finally {
            unlink($path);
        }
    }

    public function test_unit_normalizer_standardizes_pt_mas_units(): void
    {
        $this->assertSame('kg', UnitNormalizer::normalize('KG'));
        $this->assertSame('pack', UnitNormalizer::normalize('px'));
        $this->assertSame('pack', UnitNormalizer::normalize('pck'));
        $this->assertSame('liter', UnitNormalizer::normalize('ltr'));
        $this->assertSame('kaleng', UnitNormalizer::normalize('klg'));
        $this->assertSame('ikat', UnitNormalizer::normalize('Ikat '));
    }

    public function test_unit_normalizer_preserves_descriptive_unknown_units_with_single_spaces(): void
    {
        $this->assertSame('kg', UnitNormalizer::normalize('k g'));
        $this->assertSame('pack', UnitNormalizer::normalize('  PCK  '));
        $this->assertSame('25 kg', UnitNormalizer::normalize('  25   kg  '));
        $this->assertSame('botol merek 385 ml', UnitNormalizer::normalize("botol merek\u{00A0}385 ml"));
        $this->assertSame('pack/500 gram', UnitNormalizer::normalize('pack/500 gram'));
        $this->assertSame('refill merek 520 ml', UnitNormalizer::normalize('Refill Merek 520 ML'));
        $this->assertSame('pcs', UnitNormalizer::normalize('   '));
        $this->assertFalse(UnitNormalizer::isKnown('25 kg'));
        $this->assertTrue(UnitNormalizer::isKnown('k g'));
        $this->assertSame('ml', UnitNormalizer::normalize('cc'));
        $this->assertFalse(UnitNormalizer::isKnown(''));
    }

    public function test_spreadsheet_parser_reads_csv_and_xlsx_with_decimal_quantities(): void
    {
        $parser = new SpreadsheetOrderParser;

        // 1. Test CSV
        $csvPath = tempnam(sys_get_temp_dir(), 'ptmas_csv_').'.csv';
        file_put_contents($csvPath, "No,Nama Barang,Qty,Satuan,Harga PO,Catatan\n1,Ayam Dada/Paha,15.5,KG,42500,potong sedang\n2,Sawi Hijau,4,kg,16500,\n");

        $csvResult = $parser->parse($csvPath, 'csv');
        @unlink($csvPath);

        $this->assertCount(2, $csvResult['items']);
        $this->assertSame('Ayam Dada/Paha', $csvResult['items'][0]['raw_name']);
        $this->assertEquals(15.5, $csvResult['items'][0]['quantity']);
        $this->assertSame('kg', $csvResult['items'][0]['unit']);
        $this->assertEquals(42500.0, $csvResult['items'][0]['po_unit_price']);

        // 2. Test minimal valid XLSX via ZipArchive (pure PHP, zero external packages)
        $xlsxPath = tempnam(sys_get_temp_dir(), 'ptmas_xlsx_').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>ITEM</t></si><si><t>QTY</t></si><si><t>SATUAN</t></si><si><t>bawang merah</t></si><si><t>kg</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', <<<'XML'
            <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>
              <row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="inlineStr"><is><t>Harga</t></is></c></row>
              <row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2"><v>1.250</v></c><c r="C2" t="s"><v>4</v></c><c r="D2" t="n"><v>2.125</v></c></row>
              <row r="3"><c r="A3" t="s"><v>3</v></c><c r="B3" t="inlineStr"><is><t>1,5</t></is></c><c r="D3" t="inlineStr"><is><t>1.250</t></is></c></row>
            </sheetData></worksheet>
            XML);
        $zip->close();

        $xlsxResult = $parser->parse($xlsxPath, 'excel');
        @unlink($xlsxPath);

        $this->assertCount(2, $xlsxResult['items']);
        $this->assertSame('bawang merah', $xlsxResult['items'][0]['raw_name']);
        $this->assertEquals(1.25, $xlsxResult['items'][0]['quantity']);
        $this->assertEquals(2.13, $xlsxResult['items'][0]['po_unit_price']);
        $this->assertEquals(1.5, $xlsxResult['items'][1]['quantity']);
        $this->assertEquals(1250, $xlsxResult['items'][1]['po_unit_price']);
        $this->assertSame('kg', $xlsxResult['items'][0]['unit']);
    }

    public function test_csv_parser_handles_mixed_delimiter_invalid_qty_and_headerless_metadata_guard(): void
    {
        $parser = new SpreadsheetOrderParser;
        $run = static function (string $contents) use ($parser): array {
            $path = tempnam(sys_get_temp_dir(), 'ptmas_csv_edge_').'.csv';
            file_put_contents($path, $contents);
            try {
                return $parser->parse($path, 'csv');
            } finally {
                @unlink($path);
            }
        };

        $mixed = $run("RS Malang, 20 Des 2026\nNama Barang;Qty;Satuan\nTelur;5;kg\n");
        $this->assertSame([], $mixed['warnings']);
        $this->assertCount(1, $mixed['items']);
        $this->assertSame('Telur', $mixed['items'][0]['raw_name']);
        $this->assertEquals(5.0, $mixed['items'][0]['quantity']);

        $badQty = $run("Nama Barang,Qty,Satuan\nAyam,-2,kg\nTelur,abc,kg\n");
        $this->assertEquals(0.0, $badQty['items'][0]['quantity']);
        $this->assertEquals(0.0, $badQty['items'][1]['quantity']);
        $this->assertSame([
            'Baris 1: jumlah tidak valid; diatur ke 0 untuk ditinjau.',
            'Baris 2: jumlah tidak valid; diatur ke 0 untuk ditinjau.',
        ], $badQty['warnings']);

        $headerless = $run("Beras RS 2026-12-20,2,kg,15000,PO-ABC-1 Kirim 2026-12-22\n");
        $this->assertNull($headerless['external_po_number']);
        $this->assertNull($headerless['order_date']);
        $this->assertNull($headerless['delivery_date']);
        $this->assertNull($headerless['customer_name']);
        $this->assertCount(1, $headerless['items']);

        $malformed = $run("Nama Barang,Qty,Satuan\n\"Ayam Dada,1,kg\n");
        $this->assertSame([], $malformed['items']);
        $this->assertSame(
            ['Format CSV tidak valid: tanda kutip tidak tertutup. Periksa berkas atau tambahkan item secara manual.'],
            $malformed['warnings'],
        );

        $quotedAtEof = $run("Nama Barang,Qty,Satuan\n\"Ayam \"\"Dada\"\"\",1,\"kg\"");
        $this->assertSame([], $quotedAtEof['warnings']);
        $this->assertCount(1, $quotedAtEof['items']);
        $this->assertSame('Ayam "Dada"', $quotedAtEof['items'][0]['raw_name']);

        $inchQuote = $run("Nama Barang,Qty,Satuan\nPipa 2\",1,kg\n");
        $this->assertSame([], $inchQuote['warnings']);
        $this->assertCount(1, $inchQuote['items']);
    }

    public function test_local_text_parser_extracts_whatsapp_style_indonesian_order(): void
    {
        $parser = new LocalTextOrderParser;
        $waText = "PO-KPJ-012\nTanggal PO: 19/12/2026\nRS Kepanjen\nKirim tgl 2026-12-20:\n- ayam dada 15 kg\n- selada keriting 5 ikat\n- bawang merah 3,5 kg\n- sawi hijau 4 kg @16500";

        $result = $parser->parse($waText);

        $this->assertSame('PO-KPJ-012', $result['external_po_number']);
        $this->assertSame('2026-12-19', $result['order_date']);
        $this->assertSame('RS Kepanjen', $result['customer_name']);
        $this->assertSame('2026-12-20', $result['delivery_date']);
        $this->assertCount(4, $result['items']);
        $this->assertEquals(3.5, $result['items'][2]['quantity']);
        $this->assertSame('kg', $result['items'][2]['unit']);
        $this->assertEquals(16500.0, $result['items'][3]['po_unit_price']);
    }

    public function test_local_parser_keeps_nominal_orders_separate_from_physical_quantities_and_unit_prices(): void
    {
        $result = (new LocalTextOrderParser)->parse(implode("\n", [
            '- tahu 10rb (putih)', 'wortel Rp10.000', 'daun bawang 10 ribu', 'tempe 2,5k',
            'item Rp0', 'item -Rp10.000', 'Total Rp32.500', 'wortel 1.035 kg @ Rp 10.000', '1,035 ikat sawi',
        ]));

        $items = $result['items'];
        $this->assertCount(8, $items);
        $this->assertSame('tahu', $items[0]['raw_name']);
        $this->assertStringContainsString('putih', $items[0]['notes']);
        foreach (array_slice($items, 0, 6) as $item) {
            $this->assertSame(0.0, $item['quantity']);
            $this->assertSame('', $item['unit']);
            $this->assertNull($item['po_unit_price']);
        }
        foreach (array_slice($items, 0, 3) as $item) {
            $this->assertStringContainsString('Rp10.000', $item['notes']);
        }
        $this->assertStringContainsString('Rp2.500', $items[3]['notes']);
        $this->assertStringContainsString('harus lebih dari Rp0', implode(' ', $result['warnings']));
        $this->assertSame(1.035, $items[6]['quantity']);
        $this->assertSame('kg', $items[6]['unit']);
        $this->assertSame(10000.0, $items[6]['po_unit_price']);
        $this->assertSame(1.035, $items[7]['quantity']);
        $this->assertSame('ikat', $items[7]['unit']);
    }

    public function test_local_parser_keeps_invalid_quantities_and_unrecognized_units_for_review(): void
    {
        $result = (new LocalTextOrderParser)->parse("Wortel 1\nayam 50okg\nsawi 2 satuan-X\nWortel 0 kg\nsawi -2 ikat\n-3 btg serai\nubi -1");

        $this->assertSame([1.0, 0.0, 2.0, 0.0, 0.0, 0.0, 0.0], array_column($result['items'], 'quantity'));
        $this->assertSame(['', 'kg', 'satuan-x', 'kg', 'ikat', 'batang', ''], array_column($result['items'], 'unit'));
        $this->assertStringContainsString('-2', $result['items'][4]['notes']);
        $warnings = implode(' ', $result['warnings']);
        $this->assertStringContainsString('Satuan belum tercantum', $warnings);
        $this->assertStringContainsString('satuan-X', $warnings);
        $this->assertStringContainsString('harus lebih dari 0', $warnings);
    }

    public function test_gemini_flags_nominals_unknown_units_and_invalid_quantities_without_changing_decimal_weights(): void
    {
        Http::preventStrayRequests();
        config(['services.ai.provider' => 'gemini', 'services.gemini.api_key' => 'fake']);
        $items = [
            ['raw_name' => 'tahu', 'quantity' => 10, 'unit' => 'pcs', 'po_unit_price' => 1500],
            ['raw_name' => 'wortel', 'quantity' => 10000, 'unit' => 'kg'],
            ['raw_name' => 'tahu', 'quantity' => 10, 'unit' => 'pcs'],
            ['raw_name' => 'sawi', 'quantity' => -2, 'unit' => 'ikat'],
            ['raw_name' => 'bayam', 'quantity' => 2, 'unit' => 'satuan-X'],
            ['raw_name' => 'ubi', 'quantity' => '1.035', 'unit' => 'kg', 'po_unit_price' => 10000],
            ['raw_name' => 'beras', 'quantity' => '1,035', 'unit' => 'kg'],
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['items' => $items])]]]]],
        ])]);

        $text = "- tahu 10 pcs @ Rp1.500\n- wortel Rp10.000\n- tahu 10rb\n- sawi -2 ikat\n- bayam 2 satuan-X\n- ubi 1.035 kg @ Rp10.000\n- beras 1,035 kg";
        $result = app(GeminiOrderParser::class)->parse('text', null, $text, null);

        $this->assertNotNull($result);
        $this->assertSame([10.0, 0.0, 0.0, 0.0, 2.0, 1.035, 1.035], array_column($result['items'], 'quantity'));
        $this->assertSame(['pcs', '', '', 'ikat', 'satuan-x', 'kg', 'kg'], array_column($result['items'], 'unit'));
        $this->assertSame(1500.0, $result['items'][0]['po_unit_price']);
        $this->assertStringContainsString('Pesanan nominal Rp10.000', $result['items'][1]['notes']);
        $this->assertStringContainsString('Rp10.000', $result['items'][2]['notes']);
        $this->assertSame(10000.0, $result['items'][5]['po_unit_price']);
        $warnings = implode(' ', $result['warnings']);
        $this->assertStringContainsString('nominal rupiah', $warnings);
        $this->assertStringContainsString('satuan-X', $warnings);
    }

    public function test_matcher_disambiguates_multi_unit_item_uses_alias_and_flags_price_discrepancy(): void
    {
        $customer = Customer::query()->create([
            'name' => 'RS Uji Malang',
            'email' => 'rs-uji@example.test',
            'is_active' => true,
        ]);

        $slaIkat = Ingredient::query()->create([
            'name' => 'sla keriting',
            'category' => 'Sayur & Buah',
            'unit' => 'ikat',
            'minimum_stock' => 5,
            'current_stock' => 20,
            'standard_price' => 11000,
            'selling_price' => 13500,
            'is_active' => true,
        ]);

        Ingredient::query()->create([
            'name' => 'sla keriting',
            'category' => 'Sayur & Buah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 20,
            'standard_price' => 15500,
            'selling_price' => 18500,
            'is_active' => true,
        ]);

        $sawiHijau = Ingredient::query()->create([
            'name' => 'sawi hijau',
            'category' => 'Sayur & Buah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 20,
            'standard_price' => 18500,
            'selling_price' => 23500,
            'is_active' => true,
        ]);

        CustomerItemAlias::query()->create([
            'customer_id' => $customer->id,
            'alias_name' => 'Selada Keriting',
            'normalized_alias' => CustomerItemAlias::normalize('Selada Keriting'),
            'unit_hint' => 'ikat',
            'ingredient_id' => $slaIkat->id,
        ]);

        $matcher = new OrderItemMatcherService;
        $matched = $matcher->matchItems($customer->id, [
            ['raw_name' => 'Selada Keriting', 'quantity' => 5.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => null],
            ['raw_name' => 'sawi hijau', 'quantity' => 4.0, 'unit' => 'kg', 'po_unit_price' => 16500.0, 'notes' => null],
        ]);

        $this->assertSame('exact_alias', $matched[0]['match_status']);
        $this->assertSame($slaIkat->id, $matched[0]['ingredient_id']);
        $this->assertEquals(13500.0, $matched[0]['contract_price']);

        $this->assertSame('exact_master', $matched[1]['match_status']);
        $this->assertSame($sawiHijau->id, $matched[1]['ingredient_id']);
        $this->assertTrue($matched[1]['price_discrepancy']);
        $this->assertEquals(23500.0, $matched[1]['contract_price']);
        $this->assertEquals(18500.0, $matched[1]['cost_price']);
    }

    public function test_ambiguous_sawi_excludes_unrelated_serai_candidate(): void
    {
        $customer = Customer::factory()->create(['is_active' => true]);
        $sawiHijau = Ingredient::factory()->create(['name' => 'sawi hijau', 'unit' => 'kg', 'is_active' => true]);
        $sawiPutih = Ingredient::factory()->create(['name' => 'sawi putih', 'unit' => 'kg', 'is_active' => true]);
        Ingredient::factory()->create(['name' => 'serai', 'unit' => 'kg', 'is_active' => true]);

        $matcher = new OrderItemMatcherService;
        $ambiguous = $matcher->matchItems($customer->id, [
            ['raw_name' => 'sawi', 'quantity' => 5.0, 'unit' => 'kg'],
            ['raw_name' => 'sawi', 'quantity' => 2.0, 'unit' => 'ikat'],
            ['raw_name' => 'sawi hiju', 'quantity' => 3.0, 'unit' => 'kg'],
        ]);

        foreach ([0, 1] as $idx) {
            $this->assertSame('fuzzy', $ambiguous[$idx]['match_status']);
            $candidateNames = array_column($ambiguous[$idx]['candidates'], 'name');
            $this->assertEqualsCanonicalizing([$sawiHijau->name, $sawiPutih->name], $candidateNames);
            $this->assertNotContains('serai', $candidateNames);
        }

        $this->assertSame('fuzzy', $ambiguous[2]['match_status']);
        $this->assertSame($sawiHijau->id, $ambiguous[2]['ingredient_id']);
    }

    public function test_contracts_apply_from_their_period_and_never_fall_back_to_cost(): void
    {
        $customer = Customer::factory()->create();
        $ingredient = Ingredient::factory()->create(['standard_price' => 7000, 'selling_price' => 0]);
        $matcher = new OrderItemMatcherService;
        $rows = [['raw_name' => $ingredient->name, 'unit' => $ingredient->unit, 'quantity' => 1]];

        foreach (['2026-02' => 9500, '2026-04' => 9900] as $period => $price) {
            CustomerItemPrice::query()->create([
                'customer_id' => $customer->id, 'ingredient_id' => $ingredient->id,
                'effective_period' => $period, 'contract_price' => $price, 'is_active' => true,
            ]);
        }

        $this->assertSame(0.0, $ingredient->resolveContractPriceFor(null));
        foreach (['2026-01' => 0.0, '2026-02' => 9500.0, '2026-03' => 9500.0, '2026-04' => 9900.0] as $period => $expected) {
            $this->assertSame($expected, $ingredient->resolveContractPriceFor($customer->id, $period));
            $matched = $matcher->matchItems($customer->id, $rows, $period)[0];
            $this->assertSame($expected, $matched['contract_price']);
            $this->assertSame($expected, $matched['candidates'][0]['contract_price']);
        }
    }

    public function test_gemini_parser_extracts_structured_json_and_falls_back_safely_when_offline(): void
    {
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');
        config()->set('services.orcarouter.api_key', '');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => 'PO/PDF/001',
                                'order_date' => '2026-12-20',
                                'delivery_date' => '2026-12-21',
                                'items' => [
                                    ['raw_name' => 'gurami fillet', 'quantity' => 6, 'unit' => 'kg', 'po_unit_price' => 44000, 'notes' => 'segar'],
                                    ['raw_name' => 'gurami fillet', 'quantity' => null],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $service = app(OrderIntakeParserService::class);
        $parsed = $service->parse('text', null, 'PO/PDF/001 gurami fillet 6 kg');

        $this->assertSame('gemini_flash', $parsed['parser_engine']);
        $this->assertSame('PO/PDF/001', $parsed['external_po_number']);
        $this->assertCount(2, $parsed['items']);
        $this->assertSame('2026-12-20', $parsed['order_date']);
        $this->assertSame('', $parsed['items'][1]['unit']);
        $this->assertEquals(0, $parsed['items'][1]['quantity']);
        $this->assertSame('gurami fillet', $parsed['items'][0]['raw_name']);

        // Fallback saat key kosong (offline-safe demo)
        config()->set('services.gemini.api_key', '');
        $fallback = app(GeminiOrderParser::class)->parse('text', null, null, null);
        $this->assertNull($fallback);
    }

    public function test_orcarouter_parser_extracts_text_and_image_via_openai_compatible_endpoint(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'orcarouter');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1/');
        config()->set('services.orcarouter.model', 'deepseek/deepseek-v4.1-flash-1214-free');

        $this->assertTrue(GeminiOrderParser::isConfigured());

        Http::fake([
            'api.orcarouter.ai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => "```json\n".json_encode([
                            'external_po_number' => 'PO/ORCA/007',
                            'customer_name' => 'RS Uji Orca',
                            'order_date' => '2026-12-20',
                            'delivery_date' => '2026-12-21',
                            'items' => [
                                ['raw_name' => 'Ayam Dada', 'quantity' => 5.5, 'unit' => 'KG', 'po_unit_price' => 42000, 'notes' => 'potong dadu'],
                            ],
                        ])."\n```",
                    ],
                ]],
            ], 200),
        ]);

        $imagePath = tempnam(sys_get_temp_dir(), 'ptmas_orca_img_').'.png';
        file_put_contents($imagePath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        try {
            $parsed = app(OrderIntakeParserService::class)->parse('image', $imagePath, 'PO/ORCA/007', 'image/png');
        } finally {
            @unlink($imagePath);
        }

        $this->assertSame('orcarouter_deepseek', $parsed['parser_engine']);
        $this->assertSame('PO/ORCA/007', $parsed['external_po_number']);
        $this->assertSame('RS Uji Orca', $parsed['customer_name']);
        $this->assertSame('2026-12-20', $parsed['order_date']);
        $this->assertSame('2026-12-21', $parsed['delivery_date']);
        $this->assertCount(1, $parsed['items']);
        $this->assertSame('kg', $parsed['items'][0]['unit']);
        $this->assertSame(5.5, $parsed['items'][0]['quantity']);

        Http::assertSent(function (Request $request): bool {
            $content = $request->data()['messages'][0]['content'] ?? [];
            $hasImageUrl = collect($content)->contains(
                fn (array $part): bool => ($part['type'] ?? null) === 'image_url'
                    && str_starts_with((string) data_get($part, 'image_url.url'), 'data:image/png;base64,')
            );

            return $request->url() === 'https://api.orcarouter.ai/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer fake-orca-key')
                && ($request->data()['model'] ?? null) === 'deepseek/deepseek-v4.1-flash-1214-free'
                && data_get($request->data(), 'response_format.type') === 'json_object'
                && $hasImageUrl;
        });
    }

    public function test_orcarouter_fails_closed_for_pdf_missing_key_insecure_url_rate_limit_and_unknown_provider(): void
    {
        Http::preventStrayRequests();

        // 1. Key kosong
        config()->set('services.ai.provider', 'orcarouter');
        config()->set('services.orcarouter.api_key', '');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');
        $this->assertFalse(GeminiOrderParser::isConfigured());
        $missingKeyFallback = app(OrderIntakeParserService::class)->parse('image', null, null, null);
        $this->assertSame('manual_review_fallback', $missingKeyFallback['parser_engine']);
        $this->assertStringContainsString('ORCAROUTER_API_KEY', $missingKeyFallback['warnings'][0]);

        // 2. Non-HTTPS base URL ditolak
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'http://api.orcarouter.ai/v1');
        $this->assertFalse(GeminiOrderParser::isConfigured());
        $parser = app(GeminiOrderParser::class);
        $this->assertNull($parser->parse('text', null, 'Ayam 2 kg', null));
        $this->assertStringContainsString('HTTPS', (string) $parser->lastError());

        // 3. PDF biner tanpa teks tidak dikirim ke image_url
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');
        $pdfPath = tempnam(sys_get_temp_dir(), 'ptmas_orca_pdf_').'.pdf';
        file_put_contents($pdfPath, "%PDF-1.4\n%%EOF\n");
        try {
            $pdfResult = $parser->parse('pdf', $pdfPath, null, 'application/pdf');
        } finally {
            @unlink($pdfPath);
        }
        $this->assertNull($pdfResult);
        $this->assertStringContainsString('PDF', (string) $parser->lastError());

        // 4. Provider tidak dikenal fail-closed tanpa request keluar
        config()->set('services.ai.provider', 'unknown-ai');
        $this->assertFalse(GeminiOrderParser::isConfigured());
        $this->assertNull($parser->parse('text', null, 'Ayam 2 kg', null));
        $this->assertStringContainsString('unknown-ai', (string) $parser->lastError());

        Http::assertNothingSent();

        // 5. HTTP 429 rate-limit tercatat rapi
        config()->set('services.ai.provider', 'orcarouter');
        Http::fake([
            'api.orcarouter.ai/v1/chat/completions' => Http::response(['error' => ['message' => 'free_rate_limited']], 429),
        ]);
        $rateLimited = $parser->parse('text', null, 'Ayam 2 kg', null);
        $this->assertNull($rateLimited);
        $this->assertStringContainsString('429', (string) $parser->lastError());
        $this->assertStringContainsString('free_rate_limited', (string) $parser->lastError());
    }

    public function test_gemini_falls_back_to_orcarouter_on_rate_limit_for_text_and_image(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'gemini-flash-lite-latest');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');
        config()->set('services.orcarouter.model', 'deepseek/deepseek-v4.1-flash-1214-free');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'quota_exceeded']], 429),
            'api.orcarouter.ai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'external_po_number' => 'PO/FB/001',
                            'order_date' => '2026-12-22',
                            'delivery_date' => '2026-12-23',
                            'items' => [
                                ['raw_name' => 'Wortel', 'quantity' => 3, 'unit' => 'kg', 'po_unit_price' => 12000, 'notes' => null],
                            ],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $parser = app(GeminiOrderParser::class);
        $textResult = $parser->parse('text', null, 'Wortel 3 kg', null);
        $this->assertNotNull($textResult);
        $this->assertSame('orcarouter_deepseek', $textResult['parser_engine']);
        $this->assertNull($textResult['external_po_number']);
        $this->assertCount(1, $textResult['items']);
        $this->assertStringContainsString('dialihkan otomatis ke OrcaRouter', implode(' ', $textResult['warnings']));

        $imagePath = tempnam(sys_get_temp_dir(), 'ptmas_fb_img_').'.png';
        file_put_contents($imagePath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        try {
            $imageResult = $parser->parse('image', $imagePath, null, 'image/png');
        } finally {
            @unlink($imagePath);
        }

        $this->assertNotNull($imageResult);
        $this->assertSame('orcarouter_deepseek', $imageResult['parser_engine']);
        $this->assertStringContainsString('dialihkan otomatis ke OrcaRouter', implode(' ', $imageResult['warnings']));
    }

    public function test_gemini_uses_orcarouter_when_gemini_key_is_empty_and_is_configured_returns_true(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', '');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');

        $this->assertTrue(GeminiOrderParser::isConfigured());

        Http::fake([
            'api.orcarouter.ai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'items' => [
                                ['raw_name' => 'Kentang', 'quantity' => 2, 'unit' => 'kg'],
                            ],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $result = app(GeminiOrderParser::class)->parse('text', null, 'Kentang 2 kg', null);
        $this->assertNotNull($result);
        $this->assertSame('orcarouter_deepseek', $result['parser_engine']);
        $this->assertStringContainsString('GEMINI_API_KEY belum aktif', implode(' ', $result['warnings']));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage.googleapis.com'));
    }

    public function test_gemini_does_not_fall_back_for_binary_pdf_even_with_raw_text(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'rate_limit']], 429),
        ]);

        $pdfPath = tempnam(sys_get_temp_dir(), 'ptmas_fb_pdf_').'.pdf';
        file_put_contents($pdfPath, "%PDF-1.4\n%%EOF\n");
        $parser = app(GeminiOrderParser::class);
        try {
            $result = $parser->parse('pdf', $pdfPath, 'Catatan tambahan', 'application/pdf');
        } finally {
            @unlink($pdfPath);
        }

        $this->assertNull($result);
        $this->assertStringContainsString('429', (string) $parser->lastError());
        $this->assertStringContainsString('PDF', (string) $parser->lastError());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.orcarouter.ai'));
    }

    public function test_gemini_does_not_fall_back_on_empty_success_json(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"items":[]}']]],
                ]],
            ], 200),
        ]);

        $result = app(GeminiOrderParser::class)->parse('text', null, 'tidak ada item', null);
        $this->assertNotNull($result);
        $this->assertSame('gemini_flash', $result['parser_engine']);
        $this->assertSame([], $result['items']);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.orcarouter.ai'));
    }

    public function test_gemini_does_not_fall_back_on_client_auth_error(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'invalid-gemini-key');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API_KEY_INVALID']], 401),
        ]);

        $parser = app(GeminiOrderParser::class);
        $result = $parser->parse('text', null, 'Ayam 2 kg', null);
        $this->assertNull($result);
        $this->assertStringContainsString('401', (string) $parser->lastError());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.orcarouter.ai'));
    }

    public function test_gemini_fallback_fails_closed_for_insecure_orcarouter_url(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'http://api.orcarouter.ai/v1');

        $this->assertTrue(GeminiOrderParser::isConfigured());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'quota_exceeded']], 429),
        ]);

        $parser = app(GeminiOrderParser::class);
        $result = $parser->parse('text', null, 'Ayam 2 kg', null);
        $this->assertNull($result);
        $this->assertStringContainsString('429', (string) $parser->lastError());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.orcarouter.ai'));
    }

    public function test_gemini_fallback_reports_both_errors_when_both_providers_fail(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.orcarouter.api_key', 'fake-orca-key');
        config()->set('services.orcarouter.base_url', 'https://api.orcarouter.ai/v1');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'quota_exceeded']], 429),
            'api.orcarouter.ai/v1/chat/completions' => Http::response(['error' => ['message' => 'upstream_down']], 503),
        ]);

        $parser = app(GeminiOrderParser::class);
        $result = $parser->parse('text', null, 'Ayam 2 kg', null);
        $this->assertNull($result);
        $this->assertStringContainsString('429', (string) $parser->lastError());
        $this->assertStringContainsString('503', (string) $parser->lastError());
        $this->assertStringContainsString('Fallback OrcaRouter', (string) $parser->lastError());
    }

    public function test_gemini_ignores_unlabelled_heading_as_external_po_and_keeps_explicit_po_number(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        Http::fakeSequence('generativelanguage.googleapis.com/*')
            // 1. BUG-V2-009: pesan tanpa nomor PO eksplisit, AI keliru mengembalikan potongan judul
            ->push([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => 'QA REG 2912',
                                'items' => [
                                    ['raw_name' => 'QA REG 2912 BAHAN UJI', 'quantity' => 1, 'unit' => 'kg'],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200)
            // 2. Nomor PO eksplisit berawalan PO-
            ->push([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => 'PO-QA-REG-DATE-2912',
                                'items' => [
                                    ['raw_name' => 'Wortel', 'quantity' => 1, 'unit' => 'kg'],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200)
            // 3. Nomor PO eksplisit didahului label "No. PO:"
            ->push([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => '001/RSSA/XII/2026',
                                'items' => [
                                    ['raw_name' => 'Wortel', 'quantity' => 2, 'unit' => 'kg'],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200);

        $parser = app(GeminiOrderParser::class);

        $dummyResult = $parser->parse('text', null, "QA REG 2912 NO-DATE DUMMY\n- QA REG 2912 BAHAN UJI 1 kg", null);
        $this->assertNotNull($dummyResult);
        $this->assertNull($dummyResult['external_po_number']);
        $this->assertStringContainsString('tidak tertulis eksplisit', implode(' ', $dummyResult['warnings']));
        $this->assertSame('QA REG 2912 BAHAN UJI', $dummyResult['items'][0]['raw_name']);

        $prefixedResult = $parser->parse('text', null, "PO-QA-REG-DATE-2912\n- Wortel 1 kg", null);
        $this->assertNotNull($prefixedResult);
        $this->assertSame('PO-QA-REG-DATE-2912', $prefixedResult['external_po_number']);

        $labeledResult = $parser->parse('text', null, "No. PO: 001/RSSA/XII/2026\n- Wortel 2 kg", null);
        $this->assertNotNull($labeledResult);
        $this->assertSame('001/RSSA/XII/2026', $labeledResult['external_po_number']);
    }

    public function test_local_parser_handles_r5_rupiah_nominal_unknown_units_and_non_positive_quantities(): void
    {
        $parser = new LocalTextOrderParser;

        $text = implode("\n", [
            '- Wortel 1 kg',
            '- sawi 2 ikat',
            '- wortel Rp10.000',
            '- daun bawang 10 ribu',
            '- item Rp0',
            '- item -Rp10.000',
            '- Wortel 1',
            '- ayam 50okg',
            '- sawi 2 satuan-X',
            '- Wortel 0 kg',
            '- sawi -2 ikat',
        ]);

        $result = $parser->parse($text);
        $items = $result['items'];
        $warnings = implode(' | ', $result['warnings']);

        // Seluruh 11 baris dipertahankan (tidak ada yang hilang diam-diam)
        $this->assertCount(11, $items);

        // kg & ikat tetap sesuai satuan sumber (tanpa konversi otomatis ikat -> kg)
        $this->assertSame('Wortel', $items[0]['raw_name']);
        $this->assertSame(1.0, $items[0]['quantity']);
        $this->assertSame('kg', $items[0]['unit']);

        $this->assertSame('sawi', $items[1]['raw_name']);
        $this->assertSame(2.0, $items[1]['quantity']);
        $this->assertSame('ikat', $items[1]['unit']);

        // Nominal rupiah (Opsi A): qty=0, unit='', catatan nominal Rp10.000 (bukan 10.000 kg/pcs)
        $this->assertSame('wortel', $items[2]['raw_name']);
        $this->assertSame(0.0, $items[2]['quantity']);
        $this->assertSame('', $items[2]['unit']);
        $this->assertStringContainsString('Rp10.000', (string) $items[2]['notes']);

        $this->assertSame('daun bawang', $items[3]['raw_name']);
        $this->assertSame(0.0, $items[3]['quantity']);
        $this->assertSame('', $items[3]['unit']);
        $this->assertStringContainsString('Rp10.000', (string) $items[3]['notes']);

        // Nominal Rp0 & -Rp10.000: qty=0 + warning
        $this->assertSame(0.0, $items[4]['quantity']);
        $this->assertSame(0.0, $items[5]['quantity']);
        $this->assertStringContainsString('harus lebih dari Rp0', $warnings);

        // Satuan kosong, typo 50okg, dan satuan asing satuan-X semua tetap tampil
        $this->assertSame('Wortel', $items[6]['raw_name']);
        $this->assertSame(1.0, $items[6]['quantity']);
        $this->assertSame('', $items[6]['unit']);

        $this->assertSame('ayam', $items[7]['raw_name']);
        $this->assertSame(0.0, $items[7]['quantity']);
        $this->assertSame('kg', $items[7]['unit']);

        $this->assertSame('sawi', $items[8]['raw_name']);
        $this->assertSame(2.0, $items[8]['quantity']);
        $this->assertSame('satuan-x', $items[8]['unit']);
        $this->assertStringContainsString('satuan-X', $warnings);
        $this->assertFalse(UnitNormalizer::isKnown('satuan-x'));
        $this->assertTrue(UnitNormalizer::isKnown('ikat'));

        // Qty 0 dan negatif dipertahankan dengan qty=0 + warning
        $this->assertSame(0.0, $items[9]['quantity']);
        $this->assertSame('kg', $items[9]['unit']);
        $this->assertSame(0.0, $items[10]['quantity']);
        $this->assertSame('ikat', $items[10]['unit']);
        $this->assertStringContainsString('harus lebih dari 0', $warnings);
    }

    public function test_gemini_guards_against_rupiah_nominal_misread_negative_qty_and_unknown_unit(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => null,
                                'items' => [
                                    ['raw_name' => 'wortel', 'quantity' => 10000, 'unit' => 'kg'],
                                    ['raw_name' => 'sawi', 'quantity' => -2, 'unit' => 'ikat'],
                                    ['raw_name' => 'bayam', 'quantity' => 2, 'unit' => 'satuan-X'],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $parser = app(GeminiOrderParser::class);
        $result = $parser->parse('text', null, "- wortel Rp10.000\n- sawi -2 ikat\n- bayam 2 satuan-X", null);

        $this->assertNotNull($result);
        $this->assertCount(3, $result['items']);

        // Nominal Rp10.000 tidak boleh lolos sebagai 10.000 kg
        $this->assertSame(0.0, $result['items'][0]['quantity']);
        $this->assertSame('', $result['items'][0]['unit']);
        $this->assertStringContainsString('Pesanan nominal Rp10.000', (string) $result['items'][0]['notes']);

        // Qty negatif dinolkan agar ditahan saat review
        $this->assertSame(0.0, $result['items'][1]['quantity']);

        // Satuan asing ditandai warning
        $this->assertSame('satuan-x', $result['items'][2]['unit']);
        $warnings = implode(' | ', $result['warnings']);
        $this->assertStringContainsString('nominal rupiah', $warnings);
        $this->assertStringContainsString('satuan-X', $warnings);
    }

    public function test_gemini_does_not_let_earlier_quantity_line_consume_later_rupiah_line(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => null,
                                'items' => [
                                    ['raw_name' => 'wortel', 'quantity' => 10000, 'unit' => 'kg'],
                                    ['raw_name' => 'wortel', 'quantity' => 2, 'unit' => 'kg'],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $parser = app(GeminiOrderParser::class);
        $result = $parser->parse('text', null, "- Wortel 2 kg\n- Wortel Rp10.000", null);

        $this->assertNotNull($result);
        $this->assertCount(2, $result['items']);
        $this->assertSame(0.0, $result['items'][0]['quantity']);
        $this->assertSame('', $result['items'][0]['unit']);
        $this->assertStringContainsString('Pesanan nominal Rp10.000', (string) $result['items'][0]['notes']);
        $this->assertSame(2.0, $result['items'][1]['quantity']);
        $this->assertSame('kg', $result['items'][1]['unit']);
        $this->assertStringContainsString('nominal rupiah', implode(' | ', $result['warnings']));
    }

    public function test_gemini_keeps_regular_row_when_ai_quantity_differs_from_source_alongside_rupiah_line(): void
    {
        Http::preventStrayRequests();
        config()->set('services.ai.provider', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'external_po_number' => null,
                                'items' => [
                                    ['raw_name' => 'wortel', 'quantity' => 1.2, 'unit' => 'kg'],
                                    ['raw_name' => 'wortel', 'quantity' => 10000, 'unit' => 'kg'],
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $parser = app(GeminiOrderParser::class);
        $result = $parser->parse('text', null, "- Wortel 12 kg\n- Wortel Rp10.000", null);

        $this->assertNotNull($result);
        $this->assertCount(2, $result['items']);
        $this->assertSame(1.2, $result['items'][0]['quantity']);
        $this->assertSame('kg', $result['items'][0]['unit']);
        $this->assertNull($result['items'][0]['notes']);
        $this->assertSame(0.0, $result['items'][1]['quantity']);
        $this->assertSame('', $result['items'][1]['unit']);
        $this->assertStringContainsString('Pesanan nominal Rp10.000', (string) $result['items'][1]['notes']);
    }

    public function test_rupiah_order_normalizes_thousands_separator_before_ribu_suffix(): void
    {
        $large = LocalTextOrderParser::rupiahOrder('Telur 10.000 ribu');
        $this->assertNotNull($large);
        $this->assertMatchesRegularExpression('/Rp10\.000\.000(?![\d.])/', $large['note']);

        $millions = LocalTextOrderParser::rupiahOrder('Telur 1.500rb');
        $this->assertNotNull($millions);
        $this->assertMatchesRegularExpression('/Rp1\.500\.000(?![\d.])/', $millions['note']);

        $commaThousands = LocalTextOrderParser::rupiahOrder('Wortel Rp 16,500');
        $this->assertNotNull($commaThousands);
        $this->assertMatchesRegularExpression('/Rp16\.500(?![\d.])/', $commaThousands['note']);

        $decimalDot = LocalTextOrderParser::rupiahOrder('Telur 1.5rb');
        $this->assertNotNull($decimalDot);
        $this->assertMatchesRegularExpression('/Rp1\.500(?![\d.])/', $decimalDot['note']);

        $decimalComma = LocalTextOrderParser::rupiahOrder('Telur 1,5 ribu');
        $this->assertNotNull($decimalComma);
        $this->assertMatchesRegularExpression('/Rp1\.500(?![\d.])/', $decimalComma['note']);
    }
}
