<?php

namespace App\Services;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialRequest;
use App\Models\ProductionMaterialUsage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaterialRequestFulfillmentService
{
    /**
     * Menyetujui permintaan bahan tanpa langsung mengeluarkan stok (status: Disetujui, Menunggu Pengiriman).
     */
    public function approveWithoutDelivery(MaterialRequest $materialRequest, User $actor, ?string $notes = null): MaterialRequest
    {
        return DB::transaction(function () use ($materialRequest, $actor, $notes): MaterialRequest {
            /** @var MaterialRequest $lockedRequest */
            $lockedRequest = MaterialRequest::query()
                ->where('id', $materialRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedRequest->canBeApprovedWithoutDelivery()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya permintaan bahan berstatus Menunggu Verifikasi yang dapat disetujui untuk menunggu pengiriman.',
                ]);
            }

            $lockedRequest->status = MaterialRequestStatus::ApprovedWaitingDelivery->value;
            $lockedRequest->approved_by = $actor->id;
            $lockedRequest->approved_at = now();

            if ($notes !== null && trim($notes) !== '') {
                $trimmed = trim($notes);
                $lockedRequest->notes = $lockedRequest->notes
                    ? $lockedRequest->notes."\nCatatan Persetujuan Gudang: ".$trimmed
                    : 'Catatan Persetujuan Gudang: '.$trimmed;
            }

            $lockedRequest->save();

            return $lockedRequest;
        });
    }

    /**
     * Melakukan pengeluaran bahan (stock-out awal maupun stock-out susulan) secara atomik pada Material Request yang sama.
     *
     * @param  array<int, array{detail_id: int|string, issued_quantity: float|int|string}>  $items
     * @return array{material_request: MaterialRequest, batch_number: int, is_fulfilled: bool, total_issued: float}
     */
    public function issueStock(MaterialRequest $materialRequest, array $items, User $actor, ?string $notes = null): array
    {
        return DB::transaction(function () use ($materialRequest, $items, $actor, $notes): array {
            /** @var MaterialRequest $lockedRequest */
            $lockedRequest = MaterialRequest::query()
                ->with(['productionPlan'])
                ->where('id', $materialRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedRequest->canBeIssued()) {
                $message = $lockedRequest->isRejected()
                    ? 'Permintaan bahan yang sudah ditolak tidak dapat diverifikasi atau dikeluarkan stoknya.'
                    : 'Permintaan bahan ini sudah terpenuhi penuh sebelumnya dan tidak dapat dikeluarkan stok dua kali.';

                throw ValidationException::withMessages([
                    'status' => $message,
                ]);
            }

            $itemsByDetailId = collect($items)->keyBy(fn (array $row): int => (int) $row['detail_id']);
            $details = $lockedRequest->details()->with('ingredient')->orderBy('id')->get();

            // Hitung nomor batch pengiriman berdasarkan riwayat transaksi stock-out MR ini
            $existingBatchCount = (int) IngredientStockTransaction::query()
                ->where('reference_type', 'material_request')
                ->where('reference_id', $lockedRequest->id)
                ->where('transaction_type', 'out')
                ->selectRaw('COUNT(DISTINCT created_at) as batch_count')
                ->value('batch_count');

            $batchNumber = $existingBatchCount + 1;
            $batchLabel = $batchNumber === 1 ? 'Stock-out #1' : "Stock-out Susulan #{$batchNumber}";

            $planNumber = $lockedRequest->productionPlan?->plan_number;
            $baseNote = $planNumber
                ? "{$batchLabel} untuk rencana produksi {$planNumber}"
                : "{$batchLabel} untuk permintaan bahan #MR-".str_pad((string) $lockedRequest->id, 4, '0', STR_PAD_LEFT);

            if ($notes !== null && trim($notes) !== '') {
                $baseNote .= ' — '.trim($notes);
            }

            $today = Carbon::today()->toDateString();
            $totalIssuedThisBatch = 0.0;

            foreach ($details as $detail) {
                $remainingBefore = $detail->remainingQuantity();

                // Baris yang sudah penuh boleh tidak dikirim ulang pada batch susulan
                if (! $itemsByDetailId->has($detail->id)) {
                    if ($remainingBefore <= 0.0001) {
                        continue;
                    }

                    throw ValidationException::withMessages([
                        'items' => "Rincian bahan ID {$detail->id} tidak ditemukan dalam input pengiriman.",
                    ]);
                }

                $issueNow = round((float) $itemsByDetailId[$detail->id]['issued_quantity'], 3);
                $ingredientName = $detail->ingredient?->name ?? 'Bahan #'.$detail->ingredient_id;

                if ($issueNow < 0) {
                    throw ValidationException::withMessages([
                        "items.{$detail->id}.issued_quantity" => "Jumlah diserahkan untuk {$ingredientName} tidak boleh bernilai negatif.",
                    ]);
                }

                if ($issueNow > ($remainingBefore + 0.0001)) {
                    throw ValidationException::withMessages([
                        "items.{$detail->id}.issued_quantity" => "Jumlah diserahkan ({$issueNow} {$detail->unit}) melebihi sisa permintaan ({$remainingBefore} {$detail->unit}) untuk bahan {$ingredientName}.",
                    ]);
                }

                if ($issueNow <= 0) {
                    continue;
                }

                /** @var Ingredient $ingredient */
                $ingredient = Ingredient::query()
                    ->where('id', $detail->ingredient_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $availableStock = round((float) ($ingredient->current_stock ?? 0), 3);

                if ($issueNow > ($availableStock + 0.0001)) {
                    throw ValidationException::withMessages([
                        "items.{$detail->id}.issued_quantity" => "Stok gudang bahan {$ingredient->name} tidak mencukupi (Tersedia: {$availableStock} {$ingredient->unit}, Akan dikirim: {$issueNow} {$detail->unit}).",
                    ]);
                }

                $newIssuedTotal = round((float) $detail->issued_quantity + $issueNow, 3);
                $detail->issued_quantity = $newIssuedTotal;
                $detail->approved_quantity = $newIssuedTotal;
                $detail->save();

                $ingredient->current_stock = max(0.0, round($availableStock - $issueNow, 3));
                $ingredient->save();

                IngredientStockTransaction::create([
                    'ingredient_id' => $ingredient->id,
                    'transaction_type' => 'out',
                    'quantity' => $issueNow,
                    'transaction_date' => $today,
                    'reference_type' => 'material_request',
                    'reference_id' => $lockedRequest->id,
                    'notes' => $baseNote,
                    'created_by' => $actor->id,
                ]);

                $totalIssuedThisBatch += $issueNow;
            }

            if ($totalIssuedThisBatch <= 0.0001) {
                throw ValidationException::withMessages([
                    'items' => 'Minimal satu bahan baku harus memiliki jumlah penyerahan lebih besar dari 0. Gunakan tombol Setujui (Menunggu Diterima Produksi) jika belum ada barang yang diserahkan.',
                ]);
            }

            // Evaluasi apakah seluruh item sudah terpenuhi penuh
            $allFulfilled = $details->every(fn ($detail): bool => $detail->fresh()->isFullyIssued());

            $lockedRequest->status = $allFulfilled
                ? MaterialRequestStatus::Fulfilled->value
                : MaterialRequestStatus::PartiallyFulfilled->value;

            $lockedRequest->verified_by = $actor->id;
            if ($lockedRequest->approved_by === null) {
                $lockedRequest->approved_by = $actor->id;
                $lockedRequest->approved_at = now();
            }

            if ($notes !== null && trim($notes) !== '') {
                $trimmed = trim($notes);
                $prefix = $batchNumber === 1 ? 'Catatan Pengiriman #1: ' : "Catatan Pengiriman Susulan #{$batchNumber}: ";
                $lockedRequest->notes = $lockedRequest->notes
                    ? $lockedRequest->notes."\n".$prefix.$trimmed
                    : $prefix.$trimmed;
            }

            $lockedRequest->save();

            // Jika seluruh bahan sudah terpenuhi, rencana produksi otomatis berstatus Dijadwalkan (Scheduled)
            if ($allFulfilled && $lockedRequest->productionPlan !== null) {
                if ($lockedRequest->productionPlan->status === ProductionPlanStatus::Draft) {
                    $lockedRequest->productionPlan->update([
                        'status' => ProductionPlanStatus::Scheduled,
                    ]);
                }
            }

            return [
                'material_request' => $lockedRequest,
                'batch_number' => $batchNumber,
                'is_fulfilled' => $allFulfilled,
                'total_issued' => round($totalIssuedThisBatch, 3),
            ];
        });
    }

    /**
     * Mengonfirmasi pengembalian sisa bahan layak pakai dari dapur ke stok gudang secara atomik (tepat satu kali).
     */
    public function confirmMaterialReturn(ProductionMaterialUsage $usage, User $gudang, ?string $notes = null): ProductionMaterialUsage
    {
        return DB::transaction(function () use ($usage, $gudang, $notes): ProductionMaterialUsage {
            /** @var ProductionMaterialUsage $lockedUsage */
            $lockedUsage = ProductionMaterialUsage::query()
                ->with('productionPlan')
                ->where('id', $usage->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedUsage->isPendingReturn()) {
                throw ValidationException::withMessages([
                    'return_status' => 'Pengembalian sisa bahan ini sudah diproses atau tidak memiliki sisa layak pakai.',
                ]);
            }

            $returnQty = round((float) $lockedUsage->remaining_quantity, 3);
            if ($returnQty <= 0) {
                throw ValidationException::withMessages([
                    'return_status' => 'Jumlah sisa bahan layak pakai harus lebih besar dari 0.',
                ]);
            }

            /** @var Ingredient $ingredient */
            $ingredient = Ingredient::query()
                ->where('id', $lockedUsage->ingredient_id)
                ->lockForUpdate()
                ->firstOrFail();

            $ingredient->current_stock = round((float) ($ingredient->current_stock ?? 0) + $returnQty, 3);
            $ingredient->save();

            $planNumber = $lockedUsage->productionPlan?->plan_number ?? ('Rencana #'.$lockedUsage->production_plan_id);
            $mr = $lockedUsage->productionPlan?->materialRequests()->latest('id')->first();
            $mrSuffix = $mr ? ' / MR-'.str_pad((string) $mr->id, 4, '0', STR_PAD_LEFT) : '';
            $txNote = "Pengembalian sisa bahan layak pakai dari Realisasi {$planNumber}{$mrSuffix}";
            if ($notes !== null && trim($notes) !== '') {
                $txNote .= ' — '.trim($notes);
            }

            IngredientStockTransaction::create([
                'ingredient_id' => $ingredient->id,
                'transaction_type' => 'in',
                'quantity' => $returnQty,
                'transaction_date' => Carbon::today()->toDateString(),
                'reference_type' => 'material_return',
                'reference_id' => $lockedUsage->id,
                'notes' => $txNote,
                'created_by' => $gudang->id,
            ]);

            $lockedUsage->update([
                'return_status' => 'returned',
                'return_confirmed_by' => $gudang->id,
                'return_confirmed_at' => now(),
                'return_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            return $lockedUsage;
        });
    }

    /**
     * Menolak pengembalian sisa bahan dari dapur (stok gudang tidak bertambah).
     */
    public function rejectMaterialReturn(ProductionMaterialUsage $usage, User $gudang, string $reason): ProductionMaterialUsage
    {
        return DB::transaction(function () use ($usage, $gudang, $reason): ProductionMaterialUsage {
            /** @var ProductionMaterialUsage $lockedUsage */
            $lockedUsage = ProductionMaterialUsage::query()
                ->where('id', $usage->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedUsage->isPendingReturn()) {
                throw ValidationException::withMessages([
                    'return_status' => 'Pengembalian sisa bahan ini sudah diproses sebelumnya.',
                ]);
            }

            $lockedUsage->update([
                'return_status' => 'rejected_return',
                'return_confirmed_by' => $gudang->id,
                'return_confirmed_at' => now(),
                'return_notes' => trim($reason),
            ]);

            return $lockedUsage;
        });
    }
}
