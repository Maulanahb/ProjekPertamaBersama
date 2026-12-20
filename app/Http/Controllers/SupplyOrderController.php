<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SupplyOrderController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewFinancials = $user->isAdmin();
        $status = (string) $request->query('status', '');

        $query = SupplyOrder::query()
            ->with(['customer:id,name,city', 'monthlyInvoice:id,invoice_number'])
            ->withCount('items')
            ->latest('delivery_date')
            ->latest('id');

        if ($status !== '' && in_array($status, ['pending', 'confirmed', 'preparing', 'delivered', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        $orders = $query->limit(60)->get()->map(static function (SupplyOrder $o) use ($canViewFinancials): array {
            $row = [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'nota_number' => $o->nota_number,
                'customer_id' => $o->customer_id,
                'customer_name' => $o->customer?->name ?? '-',
                'customer_city' => $o->customer?->city,
                'external_po_number' => $o->external_po_number,
                'source_type' => $o->source_type,
                'order_date' => $o->order_date->toDateString(),
                'delivery_date' => $o->delivery_date->toDateString(),
                'status' => $o->status,
                'items_count' => (int) $o->items_count,
                'monthly_invoice_id' => $o->monthly_invoice_id,
                'invoice_number' => $o->monthlyInvoice?->invoice_number,
            ];

            if ($canViewFinancials) {
                $sell = (float) $o->total_sell_amount;
                $cost = (float) $o->total_cost_amount;
                $row['total_sell_amount'] = $sell;
                $row['total_cost_amount'] = $cost;
                $row['margin_amount'] = round($sell - $cost, 2);
            }

            return $row;
        })->values()->all();

        return Inertia::render('SupplyOrders/Index', [
            'orders' => $orders,
            'canViewFinancials' => $canViewFinancials,
            'filters' => ['status' => $status],
            'stats' => [
                'pending' => SupplyOrder::query()->where('status', 'pending')->count(),
                'confirmed' => SupplyOrder::query()->whereIn('status', ['confirmed', 'preparing'])->count(),
                'delivered' => SupplyOrder::query()->where('status', 'delivered')->count(),
                'unbilled_nota' => SupplyOrder::query()->whereNull('monthly_invoice_id')->whereIn('status', ['confirmed', 'preparing', 'delivered'])->count(),
            ],
        ]);
    }

    private function fallbackLabel(SupplyOrder $order): ?string
    {
        $periodId = $order->items->first()?->price_period_id;
        if (! $periodId) {
            return DB::table('price_periods')->whereNotNull('published_at')->exists() ? 'harga tanpa periode pada pesanan ini' : null;
        }
        $period = DB::table('price_periods')->find($periodId);

        return $period && $period->ends_on < $order->order_date->toDateString()
            ? "harga periode {$period->starts_on} sampai {$period->ends_on}" : null;
    }

    public function show(Request $request, SupplyOrder $supplyOrder): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewFinancials = $user->isAdmin();

        $supplyOrder->load(['customer:id,name,city,address,phone,payment_term_days', 'items.ingredient:id,name,unit,current_stock', 'monthlyInvoice:id,invoice_number']);

        $orderPayload = [
            'id' => $supplyOrder->id,
            'order_number' => $supplyOrder->order_number,
            'nota_number' => $supplyOrder->nota_number,
            'customer_id' => $supplyOrder->customer_id,
            'customer_name' => $supplyOrder->customer?->name ?? '-',
            'customer_city' => $supplyOrder->customer?->city,
            'customer_address' => $supplyOrder->customer?->address,
            'external_po_number' => $supplyOrder->external_po_number,
            'source_type' => $supplyOrder->source_type,
            'order_date' => $supplyOrder->order_date->toDateString(),
            'delivery_date' => $supplyOrder->delivery_date->toDateString(),
            'status' => $supplyOrder->status,
            'notes' => $supplyOrder->notes,
            'monthly_invoice_id' => $supplyOrder->monthly_invoice_id,
            'invoice_number' => $supplyOrder->monthlyInvoice?->invoice_number,
            'nota_pdf_url' => $supplyOrder->nota_number ? route('supply-orders.nota-pdf', $supplyOrder) : null,
            'items' => $supplyOrder->items->map(static function (SupplyOrderItem $it) use ($canViewFinancials): array {
                $itemRow = [
                    'id' => $it->id,
                    'ingredient_id' => $it->ingredient_id,
                    'ingredient_name' => $it->ingredient?->name,
                    'raw_item_name' => $it->raw_item_name,
                    'unit' => $it->unit,
                    'quantity' => (float) $it->quantity,
                    'delivered_quantity' => $it->delivered_quantity !== null ? (float) $it->delivered_quantity : null,
                    'effective_quantity' => $it->effectiveQuantity(),
                    'po_unit_price' => $canViewFinancials && $it->po_unit_price !== null ? (float) $it->po_unit_price : null,
                    'has_price_discrepancy' => (bool) $it->has_price_discrepancy,
                    'notes' => $it->notes,
                ];

                if ($canViewFinancials) {
                    $itemRow['unit_sell_price'] = (float) $it->unit_sell_price;
                    $itemRow['subtotal_sell'] = (float) $it->subtotal_sell;
                    $itemRow['unit_cost_price'] = (float) $it->unit_cost_price;
                    $itemRow['subtotal_cost'] = (float) $it->subtotal_cost;
                }

                return $itemRow;
            })->values()->all(),
        ];

        if ($canViewFinancials) {
            $orderPayload['total_sell_amount'] = (float) $supplyOrder->total_sell_amount;
            $orderPayload['total_cost_amount'] = (float) $supplyOrder->total_cost_amount;
            $orderPayload['margin_amount'] = round((float) $supplyOrder->total_sell_amount - (float) $supplyOrder->total_cost_amount, 2);
        }

        return Inertia::render('SupplyOrders/Show', [
            'order' => $orderPayload,
            'canViewFinancials' => $canViewFinancials,
            'fallbackLabel' => $canViewFinancials && $supplyOrder->status === 'pending' ? $this->fallbackLabel($supplyOrder) : null,
            'canConfirm' => $user->isAdmin() && $supplyOrder->status === 'pending' && $supplyOrder->monthly_invoice_id === null,
            'canFulfill' => ($user->isGudang() || $user->isAdmin())
                && $supplyOrder->monthly_invoice_id === null
                && in_array($supplyOrder->status, ['confirmed', 'preparing', 'delivered'], true),
        ]);
    }

    public function confirm(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return DB::transaction(function () use ($supplyOrder, $actor): RedirectResponse {
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);
            if ($lockedOrder->status !== 'pending' || $lockedOrder->monthly_invoice_id !== null) {
                return back()->with('warning', 'Hanya order yang menunggu konfirmasi dan belum ditagih yang dapat dikonfirmasi.');
            }

            $lockedOrder->update([
                'status' => 'confirmed',
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber(),
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            return back()->with('success', "Order {$lockedOrder->order_number} dikonfirmasi dengan nomor Nota {$lockedOrder->nota_number}.");
        });
    }

    /**
     * Gudang (atau Admin) mencatat qty timbang aktual & memproses pengiriman RS tanpa akses ubah harga.
     */
    public function fulfill(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:preparing,delivered'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.delivered_quantity' => ['required', 'numeric', 'min:0'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $errorMessage = DB::transaction(function () use ($supplyOrder, $validated, $actor): ?string {
            /** @var SupplyOrder $lockedOrder */
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);

            if ($lockedOrder->monthly_invoice_id !== null) {
                return 'Order ini sudah masuk Invoice Bulanan sehingga qty kirim tidak dapat diubah lagi.';
            }

            if (! in_array($lockedOrder->status, ['confirmed', 'preparing', 'delivered'], true)) {
                return 'Hanya order yang sudah dikonfirmasi dan tidak dibatalkan yang dapat diproses.';
            }

            if ($lockedOrder->status === 'delivered' && $validated['status'] === 'preparing') {
                return 'Order yang sudah berstatus Terkirim tidak dapat dikembalikan ke status draft timbang.';
            }

            $itemsMap = $lockedOrder->items()->lockForUpdate()->get()->keyBy('id');
            $submittedIds = array_map('intval', array_column($validated['items'], 'id'));
            if (count($submittedIds) !== $itemsMap->count() || array_diff($itemsMap->keys()->all(), $submittedIds) !== []) {
                return 'Setiap barang pada order ini wajib disertakan tepat satu kali.';
            }

            $alreadyDeducted = IngredientStockTransaction::query()
                ->where('reference_type', 'supply_order')
                ->where('reference_id', $lockedOrder->id)
                ->exists();

            foreach ($validated['items'] as $row) {
                /** @var SupplyOrderItem $item */
                $item = $itemsMap[(int) $row['id']];

                $previousDelivered = $item->delivered_quantity !== null ? (float) $item->delivered_quantity : 0.0;
                $deliveredQty = round((float) $row['delivered_quantity'], 3);
                $sellPrice = (float) $item->unit_sell_price;
                $costPrice = (float) $item->unit_cost_price;

                $item->update([
                    'delivered_quantity' => $deliveredQty,
                    'subtotal_sell' => round($deliveredQty * $sellPrice, 2),
                    'subtotal_cost' => round($deliveredQty * $costPrice, 2),
                ]);

                if ($validated['status'] === 'delivered' && $item->ingredient_id !== null) {
                    $delta = $alreadyDeducted ? round($deliveredQty - $previousDelivered, 3) : $deliveredQty;

                    if (abs($delta) > 0.0001) {
                        $ingredient = Ingredient::query()->lockForUpdate()->find($item->ingredient_id);
                        if ($ingredient instanceof Ingredient) {
                            $newStock = max(0.0, round((float) $ingredient->current_stock - $delta, 2));
                            $ingredient->update(['current_stock' => $newStock]);

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => $delta > 0 ? 'out' : 'in',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => $alreadyDeducted
                                    ? "Koreksi timbang aktual {$lockedOrder->order_number}"
                                    : "Pengiriman RS {$lockedOrder->order_number} ({$lockedOrder->nota_number})",
                                'created_by' => $actor->id,
                            ]);
                        }
                    }
                }
            }

            $lockedOrder->update([
                'status' => $validated['status'],
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber(),
                'delivered_at' => $validated['status'] === 'delivered' ? ($lockedOrder->delivered_at ?? now()) : $lockedOrder->delivered_at,
            ]);

            $lockedOrder->recalculateTotals();

            return null;
        });

        if ($errorMessage !== null) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', 'Qty timbang aktual dan status pengiriman berhasil disimpan.');
    }

    public function notaPdf(Request $request, SupplyOrder $supplyOrder): Response
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->isCustomer() && (int) $user->customer_id !== (int) $supplyOrder->customer_id) {
            abort(403, 'Akses Ditolak: Nota ini milik rumah sakit lain.');
        }

        if (empty($supplyOrder->nota_number)) {
            abort(404, 'Nota belum diterbitkan. Konfirmasi order terlebih dahulu.');
        }

        $supplyOrder->load(['customer', 'items.ingredient']);

        $pdf = Pdf::loadView('pdf.ptmas-nota', [
            'order' => $supplyOrder,
            'showPrices' => ! $user->isGudang(),
            'printedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream($supplyOrder->nota_number.'.pdf');
    }

    public function updateBillingDispute(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $validated = $request->validate([
            'billing_dispute_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = isset($validated['billing_dispute_reason']) && trim((string) $validated['billing_dispute_reason']) !== ''
            ? trim((string) $validated['billing_dispute_reason'])
            : null;

        $errorMessage = DB::transaction(function () use ($supplyOrder, $reason): ?string {
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);

            if ($lockedOrder->status !== 'delivered') {
                return 'Penanda selisih tagihan hanya dapat diatur pada pesanan berstatus delivered.';
            }

            if ($lockedOrder->monthly_invoice_id !== null) {
                $invoice = MonthlyInvoice::query()->find($lockedOrder->monthly_invoice_id);
                if ($invoice?->isFinal()) {
                    return 'Pesanan sudah masuk invoice final sehingga penanda selisih tidak dapat diubah.';
                }
            }

            $lockedOrder->update(['billing_dispute_reason' => $reason]);

            return null;
        });

        if ($errorMessage !== null) {
            return back()->with('error', $errorMessage);
        }

        $label = $supplyOrder->nota_number ?: $supplyOrder->order_number;

        return back()->with(
            'success',
            $reason !== null
                ? "Nota {$label} ditandai masih berselisih dan ditahan dari penagihan."
                : "Penanda selisih pada Nota {$label} dihapus.",
        );
    }
}
