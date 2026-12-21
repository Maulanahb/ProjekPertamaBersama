<?php

namespace App\Services;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PtMas\OperationalEvidence;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class MaterialReceiptService
{
    /**
     * Membuat draft penerimaan bahan oleh Admin (berstatus Menunggu Konfirmasi Gudang).
     * Belum menambah stok bahan dan belum mencatat mutasi Kartu Stok sebelum dikonfirmasi Gudang.
     *
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $creator): MaterialReceipt
    {
        return DB::transaction(function () use ($data, $creator): MaterialReceipt {
            $receiptDate = Carbon::parse((string) $data['receipt_date']);
            $receiptNumber = MaterialReceipt::generateReceiptNumber($receiptDate);
            $meta = $this->resolveHeaderMetadata($data);
            $normalizedRows = $this->normalizeDetailRows(
                $data['items'] ?? [],
                $meta['po'],
                $data['notes'] ?? null
            );

            $receipt = MaterialReceipt::create([
                'submission_key' => $data['submission_key'] ?? null,
                'receipt_fingerprint' => $data['receipt_fingerprint'] ?? null,
                'purchase_review' => $this->purchaseReview($data),
                'purchase_order_id' => $meta['po_id'],
                'supplier_id' => $meta['supplier_id'],
                'supplier_name_snapshot' => $meta['supplier_name_snapshot'],
                'po_number_snapshot' => $meta['po_number_snapshot'],
                'created_by' => $creator->id,
                'received_by' => null,
                'status' => MaterialReceiptStatus::PendingConfirmation->value,
                'receipt_number' => $receiptNumber,
                'receipt_date' => $receiptDate->format('Y-m-d'),
                'purchase_date' => ! empty($data['purchase_date'])
                    ? Carbon::parse((string) $data['purchase_date'])->format('Y-m-d')
                    : $meta['po']?->order_date?->format('Y-m-d'),
                'notes' => $data['notes'] ?? null,
            ]);

            $this->persistDetailRows($receipt, $normalizedRows);

            Log::info('material_receipt.created_draft', [
                'actor_id' => $creator->id,
                'material_receipt_id' => $receipt->id,
                'receipt_number' => $receipt->receipt_number,
                'purchase_order_id' => $receipt->purchase_order_id,
                'supplier_id' => $receipt->supplier_id,
            ]);

            OperationalEvidence::save($data['evidence'] ?? null, 'receipt', $receipt->id);

            return $receipt->fresh(['purchaseOrder.vendor', 'supplier', 'creator', 'details.ingredient']);
        });
    }

    /**
     * Memperbarui draft penerimaan bahan yang masih Menunggu Konfirmasi Gudang (khusus Admin).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(MaterialReceipt $receipt, array $data, User $actor): MaterialReceipt
    {
        return DB::transaction(function () use ($receipt, $data, $actor): MaterialReceipt {
            /** @var MaterialReceipt $locked */
            $locked = MaterialReceipt::query()
                ->where('id', $receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPendingConfirmation()) {
                throw ValidationException::withMessages([
                    'status' => 'Penerimaan bahan yang sudah dikonfirmasi, ditolak, atau dibatalkan sudah terkunci dan tidak dapat diedit.',
                ]);
            }

            $receiptDate = Carbon::parse((string) $data['receipt_date']);
            $meta = $this->resolveHeaderMetadata($data);
            $normalizedRows = $this->normalizeDetailRows(
                $data['items'] ?? [],
                $meta['po'],
                $data['notes'] ?? null
            );

            $purchaseDate = array_key_exists('purchase_date', $data)
                ? (! empty($data['purchase_date'])
                    ? Carbon::parse((string) $data['purchase_date'])->format('Y-m-d')
                    : $meta['po']?->order_date?->format('Y-m-d'))
                : ($locked->purchase_date?->format('Y-m-d') ?? $meta['po']?->order_date?->format('Y-m-d'));

