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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderIntakeApprovalService
{
    /**
     * Memastikan status dan versi tinjauan Admin cocok secara atomik sebelum mutasi.
     */
    public function assertReviewVersionMatches(OrderIntake $lockedIntake, ?int $expectedVersion): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        if ($lockedIntake->status === 'approved') {
            $lockedIntake->loadMissing(['approver:id,name', 'supplyOrder.confirmer:id,name']);
            $approverName = $lockedIntake->approver?->name
                ?? $lockedIntake->supplyOrder?->confirmer?->name
                ?? 'Admin lain';
            $approvedAt = ($lockedIntake->approved_at ?? $lockedIntake->supplyOrder?->confirmed_at)
                ?->timezone($tz)
                ->locale('id')
                ->translatedFormat('d M Y H:i');

            throw ValidationException::withMessages([
                'review_version' => "PO ini sudah disetujui oleh {$approverName}"
                    .($approvedAt ? " pada {$approvedAt}" : '')
                    .'. Persetujuan ganda diblokir dan koreksi lokal Anda tetap dipertahankan; muat ulang halaman untuk melihat pesanan terbaru.',
            ]);
        }

        if ($lockedIntake->status === 'rejected') {
            throw ValidationException::withMessages([
                'review_version' => 'PO ini sudah ditolak pada sesi lain. Koreksi lokal Anda tetap dipertahankan; muat ulang halaman untuk melihat status terbaru.',
            ]);
        }

        if ($lockedIntake->status !== 'needs_review') {
            throw ValidationException::withMessages([
                'status' => 'Hanya PO yang menunggu verifikasi Admin yang dapat diproses.',
            ]);
        }

        $currentVersion = $lockedIntake->reviewVersion();
        if (($expectedVersion !== null && $expectedVersion !== $currentVersion)
            || ($expectedVersion === null && $lockedIntake->hasReviewDraft())) {
            $lockedIntake->loadMissing('reviewer:id,name');
            $reviewerName = $lockedIntake->reviewer?->name;
            $reviewedAt = $lockedIntake->reviewed_at?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i');
            $actorFragment = $reviewerName !== null ? " oleh {$reviewerName}" : ' pada sesi lain';

            throw ValidationException::withMessages([
                'review_version' => "Draf tinjauan sudah diperbarui ke v{$currentVersion}{$actorFragment}"
                    .($reviewedAt ? " pada {$reviewedAt}" : '')
                    .'. Koreksi lokal Anda tetap dipertahankan; muat ulang data terbaru sebelum menyimpan atau menyetujui.',
            ]);
        }
    }

    /**
     * Menyimpan draf tinjauan PO khusus Admin tanpa menyetujui PO, membuat nota, mengubah stok, atau menimpa sumber asli.
     *
     * @param  array{
     *     review_version: int|string,
     *     external_po_number?: ?string,
     *     nota_category?: ?string,
     *     delivery_date?: ?string,
     *     corrected_order_date?: ?string,
     *     order_date_correction_reason?: ?string,
     *     notes?: ?string,
     *     items: list<array{
     *         raw_name?: ?string,
     *         ingredient_id?: int|string|null,
     *         unit?: ?string,
     *         quantity?: float|int|string|null,
     *         po_unit_price?: float|int|string|null,
     *         nota_category?: ?string,
     *         notes?: ?string
     *     }>
     * }  $payload
     */
    public function saveReviewDraft(OrderIntake $intake, array $payload, User $reviewer): OrderIntake
    {
        return DB::transaction(function () use ($intake, $payload, $reviewer): OrderIntake {
            /** @var OrderIntake $lockedIntake */
            $lockedIntake = OrderIntake::query()->lockForUpdate()->findOrFail($intake->id);

            if ($lockedIntake->status === 'customer_draft') {
                abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
            }

            $this->assertReviewVersionMatches($lockedIntake, (int) $payload['review_version']);

            $baseOrderDate = $lockedIntake->effectiveOrderDate();
            $deliveryDate = isset($payload['delivery_date']) && trim((string) $payload['delivery_date']) !== ''
                ? OrderIntake::validIsoDate((string) $payload['delivery_date'])
                : null;
            $rawCorrected = isset($payload['corrected_order_date']) && trim((string) $payload['corrected_order_date']) !== ''
                ? OrderIntake::validIsoDate((string) $payload['corrected_order_date'])
                : null;
            $correctionReason = isset($payload['order_date_correction_reason']) && trim((string) $payload['order_date_correction_reason']) !== ''
                ? trim((string) $payload['order_date_correction_reason'])
                : null;

            if ($rawCorrected !== null && $deliveryDate !== null && $rawCorrected > $deliveryDate) {
                throw ValidationException::withMessages([
                    'corrected_order_date' => 'Tanggal koreksi acuan harga tidak boleh melebihi tanggal pengiriman.',
                ]);
            }

            $correctedOrderDate = ($rawCorrected !== null && ($rawCorrected !== $baseOrderDate || $correctionReason !== null))
                ? $rawCorrected
                : null;

            $normalizedItems = [];
            foreach ((array) ($payload['items'] ?? []) as $row) {
                $rawUnit = trim((string) ($row['unit'] ?? ''));
                $unit = $rawUnit !== '' ? UnitNormalizer::normalize($rawUnit) : '';
                $ingredientId = isset($row['ingredient_id']) && $row['ingredient_id'] !== '' && $row['ingredient_id'] !== null
                    ? (int) $row['ingredient_id']
                    : null;
                $quantity = isset($row['quantity']) && $row['quantity'] !== '' && $row['quantity'] !== null
                    ? round((float) $row['quantity'], 3)
                    : null;
                $poUnitPrice = isset($row['po_unit_price']) && $row['po_unit_price'] !== '' && $row['po_unit_price'] !== null
                    ? round((float) $row['po_unit_price'], 2)
                    : null;
                $rowCategory = isset($row['nota_category']) && trim((string) $row['nota_category']) !== ''
                    ? trim((string) $row['nota_category'])
                    : null;
                $rowNotes = isset($row['notes']) && trim((string) $row['notes']) !== ''
                    ? trim((string) $row['notes'])
                    : null;

                $normalizedItems[] = [
                    'raw_name' => trim((string) ($row['raw_name'] ?? '')),
                    'ingredient_id' => $ingredientId,
                    'unit' => $unit,
                    'quantity' => $quantity,
                    'po_unit_price' => $poUnitPrice,
                    'nota_category' => $rowCategory,
                    'notes' => $rowNotes,
                ];
            }

            $externalPo = isset($payload['external_po_number']) && trim((string) $payload['external_po_number']) !== ''
                ? trim((string) $payload['external_po_number'])
                : null;
            $notaCategory = isset($payload['nota_category']) && trim((string) $payload['nota_category']) !== ''
                ? trim((string) $payload['nota_category'])
                : null;
            $notes = isset($payload['notes']) && trim((string) $payload['notes']) !== ''
                ? trim((string) $payload['notes'])
                : null;

            $lockedIntake->update([
                'review_draft' => [
                    'external_po_number' => $externalPo,
                    'nota_category' => $notaCategory,
                    'delivery_date' => $deliveryDate,
                    'corrected_order_date' => $correctedOrderDate,
                    'order_date_correction_reason' => $correctionReason,
                    'notes' => $notes,
                    'items' => $normalizedItems,
                ],
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_version' => $lockedIntake->reviewVersion() + 1,
            ]);

            return $lockedIntake->fresh(['reviewer:id,name']);
        });
    }

    /**
     * Menyetujui draft intake menjadi 1 atau beberapa SupplyOrder resmi (memecah otomatis bila 1 PO memuat >1 peruntukan)
     * serta menyimpan alias RS baru secara atomik.
     *
     * @param  array{
     *     review_version?: int|string|null,
     *     external_po_number?: ?string,
     *     nota_category?: ?string,
     *     order_date: string,
     *     delivery_date: string,
     *     notes?: ?string,
     *     confirmed_price_source?: ?string,
     *     corrected_order_date?: ?string,
     *     order_date_correction_reason?: ?string,
     *     items: list<array{
     *         raw_name: string,
     *         ingredient_id: int,
     *         unit: string,
     *         quantity: float|int|string,
     *         po_unit_price?: float|int|string|null,
     *         unit_sell_price?: float|int|string|null,
     *         nota_category?: ?string,
     *         save_alias?: bool,
     *         notes?: ?string
     *     }>
     * }  $payload
     */
    public function approve(OrderIntake $intake, array $payload, User $approver): SupplyOrder
    {
        /** @var SupplyOrder $primary */
        $primary = $this->approveMany($intake, $payload, $approver)->firstOrFail();

        return $primary;
    }

    /**
     * @return Collection<int, SupplyOrder>
     */
    public function approveMany(OrderIntake $intake, array $payload, User $approver): Collection
    {
        return DB::transaction(function () use ($intake, $payload, $approver): Collection {
            /** @var OrderIntake $lockedIntake */
            $lockedIntake = OrderIntake::query()->lockForUpdate()->findOrFail($intake->id);

            $expectedVersion = array_key_exists('review_version', $payload) && $payload['review_version'] !== null && $payload['review_version'] !== ''
                ? (int) $payload['review_version']
                : null;

            if ($expectedVersion !== null || $lockedIntake->hasReviewDraft()) {
                $this->assertReviewVersionMatches($lockedIntake, $expectedVersion);
            } elseif ($lockedIntake->status !== 'needs_review') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya PO yang menunggu verifikasi Admin yang dapat disetujui.',
                ]);
            }

            $deliveryDate = Carbon::parse($payload['delivery_date'])->toDateString();
            $hasSystemPo = isset($lockedIntake->parsed_payload['po_number']) && trim((string) $lockedIntake->parsed_payload['po_number']) !== '';
            $baseOrderDate = $hasSystemPo
                ? $lockedIntake->effectiveOrderDate()
                : (OrderIntake::validIsoDate($payload['order_date'] ?? null) ?? $lockedIntake->effectiveOrderDate());

            $rawCorrectedDate = isset($payload['corrected_order_date']) && trim((string) $payload['corrected_order_date']) !== ''
                ? trim((string) $payload['corrected_order_date'])
                : null;
            $correctedDate = null;
            $correctionReason = trim((string) ($payload['order_date_correction_reason'] ?? ''));

            if ($rawCorrectedDate !== null) {
                $correctedDate = OrderIntake::validIsoDate($rawCorrectedDate);
                if ($correctedDate === null) {
                    throw ValidationException::withMessages([
                        'corrected_order_date' => 'Format tanggal koreksi acuan harga harus YYYY-MM-DD.',
                    ]);
                }
                if ($correctedDate !== $baseOrderDate) {
                    if ($correctionReason === '') {
                        throw ValidationException::withMessages([
                            'order_date_correction_reason' => 'Alasan koreksi tanggal acuan harga wajib diisi.',
                        ]);
                    }
                    $effectiveOrderDate = $correctedDate;
                } else {
                    $effectiveOrderDate = $baseOrderDate;
                    $correctedDate = null;
                }
            } else {
                $effectiveOrderDate = $baseOrderDate;
            }

            if ($effectiveOrderDate > $deliveryDate) {
                throw ValidationException::withMessages([
                    $correctedDate !== null ? 'corrected_order_date' : 'order_date' => 'Tanggal acuan harga tidak boleh melebihi tanggal pengiriman.',
                ]);
            }

            $ingredientIds = collect($payload['items'])
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->all();

            $ingredients = Ingredient::query()->where('is_active', true)->whereIn('id', $ingredientIds)->get()->keyBy('id');
            $pricing = PricePeriodService::quote($effectiveOrderDate, (int) $lockedIntake->customer_id);
            $pricing->checkConfirmation($payload['confirmed_price_source'] ?? null);

            $customer = Customer::query()->lockForUpdate()->findOrFail($lockedIntake->customer_id);
            $defaultNotaCategory = trim((string) (array_key_exists('nota_category', $payload)
                ? $payload['nota_category'] : $lockedIntake->nota_category));
            $defaultNotaCategory = $defaultNotaCategory === '' ? null : $defaultNotaCategory;

            $groups = [];
            foreach ($payload['items'] as $row) {
                $rowCategory = array_key_exists('nota_category', $row)
                    ? trim((string) ($row['nota_category'] ?? ''))
                    : '';
                $effectiveCategory = $rowCategory !== '' ? $rowCategory : $defaultNotaCategory;
                $groupKey = $effectiveCategory !== null ? 'category:'.mb_strtolower($effectiveCategory) : 'null:';

                if (! isset($groups[$groupKey])) {
                    $groups[$groupKey] = [
                        'category' => $effectiveCategory,
                        'items' => [],
                    ];
                }
                $groups[$groupKey]['items'][] = $row;
            }

            $externalPo = isset($payload['external_po_number']) && trim((string) $payload['external_po_number']) !== ''
                ? trim((string) $payload['external_po_number'])
                : $lockedIntake->external_po_number;
            $orderDateCarbon = Carbon::parse($effectiveOrderDate);

            $createdOrders = collect();
            $groupIndex = 0;

            foreach ($groups as $group) {
                $groupCategory = $group['category'];
                $orderNumber = $groupIndex === 0
                    ? ($customer->nota_code ? ($lockedIntake->parsed_payload['po_number'] ?? OrderIntake::poNumber($customer, true)) : SupplyOrder::generateOrderNumber())
                    : ($customer->nota_code ? OrderIntake::poNumber($customer, true) : SupplyOrder::generateOrderNumber());

                $order = SupplyOrder::create([
                    'order_number' => $orderNumber,
                    'nota_number' => SupplyOrder::generateNotaNumber($customer, $groupCategory, $orderDateCarbon),
                    'nota_category' => $groupCategory,
                    'customer_id' => $lockedIntake->customer_id,
                    'intake_id' => $lockedIntake->id,
                    'external_po_number' => $externalPo,
                    'source_type' => $lockedIntake->source_type,
                    'order_date' => $effectiveOrderDate,
                    'delivery_date' => $deliveryDate,
                    'status' => 'confirmed',
                    'notes' => $payload['notes'] ?? $lockedIntake->notes,
                    'created_by' => $lockedIntake->uploaded_by ?? $approver->id,
                    'confirmed_by' => $approver->id,
                    'confirmed_at' => now(),
                ]);

                foreach ($group['items'] as $row) {
                    $qty = round((float) $row['quantity'], 3);
                    $ingredient = $ingredients->get((int) ($row['ingredient_id'] ?? 0));
                    $unit = UnitNormalizer::normalize($row['unit']);
                    if (! $ingredient || $qty <= 0 || $unit !== UnitNormalizer::normalize($ingredient->unit)) {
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
                        'ingredient_id' => $ingredient->id,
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
                $createdOrders->push($order->load(['customer', 'items.ingredient']));
                $groupIndex++;
            }

            /** @var SupplyOrder $primaryOrder */
            $primaryOrder = $createdOrders->first();
            $summaryCategory = $createdOrders->count() === 1
                ? $primaryOrder->nota_category
                : 'Campuran ('.$createdOrders->count().')';

            $existingPayload = is_array($lockedIntake->parsed_payload) ? $lockedIntake->parsed_payload : [];
            $nextPayload = array_merge($existingPayload, [
                'order_date' => $effectiveOrderDate,
                'split_supply_order_ids' => $createdOrders->pluck('id')->all(),
            ]);

            if ($correctedDate !== null) {
                $nextPayload['order_date_corrected_from'] = $baseOrderDate;
                $nextPayload['order_date_correction_reason'] = $correctionReason;
                $nextPayload['order_date_corrected_by'] = $approver->id;
                $nextPayload['order_date_corrected_at'] = now((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String();
            }

            $lockedIntake->update([
                'status' => 'approved',
                'supply_order_id' => $primaryOrder->id,
                'nota_category' => $summaryCategory,
                'external_po_number' => $primaryOrder->external_po_number,
                'delivery_date' => $primaryOrder->delivery_date,
                'parsed_payload' => $nextPayload,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'review_version' => $lockedIntake->reviewVersion() + 1,
            ]);

            return $createdOrders;
        });
    }
}
