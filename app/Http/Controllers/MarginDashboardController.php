<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MarketPriceNote;
use App\Models\OperationalExpense;
use App\Models\User;
use App\Services\PtMas\ActionQueueService;
use App\Services\PtMas\BiFinanceService;
use App\Services\PtMas\DailySnapshotService;
use App\Services\PtMas\MarginAnalyticsService;
use App\Services\PtMas\OrderFunnelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response as InertiaResponse;

class MarginDashboardController extends Controller
{
    public function __construct(
        private readonly MarginAnalyticsService $analytics,
    ) {}

    public function index(
        Request $request,
        DashboardController $dashboard,
        DailySnapshotService $snapshots,
        OrderFunnelService $funnel,
        BiFinanceService $biFinance,
        ActionQueueService $actionQueue,
    ): InertiaResponse {
        return $dashboard->admin($request, $this->analytics, $snapshots, $funnel, $biFinance, $actionQueue);
    }

    public function updateTargets(Request $request): RedirectResponse
    {
        $amount = ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'];
        $targets = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'revenue' => $amount,
            'cash_in' => $amount,
            'margin_percent' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'],
        ]);

        DB::table('monthly_targets')->upsert([
            ...$targets,
            'updated_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], ['period'], ['revenue', 'cash_in', 'margin_percent', 'updated_by', 'updated_at']);

        return to_route('admin.analytics', ['period' => $targets['period']])
            ->with('success', 'Target bulanan berhasil disimpan.');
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

            if ($newPrice > 0) {
                $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
                $activeNote = MarketPriceNote::query()
                    ->where('ingredient_id', $ingredient->id)
                    ->where('unit', (string) $ingredient->unit)
                    ->whereDate('date', $today)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first(['id']);

                MarketPriceNote::create([
                    'ingredient_id' => $ingredient->id,
                    'unit' => (string) $ingredient->unit,
                    'date' => $today,
                    'price' => $newPrice,
                    'reason' => $reason !== '' ? $reason : 'Update harga beli pasar harian',
                    'previous_id' => $activeNote?->id,
                    'initial_slot' => $activeNote === null ? 1 : null,
                    'changed_by' => $actor->id,
                    'recorded_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Harga beli pasar harian berhasil diperbarui dan dicatat di audit log (harga kontrak RS tetap terkunci).');
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['nullable', 'in:salary,tax,shipping,manpower,waste,transport,other'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        OperationalExpense::create([
            'expense_date' => $validated['expense_date'],
            'category' => $validated['category'] ?? 'other',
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