            $locked->update([
                'purchase_order_id' => $meta['po_id'],
                'supplier_id' => $meta['supplier_id'],
                'supplier_name_snapshot' => $meta['supplier_name_snapshot'],
                'po_number_snapshot' => $meta['po_number_snapshot'],
                'receipt_date' => $receiptDate->format('Y-m-d'),
                'purchase_date' => $purchaseDate,
                'purchase_review' => $this->purchaseReview($data),
                'notes' => $data['notes'] ?? null,
            ]);

            $locked->details()->forceDelete();
            $this->persistDetailRows($locked, $normalizedRows);

            Log::info('material_receipt.updated_draft', [
                'actor_id' => $actor->id,
                'material_receipt_id' => $locked->id,
                'receipt_number' => $locked->receipt_number,
            ]);

            return $locked->fresh(['purchaseOrder.vendor', 'supplier', 'creator', 'details.ingredient']);
        });
    }

    /**
     * Membatalkan draft penerimaan bahan yang masih Menunggu Konfirmasi Gudang (khusus Admin).
     */
    public function cancelDraft(MaterialReceipt $receipt, User $actor, ?string $reason = null): MaterialReceipt
    {
        return DB::transaction(function () use ($receipt, $actor, $reason): MaterialReceipt {
            /** @var MaterialReceipt $locked */
            $locked = MaterialReceipt::query()
                ->where('id', $receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPendingConfirmation()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya draft penerimaan yang masih Menunggu Konfirmasi Gudang yang dapat dibatalkan.',
                ]);
            }

            $cleanReason = trim((string) ($reason ?? ''));

            $locked->update([
                'status' => MaterialReceiptStatus::Cancelled->value,
                'receipt_fingerprint' => null,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $cleanReason !== '' ? $cleanReason : null,
            ]);

            Log::info('material_receipt.cancelled', [
                'actor_id' => $actor->id,
                'material_receipt_id' => $locked->id,
                'receipt_number' => $locked->receipt_number,
                'reason' => $cleanReason !== '' ? $cleanReason : null,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Mengonfirmasi penerimaan bahan oleh Gudang: menambah stok kondisi Baik,
     * mencatat Kartu Stok, memperbarui status PO, dan mengunci penerimaan secara atomik.
     */
    public function confirmReceipt(MaterialReceipt $receipt, User $confirmer, ?string $confirmationNotes = null): MaterialReceipt
    {
        return DB::transaction(function () use ($receipt, $confirmer, $confirmationNotes): MaterialReceipt {
            /** @var MaterialReceipt $locked */
            $locked = MaterialReceipt::query()
                ->where('id', $receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isConfirmed()) {
                throw ValidationException::withMessages([
                    'status' => 'Penerimaan bahan ini sudah dikonfirmasi sebelumnya (konfirmasi ganda ditolak).',
                ]);
            }

            if ($locked->isRejected()) {
                throw ValidationException::withMessages([
                    'status' => 'Penerimaan bahan yang sudah ditolak tidak dapat dikonfirmasi ulang.',
                ]);
            }

            if (! $locked->isPendingConfirmation()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya penerimaan berstatus Menunggu Konfirmasi Gudang yang dapat dikonfirmasi.',
                ]);
            }

            /** @var PurchaseOrder|null $lockedPo */
            $lockedPo = null;
            if ($locked->purchase_order_id !== null) {
                $lockedPo = PurchaseOrder::query()
                    ->where('id', $locked->purchase_order_id)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedPo) {
                    throw ValidationException::withMessages([
                        'purchase_order_id' => 'Purchase Order terkait penerimaan ini tidak ditemukan.',
                    ]);
                }

                if ($lockedPo->status === PurchaseOrderStatus::Cancelled) {
                    throw ValidationException::withMessages([
                        'status' => 'Penerimaan bahan tidak dapat dikonfirmasi karena Purchase Order terkait sudah dibatalkan.',
                    ]);
                }

                if ($lockedPo->status === PurchaseOrderStatus::Received) {
                    throw ValidationException::withMessages([
                        'status' => 'Purchase Order terkait sudah berstatus Diterima Penuh dan tidak dapat menerima konfirmasi tambahan.',
                    ]);
                }
            }

            $locked->load([
                'purchaseOrder.vendor',
                'purchaseOrder.details',
                'purchaseOrder.materialReceipts.details',
                'supplier',
                'details.ingredient',
            ]);

            $cleanConfirmNotes = trim((string) ($confirmationNotes ?? ''));
            $effectiveNotes = $cleanConfirmNotes !== '' ? $cleanConfirmNotes : trim((string) ($locked->notes ?? ''));

            if ($locked->purchaseOrder && $locked->purchaseOrder->details->isNotEmpty() && $effectiveNotes === '') {
                $this->validateRemainingPoQuantities($locked->purchaseOrder, $locked->details);
            }

            $supplierName = $locked->resolvedSupplierName();
            $poNumber = $locked->resolvedPoNumber();

            $sortedIngredientIds = $locked->details
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Ingredient> $lockedIngredients */
            $lockedIngredients = $sortedIngredientIds !== []
                ? Ingredient::withTrashed()
                    ->whereIn('id', $sortedIngredientIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            foreach ($locked->details as $detail) {
                /** @var Ingredient|null $ingredient */
                $ingredient = $detail->ingredient_id !== null
                    ? $lockedIngredients->get((int) $detail->ingredient_id)
                    : null;
                $snapshotName = $detail->ingredient_name_snapshot ?: ($ingredient?->name ?? 'Bahan #'.$detail->ingredient_id);
                if ($detail->ingredient_name_snapshot !== $snapshotName) {
                    $detail->update(['ingredient_name_snapshot' => $snapshotName]);
                }

                $quantity = (float) $detail->quantity;
                if ($detail->condition->isAccepted() && $quantity > 0) {
                    $qtyInBase = $quantity;
                    $factor = 1.0;
                    $sameUnit = true;

                    if ($ingredient) {
                        $sameUnit = UnitNormalizer::normalize((string) $detail->unit) === UnitNormalizer::normalize((string) $ingredient->unit);
                        $factor = $sameUnit ? 1.0 : app(UnitConverter::class)->convert(1.0, (string) $detail->unit, (string) $ingredient->unit);
                        if ($factor === null || $factor <= 0) {
                            throw ValidationException::withMessages([
                                'items' => "Satuan penerimaan ({$detail->unit}) untuk {$snapshotName} tidak kompatibel dengan satuan master ({$ingredient->unit}).",
                            ]);
                        }
                        $rawQtyInBase = $quantity * $factor;
                        $qtyInBase = round($rawQtyInBase, 2);
                        if ($qtyInBase <= 0 || abs($rawQtyInBase - $qtyInBase) > 1e-9) {
                            throw ValidationException::withMessages([
                                'items' => "Jumlah penerimaan ({$quantity} {$detail->unit}) untuk {$snapshotName} tidak dapat direpresentasikan pada presisi 2 desimal satuan master ({$ingredient->unit}). Gunakan kelipatan minimal 0,01 {$ingredient->unit}.",
                            ]);
                        }
                    }

                    $sourceSuffix = $poNumber ? " · PO {$poNumber}" : ' · Penerimaan Langsung';
                    $supplierSuffix = $supplierName ? " · Supplier: {$supplierName}" : '';
                    $conversionSuffix = ($ingredient && ! $sameUnit) ? " (dari {$quantity} {$detail->unit})" : '';
                    $txNote = "Penerimaan bahan masuk ({$locked->receipt_number}){$conversionSuffix}{$sourceSuffix}{$supplierSuffix}";

                    IngredientStockTransaction::create([
                        'ingredient_id' => $detail->ingredient_id,
                        'transaction_type' => 'in',
                        'quantity' => $qtyInBase,
                        'transaction_date' => $locked->receipt_date->toDateString(),
                        'reference_type' => 'material_receipt',
                        'reference_id' => $locked->id,
                        'notes' => $txNote,
                        'created_by' => $confirmer->id,
                    ]);

                    if ($ingredient) {
                        $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                        $newStock = round($prevStock + $qtyInBase, 2);

                        $stockUpdates = ['current_stock' => $newStock];
                        if ($detail->unit_price === null) {
                            $stockUpdates['average_unit_cost'] = null;
                            $stockUpdates['inventory_value'] = null;
                            $stockUpdates['cost_incomplete'] = true;
                        } else {
                            $unitCostInBase = (float) $detail->unit_price / $factor;
                            $incomingVal = round($qtyInBase * $unitCostInBase, 2);
                            $prevVal = null;

                            if ($prevStock <= 0.0001) {
                                $prevVal = 0.0;
                            } elseif ($ingredient->cost_incomplete) {
                                $prevVal = null;
                            } elseif ($ingredient->inventory_value !== null) {
                                $prevVal = (float) $ingredient->inventory_value;
                            } elseif ($ingredient->average_unit_cost !== null) {
                                $prevVal = round($prevStock * (float) $ingredient->average_unit_cost, 2);
                            }

                            if ($prevVal !== null) {
                                $newVal = round($prevVal + $incomingVal, 2);
                                $stockUpdates['inventory_value'] = $newVal;
                                $stockUpdates['average_unit_cost'] = $newStock > 0 ? round($newVal / $newStock, 4) : 0.0;
                                $stockUpdates['cost_incomplete'] = false;
                            } else {
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['inventory_value'] = null;
                                $stockUpdates['cost_incomplete'] = true;
                            }
                        }

                        $ingredient->update($stockUpdates);
                        $ingredient->refresh();
                    }
                }
            }

            $locked->update([
                'status' => MaterialReceiptStatus::Confirmed->value,
                'confirmed_by' => $confirmer->id,
                'confirmed_at' => now(),
                'confirmation_notes' => $cleanConfirmNotes !== '' ? $cleanConfirmNotes : null,
                'received_by' => $confirmer->id,
                'supplier_name_snapshot' => $supplierName,
                'po_number_snapshot' => $poNumber,
            ]);

            if ($lockedPo !== null) {
                $lockedPo->refresh()->load(['details', 'materialReceipts.details']);
                if ($lockedPo->status !== PurchaseOrderStatus::Cancelled) {
                    if ($lockedPo->details->isEmpty()) {
                        $lockedPo->update(['status' => PurchaseOrderStatus::Received]);
                    } else {
                        $progress = $lockedPo->receiptProgress();
                        $newStatus = $progress['is_fully_received']
                            ? PurchaseOrderStatus::Received
                            : PurchaseOrderStatus::PartiallyReceived;
                        $lockedPo->update(['status' => $newStatus]);
                    }
                }
            }

            Log::info('material_receipt.confirmed', [
                'actor_id' => $confirmer->id,
                'material_receipt_id' => $locked->id,
                'receipt_number' => $locked->receipt_number,
                'purchase_order_id' => $locked->purchase_order_id,
            ]);

            return $locked->fresh(['purchaseOrder.vendor', 'supplier', 'creator', 'confirmer', 'details.ingredient']);
        });
    }

    /**
     * Menolak penerimaan bahan oleh Gudang dengan alasan wajib tanpa mengubah stok maupun PO.
     */
    public function rejectReceipt(MaterialReceipt $receipt, User $rejecter, string $reason): MaterialReceipt
    {
        return DB::transaction(function () use ($receipt, $rejecter, $reason): MaterialReceipt {
            /** @var MaterialReceipt $locked */
            $locked = MaterialReceipt::query()
                ->where('id', $receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isConfirmed()) {
                throw ValidationException::withMessages([
                    'status' => 'Penerimaan bahan yang sudah dikonfirmasi tidak dapat ditolak.',
                ]);
            }

            if ($locked->isRejected()) {
                throw ValidationException::withMessages([
                    'status' => 'Penerimaan bahan ini sudah ditolak sebelumnya.',
                ]);
            }

            if (! $locked->isPendingConfirmation()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya penerimaan berstatus Menunggu Konfirmasi Gudang yang dapat ditolak.',
                ]);
            }

            $cleanReason = trim($reason);

            $locked->update([
                'status' => MaterialReceiptStatus::Rejected->value,
                'receipt_fingerprint' => null,
                'rejected_by' => $rejecter->id,
                'rejected_at' => now(),
                'rejection_reason' => $cleanReason,
            ]);

            Log::info('material_receipt.rejected', [
                'actor_id' => $rejecter->id,
                'material_receipt_id' => $locked->id,
                'receipt_number' => $locked->receipt_number,
                'purchase_order_id' => $locked->purchase_order_id,
                'rejection_reason' => $cleanReason,
            ]);

            return $locked->fresh(['purchaseOrder.vendor', 'supplier', 'creator', 'rejecter', 'details.ingredient']);
        });
    }

    /**
     * Resolusi header PO, supplier, dan snapshot awal untuk draft/edit penerimaan.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     po_id: int|null,
     *     po: PurchaseOrder|null,
     *     po_number_snapshot: string|null,
     *     supplier_id: int|null,
     *     supplier_name_snapshot: string|null
     * }
     */
    private function resolveHeaderMetadata(array $data): array
    {
        $poId = ! empty($data['purchase_order_id']) ? (int) $data['purchase_order_id'] : null;
        $po = $poId !== null
            ? PurchaseOrder::with(['vendor', 'details', 'materialReceipts.details'])->findOrFail($poId)
            : null;

        $supplierId = $po?->vendor_id
            ?? (! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null);

        $supplierName = $data['shop'] ?? null;
        if ($po && $po->vendor) {
            $supplierName = $po->vendor->name;
        } elseif ($supplierId !== null) {
            $supplierName = Supplier::find($supplierId)?->name;
        }

        return [
            'po_id' => $po?->id,
            'po' => $po,
            'po_number_snapshot' => $po?->order_number,
            'supplier_id' => $supplierId,
            'supplier_name_snapshot' => $supplierName,
        ];
    }

    /**
     * Normalisasi baris input items menjadi daftar rincian per kondisi fisik beserta snapshot nama & harga.
     * Mendukung format split (good_quantity + damaged_quantity) maupun format legacy (quantity + condition).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array{
     *     ingredient_id: int,
     *     ingredient_name_snapshot: string,
     *     quantity: float,
     *     unit: string,
     *     unit_price: float|null,
     *     condition: MaterialCondition,
     *     notes: string|null
     * }>
     */
    private function normalizeDetailRows(array $items, ?PurchaseOrder $po, ?string $notes): array
    {
        $ingredientIds = collect($items)->pluck('ingredient_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $ingredientsMap = Ingredient::withTrashed()
            ->whereIn('id', $ingredientIds)
            ->get()
            ->keyBy('id');

        $poDetailMap = [];
        if ($po) {
            foreach ($po->details as $poDetail) {
                $poDetailMap[(int) $poDetail->ingredient_id] = [
                    'price' => $poDetail->price !== null ? (float) $poDetail->price : null,
                    'unit' => (string) $poDetail->unit,
                ];
            }
        }
        $converter = app(UnitConverter::class);

        $rows = [];
        foreach ($items as $item) {
            $ingredientId = (int) ($item['ingredient_id'] ?? 0);
            /** @var Ingredient|null $ingredient */
            $ingredient = $ingredientsMap->get($ingredientId);
            if (! $ingredient) {
                continue;
            }

            $unit = trim((string) ($item['unit'] ?? '')) ?: (string) $ingredient->unit;
            $hasExplicitPrice = array_key_exists('unit_price', $item) && $item['unit_price'] !== null && $item['unit_price'] !== '';
            if ($hasExplicitPrice) {
                $unitPrice = round((float) $item['unit_price'], 2);
            } elseif (isset($poDetailMap[$ingredientId]) && $poDetailMap[$ingredientId]['price'] !== null) {
                $poPrice = $poDetailMap[$ingredientId]['price'];
                $poUnit = $poDetailMap[$ingredientId]['unit'] ?: (string) $ingredient->unit;
                $samePoUnit = UnitNormalizer::normalize($unit) === UnitNormalizer::normalize($poUnit);
                if ($samePoUnit) {
                    $unitPrice = round($poPrice, 2);
                } else {
                    $factor = $converter->convert(1.0, $unit, $poUnit);
                    if ($factor === null || $factor <= 0) {
                        throw ValidationException::withMessages([
                            'items' => "Satuan penerimaan ({$unit}) untuk {$ingredient->name} tidak kompatibel dengan satuan PO ({$poUnit}).",
                        ]);
                    }
                    $convertedPrice = $poPrice * $factor;
                    if (abs(round($convertedPrice, 2) - $convertedPrice) > 1e-9) {
                        throw ValidationException::withMessages([
                            'items' => "Harga PO {$ingredient->name} ({$poUnit}) tidak dapat dikonversi tepat ke {$unit}. Isi harga satuan eksplisit dalam {$unit}.",
                        ]);
                    }
                    $unitPrice = round($convertedPrice, 2);
                }
            } else {
                $unitPrice = null;
            }
            $itemNotes = isset($item['notes']) && trim((string) $item['notes']) !== '' ? trim((string) $item['notes']) : null;

            $hasExplicitLegacy = isset($item['quantity']) && $item['quantity'] !== '' && (float) $item['quantity'] > 0;
            if ($hasExplicitLegacy && ! isset($item['good_quantity']) && ! isset($item['damaged_quantity'])) {
                $cond = MaterialCondition::tryFrom((string) ($item['condition'] ?? '')) ?? MaterialCondition::Baik;
                $rows[] = [
                    'ingredient_id' => $ingredientId,
                    'ingredient_name_snapshot' => $ingredient->name,
                    'quantity' => round((float) $item['quantity'], 3),
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'condition' => $cond,
                    'notes' => $itemNotes,
                ];

                continue;
            }

            $goodQty = isset($item['good_quantity']) && $item['good_quantity'] !== '' ? round((float) $item['good_quantity'], 3) : 0.0;
            $damagedQty = isset($item['damaged_quantity']) && $item['damaged_quantity'] !== '' ? round((float) $item['damaged_quantity'], 3) : 0.0;
            $damagedCond = MaterialCondition::tryFrom((string) ($item['damaged_condition'] ?? '')) ?? MaterialCondition::Rusak;
            if ($damagedCond === MaterialCondition::Baik) {
                $damagedCond = MaterialCondition::Rusak;
            }

            if ($goodQty > 0) {
                $rows[] = [
                    'ingredient_id' => $ingredientId,
                    'ingredient_name_snapshot' => $ingredient->name,
                    'quantity' => $goodQty,
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'condition' => MaterialCondition::Baik,
                    'notes' => $itemNotes,
                ];
            }

            if ($damagedQty > 0) {
                $rows[] = [
                    'ingredient_id' => $ingredientId,
                    'ingredient_name_snapshot' => $ingredient->name,
                    'quantity' => $damagedQty,
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'condition' => $damagedCond,
                    'notes' => $itemNotes,
                ];
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu baris bahan dengan jumlah diterima baik atau rusak lebih dari 0 wajib diisi.',
            ]);
        }

        if ($po && $po->details->isNotEmpty() && trim((string) ($notes ?? '')) === '') {
            $detailModels = collect($rows)->map(fn (array $row) => new MaterialReceiptDetail([
                'ingredient_id' => $row['ingredient_id'],
                'ingredient_name_snapshot' => $row['ingredient_name_snapshot'],
                'quantity' => $row['quantity'],
                'unit' => $row['unit'],
                'condition' => $row['condition'],
            ]));
            $this->validateRemainingPoQuantities($po, $detailModels);
        }

        return $rows;
    }

    private function purchaseReview(array $data): array
    {
        $rows = [];
        $total = 0;
        $difference = false;
        foreach ($data['items'] as $index => $row) {
            $received = round((float) ($row['good_quantity'] ?? $row['quantity'] ?? 0) + (float) ($row['damaged_quantity'] ?? 0), 3);
            $bought = (float) ($row['bought'] ?? $received);
            if ($bought < $received || (isset($row['bought']) && ! isset($row['unit_price']))) {
                throw ValidationException::withMessages(["items.$index.bought" => 'Periksa harga beli dan jumlah nota. Jumlah nota tidak boleh kurang dari jumlah diterima.']);
            }
            $subtotal = round($bought * round((float) ($row['unit_price'] ?? 0), 2), 2);
            $total += $subtotal;
            $difference = $difference || (isset($row['written']) && round($row['written'], 2) != $subtotal);
            $rows[] = ['ingredient_id' => $row['ingredient_id'], 'bought' => $bought, 'short' => round($bought - $received, 3), 'written' => $row['written'] ?? null, 'subtotal' => $subtotal];
        }
        $difference = $difference || (isset($data['invoice_total']) && round($data['invoice_total'], 2) != round($total, 2));
        if ($difference && empty($data['checked_difference'])) {
            throw ValidationException::withMessages(['invoice_total' => 'Periksa dan konfirmasi selisih nota sebelum menyimpan.']);
        }

        return ['source' => $data['source'] ?? 'manual', 'total' => $data['invoice_total'] ?? null, 'rows' => $rows, 'difference' => $difference];
    }

    private function persistDetailRows(MaterialReceipt $receipt, array $rows): void
    {
        foreach ($rows as $row) {
            MaterialReceiptDetail::create([
                'material_receipt_id' => $receipt->id,
                'ingredient_id' => $row['ingredient_id'],
                'ingredient_name_snapshot' => $row['ingredient_name_snapshot'],
                'quantity' => $row['quantity'],
                'unit' => $row['unit'],
                'unit_price' => $row['unit_price'],
                'condition' => $row['condition'],
                'notes' => $row['notes'],
            ]);
        }
    }

    /**
     * Validasi bahwa jumlah kondisi Baik tidak melebihi sisa PO terkonfirmasi kecuali disertai catatan alasan.
     *
     * @param  iterable<int, MaterialReceiptDetail>  $details
     */
    private function validateRemainingPoQuantities(PurchaseOrder $po, iterable $details): void
    {
        $po->loadMissing(['details.ingredient:id,unit', 'materialReceipts.details']);
        $progressBefore = $po->receiptProgress();
        $converter = app(UnitConverter::class);
        $poUnits = [];
        foreach ($po->details as $poDetail) {
            $ingId = (int) $poDetail->ingredient_id;
            if (! isset($poUnits[$ingId])) {
                $poUnits[$ingId] = (string) ($poDetail->unit ?: ($poDetail->ingredient?->unit ?? ''));
            }
        }

        $incomingGood = [];

        foreach ($details as $detail) {
            if ($detail->condition->isAccepted()) {
                $ingId = (int) $detail->ingredient_id;
                $qty = (float) $detail->quantity;
                $targetUnit = $poUnits[$ingId] ?? '';
                if ($targetUnit !== '') {
                    $sameUnit = UnitNormalizer::normalize((string) $detail->unit) === UnitNormalizer::normalize($targetUnit);
                    $factor = $sameUnit ? 1.0 : $converter->convert(1.0, (string) $detail->unit, $targetUnit);
                    if ($factor === null || $factor <= 0) {
                        $itemName = $detail->ingredient_name_snapshot ?: ($detail->ingredient?->name ?? 'Bahan #'.$ingId);
                        throw ValidationException::withMessages([
                            'items' => "Satuan penerimaan ({$detail->unit}) untuk {$itemName} tidak kompatibel dengan satuan PO ({$targetUnit}).",
                        ]);
                    }
                    $qty = round($qty * $factor, 4);
                }
                $incomingGood[$ingId] = ($incomingGood[$ingId] ?? 0.0) + $qty;
            }
        }

        foreach ($incomingGood as $ingId => $qtyGood) {
            if (isset($progressBefore['items'][$ingId])) {
                $remaining = $progressBefore['items'][$ingId]['remaining'];
                if ($qtyGood > $remaining + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah diterima baik ({$qtyGood}) melebihi sisa PO ({$remaining}). Tambahkan catatan alasan bila kelebihan penerimaan disetujui.",
                    ]);
                }
            }
        }
    }
}
