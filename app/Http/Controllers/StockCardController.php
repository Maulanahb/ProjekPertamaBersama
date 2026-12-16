<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\ProductionMaterialUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StockCardController extends Controller
{
    /**
     * Menampilkan buku kartu mutasi stok bahan baku (FR-24, FR-29, FR-38).
     */
    public function index(Request $request): InertiaResponse
    {
        $ingredients = $this->ingredientOptions();
        $requestedSort = $request->query('sort');
        $hasSort = in_array($requestedSort, ['transaction_date', 'transaction_type', 'ingredient_name'], true);
        $sort = $hasSort ? $requestedSort : 'transaction_date';
        $dir = $hasSort && $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $query = IngredientStockTransaction::query()
            ->with(['ingredient:id,name,unit', 'creator:id,name']);

        if ($sort === 'ingredient_name') {
            $query->orderBy(Ingredient::select('name')->whereColumn('ingredients.id', 'ingredient_stock_transactions.ingredient_id'), $dir);
        } elseif ($sort === 'transaction_type') {
            $query->orderBy('transaction_type', $dir);
        }

        $dateDirection = $sort === 'transaction_date' ? $dir : 'desc';
        $query->orderBy('transaction_date', $dateDirection)->orderBy('id', $dateDirection);

        if ($request->filled('ingredient_id')) {
            $query->where('ingredient_id', $request->input('ingredient_id'));
        }

        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->input('transaction_type'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('transaction_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('transaction_date', '<=', $request->input('to_date'));
        }

        $transactions = $query->paginate(20)->withQueryString();

        // Hitung saldo berjalan (running balance) per transaksi berdasarkan saldo akhir bahan baku
        $runningBalances = [];
        $pageIngredientIds = $transactions->getCollection()->pluck('ingredient_id')->unique()->filter()->values();

        if ($pageIngredientIds->isNotEmpty()) {
            $currentStocks = $ingredients
                ->whereIn('id', $pageIngredientIds->all())
                ->pluck('current_stock', 'id');

            $missingIds = $pageIngredientIds->diff($currentStocks->keys());
            if ($missingIds->isNotEmpty()) {
                $missingStocks = Ingredient::withTrashed()
                    ->whereIn('id', $missingIds->all())
                    ->pluck('current_stock', 'id')
                    ->map(fn (mixed $value): float => (float) $value);
                $currentStocks = $currentStocks->union($missingStocks);
            }

            $allTxForIngredients = IngredientStockTransaction::query()
                ->whereIn('ingredient_id', $pageIngredientIds)
                ->orderBy('transaction_date')
                ->orderBy('id')
                ->get(['id', 'ingredient_id', 'transaction_type', 'quantity']);

            $signedDelta = static function (IngredientStockTransaction $tx): float {
                $type = strtolower((string) $tx->transaction_type);
                $qty = (float) $tx->quantity;

                return match ($type) {
                    'in' => abs($qty),
                    'out' => -abs($qty),
                    default => $qty,
                };
            };

            foreach ($allTxForIngredients->groupBy('ingredient_id') as $ingredientId => $txList) {
                $totalDelta = (float) $txList->sum($signedDelta);
                $running = round(((float) ($currentStocks[$ingredientId] ?? 0)) - $totalDelta, 3);

                foreach ($txList as $tx) {
                    $running = round($running + $signedDelta($tx), 3);
                    $runningBalances[$tx->id] = $running;
                }
            }
        }

        // Batch load referensi sumber mutasi (Penerimaan Bahan / PO & Permintaan Bahan / Rencana) tanpa N+1
        $receiptIds = $transactions->getCollection()
            ->filter(fn (IngredientStockTransaction $tx): bool => in_array(strtolower((string) $tx->reference_type), ['material_receipt', 'materialreceipt'], true))
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();
        $requestIds = $transactions->getCollection()
            ->filter(fn (IngredientStockTransaction $tx): bool => strcasecmp((string) $tx->reference_type, 'material_request') === 0)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        $receiptSources = $receiptIds->isNotEmpty()
            ? MaterialReceipt::withTrashed()
                ->with('purchaseOrder:id,order_number')
                ->whereIn('id', $receiptIds->all())
                ->get()
                ->keyBy('id')
            : collect();

        $requestSources = $requestIds->isNotEmpty()
            ? MaterialRequest::withTrashed()
                ->with(['productionPlan:id,plan_number'])
                ->whereIn('id', $requestIds->all())
                ->get()
                ->keyBy('id')
            : collect();

        $returnIds = $transactions->getCollection()
            ->filter(fn (IngredientStockTransaction $tx): bool => strcasecmp((string) $tx->reference_type, 'material_return') === 0)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        $returnSources = $returnIds->isNotEmpty()
            ? ProductionMaterialUsage::withTrashed()
                ->with(['productionPlan:id,plan_number'])
                ->whereIn('id', $returnIds->all())
                ->get()
                ->keyBy('id')
            : collect();

        return Inertia::render('StockCards/Index', [
            'transactions' => $transactions->through(fn (IngredientStockTransaction $tx): array => [
                'id' => $tx->id,
                'transaction_date' => $tx->transaction_date?->format('d/m/Y'),
                'time' => $tx->created_at?->format('H:i'),
                'ingredient_name' => $tx->ingredient?->name ?? '-',
                'unit' => $tx->ingredient?->unit ?? '',
                'transaction_type' => strtolower((string) $tx->transaction_type),
                'quantity' => (float) $tx->quantity,
                'balance_after' => $runningBalances[$tx->id] ?? null,
                'source' => $this->transactionSource(
                    $tx,
                    $receiptSources->get($tx->reference_id),
                    $requestSources->get($tx->reference_id),
                    $returnSources->get($tx->reference_id),
                ),
                'operator' => $tx->creator?->name,
                'notes' => $tx->notes,
            ]),
            'ingredients' => $ingredients,
            'filters' => [
                'ingredient_id' => $request->string('ingredient_id')->toString(),
                'transaction_type' => $request->string('transaction_type')->toString(),
                'from_date' => $request->string('from_date')->toString(),
                'to_date' => $request->string('to_date')->toString(),
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    /**
     * @return array{label: string, sub: ?string, href: ?string, route_name?: string}
     */
    private function transactionSource(IngredientStockTransaction $tx, ?MaterialReceipt $receipt, ?MaterialRequest $request, ?ProductionMaterialUsage $usage): array
    {
        $type = strtolower((string) $tx->reference_type);
        $id = $tx->reference_id;

        if ($id && in_array($type, ['material_receipt', 'materialreceipt'], true)) {
            $po = $receipt?->po_number_snapshot ?? $receipt?->purchaseOrder?->order_number;

            return [
                'label' => $receipt?->receipt_number ?? "Penerimaan #{$id}",
                'sub' => $po ? "PO {$po}" : 'Penerimaan Langsung',
                'href' => $receipt && ! $receipt->trashed() ? route('material-receipts.show', $receipt) : null,
                'route_name' => 'material-receipts.show',
            ];
        }

        if ($id && $type === 'material_request') {
            $plan = $request?->productionPlan?->plan_number;

            return [
                'label' => '#MR-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT),
                'sub' => $plan ? "Rencana {$plan}" : 'Permintaan Mandiri',
                'href' => $request && ! $request->trashed() ? route('material-requests.show', $request) : null,
                'route_name' => 'material-requests.show',
            ];
        }

        if ($id && $type === 'material_return') {
            $plan = $usage?->productionPlan;

            return [
                'label' => 'Pengembalian Sisa',
                'sub' => $plan?->plan_number ? "Rencana {$plan->plan_number}" : "Pemakaian #{$id}",
                'href' => $plan ? route('production-plans.material-usages.show', $plan) : null,
                'route_name' => 'production-plans.material-usages.show',
            ];
        }

        return match ($type) {
            'initial_stock' => ['label' => 'Saldo Awal', 'sub' => 'Master Bahan Baku', 'href' => null],
            'adjustment' => ['label' => 'Penyesuaian Fisik', 'sub' => 'Stock Opname', 'href' => null],
            default => [
                'label' => $type !== '' ? ucfirst(str_replace('_', ' ', $type)) : '-',
                'sub' => $id ? "#{$id}" : null,
                'href' => null,
            ],
        };
    }

    /**
     * @return Collection<int, array{id: int, name: string, unit: string, current_stock: float}>
     */
    private function ingredientOptions(): Collection
    {
        return Ingredient::active()->orderBy('name')->get(['id', 'name', 'unit', 'current_stock'])
            ->map(fn (Ingredient $ingredient): array => [
                'id' => $ingredient->id,
                'name' => $ingredient->name,
                'unit' => $ingredient->unit,
                'current_stock' => (float) $ingredient->current_stock,
            ]);
    }

    /**
     * Menampilkan formulir penyesuaian stok fisik / stock adjustment (FR-26, khusus Gudang).
     */
    public function createAdjustment(Request $request): InertiaResponse
    {
        if (! $request->user()?->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya petugas Gudang yang dapat melakukan penyesuaian stok atau stock opname.');
        }

        $ingredients = $this->ingredientOptions();
        $requestedId = $request->integer('ingredient_id');
        $selectedIngredientId = ($requestedId > 0 && $ingredients->contains('id', $requestedId))
            ? $requestedId
            : ($ingredients->first()['id'] ?? null);

        return Inertia::render('StockCards/Adjustment', [
            'ingredients' => $ingredients,
            'selectedIngredientId' => $selectedIngredientId,
            'today' => Carbon::today()->format('Y-m-d'),
        ]);
    }

    /**
     * Menyimpan penyesuaian stok fisik dan mencatat mutasi penyesuaian (BR-03, FR-26, khusus Gudang).
     */
    public function storeAdjustment(Request $request): RedirectResponse
    {
        if (! $request->user()?->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya petugas Gudang yang dapat melakukan penyesuaian stok atau stock opname.');
        }

        $validated = $request->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'physical_count' => ['required', 'numeric', 'min:0'],
            'adjustment_date' => ['required', 'date'],
            'notes' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'ingredient_id.required' => 'Bahan baku wajib dipilih.',
            'ingredient_id.exists' => 'Bahan baku yang dipilih tidak ditemukan dalam sistem.',
            'physical_count.required' => 'Jumlah hitung fisik wajib diisi.',
            'physical_count.numeric' => 'Jumlah hitung fisik harus berupa angka.',
            'physical_count.min' => 'Jumlah hitung fisik tidak boleh bernilai negatif (minimal 0).',
            'adjustment_date.required' => 'Tanggal penyesuaian fisik wajib diisi.',
            'adjustment_date.date' => 'Format tanggal penyesuaian fisik tidak valid.',
            'notes.required' => 'Alasan penyesuaian stok wajib diisi (misal: susut bobot, selisih opname fisik, rusak tersenggol, dll).',
            'notes.min' => 'Alasan penyesuaian minimal 5 karakter agar informatif bagi audit stok.',
            'notes.max' => 'Alasan penyesuaian maksimal 500 karakter.',
        ]);

        [$ingredient, $currentStock, $physicalCount, $difference] = DB::transaction(function () use ($validated, $request): array {
            $ingredient = Ingredient::lockForUpdate()->findOrFail($validated['ingredient_id']);
            $currentStock = (float) ($ingredient->current_stock ?? 0);
            $physicalCount = (float) $validated['physical_count'];
            $difference = round($physicalCount - $currentStock, 3);

            // Catat record transaksi adjustment
            IngredientStockTransaction::create([
                'ingredient_id' => $ingredient->id,
                'transaction_type' => 'adjustment',
                'quantity' => $difference,
                'transaction_date' => $validated['adjustment_date'],
                'reference_type' => 'adjustment',
                'reference_id' => null,
                'notes' => "Penyesuaian stok fisik dari {$currentStock} {$ingredient->unit} menjadi {$physicalCount} {$ingredient->unit} (Selisih: ".($difference >= 0 ? "+{$difference}" : "{$difference}")." {$ingredient->unit}). Alasan: ".$validated['notes'],
                'created_by' => $request->user()->id,
            ]);

            // Update current_stock bahan baku secara atomik
            $ingredient->update([
                'current_stock' => $physicalCount,
            ]);

            return [$ingredient, $currentStock, $physicalCount, $difference];
        });

        $diffFormatted = ($difference >= 0 ? "+{$difference}" : "{$difference}")." {$ingredient->unit}";

        return redirect()
            ->route('stock-cards.index', ['ingredient_id' => $ingredient->id])
            ->with('success', "Penyesuaian stok {$ingredient->name} berhasil disimpan. Saldo stok kini {$physicalCount} {$ingredient->unit} ({$diffFormatted}).");
    }
}
