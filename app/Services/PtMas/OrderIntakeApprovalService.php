<?php

namespace App\Services\PtMas;

use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderIntakeApprovalService
{
    /**
     * Menyetujui draft intake menjadi 1 transaksi SupplyOrder resmi + menyimpan alias RS baru secara atomik.
     *
     * @param  array{
     *     external_po_number?: ?string,
     *     delivery_date: string,
     *     notes?: ?string,
     *     items: list<array{
     *         raw_name: string,
     *         ingredient_id?: ?int,
     *         unit: string,
     *         quantity: float|int|string,
     *         po_unit_price?: float|int|string|null,
     *         unit_sell_price?: float|int|string|null,
     *         save_alias?: bool,
     *         notes?: ?string
     *     }>
     * }  $payload
     */
    public function approve(OrderIntake $intake, array $payload, User $approver): SupplyOrder
    {
        return DB::transaction(function () use ($intake, $payload, $approver): SupplyOrder {
            /** @var OrderIntake $lockedIntake */
            $lockedIntake = OrderIntake::query()->lockForUpdate()->findOrFail($intake->id);

            if ($lockedIntake->status !== 'needs_review') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya PO yang menunggu verifikasi Admin yang dapat disetujui.',
                ]);
            }

            $ingredientIds = collect($payload['items'])
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->all();

            $ingredients = Ingredient::query()->whereIn('id', $ingredientIds)->get()->keyBy('id');
            $period = Carbon::parse($payload['delivery_date'])->format('Y-m');

            $order = SupplyOrder::create([
                'order_number' => SupplyOrder::generateOrderNumber(),
                'nota_number' => SupplyOrder::generateNotaNumber(),
                'customer_id' => $lockedIntake->customer_id,
                'intake_id' => $lockedIntake->id,
                'external_po_number' => isset($payload['external_po_number']) && trim((string) $payload['external_po_number']) !== ''
                    ? trim((string) $payload['external_po_number'])
                    : $lockedIntake->external_po_number,
                'source_type' => $lockedIntake->source_type,
                'order_date' => now()->toDateString(),
                'delivery_date' => Carbon::parse($payload['delivery_date'])->toDateString(),
                'status' => 'confirmed',
                'notes' => $payload['notes'] ?? $lockedIntake->notes,
                'created_by' => $lockedIntake->uploaded_by ?? $approver->id,
                'confirmed_by' => $approver->id,
                'confirmed_at' => now(),
            ]);

            foreach ($payload['items'] as $row) {
                $qty = round((float) $row['quantity'], 3);
                if ($qty <= 0) {
                    continue;
                }

                $ingredient = isset($row['ingredient_id']) && $row['ingredient_id'] !== null
                    ? $ingredients->get((int) $row['ingredient_id'])
                    : null;

                $unit = UnitNormalizer::normalize((string) ($row['unit'] ?? ($ingredient?->unit ?? 'pcs')));
                // Kunci harga kontrak di server untuk semua SKU katalog; harga manual hanya untuk item non-katalog.
                $sellPrice = $ingredient instanceof Ingredient
                    ? round($ingredient->resolveContractPriceFor($lockedIntake->customer_id, $period), 2)
                    : round(max(0.0, (float) ($row['unit_sell_price'] ?? 0)), 2);

                $costPrice = $ingredient instanceof Ingredient ? round((float) ($ingredient->standard_price ?? 0), 2) : 0.0;
                $poPrice = isset($row['po_unit_price']) && $row['po_unit_price'] !== null && (float) $row['po_unit_price'] > 0
                    ? round((float) $row['po_unit_price'], 2)
                    : null;

                $hasDiscrepancy = $poPrice !== null && $sellPrice > 0 && abs($poPrice - $sellPrice) > 1.0;

                SupplyOrderItem::create([
                    'supply_order_id' => $order->id,
                    'ingredient_id' => $ingredient?->id,
                    'raw_item_name' => trim((string) $row['raw_name']),
                    'unit' => $unit,
                    'quantity' => $qty,
                    'po_unit_price' => $poPrice,
                    'unit_sell_price' => $sellPrice,
                    'unit_cost_price' => $costPrice,
                    'subtotal_sell' => round($qty * $sellPrice, 2),
                    'subtotal_cost' => round($qty * $costPrice, 2),
                    'has_price_discrepancy' => $hasDiscrepancy,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                ]);

                if (! empty($row['save_alias']) && $ingredient instanceof Ingredient) {
                    $rawName = trim((string) $row['raw_name']);
                    if ($rawName !== '') {
                        CustomerItemAlias::updateOrCreate(
                            [
                                'customer_id' => $lockedIntake->customer_id,
                                'normalized_alias' => CustomerItemAlias::normalize($rawName),
                                'unit_hint' => $unit,
                            ],
                            [
                                'alias_name' => $rawName,
                                'ingredient_id' => $ingredient->id,
                                'created_by' => $approver->id,
                            ],
                        );
                    }
                }
            }

            $order->recalculateTotals();

            $lockedIntake->update([
                'status' => 'approved',
                'supply_order_id' => $order->id,
                'external_po_number' => $order->external_po_number,
                'delivery_date' => $order->delivery_date,
            ]);

            return $order->load(['customer', 'items.ingredient']);
        });
    }
}
