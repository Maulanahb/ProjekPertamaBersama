<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIngredientRequest;
use App\Http\Requests\UpdateIngredientRequest;
use App\Jobs\ProcessIngredientImport;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Services\IngredientImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IngredientController extends Controller
{
    /**
     * Categories suggestion for dropdowns.
     *
     * @var list<string>
     */
    public const COMMON_CATEGORIES = [
        'Karbohidrat',
        'Protein Hewani',
        'Protein Nabati',
        'Sayuran',
        'Buah',
        'Bumbu & Rempah',
        'Minyak & Lemak Sehat',
        'Susu & Olahan',
        'Lainnya',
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
    public function index(Request $request): View
    {
        $query = Ingredient::query();

        if ($request->filled('search')) {
            $search = strtolower($request->string('search')->trim());
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(category) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(notes) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($request->filled('category')) {
            $categoryFilter = $request->string('category')->trim()->toString();
            if (strtolower($categoryFilter) === 'umum') {
                $query->where(function ($q) {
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

        if ($request->filled('stock_status')) {
            $stockStatus = $request->string('stock_status')->toString();
            if ($stockStatus === 'low_stock') {
                $query->lowStock();
            } elseif ($stockStatus === 'out_of_stock') {
                $query->outOfStock();
            } elseif ($stockStatus === 'sufficient') {
                $query->sufficientStock();
            }
        }

        $ingredients = $query->orderBy('name')->paginate(10)->withQueryString();

        $categories = Ingredient::query()
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->map(fn ($c) => trim((string) $c))
            ->filter()
            ->unique()
            ->values();

        $hasUncategorized = Ingredient::query()
            ->where(function ($q) {
                $q->whereNull('category')->orWhere('category', '');
            })
            ->exists();

        if ($hasUncategorized && ! $categories->contains(fn ($c) => strtolower($c) === 'umum')) {
            $categories->push('Umum');
        }

        $categories = $categories->sort()->values();

        $criticalCount = Ingredient::active()->lowStock()->count();

        return view('ingredients.index', [
            'ingredients' => $ingredients,
            'categories' => $categories,
            'commonCategories' => self::COMMON_CATEGORIES,
            'criticalCount' => $criticalCount,
            'filters' => [
                'search' => $request->query('search', ''),
                'category' => $request->query('category', ''),
                'status' => $request->query('status', ''),
                'stock_status' => $request->query('stock_status', ''),
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('ingredients.create', [
            'commonCategories' => self::COMMON_CATEGORIES,
            'commonUnits' => self::COMMON_UNITS,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreIngredientRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['standard_price'] = $data['standard_price'] ?? 0;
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
    public function show(Ingredient $ingredient): View
    {
        return view('ingredients.show', [
            'ingredient' => $ingredient,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Ingredient $ingredient): View
    {
        return view('ingredients.edit', [
            'ingredient' => $ingredient,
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
        $data = $request->validated();
        $data['standard_price'] = $data['standard_price'] ?? 0;
        $data['is_active'] = $request->boolean('is_active');
        unset($data['current_stock']);

        $ingredient->update($data);

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Bahan baku \"{$ingredient->name}\" berhasil diperbarui.");
    }

    /**
     * Unduh berkas template CSV resmi untuk import massal bahan baku.
     */
    public function downloadImportTemplate(): StreamedResponse
    {
        $filename = 'template-import-bahan-baku.csv';

        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['name', 'category', 'unit', 'minimum_stock', 'current_stock', 'price_per_unit']);
            fputcsv($output, ['Beras Premium', 'Bahan Pokok', 'kg', '10', '25', '15000']);
            fputcsv($output, ['Minyak Goreng', 'Bahan Pokok', 'liter', '5', '12', '18000']);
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
     * Import master data bahan baku dari berkas CSV (Materi Pertemuan 9 - Langkah 7 & 8).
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

        $lines = file($request->file('csv')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (empty($lines)) {
            return back()->withErrors(['csv' => 'Berkas CSV kosong atau tidak memiliki baris data.']);
        }

        $rows = array_map('str_getcsv', $lines);
        $header = array_shift($rows);
        $header = array_map(fn ($h) => trim(str_replace("\xEF\xBB\xBF", '', (string) $h)), $header);

        if (! in_array('name', $header, true) || ! in_array('unit', $header, true)) {
            return back()->withErrors(['csv' => 'Header berkas CSV wajib memuat minimal kolom name dan unit.']);
        }

        if (count($rows) > $maxRows) {
            return back()->withErrors(['csv' => "Jumlah baris data melebihi batas maksimal {$maxRows} baris per unggahan."]);
        }

        if ($request->boolean('queue')) {
            $path = $request->file('csv')->store('imports');
            ProcessIngredientImport::dispatch($path, (int) auth()->id());

            return back()->with('success', 'Berkas CSV berhasil diunggah dan sedang diproses di antrean latar belakang.');
        }

        $result = app(IngredientImportService::class)->importRows($rows, $header, auth()->id());
        $created = $result['created'];
        $updated = $result['updated'];
        $skipped = $result['skipped'];

        $skippedMsg = $skipped > 0 ? " ({$skipped} baris dilewati karena format tidak sesuai)" : '';

        return back()->with('success', "Import berhasil: {$created} bahan baku baru, {$updated} diperbarui{$skippedMsg}.");
    }
}
