<?php

namespace App\Services\PtMas;

use App\Models\Customer;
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
     *     order_date: string,
     *     delivery_date: string,
     *     notes?: ?string,
     *     items: list<array{
     *         raw_name: string,
     *         ingredient_id: int,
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

            $ingredients = Ingredient::query()->where('is_active', true)->whereIn('id', $ingredientIds)->get()->keyBy('id');
            $pricing = PricePeriodService::quote($payload['order_date'] ?? null, (int) $lockedIntake->customer_id);
            $pricing->checkConfirmation($payload['confirmed_price_source'] ?? null);

            $customer = Customer::query()->lockForUpdate()->findOrFail($lockedIntake->customer_id);
            $notaCategory = trim((string) (array_key_exists('nota_category', $payload)
                ? $payload['nota_category'] : $lockedIntake->nota_category));
            $notaCategory = $notaCategory === '' ? null : $notaCategory;

            $order = SupplyOrder::create([
                'order_number' => $customer->nota_code ? ($lockedIntake->parsed_payload['po_number'] ?? OrderIntake::poNumber($customer, true)) : SupplyOrder::generateOrderNumber(),
                'nota_number' => SupplyOrder::generateNotaNumber($customer, $notaCategory, Carbon::parse($payload['order_date'])),
                'nota_category' => $notaCategory,
                'customer_id' => $lockedIntake->customer_id,
                'intake_id' => $lockedIntake->id,
                'external_po_number' => isset($payload['external_po_number']) && trim((string) $payload['external_po_number']) !== ''
                    ? trim((string) $payload['external_po_number'])
                    : $lockedIntake->external_po_number,
                'source_type' => $lockedIntake->source_type,
                'order_date' => $payload['order_date'],
                'delivery_date' => Carbon::parse($payload['delivery_date'])->toDateString(),
                'status' => 'confirmed',
                'notes' => $payload['notes'] ?? $lockedIntake->notes,
                'created_by' => $lockedIntake->uploaded_by ?? $approver->id,
                'confirmed_by' => $approver->id,
                'confirmed_at' => now(),
            ]);

            foreach ($payload['items'] as $row) {
                $qty = round((float) $row['quantity'], 3);
                $ingredient = $ingredients->get((int) ($row['ingredient_id'] ?? 0));
                $unit = UnitNormalizer::normalize($row['unit'] ?? null, '');
                if (! $ingredient || $qty <= 0 || $unit === '' || $unit !== UnitNormalizer::normalize($ingredient->unit, '')) {
                    throw ValidationException::withMessages(['items' => 'Periksa barang, jumlah dan satuan untuk '.$row['raw_name'].'.']);
                }
                $sellPrice = $pricing->price($ingredient->id, $unit);

                $resolvedCost = $ingredient instanceof Ingredient ? $ingredient->resolvePilotUnitCost() : null;
                $costPrice = $resolvedCost !== null ? round($resolvedCost, 2) : 0.0;
                $costSnapshot = $resolvedCost !== null ? round($resolvedCost, 4) : null;
                $poPrice = isset($row['po_unit_price']) && $row['po_unit_price'] !== null && (float) $row['po_unit_price'] > 0
                    ? round((float) $row['po_unit_price'], 2)
                    : null;

                $hasDiscrepancy = $poPrice !== null && $sellPrice > 0 && abs($poPrice - $sellPrice) > 1.0;

                SupplyOrderItem::create([
                    'supply_order_id' => $order->id,
                    'price_period_id' => $pricing->id,
                    'ingredient_id' => $ingredient?->id,
                    'raw_item_name' => trim((string) $row['raw_name']),
                    'unit' => $unit,
                    'quantity' => $qty,
                    'po_unit_price' => $poPrice,
                    'unit_sell_price' => $sellPrice,
                    'unit_cost_price' => $costPrice,
                    'unit_cost_snapshot' => $costSnapshot,
                    'subtotal_sell' => round($qty * $sellPrice, 2),
                    'subtotal_cost' => round($qty * ($costSnapshot ?? 0.0), 2),
                    'is_cost_complete' => $resolvedCost !== null,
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
                'nota_category' => $notaCategory,
                'external_po_number' => $order->external_po_number,
                'delivery_date' => $order->delivery_date,
                'parsed_payload' => array_merge($lockedIntake->parsed_payload ?? [], ['order_date' => $payload['order_date']]),
            ]);

            return $order->load(['customer', 'items.ingredient']);
        });
    }
}
