<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Gudang = 'gudang';
    case Customer = 'customer';

    /**
     * Daftar peran aktif pada sistem PT MAS Supply (4 aktor: Pemilik, Admin Operasional, Gudang, Portal RS).
     *
     * @return list<self>
     */
    public static function activeCases(): array
    {
        return [
            self::SuperAdmin,
            self::Admin,
            self::Gudang,
            self::Customer,
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin (Pemilik)',
            self::Admin => 'Admin Operasional',
            self::Gudang => 'Staf Gudang & Pengiriman',
            self::Customer => 'Portal Rumah Sakit',
        };
    }
}
