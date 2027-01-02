<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSupplierRequest;
use App\Http\Requests\UpdateSupplierRequest;
use App\Models\MaterialReceipt;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SupplierController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $query = Supplier::query();

        if ($request->filled('search')) {
            $search = strtolower($request->string('search')->trim());
            $query->where(function (Builder $q) use ($search): void {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(phone) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(address) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(notes) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $allowedSorts = ['name', 'is_active', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $suppliers = $query->orderBy($sort, $dir)->orderBy('id', 'asc')->paginate(10)->withQueryString()
            ->through(fn (Supplier $supplier): array => $this->serializeSupplier($supplier));

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'status' => (string) $request->query('status', ''),
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        return Inertia::render('Suppliers/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);

        $supplier = Supplier::create($data);

        return redirect()
            ->route('suppliers.index')
            ->with('success', "Data supplier \"{$supplier->name}\" berhasil ditambahkan.");
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Supplier $supplier): InertiaResponse
    {
        return Inertia::render('Suppliers/Show', [
            'supplier' => $this->serializeSupplier($supplier),
            ...($request->user()->isSuperAdmin() ? ['purchases' => $this->purchaseHistory($supplier)] : []),
        ]);
    }

    /** @return array{summary: object, prices: mixed, receipts: mixed} */
    private function purchaseHistory(Supplier $supplier): array
    {
        $lines = MaterialReceipt::confirmed()
            ->join('material_receipt_details as d', 'd.material_receipt_id', '=', 'material_receipts.id')
            ->whereNull('d.deleted_at')
            ->whereNotNull('material_receipts.supplier_id');
        $own = (clone $lines)->where('material_receipts.supplier_id', $supplier->id);
        $summary = (clone $own)->toBase()
            ->selectRaw('COUNT(DISTINCT material_receipts.id) as receipts, SUM(d.quantity * d.unit_price) as total, COUNT(*) - COUNT(d.unit_price) as unpriced')
            ->first();

        $ranked = $lines->leftJoin('purchase_orders as po', 'po.id', '=', 'material_receipts.purchase_order_id')
            ->where('d.condition', 'baik')->where('d.unit_price', '>', 0)
            ->whereIn('d.ingredient_id', (clone $own)->select('d.ingredient_id')->toBase())
            ->select(['material_receipts.supplier_id', 'material_receipts.supplier_name_snapshot as vendor', 'd.ingredient_id', 'd.ingredient_name_snapshot as ingredient', 'd.unit', 'd.unit_price as price'])
            ->selectRaw('COALESCE(material_receipts.purchase_date, po.order_date, material_receipts.receipt_date) as purchased')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY material_receipts.supplier_id, d.ingredient_id, d.unit ORDER BY COALESCE(material_receipts.purchase_date, po.order_date, material_receipts.receipt_date) DESC, material_receipts.id DESC, d.id DESC) as position_no');
        $prices = DB::query()->fromSub($ranked->toBase(), 'ranked')->where('position_no', '<=', 2)
            ->orderBy('price')->get()->groupBy(fn (object $row): string => $row->ingredient_id.'|'.$row->unit)
            ->map(function ($rows) use ($supplier): ?array {
                $mine = $rows->where('supplier_id', $supplier->id);
                $last = $mine->firstWhere('position_no', 1);
                if (! $last) {
                    return null;
                }
                $other = $rows->where('position_no', 1)->first(fn (object $row): bool => (int) $row->supplier_id !== $supplier->id);

                return ['last' => $last, 'previous' => $mine->firstWhere('position_no', 2)?->price, 'other' => $other];
            })->filter()->values();

        $receipts = (clone $own)->toBase()
            ->groupBy('material_receipts.id', 'receipt_number', 'receipt_date', 'supplier_name_snapshot')
            ->select(['material_receipts.id', 'receipt_number', 'receipt_date', 'supplier_name_snapshot'])
            ->selectRaw("SUM(CASE WHEN d.condition <> 'baik' THEN 1 ELSE 0 END) as issues, SUM(d.quantity * d.unit_price) as amount")
            ->orderByDesc('receipt_date')->orderByDesc('material_receipts.id')->limit(25)->get();

        return compact('summary', 'prices', 'receipts');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Supplier $supplier): InertiaResponse
    {
        return Inertia::render('Suppliers/Edit', [
            'supplier' => $this->serializeSupplier($supplier),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : $supplier->is_active;

        $supplier->update($data);

        return redirect()
            ->route('suppliers.index')
            ->with('success', "Data supplier \"{$supplier->name}\" berhasil diperbarui.");
    }

    /**
     * Toggle active status of the specified supplier.
     */
    public function toggleStatus(Supplier $supplier): RedirectResponse
    {
        $newStatus = ! $supplier->is_active;
        $supplier->update(['is_active' => $newStatus]);

        $statusText = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Status supplier \"{$supplier->name}\" berhasil {$statusText}.");
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Supplier $supplier): RedirectResponse
    {
        $hasOrders = Schema::hasTable('purchase_orders')
            && DB::table('purchase_orders')->where('vendor_id', $supplier->id)->exists();

        if ($hasOrders || MaterialReceipt::where('supplier_id', $supplier->id)->exists()) {
            // Sesuai BR-02: jangan hapus fisik jika sudah ada transaksi, cukup nonaktifkan
            $supplier->update(['is_active' => false]);

            return redirect()
                ->route('suppliers.index')
                ->with('success', "Supplier \"{$supplier->name}\" telah memiliki riwayat pengadaan sehingga statusnya dinonaktifkan (data riwayat tetap terjaga).");
        }

        $name = $supplier->name;
        $supplier->delete();

        return redirect()
            ->route('suppliers.index')
            ->with('success', "Supplier \"{$name}\" berhasil dihapus.");
    }

    /**
     * @return array{id: int, name: string, phone: ?string, email: ?string, address: ?string, notes: ?string, is_active: bool, created_at_formatted: ?string}
     */
    private function serializeSupplier(Supplier $supplier): array
    {
        return [
            ...$supplier->only(['id', 'name', 'phone', 'email', 'address', 'notes']),
            'is_active' => $supplier->isActive(),
            'created_at_formatted' => $supplier->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
        ];
    }
}
