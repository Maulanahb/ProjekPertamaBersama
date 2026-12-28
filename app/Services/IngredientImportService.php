<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\User;
use App\Rules\NoTestLabel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class IngredientImportService
{
    /**
     * Memproses baris CSV bahan baku secara atomik dan idempoten.
     * - Bahan baru dengan current_stock > 0 otomatis mencatat 1 mutasi Saldo Awal di Kartu Stok (bila diizinkan).
     * - Bahan existing hanya memperbarui metadata master yang diizinkan sesuai peran aktor,
     *   TIDAK menimpa saldo current_stock berjalan dan TIDAK menggandakan mutasi Saldo Awal.
     *
     * @param  list<list<string|null>>  $rows
     * @param  list<string>  $header
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importRows(
        array $rows,
        array $header,
        ?int $userId = null,
        ?bool $allowStock = null,
        ?bool $allowBuyPrice = null,
    ): array {
        $actor = $userId !== null ? User::query()->find($userId) : null;
        $effectiveAllowStock = $allowStock ?? ($actor?->canAccessWarehouse() ?? false);
        $effectiveAllowBuyPrice = $allowBuyPrice ?? ($actor?->isSuperAdmin() ?? false);

        $created = 0;
        $updated = 0;
        $skipped = 0;

        $chunks = array_chunk($rows, 100);

        foreach ($chunks as $chunk) {
            DB::transaction(function () use ($chunk, $header, $userId, $effectiveAllowStock, $effectiveAllowBuyPrice, &$created, &$updated, &$skipped): void {
                foreach ($chunk as $row) {
                    if (count($row) !== count($header)) {
                        $skipped++;

                        continue;
                    }

                    $rowData = array_combine($header, $row);
                    if (! is_array($rowData)) {
                        $skipped++;

                        continue;
                    }

                    // Normalize empty strings to null for optional numeric fields
                    foreach (['minimum_stock', 'current_stock', 'price_per_unit', 'standard_price'] as $numField) {
                        if (array_key_exists($numField, $rowData) && trim((string) $rowData[$numField]) === '') {
                            $rowData[$numField] = null;
                        }
                    }

                    $validator = Validator::make($rowData, [
                        'name' => ['required', 'string', 'max:255', new NoTestLabel],
                        'category' => ['nullable', 'string', 'max:100', new NoTestLabel],
                        'unit' => ['required', 'string', 'max:50'],
                        'minimum_stock' => ['nullable', 'numeric', 'min:0'],
                        'current_stock' => ['nullable', 'numeric', 'min:0'],
                        'price_per_unit' => ['nullable', 'numeric', 'min:0'],
                        'standard_price' => ['nullable', 'numeric', 'min:0'],
                    ]);

                    if ($validator->fails()) {
                        $skipped++;

                        continue;
                    }

                    $validated = $validator->validated();
                    $name = trim((string) $validated['name']);
                    $category = ! empty($validated['category']) ? trim((string) $validated['category']) : 'Umum';
                    $unit = trim((string) $validated['unit']);
                    $minStock = $effectiveAllowStock && isset($validated['minimum_stock']) ? (float) $validated['minimum_stock'] : 0.0;
                    $initialStock = $effectiveAllowStock && isset($validated['current_stock']) ? (float) $validated['current_stock'] : 0.0;
                    $rawPrice = $effectiveAllowBuyPrice ? ($validated['price_per_unit'] ?? $validated['standard_price'] ?? null) : null;
                    $standardPrice = $rawPrice !== null ? (float) $rawPrice : null;

                    $existing = Ingredient::withTrashed()->where('name', $name)->first();

                    if ($existing) {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }

                        $updatePayload = [
                            'category' => $category,
                            'unit' => $unit,
                            'is_active' => true,
                        ];

                        if ($effectiveAllowStock) {
                            $updatePayload['minimum_stock'] = $minStock;
                        }

                        if ($effectiveAllowBuyPrice && $standardPrice !== null) {
                            $updatePayload['standard_price'] = $standardPrice;
                        }

                        $existing->update($updatePayload);
                        $updated++;

                        continue;
                    }

                    $ingredient = Ingredient::create([
                        'name' => $name,
                        'category' => $category,
                        'unit' => $unit,
                        'minimum_stock' => $minStock,
                        'current_stock' => $initialStock,
                        'standard_price' => $standardPrice ?? 0,
                        'is_active' => true,
                    ]);

                    if ($effectiveAllowStock && $initialStock > 0) {
                        IngredientStockTransaction::create([
                            'ingredient_id' => $ingredient->id,
                            'transaction_type' => 'in',
                            'quantity' => $initialStock,
                            'transaction_date' => now()->toDateString(),
                            'reference_type' => 'initial_stock',
                            'reference_id' => $ingredient->id,
                            'notes' => 'Saldo awal bahan baku (Import CSV)',
                            'created_by' => $userId,
                        ]);
                    }

                    $created++;
                }
            });
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }
}
