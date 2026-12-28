<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIngredientRequest;
use App\Http\Requests\UpdateIngredientRequest;
use App\Jobs\ProcessIngredientImport;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\IngredientStockTransaction;
use App\Models\User;
use App\Services\IngredientImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IngredientController extends Controller
{
    /**
     * Categories suggestion for dropdowns.
     *
     * @var list<string>
     */
    public const COMMON_CATEGORIES = [
        'Sayuran',
        'Buah',
        'Daging & Unggas',
        'Ikan & Frozen',
        'Bumbu & Rempah',
        'Sembako & Bahan Kering',
        'Telur & Susu',
        'Kemasan & Lainnya',
    ];

    /**
     * Common measurement units suggestion.
     *
     * @var list<string>
     */
    public const COMMON_UNITS = [
        'kg',
        'gram',
        'liter',
        'ml',
        'pcs',
        'butir',
        'ikat',
        'bungkus',
        'kaleng',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        $canAccessWarehouse = (bool) $user?->canAccessWarehouse();
        $query = Ingredient::query();

        if ($request->filled('search')) {
            $search = strtolower($request->string('search')->trim());
            $query->where(function ($q) use ($search): void {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(category) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(notes) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($request->filled('category')) {
            $categoryFilter = $request->string('category')->trim()->toString();
            if (strtolower($categoryFilter) === 'umum') {
                $query->where(function ($q): void {
                    $q->whereNull('category')
                        ->orWhere('category', '')
                        ->orWhereRaw('LOWER(category) = ?', ['umum']);
                });
            } else {
                $query->where('category', $categoryFilter);
            }
        }

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if ($canAccessWarehouse && $request->filled('stock_status')) {
            $stockStatus = $request->string('stock_status')->toString();
            if ($stockStatus === 'low_stock') {
                $query->lowStock();
            } elseif ($stockStatus === 'out_of_stock') {
                $query->outOfStock();
            } elseif ($stockStatus === 'sufficient') {
                $query->sufficientStock();
            }
        }

        $allowedSorts = $canAccessWarehouse
            ? ['name', 'category', 'current_stock', 'is_active', 'created_at']
            : ['name', 'category', 'is_active', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $ingredients = $query
            ->orderBy($sort, $dir)
            ->orderBy('id', 'asc')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Ingredient $ingredient): array => $this->serializeIngredient($ingredient));

        $categories = Ingredient::query()
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->map(fn ($c): string => trim((string) $c))
            ->filter()
            ->unique()
            ->values();

        $hasUncategorized = Ingredient::query()
            ->where(function ($q): void {
                $q->whereNull('category')->orWhere('category', '');
            })
            ->exists();

        if ($hasUncategorized && ! $categories->contains(fn (string $c): bool => strtolower($c) === 'umum')) {
            $categories->push('Umum');
        }

        $categories = $categories->sort()->values()->all();

        $props = [
            'ingredients' => $ingredients,
            'categories' => $categories,
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'category' => (string) $request->query('category', ''),
                'status' => (string) $request->query('status', ''),
                'stock_status' => $canAccessWarehouse ? (string) $request->query('stock_status', '') : '',
                'sort' => $sort,
                'dir' => $dir,
            ],
        ];

        if ($canAccessWarehouse) {
            $props['criticalCount'] = Ingredient::active()->lowStock()->count();
        }

        return Inertia::render('Ingredients/Index', $props);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        return Inertia::render('Ingredients/Create', [
            'commonCategories' => self::COMMON_CATEGORIES,
            'commonUnits' => self::COMMON_UNITS,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreIngredientRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        if ($actor->isGudang()) {
            $submittedBuy = isset($data['standard_price']) && (float) $data['standard_price'] > 0;
            $submittedSell = isset($data['selling_price']) && (float) $data['selling_price'] > 0;
            if ($submittedBuy || $submittedSell) {
                abort(403, 'Akses Ditolak: Staf Gudang tidak diizinkan menetapkan harga beli maupun harga kontrak.');
            }
            $data['standard_price'] = 0;
            $data['selling_price'] = 0;
        } elseif (! $actor->canAccessWarehouse()) {
            $submittedBuy = isset($data['standard_price']) && (float) $data['standard_price'] > 0;
            $submittedCurrentStock = isset($data['current_stock']) && (float) $data['current_stock'] > 0;
            $submittedMinStock = isset($data['minimum_stock']) && (float) $data['minimum_stock'] > 0;
            if ($submittedBuy || $submittedCurrentStock || $submittedMinStock) {
                abort(403, 'Akses Ditolak: Admin Operasional tidak diizinkan menetapkan stok gudang maupun harga beli.');
            }
            $data['current_stock'] = 0;
            $data['minimum_stock'] = 0;
            $data['standard_price'] = 0;
            $data['selling_price'] = 0;
        } else {
            $data['standard_price'] = $data['standard_price'] ?? 0;
            $data['selling_price'] = 0;
        }

        $data['is_active'] = $request->boolean('is_active', true);

        $ingredient = DB::transaction(function () use ($data, $request): Ingredient {
            $ingredient = Ingredient::create($data);
            $initialStock = (float) ($ingredient->current_stock ?? 0);

            if ($initialStock > 0) {
                IngredientStockTransaction::create([
                    'ingredient_id' => $ingredient->id,
                    'transaction_type' => 'in',
                    'quantity' => $initialStock,
                    'transaction_date' => now()->toDateString(),
                    'reference_type' => 'initial_stock',
                    'reference_id' => $ingredient->id,
                    'notes' => 'Saldo Awal pendaftaran master bahan baku.',
                    'created_by' => $request->user()?->id,
                ]);
            }

            return $ingredient;
        });

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Bahan baku \"{$ingredient->name}\" berhasil ditambahkan.");
    }

    /**
     * Display the specified resource.
     */
    public function show(Ingredient $ingredient): InertiaResponse
    {
        return Inertia::render('Ingredients/Show', [
            'ingredient' => $this->serializeIngredient($ingredient),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Ingredient $ingredient): InertiaResponse
    {
        return Inertia::render('Ingredients/Edit', [
            'ingredient' => $this->serializeIngredient($ingredient),
            'commonCategories' => self::COMMON_CATEGORIES,
            'commonUnits' => self::COMMON_UNITS,
        ]);
    }

    /**
     * Update the specified resource in storage.
     * Saldo stok saat ini dikunci dari edit master agar seluruh mutasi stok tercatat beralasan lewat Kartu Stok/Penerimaan.
     */
    public function update(UpdateIngredientRequest $request, Ingredient $ingredient): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $oldBuyPrice = (float) ($ingredient->standard_price ?? 0);
        $oldSellPrice = (float) ($ingredient->selling_price ?? 0);

        if ($actor->isGudang()) {
            $buyPriceAttempted = array_key_exists('standard_price', $data)
                && $data['standard_price'] !== null
                && abs((float) $data['standard_price'] - $oldBuyPrice) > 0.009;

            $sellPriceAttempted = array_key_exists('selling_price', $data)
                && $data['selling_price'] !== null
                && abs((float) $data['selling_price'] - $oldSellPrice) > 0.009;

            if ($buyPriceAttempted || $sellPriceAttempted) {
                abort(403, 'Akses Ditolak: Staf Gudang tidak diizinkan mengubah harga beli pasar maupun harga kontrak jual.');
            }

            unset($data['standard_price'], $data['selling_price']);
        } elseif (! $actor->canAccessWarehouse()) {
            $buyPriceAttempted = array_key_exists('standard_price', $data)
                && $data['standard_price'] !== null
                && abs((float) $data['standard_price'] - $oldBuyPrice) > 0.009;

            $minStockAttempted = array_key_exists('minimum_stock', $data)
                && $data['minimum_stock'] !== null
                && abs((float) $data['minimum_stock'] - (float) ($ingredient->minimum_stock ?? 0)) > 0.009;

            $currentStockAttempted = array_key_exists('current_stock', $data)
                && $data['current_stock'] !== null
                && abs((float) $data['current_stock'] - (float) ($ingredient->current_stock ?? 0)) > 0.009;

            if ($buyPriceAttempted || $minStockAttempted || $currentStockAttempted) {
                abort(403, 'Akses Ditolak: Admin Operasional tidak diizinkan mengubah stok gudang maupun harga beli.');
            }

            unset($data['minimum_stock'], $data['current_stock'], $data['standard_price'], $data['selling_price']);
        } else {
            $data['standard_price'] = $data['standard_price'] ?? $oldBuyPrice;
            unset($data['selling_price']);
        }

        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $data['is_active'] = $request->boolean('is_active');
        } else {
            unset($data['is_active']);
        }
        unset($data['current_stock']);

        DB::transaction(function () use ($ingredient, $data, $actor, $oldBuyPrice, $oldSellPrice): void {
            $ingredient->update($data);

            if ($actor->isSuperAdmin()) {
                $newBuyPrice = (float) ($ingredient->standard_price ?? 0);
                if (abs($newBuyPrice - $oldBuyPrice) > 0.009) {
                    IngredientPriceLog::create([
                        'ingredient_id' => $ingredient->id,
                        'price_type' => 'buy_market',
                        'old_price' => $oldBuyPrice,
                        'new_price' => $newBuyPrice,
                        'changed_by' => $actor->id,
                        'reason' => 'Pembaruan master bahan baku oleh Super Admin',
                        'recorded_at' => now(),
                    ]);
                }

                $newSellPrice = (float) ($ingredient->selling_price ?? 0);
                if (abs($newSellPrice - $oldSellPrice) > 0.009) {
                    IngredientPriceLog::create([
                        'ingredient_id' => $ingredient->id,
                        'price_type' => 'sell_contract',
                        'old_price' => $oldSellPrice,
                        'new_price' => $newSellPrice,
                        'changed_by' => $actor->id,
                        'reason' => 'Pembaruan harga kontrak PT MAS oleh Super Admin',
                        'recorded_at' => now(),
                    ]);
                }
            }
        });

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Bahan baku \"{$ingredient->name}\" berhasil diperbarui.");
    }

    /**
     * Unduh berkas template CSV resmi untuk import massal bahan baku.
     */
    public function downloadImportTemplate(Request $request): StreamedResponse
    {
        $filename = 'template-import-bahan-baku.csv';
        $isSuperAdmin = (bool) $request->user()?->isSuperAdmin();

        return response()->streamDownload(function () use ($isSuperAdmin): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            if ($isSuperAdmin) {
                fputcsv($output, ['name', 'category', 'unit', 'minimum_stock', 'current_stock', 'price_per_unit']);
                fputcsv($output, ['Beras Premium', 'Bahan Pokok', 'kg', '10', '25', '15000']);
                fputcsv($output, ['Minyak Goreng', 'Bahan Pokok', 'liter', '5', '12', '18000']);
            } else {
                fputcsv($output, ['name', 'category', 'unit']);
                fputcsv($output, ['Beras Premium', 'Bahan Pokok', 'kg']);
                fputcsv($output, ['Minyak Goreng', 'Bahan Pokok', 'liter']);
            }
            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Toggle active status of the specified ingredient.
     */
    public function toggleStatus(Ingredient $ingredient): RedirectResponse
    {
        $newStatus = ! $ingredient->is_active;
        $ingredient->update(['is_active' => $newStatus]);

        $statusText = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Bahan baku \"{$ingredient->name}\" berhasil {$statusText}.");
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Ingredient $ingredient): RedirectResponse
    {
        $name = $ingredient->name;
        $ingredient->delete();

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Bahan baku \"{$name}\" berhasil dihapus.");
    }

    /**
     * Import master data bahan baku dari berkas CSV secara streaming (maksimal 1.000 baris).
     * Aman diulang (idempotent) dan mendukung pemrosesan latar belakang via queue.
     */
    public function import(Request $request): RedirectResponse
    {
        $maxRows = 1000;

        $request->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ], [
            'csv.required' => 'Berkas CSV bahan baku wajib dipilih.',
            'csv.mimes' => 'Format berkas harus berupa CSV (.csv atau .txt).',
            'csv.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        $realPath = $request->file('csv')->getRealPath();
        $handle = $realPath ? fopen($realPath, 'rb') : false;

        if ($handle === false) {
            return back()->withErrors(['csv' => 'Berkas CSV tidak dapat dibaca.']);
        }

        $isQueued = $request->boolean('queue');
        $header = null;
        $rows = [];
        $rowCount = 0;
        $exceededLimit = false;

        try {
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $isEmptyRow = $row === [null]
                    || array_filter($row, static fn ($cell): bool => trim((string) $cell) !== '') === [];

                if ($isEmptyRow) {
                    continue;
                }

                if ($header === null) {
                    $header = array_map(
                        static fn ($h): string => trim(str_replace("\xEF\xBB\xBF", '', (string) $h)),
                        $row
                    );

                    if (! in_array('name', $header, true) || ! in_array('unit', $header, true)) {
                        return back()->withErrors(['csv' => 'Header berkas CSV wajib memuat minimal kolom name dan unit.']);
                    }

                    continue;
                }

                $rowCount++;
                if ($rowCount > $maxRows) {
                    $exceededLimit = true;
                    break;
                }

                if (! $isQueued) {
                    $rows[] = $row;
                }
            }
        } finally {
            fclose($handle);
        }

        if ($header === null || $rowCount === 0) {
            return back()->withErrors(['csv' => 'Berkas CSV kosong atau tidak memiliki baris data.']);
        }

        if ($exceededLimit) {
            return back()->withErrors(['csv' => "Jumlah baris data melebihi batas maksimal {$maxRows} baris per unggahan."]);
        }

        if ($isQueued) {
            $path = $request->file('csv')->store('imports');
            ProcessIngredientImport::dispatch($path, (int) auth()->id());

            return back()->with('success', 'Berkas CSV berhasil diunggah dan sedang diproses di antrean latar belakang.');
        }

        /** @var User|null $actor */
        $actor = $request->user();
        $result = app(IngredientImportService::class)->importRows(
            $rows,
            $header,
            $actor?->id,
            allowStock: (bool) $actor?->canAccessWarehouse(),
            allowBuyPrice: (bool) $actor?->isSuperAdmin(),
        );
        $created = $result['created'];
        $updated = $result['updated'];
        $skipped = $result['skipped'];

        $skippedMsg = $skipped > 0 ? " ({$skipped} baris dilewati karena format tidak sesuai)" : '';

        return back()->with('success', "Import berhasil: {$created} bahan baku baru, {$updated} diperbarui{$skippedMsg}.");
    }

    /**
     * Serialisasi eksplisit Ingredient untuk halaman React Inertia.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     category: string|null,
     *     category_label: string,
     *     unit: string,
     *     current_stock?: float,
     *     minimum_stock?: float,
     *     standard_price?: float,
     *     selling_price?: float,
     *     notes: string|null,
     *     is_active: bool,
     *     is_out_of_stock?: bool,
     *     is_low_stock?: bool,
     *     stock_deficit?: float,
     *     created_at_formatted: string|null
     * }
     */
    private function serializeIngredient(Ingredient $ingredient): array
    {
        /** @var User|null $user */
        $user = auth()->user();
        $canAccessWarehouse = (bool) $user?->canAccessWarehouse();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();
        $isAdmin = (bool) $user?->isAdmin();

        $data = [
            'id' => (int) $ingredient->getKey(),
            'name' => $ingredient->name,
            'category' => $ingredient->category,
            'category_label' => $ingredient->category_label,
            'unit' => $ingredient->unit,
            'notes' => $ingredient->notes,
            'is_active' => $ingredient->isActive(),
            'created_at_formatted' => $ingredient->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
        ];

        if ($canAccessWarehouse) {
            $data['current_stock'] = (float) ($ingredient->current_stock ?? 0);
            $data['minimum_stock'] = (float) ($ingredient->minimum_stock ?? 0);
            $data['is_out_of_stock'] = $ingredient->isOutOfStock();
            $data['is_low_stock'] = $ingredient->isLowStock();
            $data['stock_deficit'] = (float) $ingredient->getStockDeficit();
        }

        if ($isSuperAdmin) {
            $data['standard_price'] = (float) ($ingredient->standard_price ?? 0);
        }

        if ($isAdmin) {
            $data['selling_price'] = (float) ($ingredient->selling_price ?? 0);
        }

        return $data;
    }
}
