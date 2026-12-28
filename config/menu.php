<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$pengadaanVendor = ['label' => 'Pengadaan Vendor', 'route' => ['material-receipts.index'], 'badgeKey' => 'material-receipts.index', 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Super Admin (Pemilik PT MAS) — Akses penuh ERP, Margin BI, Manajemen Akun & Pengadaan
    'super_admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda & Margin', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Pesanan & Penagihan RS', 'items' => [
            ['label' => 'Pesanan RS', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Belanja & Packing', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            ['label' => 'Riwayat Transaksi', 'route' => ['transaction-history.index'], 'badgeKey' => null, 'icon' => 'clipboard'],
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
        ]],
        ['title' => 'Gudang & Pengadaan', 'collapsible' => true, 'items' => [
            $pengadaanVendor,
            $kartuStok,
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Manajemen Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 2. Admin Operasional PT MAS — Fokus Alur RS: Pesanan RS, Nota & Invoice, Harga Jual, Katalog, Rumah Sakit (Tanpa Gudang, Pengadaan, Laba & Manajemen Akun)
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda Operasional', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Pesanan & Penagihan RS', 'items' => [
            ['label' => 'Pesanan RS', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Nota & Invoice', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'nota'], 'badgeKey' => 'monthly-invoices.index', 'icon' => 'file'],
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'clipboard'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Rumah Sakit', 'route' => ['customers.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 3. Gudang & Pengiriman — Operasional Fisik, Belanja & Packing (2 Tab), Stok & Kartu Stok (2 Tab), Bebas 100% Harga Jual & Margin
    'gudang' => [
        ['title' => 'Utama', 'items' => [$dashboard]],
        ['title' => 'Operasional RS', 'items' => [
            ['label' => 'Belanja & Packing', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
        ]],
        ['title' => 'Persediaan', 'items' => [
            ['label' => 'Penerimaan Fisik', 'route' => ['material-receipts.index'], 'badgeKey' => 'material-receipts.index', 'icon' => 'inbox'],
            ['label' => 'Stok & Kartu Stok', 'route' => ['ingredients.index'], 'badgeKey' => 'ingredients.index', 'icon' => 'package'],
        ]],
        ['title' => 'Laporan', 'items' => [$laporan]],
    ],

    // 4. Customer (Portal Rumah Sakit — Isolasi Data per customer_id)
    'customer' => [
        ['title' => 'Portal Rumah Sakit', 'items' => [
            ['label' => 'Ringkasan RS', 'route' => ['portal.dashboard'], 'icon' => 'grid'],
            ['label' => 'Kirim Pesanan', 'route' => ['portal.orders.create'], 'icon' => 'cart'],
            ['label' => 'Riwayat & Nota', 'route' => ['portal.orders.index'], 'icon' => 'file'],
            ['label' => 'Daftar Harga Jual', 'route' => ['portal.catalog'], 'icon' => 'package'],
            ['label' => 'Invoice Bulanan', 'route' => ['portal.invoices.index'], 'icon' => 'clipboard'],
        ]],
    ],

];
