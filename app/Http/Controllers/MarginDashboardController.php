<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\OperationalExpense;
use App\Models\User;
use App\Services\PtMas\MarginAnalyticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MarginDashboardController extends Controller
{
    public function __construct(
        private readonly MarginAnalyticsService $analytics,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $period = is_string($request->query('period')) ? $request->query('period') : null;
        $rawCustomerId = $request->query('customer_id');
        $customerId = (is_string($rawCustomerId) || is_int($rawCustomerId)) && ctype_digit((string) $rawCustomerId)
            ? (int) $rawCustomerId
            : null;
        $canViewProfit = $request->user()?->canViewProfitAndMargin() ?? false;

        return Inertia::render('Dashboards/PtMasAdmin', [
            ...$this->analytics->summary($period, $canViewProfit, $customerId),
            'canViewProfit' => $canViewProfit,
        ]);
    }

    public function updateMarketPrice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'new_buy_price' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $reason = trim((string) ($validated['reason'] ?? ''));

        DB::transaction(function () use ($validated, $actor, $reason): void {
            /** @var Ingredient $ingredient */
            $ingredient = Ingredient::query()->lockForUpdate()->findOrFail((int) $validated['ingredient_id']);
            $oldPrice = (float) ($ingredient->standard_price ?? 0);
            $newPrice = round((float) $validated['new_buy_price'], 2);

            $ingredient->update(['standard_price' => $newPrice]);

            IngredientPriceLog::create([
                'ingredient_id' => $ingredient->id,
                'price_type' => 'buy_market',
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'changed_by' => $actor->id,
                'reason' => $reason !== '' ? $reason : 'Update harga beli pasar harian oleh Owner/Admin',
                'recorded_at' => now(),
            ]);
        });

        return back()->with('success', 'Harga beli pasar harian berhasil diperbarui dan dicatat di audit log (harga kontrak RS tetap terkunci).');
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', 'in:salary,tax,shipping,manpower,waste,transport,other'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        OperationalExpense::create([
            'expense_date' => $validated['expense_date'],
            'category' => $validated['category'],
            'description' => $validated['description'],
            'amount' => round((float) $validated['amount'], 2),
            'created_by' => $actor->id,
        ]);

        return back()->with('success', 'Biaya operasional berhasil dicatat dan langsung mengurangi laba bersih.');
    }

    public function destroyExpense(OperationalExpense $operationalExpense): RedirectResponse
    {
        $operationalExpense->delete();

        return back()->with('success', 'Biaya operasional berhasil dihapus.');
    }
}
