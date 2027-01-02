<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$penerimaan = ['label' => 'Penerimaan Bahan', 'route' => ['material-receipts.index'], 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Super Admin (Pemilik PT MAS) — Menu inti terkelompok rapi tanpa dropdown
    'super_admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Operasional RS', 'items' => [
            ['label' => 'Pesanan (PO) Masuk', 'route' => ['order-intakes.index'], 'icon' => 'inbox'],
            ['label' => 'Pesanan & Nota Kirim', 'route' => ['supply-orders.index'], 'icon' => 'cart'],
            ['label' => 'Harga Beli', 'route' => ['admin.purchase-prices.index'], 'icon' => 'book'],
            ['label' => 'Harga Jual / Kontrak', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
        ]],
        ['title' => 'Persediaan', 'items' => [
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'icon' => 'cart'],
            $penerimaan,
            $kartuStok,
        ]],
        ['title' => 'Master, Akun & Laporan', 'items' => [
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Rumah Sakit (Klien)', 'route' => ['customers.index'], 'icon' => 'user'],
            ['label' => 'Kelola Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 2. Admin Operasional PT MAS — Fokus Operasional RS (Tanpa Gudang, Pengadaan, Laba & Manajemen Akun)
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda Operasional', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Operasional RS', 'items' => [
            ['label' => 'Pesanan (PO) Masuk', 'route' => ['order-intakes.index'], 'icon' => 'inbox'],
            ['label' => 'Pesanan & Nota Kirim', 'route' => ['supply-orders.index'], 'icon' => 'cart'],
            ['label' => 'Invoice Bulanan', 'route' => ['monthly-invoices.index'], 'icon' => 'clipboard'],
            ['label' => 'Harga Jual / Kontrak', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
        ]],
        ['title' => 'Master & Laporan', 'items' => [
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Rumah Sakit (Klien)', 'route' => ['customers.index'], 'icon' => 'user'],
            $laporan,
        ]],
    ],

    // 3. Gudang & Pengiriman — Operasional Fisik, Timbang Aktual, Retur & Pencatatan Harga Beli Harian
    'gudang' => [
        ['title' => 'Utama', 'items' => [$dashboard]],
        ['title' => 'Pengiriman RS', 'items' => [
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'icon' => 'cart'],
            ['label' => 'Antrean Kirim RS', 'route' => ['supply-orders.index'], 'icon' => 'truck'],
        ]],
        ['title' => 'Persediaan', 'items' => [
            ['label' => 'Stok Bahan Baku', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Harga Beli', 'route' => ['admin.purchase-prices.index'], 'icon' => 'book'],
            $kartuStok,
            $penerimaan,
        ]],
        ['title' => 'Laporan', 'items' => [$laporan]],
    ],

    // 4. Customer (Portal Rumah Sakit — Isolasi Data per customer_id)
    'customer' => [
        ['title' => 'Portal Rumah Sakit', 'items' => [
            ['label' => 'Dashboard', 'route' => ['portal.dashboard'], 'icon' => 'grid'],
            ['label' => 'Kirim Pesanan', 'route' => ['portal.orders.create'], 'icon' => 'cart'],
            ['label' => 'Daftar Harga Jual', 'route' => ['portal.catalog'], 'icon' => 'package'],
            ['label' => 'Invoice Bulanan', 'route' => ['portal.invoices.index'], 'icon' => 'clipboard'],
        ]],
    ],

];
