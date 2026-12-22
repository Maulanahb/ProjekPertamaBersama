<?php

namespace App\Services\PtMas;

class OrderIntakeParserService
{
    public function __construct(
        private readonly SpreadsheetOrderParser $spreadsheetParser,
        private readonly LocalTextOrderParser $localTextParser,
        private readonly GeminiOrderParser $geminiParser,
        private readonly RustCsvOrderParser $rustCsvParser,
    ) {}

    /**
     * Router strategi penyeragam 4 format (Excel/CSV, Teks WA, PDF, Foto/Gambar) -> 1 skema JSON standar.
     *
     * @return array{
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }
     */
    public function parse(string $sourceType, ?string $filePath, ?string $rawText, ?string $mimeType = null): array
    {
        $type = strtolower(trim($sourceType));
        if ($type === 'manual') {
            return ['external_po_number' => null, 'delivery_date' => null, 'items' => [], 'parser_engine' => 'manual', 'warnings' => []];
        }

        // Jalur 1: Excel & CSV -> selalu pakai parser lokal (gratis & <1 detik); CSV dapat memakai sidecar Rust opt-in
        if (in_array($type, ['excel', 'csv'], true) && $filePath !== null && is_file($filePath)) {
            if ($type === 'csv' && config('services.ptmas.csv_engine') === 'rust') {
                $rustResult = $this->rustCsvParser->parse($filePath);
                if ($rustResult !== null) {
                    return $rustResult;
                }
            }

            return $this->spreadsheetParser->parse($filePath, $type);
        }

        // Jalur 2: PDF, Foto/Gambar, atau Teks WA -> coba Gemini Flash bila API key aktif
        if (in_array($type, ['pdf', 'image', 'text'], true)) {
            $aiResult = $this->geminiParser->parse($type, $filePath, $rawText, $mimeType);
            if ($aiResult !== null && $aiResult['items'] !== []) {
                return $aiResult;
            }
        }

        // Fallback aman (offline / tanpa GEMINI_API_KEY)
        if ($rawText !== null && trim($rawText) !== '') {
            return $this->localTextParser->parse($rawText);
        }

        // Fallback ringan: jika PDF berisi teks mentah dapat dibaca sebagian
        if ($type === 'pdf' && $filePath !== null && is_file($filePath)) {
            $rawPdf = @file_get_contents($filePath);
            if (is_string($rawPdf) && preg_match_all('/\(([^\(\)]{3,120})\)/', $rawPdf, $matches)) {
                $extracted = implode("\n", $matches[1]);
                $fallback = $this->localTextParser->parse($extracted);
                if ($fallback['items'] !== []) {
                    $fallback['parser_engine'] = 'local_pdf_fallback';

                    return $fallback;
                }
            }
        }

        $provider = GeminiOrderParser::activeProvider();
        $hasAiKey = GeminiOrderParser::isConfigured();
        $providerLabel = match ($provider) {
            'orcarouter' => 'OrcaRouter',
            'gemini' => 'Gemini',
            default => "Provider AI ({$provider})",
        };
        $envKeyName = $provider === 'orcarouter' ? 'ORCAROUTER_API_KEY' : 'GEMINI_API_KEY';
        $geminiErr = $this->geminiParser->lastError();
        $warningMessage = ! in_array($provider, ['gemini', 'orcarouter'], true)
            ? ($geminiErr ?? "Provider AI '{$provider}' tidak didukung — dokumen tetap tersimpan untuk preview split-screen dan pengisian manual.")
            : (! $hasAiKey
                ? "{$envKeyName} belum aktif di .env — dokumen PDF/gambar tetap tersimpan untuk preview split-screen; aktifkan konfigurasi {$providerLabel} untuk ekstraksi otomatis penuh."
                : ($geminiErr !== null
                    ? "Ekstraksi otomatis {$providerLabel} gagal ({$geminiErr}) — dokumen tetap tersimpan untuk preview split-screen dan pengisian manual."
                    : "{$providerLabel} tidak mendeteksi baris barang pada dokumen ini — silakan lengkapi tabel secara manual sambil melihat dokumen asli di kiri."));

        return [
            'external_po_number' => null,
            'delivery_date' => null,
            'items' => [],
            'parser_engine' => 'manual_review_fallback',
            'warnings' => [$warningMessage],
        ];
    }

    public function computeHash(?string $filePath, ?string $rawText): string
    {
        if ($filePath !== null && is_file($filePath)) {
            return (string) hash_file('sha256', $filePath);
        }

        return hash('sha256', trim((string) $rawText));
    }
}
