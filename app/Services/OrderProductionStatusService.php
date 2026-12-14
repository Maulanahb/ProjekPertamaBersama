<?php

namespace App\Services;

use App\Enums\ProductionPlanStatus;
use App\Models\CateringOrder;
use App\Models\MaterialRequest;
use App\Models\ProductionPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderProductionStatusService
{
    public function __construct(
        protected DailyCapacityService $capacityService
    ) {}

    /**
     * Evaluasi kesiapan bahan dan rencana produksi sebelum Pesanan Catering dapat diubah menjadi Diproses (processing).
     *
     * @return array{
     *     ready: bool,
     *     reason: string,
     *     shortages: list<array{ingredient_name: string, missing_qty: float, unit: string}>,
     *     plan: ?ProductionPlan,
     *     material_request: ?MaterialRequest
     * }
     */
    public function evaluateMaterialReadiness(CateringOrder $order): array
    {
        $order->loadMissing([
            'productionPlans' => fn ($q) => $q->where('status', '!=', ProductionPlanStatus::Cancelled->value)
                ->with(['materialRequests.details.ingredient'])
                ->orderByDesc('id'),
        ]);

        /** @var ProductionPlan|null $plan */
        $plan = $order->productionPlans->first();

        if (! $plan) {
            return [
                'ready' => false,
                'reason' => 'Belum dapat diproses. Rencana produksi untuk pesanan ini belum dibuat oleh tim Produksi.',
                'shortages' => [],
                'plan' => null,
                'material_request' => null,
            ];
        }

        /** @var MaterialRequest|null $activeMr */
        $activeMr = $plan->materialRequests
            ->filter(fn (MaterialRequest $mr): bool => ! $mr->isRejected())
            ->sortByDesc('id')
            ->first();

        if (! $activeMr) {
            return [
                'ready' => false,
                'reason' => 'Belum dapat diproses. Permintaan bahan baku (Material Request) belum diajukan atau masih berstatus Ditolak.',
                'shortages' => [],
                'plan' => $plan,
                'material_request' => null,
            ];
        }

        if (! $activeMr->isFulfilled()) {
            $shortages = [];
            $formatted = [];

            foreach ($activeMr->details as $detail) {
                $missing = $detail->remainingQuantity();
                if ($missing <= 0.0001) {
                    continue;
                }

                $name = $detail->ingredient?->name ?? ('Bahan #'.$detail->ingredient_id);
                $unit = (string) ($detail->unit ?: ($detail->ingredient?->unit ?? 'unit'));

                $shortages[] = [
                    'ingredient_name' => $name,
                    'missing_qty' => $missing,
                    'unit' => $unit,
                ];

                $qtyText = rtrim(rtrim(number_format($missing, 3, ',', '.'), '0'), ',');
                $formatted[] = "{$name} {$qtyText} {$unit}";
            }

            $reason = $formatted !== []
                ? 'Belum dapat diproses. Kekurangan: '.implode(', ', $formatted).'.'
                : "Belum dapat diproses. Status permintaan bahan saat ini masih {$activeMr->statusLabel()}.";

            return [
                'ready' => false,
                'reason' => $reason,
                'shortages' => $shortages,
                'plan' => $plan,
                'material_request' => $activeMr,
            ];
        }

        if (! in_array($plan->status, [
            ProductionPlanStatus::Scheduled,
            ProductionPlanStatus::InProgress,
            ProductionPlanStatus::Completed,
        ], true)) {
            return [
                'ready' => false,
                'reason' => "Belum dapat diproses. Rencana produksi {$plan->plan_number} belum berstatus Dijadwalkan (saat ini: {$plan->status->label()}).",
                'shortages' => [],
                'plan' => $plan,
                'material_request' => $activeMr,
            ];
        }

        return [
            'ready' => true,
            'reason' => "Seluruh bahan baku telah Terpenuhi dan rencana {$plan->plan_number} siap dimasak.",
            'shortages' => [],
            'plan' => $plan,
            'material_request' => $activeMr,
        ];
    }

    /**
     * Menjalankan transisi status Pesanan Catering secara atomik, idempoten, dan tersinkron dengan Rencana Produksi.
     *
     * @return array{
     *     changed: bool,
     *     order: CateringOrder,
     *     old_label: string,
     *     new_label: string,
     *     synced_plan: ?ProductionPlan
     * }
     */
    public function transitionOrderStatus(CateringOrder $order, string $targetStatus): array
    {
        return DB::transaction(function () use ($order, $targetStatus): array {
            /** @var CateringOrder $lockedOrder */
            $lockedOrder = CateringOrder::query()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentStatus = $lockedOrder->status instanceof \BackedEnum
                ? (string) $lockedOrder->status->value
                : (string) $lockedOrder->status;

            $oldLabel = $lockedOrder->status_label;

            // Idempotent repeat: status tujuan sama dengan status saat ini -> aman tanpa efek samping ganda
            if ($currentStatus === $targetStatus) {
                return [
                    'changed' => false,
                    'order' => $lockedOrder,
                    'old_label' => $oldLabel,
                    'new_label' => $oldLabel,
                    'synced_plan' => null,
                ];
            }

            if (in_array($currentStatus, ['delivered', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'status' => "Pesanan {$lockedOrder->order_number} berstatus \"{$oldLabel}\" sudah terkunci dan tidak dapat diubah lagi.",
                ]);
            }

            // State machine transisi sah (mencegah loncat status atau mundur status)
            $allowedTransitions = [
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['processing', 'cancelled'],
                'processing' => ['delivered', 'cancelled'],
            ];

            $allowedNext = $allowedTransitions[$currentStatus] ?? [];
            if (! in_array($targetStatus, $allowedNext, true)) {
                throw ValidationException::withMessages([
                    'status' => "Transisi status pesanan {$lockedOrder->order_number} dari \"{$oldLabel}\" ke \"{$targetStatus}\" tidak diizinkan.",
                ]);
            }

            $syncedPlan = null;

            if ($targetStatus === 'confirmed' && $lockedOrder->delivery_date !== null) {
                $requestedPortions = (int) $lockedOrder->details()->sum('quantity');
                $this->capacityService->assertCapacityAvailable(
                    $lockedOrder->delivery_date,
                    $requestedPortions,
                    $lockedOrder->id
                );
            }

            if ($targetStatus === 'processing') {
                $readiness = $this->evaluateMaterialReadiness($lockedOrder);
                if (! $readiness['ready']) {
                    throw ValidationException::withMessages([
                        'status' => $readiness['reason'],
                    ]);
                }

                /** @var ProductionPlan|null $plan */
                $plan = $readiness['plan'];
                if ($plan && $plan->status === ProductionPlanStatus::Scheduled) {
                    $lockedPlan = ProductionPlan::query()
                        ->where('id', $plan->id)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedPlan && $lockedPlan->status === ProductionPlanStatus::Scheduled) {
                        $lockedPlan->update(['status' => ProductionPlanStatus::InProgress]);
                        $syncedPlan = $lockedPlan;
                    }
                }
            }

            $lockedOrder->update(['status' => $targetStatus]);
            $freshOrder = $lockedOrder->fresh();

            return [
                'changed' => true,
                'order' => $freshOrder,
                'old_label' => $oldLabel,
                'new_label' => $freshOrder->status_label,
                'synced_plan' => $syncedPlan,
            ];
        });
    }
}
