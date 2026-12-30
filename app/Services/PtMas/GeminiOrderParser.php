<?php

namespace App\Services\PtMas;

use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiOrderParser
{
    public const DEFAULT_ORCAROUTER_BASE_URL = 'https://api.orcarouter.ai/v1';

    public const DEFAULT_ORCAROUTER_MODEL = 'deepseek/deepseek-v4.1-flash-1214-free';

    private ?string $lastError = null;

    private bool $geminiRetryableFailure = false;

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public static function activeProvider(): string
    {
        $provider = strtolower(trim((string) config('services.ai.provider', 'gemini')));

        return $provider === '' ? 'gemini' : $provider;
    }

    private static function isGeminiConfigured(): bool
    {
        return trim((string) config('services.gemini.api_key', '')) !== '';
    }

    private static function isOrcaRouterConfigured(): bool
    {
        return trim((string) config('services.orcarouter.api_key', '')) !== ''
            && self::hasValidHttpsBaseUrl((string) config('services.orcarouter.base_url', ''));
    }

    public static function isConfigured(): bool
    {
        return match (self::activeProvider()) {
            'gemini' => self::isGeminiConfigured() || self::isOrcaRouterConfigured(),
            'orcarouter' => self::isOrcaRouterConfigured(),
            default => false,
        };
    }

    private static function hasValidHttpsBaseUrl(string $rawBaseUrl): bool
    {
        $baseUrl = rtrim(trim($rawBaseUrl), '/');
        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($baseUrl);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && ! empty($parts['host'])
            && empty($parts['user'])
            && empty($parts['pass'])
            && empty($parts['query'])
            && empty($parts['fragment']);
    }

    /**
     * Ekstrak PO PDF / Foto / Teks WA ke JSON terstruktur menggunakan provider AI aktif (Gemini atau OrcaRouter).
     * Mengembalikan null jika API key kosong, konfigurasi tidak valid, atau request gagal agar pemanggil jatuh ke fallback aman.
     *
     * @return array{
     *     customer_name: ?string,
     *     order_date: ?string,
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
        $this->geminiRetryableFailure = false;
        if ($sourceType === 'text' && $rawText !== null && preg_match('/\d[oil]+\s*[a-z]/i', $rawText)) {
            $local = (new LocalTextOrderParser)->parse($rawText);
            if ($local['items'] !== [] && $local['warnings'] !== []) {
                return $local;
            }
        }
        $provider = self::activeProvider();

        if ($provider === 'orcarouter') {
            return $this->parseWithOrcaRouter($filePath, $rawText, $mimeType);
        }

        if ($provider !== 'gemini') {
            $this->lastError = "Provider AI '{$provider}' tidak didukung (gunakan gemini atau orcarouter).";

            return null;
        }

        $result = $this->parseWithGemini($filePath, $rawText, $mimeType);
        if ($result !== null || ! $this->geminiRetryableFailure || ! self::isOrcaRouterConfigured()) {
            return $result;
        }

        $geminiError = $this->lastError;
        if (! $this->supportsOrcaRouterFallback($sourceType, $filePath, $mimeType)) {
            $note = 'OrcaRouter tidak mendukung fallback untuk PDF biner.';
            $this->lastError = $geminiError !== null ? "{$geminiError} ({$note})" : $note;

            return null;
        }

        $fallback = $this->parseWithOrcaRouter($filePath, $rawText, $mimeType);
        if ($fallback !== null) {
            $fallback['warnings'][] = $geminiError !== null
                ? 'Gemini sedang terbatas/gagal; ekstraksi dialihkan otomatis ke OrcaRouter.'
                : 'GEMINI_API_KEY belum aktif; ekstraksi dijalankan menggunakan OrcaRouter.';

            return $fallback;
        }

        $orcaError = $this->lastError;
        $this->lastError = trim(($geminiError ?? 'Gemini gagal').($orcaError !== null ? " | Fallback OrcaRouter: {$orcaError}" : ''));

        return null;
    }

    private function supportsOrcaRouterFallback(string $sourceType, ?string $filePath, ?string $mimeType): bool
    {
        if (strtolower(trim($sourceType)) === 'pdf') {
            return false;
        }

        if ($filePath !== null && is_file($filePath)) {
            $resolvedMime = trim((string) ($mimeType ?: (mime_content_type($filePath) ?: 'application/octet-stream')));

            return preg_match('#^image/[a-z0-9.+-]+$#i', $resolvedMime) === 1;
        }

        return true;
    }

    /**
     * @return array{
     *     customer_name: ?string,
     *     order_date: ?string,
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }|null
     */
    private function parseWithGemini(?string $filePath, ?string $rawText, ?string $mimeType): ?array
    {
        $this->geminiRetryableFailure = false;
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            $this->geminiRetryableFailure = true;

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

        $parts = [['text' => $this->extractionPrompt()]];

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
                $this->geminiRetryableFailure = true;
                $this->lastError = 'Gagal menghubungi Gemini API: '.$lastExceptionMessage;

                return null;
            }

            $status = $response?->status() ?? 0;
            $this->geminiRetryableFailure = in_array($status, [404, 429, 500, 502, 503, 504], true);
            $errMsg = (string) data_get($response?->json(), 'error.message', 'HTTP '.$status);
            $this->lastError = "Gemini API mengembalikan error ({$status}): {$errMsg}";

            return null;
        }

        try {
            $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));

            return $this->decodeExtractionJson($text, 'gemini_flash', 'Gemini', $filePath ? null : $rawText);
        } catch (Throwable $e) {
            $this->lastError = 'Gagal menghubungi Gemini API: '.$e->getMessage();

            return null;
        }
    }

    /**
     * @return array{
     *     customer_name: ?string,
     *     order_date: ?string,
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }|null
     */
    private function parseWithOrcaRouter(?string $filePath, ?string $rawText, ?string $mimeType): ?array
    {
        $apiKey = trim((string) config('services.orcarouter.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = rtrim(trim((string) config('services.orcarouter.base_url', self::DEFAULT_ORCAROUTER_BASE_URL)), '/');
        if (! self::hasValidHttpsBaseUrl($baseUrl)) {
            $this->lastError = 'ORCAROUTER_BASE_URL harus berupa URL HTTPS yang valid.';

            return null;
        }

        $model = trim((string) config('services.orcarouter.model', self::DEFAULT_ORCAROUTER_MODEL));
        if ($model === '') {
            $model = self::DEFAULT_ORCAROUTER_MODEL;
        }

        $content = [['type' => 'text', 'text' => $this->extractionPrompt()]];

        if ($filePath !== null && is_file($filePath)) {
            $resolvedMime = trim((string) ($mimeType ?: (mime_content_type($filePath) ?: 'application/octet-stream')));
            if (preg_match('#^image/[a-z0-9.+-]+$#i', $resolvedMime) !== 1) {
                if ($rawText === null || trim($rawText) === '') {
                    $this->lastError = 'OrcaRouter hanya mendukung input teks dan gambar (bukan PDF biner).';

                    return null;
                }
            } else {
                $bytes = @file_get_contents($filePath);
                if (is_string($bytes) && $bytes !== '') {
                    $content[] = [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => "data:{$resolvedMime};base64,".base64_encode($bytes),
                        ],
                    ];
                }
            }
        }

        if ($rawText !== null && trim($rawText) !== '') {
            $content[] = ['type' => 'text', 'text' => "Isi pesan/PO:\n".$rawText];
        }

        if (count($content) === 1) {
            return null;
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(25)
                ->withToken($apiKey)
                ->acceptJson()
                ->post("{$baseUrl}/chat/completions", [
                    'model' => $model,
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'user', 'content' => $content],
                    ],
                ]);
        } catch (Throwable $e) {
            $this->lastError = 'Gagal menghubungi OrcaRouter API: '.$e->getMessage();

            return null;
        }

        if (! $response->successful()) {
            $status = $response->status();
            $errMsg = (string) data_get($response->json(), 'error.message', 'HTTP '.$status);
            $this->lastError = "OrcaRouter API mengembalikan error ({$status}): {$errMsg}";

            return null;
        }

        try {
            $rawContent = data_get($response->json(), 'choices.0.message.content', '');
            $text = is_string($rawContent) ? trim($rawContent) : '';

            return $this->decodeExtractionJson($text, 'orcarouter_deepseek', 'OrcaRouter', $filePath ? null : $rawText);
        } catch (Throwable $e) {
            $this->lastError = 'Gagal memproses respons OrcaRouter API: '.$e->getMessage();

            return null;
        }
    }

    private function extractionPrompt(): string
    {
        return implode("\n", [
            'Anda adalah asisten ekstraksi Purchase Order (PO) bahan makanan rumah sakit di Indonesia untuk PT MAS.',
            'Ekstrak daftar barang yang dipesan dari dokumen/teks berikut ke JSON valid dengan struktur EXACT:',
            '{"external_po_number": string|null, "customer_name": string|null, "order_date": "YYYY-MM-DD"|null, "delivery_date": "YYYY-MM-DD"|null, "items": [{"raw_name": string, "quantity": number, "unit": string, "po_unit_price": number|null, "notes": string|null}]}',
            'Isi order_date hanya dari tanggal pemesanan yang tertulis jelas di PO asli. Jika hanya ada jadwal kirim, isi delivery_date dan biarkan order_date null. Jangan buat tanggal atau nomor PO sistem. Isi external_po_number HANYA jika dokumen/teks secara eksplisit menuliskan nomor PO/order (berawalan PO-/PO//WA-/ORD- atau didahului label seperti No. PO, Nomor PO, PO:, PO#, No. Order, No. Pesanan, Ref). Jangan pernah mengambil judul pesan, kode uji/catatan biasa, atau awalan nama barang sebagai external_po_number; jika tidak ada nomor PO eksplisit, isi null.',
            'Jangan menebak nama RS, tanggal pesan, tanggal kirim, jumlah atau satuan. Gunakan null jika tidak tersedia. Contoh: Ayam 10 berarti quantity 10 dan unit null, bukan kg. Jika pesanan ditulis memakai nominal uang/rupiah (misal "wortel Rp10.000", "daun bawang 10 ribu", "bumbu 15rb"), JANGAN masukkan nominal uang sebagai quantity; isi quantity 0, unit null, dan tulis "Pesanan nominal Rp..." pada notes. Pertahankan satuan asli termasuk jika tidak dikenal (misal "satuan-X") tanpa mengubah ke kg/pcs. Pertahankan setiap baris termasuk jumlah 0/negatif (isi quantity 0 dan catat jumlah asli di notes). Aturan: quantity boleh desimal (misal 3.5); unit gunakan bentuk singkat standar (kg, ikat, pack, pcs, btl, liter, dus, kaleng, sisir); salin raw_name persis termasuk awalan teks/kode item dan salah ketik, jangan memotong nama atau mengarang item yang tidak ada.',
        ]);
    }

    /**
     * Memastikan nomor PO eksternal hasil ekstraksi AI benar-benar tertulis eksplisit
     * pada pesan sumber (berprefiks PO/order atau didahului label nomor PO/order),
     * bukan sekadar potongan judul pesan atau nama item.
     */
    private function isExplicitExternalPoNumber(string $candidate, string $sourceText): bool
    {
        $quoted = preg_quote($candidate, '/');

        if (! preg_match('/(?<![\pL\pN])'.$quoted.'(?![\pL\pN])/iu', $sourceText)) {
            return false;
        }

        if (preg_match('/^(?:PO|WA|ORD|SO|DO|PR|RFQ)[\/\-_#][A-Z0-9][A-Z0-9\/\-_.]+$/i', $candidate)) {
            return true;
        }

        if (preg_match('/(?:^|[\r\n])\s*(?:no\.?|nomor|number|ref\.?|kode)?\s*(?:po|p\.o\.?|purchase\s+order|order|pesanan|dokumen|surat|faktur|nota)\s*(?:no\.?|nomor)?\s*[:#\-=]\s*'.$quoted.'(?=$|[\s,;)\r\n])/iu', $sourceText)) {
            return true;
        }

        return (bool) preg_match('/(?:^|[\r\n])\s*(?:no\.?|nomor)\s+(?:po|p\.o\.?|purchase\s+order|order|pesanan)\s+'.$quoted.'(?=$|[\s,;)\r\n])/iu', $sourceText);
    }

    /**
     * Mencegah nominal rupiah (mis. "wortel Rp10.000" / "wortel 10 ribu") terbaca AI sebagai qty fisik.
     */
    private function looksLikeRupiahNominalMisread(string $itemName, float $qty, string $sourceText): bool
    {
        if ($itemName === '' || $qty < 100) {
            return false;
        }

        $quotedName = preg_quote($itemName, '/');
        if (! preg_match('/'.$quotedName.'[^\r\n@]{0,25}?(?:(?:rp\.?|rupiah)\s*([\d\.,]+)(?:\s*(ribu|rb|k))?|([\d\.,]+)\s*(ribu|rb|k))/iu', $sourceText, $m)) {
            return false;
        }

        $rawNum = ($m[1] ?? '') !== '' ? $m[1] : ($m[3] ?? '');
        $suffix = strtolower(($m[2] ?? '') !== '' ? $m[2] : ($m[4] ?? ''));
        if ($suffix !== '') {
            $nominal = round((float) str_replace(',', '.', $rawNum) * 1000, 2);
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$/', $rawNum)) {
            $nominal = round((float) str_replace(',', '.', str_replace('.', '', $rawNum)), 2);
        } else {
            $nominal = round((float) str_replace(',', '.', $rawNum), 2);
        }

        return abs($nominal - $qty) < 0.01;
    }

    /**
     * @return array{
     *     customer_name: ?string,
     *     order_date: ?string,
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }|null
     */
    private function decodeExtractionJson(string $text, string $parserEngine, string $providerLabel, ?string $sourceText): ?array
    {
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $m)) {
            $text = $m[1];
        }

        $decoded = json_decode($text, true);
        if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
            $this->lastError = "Respons {$providerLabel} tidak berisi daftar item JSON yang valid.";

            return null;
        }

        $warnings = [];
        $items = [];
        foreach ($decoded['items'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['raw_name'] ?? ''));
            $qty = is_numeric($row['quantity'] ?? null) ? (float) $row['quantity'] : 0;
            if ($name === '' && $qty <= 0) {
                continue;
            }
            $poPrice = isset($row['po_unit_price']) && is_numeric($row['po_unit_price'])
                ? round((float) $row['po_unit_price'], 2)
                : null;
            $rawUnit = trim((string) ($row['unit'] ?? ''));
            $unit = $rawUnit === '' ? '' : UnitNormalizer::normalize($rawUnit);
            $note = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

            if ($qty < 0) {
                $warnings[] = "Jumlah pada «{$name}» harus lebih dari 0. Perbaiki sebelum menyetujui.";
                $note = trim(($note !== null ? $note.' · ' : '')."Jumlah asli tidak valid: {$qty}");
                $qty = 0.0;
            }

            if ($sourceText !== null && $qty > 0 && $this->looksLikeRupiahNominalMisread($name, $qty, $sourceText)) {
                $formattedRp = 'Rp'.number_format($qty, 0, ',', '.');
                $warnings[] = "Baris «{$name}» memakai nominal rupiah ({$formattedRp}), bukan jumlah fisik. Konfirmasi jumlah dan satuan aktual sebelum menyetujui.";
                $note = trim(($note !== null ? $note.' · ' : '')."Pesanan nominal {$formattedRp} — isi jumlah & satuan aktual sebelum menyetujui");
                $qty = 0.0;
                $unit = '';
            }

            if ($unit !== '' && ! UnitNormalizer::isKnown($unit)) {
                $warnings[] = "Satuan «{$rawUnit}» pada «{$name}» belum dikenali. Sesuaikan dengan satuan katalog/kontrak sebelum menyetujui.";
            }

            $items[] = [
                'raw_name' => $name,
                'quantity' => round($qty, 3),
                'unit' => $unit,
                'po_unit_price' => $poPrice !== null && $poPrice > 0 ? $poPrice : null,
                'notes' => $note,
            ];
        }

        $dates = validator($decoded, [
            'order_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (isset($decoded['order_date']) && is_string($decoded['order_date']) && trim($decoded['order_date']) !== '' && $dates->errors()->has('order_date')) {
            $warnings[] = 'Tanggal dokumen PO yang terbaca AI tidak valid sehingga diabaikan.';
        }

        $externalPo = is_string($decoded['external_po_number'] ?? null) ? trim($decoded['external_po_number']) : '';
        if ($externalPo !== '' && $sourceText !== null && ! $this->isExplicitExternalPoNumber($externalPo, $sourceText)) {
            $externalPo = '';
            $warnings[] = 'Nomor PO dari AI tidak tertulis eksplisit pada pesan sumber dan diabaikan.';
        }

        return [
            'customer_name' => is_string($decoded['customer_name'] ?? null) ? trim($decoded['customer_name']) : null,
            'order_date' => $dates->errors()->has('order_date') ? null : ($decoded['order_date'] ?? null),
            'external_po_number' => $externalPo !== '' ? $externalPo : null,
            'delivery_date' => $dates->errors()->has('delivery_date') ? null : ($decoded['delivery_date'] ?? null),
            'items' => $items,
            'parser_engine' => $parserEngine,
            'warnings' => $warnings,
        ];
    }
}
