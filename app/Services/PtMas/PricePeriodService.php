<?php

namespace App\Services\PtMas;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PricePeriodService
{
    /** @param array<int,array{name:string,unit:string,price:float}> $prices */
    private function __construct(
        public readonly int $id,
        public readonly array $prices,
        public readonly ?string $fallback = null,
        public readonly ?string $startsOn = null,
        public readonly ?string $endsOn = null,
        public readonly ?int $customerId = null,
        public readonly string $scope = 'global',
    ) {}

    public static function quote(?string $date, ?int $customerId = null): self
    {
        if (! $date) {
            throw ValidationException::withMessages(['order_date' => 'Isi tanggal PO asli.']);
        }

        $period = null;
        if ($customerId !== null) {
            $period = DB::table('price_periods')
                ->whereNotNull('published_at')
                ->where('customer_id', $customerId)
                ->where('starts_on', '<=', $date)
                ->latest('starts_on')
                ->first();
        }

        if (! $period) {
            $period = DB::table('price_periods')
                ->whereNotNull('published_at')
                ->whereNull('customer_id')
                ->where('starts_on', '<=', $date)
                ->latest('starts_on')
                ->first();
        }

        if (! $period) {
            throw ValidationException::withMessages(['order_date' => 'Belum ada harga terbit pada atau sebelum tanggal PO. Terbitkan daftar harga terlebih dahulu.']);
        }

        return new self(
            $period->id,
            json_decode($period->prices, true, 512, JSON_THROW_ON_ERROR),
            $period->ends_on < $date ? 'period-'.$period->id : null,
            $period->starts_on,
            $period->ends_on,
            $period->customer_id !== null ? (int) $period->customer_id : null,
            $period->customer_id !== null ? 'customer' : 'global',
        );
    }

    public function checkConfirmation(?string $source): void
    {
        if ($source !== $this->fallback) {
            throw ValidationException::withMessages(['confirmed_price_source' => 'Periksa kembali sumber harga dan konfirmasikan harga yang berlaku sebelum menyetujui PO.']);
        }
    }

    public static function forDate(?string $date, ?int $customerId = null): self
    {
        $period = null;
        if ($date && $customerId !== null) {
            $period = DB::table('price_periods')
                ->whereNotNull('published_at')
                ->where('customer_id', $customerId)
                ->where('starts_on', '<=', $date)
                ->where('ends_on', '>=', $date)
                ->first();
        }

        if ($date && ! $period) {
            $period = DB::table('price_periods')
                ->whereNotNull('published_at')
                ->whereNull('customer_id')
                ->where('starts_on', '<=', $date)
                ->where('ends_on', '>=', $date)
                ->first();
        }

        if (! $period) {
            throw ValidationException::withMessages(['order_date' => 'Isi tanggal PO asli yang tercakup dalam periode harga terbit.']);
        }

        return new self(
            $period->id,
            json_decode($period->prices, true, 512, JSON_THROW_ON_ERROR),
            null,
            $period->starts_on,
            $period->ends_on,
            $period->customer_id !== null ? (int) $period->customer_id : null,
            $period->customer_id !== null ? 'customer' : 'global',
        );
    }

    /** @return array<int,array{name:string,unit:string,price:float}> */
    public static function pricesOn(string $date, ?int $customerId = null): array
    {
        try {
            return self::quote($date, $customerId)->prices;
        } catch (ValidationException) {
            return [];
        }
    }

    public function price(?int $id, string $unit): float
    {
        $row = $this->prices[$id] ?? null;
        if (! $row || UnitNormalizer::normalize($row['unit']) !== UnitNormalizer::normalize($unit)) {
            throw ValidationException::withMessages(['items' => "Harga atau satuan barang #{$id} ({$unit}) tidak tersedia pada periode PO."]);
        }

        return (float) $row['price'];
    }
}
