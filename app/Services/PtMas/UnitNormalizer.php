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

    public static function normalize(?string $unit, string $default = 'pcs'): string
    {
        $clean = strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $unit)));

        return self::MAP[str_replace(' ', '', $clean)] ?? ($clean === '' ? $default : $clean);
    }

    public static function isKnown(?string $unit): bool
    {
        return isset(self::MAP[self::normalize($unit, '')]);
    }

    public static function unitPattern(): string
    {
        return implode('|', array_keys(self::MAP));
    }
}
