<?php

namespace App\Services\PtMas;

use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

class PricePeriodImportPreviewService
{
    private const MAX_FILE_BYTES = 10 * 1024 * 1024;

    private const MAX_ZIP_ENTRIES = 250;

    private const MAX_SHEETS = 50;

    private const MAX_SMALL_XML_BYTES = 1 * 1024 * 1024;

    private const MAX_SHARED_STRINGS_BYTES = 5 * 1024 * 1024;

    private const MAX_WORKSHEET_XML_BYTES = 8 * 1024 * 1024;

    private const MAX_TOTAL_UNCOMPRESSED_BYTES = 20 * 1024 * 1024;

    private const MAX_SHARED_STRINGS = 50000;

    private const MAX_SCANNED_ROW_ELEMENTS = 20000;

    private const MAX_NON_EMPTY_ROWS = 2500;

    private const MAX_DATA_ROWS = 2000;

    private const MAX_HEADER_SCAN_ROWS = 40;

    private const MAX_SCANNED_COLUMNS = 64;

    private const MAX_CELL_CHARS = 500;

    private const MAX_NAME_LENGTH = 255;

    private const MAX_PRICE = 999999999999.0;

    /** @var list<int> */
    private const BUILTIN_DATE_NUM_FMTS = [
        14, 15, 16, 17, 18, 19, 20, 21, 22,
        27, 28, 29, 30, 31, 32, 33, 34, 35, 36,
        45, 46, 47, 50, 51, 52, 53, 54, 55, 56, 57, 58,
    ];

    /**
     * Mem-parse berkas XLSX/CSV daftar harga PT MAS secara read-only dan mencocokkan barang ke katalog & alias RS.
     *
     * @return array{
     *     sheets: list<string>,
     *     sheet: int,
     *     rows: list<array{row: int, name: string, unit: string, price: float|null, ingredient_id: int|null, issues: list<string>}>
     * }
     */
    public function preview(UploadedFile $file, int $customerId, int $sheetIndex = 0): array
    {
        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            throw ValidationException::withMessages([
                'file' => 'Berkas unggahan tidak dapat dibaca.',
            ]);
        }

