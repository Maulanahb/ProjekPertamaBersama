<?php

namespace App\Services\PtMas;

use ZipArchive;

class SpreadsheetOrderParser
{
    /**
     * @return array{
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }
     */
    public function parse(string $filePath, string $sourceType = 'excel'): array
    {
        $csvWarning = null;
        if (strtolower($sourceType) === 'csv' || str_ends_with(strtolower($filePath), '.csv')) {
            ['rows' => $rows, 'warning' => $csvWarning] = $this->readCsvRows($filePath);
        } else {
            $rows = $this->readXlsxRows($filePath);
        }

        if ($rows === []) {
            return [
                'external_po_number' => null,
                'delivery_date' => null,
                'items' => [],
                'parser_engine' => 'local_spreadsheet',
                'warnings' => [$csvWarning ?? 'Berkas spreadsheet kosong atau tidak dapat dibaca.'],
            ];
        }

        $headerIdx = null;
        $colMap = ['name' => null, 'qty' => null, 'unit' => null, 'price' => null, 'notes' => null];
        $externalPo = null;
        $headerLines = [];

        foreach ($rows as $idx => $row) {
            $joined = implode(' ', array_map(static fn ($v): string => trim((string) $v), $row));
            if ($externalPo === null && preg_match('/\b(PO[\/\-][A-Z0-9\/\-]+)\b/i', $joined, $m)) {
                $externalPo = strtoupper($m[1]);
            }
            $headerLines[] = $joined;

            $detected = $this->detectColumns($row);
            if ($detected['name'] !== null && $detected['qty'] !== null) {
                $headerIdx = $idx;
                $colMap = $detected;
                break;
            }
        }

        // Fallback kolom standar jika tanpa baris header: col 0 = nama, col 1 = qty, col 2 = satuan
        if ($headerIdx === null) {
            $headerIdx = -1;
            $headerLines = [];
            $externalPo = null;
            $colMap = ['name' => 0, 'qty' => 1, 'unit' => 2, 'price' => 3, 'notes' => 4];
        }

        $items = [];
        $warnings = [];
        for ($i = $headerIdx + 1, $len = count($rows); $i < $len; $i++) {
            $row = $rows[$i];
            $rawName = trim((string) ($row[$colMap['name']] ?? ''));
            $rawQty = $row[$colMap['qty']] ?? '';

            if (($rawName === '' && $rawQty === '') || preg_match('/^(sub\s*total|total|grand total)\b/i', $rawName)) {
                continue;
            }

            if ($rawQty === '') {
                $qty = 0.0;
            } else {
                $parsedQty = $this->parseNumber($rawQty);
                if ($parsedQty === null || $parsedQty < 0) {
                    $qty = 0.0;
                    $lineNo = $i - $headerIdx;
                    $warnings[] = "Baris {$lineNo}: jumlah tidak valid; diatur ke 0 untuk ditinjau.";
                } else {
                    $qty = $parsedQty;
                }
            }
            $rawUnit = $colMap['unit'] !== null ? trim((string) ($row[$colMap['unit']] ?? '')) : '';
            $unit = $rawUnit === '' ? '' : UnitNormalizer::normalize($rawUnit);

            $price = $colMap['price'] !== null
                ? $this->parseNumber($row[$colMap['price']] ?? '')
                : null;

            $notes = $colMap['notes'] !== null
                ? trim((string) ($row[$colMap['notes']] ?? ''))
                : '';

            $items[] = [
                'raw_name' => preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', $rawName)) ?? $rawName,
                'quantity' => round($qty, 3),
                'unit' => $unit,
                'po_unit_price' => $price !== null && $price > 0 ? round($price, 2) : null,
                'notes' => $notes !== '' ? $notes : null,
            ];
        }

        if ($items === []) {
            $warnings[] = 'Tidak ditemukan baris item dengan kolom nama & qty yang valid.';
        }

        return [
            'external_po_number' => $externalPo,
            ...LocalTextOrderParser::headerFields(implode("\n", $headerLines)),
            'items' => $items,
            'parser_engine' => 'local_spreadsheet',
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{rows: list<list<string>>, warning: ?string}
     */
    private function readCsvRows(string $filePath): array
    {
        $handle = @fopen($filePath, 'r');
        if ($handle === false) {
            return ['rows' => [], 'warning' => null];
        }

        $delimiter = $this->detectCsvDelimiter($handle);
        rewind($handle);

        if ($this->hasUnclosedQuote($handle, $delimiter)) {
            fclose($handle);

            return [
                'rows' => [],
                'warning' => 'Format CSV tidak valid: tanda kutip tidak tertutup. Periksa berkas atau tambahkan item secara manual.',
            ];
        }
        rewind($handle);

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $cleaned = array_map(
                static fn (?string $cell): string => trim(str_replace("\xEF\xBB\xBF", '', (string) $cell)),
                $data,
            );
            if (implode('', $cleaned) !== '') {
                $rows[] = $cleaned;
            }
        }
        fclose($handle);

        return ['rows' => $rows, 'warning' => null];
    }

    /**
     * @param  resource  $handle
     */
    private function hasUnclosedQuote($handle, string $delimiter): bool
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

    /**
     * @param  resource  $handle
     */
    private function detectCsvDelimiter($handle): string
    {
        $totalSemi = 0;
        $totalComma = 0;
        $sampled = 0;

        while ($sampled < 20 && ($line = fgets($handle)) !== false) {
            $cleanLine = str_replace("\xEF\xBB\xBF", '', $line);
            if (trim($cleanLine) === '') {
                continue;
            }

            $sampled++;
            $semi = substr_count($cleanLine, ';');
            $comma = substr_count($cleanLine, ',');
            $totalSemi += $semi;
            $totalComma += $comma;

            $candidates = $semi > $comma ? [';', ','] : [',', ';'];
            foreach ($candidates as $delimiter) {
                $cells = array_map(static fn (?string $cell): string => trim((string) $cell), str_getcsv($cleanLine, $delimiter, '"', ''));
                $detected = $this->detectColumns($cells);
                if ($detected['name'] !== null && $detected['qty'] !== null) {
                    return $delimiter;
                }
            }
        }

        return $totalSemi > $totalComma ? ';' : ',';
    }

    /**
     * Pembaca .xlsx murni PHP menggunakan ZipArchive + SimpleXML tanpa dependensi eksternal.
     *
     * @return list<list<string|float>>
     */
    private function readXlsxRows(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return [];
        }

        $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($ssXml) && $ssXml !== '') {
            $xml = @simplexml_load_string($ssXml);
            if ($xml !== false) {
                if (in_array($namespace, $xml->getDocNamespaces(), true)) {
                    $xml = $xml->children($namespace);
                }
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (! is_string($sheetXml) || $sheetXml === '') {
            return [];
        }

        $sheet = @simplexml_load_string($sheetXml);
        if ($sheet !== false && in_array($namespace, $sheet->getDocNamespaces(), true)) {
            $sheet = $sheet->children($namespace);
        }
        if ($sheet === false || ! isset($sheet->sheetData)) {
            return [];
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $rowNode) {
            $rowArray = [];
            $maxCol = 0;
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell->attributes()['r'];
                $colLetters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? '';
                $colIdx = $this->columnLettersToIndex($colLetters);
                $maxCol = max($maxCol, $colIdx);

                $type = (string) $cell->attributes()['t'];
                if ($type === 's') {
                    $idx = (int) $cell->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cell->is->t ?? '');
                } else {
                    $val = (string) ($cell->v ?? '');
                }

                $rowArray[$colIdx] = ($type === '' || $type === 'n') && is_numeric($val)
                    ? (float) $val
                    : trim($val);
            }

            if ($rowArray !== []) {
                $normalized = [];
                for ($c = 0; $c <= $maxCol; $c++) {
                    $normalized[] = $rowArray[$c] ?? '';
                }
                if (implode('', $normalized) !== '') {
                    $rows[] = $normalized;
                }
            }
        }

