<?php

namespace App\Services\PtMas;

use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiOrderParser
{
    private ?string $lastError = null;

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Ekstrak PO PDF / Foto / Teks WA ke JSON terstruktur menggunakan Gemini Flash API.
     * Mengembalikan null jika GEMINI_API_KEY kosong atau request gagal agar pemanggil jatuh ke fallback aman.
     *
     * @return array{
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }|null
     */
    public function parse(string $sourceType, ?string $filePath, ?string $rawText, ?string $mimeType): ?array
    {
        $this->lastError = null;
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $configuredModel = trim((string) config('services.gemini.model', 'gemini-flash-lite-latest'));
        $modelsToTry = array_values(array_unique(array_filter([
            $configuredModel !== '' ? $configuredModel : 'gemini-flash-lite-latest',
            'gemini-flash-lite-latest',
            'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite',
            'gemini-flash-latest',
        ])));

        $prompt = implode("\n", [
            'Anda adalah asisten ekstraksi Purchase Order (PO) bahan makanan rumah sakit di Indonesia untuk PT MAS.',
            'Ekstrak daftar barang yang dipesan dari dokumen/teks berikut ke JSON valid dengan struktur EXACT:',
            '{"external_po_number": string|null, "delivery_date": "YYYY-MM-DD"|null, "items": [{"raw_name": string, "quantity": number, "unit": string, "po_unit_price": number|null, "notes": string|null}]}',
            'Aturan: quantity boleh desimal (misal 3.5); unit gunakan bentuk singkat standar (kg, ikat, pack, pcs, btl, liter, dus, kaleng, sisir); jangan mengarang item yang tidak ada.',
        ]);

        $parts = [['text' => $prompt]];

        if ($filePath !== null && is_file($filePath)) {
            $bytes = @file_get_contents($filePath);
            if (is_string($bytes) && $bytes !== '') {
                $resolvedMime = $mimeType ?: (mime_content_type($filePath) ?: 'application/octet-stream');
                $parts[] = [
                    'inlineData' => [
                        'mimeType' => $resolvedMime,
                        'data' => base64_encode($bytes),
                    ],
                ];
            }
        }

        if ($rawText !== null && trim($rawText) !== '') {
            $parts[] = ['text' => "Isi pesan/PO:\n".$rawText];
        }

        if (count($parts) === 1) {
            return null;
        }

        $response = null;
        $lastExceptionMessage = null;

        foreach ($modelsToTry as $model) {
            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

            try {
                $candidate = Http::timeout(25)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->acceptJson()
                    ->post($endpoint, [
                        'contents' => [['role' => 'user', 'parts' => $parts]],
                        'generationConfig' => [
                            'temperature' => 0.1,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);
            } catch (Throwable $e) {
                $lastExceptionMessage = $e->getMessage();

                continue;
            }

            $response = $candidate;

            if ($candidate->successful()) {
                break;
            }

            // Failover ke model berikutnya bila model tidak tersedia / overload / rate-limited.
            if (! in_array($candidate->status(), [404, 429, 500, 502, 503, 504], true)) {
                break;
            }
        }

        if ($response === null || ! $response->successful()) {
            if ($response === null && $lastExceptionMessage !== null) {
                $this->lastError = 'Gagal menghubungi Gemini API: '.$lastExceptionMessage;

                return null;
            }

            $status = $response?->status() ?? 0;
            $errMsg = (string) data_get($response?->json(), 'error.message', 'HTTP '.$status);
            $this->lastError = "Gemini API mengembalikan error ({$status}): {$errMsg}";

            return null;
        }

        try {
            $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
            if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $m)) {
                $text = $m[1];
            }
            $decoded = json_decode($text, true);
            if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
                $this->lastError = 'Respons Gemini tidak berisi daftar item JSON yang valid.';

                return null;
            }

            $items = [];
            foreach ($decoded['items'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['raw_name'] ?? ''));
                $qty = (float) ($row['quantity'] ?? 0);
                if ($name === '' || $qty <= 0) {
                    continue;
                }
                $poPrice = isset($row['po_unit_price']) && is_numeric($row['po_unit_price'])
                    ? round((float) $row['po_unit_price'], 2)
                    : null;

                $items[] = [
                    'raw_name' => $name,
                    'quantity' => round($qty, 3),
                    'unit' => UnitNormalizer::normalize((string) ($row['unit'] ?? 'pcs')),
                    'po_unit_price' => $poPrice !== null && $poPrice > 0 ? $poPrice : null,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                ];
            }

            $validDeliveryDate = null;
            if (isset($decoded['delivery_date']) && is_string($decoded['delivery_date'])) {
                $candidate = trim($decoded['delivery_date']);
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $candidate, $dm) && checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) {
                    $validDeliveryDate = $candidate;
                }
            }

            return [
                'external_po_number' => isset($decoded['external_po_number']) && is_string($decoded['external_po_number']) ? trim($decoded['external_po_number']) : null,
                'delivery_date' => $validDeliveryDate,
                'items' => $items,
                'parser_engine' => 'gemini_flash',
                'warnings' => [],
            ];
        } catch (Throwable $e) {
            $this->lastError = 'Gagal menghubungi Gemini API: '.$e->getMessage();

            return null;
        }
    }
}
