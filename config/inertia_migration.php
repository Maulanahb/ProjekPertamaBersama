<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Daftar Allowlist Route yang Sudah Dimigrasi ke Inertia SPA
    |--------------------------------------------------------------------------
    | Menjadi single source of truth bagi NavigationMenuService dan AppLink.tsx
    | selama fase coexistence Blade ↔ Inertia. Route di luar daftar ini akan
    | dinavigasi memakai full browser navigation (<a href>) agar tidak memicu
    | invalid-response modal Inertia.
    */
    'migrated_routes' => [
        // Fase 1 — Customers
        'customers.index',
        'customers.create',
        'customers.show',
        'customers.edit',

        // Fase 2 — Master Data & Admin
        'suppliers.index',
        'suppliers.create',
        'suppliers.show',
        'suppliers.edit',

        'ingredients.index',
        'ingredients.create',
        'ingredients.show',
        'ingredients.edit',

        'products.index',
        'products.create',
        'products.show',
        'products.edit',
        'products.recipe.edit',

        'admin.users.index',
        'admin.users.create',
        'admin.users.edit',
        'admin.account-requests.index',
        'admin.password-resets.index',

        // Fase 3A — Pesanan, Pengadaan & Inventaris
        'catering-orders.index',
        'catering-orders.create',
        'catering-orders.show',
        'catering-orders.edit',

        'purchase-orders.index',
        'purchase-orders.create',
        'purchase-orders.show',

        'material-receipts.index',
        'material-receipts.create',
        'material-receipts.show',
        'material-receipts.edit',

        'stock-cards.index',
        'stock-adjustments.create',

        // Fase 3B — Produksi, Permintaan Bahan, Pemakaian & Realisasi
        'production-plans.index',
        'production-plans.calendar',
        'production-plans.create',
        'production-plans.show',
        'production-plans.edit',
        'production-plans.ingredients',

        'material-requests.index',
        'material-requests.create',
        'material-requests.show',

        'production-plans.material-usages.show',
        'production-plans.material-usages.create',
        'material-returns.index',

        'productions.index',
        'productions.create',
        'production-plans.realization.create',

        // Fase 4 — Dashboards, Monitoring & Report Hub
        'dashboard',
        'admin.dashboard',
        'owner.dashboard',
        'gudang.dashboard',
        'produksi.dashboard',
        'owner.production-monitoring.index',
        'owner.nutrition.index',
        'owner.reports.index',
        'reports.index',

        // Fase 5 — Auth, Profile, Portal Mitra
        'welcome',
        'pages.about-foodflow',
        'pages.features-foodflow',
        'login',
        'password.request',
        'password.reset',
        'account-request.create',
        'two-factor.challenge',
        'verification.notice',
        'password.confirm',
        'profile.edit',
    ],

];
