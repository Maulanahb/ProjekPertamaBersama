<?php

namespace App\Enums;

enum MaterialRequestStatus: string
{
    case Pending = 'pending';
    case ApprovedWaitingDelivery = 'approved_waiting_delivery';
    case PartiallyFulfilled = 'partially_fulfilled';
    case Fulfilled = 'fulfilled';
    case Rejected = 'rejected';

    /**
     * Normalisasi nilai mentah dari database (termasuk nilai legacy 'approved') ke Enum kanonis.
     */
    public static function fromRaw(?string $value): self
    {
        $normalized = strtolower(trim((string) $value));

        return match ($normalized) {
            'approved_waiting_delivery' => self::ApprovedWaitingDelivery,
            'partially_fulfilled' => self::PartiallyFulfilled,
            'fulfilled', 'approved' => self::Fulfilled,
            'rejected' => self::Rejected,
            default => self::Pending,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Verifikasi',
            self::ApprovedWaitingDelivery => 'Disetujui, Menunggu Diterima Produksi',
            self::PartiallyFulfilled => 'Terpenuhi Sebagian',
            self::Fulfilled => 'Terpenuhi',
            self::Rejected => 'Ditolak',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warn',
            self::ApprovedWaitingDelivery => 'info',
            self::PartiallyFulfilled => 'warn',
            self::Fulfilled => 'primary',
            self::Rejected => 'danger',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-50 text-amber-800 border-amber-200',
            self::ApprovedWaitingDelivery => 'bg-blue-50 text-blue-800 border-blue-200',
            self::PartiallyFulfilled => 'bg-orange-50 text-orange-800 border-orange-200',
            self::Fulfilled => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::Rejected => 'bg-rose-50 text-rose-800 border-rose-200',
        };
    }

    public function dotClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-500',
            self::ApprovedWaitingDelivery => 'bg-blue-500',
            self::PartiallyFulfilled => 'bg-orange-500',
            self::Fulfilled => 'bg-emerald-500',
            self::Rejected => 'bg-rose-500',
        };
    }

    /**
     * @return list<string>
     */
    public static function pendingValues(): array
    {
        return ['pending', 'Pending'];
    }

    /**
     * @return list<string>
     */
    public static function approvedWaitingDeliveryValues(): array
    {
        return ['approved_waiting_delivery'];
    }

    /**
     * @return list<string>
     */
    public static function partiallyFulfilledValues(): array
    {
        return ['partially_fulfilled'];
    }

    /**
     * @return list<string>
     */
    public static function fulfilledValues(): array
    {
        return ['fulfilled', 'Fulfilled', 'approved', 'Approved'];
    }

    /**
     * @return list<string>
     */
    public static function rejectedValues(): array
    {
        return ['rejected', 'Rejected'];
    }

    /**
     * @return list<string>
     */
    public static function openValues(): array
    {
        return [
            'pending',
            'Pending',
            'approved_waiting_delivery',
            'partially_fulfilled',
        ];
    }
}
