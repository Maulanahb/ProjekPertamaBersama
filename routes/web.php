<?php

use App\Http\Controllers\Admin\AccountRequestController as AdminAccountRequestController;
use App\Http\Controllers\Admin\PasswordResetRequestController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CateringOrderController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\IngredientController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\MaterialReceiptController;
use App\Http\Controllers\MaterialRequestController;
use App\Http\Controllers\Owner\ProductionMonitoringController;
use App\Http\Controllers\Owner\ReportController as OwnerReportController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductionDashboardController;
use App\Http\Controllers\ProductionMaterialUsageController;
use App\Http\Controllers\ProductionPlanController;
use App\Http\Controllers\ProductionRealizationController;
use App\Http\Controllers\ProductRecipeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StockCardController;
use App\Http\Controllers\SupplierController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('welcome');
Route::view('/tentang-foodflow', 'pages.about-foodflow')->name('pages.about-foodflow');
Route::view('/fitur-foodflow', 'pages.features-foodflow')->name('pages.features-foodflow');
Route::redirect('/tentang', '/tentang-foodflow', 301);
Route::redirect('/fitur', '/fitur-foodflow', 301);
Route::redirect('/fitur-erp-katering', '/fitur-foodflow', 301);
Route::redirect('/pesan', '/#kontak', 302)->name('pesan');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Redirect generic dashboard ke dashboard sesuai role
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth'])
    ->name('dashboard');

// 1. Admin / Staff Operasional
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::view('/dashboard', 'dashboard.admin')->name('dashboard');

    // Manajemen Pengguna (UC-03)
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->withTrashed()->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->withTrashed()->name('users.update');
    Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->withTrashed()->name('users.toggle-status');
    Route::delete('/users/{user}/archive', [UserController::class, 'archive'])->withTrashed()->name('users.archive');
    Route::patch('/users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
    Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->withTrashed()->name('users.reset-password');
    Route::patch('/users/{user}/unlink-google', [UserController::class, 'unlinkGoogle'])->withTrashed()->name('users.unlink-google');

    // Permintaan Pemulihan Kata Sandi (UC-02)
    Route::get('/password-resets', [PasswordResetRequestController::class, 'index'])->name('password-resets.index');
    Route::put('/password-resets/{passwordReset}/approve', [PasswordResetRequestController::class, 'approve'])->name('password-resets.approve');
    Route::patch('/password-resets/{passwordReset}/reject', [PasswordResetRequestController::class, 'reject'])->name('password-resets.reject');

    // Permintaan Pembuatan Akun Staf Operasional
    Route::get('/account-requests', [AdminAccountRequestController::class, 'index'])->name('account-requests.index');
    Route::put('/account-requests/{accountRequest}/approve', [AdminAccountRequestController::class, 'approve'])->name('account-requests.approve');
    Route::patch('/account-requests/{accountRequest}/reject', [AdminAccountRequestController::class, 'reject'])->name('account-requests.reject');
});

// 2. Staff Gudang / Inventory
Route::middleware(['auth', 'role:gudang'])->prefix('gudang')->name('gudang.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'gudang'])->name('dashboard');
});

// 3. Staff Produksi / Ahli Gizi
Route::middleware(['auth', 'role:produksi'])
    ->prefix('produksi')
    ->name('produksi.')
    ->group(function () {
        Route::get('/dashboard', ProductionDashboardController::class)
            ->name('dashboard');
    });

// 4. Owner / Manager
Route::middleware(['auth', 'role:owner'])->prefix('owner')->name('owner.')->group(function () {
    Route::view('/dashboard', 'dashboard.owner')->name('dashboard');
});

