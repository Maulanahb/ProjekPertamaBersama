<?php

namespace App\Services;

use App\Models\CateringOrder;
use App\Models\CateringOrderDetail;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DailyCapacityService
{
    /**
     * Status pesanan yang memakan kuota kapasitas produksi harian.
     * Draft (pending) dan Dibatalkan (cancelled) tidak mengurangi kapasitas.
     *
     * @var list<string>
     */
    public const ACTIVE_CAPACITY_STATUSES = [
        'confirmed',
        'processing',
        'delivered',
    ];

    /**
     * Kapasitas produksi harian maksimum (porsi/hari) dari konfigurasi aplikasi.
     */
    public function maxCapacity(): int
    {
        return max(1, (int) config('mitra.daily_production_capacity', 500));
    }

    /**
     * Menghitung pemakaian kapasitas harian pada tanggal kirim tertentu dan mengevaluasi apakah pesanan baru/edit melebihi batas.
     *
     * @return array{
     *     date: string,
     *     formatted_date: string,
     *     max_capacity: int,
     *     used_portions: int,
     *     requested_portions: int,
     *     remaining_capacity: int,
     *     projected_used: int,
     *     exceeds: bool,
     *     message: string
     * }
     */
    public function checkCapacity(
        Carbon|string $deliveryDate,
        int $requestedPortions,
        ?int $excludeOrderId = null,
        bool $lockRows = false
    ): array {
        $carbonDate = $deliveryDate instanceof Carbon
            ? $deliveryDate->copy()
            : Carbon::parse($deliveryDate);

        $dateString = $carbonDate->toDateString();
        $formattedDate = $carbonDate->locale('id')->translatedFormat('d F Y');
        $maxCapacity = $this->maxCapacity();

        $ordersQuery = CateringOrder::query()
            ->whereDate('delivery_date', $dateString)
            ->whereIn('status', self::ACTIVE_CAPACITY_STATUSES);

        if ($excludeOrderId !== null) {
            $ordersQuery->where('id', '!=', $excludeOrderId);
        }

        if ($lockRows) {
            $ordersQuery->lockForUpdate();
        }

        $activeOrderIds = $ordersQuery->pluck('id')->all();

        $usedPortions = $activeOrderIds === []
            ? 0
            : (int) CateringOrderDetail::query()
                ->whereIn('catering_order_id', $activeOrderIds)
                ->sum('quantity');

        $projectedUsed = $usedPortions + max(0, $requestedPortions);
        $remainingCapacity = max(0, $maxCapacity - $usedPortions);
        $exceeds = $projectedUsed > $maxCapacity;

        $usedText = number_format($usedPortions, 0, ',', '.');
        $maxText = number_format($maxCapacity, 0, ',', '.');
        $reqText = number_format($requestedPortions, 0, ',', '.');

        $message = $exceeds
            ? "Kapasitas produksi {$formattedDate} penuh. Terpakai {$usedText} dari {$maxText} porsi, pesanan ini membutuhkan {$reqText} porsi."
            : "Kapasitas produksi {$formattedDate} tersedia ({$usedText} dari {$maxText} porsi terpakai).";

        return [
            'date' => $dateString,
            'formatted_date' => $formattedDate,
            'max_capacity' => $maxCapacity,
            'used_portions' => $usedPortions,
            'requested_portions' => $requestedPortions,
            'remaining_capacity' => $remainingCapacity,
            'projected_used' => $projectedUsed,
            'exceeds' => $exceeds,
            'message' => $message,
        ];
    }

    /**
     * Memastikan kapasitas produksi harian mencukupi (dengan row lock di dalam transaksi); melempar ValidationException bila penuh.
     */
    public function assertCapacityAvailable(
        Carbon|string $deliveryDate,
        int $requestedPortions,
        ?int $excludeOrderId = null
    ): void {
        $result = $this->checkCapacity($deliveryDate, $requestedPortions, $excludeOrderId, lockRows: true);

        if ($result['exceeds']) {
            throw ValidationException::withMessages([
                'capacity' => $result['message'],
                'status' => $result['message'],
            ]);
        }
    }
}
