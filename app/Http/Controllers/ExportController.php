<?php

namespace App\Http\Controllers;

use App\Jobs\ExportDataJob;
use App\Services\ExportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function __construct(
        protected ExportService $exportService
    ) {}

    /**
     * Ekspor data modul ke CSV (Streaming lazyById), Unduh PDF (DomPDF limit 50), atau delegasikan ke background Queue Worker.
     */
    public function export(Request $request, string $module, string $format): StreamedResponse|Response|View|RedirectResponse
    {
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) && trim($rawSearch) !== '' ? trim($rawSearch) : null;
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, ['active', 'inactive'], true) ? $rawStatus : null;

        // Validasi modul yang didukung
        if (! in_array($module, ['customers', 'ingredients', 'catering-orders', 'suppliers', 'products'], true)) {
            abort(404, 'Modul ekspor tidak ditemukan.');
        }

        // P1-1 & Bug 2: Lindungi PII pelanggan, pesanan & supplier dari ekspor oleh akun mode demo
        if ($request->user()?->isDemo() && in_array($module, ['customers', 'catering-orders', 'suppliers'], true)) {
            abort(403, 'Ekspor data pelanggan, pesanan, dan supplier dibatasi pada akun mode demo.');
        }

        // Format 1: Background Queue Worker Job (Materi Pertemuan 9 - Langkah 8)
        if ($format === 'queue') {
            ExportDataJob::dispatch($module, 'csv', (int) auth()->id(), $search);

            return back()->with('success', "Permintaan ekspor data {$module} telah dijadwalkan ke Background Worker.");
        }

        // Format 2: Streaming CSV via lazyById() generator (Materi Pertemuan 9 - Langkah 3 & 4)
        if ($format === 'csv') {
            return match ($module) {
                'customers' => $this->exportService->streamCsv(
                    'data-pelanggan-'.now()->format('Ymd'),
                    $this->exportService->customerQuery($search),
                    $this->exportService->customerHeaders(),
                    fn ($c) => $this->exportService->mapCustomer($c)
                ),
                'ingredients' => $this->exportService->streamCsv(
                    'stok-bahan-baku-'.now()->format('Ymd'),
                    $this->exportService->ingredientQuery($search),
                    $this->exportService->ingredientHeaders(),
                    fn ($i) => $this->exportService->mapIngredient($i)
                ),
                'catering-orders' => $this->exportService->streamCsv(
                    'pesanan-katering-'.now()->format('Ymd'),
                    $this->exportService->cateringOrderQuery($search),
                    $this->exportService->cateringOrderHeaders(),
                    fn ($o) => $this->exportService->mapCateringOrder($o)
                ),
                'suppliers' => $this->exportService->streamCsv(
                    'data-supplier-'.now()->format('Ymd'),
                    $this->exportService->supplierQuery($search),
                    $this->exportService->supplierHeaders(),
                    fn ($s) => $this->exportService->mapSupplier($s)
                ),
                'products' => $this->exportService->streamCsv(
                    'master-menu-makanan-'.now()->format('Ymd'),
                    $this->exportService->productQuery($search, $status),
                    $this->exportService->productHeaders(),
                    fn ($p) => $this->exportService->mapProduct($p)
                ),
            };
        }

        // Siapkan dataset untuk PDF & Excel
        $dataset = match ($module) {
            'customers' => [
                'title' => 'Laporan Rekapitulasi Data Pelanggan',
                'filename' => 'data-pelanggan-'.now()->format('Ymd'),
                'data' => $this->exportService->exportCustomers($search),
            ],
            'ingredients' => [
                'title' => 'Laporan Rekapitulasi Stok Bahan Baku Gudang',
                'filename' => 'stok-bahan-baku-'.now()->format('Ymd'),
                'data' => $this->exportService->exportIngredients($search),
            ],
            'catering-orders' => [
                'title' => 'Laporan Rekapitulasi Pesanan Katering',
                'filename' => 'pesanan-katering-'.now()->format('Ymd'),
                'data' => $this->exportService->exportCateringOrders($search),
            ],
            'suppliers' => [
                'title' => 'Laporan Rekapitulasi Mitra Supplier',
                'filename' => 'data-supplier-'.now()->format('Ymd'),
                'data' => $this->exportService->exportSuppliers($search),
            ],
            'products' => [
                'title' => 'Laporan Rekapitulasi Master Menu Makanan & Nilai Gizi',
                'filename' => 'master-menu-makanan-'.now()->format('Ymd'),
                'data' => $this->exportService->exportProducts($search, $status),
            ],
        };

        // Format 3: Direct PDF Download via DomPDF (batas maksimal 50 baris agar hemat memori sesuai Jobsheet P9)
        if ($format === 'pdf') {
            if ($request->query('mode') === 'print') {
                return view('exports.print', [
                    'title' => $dataset['title'],
                    'module' => $module,
                    'headers' => $dataset['data']['headers'],
                    'rows' => $dataset['data']['rows'],
                    'printedAt' => now(),
                    'user' => auth()->user(),
                ]);
            }

            $allRows = $dataset['data']['rows'];
            $limitedRows = array_slice($allRows, 0, 50);

            $pdf = Pdf::loadView('exports.pdf', [
                'title' => $dataset['title'],
                'module' => $module,
                'headers' => $dataset['data']['headers'],
                'rows' => $limitedRows,
                'totalCount' => count($allRows),
                'displayedCount' => count($limitedRows),
                'printedAt' => now(),
                'user' => auth()->user(),
            ])->setPaper('a4', 'landscape');

            return $pdf->download($dataset['filename'].'.pdf');
        }

        // Format 4: Excel / Spreadsheet Download (Materi Pertemuan 9 - Langkah 5)
        return $this->exportService->downloadExcel(
            $dataset['filename'],
            $dataset['data']['headers'],
            $dataset['data']['rows']
        );
    }
}
