<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\SupplyOrderApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — PT MAS Hospital Raw-Food Supply REST API
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // 1. Endpoint Autentikasi Publik (Rate Limited 5x/menit per email+IP)
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.login');

    // 2. Endpoint Terproteksi Token Sanctum
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])
            ->name('api.v1.logout');

        // Master Katalog Bahan Baku (SKU)
        Route::get('/ingredients', [IngredientController::class, 'index'])
            ->middleware('abilities:ingredients:read')
            ->name('api.v1.ingredients.index');
        Route::get('/ingredients/{ingredient}', [IngredientController::class, 'show'])
            ->middleware('abilities:ingredients:read')
            ->name('api.v1.ingredients.show');

        // Endpoint Supply Order PT MAS (SIMRS / Portal Integrasi Rumah Sakit dengan Idempotency Key)
        Route::post('/supply-orders', [SupplyOrderApiController::class, 'store'])
            ->middleware(['abilities:supply-orders:create', 'idempotent'])
            ->name('api.v1.supply-orders.store');
    });
});

// Alias langsung (/api/login, /api/ingredients, /api/supply-orders)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/ingredients', [IngredientController::class, 'index'])->middleware('abilities:ingredients:read');
    Route::post('/supply-orders', [SupplyOrderApiController::class, 'store'])
        ->middleware(['abilities:supply-orders:create', 'idempotent']);
});
