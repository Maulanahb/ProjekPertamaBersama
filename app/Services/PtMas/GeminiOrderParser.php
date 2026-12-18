<?php

namespace App\Services\PtMas;

use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiOrderParser
{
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
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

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

        try {
            $response = Http::timeout(25)
                ->acceptJson()
                ->post($endpoint, [
                    'contents' => [['parts' => $parts]],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = json_decode($text, true);
            if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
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
        } catch (Throwable) {
            return null;
        }
    }
}
