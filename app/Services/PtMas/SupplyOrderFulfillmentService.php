<?php

namespace App\Services\PtMas;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Notifications\WorkflowHandoffNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SupplyOrderFulfillmentService
{
    /**
     * Memproses penyimpanan draf timbang (`preparing`), finalisasi pengiriman (`delivered`),
     * atau koreksi nota final Admin secara atomik dengan penguncian stok dan snapshot HPP.
     *
     * @param  array{
     *     version: int|string,
     *     status: 'preparing'|'delivered',
     *     reason?: ?string,
     *     realization_date?: ?string,
     *     items: list<array{id: int|string, delivered_quantity: float|int|string|null}>
     * }  $validated
     */
    public function execute(SupplyOrder $supplyOrder, array $validated, User $actor): ?string
    {
        return DB::transaction(function () use ($supplyOrder, $validated, $actor): ?string {
            /** @var SupplyOrder $lockedOrder */
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);
            $revisions = app(OrderRevisionService::class);

            if ($lockedOrder->monthly_invoice_id !== null) {
                return 'Order ini sudah masuk Invoice Bulanan sehingga qty kirim tidak dapat diubah lagi.';
            }

            if (! in_array($lockedOrder->status, ['confirmed', 'preparing', 'delivered'], true)) {
                return 'Hanya order yang sudah dikonfirmasi dan tidak dibatalkan yang dapat diproses.';
            }

            if ($lockedOrder->status === 'delivered') {
                abort_unless($actor->isSuperAdmin(), 403);
            }
            if ($lockedOrder->status === 'delivered' && $validated['status'] === 'preparing') {
                return 'Order yang sudah berstatus Terkirim tidak dapat dikembalikan ke status draft timbang.';
            }
            if ($revisions->version($lockedOrder) !== (int) $validated['version']) {
                return 'Versi pesanan berubah. Muat ulang halaman untuk memeriksa pesanan terbaru.';
            }
            if ($validated['status'] === 'delivered' && $revisions->history($lockedOrder)->where('status', 'pending')->exists()) {
                return 'Admin perlu memutuskan revisi terlebih dahulu.';
            }
            if ($lockedOrder->status === 'delivered' && trim((string) ($validated['reason'] ?? '')) === '') {
                return 'Koreksi nota final memerlukan alasan Admin.';
            }

            $itemsMap = $lockedOrder->items()->lockForUpdate()->get()->keyBy('id');
            $submittedIds = array_map('intval', array_column($validated['items'], 'id'));
            if (count($submittedIds) !== $itemsMap->count() || array_diff($itemsMap->keys()->all(), $submittedIds) !== []) {
                return 'Setiap barang pada order ini wajib disertakan tepat satu kali.';
            }

            $outIngredientIds = IngredientStockTransaction::query()
                ->where('reference_type', 'supply_order')
                ->where('reference_id', $lockedOrder->id)
                ->where('transaction_type', 'out')
                ->distinct()
                ->pluck('ingredient_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $alreadyDeducted = $outIngredientIds !== [];

            if ($lockedOrder->status === 'delivered' && $itemsMap->contains(
                static fn (SupplyOrderItem $item): bool => $item->effectiveQuantity() > 0
                    && ($item->ingredient_id === null || ! in_array((int) $item->ingredient_id, $outIngredientIds, true)),
            )) {
                return 'Riwayat stok keluar tidak ditemukan. Periksa kartu stok sebelum mengoreksi nota ini.';
            }

            $ingredientIds = $itemsMap
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Ingredient> $lockedIngredients */
            $lockedIngredients = ($validated['status'] === 'delivered' && $ingredientIds !== [])
                ? Ingredient::query()
                    ->whereIn('id', $ingredientIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            $rowsWithDelta = [];
            $netOutflowByIngredient = [];

            foreach ($validated['items'] as $row) {
                /** @var SupplyOrderItem $checkItem */
                $checkItem = $itemsMap[(int) $row['id']];
                $previousDelivered = $alreadyDeducted
                    ? $checkItem->effectiveQuantity()
                    : ($checkItem->delivered_quantity !== null ? (float) $checkItem->delivered_quantity : 0.0);
                $deliveredQty = $row['delivered_quantity'] !== null
                    ? round((float) $row['delivered_quantity'], 3)
                    : null;
                $delta = $deliveredQty !== null
                    ? ($alreadyDeducted ? round($deliveredQty - $previousDelivered, 3) : $deliveredQty)
                    : 0.0;

                if ($validated['status'] === 'delivered') {
                    if ($deliveredQty === null) {
                        return "Jumlah timbang aktual untuk \"{$checkItem->raw_item_name}\" wajib diisi sebelum finalisasi.";
                    }

                    if ($checkItem->ingredient_id === null) {
                        return "Bahan \"{$checkItem->raw_item_name}\" belum dipetakan ke katalog bahan sehingga pengiriman belum dapat difinalkan. Petakan bahan terlebih dahulu melalui Admin.";
                    }

                    if (($deliveredQty > 0.0001 || abs($delta) > 0.0001) && ! $lockedIngredients->has((int) $checkItem->ingredient_id)) {
                        return "Bahan \"{$checkItem->raw_item_name}\" sudah diarsipkan dari master sehingga tidak dapat diproses pengiriman. Pulihkan bahan atau sesuaikan jumlah kirim.";
                    }

                    if (abs($delta) > 0 && abs($delta - round($delta, 2)) > 1e-9) {
                        return "Perubahan jumlah kirim ({$delta} {$checkItem->unit}) melampaui presisi 2 desimal saldo stok. Gunakan kelipatan minimal 0,01 {$checkItem->unit}.";
                    }

                    $ingId = (int) $checkItem->ingredient_id;
                    $netOutflowByIngredient[$ingId] = round(($netOutflowByIngredient[$ingId] ?? 0.0) + $delta, 3);
                }

                $rowsWithDelta[] = [
                    'item' => $checkItem,
                    'previous_delivered' => $previousDelivered,
                    'delivered_qty' => $deliveredQty,
                    'delta' => $delta,
                ];
            }

            if ($validated['status'] === 'delivered') {
                $otherReservations = SupplyOrderItem::reservations(array_keys($netOutflowByIngredient), $lockedOrder->id);
                foreach ($netOutflowByIngredient as $ingId => $netDelta) {
                    if ($netDelta <= 0.0001) {
                        continue;
                    }

                    $ingredient = $lockedIngredients->get($ingId);
                    if (! $ingredient instanceof Ingredient) {
                        continue;
                    }

                    $available = max(0.0, (float) ($ingredient->current_stock ?? 0) - ($otherReservations[$ingId] ?? 0));
                    if ($netDelta > $available + 0.0001) {
                        $shortfall = round($netDelta - $available, 2);

                        return "Stok {$ingredient->name} tidak mencukupi (tersedia {$available} {$ingredient->unit}, kurang {$shortfall} {$ingredient->unit}). Lengkapi penerimaan fisik atau sesuaikan jumlah kirim.";
                    }
                }

                usort($rowsWithDelta, static fn (array $a, array $b): int => ($a['delta'] < 0 ? 0 : 1) <=> ($b['delta'] < 0 ? 0 : 1));
            }

            foreach ($rowsWithDelta as $entry) {
                /** @var SupplyOrderItem $item */
                $item = $entry['item'];
                if ($validated['status'] === 'preparing') {
                    $item->update(['delivered_quantity' => $entry['delivered_qty']]);

                    continue;
                }

                $previousDelivered = (float) $entry['previous_delivered'];
                $previousSubtotalCost = round((float) $item->subtotal_cost, 2);
                $deliveredQty = (float) $entry['delivered_qty'];
                $delta = (float) $entry['delta'];
                $sellPrice = (float) $item->unit_sell_price;
                $existingResolvedCost = $item->resolvedUnitCost();
                $hadPriorDelivery = $alreadyDeducted && $previousDelivered > 0.0001;

                $newSnapshot = $existingResolvedCost !== null ? round($existingResolvedCost, 4) : null;
                $newUnitCostPrice = $existingResolvedCost !== null ? round($existingResolvedCost, 2) : 0.0;
                $newSubtotalCost = $existingResolvedCost !== null ? round($deliveredQty * $existingResolvedCost, 2) : 0.0;
                $isCostComplete = $deliveredQty <= 0.0001 || $existingResolvedCost !== null;
                $preserveExistingCost = false;

                if ($item->ingredient_id !== null) {
                    $ingredient = $lockedIngredients->get((int) $item->ingredient_id);

                    if ($ingredient instanceof Ingredient) {
                        if (abs($delta) <= 0.0001) {
                            if ($alreadyDeducted) {
                                $preserveExistingCost = true;
                            } else {
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                                $isCostComplete = true;
                            }
                        } elseif ($delta > 0.0001) {
                            $deltaUnitCost = $ingredient->resolvePilotUnitCost();
                            $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                            $newStock = max(0.0, round($prevStock - $delta, 2));
                            $prevVal = $ingredient->inventory_value !== null
                                ? (float) $ingredient->inventory_value
                                : ($ingredient->average_unit_cost !== null ? round($prevStock * (float) $ingredient->average_unit_cost, 2) : null);

                            $stockUpdates = ['current_stock' => $newStock];
                            $deltaCost = null;

                            if ($ingredient->cost_incomplete || $deltaUnitCost === null) {
                                if ($newStock <= 0.0001) {
                                    $stockUpdates['inventory_value'] = 0.0;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = false;
                                } else {
                                    $stockUpdates['inventory_value'] = null;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = true;
                                }
                            } elseif ($newStock <= 0.0001) {
                                $deltaCost = $prevVal !== null ? round($prevVal, 2) : round($delta * $deltaUnitCost, 2);
                                $stockUpdates['inventory_value'] = 0.0;
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['cost_incomplete'] = false;
                            } else {
                                $candidateDeltaCost = round($delta * $deltaUnitCost, 2);
                                if ($prevVal !== null) {
                                    $rawNewVal = round($prevVal - $candidateDeltaCost, 2);
                                    if ($rawNewVal < -0.005) {
                                        $stockUpdates['inventory_value'] = null;
                                        $stockUpdates['average_unit_cost'] = null;
                                        $stockUpdates['cost_incomplete'] = true;
                                    } else {
                                        $newVal = max(0.0, $rawNewVal);
                                        $stockUpdates['inventory_value'] = $newVal;
                                        $stockUpdates['average_unit_cost'] = round($newVal / $newStock, 4);
                                        $stockUpdates['cost_incomplete'] = false;
                                        $deltaCost = $candidateDeltaCost;
                                    }
                                } else {
                                    $deltaCost = $candidateDeltaCost;
                                }
                            }

                            $ingredient->update($stockUpdates);
                            $ingredient->refresh();

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => 'out',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => ($alreadyDeducted || $lockedOrder->status === 'delivered')
                                    ? "Koreksi timbang aktual {$lockedOrder->order_number}"
                                    : "Pengiriman RS {$lockedOrder->order_number} ({$lockedOrder->nota_number})",
                                'created_by' => $actor->id,
                            ]);

                            if (! $hadPriorDelivery) {
                                if ($deltaCost === null) {
                                    $isCostComplete = false;
                                    $newSnapshot = null;
                                    $newUnitCostPrice = 0.0;
                                    $newSubtotalCost = 0.0;
                                } else {
                                    $isCostComplete = true;
                                    $newSubtotalCost = $deltaCost;
                                    $newSnapshot = ($newStock <= 0.0001 && $prevVal !== null)
                                        ? round($deltaCost / $deliveredQty, 4)
                                        : round((float) $deltaUnitCost, 4);
                                    $newUnitCostPrice = round($newSnapshot, 2);
                                }
                            } else {
                                $priorWasComplete = (bool) $item->is_cost_complete && $existingResolvedCost !== null;
                                if (! $priorWasComplete || $deltaCost === null) {
                                    $isCostComplete = false;
                                    $newSnapshot = null;
                                    $newUnitCostPrice = 0.0;
                                    $newSubtotalCost = 0.0;
                                } else {
                                    $isCostComplete = true;
                                    $newSubtotalCost = round($previousSubtotalCost + $deltaCost, 2);
                                    $newSnapshot = round($newSubtotalCost / $deliveredQty, 4);
                                    $newUnitCostPrice = round($newSnapshot, 2);
                                }
                            }
                        } else {
                            $returnUnitCost = ((bool) $item->is_cost_complete && $existingResolvedCost !== null)
                                ? $existingResolvedCost
                                : null;
                            $returnedVal = $returnUnitCost !== null
                                ? ($deliveredQty <= 0.0001 ? $previousSubtotalCost : round(abs($delta) * $returnUnitCost, 2))
                                : null;

                            $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                            $newStock = max(0.0, round($prevStock - $delta, 2));
                            $stockUpdates = ['current_stock' => $newStock];

                            if ($ingredient->cost_incomplete || $returnedVal === null) {
                                $stockUpdates['inventory_value'] = null;
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['cost_incomplete'] = true;
                            } else {
                                $prevVal = $prevStock <= 0.0001
                                    ? 0.0
                                    : ($ingredient->inventory_value !== null
                                        ? (float) $ingredient->inventory_value
                                        : ($ingredient->average_unit_cost !== null ? round($prevStock * (float) $ingredient->average_unit_cost, 2) : null));

                                if ($prevVal !== null) {
                                    $newVal = round($prevVal + $returnedVal, 2);
                                    $stockUpdates['inventory_value'] = $newVal;
                                    $stockUpdates['average_unit_cost'] = round($newVal / $newStock, 4);
                                    $stockUpdates['cost_incomplete'] = false;
                                } else {
                                    $stockUpdates['inventory_value'] = null;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = true;
                                }
                            }

                            $ingredient->update($stockUpdates);
                            $ingredient->refresh();

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => 'in',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => "Koreksi timbang aktual {$lockedOrder->order_number}",
                                'created_by' => $actor->id,
                            ]);

                            if ($deliveredQty <= 0.0001) {
                                $isCostComplete = true;
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                            } elseif ($returnedVal === null) {
                                $isCostComplete = false;
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                            } else {
                                $isCostComplete = true;
                                $newSubtotalCost = max(0.0, round($previousSubtotalCost - $returnedVal, 2));
                                $newSnapshot = round($newSubtotalCost / $deliveredQty, 4);
                                $newUnitCostPrice = round($newSnapshot, 2);
                            }
                        }
                    }
                }

                $itemUpdates = [
                    'delivered_quantity' => $deliveredQty,
                    'subtotal_sell' => round($deliveredQty * $sellPrice, 2),
                ];

                if (! $preserveExistingCost) {
                    if ($deliveredQty <= 0.0001) {
                        $itemUpdates['unit_cost_snapshot'] = null;
                        $itemUpdates['unit_cost_price'] = 0.0;
                        $itemUpdates['subtotal_cost'] = 0.0;
                        $itemUpdates['is_cost_complete'] = true;
                    } else {
                        $itemUpdates['unit_cost_snapshot'] = $newSnapshot;
                        $itemUpdates['unit_cost_price'] = $newUnitCostPrice;
                        $itemUpdates['subtotal_cost'] = $newSubtotalCost;
                        $itemUpdates['is_cost_complete'] = $isCostComplete;
                    }
                }

                $item->update($itemUpdates);
            }

