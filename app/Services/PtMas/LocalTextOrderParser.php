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

        $unitPattern = 'kg|kilo|kilogram|gram|gr|g|ons|hg|mg|pack|pak|px|pck|btl|botol|pcs|pc|ikat|ikt|bks|bungkus|liter|ltr|l|ml|cc|sisir|dus|karton|box|slop|kaleng|klg|buah|bh|bj|biji|galon|sak|renteng|rtg|roll|rol|kotak|ktk|butir|btr|batang|btg|siung|lembar|lbr|sachet|sct|porsi|pax|ekor|potong|ptg|papan|tray';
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

            // Pola nominal rupiah (Opsi A R5): "wortel Rp10.000", "wortel 10 ribu", "item Rp0", "item -Rp10.000"
            // Simpan sebagai catatan nominal (qty=0, unit='') dan tahan approval agar tidak dibaca sebagai qty fisik.
            if ($poPrice === null && preg_match('/^(.+?)\s*[:=]?\s*(-)?\s*(?:(?:rp\.?|rupiah)\s*(-)?\s*([\d\.,]+)(?:\s*(ribu|rb|k))?|([\d\.,]+)\s*(ribu|rb|k))$/iu', $cleanLine, $rm)
                && ! preg_match('/^(?:total|subtotal|jumlah|harga|ongkir|diskon)\b/i', trim($rm[1]))) {
                $name = trim($rm[1], " \t:-");
                $isNeg = ($rm[2] ?? '') === '-' || ($rm[3] ?? '') === '-';
                $rawNum = ($rm[4] ?? '') !== '' ? $rm[4] : ($rm[6] ?? '');
                $suffix = strtolower(($rm[5] ?? '') !== '' ? $rm[5] : ($rm[7] ?? ''));
                $parsedNominal = $this->parseRupiahNominal($rawNum, $suffix);
                if ($isNeg) {
                    $parsedNominal = -$parsedNominal;
                }

                if ($name !== '') {
                    if ($parsedNominal > 0) {
                        $formattedRp = 'Rp'.number_format($parsedNominal, 0, ',', '.');
                        $nominalNote = "Pesanan nominal {$formattedRp} — isi jumlah & satuan aktual sebelum menyetujui";
                        $warnings[] = "Baris «{$cleanLine}» memakai nominal rupiah ({$formattedRp}), bukan jumlah fisik. Konfirmasi jumlah dan satuan aktual sebelum menyetujui.";
                    } else {
                        $nominalNote = "Nominal rupiah tidak valid pada «{$cleanLine}» — isi jumlah positif & satuan sebelum menyetujui";
                        $warnings[] = "Nominal rupiah pada «{$cleanLine}» harus lebih dari Rp0. Perbaiki sebelum menyetujui.";
                    }

                    $items[] = [
                        'raw_name' => $name,
                        'quantity' => 0.0,
                        'unit' => '',
                        'po_unit_price' => null,
                        'notes' => trim(($notes !== null ? $notes.' · ' : '').$nominalNote),
                    ];

                    continue;
                }
            }

            // Pola 1: "Nama barang 3,5 kg [catatan]" (termasuk deteksi qty <= 0 seperti "Wortel 0 kg" atau "sawi -2 ikat")
            if (preg_match('/^(.+?)\s+[:=]?\s*(-?\d+(?:[\.,]\d+)?)\s*('.$unitPattern.')\b(.*)$/i', $cleanLine, $im)) {
                $name = trim($im[1], " \t:-");
                $qty = (float) str_replace(',', '.', $im[2]);
                $unit = UnitNormalizer::normalize($im[3]);
                $tail = trim($im[4], " \t,-");
                if ($tail !== '' && $notes === null) {
                    $notes = $tail;
                }

                if ($name !== '') {
                    if ($qty > 0) {
                        $items[] = [
                            'raw_name' => $name,
                            'quantity' => round($qty, 3),
                            'unit' => $unit,
                            'po_unit_price' => $poPrice,
                            'notes' => $notes,
                        ];
                    } else {
                        $warnings[] = "Jumlah pada «{$cleanLine}» harus lebih dari 0. Perbaiki sebelum menyetujui.";
                        $items[] = [
                            'raw_name' => $name,
                            'quantity' => 0.0,
                            'unit' => $unit,
                            'po_unit_price' => $poPrice,
                            'notes' => trim(($notes !== null ? $notes.' · ' : '')."Jumlah asli tidak valid: {$im[2]} {$unit}"),
                        ];
                    }
                }

                continue;
            }

            // Pola 2: "3,5 kg Nama barang" (termasuk deteksi qty <= 0)
            if (preg_match('/^(-?\d+(?:[\.,]\d+)?)\s*('.$unitPattern.')\s+(.+)$/i', $cleanLine, $im)) {
                $qty = (float) str_replace(',', '.', $im[1]);
                $unit = UnitNormalizer::normalize($im[2]);
                $name = trim($im[3], " \t:-");
                if ($name !== '') {
                    if ($qty > 0) {
                        $items[] = [
                            'raw_name' => $name,
                            'quantity' => round($qty, 3),
                            'unit' => $unit,
                            'po_unit_price' => $poPrice,
                            'notes' => $notes,
                        ];
                    } else {
                        $warnings[] = "Jumlah pada «{$cleanLine}» harus lebih dari 0. Perbaiki sebelum menyetujui.";
                        $items[] = [
                            'raw_name' => $name,
                            'quantity' => 0.0,
                            'unit' => $unit,
                            'po_unit_price' => $poPrice,
                            'notes' => trim(($notes !== null ? $notes.' · ' : '')."Jumlah asli tidak valid: {$im[1]} {$unit}"),
                        ];
                    }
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
            } elseif (preg_match('/^(.+?)\s+[:=]?\s*(-?\d+(?:[\.,]\d+)?)\s*([a-zA-Z][a-zA-Z0-9\-_]{1,24})$/u', $cleanLine, $im)
                && ! preg_match('/^(?:total|subtotal|jumlah|jam|pukul|harga|no\.?|nomor|mohon|catatan|tgl|tanggal|po|kirim)\b/i', trim($im[1]))) {
                // Pola satuan tak dikenal (mis. "sawi 2 satuan-X"): tetap pertahankan baris, tandai & tahan sebelum approval.
                $name = trim($im[1], " \t:-");
                $qty = (float) str_replace(',', '.', $im[2]);
                $rawUnit = trim($im[3]);
                if ($name !== '') {
                    $warnings[] = "Satuan «{$rawUnit}» pada «{$cleanLine}» belum dikenali. Sesuaikan dengan satuan katalog/kontrak sebelum menyetujui.";
                    $extraNotes = [];
                    if ($qty <= 0) {
                        $warnings[] = "Jumlah pada «{$cleanLine}» harus lebih dari 0. Perbaiki sebelum menyetujui.";
                        $extraNotes[] = "Jumlah asli tidak valid: {$im[2]} {$rawUnit}";
                    }
                    $extraNotes[] = "Satuan asli belum dikenali: {$rawUnit}";
                    $items[] = [
                        'raw_name' => $name,
                        'quantity' => $qty > 0 ? round($qty, 3) : 0.0,
                        'unit' => strtolower($rawUnit),
                        'po_unit_price' => $poPrice,
                        'notes' => trim(($notes !== null ? $notes.' · ' : '').implode(' · ', $extraNotes)),
                    ];
                }
            } elseif (preg_match('/^(?:\d+\s+)?(\p{L}.*?)\s+(-?\d+(?:[.,]\d+)?)$/u', $cleanLine, $im)
                && ! preg_match('/^(?:total|subtotal|jumlah|jam|pukul|harga|no\.?|nomor|mohon|catatan)\b/i', $im[1])) {
                $qty = (float) str_replace(',', '.', $im[2]);
                $warnings[] = "Satuan belum tercantum pada «{$cleanLine}». Lengkapi satuan sebelum menyetujui.";
                if ($qty <= 0) {
                    $warnings[] = "Jumlah pada «{$cleanLine}» harus lebih dari 0. Perbaiki sebelum menyetujui.";
                }
                $items[] = [
                    'raw_name' => trim($im[1], " \t:-"),
                    'quantity' => $qty > 0 ? round($qty, 3) : 0.0,
                    'unit' => '',
                    'po_unit_price' => $poPrice,
                    'notes' => $qty <= 0
                        ? trim(($notes !== null ? $notes.' · ' : '')."Jumlah asli tidak valid: {$im[2]}")
                        : $notes,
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

    private function parseRupiahNominal(string $rawNumber, string $suffix): float
    {
        $trimmed = trim($rawNumber);
        if ($trimmed === '') {
            return 0.0;
        }

        if ($suffix !== '') {
            $base = (float) str_replace(',', '.', $trimmed);

            return round($base * 1000, 2);
        }

        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$/', $trimmed)) {
            return round((float) str_replace(',', '.', str_replace('.', '', $trimmed)), 2);
        }

        return round((float) str_replace(',', '.', $trimmed), 2);
    }
}