// Dashboard Monitoring Live Capaian Produksi & Pusat Cetak Laporan (URUTAN 17 & 18, FR-37, FR-40: Owner & Admin)
Route::middleware(['auth', 'role:admin,owner'])->group(function () {
    Route::get('/owner/production-monitoring', [ProductionMonitoringController::class, 'index'])
        ->name('owner.production-monitoring.index');
    Route::get('/owner/reports', [OwnerReportController::class, 'index'])
        ->name('owner.reports.index');
    Route::get('/owner/reports/production', [OwnerReportController::class, 'production'])
        ->name('owner.reports.production');
    Route::get('/owner/reports/inventory', [OwnerReportController::class, 'inventory'])
        ->name('owner.reports.inventory');
    Route::get('/owner/reports/suppliers', [OwnerReportController::class, 'suppliers'])
        ->name('owner.reports.suppliers');
});

// Pusat Cetak Laporan Seragam untuk Seluruh Role (Admin, Owner, Gudang, Produksi)
Route::middleware(['auth', 'role:admin,owner,gudang,produksi'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [OwnerReportController::class, 'index'])->name('index');
    Route::get('/material-requests', [OwnerReportController::class, 'materialRequests'])->name('material-requests');
});

// Pencarian server-side ringan untuk dropdown menu & bahan baku
Route::middleware(['auth', 'throttle:60,1'])->prefix('lookup')->name('lookup.')->group(function () {
    Route::get('/products', [LookupController::class, 'products'])->name('products');
    Route::get('/ingredients', [LookupController::class, 'ingredients'])->name('ingredients');
});

Route::middleware(['auth', 'role:admin,owner'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/orders', [OwnerReportController::class, 'orders'])->name('orders');
});

Route::middleware(['auth', 'role:admin,owner,gudang'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/inventory', [OwnerReportController::class, 'inventory'])->name('inventory');
    Route::get('/stock-cards', [OwnerReportController::class, 'stockCards'])->name('stock-cards');
    Route::get('/material-receipts', [OwnerReportController::class, 'materialReceipts'])->name('material-receipts');
    Route::get('/purchase-orders', [OwnerReportController::class, 'purchaseOrders'])->name('purchase-orders');
});

Route::middleware(['auth', 'role:admin,owner,produksi'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/production', [OwnerReportController::class, 'production'])->name('production');
    Route::get('/production-plans', [OwnerReportController::class, 'productionPlans'])->name('production-plans');
    Route::get('/material-usages', [OwnerReportController::class, 'materialUsages'])->name('material-usages');
});

// Monitoring Evaluasi Gizi Menu (URUTAN 18, FR-39, UC-11: Khusus Owner)
Route::middleware(['auth', 'role:owner'])->group(function () {
    Route::get('/owner/nutrition-monitoring', [OwnerReportController::class, 'nutrition'])
        ->name('owner.nutrition.index');
});