        $size = @filesize($path);
        if ($size === false || $size === 0 || $size > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Ukuran berkas harus antara 1 byte hingga 10 MB.',
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $magic = $this->readFilePrefix($path, 8);

        if ($extension === 'xls' || $magic === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw ValidationException::withMessages([
                'file' => 'Format .xls (Excel lama) belum didukung. Simpan ulang berkas sebagai .xlsx atau .csv di Microsoft Excel / LibreOffice, lalu unggah kembali.',
            ]);
        }

        if (! in_array($extension, ['xlsx', 'csv'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Format berkas harus .xlsx atau .csv.',
            ]);
        }

        $mime = strtolower((string) ($file->getMimeType() ?? ''));

        if ($extension === 'xlsx') {
            $parsed = $this->readXlsxSheet($path, $magic, $mime, $sheetIndex);
        } else {
            $parsed = $this->readCsvSheet($path, $mime, $sheetIndex);
        }

        $rows = $this->extractAndMatchRows($parsed['rows'], $customerId);

        return [
            'sheets' => $parsed['sheets'],
            'sheet' => $sheetIndex,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{
     *     sheets: list<string>,
     *     rows: list<array{row: int, cells: array<int, array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}>}>
     * }
     */
    private function readXlsxSheet(string $path, string $magic, string $mime, int $sheetIndex): array
    {
        $allowedXlsxMimes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ];

        if (! str_starts_with($magic, "PK\x03\x04") || ($mime !== '' && ! in_array($mime, $allowedXlsxMimes, true))) {
            throw ValidationException::withMessages([
                'file' => 'Berkas .xlsx tidak valid atau rusak.',
            ]);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => 'Berkas .xlsx tidak dapat dibuka sebagai arsip spreadsheet.',
            ]);
        }

        try {
            if ($zip->numFiles <= 0 || $zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw ValidationException::withMessages([
                    'file' => 'Struktur arsip .xlsx terlalu besar atau tidak valid.',
                ]);
            }

            $totalBytesRead = 0;

            $workbookXml = $this->readZipEntryBounded($zip, 'xl/workbook.xml', self::MAX_SMALL_XML_BYTES, $totalBytesRead, true);
            $relsXml = $this->readZipEntryBounded($zip, 'xl/_rels/workbook.xml.rels', self::MAX_SMALL_XML_BYTES, $totalBytesRead, true);

            $sheetsMeta = $this->parseWorkbookSheets($workbookXml, $relsXml);
            if ($sheetsMeta === []) {
                throw ValidationException::withMessages([
                    'file' => 'Tidak ditemukan sheet worksheet yang valid di dalam berkas .xlsx.',
                ]);
            }

            if ($sheetIndex < 0 || $sheetIndex >= count($sheetsMeta)) {
                throw ValidationException::withMessages([
                    'sheet' => "Sheet indeks {$sheetIndex} tidak ditemukan pada berkas (tersedia ".count($sheetsMeta).' sheet).',
                ]);
            }

            $stylesXml = $this->readZipEntryBounded($zip, 'xl/styles.xml', self::MAX_SMALL_XML_BYTES, $totalBytesRead, false);
            $dateStyleIndexes = $stylesXml !== '' ? $this->parseDateStyleIndexes($stylesXml) : [];

            $sharedStringsXml = $this->readZipEntryBounded($zip, 'xl/sharedStrings.xml', self::MAX_SHARED_STRINGS_BYTES, $totalBytesRead, false);
            $sharedStrings = $sharedStringsXml !== '' ? $this->parseSharedStrings($sharedStringsXml) : [];

            $sheetPath = $sheetsMeta[$sheetIndex]['path'];
            $sheetXml = $this->readZipEntryBounded($zip, $sheetPath, self::MAX_WORKSHEET_XML_BYTES, $totalBytesRead, true);
            $rows = $this->parseWorksheetRows($sheetXml, $sharedStrings, $dateStyleIndexes);

            return [
                'sheets' => array_column($sheetsMeta, 'name'),
                'rows' => $rows,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array{
     *     sheets: list<string>,
     *     rows: list<array{row: int, cells: array<int, array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}>}>
     * }
     */
    private function readCsvSheet(string $path, string $mime, int $sheetIndex): array
    {
        if ($sheetIndex !== 0) {
            throw ValidationException::withMessages([
                'sheet' => "Berkas CSV hanya memiliki satu sheet (indeks 0), bukan {$sheetIndex}.",
            ]);
        }

        $allowedCsvMimes = [
            'text/csv',
            'text/plain',
            'application/csv',
            'application/x-csv',
            'text/x-csv',
            'text/comma-separated-values',
            'text/x-comma-separated-values',
            'application/vnd.ms-excel',
        ];

        if ($mime !== '' && ! in_array($mime, $allowedCsvMimes, true)) {
            throw ValidationException::withMessages([
                'file' => 'Tipe konten berkas .csv tidak valid.',
            ]);
        }

        $sample = $this->readFilePrefix($path, 8192);
        if (str_contains($sample, "\x00")) {
            throw ValidationException::withMessages([
                'file' => 'Berkas .csv mengandung data biner yang tidak valid.',
            ]);
        }

        $handle = @fopen($path, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => 'Berkas .csv tidak dapat dibuka.',
            ]);
        }

        try {
            $delimiter = $this->detectCsvDelimiter($handle);
            rewind($handle);

            if ($this->hasUnclosedCsvQuote($handle, $delimiter)) {
                throw ValidationException::withMessages([
                    'file' => 'Format CSV tidak valid: terdapat tanda kutip yang tidak tertutup.',
                ]);
            }
            rewind($handle);

            $rows = [];
            $rowNum = 0;
            while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $rowNum++;
                if ($rowNum > self::MAX_SCANNED_ROW_ELEMENTS) {
                    throw ValidationException::withMessages([
                        'file' => 'Berkas CSV melebihi batas maksimum '.self::MAX_SCANNED_ROW_ELEMENTS.' baris.',
                    ]);
                }

                $cells = [];
                $colCount = min(count($data), self::MAX_SCANNED_COLUMNS);
                for ($c = 0; $c < $colCount; $c++) {
                    $raw = (string) ($data[$c] ?? '');
                    if ($rowNum === 1 && $c === 0) {
                        $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
                    }
                    $raw = $this->ensureUtf8($raw);
                    [$clean, $truncated] = $this->sanitizeCellString($raw);
                    if ($clean !== '') {
                        $cells[$c] = [
                            'value' => $clean,
                            'is_numeric' => false,
                            'is_formula' => false,
                            'is_error' => false,
                            'is_date_style' => false,
                            'truncated' => $truncated,
                        ];
                    }
                }

                if ($cells !== []) {
                    if (count($rows) >= self::MAX_NON_EMPTY_ROWS) {
                        throw ValidationException::withMessages([
                            'file' => 'Jumlah baris berisi pada CSV melebihi batas maksimum '.self::MAX_NON_EMPTY_ROWS.' baris.',
                        ]);
                    }
                    $rows[] = ['row' => $rowNum, 'cells' => $cells];
                }
            }
        } finally {
            fclose($handle);
        }

        return [
            'sheets' => ['CSV'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<array{row: int, cells: array<int, array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}>}>  $sheetRows
     * @return list<array{row: int, name: string, unit: string, price: float|null, ingredient_id: int|null, issues: list<string>}>
     */
    private function extractAndMatchRows(array $sheetRows, int $customerId): array
    {
        if ($sheetRows === []) {
            throw ValidationException::withMessages([
                'file' => 'Sheet yang dipilih kosong atau tidak memiliki data.',
            ]);
        }

        $headerInfo = $this->detectHeaderRow($sheetRows);
        if ($headerInfo === null) {
            throw ValidationException::withMessages([
                'file' => 'Baris header (nama barang, satuan, harga) tidak ditemukan pada sheet ini.',
            ]);
        }

        $headerListIdx = $headerInfo['list_idx'];
        $colMap = $headerInfo['cols'];

        $catalogContext = $this->loadCatalogContext($customerId);

        $results = [];
        $occurrences = [];
        $dataRowCount = 0;

        for ($i = $headerListIdx + 1, $total = count($sheetRows); $i < $total; $i++) {
            $entry = $sheetRows[$i];
            $cells = $entry['cells'];

            $nameCell = $colMap['name'] !== null ? ($cells[$colMap['name']] ?? null) : null;
            $unitCell = $colMap['unit'] !== null ? ($cells[$colMap['unit']] ?? null) : null;
            $priceCell = $colMap['price'] !== null ? ($cells[$colMap['price']] ?? null) : null;
            $noCell = $colMap['no'] !== null ? ($cells[$colMap['no']] ?? null) : null;

            $rawName = $nameCell !== null ? trim((string) $nameCell['value']) : '';
            $rawUnit = $unitCell !== null ? trim((string) $unitCell['value']) : '';
            $rawNo = $noCell !== null ? trim((string) $noCell['value']) : '';
            $hasPriceCell = $priceCell !== null && ($priceCell['is_formula'] || $priceCell['is_error'] || trim((string) $priceCell['value']) !== '');

            if ($rawName === '' && $rawUnit === '' && ! $hasPriceCell) {
                continue;
            }

            if ($rawUnit === '' && preg_match('/^(sub\s*total|total|grand\s*total)\b/i', $rawName) === 1) {
                continue;
            }

            // Skip baris pemisah kategori / catatan kaki tanpa nomor, satuan, dan harga pada format bernomor (mis. PT MAS).
            if ($colMap['no'] !== null && $rawNo === '' && $rawUnit === '' && ! $hasPriceCell) {
                continue;
            }

            $dataRowCount++;
            if ($dataRowCount > self::MAX_DATA_ROWS) {
                throw ValidationException::withMessages([
                    'file' => 'Jumlah baris data melebihi batas maksimum '.self::MAX_DATA_ROWS.' baris.',
                ]);
            }

            $issues = [];
            if ($nameCell !== null && $nameCell['truncated']) {
                $issues[] = 'Nama barang terlalu panjang (maks. '.self::MAX_NAME_LENGTH.' karakter).';
            } elseif (mb_strlen($rawName) > self::MAX_NAME_LENGTH) {
                $issues[] = 'Nama barang terlalu panjang (maks. '.self::MAX_NAME_LENGTH.' karakter).';
            }

            if ($rawName === '') {
                $issues[] = 'Nama barang kosong.';
            }

            $unit = $this->normalizeUnit($rawUnit);
            if ($unit === '') {
                $issues[] = 'Satuan kosong.';
            }

            [$price, $priceIssue] = $this->parsePriceCell($priceCell);
            if ($priceIssue !== null) {
                $issues[] = $priceIssue;
            }

            $ingredientId = null;
            if ($rawName !== '') {
                [$ingredientId, $matchIssue] = $this->matchIngredient($rawName, $unit, $catalogContext);
                if ($matchIssue !== null) {
                    $issues[] = $matchIssue;
                }
            }

            $normName = CustomerItemAlias::normalize($rawName);
            $dupKey = $ingredientId !== null
                ? "ing:{$ingredientId}"
                : ($normName !== '' ? "raw:{$normName}|{$unit}" : null);

            $resultIdx = count($results);
            if ($dupKey !== null) {
                $occurrences[$dupKey][] = $resultIdx;
            }

            $results[] = [
                'row' => $entry['row'],
                'name' => $rawName,
                'unit' => $unit,
                'price' => $price,
                'ingredient_id' => $ingredientId,
                'issues' => $issues,
            ];
        }

        foreach ($occurrences as $indices) {
            if (count($indices) <= 1) {
                continue;
            }

            foreach ($indices as $idx) {
                $otherRows = [];
                foreach ($indices as $otherIdx) {
                    if ($otherIdx !== $idx) {
                        $otherRows[] = $results[$otherIdx]['row'];
                    }
                }
                $summary = implode(', ', array_slice($otherRows, 0, 5));
                if (count($otherRows) > 5) {
                    $summary .= ', ...';
                }
                $results[$idx]['issues'][] = "Duplikat dengan baris {$summary}.";
            }
        }

        return $results;
    }

    /**
     * @param  list<array{row: int, cells: array<int, array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}>}>  $sheetRows
     * @return ?array{list_idx: int, cols: array{no: ?int, name: ?int, unit: ?int, price: ?int}}
     */
    private function detectHeaderRow(array $sheetRows): ?array
    {
        $limit = min(count($sheetRows), self::MAX_HEADER_SCAN_ROWS);
        $best = null;
        $bestScore = -1;

        for ($i = 0; $i < $limit; $i++) {
            $cells = $sheetRows[$i]['cells'];
            ksort($cells);

            $cols = ['no' => null, 'name' => null, 'unit' => null, 'price' => null];
            $explicitPrice = false;
            $datePriceCols = [];

            foreach ($cells as $colIdx => $cell) {
                if ($cell['is_error']) {
                    continue;
                }

                $rawText = trim((string) $cell['value']);
                if ($rawText === '') {
                    continue;
                }

                if ($cell['is_date_style'] && is_numeric($cell['value'])) {
                    $serial = (float) $cell['value'];
                    if ($serial >= 1 && $serial <= 100000) {
                        $datePriceCols[] = $colIdx;
                    }

                    continue;
                }

                $header = strtolower(rtrim(trim((string) preg_replace('/\s+/u', ' ', $rawText)), ':'));

                if ($cols['no'] === null && preg_match('/^(no\.?|nomor|#)$/', $header) === 1) {
                    $cols['no'] = $colIdx;
                } elseif ($cols['name'] === null && preg_match('/^(nama(\s+(barang|bahan|item|produk|makanan))?|bahan(\s+(makanan|baku))?|barang|item|produk|uraian|deskripsi)$/', $header) === 1) {
                    $cols['name'] = $colIdx;
                } elseif ($cols['unit'] === null && preg_match('/^(satuan|unit|uom|kemasan|sat\.?)$/', $header) === 1) {
                    $cols['unit'] = $colIdx;
                } elseif (! $explicitPrice && preg_match('/^(harga(\s+(satuan|kontrak|jual|baru|update|periode|rp|per\s*\w+))?|price|unit\s*price|tarif|nilai|rate)(\s*\([^)]*\))?$/', $header) === 1) {
                    $cols['price'] = $colIdx;
                    $explicitPrice = true;
                } elseif ($cols['price'] === null && $this->looksLikePeriodHeader($header)) {
                    $datePriceCols[] = $colIdx;
                }
            }

            if ($cols['name'] === null) {
                continue;
            }

            if ($cols['price'] === null && $datePriceCols !== []) {
                $anchorCol = $cols['unit'] ?? $cols['name'];
                foreach ($datePriceCols as $candidateCol) {
                    if ($candidateCol > $anchorCol && ($candidateCol - $anchorCol) <= 3) {
                        $cols['price'] = $candidateCol;
                        break;
                    }
                }
            }

            if ($cols['price'] === null && $cols['unit'] === null) {
                continue;
            }

            if ($cols['price'] === null && $cols['unit'] !== null) {
                $adjacent = $cols['unit'] + 1;
                if (isset($cells[$adjacent]) && ! $cells[$adjacent]['is_error']) {
                    $adjText = strtolower(trim((string) $cells[$adjacent]['value']));
                    if ($adjText !== '' && preg_match('/^(ket|keterangan|catatan|note|notes|qty|jumlah|jml|spesifikasi)/', $adjText) !== 1) {
                        $cols['price'] = $adjacent;
                    }
                }
            }

            $score = 10
                + ($cols['unit'] !== null ? 4 : 0)
                + ($cols['price'] !== null ? 6 : 0)
                + ($explicitPrice ? 2 : 0)
                + ($cols['no'] !== null ? 1 : 0);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = ['list_idx' => $i, 'cols' => $cols];
                if ($score >= 23) {
                    return $best;
                }
            }
        }

        return $best;
    }

    private function looksLikePeriodHeader(string $header): bool
    {
        return preg_match(
            '/(januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember|january|february|march|may|june|july|august|october|december|\b(jan|feb|mar|apr|jun|jul|agu|aug|sep|sept|okt|oct|nov|des|dec)\b|\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{4}-\d{2}-\d{2})/i',
            $header,
        ) === 1;
    }

    /**
     * @param  ?array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}  $cell
     * @return array{0: float|null, 1: string|null}
     */
    private function parsePriceCell(?array $cell): array
    {
        if ($cell === null) {
            return [null, 'Harga kosong atau tidak valid.'];
        }

        if ($cell['is_error']) {
            return [null, 'Harga mengandung error formula spreadsheet.'];
        }

        if ($cell['is_formula'] && trim((string) $cell['value']) === '') {
            return [null, 'Harga berupa rumus tanpa nilai tersimpan.'];
        }

        if ($cell['is_numeric'] && is_float($cell['value'])) {
            $value = $cell['value'];
            if (! is_finite($value)) {
                return [null, 'Harga tidak valid.'];
            }
            if ($value <= 0) {
                return [null, 'Harga harus lebih dari 0.'];
            }
            if ($value > self::MAX_PRICE) {
                return [null, 'Harga melebihi batas maksimum.'];
            }
            if (abs($value - round($value, 2)) >= 0.0001) {
                $rounded = round($value, 2);

                return [$rounded > 0 ? $rounded : null, $rounded > 0 ? 'Harga dibulatkan ke 2 angka desimal; harap periksa.' : 'Harga harus lebih dari 0.'];
            }

            return [round($value, 2), null];
        }

        return $this->parseIndonesianPrice((string) $cell['value']);
    }

    /**
     * @return array{0: float|null, 1: string|null}
     */
    private function parseIndonesianPrice(string $raw): array
    {
        $clean = trim(str_replace("\u{00A0}", ' ', $raw));
        if ($clean === '' || $clean === '-' || $clean === '—') {
            return [null, 'Harga kosong atau tidak valid.'];
        }

        $isNegative = false;
        if (preg_match('/^\((.*)\)$/', $clean, $parenMatch) === 1) {
            $isNegative = true;
            $clean = trim($parenMatch[1]);
        }

        $clean = trim((string) preg_replace('/^(rp\.?|idr)\s*/i', '', $clean));
        $clean = trim((string) preg_replace('/\s+/', '', $clean));
        $clean = (string) preg_replace('/,\s*-$/', '', $clean);

        if ($clean === '' || $clean === '-' || $clean === '—') {
            return [null, 'Harga kosong atau tidak valid.'];
        }

        if (str_starts_with($clean, '-')) {
            $isNegative = true;
            $clean = substr($clean, 1);
        }

        if ($clean === '' || preg_match('/^[\d.,]+$/', $clean) !== 1) {
            return [null, 'Format harga tidak valid.'];
        }

        $hasDot = str_contains($clean, '.');
        $hasComma = str_contains($clean, ',');
        $normalized = null;

        if (! $hasDot && ! $hasComma) {
            $normalized = $clean;
        } elseif ($hasDot && $hasComma) {
            $lastDot = strrpos($clean, '.');
            $lastComma = strrpos($clean, ',');
            if ($lastComma > $lastDot) {
                if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $clean) === 1) {
                    $normalized = str_replace(',', '.', str_replace('.', '', $clean));
                }
            } elseif (preg_match('/^\d{1,3}(,\d{3})+\.\d{1,2}$/', $clean) === 1) {
                $normalized = str_replace(',', '', $clean);
            }
        } elseif ($hasDot) {
            if (substr_count($clean, '.') > 1) {
                if (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean) === 1) {
                    $normalized = str_replace('.', '', $clean);
                }
            } elseif (preg_match('/^\d{1,3}\.\d{3}$/', $clean) === 1) {
                $normalized = str_replace('.', '', $clean);
            } elseif (preg_match('/^\d+\.\d{1,2}$/', $clean) === 1) {
                $normalized = $clean;
            }
        } elseif ($hasComma) {
            if (substr_count($clean, ',') > 1) {
                if (preg_match('/^\d{1,3}(,\d{3})+$/', $clean) === 1) {
                    $normalized = str_replace(',', '', $clean);
                }
            } elseif (preg_match('/^\d{1,3},\d{3}$/', $clean) === 1) {
                $normalized = str_replace(',', '', $clean);
            } elseif (preg_match('/^\d+,\d{1,2}$/', $clean) === 1) {
                $normalized = str_replace(',', '.', $clean);
            }
        }

        if ($normalized === null || ! is_numeric($normalized)) {
            return [null, 'Format harga tidak valid atau ambigu.'];
        }

        $value = (float) $normalized;
        if ($isNegative || $value <= 0 || ! is_finite($value)) {
            return [null, 'Harga harus lebih dari 0.'];
        }

        if ($value > self::MAX_PRICE) {
            return [null, 'Harga melebihi batas maksimum.'];
        }

        return [round($value, 2), null];
    }

    /**
     * @return array{
     *     ingredients_by_id: array<int, array{id: int, unit: string}>,
     *     master_by_name: array<string, list<array{id: int, unit: string}>>,
     *     aliases_by_name: array<string, list<array{ingredient_id: int, unit_hint: string}>>
     * }
     */
    private function loadCatalogContext(int $customerId): array
    {
        /** @var Collection<int, Ingredient> $ingredients */
        $ingredients = Ingredient::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'unit']);

        $ingredientsById = [];
        $masterByName = [];

        foreach ($ingredients as $ingredient) {
            $entry = [
                'id' => (int) $ingredient->id,
                'unit' => $this->normalizeUnit($ingredient->unit),
            ];
            $ingredientsById[$entry['id']] = $entry;
            $normName = CustomerItemAlias::normalize($ingredient->name);
            $masterByName[$normName][] = $entry;
        }

        $aliases = CustomerItemAlias::query()
            ->where('customer_id', $customerId)
            ->get(['normalized_alias', 'unit_hint', 'ingredient_id']);

        $aliasesByName = [];
        foreach ($aliases as $alias) {
            $ingId = (int) $alias->ingredient_id;
            if (! isset($ingredientsById[$ingId])) {
                continue;
            }
            $aliasesByName[$alias->normalized_alias][] = [
                'ingredient_id' => $ingId,
                'unit_hint' => $this->normalizeUnit($alias->unit_hint),
            ];
        }

        return [
            'ingredients_by_id' => $ingredientsById,
            'master_by_name' => $masterByName,
            'aliases_by_name' => $aliasesByName,
        ];
    }

    /**
     * @param  array{
     *     ingredients_by_id: array<int, array{id: int, unit: string}>,
     *     master_by_name: array<string, list<array{id: int, unit: string}>>,
     *     aliases_by_name: array<string, list<array{ingredient_id: int, unit_hint: string}>>
     * }  $context
     * @return array{0: int|null, 1: string|null}
     */
    private function matchIngredient(string $rawName, string $unit, array $context): array
    {
        $normName = CustomerItemAlias::normalize($rawName);

        // Lapis 1: Alias khusus rumah sakit (customer_id terisolasi).
        $aliases = $context['aliases_by_name'][$normName] ?? [];
        if ($aliases !== []) {
            if ($unit === '') {
                return [null, null];
            }

            $exactUnitAliasIds = [];
            $genericAliasIds = [];
            foreach ($aliases as $alias) {
                if ($alias['unit_hint'] !== '') {
                    if ($alias['unit_hint'] === $unit) {
                        $exactUnitAliasIds[$alias['ingredient_id']] = true;
                    }
                } else {
                    $genericAliasIds[$alias['ingredient_id']] = true;
                }
            }

            $candidateIds = $exactUnitAliasIds !== []
                ? array_keys($exactUnitAliasIds)
                : array_keys($genericAliasIds);

            if (count($candidateIds) > 1) {
                return [null, 'Nama/alias ambigu (cocok ke lebih dari satu bahan).'];
            }

            if (count($candidateIds) === 1) {
                $target = $context['ingredients_by_id'][$candidateIds[0]];
                if ($target['unit'] === $unit) {
                    return [$target['id'], null];
                }

                return [null, "Satuan tidak cocok dengan katalog ({$target['unit']})."];
            }
        }

        // Lapis 2: Nama normalisasi persis + satuan persis pada master katalog aktif.
        $sameName = $context['master_by_name'][$normName] ?? [];
        if ($sameName === []) {
            return [null, 'Barang tidak ditemukan di katalog.'];
        }

        if ($unit === '') {
            return [null, null];
        }

        $sameUnit = array_values(array_filter(
            $sameName,
            static fn (array $item): bool => $item['unit'] === $unit,
        ));

        if (count($sameUnit) === 1) {
            return [$sameUnit[0]['id'], null];
        }

        if (count($sameUnit) > 1) {
            return [null, 'Nama dan satuan ambigu (lebih dari satu bahan aktif cocok).'];
        }

        $catalogUnits = implode(', ', array_unique(array_column($sameName, 'unit')));

        return [null, "Satuan tidak cocok dengan katalog ({$catalogUnits})."];
    }

    private function normalizeUnit(?string $unit): string
    {
        $trimmed = trim(str_replace("\u{00A0}", ' ', (string) $unit));
        if ($trimmed === '') {
            return '';
        }

        return UnitNormalizer::normalize($trimmed);
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function parseWorkbookSheets(string $workbookXml, string $relsXml): array
    {
        $workbook = $this->loadSafeSimpleXml($workbookXml);
        $rels = $this->loadSafeSimpleXml($relsXml);

        $targetsById = [];
        foreach ($rels->children() as $rel) {
            if ($rel->getName() !== 'Relationship') {
                continue;
            }
            $attrs = $rel->attributes();
            $targetMode = strtolower((string) ($attrs['TargetMode'] ?? ''));
            if ($targetMode === 'external') {
                continue;
            }
            $id = (string) ($attrs['Id'] ?? '');
            $target = (string) ($attrs['Target'] ?? '');
            if ($id !== '' && $target !== '') {
                $targetsById[$id] = $target;
            }
        }

        $nsMain = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $nsRel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        $sheetsNodes = $workbook->children($nsMain)->sheets->sheet ?? null;
        if ($sheetsNodes === null) {
            $sheetsNodes = $workbook->sheets->sheet ?? [];
        }

        $sheets = [];
        foreach ($sheetsNodes as $sheetNode) {
            $name = trim((string) ($sheetNode->attributes()['name'] ?? ''));
            $relAttrs = $sheetNode->attributes($nsRel);
            $rId = (string) ($relAttrs['id'] ?? '');
            if ($rId === '' || ! isset($targetsById[$rId])) {
                continue;
            }

            $normalizedPath = $this->normalizeWorksheetZipPath($targetsById[$rId]);
            if ($normalizedPath === null) {
                continue;
            }

            if (count($sheets) >= self::MAX_SHEETS) {
                throw ValidationException::withMessages([
                    'file' => 'Jumlah sheet melebihi batas maksimum '.self::MAX_SHEETS.' sheet.',
                ]);
            }

            $sheets[] = [
                'name' => $name !== '' ? $name : 'Sheet '.(count($sheets) + 1),
                'path' => $normalizedPath,
            ];
        }

        return $sheets;
    }

    private function normalizeWorksheetZipPath(string $target): ?string
    {
        if (str_contains($target, "\0") || str_contains($target, '\\') || str_contains($target, ':')) {
            return null;
        }

        $path = ltrim($target, '/');
        if (! str_starts_with(strtolower($path), 'xl/')) {
            $path = 'xl/'.$path;
        }

        if (str_contains($path, '..')) {
            return null;
        }

        if (preg_match('#^xl/worksheets/[^/]+\.xml$#i', $path) !== 1) {
            return null;
        }

        return $path;
    }

    /**
     * @return array<int, true>
     */
    private function parseDateStyleIndexes(string $stylesXml): array
    {
        $styles = $this->loadSafeSimpleXml($stylesXml);
        $nsMain = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $root = $styles->children($nsMain);
        if (! isset($root->cellXfs)) {
            $root = $styles;
        }

        $dateNumFmtIds = array_fill_keys(self::BUILTIN_DATE_NUM_FMTS, true);

        if (isset($root->numFmts->numFmt)) {
            foreach ($root->numFmts->numFmt as $nf) {
                $attrs = $nf->attributes();
                $id = (int) ($attrs['numFmtId'] ?? -1);
                $code = (string) ($attrs['formatCode'] ?? '');
                if ($id >= 0 && $this->isDateFormatCode($code)) {
                    $dateNumFmtIds[$id] = true;
                }
            }
        }

        $dateStyleIndexes = [];
        if (isset($root->cellXfs->xf)) {
            $idx = 0;
            foreach ($root->cellXfs->xf as $xf) {
                $numFmtId = (int) ($xf->attributes()['numFmtId'] ?? 0);
                if (isset($dateNumFmtIds[$numFmtId])) {
                    $dateStyleIndexes[$idx] = true;
                }
                $idx++;
            }
        }

        return $dateStyleIndexes;
    }

    private function isDateFormatCode(string $code): bool
    {
        $stripped = (string) preg_replace('/"[^"]*"/', ' ', $code);
        $stripped = (string) preg_replace('/\[[^\]]*\]/', ' ', $stripped);
        $stripped = (string) preg_replace('/\\\\./', ' ', $stripped);

        return preg_match('/(?<![a-z])(d+|m+|y+)(?![a-z])/i', $stripped) === 1;
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(string $xml): array
    {
        $this->assertSafeXml($xml);

        $reader = new XMLReader;
        $prevErrors = libxml_use_internal_errors(true);
        try {
            if (! $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOCDATA)) {
                throw ValidationException::withMessages([
                    'file' => 'Data teks spreadsheet (sharedStrings) tidak valid.',
                ]);
            }

            $strings = [];
            $inSi = false;
            $siDepth = -1;
            $inRPh = false;
            $rPhDepth = -1;
            $inT = false;
            $buffer = '';

            while ($reader->read()) {
                $type = $reader->nodeType;
                $name = $reader->localName;

                if ($type === XMLReader::ELEMENT) {
                    if ($name === 'si') {
                        if (count($strings) >= self::MAX_SHARED_STRINGS) {
                            throw ValidationException::withMessages([
                                'file' => 'Jumlah teks unik pada spreadsheet melebihi batas maksimum.',
                            ]);
                        }
                        if ($reader->isEmptyElement) {
                            $strings[] = '';
                        } else {
                            $inSi = true;
                            $siDepth = $reader->depth;
                            $inRPh = false;
                            $inT = false;
                            $buffer = '';
                        }
                    } elseif ($inSi && $name === 'rPh' && ! $reader->isEmptyElement) {
                        $inRPh = true;
                        $rPhDepth = $reader->depth;
                    } elseif ($inSi && ! $inRPh && $name === 't' && ! $reader->isEmptyElement) {
                        $inT = true;
                    }
                } elseif (($type === XMLReader::TEXT || $type === XMLReader::CDATA || $type === XMLReader::SIGNIFICANT_WHITESPACE) && $inT && ! $inRPh) {
                    if (strlen($buffer) < self::MAX_CELL_CHARS + 64) {
                        $buffer .= $reader->value;
                    }
                } elseif ($type === XMLReader::END_ELEMENT) {
                    if ($name === 't' && $inT) {
                        $inT = false;
                    } elseif ($name === 'rPh' && $inRPh && $reader->depth === $rPhDepth) {
                        $inRPh = false;
                    } elseif ($name === 'si' && $inSi && $reader->depth === $siDepth) {
                        $strings[] = $buffer;
                        $inSi = false;
                        $inT = false;
                        $inRPh = false;
                        $buffer = '';
                    }
                }
            }

            return $strings;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, true>  $dateStyleIndexes
     * @return list<array{row: int, cells: array<int, array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}>}>
     */
    private function parseWorksheetRows(string $xml, array $sharedStrings, array $dateStyleIndexes): array
    {
        $this->assertSafeXml($xml);

        $reader = new XMLReader;
        $prevErrors = libxml_use_internal_errors(true);
        try {
            if (! $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOCDATA)) {
                throw ValidationException::withMessages([
                    'file' => 'Data worksheet .xlsx tidak valid atau rusak.',
                ]);
            }

            $rows = [];
            $rowElements = 0;
            $rowCursor = 0;
            $inRow = false;
            $rowDepth = -1;
            $currentRowNum = 0;
            $rowCells = [];
            $colCursor = -1;

            $inCell = false;
            $cellDepth = -1;
            $skipCell = false;
            $cellColIdx = 0;
            $cellType = '';
            $cellStyleIdx = -1;
            $hasFormula = false;
            $inV = false;
            $inIs = false;
            $inRPh = false;
            $rPhDepth = -1;
            $inInlineT = false;
            $vBuffer = '';
            $inlineBuffer = '';

            while ($reader->read()) {
                $nodeType = $reader->nodeType;
                $localName = $reader->localName;

                if ($nodeType === XMLReader::ELEMENT) {
                    if ($localName === 'row') {
                        $rowElements++;
                        if ($rowElements > self::MAX_SCANNED_ROW_ELEMENTS) {
                            throw ValidationException::withMessages([
                                'file' => 'Jumlah baris worksheet melebihi batas maksimum.',
                            ]);
                        }
                        $rAttr = $reader->getAttribute('r');
                        $currentRowNum = ($rAttr !== null && ctype_digit($rAttr)) ? (int) $rAttr : ($rowCursor + 1);
                        $rowCursor = $currentRowNum;
                        if (! $reader->isEmptyElement) {
                            $inRow = true;
                            $rowDepth = $reader->depth;
                            $rowCells = [];
                            $colCursor = -1;
                        }
                    } elseif ($inRow && $localName === 'c') {
                        $ref = (string) ($reader->getAttribute('r') ?? '');
                        $colLetters = $ref !== '' ? (string) preg_replace('/[^A-Z]/', '', strtoupper($ref)) : '';
                        $cellColIdx = $colLetters !== '' ? $this->columnLettersToIndex($colLetters) : ($colCursor + 1);
                        $colCursor = $cellColIdx;
                        $skipCell = $cellColIdx >= self::MAX_SCANNED_COLUMNS;
                        if (! $reader->isEmptyElement) {
                            $inCell = true;
                            $cellDepth = $reader->depth;
                            $cellType = (string) ($reader->getAttribute('t') ?? '');
                            $sAttr = $reader->getAttribute('s');
                            $cellStyleIdx = ($sAttr !== null && ctype_digit($sAttr)) ? (int) $sAttr : -1;
                            $hasFormula = false;
                            $inV = false;
                            $inIs = false;
                            $inRPh = false;
                            $inInlineT = false;
                            $vBuffer = '';
                            $inlineBuffer = '';
                        }
                    } elseif ($inCell && ! $skipCell) {
                        if ($localName === 'f') {
                            $hasFormula = true;
                        } elseif ($localName === 'v' && ! $reader->isEmptyElement) {
                            $inV = true;
                        } elseif ($localName === 'is' && ! $reader->isEmptyElement) {
                            $inIs = true;
                        } elseif ($inIs && $localName === 'rPh' && ! $reader->isEmptyElement) {
                            $inRPh = true;
                            $rPhDepth = $reader->depth;
                        } elseif ($inIs && ! $inRPh && $localName === 't' && ! $reader->isEmptyElement) {
                            $inInlineT = true;
                        }
                    }
                } elseif ($nodeType === XMLReader::TEXT || $nodeType === XMLReader::CDATA || $nodeType === XMLReader::SIGNIFICANT_WHITESPACE) {
                    if ($inV && strlen($vBuffer) < self::MAX_CELL_CHARS + 64) {
                        $vBuffer .= $reader->value;
                    } elseif ($inInlineT && ! $inRPh && strlen($inlineBuffer) < self::MAX_CELL_CHARS + 64) {
                        $inlineBuffer .= $reader->value;
                    }
                } elseif ($nodeType === XMLReader::END_ELEMENT) {
                    if ($inCell) {
                        if ($localName === 'v' && $inV) {
                            $inV = false;
                        } elseif ($localName === 't' && $inInlineT) {
                            $inInlineT = false;
                        } elseif ($localName === 'rPh' && $inRPh && $reader->depth === $rPhDepth) {
                            $inRPh = false;
                        } elseif ($localName === 'is' && $inIs) {
                            $inIs = false;
                        } elseif ($localName === 'c' && $reader->depth === $cellDepth) {
                            if (! $skipCell) {
                                $resolved = $this->resolveXlsxCell($cellType, $cellStyleIdx, $hasFormula, $vBuffer, $inlineBuffer, $sharedStrings, $dateStyleIndexes);
                                if ($resolved !== null) {
                                    $rowCells[$cellColIdx] = $resolved;
                                }
                            }
                            $inCell = false;
                            $skipCell = false;
                        }
                    } elseif ($inRow && $localName === 'row' && $reader->depth === $rowDepth) {
                        if ($rowCells !== []) {
                            if (count($rows) >= self::MAX_NON_EMPTY_ROWS) {
                                throw ValidationException::withMessages([
                                    'file' => 'Jumlah baris berisi pada worksheet melebihi batas maksimum '.self::MAX_NON_EMPTY_ROWS.' baris.',
                                ]);
                            }
                            $rows[] = ['row' => $currentRowNum, 'cells' => $rowCells];
                        }
                        $inRow = false;
                        $rowCells = [];
                    }
                }
            }

            return $rows;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, true>  $dateStyleIndexes
     * @return ?array{value: string|float, is_numeric: bool, is_formula: bool, is_error: bool, is_date_style: bool, truncated: bool}
     */
    private function resolveXlsxCell(
        string $cellType,
        int $cellStyleIdx,
        bool $hasFormula,
        string $vBuffer,
        string $inlineBuffer,
        array $sharedStrings,
        array $dateStyleIndexes,
    ): ?array {
        $isDateStyle = isset($dateStyleIndexes[$cellStyleIdx]);

        if ($cellType === 'e') {
            return [
                'value' => trim($vBuffer),
                'is_numeric' => false,
                'is_formula' => $hasFormula,
                'is_error' => true,
                'is_date_style' => false,
                'truncated' => false,
            ];
        }

        if ($cellType === 's') {
            $idxRaw = trim($vBuffer);
            $raw = (ctype_digit($idxRaw) && isset($sharedStrings[(int) $idxRaw])) ? $sharedStrings[(int) $idxRaw] : '';
            [$clean, $truncated] = $this->sanitizeCellString($raw);
            if ($clean === '' && ! $hasFormula) {
                return null;
            }

            return [
                'value' => $clean,
                'is_numeric' => false,
                'is_formula' => $hasFormula,
                'is_error' => false,
                'is_date_style' => false,
                'truncated' => $truncated,
            ];
        }

        if ($cellType === 'inlineStr') {
            [$clean, $truncated] = $this->sanitizeCellString($inlineBuffer);
            if ($clean === '' && ! $hasFormula) {
                return null;
            }

            return [
                'value' => $clean,
                'is_numeric' => false,
                'is_formula' => $hasFormula,
                'is_error' => false,
                'is_date_style' => false,
                'truncated' => $truncated,
            ];
        }

        if ($cellType === 'str') {
            [$clean, $truncated] = $this->sanitizeCellString($vBuffer);
            if ($clean === '' && ! $hasFormula) {
                return null;
            }

            return [
                'value' => $clean,
                'is_numeric' => false,
                'is_formula' => $hasFormula,
                'is_error' => false,
                'is_date_style' => false,
                'truncated' => $truncated,
            ];
        }

        if ($cellType === 'b') {
            return [
                'value' => trim($vBuffer) === '1' ? 'TRUE' : 'FALSE',
                'is_numeric' => false,
                'is_formula' => $hasFormula,
                'is_error' => false,
                'is_date_style' => false,
                'truncated' => false,
            ];
        }

        $trimmed = trim($vBuffer);
        if ($trimmed === '' && ! $hasFormula) {
            return null;
        }

        if ($trimmed !== '' && is_numeric($trimmed)) {
            return [
                'value' => (float) $trimmed,
                'is_numeric' => true,
                'is_formula' => $hasFormula,
                'is_error' => false,
                'is_date_style' => $isDateStyle,
                'truncated' => false,
            ];
        }

        [$clean, $truncated] = $this->sanitizeCellString($trimmed);

        return [
            'value' => $clean,
            'is_numeric' => false,
            'is_formula' => $hasFormula,
            'is_error' => false,
            'is_date_style' => $isDateStyle,
            'truncated' => $truncated,
        ];
    }

    private function readZipEntryBounded(
        ZipArchive $zip,
        string $entryName,
        int $maxBytes,
        int &$totalBytesRead,
        bool $required,
    ): string {
        $stat = $zip->statName($entryName);
        if ($stat === false) {
            if ($required) {
                throw ValidationException::withMessages([
                    'file' => 'Struktur berkas .xlsx tidak lengkap.',
                ]);
            }

            return '';
        }

        $declaredSize = (int) ($stat['size'] ?? 0);
        $compressedSize = max(1, (int) ($stat['comp_size'] ?? 0));
        if ($declaredSize > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => 'Isi berkas .xlsx melebihi batas ukuran yang diizinkan.',
            ]);
        }

        if ($declaredSize > 512 * 1024 && ($declaredSize / $compressedSize) > 100) {
            throw ValidationException::withMessages([
                'file' => 'Berkas .xlsx ditolak karena rasio kompresi tidak wajar.',
            ]);
        }

        $stream = $zip->getStream($entryName);
        if ($stream === false) {
            throw ValidationException::withMessages([
                'file' => 'Isi berkas .xlsx tidak dapat dibaca.',
            ]);
        }

        $buffer = '';
        $entryBytes = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    throw ValidationException::withMessages([
                        'file' => 'Gagal membaca isi berkas .xlsx.',
                    ]);
                }
                $len = strlen($chunk);
                $entryBytes += $len;
                $totalBytesRead += $len;

                if ($entryBytes > $maxBytes || $totalBytesRead > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                    throw ValidationException::withMessages([
                        'file' => 'Ukuran hasil ekstraksi berkas .xlsx melebihi batas keamanan.',
                    ]);
                }

                $buffer .= $chunk;
            }
        } finally {
            fclose($stream);
        }

        return $buffer;
    }

    private function loadSafeSimpleXml(string $xml): SimpleXMLElement
    {
        $this->assertSafeXml($xml);

        $prevErrors = libxml_use_internal_errors(true);
        try {
            $parsed = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($parsed === false) {
                throw ValidationException::withMessages([
                    'file' => 'Metadata berkas .xlsx tidak valid atau rusak.',
                ]);
            }

            return $parsed;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }
    }

    private function assertSafeXml(string $xml): void
    {
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            throw ValidationException::withMessages([
                'file' => 'Berkas .xlsx mengandung deklarasi XML yang tidak diizinkan.',
            ]);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function detectCsvDelimiter($handle): string
    {
        $counts = [';' => 0, ',' => 0, "\t" => 0];
        $sampled = 0;

        while ($sampled < self::MAX_HEADER_SCAN_ROWS && ($line = fgets($handle)) !== false) {
            $cleanLine = (string) preg_replace('/^\xEF\xBB\xBF/', '', $line);
            if (trim($cleanLine) === '') {
                continue;
            }
            $sampled++;

            foreach ([';', ',', "\t"] as $delim) {
                $counts[$delim] += substr_count($cleanLine, $delim);
                $cells = str_getcsv($cleanLine, $delim, '"', '');
                $hasName = false;
                $hasUnitOrPrice = false;
                foreach ($cells as $cell) {
                    $h = strtolower(trim((string) $cell));
                    if (preg_match('/^(nama(\s+(barang|bahan|item|produk|makanan))?|bahan(\s+(makanan|baku))?|barang|item|produk|uraian|deskripsi)$/', $h) === 1) {
                        $hasName = true;
                    } elseif (preg_match('/^(satuan|unit|uom|kemasan|sat\.?|harga|price|tarif)/', $h) === 1) {
                        $hasUnitOrPrice = true;
                    }
                }
                if ($hasName && $hasUnitOrPrice) {
                    return $delim;
                }
            }
        }

        arsort($counts);

        return (string) (array_key_first($counts) ?? ';');
    }

    /**
     * @param  resource  $handle
     */
    private function hasUnclosedCsvQuote($handle, string $delimiter): bool
    {
        $inQuotes = false;
        $pendingQuote = false;
        $atFieldStart = true;

        while (($line = fgets($handle)) !== false) {
            $cleanLine = str_replace("\xEF\xBB\xBF", '', $line);
            $len = strlen($cleanLine);

            for ($i = 0; $i < $len; $i++) {
                $ch = $cleanLine[$i];

                if ($pendingQuote) {
                    if ($ch === '"') {
                        $pendingQuote = false;

                        continue;
                    }
                    $pendingQuote = false;
                    $inQuotes = false;
                }

                if ($inQuotes) {
                    if ($ch === '"') {
                        $pendingQuote = true;
                    }
                } elseif ($ch === '"') {
                    if ($atFieldStart) {
                        $inQuotes = true;
                        $atFieldStart = false;
                    }
                } elseif ($ch === $delimiter || $ch === "\n" || $ch === "\r") {
                    $atFieldStart = true;
                } elseif ($ch !== ' ' && $ch !== "\t") {
                    $atFieldStart = false;
                }
            }
        }

        return $inQuotes && ! $pendingQuote;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
            if ($index > self::MAX_SCANNED_COLUMNS + 1) {
                return self::MAX_SCANNED_COLUMNS;
            }
        }

        return max(0, $index - 1);
    }

    private function readFilePrefix(string $path, int $length): string
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }
        try {
            $bytes = fread($handle, $length);

            return is_string($bytes) ? $bytes : '';
        } finally {
            fclose($handle);
        }
    }

    private function ensureUtf8(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        return (string) mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function sanitizeCellString(string $raw): array
    {
        $collapsed = trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $raw)));
        if (mb_strlen($collapsed) > self::MAX_CELL_CHARS) {
            return [mb_substr($collapsed, 0, self::MAX_CELL_CHARS), true];
        }

        return [$collapsed, false];
    }
}
