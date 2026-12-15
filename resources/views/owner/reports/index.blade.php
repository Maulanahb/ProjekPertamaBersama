<x-app-layout>
    @php
        $user = auth()->user();
        $role = $user?->role?->value ?? '';

        $pageTitle = match ($role) {
            'owner' => 'Pusat Cetak Laporan Eksekutif',
            'admin' => 'Pusat Cetak Laporan Operasional Admin',
            'gudang' => 'Pusat Cetak Laporan Gudang & Persediaan',
            'produksi' => 'Pusat Cetak Laporan Produksi & Dapur',
            default => 'Pusat Cetak Laporan',
        };

        $pageEyebrow = match ($role) {
            'owner' => 'Laporan Manajemen',
            'admin' => 'Laporan Operasional',
            'gudang' => 'Laporan Gudang',
            'produksi' => 'Laporan Produksi',
            default => 'Laporan',
        };

        $reports = match ($role) {
            'gudang' => [
                [
                    'icon' => 'package',
                    'title' => 'Laporan Mutasi & Persediaan Stok',
                    'desc' => 'Rekapitulasi stok masuk (IN), pengeluaran ke dapur (OUT), penyesuaian fisik, dan saldo akhir per bahan baku.',
                    'route' => 'reports.inventory',
                    'button' => 'Buka & Cetak Laporan Stok (PDF)',
                ],
                [
                    'icon' => 'bar',
                    'title' => 'Laporan Kartu Stok Detail',
                    'desc' => 'Rincian kronologis setiap mutasi masuk, keluar, pengembalian sisa bahan, dan penyesuaian fisik.',
                    'route' => 'reports.stock-cards',
                    'button' => 'Buka & Cetak Kartu Stok (PDF)',
                ],
                [
                    'icon' => 'inbox',
                    'title' => 'Laporan Penerimaan Bahan Baku',
                    'desc' => 'Rekap penerimaan bahan dari PO maupun langsung, jumlah kondisi baik/rusak, dan status konfirmasi Gudang.',
                    'route' => 'reports.material-receipts',
                    'button' => 'Buka & Cetak Penerimaan (PDF)',
                ],
                [
                    'icon' => 'file',
                    'title' => 'Laporan Purchase Order (PO)',
                    'desc' => 'Rekap seluruh Purchase Order pengadaan bahan ke mitra supplier beserta status pemenuhan dan nilai belanja.',
                    'route' => 'reports.purchase-orders',
                    'button' => 'Buka & Cetak Laporan PO (PDF)',
                ],
                [
                    'icon' => 'check',
                    'title' => 'Laporan Material Request',
                    'desc' => 'Rekap permintaan bahan baku dari Produksi, status verifikasi, jumlah diminta vs diserahkan, dan sisa pemenuhan.',
                    'route' => 'reports.material-requests',
                    'button' => 'Buka & Cetak Material Request (PDF)',
                ],
            ],
            'produksi' => [
                [
                    'icon' => 'clock',
                    'title' => 'Laporan Rencana Produksi & BOM',
                    'desc' => 'Rekap jadwal masak, pesanan katering terkait, target porsi terkunci, dan status rencana produksi.',
                    'route' => 'reports.production-plans',
                    'button' => 'Buka & Cetak Rencana & BOM (PDF)',
                ],
                [
                    'icon' => 'bar',
                    'title' => 'Laporan Realisasi Masak',
                    'desc' => 'Rekap target rencana porsi vs realisasi matang aktual, persentase ketercapaian, dan batch produksi selesai.',
                    'route' => 'reports.production',
                    'button' => 'Buka & Cetak Realisasi Masak (PDF)',
                ],
                [
                    'icon' => 'check',
                    'title' => 'Laporan Material Request Produksi',
                    'desc' => 'Rekap permintaan bahan baku ke Gudang beserta status pemenuhan dan referensi rencana produksi.',
                    'route' => 'reports.material-requests',
                    'button' => 'Buka & Cetak Material Request (PDF)',
                ],
            ],
            'admin' => [
                [
                    'icon' => 'bar',
                    'title' => 'Laporan Rekapitulasi Produksi',
                    'desc' => 'Merekap target rencana porsi masakan dapur vs realisasi matang aktual, persentase ketercapaian efisiensi, dan daftar batch produksi.',
                    'route' => 'owner.reports.production',
                    'button' => 'Buka & Cetak Laporan Produksi (PDF)',
                ],
                [
                    'icon' => 'cart',
                    'title' => 'Laporan Pesanan Katering',
                    'desc' => 'Merekap seluruh pesanan katering pelanggan, tanggal diterima/acara, total porsi, nilai pesanan, dan status pelaksanaan.',
                    'route' => 'reports.orders',
                    'button' => 'Buka & Cetak Laporan Pesanan (PDF)',
                ],
                [
                    'icon' => 'package',
                    'title' => 'Laporan Mutasi Persediaan Bahan Gudang',
                    'desc' => 'Merekapitulasi seluruh mutasi barang masuk (IN), mutasi pengeluaran ke dapur (OUT), koreksi fisik, serta stok sisa per bahan baku.',
                    'route' => 'owner.reports.inventory',
                    'button' => 'Buka & Cetak Laporan Persediaan (PDF)',
                ],
            ],
            default => [
                [
                    'icon' => 'bar',
                    'title' => 'Laporan Rekapitulasi Produksi',
                    'desc' => 'Merekap target rencana porsi masakan dapur vs realisasi matang aktual, persentase ketercapaian efisiensi, dan daftar batch produksi.',
                    'route' => 'owner.reports.production',
                    'button' => 'Buka & Cetak Laporan Produksi (PDF)',
                ],
                [
                    'icon' => 'cart',
                    'title' => 'Laporan Pesanan Katering',
                    'desc' => 'Merekap seluruh pesanan katering pelanggan, tanggal diterima/acara, total porsi, nilai pesanan, dan status pelaksanaan.',
                    'route' => 'reports.orders',
                    'button' => 'Buka & Cetak Laporan Pesanan (PDF)',
                ],
                [
                    'icon' => 'package',
                    'title' => 'Laporan Mutasi Persediaan Bahan Gudang',
                    'desc' => 'Merekapitulasi seluruh mutasi barang masuk (IN), mutasi pengeluaran ke dapur (OUT), koreksi fisik, serta stok sisa per bahan baku.',
                    'route' => 'owner.reports.inventory',
                    'button' => 'Buka & Cetak Laporan Persediaan (PDF)',
                ],
                [
                    'icon' => 'users',
                    'title' => 'Laporan Rekapitulasi Mitra Supplier',
                    'desc' => 'Merekapitulasi profil vendor pemasok bahan, akumulasi pesanan pembelian (PO), nominal belanja pengadaan bahan, serta status keaktifan mitra.',
                    'route' => 'owner.reports.suppliers',
                    'button' => 'Buka & Cetak Laporan Supplier (PDF)',
                ],
            ],
        };
    @endphp

    <x-page-header :eyebrow="$pageEyebrow" :title="$pageTitle">
        @if ($user?->isOwner())
        <x-slot name="actions">
            <x-button variant="outline" :href="route('owner.nutrition.index')">&larr; Evaluasi Gizi Menu</x-button>
        </x-slot>
        @endif
    </x-page-header>

    <div class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($reports as $i => $report)
        <x-card class="flex flex-col justify-between gap-5 sm:p-6 xl:p-7">
            <div>
                <span class="mb-4 flex h-12 w-12 items-center justify-center rounded-input bg-info-bg text-primary">
                    <x-icon :name="$report['icon']" class="h-6 w-6" />
                </span>
                <h3 class="font-display text-h3 text-ink">{{ $report['title'] }}</h3>
                <p class="mt-1.5 text-body leading-relaxed text-muted">{{ $report['desc'] }}</p>
            </div>

            <form method="GET" action="{{ route($report['route']) }}" target="_blank" class="space-y-4 border-t border-line pt-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-2">
                    <div>
                        <x-input-label for="from_date_{{ $i }}" value="Dari Tanggal" />
                        <x-text-input type="date" name="from_date" id="from_date_{{ $i }}" :value="date('Y-m-01')" class="mt-1.5 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="to_date_{{ $i }}" value="Sampai Tanggal" />
                        <x-text-input type="date" name="to_date" id="to_date_{{ $i }}" :value="date('Y-m-t')" class="mt-1.5 block w-full" />
                    </div>
                </div>

                <x-button type="submit" class="w-full">
                    <x-icon name="printer" class="h-4 w-4" />
                    {{ $report['button'] }}
                </x-button>
            </form>
        </x-card>
        @endforeach
    </div>
</x-app-layout>
