<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Redirect generic dashboard ke dashboard sesuai role pengguna.
     */
    public function index(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return redirect()->route($user->getDashboardRoute());
    }

    /**
     * Menampilkan dashboard staf gudang dengan daftar bahan baku berstok kritis.
     */
    public function gudang(): View
    {
        $criticalIngredients = Ingredient::active()
            ->lowStock()
            ->orderBy('current_stock')
            ->get(['id', 'name', 'category', 'unit', 'current_stock', 'minimum_stock']);

        return view('dashboard.gudang', [
            'criticalIngredients' => $criticalIngredients,
            'criticalCount' => $criticalIngredients->count(),
        ]);
    }
}
