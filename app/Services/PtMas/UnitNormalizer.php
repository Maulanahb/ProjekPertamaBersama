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
    ];

    public static function normalize(?string $unit): string
    {
        $clean = strtolower(trim((string) preg_replace('/\s+/', '', str_replace("\u{00A0}", '', (string) $unit))));
        if ($clean === '') {
            return 'pcs';
        }

        return self::MAP[$clean] ?? $clean;
    }
}