            $firstDelivery = $validated['status'] === 'delivered' && $lockedOrder->status !== 'delivered';
            if ($lockedOrder->status === 'delivered') {
                $changes = [];
                foreach ($rowsWithDelta as $row) {
                    if ($row['previous_delivered'] != $row['delivered_qty']) {
                        $changes[] = [
                            'item' => $row['item']->raw_item_name,
                            'unit' => $row['item']->unit,
                            'before' => $row['previous_delivered'],
                            'after' => $row['delivered_qty'],
                        ];
                    }
                }
                if ($changes) {
                    DB::table('delivery_corrections')->insert([
                        'supply_order_id' => $lockedOrder->id,
                        'actor_id' => $actor->id,
                        'reason' => $validated['reason'],
                        'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                    ]);
                }
            }
            if ($validated['status'] === 'delivered') {
                foreach ($rowsWithDelta as $row) {
                    if ($firstDelivery || $row['delivered_qty'] < $row['previous_delivered']) {
                        $row['item']->trimReceiptAllocations($row['delivered_qty']);
                    }
                }
            }
            $lockedOrder->loadMissing('customer');
            $lockedOrder->update([
                'status' => $validated['status'],
                'delivered_by' => $firstDelivery ? $actor->id : $lockedOrder->delivered_by,
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber($lockedOrder->customer, $lockedOrder->nota_category, $lockedOrder->order_date),
                'delivered_at' => $firstDelivery ? now()->setDateFrom($validated['realization_date'] ?? today()) : $lockedOrder->delivered_at,
            ]);

            if ($validated['status'] === 'delivered') {
                $lockedOrder->recalculateTotals();
            }

            if ($firstDelivery) {
                $rsName = $lockedOrder->customer?->name ?? 'Rumah Sakit';
                $notaLabel = $lockedOrder->nota_number ?: $lockedOrder->order_number;
                $orderId = $lockedOrder->id;
                $customerId = $lockedOrder->customer_id;
                $orderNumber = $lockedOrder->order_number;
                $actorId = $actor->id;
                $actorName = $actor->name;
                $targetUrl = route('supply-orders.show', $orderId, false);

                DB::afterCommit(static function () use ($rsName, $notaLabel, $orderId, $customerId, $orderNumber, $actorId, $actorName, $targetUrl): void {
                    $recipients = User::query()
                        ->notArchived()
                        ->where('status', UserStatus::Aktif->value)
                        ->whereIn('role', [UserRole::Admin->value, UserRole::SuperAdmin->value])
                        ->where('id', '!=', $actorId)
                        ->get();

                    if ($recipients->isEmpty()) {
                        return;
                    }

                    Notification::send($recipients, new WorkflowHandoffNotification([
                        'kind' => 'packing_completed',
                        'title' => 'Packing Selesai — Nota Terbit',
                        'message' => "Packing {$rsName} ({$notaLabel}) selesai oleh {$actorName}. Nota final siap dilihat, dicetak, atau dikirim.",
                        'url' => $targetUrl,
                        'supply_order_id' => $orderId,
                        'customer_id' => $customerId,
                        'order_number' => $orderNumber,
                        'nota_number' => $notaLabel,
                        'actor_name' => $actorName,
                    ]));
                });
            }

            return null;
        });
    }
}
