<?php

namespace App\Services\PtMas;

class LocalTextOrderParser
{
    /**
     * Parser lokal teks WhatsApp / catatan belanja bahasa Indonesia (offline-safe).
     *
     * @return array{
     *     external_po_number: ?string,
     *     delivery_date: ?string,
     *     items: list<array{raw_name: string, quantity: float, unit: string, po_unit_price: ?float, notes: ?string}>,
     *     parser_engine: string,
     *     warnings: list<string>
     * }
     */
    public function parse(string $rawText): array
    {
        $externalPo = null;

        if (preg_match('/\b(PO[\/\-][A-Z0-9\/\-]+|WA[\/\-][A-Z0-9\/\-]+)\b/i', $rawText, $m)) {
            $externalPo = strtoupper(trim($m[1]));
        }

        $unitPattern = 'kg|kilo|kilogram|gram|gr|pack|pak|px|pck|btl|botol|pcs|ikat|ikt|bks|bungkus|liter|ltr|sisir|dus|karton|box|slop|kaleng|klg|buah|bh|galon|sak|renteng|rtg|roll|kotak|ktk|butir|btr';
        $items = [];
        $warnings = [];

        $lines = preg_split('/\r\n|\r|\n/', $rawText) ?: [];
        foreach ($lines as $line) {
            $cleanLine = trim($line);
            if ($cleanLine === '') {
                continue;
            }
            // Lewati baris header PO / tanggal tanpa item
            if (preg_match('/^(po[\s\/\-]|kirim|pengiriman|tanggal|tgl|halo|selamat|pak\s|bu\s|dari\s|rs\s)/i', $cleanLine) && ! preg_match('/\d+\s*('.$unitPattern.')\b/i', $cleanLine)) {
                continue;
            }

            // Hapus bullet / penomoran di depan ("- ", "* ", "1. ", "1) ") tanpa memangkas angka qty seperti "3 kg" atau "1.5 kg"
            $cleanLine = preg_replace('/^\s*(?:[\-\*\•]+|\d+[\.\)])\s+/', '', $cleanLine) ?? $cleanLine;
            $cleanLine = trim($cleanLine);
            if ($cleanLine === '') {
                continue;
            }

            // Ekstrak catatan dalam kurung di akhir baris "(harga lama)" / "(potong dadu)" SEBELUM @ harga
            $notes = null;
            if (preg_match('/\(([^)]{2,60})\)\s*$/', $cleanLine, $nm)) {
                $candidateNote = trim($nm[1]);
                if (! in_array(strtolower($candidateNote), ['kecil', 'besar'], true)) {
                    $notes = $candidateNote;
                    $cleanLine = trim((string) preg_replace('/\([^)]*\)\s*$/', '', $cleanLine));
                }
            }

            // Ekstrak harga opsional di akhir baris: "@16500" atau "@ Rp 16.500"
            $poPrice = null;
            if (preg_match('/@\s*(?:rp\.?\s*)?([\d\.,]+)\s*$/i', $cleanLine, $pm)) {
                $priceNum = str_replace('.', '', $pm[1]);
                $priceNum = str_replace(',', '.', $priceNum);
                if (is_numeric($priceNum)) {
                    $poPrice = (float) $priceNum;
                }
                $cleanLine = trim((string) preg_replace('/@\s*(?:rp\.?\s*)?[\d\.,]+\s*$/i', '', $cleanLine));
            }

            // Pola 1: "Nama barang 3,5 kg [catatan]"
            if (preg_match('/^(.+?)\s+[:=]?\s*(\d+(?:[\.,]\d+)?)\s*('.$unitPattern.')\b(.*)$/i', $cleanLine, $im)) {
                $name = trim($im[1], " \t:-");
                $qty = (float) str_replace(',', '.', $im[2]);
                $unit = UnitNormalizer::normalize($im[3]);
                $tail = trim($im[4], " \t,-");
                if ($tail !== '' && $notes === null) {
                    $notes = $tail;
                }

                if ($name !== '' && $qty > 0) {
                    $items[] = [
                        'raw_name' => $name,
                        'quantity' => round($qty, 3),
                        'unit' => $unit,
                        'po_unit_price' => $poPrice,
                        'notes' => $notes,
                    ];
                }

                continue;
            }

            // Pola 2: "3,5 kg Nama barang"
            if (preg_match('/^(\d+(?:[\.,]\d+)?)\s*('.$unitPattern.')\s+(.+)$/i', $cleanLine, $im)) {
                $qty = (float) str_replace(',', '.', $im[1]);
                $unit = UnitNormalizer::normalize($im[2]);
                $name = trim($im[3], " \t:-");
                if ($name !== '' && $qty > 0) {
                    $items[] = [
                        'raw_name' => $name,
                        'quantity' => round($qty, 3),
                        'unit' => $unit,
                        'po_unit_price' => $poPrice,
                        'notes' => $notes,
                    ];
                }
            } elseif (preg_match('/^(.+?)\s+(\d+(?:[.,]\d+)?[oil]+\s*('.$unitPattern.'))$/i', $cleanLine, $im)) {
                $warnings[] = "Periksa jumlah dan satuan pada «{$cleanLine}». Masukkan jumlah sesuai pesanan asli.";
                $items[] = [
                    'raw_name' => trim($im[1]),
                    'quantity' => 0.0,
                    'unit' => UnitNormalizer::normalize($im[3]),
                    'po_unit_price' => $poPrice,
                    'notes' => trim(($notes ?? '').' Jumlah asli: '.$im[2]),
                ];
            } elseif (preg_match('/^(?:\d+\s+)?(\p{L}.*?)\s+(\d+(?:[.,]\d+)?)$/u', $cleanLine, $im)
                && ! preg_match('/^(?:total|subtotal|jumlah|jam|pukul|harga|no\.?|nomor|mohon|catatan)\b/i', $im[1])) {
                $items[] = [
                    'raw_name' => trim($im[1], " \t:-"),
                    'quantity' => round((float) str_replace(',', '.', $im[2]), 3),
                    'unit' => '',
                    'po_unit_price' => $poPrice,
                    'notes' => $notes,
                ];
            }
        }

        return [
            'external_po_number' => $externalPo,
            ...self::headerFields($rawText),
            'items' => $items,
            'parser_engine' => 'local_text_parser',
            'warnings' => $items === [] ? ['Format teks belum terbaca otomatis; silakan tambahkan item manual di layar review.'] : $warnings,
        ];
    }

