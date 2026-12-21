<?php

namespace App\Services\PtMas;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

class RustCsvOrderParser
{
    /**
     * Adapter opt-in untuk CLI parser CSV PO berbasis Rust.
     * Mengembalikan null bila gagal agar caller fallback aman ke SpreadsheetOrderParser.
     *
     * @return ?array{
     *     external_po_number: ?string,
     *     order_date: ?string,
     *     delivery_date: ?string,
     *     customer_name: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }
     */
    public function parse(string $filePath): ?array
    {
        if (! is_file($filePath)) {
            return null;
        }

        $maxBytes = (int) config('services.ptmas.rust_csv_max_bytes', 5 * 1024 * 1024);
        $size = @filesize($filePath);
        if ($size === false || $size > $maxBytes) {
            Log::warning('Rust CSV parser fallback ke PHP karena ukuran file tidak valid atau melewati batas.', [
                'max_bytes' => $maxBytes,
            ]);

            return null;
        }

        $binaryPath = trim((string) config('services.ptmas.rust_csv_parser_bin', ''));
        if ($binaryPath === '' || ! is_file($binaryPath)) {
            return null;
        }

        try {
            $result = Process::timeout(5)->run([$binaryPath, $filePath]);
        } catch (Throwable $e) {
            Log::warning('Rust CSV parser fallback ke PHP karena proses gagal dijalankan.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (! $result->successful()) {
            Log::warning('Rust CSV parser fallback ke PHP.', [
                'exit_code' => $result->exitCode(),
                'error' => trim($result->errorOutput()),
            ]);

            return null;
        }

        $decoded = json_decode($result->output(), true);
        if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items']) || ! array_is_list($decoded['items'])) {
            Log::warning('Rust CSV parser fallback ke PHP karena output JSON tidak sesuai skema.');

            return null;
        }

        $items = [];
        foreach ($decoded['items'] as $row) {
            if (! is_array($row) || ! isset($row['raw_name'], $row['quantity'], $row['unit']) || ! is_string($row['raw_name']) || ! is_numeric($row['quantity']) || ! is_string($row['unit'])) {
                Log::warning('Rust CSV parser fallback ke PHP karena item JSON tidak valid.');

                return null;
            }

            $rawPrice = $row['po_unit_price'] ?? null;
            $rawNotes = $row['notes'] ?? null;

            $items[] = [
                'raw_name' => $row['raw_name'],
                'quantity' => round((float) $row['quantity'], 3),
                'unit' => $row['unit'],
                'po_unit_price' => is_numeric($rawPrice) && (float) $rawPrice > 0 ? round((float) $rawPrice, 2) : null,
                'notes' => is_string($rawNotes) && $rawNotes !== '' ? $rawNotes : null,
            ];
        }

        $headerLines = is_array($decoded['header_lines'] ?? null)
            ? array_values(array_filter($decoded['header_lines'], 'is_string'))
            : [];
        $warnings = is_array($decoded['warnings'] ?? null)
            ? array_values(array_filter($decoded['warnings'], 'is_string'))
            : [];
        $externalPo = isset($decoded['external_po_number']) && is_string($decoded['external_po_number'])
            ? $decoded['external_po_number']
            : null;

        return [
            'external_po_number' => $externalPo,
            ...LocalTextOrderParser::headerFields(implode("\n", $headerLines)),
            'items' => $items,
            'parser_engine' => 'rust_csv',
            'warnings' => $warnings,
        ];
    }
}