// Master Bahan Baku (UC-04: Kelola oleh Admin & Gudang, Lihat oleh Produksi & Owner)
Route::middleware(['auth'])->group(function () {
    // 1. Rute list (semua 4 role)
    Route::get('/ingredients', [IngredientController::class, 'index'])
        ->middleware('role:admin,gudang,produksi,owner')
        ->name('ingredients.index');

    // 2. Form create & store (khusus admin & gudang) - harus sebelum wildcard {ingredient}
    Route::get('/ingredients/create', [IngredientController::class, 'create'])
        ->middleware('role:admin,gudang')
        ->name('ingredients.create');
    Route::post('/ingredients', [IngredientController::class, 'store'])
        ->middleware('role:admin,gudang')
        ->name('ingredients.store');
    Route::get('/ingredients/import/template', [IngredientController::class, 'downloadImportTemplate'])
        ->middleware('role:admin,gudang')
        ->name('ingredients.import.template');
    Route::post('/ingredients/import', [IngredientController::class, 'import'])
        ->middleware('role:admin,gudang')
        ->name('ingredients.import');

    // 3. Rute detail view (semua 4 role)
    Route::get('/ingredients/{ingredient}', [IngredientController::class, 'show'])
        ->middleware('role:admin,gudang,produksi,owner')
        ->name('ingredients.show');

    // 4. Edit, update, toggle-status, destroy (khusus admin & gudang)
    Route::middleware('role:admin,gudang')->group(function () {
        Route::get('/ingredients/{ingredient}/edit', [IngredientController::class, 'edit'])->name('ingredients.edit');
        Route::put('/ingredients/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
        Route::patch('/ingredients/{ingredient}/toggle-status', [IngredientController::class, 'toggleStatus'])->name('ingredients.toggle-status');
        Route::delete('/ingredients/{ingredient}', [IngredientController::class, 'destroy'])
            ->name('ingredients.destroy');
    });
});

// Master Data Supplier (UC-25: Kelola oleh Admin, Lihat oleh Gudang & Owner, Produksi ditolak)
Route::middleware(['auth'])->group(function () {
    // 1. Rute list (Admin, Gudang, Owner)
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('role:admin,gudang,owner')
        ->name('suppliers.index');

    // 2. Form create & store (khusus Admin) - harus sebelum wildcard {supplier}
    Route::get('/suppliers/create', [SupplierController::class, 'create'])
        ->middleware('role:admin')
        ->name('suppliers.create');
    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('role:admin')
        ->name('suppliers.store');

    // 3. Rute detail view (Admin, Gudang, Owner)
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])
        ->middleware('role:admin,gudang,owner')
        ->name('suppliers.show');

    // 4. Edit, update, toggle-status, destroy (khusus Admin)
    Route::middleware('role:admin')->group(function () {
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::patch('/suppliers/{supplier}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('suppliers.toggle-status');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
    });
});

// Master Data Pelanggan (Admin-only; role lain mendapat 403)
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/customers', [CustomerController::class, 'index'])
        ->name('customers.index');
    Route::get('/customers/create', [CustomerController::class, 'create'])
        ->name('customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])
        ->name('customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])
        ->name('customers.show');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::patch('/customers/{customer}/toggle-status', [CustomerController::class, 'toggleStatus'])->name('customers.toggle-status');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
});

// Master Data Menu Makanan & Rekap Gizi (UC-23, FR-11, FR-12: Kelola oleh Produksi; Admin, Gudang, & Owner hanya lihat/monitoring)
Route::middleware(['auth'])->group(function () {
    // 1. Rute list (semua 4 role)
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('products.index');

    // 2. Form create & store + redirect kompatibilitas export lama - sebelum wildcard {product}
    Route::get('/products/create', [ProductController::class, 'create'])
        ->middleware('role:produksi')
        ->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('role:produksi')
        ->name('products.store');
    Route::get('/products/export', function (Request $request) {
        $format = in_array($request->query('format'), ['excel', 'pdf', 'csv', 'queue'], true)
            ? (string) $request->query('format')
            : 'excel';

        return redirect()->route('export.data', array_filter([
            'module' => 'products',
            'format' => $format,
            'search' => $request->query('search'),
            'status' => $request->query('status'),
        ]));
    })->middleware('role:admin,produksi,gudang,owner')->name('products.export.legacy');

    // 3. Rute detail view (semua 4 role)
    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->whereNumber('product')
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('products.show');

    // 4. Edit, update, toggle-status, destroy & resep (khusus Produksi)
    Route::middleware('role:produksi')->group(function () {
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');
        Route::patch('/products/{product}/toggle-status', [ProductController::class, 'toggleStatus'])->whereNumber('product')->name('products.toggle-status');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])
            ->whereNumber('product')
            ->name('products.destroy');

        // Komposisi Resep Bahan Baku (Recipe Builder - FR-08)
        Route::get('/products/{product}/recipe', [ProductRecipeController::class, 'edit'])->whereNumber('product')->name('products.recipe.edit');
        Route::put('/products/{product}/recipe', [ProductRecipeController::class, 'update'])->whereNumber('product')->name('products.recipe.update');
    });
});