        return $rows;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  list<string|float>  $row
     * @return array{name: ?int, qty: ?int, unit: ?int, price: ?int, notes: ?int}
     */
    private function detectColumns(array $row): array
    {
        $map = ['name' => null, 'qty' => null, 'unit' => null, 'price' => null, 'notes' => null];
        foreach ($row as $idx => $cell) {
            $h = strtolower(trim((string) $cell));
            if ($h === '') {
                continue;
            }
            if ($map['name'] === null && preg_match('/^(item|nama|nama barang|barang|produk|bahan|uraian|deskripsi)/', $h)) {
                $map['name'] = $idx;
            } elseif ($map['qty'] === null && preg_match('/^(qty|jumlah|jml|volume|vol|pesanan|order|kuantitas)/', $h)) {
                $map['qty'] = $idx;
            } elseif ($map['unit'] === null && preg_match('/^(satuan|unit|uom|kemasan)/', $h)) {
                $map['unit'] = $idx;
            } elseif ($map['price'] === null && preg_match('/^(harga|price|harga satuan|harga po|tarif)/', $h)) {
                $map['price'] = $idx;
            } elseif ($map['notes'] === null && preg_match('/^(catatan|ket|keterangan|note|notes|spesifikasi)/', $h)) {
                $map['notes'] = $idx;
            }
        }

        return $map;
    }

    private function parseNumber(string|float $raw): ?float
    {
        if (is_float($raw)) {
            return is_finite($raw) ? $raw : null;
        }

        $clean = trim(str_replace(['Rp', 'rp', 'IDR', ' '], '', $raw));
        if ($clean === '') {
            return null;
        }
        // Tangani format Indonesia seperti 16.500 atau 3,5
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean)) {
            $clean = str_replace('.', '', $clean);
        } elseif (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }
}