    /** @return array{order_date: ?string, delivery_date: ?string, customer_name: ?string} */
    public static function headerFields(string $text): array
    {
        $fields = ['order_date' => null, 'delivery_date' => null, 'customer_name' => null];
        foreach (['order_date' => 'po|pesan|pemesanan|order', 'delivery_date' => 'kirim|pengiriman'] as $key => $label) {
            if (preg_match('/\b(?:(?:tgl\.?|tanggal)[ \t]+)?(?:'.$label.')[ \t.:]*(?:(?:tgl\.?|tanggal)[ \t.:]*)?(\d{1,4})[\/-](\d{1,2})[\/-](\d{1,4})\b/i', $text, $matches)) {
                [, $first, $month, $last] = $matches;
                [$year, $day] = strlen($first) === 4 ? [$first, $last] : [$last, $first];
                if (strlen($year) === 4 && checkdate((int) $month, (int) $day, (int) $year)) {
                    $fields[$key] = sprintf('%04d-%02d-%02d', $year, $month, $day);
                }
            }
        }
        if (preg_match('/^(?:nama rs[ \t]*:[ \t]*)?((?:rsud|rs|rumah sakit)[ \t]+[^\r\n]+)/im', $text, $matches)) {
            $fields['customer_name'] = trim($matches[1]);
        }

        return $fields;
    }
}
