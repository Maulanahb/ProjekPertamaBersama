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
     * Ekspor data modul PT MAS ke CSV, Excel, PDF, atau Background Queue Worker.
     */
    public function export(Request $request, string $module, string $format): StreamedResponse|Response|View|RedirectResponse
    {
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) && trim($rawSearch) !== '' ? trim($rawSearch) : null;

        if (! in_array($module, ['customers', 'ingredients', 'suppliers'], true)) {
            abort(404, 'Modul ekspor tidak ditemukan.');
        }

        if ($request->user()?->isCustomer()) {
            abort(403, 'Akses Ditolak: Portal Rumah Sakit tidak memiliki akses ke ekspor internal.');
        }

        if ($module === 'customers' && ! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Data rumah sakit/klien hanya dapat diekspor oleh Admin.');
        }

        if ($module === 'suppliers' && ! $request->user()?->canAccessWarehouse()) {
            abort(403, 'Akses Ditolak: Data pemasok hanya dapat diekspor oleh Super Admin atau Gudang.');
        }

        $user = $request->user();
        $includeStock = (bool) $user?->canAccessWarehouse();
        $includeSellPrice = (bool) $user?->isAdmin();
        $includeBuyPrice = (bool) $user?->isSuperAdmin();

        if ($format === 'queue') {
            ExportDataJob::dispatch($module, 'csv', (int) auth()->id(), $search, $includeBuyPrice, $includeStock, $includeSellPrice);

            return back()->with('success', "Permintaan ekspor data {$module} telah dijadwalkan ke Background Worker.");
        }

        if ($format === 'csv') {
            return match ($module) {
                'customers' => $this->exportService->streamCsv(
                    'data-rumah-sakit-'.now()->format('Ymd'),
                    $this->exportService->customerQuery($search),
                    $this->exportService->customerHeaders(),
                    fn ($c) => $this->exportService->mapCustomer($c)
                ),
                'ingredients' => $this->exportService->streamCsv(
                    'katalog-bahan-baku-'.now()->format('Ymd'),
                    $this->exportService->ingredientQuery($search),
                    $this->exportService->ingredientHeaders($includeBuyPrice, $includeStock, $includeSellPrice),
                    fn ($i) => $this->exportService->mapIngredient($i, $includeBuyPrice, $includeStock, $includeSellPrice)
                ),
                'suppliers' => $this->exportService->streamCsv(
                    'data-vendor-'.now()->format('Ymd'),
                    $this->exportService->supplierQuery($search),
                    $this->exportService->supplierHeaders(),
                    fn ($s) => $this->exportService->mapSupplier($s)
                ),
            };
        }

        $dataset = match ($module) {
            'customers' => [
                'title' => 'Laporan Rekapitulasi Rumah Sakit / Klien',
                'filename' => 'data-rumah-sakit-'.now()->format('Ymd'),
                'data' => $this->exportService->exportCustomers($search),
            ],
            'ingredients' => [
                'title' => $includeStock ? 'Laporan Rekapitulasi Katalog & Stok Bahan Baku' : 'Laporan Rekapitulasi Katalog Bahan Baku',
                'filename' => 'katalog-bahan-baku-'.now()->format('Ymd'),
                'data' => $this->exportService->exportIngredients($search, $includeBuyPrice, $includeStock, $includeSellPrice),
            ],
            'suppliers' => [
                'title' => 'Laporan Rekapitulasi Vendor / Pasar Pemasok',
                'filename' => 'data-vendor-'.now()->format('Ymd'),
                'data' => $this->exportService->exportSuppliers($search),
            ],
        };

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

        return $this->exportService->downloadExcel(
            $dataset['filename'],
            $dataset['data']['headers'],
            $dataset['data']['rows']
        );
    }
}