// Perencanaan Produksi & Jadwal Masak (UC-14, UC-15, FR-18)
Route::middleware(['auth'])->group(function () {
    // 1. Rute list (Admin, Produksi, & Owner untuk monitoring read-only)
    Route::get('/production-plans', [ProductionPlanController::class, 'index'])
        ->middleware('role:admin,produksi,owner')
        ->name('production-plans.index');

    // 1.1 Kalender visual jadwal masak dapur katering (semua role)
    Route::get('/production-plans/calendar', [ProductionPlanController::class, 'calendar'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('production-plans.calendar');

    // 2. Form create & store (khusus Admin & Produksi) - sebelum wildcard {productionPlan}
    Route::get('/production-plans/create', [ProductionPlanController::class, 'create'])
        ->middleware('role:admin,produksi')
        ->name('production-plans.create');
    Route::post('/production-plans', [ProductionPlanController::class, 'store'])
        ->middleware('role:admin,produksi')
        ->name('production-plans.store');

    // 2.1 Preview kalkulasi kebutuhan bahan baku (simulasi interaktif)
    Route::post('/production-plans/calculate-preview', [ProductionPlanController::class, 'calculatePreview'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('production-plans.calculate-preview');

    // 3. Rute detail view (semua 4 role)
    Route::get('/production-plans/{productionPlan}', [ProductionPlanController::class, 'show'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('production-plans.show');

    // 3.1 Rute lembar kebutuhan bahan baku & logistik dapur (semua 4 role)
    Route::get('/production-plans/{productionPlan}/ingredients', [ProductionPlanController::class, 'ingredients'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('production-plans.ingredients');

    // 4. Edit, update, destroy (khusus Admin & Produksi)
    Route::middleware('role:admin,produksi')->group(function () {
        Route::get('/production-plans/{productionPlan}/edit', [ProductionPlanController::class, 'edit'])->name('production-plans.edit');
        Route::put('/production-plans/{productionPlan}', [ProductionPlanController::class, 'update'])->name('production-plans.update');
        Route::delete('/production-plans/{productionPlan}', [ProductionPlanController::class, 'destroy'])
            ->name('production-plans.destroy');
    });
});

// Pesanan Katering (UC-07, FR-14: Input oleh Admin, Lihat oleh Admin, Produksi, Gudang, Owner)
Route::middleware(['auth'])->group(function () {
    // 1. Rute list (semua 4 role)
    Route::get('/catering-orders', [CateringOrderController::class, 'index'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('catering-orders.index');

    // 2. Form create & store (khusus Admin) - sebelum wildcard {cateringOrder}
    Route::get('/catering-orders/create', [CateringOrderController::class, 'create'])
        ->middleware('role:admin')
        ->name('catering-orders.create');
    Route::post('/catering-orders', [CateringOrderController::class, 'store'])
        ->middleware('role:admin')
        ->name('catering-orders.store');

    // 3. Rute detail view (semua 4 role)
    Route::get('/catering-orders/{cateringOrder}', [CateringOrderController::class, 'show'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('catering-orders.show');

    // 4. Edit form & update (khusus Admin)
    Route::get('/catering-orders/{cateringOrder}/edit', [CateringOrderController::class, 'edit'])
        ->middleware('role:admin')
        ->name('catering-orders.edit');
    Route::put('/catering-orders/{cateringOrder}', [CateringOrderController::class, 'update'])
        ->middleware('role:admin');
    Route::patch('/catering-orders/{cateringOrder}', [CateringOrderController::class, 'update'])
        ->middleware('role:admin')
        ->name('catering-orders.update');

    // 5. Aksi perubahan status cepat (khusus Admin: kelola penuh, Owner: read-only)
    Route::patch('/catering-orders/{cateringOrder}/status', [CateringOrderController::class, 'updateStatus'])
        ->middleware('role:admin')
        ->name('catering-orders.update-status');
    Route::put('/catering-orders/{cateringOrder}/status', [CateringOrderController::class, 'updateStatus'])
        ->middleware('role:admin');
});

// Purchase Order Pengadaan Bahan Baku (UC-27, FR-20, FR-27: Kelola oleh Admin & Gudang, Lihat oleh Owner)
Route::middleware(['auth'])->group(function () {
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])
        ->middleware('role:admin,gudang,owner')
        ->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])
        ->middleware('role:admin,gudang')
        ->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])
        ->middleware('role:admin,gudang')
        ->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])
        ->middleware('role:admin,gudang,owner')
        ->name('purchase-orders.show');
    Route::patch('/purchase-orders/{purchaseOrder}/status', [PurchaseOrderController::class, 'updateStatus'])
        ->middleware('role:admin,gudang')
        ->name('purchase-orders.update-status');
});

// Penerimaan Bahan Baku Supplier & Konfirmasi Gudang (Admin mengisi draft -> Gudang konfirmasi/tolak; Owner read-only)
Route::middleware(['auth'])->group(function () {
    Route::get('/material-receipts', [MaterialReceiptController::class, 'index'])
        ->middleware('role:admin,gudang,owner')
        ->name('material-receipts.index');
    Route::get('/material-receipts/create', [MaterialReceiptController::class, 'create'])
        ->middleware('role:admin')
        ->name('material-receipts.create');
    Route::post('/material-receipts', [MaterialReceiptController::class, 'store'])
        ->middleware('role:admin')
        ->name('material-receipts.store');
    Route::get('/material-receipts/{materialReceipt}', [MaterialReceiptController::class, 'show'])
        ->middleware('role:admin,gudang,owner')
        ->name('material-receipts.show');
    Route::get('/material-receipts/{materialReceipt}/edit', [MaterialReceiptController::class, 'edit'])
        ->middleware('role:admin')
        ->name('material-receipts.edit');
    Route::put('/material-receipts/{materialReceipt}', [MaterialReceiptController::class, 'update'])
        ->middleware('role:admin')
        ->name('material-receipts.update');
    Route::patch('/material-receipts/{materialReceipt}/cancel', [MaterialReceiptController::class, 'cancel'])
        ->middleware('role:admin')
        ->name('material-receipts.cancel');
    Route::post('/material-receipts/{materialReceipt}/confirm', [MaterialReceiptController::class, 'confirm'])
        ->middleware('role:gudang')
        ->name('material-receipts.confirm');
    Route::post('/material-receipts/{materialReceipt}/reject', [MaterialReceiptController::class, 'reject'])
        ->middleware('role:gudang')
        ->name('material-receipts.reject');
});

// Pengajuan Permintaan Bahan Dapur & Verifikasi Stok Keluar Gudang (URUTAN 13, BR-05)
Route::middleware(['auth'])->group(function () {
    // 1. Tampilan daftar seluruh permintaan bahan (semua 4 role)
    Route::get('/material-requests', [MaterialRequestController::class, 'index'])
        ->middleware('role:admin,gudang,produksi,owner')
        ->name('material-requests.index');

    // 2. Formulir & submit permintaan bahan dapur (khusus Admin & Produksi)
    Route::get('/material-requests/create', [MaterialRequestController::class, 'create'])
        ->middleware('role:admin,produksi')
        ->name('material-requests.create');
    Route::post('/material-requests', [MaterialRequestController::class, 'store'])
        ->middleware('role:admin,produksi')
        ->name('material-requests.store');
    Route::post('/production-plans/{productionPlan}/material-requests', [MaterialRequestController::class, 'storeFromPlan'])
        ->middleware('role:admin,produksi')
        ->name('production-plans.material-requests.store');

    // 3. Detail permintaan bahan (semua 4 role)
    Route::get('/material-requests/{materialRequest}', [MaterialRequestController::class, 'show'])
        ->middleware('role:admin,gudang,produksi,owner')
        ->name('material-requests.show');

    // 4. Persetujuan, Pengeluaran (Awal & Susulan), dan Penolakan Permintaan Bahan (Gudang & Admin - BR-05)
    Route::post('/material-requests/{materialRequest}/approve', [MaterialRequestController::class, 'approve'])
        ->middleware('role:admin,gudang')
        ->name('material-requests.approve');
    Route::post('/material-requests/{materialRequest}/verify', [MaterialRequestController::class, 'verify'])
        ->middleware('role:admin,gudang')
        ->name('material-requests.verify');
    Route::post('/material-requests/{materialRequest}/reject', [MaterialRequestController::class, 'reject'])
        ->middleware('role:admin,gudang')
        ->name('material-requests.reject');
});

// Pencatatan Realisasi Porsi Masak & Status Selesai Rencana Produksi (Input khusus Produksi; Admin & Owner hanya monitoring)
Route::middleware(['auth'])->group(function () {
    Route::get('/productions', [ProductionRealizationController::class, 'index'])
        ->middleware('role:admin,produksi,owner')
        ->name('productions.index');
    Route::middleware('role:produksi')->group(function () {
        Route::get('/productions/create', [ProductionRealizationController::class, 'create'])
            ->name('productions.create');
        Route::get('/production-plans/{productionPlan}/realization', [ProductionRealizationController::class, 'create'])
            ->name('production-plans.realization.create');
        Route::post('/production-plans/{productionPlan}/realization', [ProductionRealizationController::class, 'store'])
            ->name('production-plans.realization.store');
    });
});

// Pencatatan Pemakaian Riil Bahan Masak Dapur (Input khusus Produksi; Konfirmasi Pengembalian Sisa khusus Gudang)
Route::middleware(['auth'])->group(function () {
    Route::get('/production-plans/{productionPlan}/material-usages', [ProductionMaterialUsageController::class, 'show'])
        ->middleware('role:admin,produksi,gudang,owner')
        ->name('production-plans.material-usages.show');
    Route::get('/production-plans/{productionPlan}/material-usages/create', [ProductionMaterialUsageController::class, 'create'])
        ->middleware('role:produksi')
        ->name('production-plans.material-usages.create');
    Route::post('/production-plans/{productionPlan}/material-usages', [ProductionMaterialUsageController::class, 'store'])
        ->middleware('role:produksi')
        ->name('production-plans.material-usages.store');
    // Daftar pengembalian sisa bahan layak pakai dari Produksi ke Gudang (Gudang: konfirmasi/tolak; Produksi/Admin/Owner: pantau)
    Route::get('/material-returns', [ProductionMaterialUsageController::class, 'returnsIndex'])
        ->middleware('role:gudang,produksi,admin,owner')
        ->name('material-returns.index');

    Route::post('/material-usages/{materialUsage}/confirm-return', [ProductionMaterialUsageController::class, 'confirmReturn'])
        ->middleware('role:gudang')
        ->name('material-usages.confirm-return');
    Route::post('/material-usages/{materialUsage}/reject-return', [ProductionMaterialUsageController::class, 'rejectReturn'])
        ->middleware('role:gudang')
        ->name('material-usages.reject-return');
});

// Buku Kartu Mutasi Stok Bahan & Penyesuaian Fisik / Stock Adjustment (URUTAN 16, FR-24, FR-26, FR-29, UC-09: Tulis khusus Gudang; Admin & Owner hanya monitoring)
Route::middleware(['auth'])->group(function () {
    Route::get('/stock-cards', [StockCardController::class, 'index'])
        ->middleware('role:admin,gudang,owner')
        ->name('stock-cards.index');
    Route::get('/stock-adjustments/create', [StockCardController::class, 'createAdjustment'])
        ->middleware('role:gudang')
        ->name('stock-adjustments.create');
    Route::post('/stock-adjustments', [StockCardController::class, 'storeAdjustment'])
        ->middleware('role:gudang')
        ->name('stock-adjustments.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');
});

// Fasilitas Ekspor Data Excel, Cetak PDF, & Background Queue Worker Job
Route::middleware('auth')->group(function () {
    Route::get('/export/{module}/{format}', [ExportController::class, 'export'])
        ->name('export.data');
});

require __DIR__.'/auth.php';
