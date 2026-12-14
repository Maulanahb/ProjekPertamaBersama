<?php

namespace App\Enums;

enum MaterialReceiptStatus: string
{
    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /**
     * Daftar nilai mentah database yang dianggap Menunggu Konfirmasi Gudang (termasuk nilai legacy).
     *
     * @return list<string>
     */
    public static function pendingValues(): array
    {
        return [
            self::PendingConfirmation->value,
            'Pending Confirmation',
            'pending_inspection',
            'Pending Inspection',
        ];
    }

    /**
     * Daftar nilai mentah database yang dianggap Terkonfirmasi / Selesai (termasuk nilai legacy Completed).
     *
     * @return list<string>
     */
    public static function confirmedValues(): array
    {
        return [
            self::Confirmed->value,
            'Confirmed',
            'completed',
            'Completed',
        ];
    }

    /**
     * Daftar nilai mentah database yang dianggap Ditolak.
     *
     * @return list<string>
     */
    public static function rejectedValues(): array
    {
        return [
            self::Rejected->value,
            'Rejected',
        ];
    }

    /**
     * Daftar nilai mentah database yang dianggap Dibatalkan.
     *
     * @return list<string>
     */
    public static function cancelledValues(): array
    {
        return [
            self::Cancelled->value,
            'Cancelled',
        ];
    }

    /**
     * Petakan string status mentah (termasuk nilai legacy 'Completed') menjadi enum kanonik.
     */
    public static function fromRaw(?string $raw): self
    {
        $normalized = strtolower(trim((string) $raw));

        return match ($normalized) {
            'confirmed', 'completed' => self::Confirmed,
            'rejected' => self::Rejected,
            'cancelled', 'canceled' => self::Cancelled,
            default => self::PendingConfirmation,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PendingConfirmation => 'Menunggu Konfirmasi Gudang',
            self::Confirmed => 'Terkonfirmasi',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::PendingConfirmation => 'Menunggu Konfirmasi',
            self::Confirmed => 'Terkonfirmasi',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::PendingConfirmation => 'warning',
            self::Confirmed => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}
