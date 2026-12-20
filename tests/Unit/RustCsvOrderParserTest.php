<?php

namespace Tests\Unit;

use App\Services\PtMas\OrderIntakeParserService;
use App\Services\PtMas\RustCsvOrderParser;
use App\Services\PtMas\SpreadsheetOrderParser;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

class RustCsvOrderParserTest extends TestCase
{
    private function makeCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ptmas_rust_csv_').'.csv';
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_default_php_engine_does_not_spawn_rust_process(): void
    {
        Process::fake();
        config()->set('services.ptmas.csv_engine', 'php');

        $csv = $this->makeCsv("Nama Barang,Qty,Satuan,Harga PO\nAyam Dada,2,kg,40000\n");

        try {
            $parsed = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
        } finally {
            @unlink($csv);
        }

        $this->assertSame('local_spreadsheet', $parsed['parser_engine']);
        $this->assertCount(1, $parsed['items']);
        Process::assertNothingRan();
    }

    public function test_rust_engine_parses_json_and_applies_php_header_fields(): void
    {
        $fakeBinary = $this->makeCsv('binary-placeholder');
        $csv = $this->makeCsv("Nama Barang,Qty,Satuan\nTelur,5,kg\n");

        config()->set('services.ptmas.csv_engine', 'rust');
        config()->set('services.ptmas.rust_csv_parser_bin', $fakeBinary);

        $json = json_encode([
            'external_po_number' => 'PO/RS/001',
            'header_lines' => [
                'PO/RS/001',
                'Tanggal PO: 19/12/2026',
                'Kirim: 2026-12-20',
                'RS Kepanjen',
            ],
            'items' => [[
                'raw_name' => 'Telur Ayam',
                'quantity' => 5.5,
                'unit' => 'kg',
                'po_unit_price' => 28500,
                'notes' => 'segar',
            ]],
            'parser_engine' => 'rust_csv',
            'warnings' => [],
        ], JSON_THROW_ON_ERROR);

        Process::fake([
            '*' => Process::result(output: $json),
        ]);

        try {
            $parsed = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
        } finally {
            @unlink($fakeBinary);
            @unlink($csv);
        }

        $this->assertSame('rust_csv', $parsed['parser_engine']);
        $this->assertSame('PO/RS/001', $parsed['external_po_number']);
        $this->assertSame('2026-12-19', $parsed['order_date']);
        $this->assertSame('2026-12-20', $parsed['delivery_date']);
        $this->assertSame('RS Kepanjen', $parsed['customer_name']);
        $this->assertCount(1, $parsed['items']);
        $this->assertSame('Telur Ayam', $parsed['items'][0]['raw_name']);
        $this->assertSame(5.5, $parsed['items'][0]['quantity']);
        $this->assertSame(28500.0, $parsed['items'][0]['po_unit_price']);

        Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command)
            && $process->command === [$fakeBinary, $csv]
            && $process->timeout === 5);
    }

    public function test_rust_engine_falls_back_to_php_on_missing_binary_failure_invalid_json_or_oversized_file(): void
    {
        $csv = $this->makeCsv("Nama Barang,Qty,Satuan,Harga PO\nSawi Hijau,4,kg,16500\n");
        $fakeBinary = $this->makeCsv('binary-placeholder');

        config()->set('services.ptmas.csv_engine', 'rust');

        try {
            // 1. Binary hilang
            Process::fake();
            config()->set('services.ptmas.rust_csv_parser_bin', $fakeBinary.'.missing');
            $missing = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
            $this->assertSame('local_spreadsheet', $missing['parser_engine']);
            $this->assertSame('Sawi Hijau', $missing['items'][0]['raw_name']);
            Process::assertNothingRan();

            // 2. Ukuran file melewati batas maksimum
            config()->set('services.ptmas.rust_csv_parser_bin', $fakeBinary);
            config()->set('services.ptmas.rust_csv_max_bytes', 5);
            $oversized = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
            $this->assertSame('local_spreadsheet', $oversized['parser_engine']);
            $this->assertCount(1, $oversized['items']);
            Process::assertNothingRan();

            // 3. Exit code non-zero
            config()->set('services.ptmas.rust_csv_max_bytes', 5 * 1024 * 1024);
            Process::fake(['*' => Process::result(errorOutput: 'format CSV tidak valid', exitCode: 1)]);
            $failed = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
            $this->assertSame('local_spreadsheet', $failed['parser_engine']);
            $this->assertCount(1, $failed['items']);

            // 4. JSON tidak valid
            Process::fake(['*' => Process::result(output: '{bukan-json')]);
            $invalidJson = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
            $this->assertSame('local_spreadsheet', $invalidJson['parser_engine']);
            $this->assertCount(1, $invalidJson['items']);
        } finally {
            @unlink($fakeBinary);
            @unlink($csv);
        }
    }

    public function test_rust_engine_falls_back_to_php_on_timeout_exception(): void
    {
        $csv = $this->makeCsv("Nama Barang,Qty,Satuan,Harga PO\nSawi Hijau,4,kg,16500\n");
        $fakeBinary = $this->makeCsv('binary-placeholder');

        config()->set('services.ptmas.csv_engine', 'rust');
        config()->set('services.ptmas.rust_csv_parser_bin', $fakeBinary);

        Process::fake([
            '*' => static function (): never {
                $symfonyProcess = new SymfonyProcess(['rust-po-engine', 'timeout.csv']);
                $symfonyException = new SymfonyProcessTimedOutException($symfonyProcess, SymfonyProcessTimedOutException::TYPE_GENERAL);

                throw new ProcessTimedOutException($symfonyException, Process::result(exitCode: 124));
            },
        ]);

        try {
            $parsed = app(OrderIntakeParserService::class)->parse('csv', $csv, null);
        } finally {
            @unlink($fakeBinary);
            @unlink($csv);
        }

        $this->assertSame('local_spreadsheet', $parsed['parser_engine']);
        $this->assertCount(1, $parsed['items']);
        $this->assertSame('Sawi Hijau', $parsed['items'][0]['raw_name']);
    }

    public function test_real_rust_binary_matches_spreadsheet_parser_output(): void
    {
        $binary = (string) config('services.ptmas.rust_csv_parser_bin');
        if ($binary === '' || ! is_file($binary)) {
            $this->markTestSkipped('Rust binary belum dibuild.');
        }

        $csv = $this->makeCsv(
            "\xEF\xBB\xBFPO/RS/001;;;;;\r\nTanggal PO: 19/12/2026;;;;;\r\nKirim: 2026-12-20;;;;;\r\nRS Kepanjen;;;;;\r\n"
            ."No;Nama Barang;Qty;Satuan;Harga PO;Catatan\r\n"
            ."1;\"Ayam Dada, fillet\";15,5;KG;\"Rp 42.500\";\"potong; sedang\"\r\n"
            .";Grand Total;15,5;;;42500;\r\n"
        );

        try {
            $phpResult = (new SpreadsheetOrderParser)->parse($csv, 'csv');
            $rustResult = app(RustCsvOrderParser::class)->parse($csv);
        } finally {
            @unlink($csv);
        }

        $this->assertNotNull($rustResult);
        $this->assertSame('rust_csv', $rustResult['parser_engine']);
        $this->assertCount(1, $rustResult['items']);

        unset($phpResult['parser_engine'], $rustResult['parser_engine']);
        $this->assertSame($phpResult, $rustResult);

        $cases = [
            "RS Malang, 20 Des 2026\nNama Barang;Qty;Satuan\nTelur;5;kg\n",
            "Nama Barang,Qty,Satuan\nAyam,-2,kg\nTelur,abc,kg\n",
            "Beras RS 2026-12-20,2,kg,15000,PO-ABC-1 Kirim 2026-12-22\n",
        ];
        foreach ($cases as $fixture) {
            $path = $this->makeCsv($fixture);
            try {
                $php = (new SpreadsheetOrderParser)->parse($path, 'csv');
                $rust = app(RustCsvOrderParser::class)->parse($path);
            } finally {
                @unlink($path);
            }
            $this->assertNotNull($rust);
            unset($php['parser_engine'], $rust['parser_engine']);
            $this->assertSame($php, $rust);
        }

        config()->set('services.ptmas.csv_engine', 'rust');
        $malformedPath = $this->makeCsv("Nama Barang,Qty,Satuan\n\"Ayam Dada,1,kg\n");
        try {
            $malformed = app(OrderIntakeParserService::class)->parse('csv', $malformedPath, null);
        } finally {
            @unlink($malformedPath);
        }

        $this->assertSame('local_spreadsheet', $malformed['parser_engine']);
        $this->assertSame([], $malformed['items']);
        $this->assertSame(
            ['Format CSV tidak valid: tanda kutip tidak tertutup. Periksa berkas atau tambahkan item secara manual.'],
            $malformed['warnings'],
        );
    }
}
