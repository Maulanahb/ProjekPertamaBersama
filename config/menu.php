<?php

$dashboard = ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$purchaseOrder = ['label' => 'PO Vendor', 'route' => ['purchase-orders.index', 'purchase-orders.create'], 'icon' => 'file'];
$penerimaan = ['label' => 'Penerimaan Bahan', 'route' => ['material-receipts.index'], 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Admin & Owner PT MAS — Pusat Kendali, Margin, Smart Intake, Kontrak Harga, Nota & Invoice
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Dashboard & Margin', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Order & Penagihan RS', 'items' => [
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
            ['label' => 'Intake PO Masuk', 'route' => ['order-intakes.index'], 'icon' => 'inbox'],
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'icon' => 'cart'],
            ['label' => 'Order & Nota Kirim', 'route' => ['supply-orders.index'], 'icon' => 'cart'],
            ['label' => 'Invoice Bulanan', 'route' => ['monthly-invoices.index'], 'icon' => 'file'],
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Rumah Sakit (Klien)', 'route' => ['customers.index'], 'icon' => 'user'],
            ['label' => 'Vendor / Pasar', 'route' => ['suppliers.index'], 'icon' => 'truck'],
        ]],
        ['title' => 'Pengadaan & Stok', 'items' => [$purchaseOrder, $penerimaan, $kartuStok]],
        ['title' => 'Pengguna & Laporan', 'items' => [
            ['label' => 'Kelola Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 2. Gudang & Pengiriman — Operasional Fisik, Timbang Aktual & Retur (Harga Beli & Margin Dikunci)
    'gudang' => [
        ['title' => 'Utama', 'items' => [$dashboard]],
        ['title' => 'Fulfillment RS', 'items' => [
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'icon' => 'cart'],
            ['label' => 'Antrean Kirim RS', 'route' => ['supply-orders.index'], 'icon' => 'truck'],
        ]],
        ['title' => 'Persediaan', 'items' => [
            ['label' => 'Stok Bahan Baku', 'route' => ['ingredients.index'], 'icon' => 'package'],
            $kartuStok,
            $penerimaan,
        ]],
        ['title' => 'Laporan', 'items' => [$laporan]],
    ],

    // 3. Customer (Portal Rumah Sakit — Opsional, Isolasi Data per customer_id)
    'customer' => [
        ['title' => 'Portal Rumah Sakit', 'items' => [
            ['label' => 'Ringkasan RS', 'route' => ['portal.dashboard'], 'icon' => 'grid'],
            ['label' => 'Kirim Pesanan', 'route' => ['portal.orders.create'], 'icon' => 'cart'],
            ['label' => 'Riwayat & Nota', 'route' => ['portal.orders.index'], 'icon' => 'file'],
            ['label' => 'Daftar Harga Kontrak', 'route' => ['portal.catalog'], 'icon' => 'package'],
            ['label' => 'Invoice Bulanan', 'route' => ['portal.invoices.index'], 'icon' => 'clipboard'],
        ]],
    ],

];
