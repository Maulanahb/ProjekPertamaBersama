<?php

namespace App\Http\Controllers\Owner;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReportController extends Controller
{
    /**
     * Halaman Hub Pusat Cetak Laporan PT MAS (Admin & Gudang).
     */
    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $isAdmin = (bool) $user?->isAdmin();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();
        $canAccessWarehouse = (bool) $user?->canAccessWarehouse();
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));

        $pageTitle = match (true) {
            $isSuperAdmin => 'Pusat Cetak Laporan Operasional & Pengadaan',
            $isAdmin => 'Pusat Cetak Laporan Operasional RS',
            default => 'Pusat Cetak Laporan Gudang & Persediaan',
        };

        $pageEyebrow = $isAdmin ? 'Laporan PT MAS' : 'Laporan Gudang';

        /** @var list<array{icon: string, title: string, description: string, routeName: string, button: string}> $reports */
        $reports = [
            [
                'icon' => 'truck',
                'title' => 'Laporan Pengiriman & Nota RS',
                'description' => $isAdmin
                    ? 'Rekap pengiriman harian per RS & nomor nota Hermina beserta perbandingan Qty PO vs timbang aktual (kurang/tambah) dan subtotal proporsional per berat.'
                    : 'Rekap pengiriman harian per RS & nomor surat jalan beserta perbandingan Qty PO vs timbang aktual (tanpa harga).',
                'routeName' => 'reports.supply-orders',
                'button' => 'Cetak Laporan Pengiriman RS (PDF)',
            ],
        ];

        if ($canAccessWarehouse) {
            $reports[] = [
                'icon' => 'package',
                'title' => 'Laporan Mutasi Persediaan Bahan',
                'description' => 'Rekap stok masuk vendor, keluar pengiriman RS, penyesuaian fisik, dan saldo akhir per SKU.',
                'routeName' => 'reports.inventory',
                'button' => 'Cetak Laporan Persediaan (PDF)',
            ];
            $reports[] = [
                'icon' => 'bar',
                'title' => 'Laporan Kartu Stok',
                'description' => 'Riwayat kronologis mutasi masuk, keluar pengiriman RS, dan penyesuaian stok gudang.',
                'routeName' => 'reports.stock-cards',
                'button' => 'Cetak Kartu Stok (PDF)',
            ];
            $reports[] = [
                'icon' => 'inbox',
                'title' => 'Laporan Penerimaan Bahan Vendor',
                'description' => 'Rekap penerimaan dari Pesanan Pembelian (PO) vendor atau pasar langsung beserta kondisi barang.',
                'routeName' => 'reports.material-receipts',
                'button' => 'Cetak Laporan Penerimaan (PDF)',
            ];
        }

        if ($isSuperAdmin) {
            $reports[] = [
                'icon' => 'file',
                'title' => 'Laporan Pesanan Pembelian (PO Vendor)',
                'description' => 'Rekap pesanan pembelian ke vendor beserta nominal belanja dan status pemenuhan.',
                'routeName' => 'reports.purchase-orders',
                'button' => 'Cetak Laporan PO Vendor (PDF)',
            ];
            $reports[] = [
                'icon' => 'users',
                'title' => 'Laporan Rekapitulasi Vendor',
                'description' => 'Profil vendor pemasok, jumlah PO, total belanja, dan status keaktifan.',
                'routeName' => 'reports.suppliers',
                'button' => 'Cetak Laporan Vendor (PDF)',
            ];
        }

        return Inertia::render('Reports/Hub', [
            'title' => $pageTitle,
            'eyebrow' => $pageEyebrow,
            'reports' => $reports,
            'fromDate' => $now->format('Y-m-01'),
            'toDate' => $now->format('Y-m-t'),
        ]);
    }

    /**
     * Laporan Resmi Pengiriman & Nota Rumah Sakit (Qty PO vs Timbang Aktual & Biaya Proporsional).
     */
    public function supplyOrders(Request $request): View
    {
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));
        $canViewPrices = (bool) $request->user()?->isAdmin();

        $orders = SupplyOrder::query()
            ->with(['customer:id,name,city,nota_code', 'items.ingredient:id,name,unit'])
            ->where('status', 'delivered')
            ->realizedInPeriod($fromDate, $toDate)
            ->orderByRaw('COALESCE(delivered_at, delivery_date) asc')
            ->orderBy('id')
            ->get();

        $totalSell = $canViewPrices
            ? round((float) $orders->sum(fn (SupplyOrder $o): float => (float) $o->total_sell_amount), 2)
            : 0.0;
        $totalItems = (int) $orders->sum(fn (SupplyOrder $o): int => $o->items->count());

        return view('reports.supply-orders-print', [
            'orders' => $orders,
            'totalSell' => $totalSell,
            'totalItems' => $totalItems,
            'canViewPrices' => $canViewPrices,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Mutasi & Persediaan Bahan Baku Gudang (Print Ready Layout).
     */
    public function inventory(Request $request): View
    {
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));
        $canViewPrices = (bool) $request->user()?->isSuperAdmin();

        $ingredients = Ingredient::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'current_stock', 'minimum_stock', 'standard_price']);

        $aggRows = IngredientStockTransaction::query()
            ->selectRaw('ingredient_id, transaction_type, COALESCE(SUM(quantity), 0) as total_qty')
            ->whereDate('transaction_date', '>=', $fromDate)
            ->whereDate('transaction_date', '<=', $toDate)
            ->groupBy('ingredient_id', 'transaction_type')
            ->get();

        $totalsByIngredient = [];
        foreach ($aggRows as $row) {
            $totalsByIngredient[(int) $row->ingredient_id][(string) $row->transaction_type] = (float) $row->total_qty;
        }

        $reportData = $ingredients->map(function ($ing) use ($totalsByIngredient, $canViewPrices) {
            $bucket = $totalsByIngredient[$ing->id] ?? [];
            $currentStock = (float) ($ing->current_stock ?? 0);
            $unitPrice = $canViewPrices ? (float) ($ing->standard_price ?? 0) : 0.0;

            return [
                'ingredient' => $ing,
                'total_in' => (float) ($bucket['in'] ?? 0),
                'total_out' => (float) ($bucket['out'] ?? 0),
                'total_adj' => (float) ($bucket['adjustment'] ?? 0),
                'current_stock' => $currentStock,
                'unit_price' => $unitPrice,
                'stock_value' => $currentStock * $unitPrice,
            ];
        });

        return view('owner.reports.inventory-print', [
            'reportData' => $reportData,
            'totalStockValue' => $canViewPrices ? (float) $reportData->sum('stock_value') : 0.0,
            'canViewPrices' => $canViewPrices,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Kinerja & Rekapitulasi Mitra Vendor / Pasar (Admin-only).
     */
    public function suppliers(Request $request): View
    {
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $suppliers = Supplier::query()
            ->with(['purchaseOrders' => function ($query) use ($fromDate, $toDate) {
                $query->whereDate('order_date', '>=', $fromDate)
                    ->whereDate('order_date', '<=', $toDate)
                    ->withSum('details as computed_total', 'subtotal');
            }])
            ->orderBy('name')
            ->get();

        $reportData = $suppliers->map(function ($supplier) {
            $allPos = $supplier->purchaseOrders;
            $activePos = $allPos->reject(fn ($po): bool => $po->status === PurchaseOrderStatus::Cancelled);
            $cancelledPos = $allPos->filter(fn ($po): bool => $po->status === PurchaseOrderStatus::Cancelled);

            $poCount = $activePos->count();
            $poSpend = (float) $activePos->sum(function ($po): float {
                $detailTotal = (float) ($po->computed_total ?? 0);

                return $detailTotal > 0 ? $detailTotal : (float) ($po->total_amount ?? 0);
            });

            return [
                'supplier' => $supplier,
                'po_count' => $poCount,
                'po_spend' => $poSpend,
                'cancelled_po_count' => $cancelledPos->count(),
                'latest_po' => $activePos->sortByDesc('order_date')->first(),
            ];
        });

        return view('owner.reports.supplier-print', [
            'reportData' => $reportData,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'totalAllPo' => (int) $reportData->sum('po_count'),
            'totalAllSpend' => (float) $reportData->sum('po_spend'),
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Kartu Stok Detail (Gudang & Admin).
     */
    public function stockCards(Request $request): View
    {
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $transactions = IngredientStockTransaction::query()
            ->with(['ingredient:id,name,unit', 'creator:id,name'])
            ->whereDate('transaction_date', '>=', $fromDate)
            ->whereDate('transaction_date', '<=', $toDate)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return view('reports.stock-cards-print', [
            'transactions' => $transactions,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Penerimaan Bahan Baku (Gudang & Admin).
     */
    public function materialReceipts(Request $request): View
    {
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $receipts = MaterialReceipt::query()
            ->with(['supplier:id,name', 'purchaseOrder:id,order_number', 'details.ingredient:id,name,unit', 'creator:id,name', 'confirmer:id,name'])
            ->whereDate('receipt_date', '>=', $fromDate)
            ->whereDate('receipt_date', '<=', $toDate)
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->get();

        return view('reports.material-receipts-print', [
            'receipts' => $receipts,
            'canViewPrices' => (bool) $request->user()?->isSuperAdmin(),
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Purchase Order Vendor (Admin-only).
     */
    public function purchaseOrders(Request $request): View
    {
        $now = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $purchaseOrders = PurchaseOrder::query()
            ->with(['vendor:id,name', 'creator:id,name'])
            ->withSum('details as computed_total', 'subtotal')
            ->whereDate('order_date', '>=', $fromDate)
            ->whereDate('order_date', '<=', $toDate)
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->get();

        return view('reports.purchase-orders-print', [
            'purchaseOrders' => $purchaseOrders,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }
}
