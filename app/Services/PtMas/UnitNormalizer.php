<?php

namespace App\Services\PtMas;

class UnitNormalizer
{
    /**
     * @var array<string, string>
     */
    private const MAP = [
        'kg' => 'kg',
        'kilo' => 'kg',
        'kilogram' => 'kg',
        'gr' => 'gram',
        'g' => 'gram',
        'gram' => 'gram',
        'pack' => 'pack',
        'pak' => 'pack',
        'px' => 'pack',
        'pck' => 'pack',
        'btl' => 'btl',
        'botol' => 'btl',
        'pcs' => 'pcs',
        'pc' => 'pcs',
        'ikat' => 'ikat',
        'ikt' => 'ikat',
        'bks' => 'bks',
        'bungkus' => 'bks',
        'ltr' => 'liter',
        'liter' => 'liter',
        'l' => 'liter',
        'sisir' => 'sisir',
        'dus' => 'dus',
        'karton' => 'dus',
        'box' => 'box',
        'slop' => 'slop',
        'klg' => 'kaleng',
        'kaleng' => 'kaleng',
        'bh' => 'buah',
        'buah' => 'buah',
        'bj' => 'buah',
        'galon' => 'galon',
        'sak' => 'sak',
        'rtg' => 'renteng',
        'renteng' => 'renteng',
        'roll' => 'roll',
        'rol' => 'roll',
        'ktk' => 'kotak',
        'kotak' => 'kotak',
        'btr' => 'butir',
        'butir' => 'butir',
        'ons' => 'ons',
        'hg' => 'ons',
        'mg' => 'mg',
        'miligram' => 'mg',
        'ml' => 'ml',
        'mililiter' => 'ml',
        'cc' => 'ml',
        'batang' => 'batang',
        'btg' => 'batang',
        'siung' => 'siung',
        'lembar' => 'lembar',
        'lbr' => 'lembar',
        'sachet' => 'sachet',
        'sct' => 'sachet',
        'porsi' => 'porsi',
        'pax' => 'pax',
        'biji' => 'biji',
        'ekor' => 'ekor',
        'potong' => 'potong',
        'ptg' => 'potong',
        'papan' => 'papan',
        'tray' => 'tray',
    ];

    public static function normalize(?string $unit): string
    {
        $normalizedSpaces = strtolower(trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', (string) $unit))));
        if ($normalizedSpaces === '') {
            return 'pcs';
        }

        $compact = str_replace(' ', '', $normalizedSpaces);
        if (isset(self::MAP[$compact])) {
            return self::MAP[$compact];
        }

        return $normalizedSpaces;
    }

    public static function isKnown(?string $unit): bool
    {
        $normalizedSpaces = strtolower(trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', (string) $unit))));
        if ($normalizedSpaces === '') {
            return false;
        }

        return array_key_exists(str_replace(' ', '', $normalizedSpaces), self::MAP);
    }
}
