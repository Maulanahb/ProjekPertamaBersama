<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Gudang = 'gudang';
    case Customer = 'customer';

    /**
     * Daftar peran aktif pada sistem PT MAS Supply (3 aktor konsolidasi).
     *
     * @return list<self>
     */
    public static function activeCases(): array
    {
        return [
            self::Admin,
            self::Gudang,
            self::Customer,
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin & Pemilik PT MAS',
            self::Gudang => 'Staf Gudang & Pengiriman',
            self::Customer => 'Portal Rumah Sakit',
        };
    }
}
