<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\UnitNormalizer;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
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
        $rawTab = (string) $request->query('tab', '');
        $tab = in_array($rawTab, ['timbang', 'nota'], true) ? $rawTab : '';
        $search = trim((string) $request->query('search', ''));
        $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();

        $query = SupplyOrder::query()
            ->with($canViewFinancials
                ? ['customer:id,name,city', 'monthlyInvoice:id,invoice_number']
                : ['customer:id,name,city'])
            ->withCount([
                'items',
                'items as weighed_items_count' => static fn ($q) => $q->whereNotNull('delivered_quantity'),
            ])
            ->addSelect(['pending_revision_id' => DB::table('order_revisions')->select('id')->whereColumn('supply_order_id', 'supply_orders.id')->where('status', 'pending')->limit(1)])
            ->when($canViewFinancials, fn ($query) => $query->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM order_revisions WHERE supply_order_id = supply_orders.id AND status = ?) THEN 0 ELSE 1 END', ['pending']))
            ->latest('delivery_date')
            ->latest('id');

        if ($canViewFinancials) {
            $query->with('items:id,supply_order_id,quantity,delivered_quantity,unit_cost_price,unit_cost_snapshot,subtotal_cost,is_cost_complete');
        }

        if ($status !== '' && in_array($status, ['pending', 'confirmed', 'preparing', 'delivered', 'cancelled'], true)) {
            $query->where('status', $status);
            $tab = '';
        } elseif ($tab === 'timbang') {
            $query->whereIn('status', ['confirmed', 'preparing']);
        } elseif ($tab === 'nota') {
            $query->where('status', 'delivered')->realizedInPeriod($today, $today);
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(static function ($sub) use ($search, $like): void {
                $sub->where('order_number', $like, "%{$search}%")
                    ->orWhere('nota_number', $like, "%{$search}%")
                    ->orWhere('external_po_number', $like, "%{$search}%")
                    ->orWhere('nota_category', $like, "%{$search}%")
                    ->orWhereHas('customer', static function ($cq) use ($search, $like): void {
                        $cq->where('name', $like, "%{$search}%")
                            ->orWhere('city', $like, "%{$search}%");
                    });
            });
        }

        $paginated = $query->paginate(20)->withQueryString()->through(static function (SupplyOrder $o) use ($canViewFinancials): array {
            $row = [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'has_pending_revision' => $canViewFinancials && $o->pending_revision_id !== null,
                'nota_number' => $o->nota_number,
                'nota_category' => $o->nota_category,
                'has_draft_nota' => $o->hasDraftNota(),
                'customer_id' => $o->customer_id,
                'customer_name' => $o->customer?->name ?? '-',
                'customer_city' => $o->customer?->city,
                'external_po_number' => $o->external_po_number,
                'source_type' => $o->source_type,
                'order_date' => $o->order_date->toDateString(),
                'delivery_date' => $o->delivery_date->toDateString(),
                'realization_date' => $o->delivered_at?->toDateString(),
                'status' => $o->status,
                'items_count' => (int) $o->items_count,
                'weighed_items_count' => (int) ($o->weighed_items_count ?? 0),
            ];

            if ($canViewFinancials) {
                $row['monthly_invoice_id'] = $o->monthly_invoice_id;
                $row['invoice_number'] = $o->monthlyInvoice?->invoice_number;
                $sell = (float) $o->total_sell_amount;
                $cost = (float) $o->total_cost_amount;
                $orderComplete = $o->items->isEmpty()
                    ? ($sell <= 0.001 || $cost > 0.001)
                    : $o->items->every(static fn (SupplyOrderItem $item): bool => $item->hasCompleteCost(useOrderedQuantity: $o->status === 'preparing'));

                $row['is_cost_complete'] = $orderComplete;
                $row['total_sell_amount'] = $sell;
                $row['total_cost_amount'] = $orderComplete ? $cost : null;
                $row['margin_amount'] = $orderComplete ? round($sell - $cost, 2) : null;
            }

            return $row;
        });

        $orders = array_values($paginated->items());
        $pagination = [
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
            'from' => $paginated->firstItem(),
            'to' => $paginated->lastItem(),
            'first_page_url' => $paginated->url(1),
            'last_page_url' => $paginated->url($paginated->lastPage()),
            'next_page_url' => $paginated->nextPageUrl(),
            'prev_page_url' => $paginated->previousPageUrl(),
            'path' => $paginated->path(),
            'links' => $paginated->linkCollection()->toArray(),
        ];

        $stats = [
            'pending' => SupplyOrder::query()->where('status', 'pending')->count(),
            'confirmed' => SupplyOrder::query()->whereIn('status', ['confirmed', 'preparing'])->count(),
            'delivered' => SupplyOrder::query()->where('status', 'delivered')->count(),
            'delivered_today' => SupplyOrder::query()->where('status', 'delivered')->realizedInPeriod($today, $today)->count(),
        ];

        if ($canViewFinancials) {
            $month = today();
            $stats['unbilled_nota'] = SupplyOrder::query()
                ->readyForBilling($month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString())
                ->count();
        }

        return Inertia::render('SupplyOrders/Index', [
            'orders' => $orders,
            'pagination' => $pagination,
            'canViewFinancials' => $canViewFinancials,
            'today' => $today,
            'filters' => ['status' => $status, 'search' => $search, 'tab' => $tab],
            'stats' => $stats,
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

        $revisions = app(OrderRevisionService::class);
        // Read the version before the lines so a concurrent approval cannot label stale quantities as current.
        $version = $revisions->version($supplyOrder);
        $supplyOrder->load($canViewFinancials
            ? ['customer:id,name,city,address,phone,payment_term_days', 'items.ingredient:id,name,unit,current_stock,is_active', 'monthlyInvoice:id,invoice_number', 'intake:id,parsed_payload,created_at']
            : ['customer:id,name,city,address,phone', 'items.ingredient:id,name,unit,current_stock,is_active', 'intake:id,parsed_payload,created_at']);

        $reservedElsewhere = SupplyOrderItem::reservations($supplyOrder->items->pluck('ingredient_id')->filter()->all(), $supplyOrder->id);
        $sources = DB::table('receipt_allocations as a')
            ->join('material_receipt_details as d', 'd.id', '=', 'a.material_receipt_detail_id')
            ->join('material_receipts as r', 'r.id', '=', 'd.material_receipt_id')
            ->whereIn('a.supply_order_item_id', $supplyOrder->items->modelKeys())
            ->get(['a.supply_order_item_id', 'a.quantity', 'r.receipt_number'])->groupBy('supply_order_item_id');
        $isPreparing = $supplyOrder->status === 'preparing';
        $revisionView = $canViewFinancials ? $revisions->view($supplyOrder, true) : null;
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $orderPayload = [
            'today' => today()->toDateString(),
            'realization_date' => $supplyOrder->delivered_at?->toDateString(),
            'cancellation_reason' => $canViewFinancials ? $supplyOrder->cancellation_reason : null,
            'id' => $supplyOrder->id,
            'version' => $version,
            'order_number' => $supplyOrder->order_number,
            'nota_category' => $supplyOrder->nota_category,
            'nota_number' => $supplyOrder->nota_number,
            'sibling_orders' => $supplyOrder->intake_id !== null
                ? SupplyOrder::query()
                    ->where('intake_id', $supplyOrder->intake_id)
                    ->where('customer_id', $supplyOrder->customer_id)
                    ->where('id', '!=', $supplyOrder->id)
                    ->orderBy('id')
                    ->get(['id', 'order_number', 'nota_number', 'nota_category', 'status'])
                    ->map(static fn (SupplyOrder $sibling): array => [
                        'id' => $sibling->id,
                        'order_number' => $sibling->order_number,
                        'nota_number' => $sibling->nota_number,
                        'nota_category' => $sibling->nota_category,
                        'status' => $sibling->status,
                    ])
                    ->values()
                    ->all()
                : [],
            'customer_id' => $supplyOrder->customer_id,
            'customer_name' => $supplyOrder->customer?->name ?? '-',
            'customer_phone' => $supplyOrder->customer?->phone,
            'customer_city' => $supplyOrder->customer?->city,
            'customer_address' => $supplyOrder->customer?->address,
            'external_po_number' => $supplyOrder->external_po_number,
            'source_type' => $supplyOrder->source_type,
            'document_order_date' => $supplyOrder->intake?->documentOrderDate(),
            'input_date' => $supplyOrder->intake?->inputDate() ?? $supplyOrder->created_at?->copy()->timezone($tz)->toDateString(),
            'order_date' => $supplyOrder->order_date->toDateString(),
            'delivery_date' => $supplyOrder->delivery_date->toDateString(),
            'status' => $supplyOrder->status,
            'notes' => $supplyOrder->notes,
            ...($canViewFinancials ? [
                'monthly_invoice_id' => $supplyOrder->monthly_invoice_id,
                'invoice_number' => $supplyOrder->monthlyInvoice?->invoice_number,
            ] : []),
            'has_draft_nota' => $supplyOrder->hasDraftNota(),
            'nota_pdf_url' => ($supplyOrder->hasDraftNota() || ($supplyOrder->status === 'delivered' && ! empty($supplyOrder->nota_number)))
                ? route('supply-orders.nota-pdf', $supplyOrder)
                : null,
            'items' => $supplyOrder->items->map(static function (SupplyOrderItem $it) use ($canViewFinancials, $reservedElsewhere, $sources, $isPreparing): array {
                $itemRow = [
                    'sources' => $sources->get($it->id, collect())->values(),
                    'reserved_quantity' => (float) $it->reserved_quantity,
                    'available_quantity' => max(0, round((float) $it->ingredient?->current_stock - ($reservedElsewhere[$it->ingredient_id] ?? 0), 3)),
                    'id' => $it->id,
                    'ingredient_id' => $it->ingredient_id,
                    'ingredient_name' => $it->ingredient?->name,
                    'raw_item_name' => $it->raw_item_name,
                    'unit' => $it->unit,
                    'quantity' => (float) $it->quantity,
                    'delivered_quantity' => $it->delivered_quantity !== null ? (float) $it->delivered_quantity : null,
                    'unit_sell_price' => (float) $it->unit_sell_price,
                    'effective_quantity' => $it->effectiveQuantity(),
                    'notes' => $it->notes,
                ];

                if ($canViewFinancials) {
                    $itemRow['po_unit_price'] = $it->po_unit_price !== null ? (float) $it->po_unit_price : null;
                    $itemRow['has_price_discrepancy'] = (bool) $it->has_price_discrepancy;
                }

                if ($canViewFinancials) {
                    $itemComplete = $it->hasCompleteCost(useOrderedQuantity: $isPreparing);
                    $itemRow['is_cost_complete'] = $itemComplete;
                    $itemRow['subtotal_sell'] = (float) $it->subtotal_sell;
                    $itemRow['unit_cost_price'] = $itemComplete ? $it->resolvedUnitCost() : null;
                    $itemRow['subtotal_cost'] = $itemComplete ? (float) $it->subtotal_cost : null;
                }

                return $itemRow;
            })->values()->all(),
        ];

        if ($canViewFinancials) {
            $sell = (float) $supplyOrder->total_sell_amount;
            $cost = (float) $supplyOrder->total_cost_amount;
            $orderComplete = $supplyOrder->items->isEmpty()
                ? ($sell <= 0.001 || $cost > 0.001)
                : collect($orderPayload['items'])->every('is_cost_complete');

            $orderPayload['is_cost_complete'] = $orderComplete;
            $orderPayload['total_sell_amount'] = $sell;
            $orderPayload['total_cost_amount'] = $orderComplete ? $cost : null;
            $orderPayload['margin_amount'] = $orderComplete ? round($sell - $cost, 2) : null;
        }

        $stockSufficiency = $this->evaluateOrderStockSufficiency($supplyOrder, $reservedElsewhere);
        $shoppingListParams = [
            'from' => $supplyOrder->delivery_date->toDateString(),
            'to' => $supplyOrder->delivery_date->toDateString(),
        ];
        if ($supplyOrder->intake_id !== null && count($orderPayload['sibling_orders']) > 0) {
            $shoppingListParams['focus_intake'] = $supplyOrder->intake_id;
            $poSearch = trim((string) ($supplyOrder->external_po_number ?? ''));
            if ($poSearch !== '') {
                $shoppingListParams['search'] = mb_substr($poSearch, 0, 120);
            }
        } else {
            $shoppingListParams['focus_order'] = $supplyOrder->id;
            $poSearch = trim((string) ($supplyOrder->external_po_number ?: $supplyOrder->order_number));
            if ($poSearch !== '') {
                $shoppingListParams['search'] = mb_substr($poSearch, 0, 120);
            }
        }
        $shoppingListUrl = route('shopping-list.index', $shoppingListParams);

        [$backUrl, $backLabel, $originQuery] = $this->resolveBackContext($request, $user);

        return Inertia::render('SupplyOrders/Show', [
            'revision' => $revisionView,
            'order' => $orderPayload,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
            'originQuery' => $originQuery,
            'stockSufficiency' => $stockSufficiency,
            'shoppingListUrl' => $shoppingListUrl,
            'canViewFinancials' => $canViewFinancials,
            'fallbackLabel' => $canViewFinancials && $supplyOrder->status === 'pending' ? $this->fallbackLabel($supplyOrder) : null,
            'canConfirm' => $user->isAdmin() && $supplyOrder->status === 'pending' && $supplyOrder->monthly_invoice_id === null,
            'canFulfill' => ($user->isGudang() || $user->isAdmin())
                && $supplyOrder->monthly_invoice_id === null
                && (in_array($supplyOrder->status, ['confirmed', 'preparing'], true) || ($user->isAdmin() && $supplyOrder->status === 'delivered')),
            'corrections' => $user->isAdmin()
                ? DB::table('delivery_corrections as dc')
                    ->leftJoin('users as u', 'u.id', '=', 'dc.actor_id')
                    ->where('dc.supply_order_id', $supplyOrder->id)
                    ->latest('dc.id')
                    ->get(['dc.id', 'dc.reason', 'dc.actor_id', 'u.name as actor_name', 'dc.created_at', 'dc.changes'])
                : [],
        ]);
    }

    /**
     * Evaluasi kecukupan stok fisik bebas (termasuk cadangan pesanan ini) terhadap total kebutuhan tiap SKU pada pesanan.
     *
     * @param  array<int, float>  $reservedElsewhere
     * @return array{is_sufficient: bool, shortfall_items_count: int}
     */
    private function evaluateOrderStockSufficiency(SupplyOrder $supplyOrder, array $reservedElsewhere): array
    {
        if ($supplyOrder->items->isEmpty()) {
            return ['is_sufficient' => false, 'shortfall_items_count' => 0];
        }

        $skuNeedMilli = [];
        $skuAvailableMilli = [];
        $incompatibleCount = 0;

        foreach ($supplyOrder->items as $item) {
            $ingredient = $item->ingredient;
            $itemUnit = UnitNormalizer::normalize((string) $item->unit);
            $ingUnit = $ingredient ? UnitNormalizer::normalize((string) $ingredient->unit) : '';
            $compatible = $item->ingredient_id !== null
                && $ingredient instanceof Ingredient
                && (bool) $ingredient->is_active
                && $itemUnit !== ''
                && $itemUnit === $ingUnit;

            if (! $compatible) {
                $incompatibleCount++;

                continue;
            }

            $ingId = (int) $item->ingredient_id;
            $skuNeedMilli[$ingId] = ($skuNeedMilli[$ingId] ?? 0) + (int) round(((float) $item->quantity) * 1000);
            if (! array_key_exists($ingId, $skuAvailableMilli)) {
                $available = max(0.0, round((float) ($ingredient->current_stock ?? 0) - ($reservedElsewhere[$ingId] ?? 0.0), 3));
                $skuAvailableMilli[$ingId] = (int) round($available * 1000);
            }
        }

        $shortfallSkus = 0;
        foreach ($skuNeedMilli as $ingId => $needMilli) {
            if ($needMilli > ($skuAvailableMilli[$ingId] ?? 0)) {
                $shortfallSkus++;
            }
        }

        $totalShortfall = $incompatibleCount + $shortfallSkus;

        return [
            'is_sufficient' => $totalShortfall === 0,
            'shortfall_items_count' => $totalShortfall,
        ];
    }

    /**
     * Validasi konteks asal navigasi secara ketat (whitelist enum + parameter terbatas, tanpa open redirect atau lintas peran).
     *
     * @return array{0: string, 1: string, 2: array<string, int|string>}
     */
    private function resolveBackContext(Request $request, User $user): array
    {
        $from = trim((string) $request->query('from', ''));

        if ($from === 'gudang-dashboard') {
            return [route('gudang.dashboard'), 'Kembali ke Beranda Gudang', ['from' => 'gudang-dashboard']];
        }

        if ($from === 'shopping-list') {
            $slParams = [];
            $origin = ['from' => 'shopping-list'];

            if ($request->boolean('sl_overdue')) {
                $slParams['overdue'] = 1;
                $origin['sl_overdue'] = 1;
            } elseif ($request->boolean('sl_all')) {
                $slParams['all'] = 1;
                $origin['sl_all'] = 1;
            } else {
                $slFrom = trim((string) $request->query('sl_from', ''));
                $slTo = trim((string) $request->query('sl_to', ''));
                if ($this->isIsoDate($slFrom) && $this->isIsoDate($slTo) && $slFrom <= $slTo) {
                    $slParams['from'] = $slFrom;
                    $slParams['to'] = $slTo;
                    $origin['sl_from'] = $slFrom;
                    $origin['sl_to'] = $slTo;
                }
            }

            $slSearch = trim((string) $request->query('sl_search', ''));
            if ($slSearch !== '') {
                $slSearch = mb_substr($slSearch, 0, 120);
                $slParams['search'] = $slSearch;
                $origin['sl_search'] = $slSearch;
            }

            $slFocusOrder = $request->integer('sl_focus_order');
            if ($slFocusOrder > 0) {
                $slParams['focus_order'] = $slFocusOrder;
                $origin['sl_focus_order'] = $slFocusOrder;
            }

            $slFocusIntake = $request->integer('sl_focus_intake');
            if ($slFocusIntake > 0) {
                $slParams['focus_intake'] = $slFocusIntake;
                $origin['sl_focus_intake'] = $slFocusIntake;
            }

            return [route('shopping-list.index', $slParams), 'Kembali ke Belanja', $origin];
        }

        if ($from === 'material-receipt') {
            $receiptId = $request->integer('receipt_id');
            if ($receiptId > 0 && MaterialReceipt::query()->whereKey($receiptId)->exists()) {
                return [
                    route('material-receipts.show', $receiptId),
                    'Kembali ke Penerimaan',
                    ['from' => 'material-receipt', 'receipt_id' => $receiptId],
                ];
            }
        }

        if ($user->isAdmin() && $from === 'order-intakes') {
            $oiParams = [];
            $origin = ['from' => 'order-intakes'];
            $oiStatus = trim((string) $request->query('oi_status', ''));
            if (in_array($oiStatus, ['all', 'needs_review', 'approved', 'rejected'], true)) {
                $oiParams['status'] = $oiStatus;
                $origin['oi_status'] = $oiStatus;
            }
            if ($request->boolean('oi_overdue')) {
                $oiParams['overdue'] = 1;
                $origin['oi_overdue'] = 1;
            }
            $oiSearch = trim((string) $request->query('oi_search', ''));
            if ($oiSearch !== '') {
                $oiSearch = mb_substr($oiSearch, 0, 120);
                $oiParams['search'] = $oiSearch;
                $origin['oi_search'] = $oiSearch;
            }
            $oiCustomer = $request->integer('oi_customer_id');
            if ($oiCustomer > 0) {
                $oiParams['customer_id'] = $oiCustomer;
                $origin['oi_customer_id'] = $oiCustomer;
            }
            $oiSort = trim((string) $request->query('oi_sort', ''));
            if (in_array($oiSort, ['latest', 'delivery_date', 'customer', 'status'], true)) {
                $oiParams['sort'] = $oiSort;
                $origin['oi_sort'] = $oiSort;
            }
            $oiDir = strtolower(trim((string) $request->query('oi_dir', '')));
            if (in_array($oiDir, ['asc', 'desc'], true)) {
                $oiParams['dir'] = $oiDir;
                $origin['oi_dir'] = $oiDir;
            }
            $oiPage = $request->integer('oi_page');
            if ($oiPage > 1) {
                $oiParams['page'] = $oiPage;
                $origin['oi_page'] = $oiPage;
            }

            return [route('order-intakes.index', $oiParams), 'Kembali ke Antrean PO', $origin];
        }

        if ($user->isAdmin() && $from === 'order-intake-review') {
            $intakeId = $request->integer('intake_id');
            if ($intakeId > 0 && OrderIntake::query()->whereKey($intakeId)->where('status', '!=', 'customer_draft')->exists()) {
                return [
                    route('order-intakes.review', $intakeId),
                    'Kembali ke Tinjauan PO',
                    ['from' => 'order-intake-review', 'intake_id' => $intakeId],
                ];
            }
        }

        if ($user->isAdmin() && ($from === 'monthly-invoices' || $from === 'monthly-invoice')) {
            $miParams = [];
            $origin = ['from' => $from];
            $miCustomer = $request->integer('mi_customer_id');
            if ($miCustomer > 0) {
                $miParams['customer_id'] = $miCustomer;
                $origin['mi_customer_id'] = $miCustomer;
            }
            $miPeriod = trim((string) $request->query('mi_period', ''));
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $miPeriod) === 1) {
                $miParams['billing_period'] = $miPeriod;
                $origin['mi_period'] = $miPeriod;
            }
            $miStatus = trim((string) $request->query('mi_status', ''));
            if (in_array($miStatus, ['draft', 'issued', 'sent', 'paid', 'overdue', 'awaiting_verification'], true)) {
                $miParams['status'] = $miStatus;
                $origin['mi_status'] = $miStatus;
            }

            if ($from === 'monthly-invoice') {
                $invoiceId = $request->integer('invoice_id');
                if ($invoiceId > 0 && MonthlyInvoice::query()->whereKey($invoiceId)->exists()) {
                    $origin['invoice_id'] = $invoiceId;

                    return [
                        route('monthly-invoices.show', ['monthlyInvoice' => $invoiceId, ...$miParams]),
                        'Kembali ke Invoice',
                        $origin,
                    ];
                }
            } else {
                return [route('monthly-invoices.index', $miParams), 'Kembali ke Daftar Invoice', $origin];
            }
        }

        $backParams = [];
        $returnStatus = (string) $request->query('status', '');
        $returnTab = (string) $request->query('tab', '');
        $returnSearch = trim((string) $request->query('search', ''));
        $returnPage = $request->integer('page');

        if ($returnStatus !== '' && in_array($returnStatus, ['pending', 'confirmed', 'preparing', 'delivered', 'cancelled'], true)) {
            $backParams['status'] = $returnStatus;
        } elseif (in_array($returnTab, ['timbang', 'nota'], true)) {
            $backParams['tab'] = $returnTab;
        }
        if ($returnSearch !== '') {
            $backParams['search'] = mb_substr($returnSearch, 0, 120);
        }
        if ($returnPage > 1) {
            $backParams['page'] = $returnPage;
        }

        return [route('supply-orders.index', $backParams), 'Kembali', $backParams];
    }

    private function isIsoDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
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

            $lockedOrder->loadMissing('customer');
            $lockedOrder->update([
                'status' => 'confirmed',
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber($lockedOrder->customer, $lockedOrder->nota_category, $lockedOrder->order_date),
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            return back()->with('success', "Pesanan {$lockedOrder->order_number} dikonfirmasi. Draf nota {$lockedOrder->nota_number} tersedia. Periksa hasil timbang sebelum finalisasi.");
        });
    }

    /**
     * Gudang (atau Admin) mencatat qty timbang aktual & memproses pengiriman RS tanpa akses ubah harga.
     */
    public function cancel(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];

        return DB::transaction(function () use ($supplyOrder, $request, $reason): RedirectResponse {
            $order = SupplyOrder::lockForUpdate()->findOrFail($supplyOrder->id);
            $revisions = app(OrderRevisionService::class);
            if (! $revisions->editable($order) || $revisions->history($order)->where('status', 'pending')->exists()) {
                return back()->with('error', 'Pesanan sudah terkunci atau masih memiliki pengajuan revisi.');
            }
            DB::table('receipt_allocations')->whereIn('supply_order_item_id', $order->items()->select('id'))->delete();
            $order->items()->update(['reserved_quantity' => 0]);
            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancelled_by = $request->user()->id;
            $order->cancellation_reason = $reason;
            $order->save();

            return back()->with('success', 'Pesanan dibatalkan. Cadangan dilepas dan transaksi pembelian tetap tersimpan.');
        });
    }

    public function fulfill(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:preparing,delivered'],
            'weight_confirmed' => ['required_if:status,delivered', 'accepted_if:status,delivered'],
            'reason' => ['nullable', 'string', 'max:500'],
            'realization_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.delivered_quantity' => [
                'bail',
                'required_if:status,delivered',
                'present',
                'nullable',
                'numeric',
                'min:0',
                static function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                    if ($value === null && $request->input('status') === 'preparing') {
                        return;
                    }
                    $maxDecimals = $request->input('status') === 'delivered' ? 2 : 3;
                    if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
                        $fail('Jumlah kirim harus berupa angka desimal tidak negatif tanpa notasi ilmiah.');

                        return;
                    }
                    $raw = trim((string) $value);
                    if (! preg_match('/^\d+(?:\.(\d+))?$/', $raw, $matches)) {
                        $fail('Jumlah kirim harus berupa angka desimal tidak negatif tanpa notasi ilmiah.');

                        return;
                    }
                    $fraction = rtrim($matches[1] ?? '', '0');
                    if (strlen($fraction) > $maxDecimals) {
                        $fail($maxDecimals === 2
                            ? 'Jumlah kirim final maksimal 2 angka desimal (contoh: 1,25).'
                            : 'Draft timbang maksimal 3 angka desimal (contoh: 1,255).');
                    }
                },
            ],
        ], [
            'weight_confirmed.required_if' => 'Periksa dan konfirmasi hasil timbang seluruh barang.',
            'weight_confirmed.accepted_if' => 'Periksa dan konfirmasi hasil timbang seluruh barang.',
            'items.*.delivered_quantity.required_if' => 'Jumlah timbang aktual wajib diisi untuk setiap barang sebelum finalisasi.',
            'items.*.delivered_quantity.present' => 'Kolom timbang tidak terkirim. Periksa kembali draf sebelum menyimpan.',
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $errorMessage = DB::transaction(function () use ($supplyOrder, $validated, $actor): ?string {
            /** @var SupplyOrder $lockedOrder */
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);
            $revisions = app(OrderRevisionService::class);

            if ($lockedOrder->monthly_invoice_id !== null) {
                return 'Order ini sudah masuk Invoice Bulanan sehingga qty kirim tidak dapat diubah lagi.';
            }

            if (! in_array($lockedOrder->status, ['confirmed', 'preparing', 'delivered'], true)) {
                return 'Hanya order yang sudah dikonfirmasi dan tidak dibatalkan yang dapat diproses.';
            }

            if ($lockedOrder->status === 'delivered') {
                abort_unless($actor->isAdmin(), 403);
            }
            if ($lockedOrder->status === 'delivered' && $validated['status'] === 'preparing') {
                return 'Order yang sudah berstatus Terkirim tidak dapat dikembalikan ke status draft timbang.';
            }
            if ($revisions->version($lockedOrder) !== (int) $validated['version']) {
                return 'Versi pesanan berubah. Muat ulang halaman untuk memeriksa pesanan terbaru.';
            }
            if ($validated['status'] === 'delivered' && $revisions->history($lockedOrder)->where('status', 'pending')->exists()) {
                return 'Admin perlu memutuskan revisi terlebih dahulu.';
            }
            if ($lockedOrder->status === 'delivered' && trim($validated['reason'] ?? '') === '') {
                return 'Koreksi nota final memerlukan alasan Admin.';
            }

            $itemsMap = $lockedOrder->items()->lockForUpdate()->get()->keyBy('id');
            $submittedIds = array_map('intval', array_column($validated['items'], 'id'));
            if (count($submittedIds) !== $itemsMap->count() || array_diff($itemsMap->keys()->all(), $submittedIds) !== []) {
                return 'Setiap barang pada order ini wajib disertakan tepat satu kali.';
            }

            $outIngredientIds = IngredientStockTransaction::query()
                ->where('reference_type', 'supply_order')
                ->where('reference_id', $lockedOrder->id)
                ->where('transaction_type', 'out')
                ->distinct()
                ->pluck('ingredient_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $alreadyDeducted = $outIngredientIds !== [];

            if ($lockedOrder->status === 'delivered' && $itemsMap->contains(
                static fn (SupplyOrderItem $item): bool => $item->effectiveQuantity() > 0
                    && ($item->ingredient_id === null || ! in_array((int) $item->ingredient_id, $outIngredientIds, true)),
            )) {
                return 'Riwayat stok keluar tidak ditemukan. Periksa kartu stok sebelum mengoreksi nota ini.';
            }

            $ingredientIds = $itemsMap
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Ingredient> $lockedIngredients */
            $lockedIngredients = ($validated['status'] === 'delivered' && $ingredientIds !== [])
                ? Ingredient::query()
                    ->whereIn('id', $ingredientIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            $rowsWithDelta = [];
            $netOutflowByIngredient = [];

            foreach ($validated['items'] as $row) {
                /** @var SupplyOrderItem $checkItem */
                $checkItem = $itemsMap[(int) $row['id']];
                $previousDelivered = $alreadyDeducted
                    ? $checkItem->effectiveQuantity()
                    : ($checkItem->delivered_quantity !== null ? (float) $checkItem->delivered_quantity : 0.0);
                $deliveredQty = $row['delivered_quantity'] !== null
                    ? round((float) $row['delivered_quantity'], 3)
                    : null;
                $delta = $deliveredQty !== null
                    ? ($alreadyDeducted ? round($deliveredQty - $previousDelivered, 3) : $deliveredQty)
                    : 0.0;

                if ($validated['status'] === 'delivered') {
                    if ($deliveredQty === null) {
                        return "Jumlah timbang aktual untuk \"{$checkItem->raw_item_name}\" wajib diisi sebelum finalisasi.";
                    }

                    if ($checkItem->ingredient_id === null) {
                        return "Bahan \"{$checkItem->raw_item_name}\" belum dipetakan ke katalog bahan sehingga pengiriman belum dapat difinalkan. Petakan bahan terlebih dahulu melalui Admin.";
                    }

                    if (($deliveredQty > 0.0001 || abs($delta) > 0.0001) && ! $lockedIngredients->has((int) $checkItem->ingredient_id)) {
                        return "Bahan \"{$checkItem->raw_item_name}\" sudah diarsipkan dari master sehingga tidak dapat diproses pengiriman. Pulihkan bahan atau sesuaikan jumlah kirim.";
                    }

                    if (abs($delta) > 0 && abs($delta - round($delta, 2)) > 1e-9) {
                        return "Perubahan jumlah kirim ({$delta} {$checkItem->unit}) melampaui presisi 2 desimal saldo stok. Gunakan kelipatan minimal 0,01 {$checkItem->unit}.";
                    }

                    $ingId = (int) $checkItem->ingredient_id;
                    $netOutflowByIngredient[$ingId] = round(($netOutflowByIngredient[$ingId] ?? 0.0) + $delta, 3);
                }

                $rowsWithDelta[] = [
                    'item' => $checkItem,
                    'previous_delivered' => $previousDelivered,
                    'delivered_qty' => $deliveredQty,
                    'delta' => $delta,
                ];
            }

            if ($validated['status'] === 'delivered') {
                $otherReservations = SupplyOrderItem::reservations(array_keys($netOutflowByIngredient), $lockedOrder->id);
                foreach ($netOutflowByIngredient as $ingId => $netDelta) {
                    if ($netDelta <= 0.0001) {
                        continue;
                    }

                    $ingredient = $lockedIngredients->get($ingId);
                    if (! $ingredient instanceof Ingredient) {
                        continue;
                    }

                    $available = max(0.0, (float) ($ingredient->current_stock ?? 0) - ($otherReservations[$ingId] ?? 0));
                    if ($netDelta > $available + 0.0001) {
                        $shortfall = round($netDelta - $available, 2);

                        return "Stok {$ingredient->name} tidak mencukupi (tersedia {$available} {$ingredient->unit}, kurang {$shortfall} {$ingredient->unit}). Lengkapi penerimaan fisik atau sesuaikan jumlah kirim.";
                    }
                }

                // Proses pengembalian (delta negatif) terlebih dahulu agar saldo & valuasi konsisten saat multi-baris bahan sama.
                usort($rowsWithDelta, static fn (array $a, array $b): int => ($a['delta'] < 0 ? 0 : 1) <=> ($b['delta'] < 0 ? 0 : 1));
            }

            foreach ($rowsWithDelta as $entry) {
                /** @var SupplyOrderItem $item */
                $item = $entry['item'];
                if ($validated['status'] === 'preparing') {
                    $item->update(['delivered_quantity' => $entry['delivered_qty']]);

                    continue;
                }

                $previousDelivered = (float) $entry['previous_delivered'];
                $previousSubtotalCost = round((float) $item->subtotal_cost, 2);
                $deliveredQty = (float) $entry['delivered_qty'];
                $delta = (float) $entry['delta'];
                $sellPrice = (float) $item->unit_sell_price;
                $existingResolvedCost = $item->resolvedUnitCost();
                $hadPriorDelivery = $alreadyDeducted && $previousDelivered > 0.0001;

                $newSnapshot = $existingResolvedCost !== null ? round($existingResolvedCost, 4) : null;
                $newUnitCostPrice = $existingResolvedCost !== null ? round($existingResolvedCost, 2) : 0.0;
                $newSubtotalCost = $existingResolvedCost !== null ? round($deliveredQty * $existingResolvedCost, 2) : 0.0;
                $isCostComplete = $deliveredQty <= 0.0001 || $existingResolvedCost !== null;
                $preserveExistingCost = false;

                if ($item->ingredient_id !== null) {
                    $ingredient = $lockedIngredients->get((int) $item->ingredient_id);

                    if ($ingredient instanceof Ingredient) {
                        if (abs($delta) <= 0.0001) {
                            if ($alreadyDeducted) {
                                $preserveExistingCost = true;
                            } else {
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                                $isCostComplete = true;
                            }
                        } elseif ($delta > 0.0001) {
                            $deltaUnitCost = $ingredient->resolvePilotUnitCost();
                            $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                            $newStock = max(0.0, round($prevStock - $delta, 2));
                            $prevVal = $ingredient->inventory_value !== null
                                ? (float) $ingredient->inventory_value
                                : ($ingredient->average_unit_cost !== null ? round($prevStock * (float) $ingredient->average_unit_cost, 2) : null);

                            $stockUpdates = ['current_stock' => $newStock];
                            $deltaCost = null;

                            if ($ingredient->cost_incomplete || $deltaUnitCost === null) {
                                if ($newStock <= 0.0001) {
                                    $stockUpdates['inventory_value'] = 0.0;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = false;
                                } else {
                                    $stockUpdates['inventory_value'] = null;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = true;
                                }
                            } elseif ($newStock <= 0.0001) {
                                $deltaCost = $prevVal !== null ? round($prevVal, 2) : round($delta * $deltaUnitCost, 2);
                                $stockUpdates['inventory_value'] = 0.0;
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['cost_incomplete'] = false;
                            } else {
                                $candidateDeltaCost = round($delta * $deltaUnitCost, 2);
                                if ($prevVal !== null) {
                                    $rawNewVal = round($prevVal - $candidateDeltaCost, 2);
                                    if ($rawNewVal < -0.005) {
                                        $stockUpdates['inventory_value'] = null;
                                        $stockUpdates['average_unit_cost'] = null;
                                        $stockUpdates['cost_incomplete'] = true;
                                    } else {
                                        $newVal = max(0.0, $rawNewVal);
                                        $stockUpdates['inventory_value'] = $newVal;
                                        $stockUpdates['average_unit_cost'] = round($newVal / $newStock, 4);
                                        $stockUpdates['cost_incomplete'] = false;
                                        $deltaCost = $candidateDeltaCost;
                                    }
                                } else {
                                    $deltaCost = $candidateDeltaCost;
                                }
                            }

                            $ingredient->update($stockUpdates);
                            $ingredient->refresh();

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => 'out',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => ($alreadyDeducted || $lockedOrder->status === 'delivered')
                                    ? "Koreksi timbang aktual {$lockedOrder->order_number}"
                                    : "Pengiriman RS {$lockedOrder->order_number} ({$lockedOrder->nota_number})",
                                'created_by' => $actor->id,
                            ]);

                            if (! $hadPriorDelivery) {
                                if ($deltaCost === null) {
                                    $isCostComplete = false;
                                    $newSnapshot = null;
                                    $newUnitCostPrice = 0.0;
                                    $newSubtotalCost = 0.0;
                                } else {
                                    $isCostComplete = true;
                                    $newSubtotalCost = $deltaCost;
                                    $newSnapshot = ($newStock <= 0.0001 && $prevVal !== null)
                                        ? round($deltaCost / $deliveredQty, 4)
                                        : round((float) $deltaUnitCost, 4);
                                    $newUnitCostPrice = round($newSnapshot, 2);
                                }
                            } else {
                                $priorWasComplete = (bool) $item->is_cost_complete && $existingResolvedCost !== null;
                                if (! $priorWasComplete || $deltaCost === null) {
                                    $isCostComplete = false;
                                    $newSnapshot = null;
                                    $newUnitCostPrice = 0.0;
                                    $newSubtotalCost = 0.0;
                                } else {
                                    $isCostComplete = true;
                                    $newSubtotalCost = round($previousSubtotalCost + $deltaCost, 2);
                                    $newSnapshot = round($newSubtotalCost / $deliveredQty, 4);
                                    $newUnitCostPrice = round($newSnapshot, 2);
                                }
                            }
                        } else {
                            // Retur / pengurangan qty (delta < 0): kembalikan memakai biaya historis item ini
                            $returnUnitCost = ((bool) $item->is_cost_complete && $existingResolvedCost !== null)
                                ? $existingResolvedCost
                                : null;
                            $returnedVal = $returnUnitCost !== null
                                ? ($deliveredQty <= 0.0001 ? $previousSubtotalCost : round(abs($delta) * $returnUnitCost, 2))
                                : null;

                            $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                            $newStock = max(0.0, round($prevStock - $delta, 2));
                            $stockUpdates = ['current_stock' => $newStock];

                            if ($ingredient->cost_incomplete || $returnedVal === null) {
                                $stockUpdates['inventory_value'] = null;
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['cost_incomplete'] = true;
                            } else {
                                $prevVal = $prevStock <= 0.0001
                                    ? 0.0
                                    : ($ingredient->inventory_value !== null
                                        ? (float) $ingredient->inventory_value
                                        : ($ingredient->average_unit_cost !== null ? round($prevStock * (float) $ingredient->average_unit_cost, 2) : null));

                                if ($prevVal !== null) {
                                    $newVal = round($prevVal + $returnedVal, 2);
                                    $stockUpdates['inventory_value'] = $newVal;
                                    $stockUpdates['average_unit_cost'] = round($newVal / $newStock, 4);
                                    $stockUpdates['cost_incomplete'] = false;
                                } else {
                                    $stockUpdates['inventory_value'] = null;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = true;
                                }
                            }

                            $ingredient->update($stockUpdates);
                            $ingredient->refresh();

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => 'in',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => "Koreksi timbang aktual {$lockedOrder->order_number}",
                                'created_by' => $actor->id,
                            ]);

                            if ($deliveredQty <= 0.0001) {
                                $isCostComplete = true;
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                            } elseif ($returnedVal === null) {
                                $isCostComplete = false;
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                            } else {
                                $isCostComplete = true;
                                $newSubtotalCost = max(0.0, round($previousSubtotalCost - $returnedVal, 2));
                                $newSnapshot = round($newSubtotalCost / $deliveredQty, 4);
                                $newUnitCostPrice = round($newSnapshot, 2);
                            }
                        }
                    }
                }

                $itemUpdates = [
                    'delivered_quantity' => $deliveredQty,
                    'subtotal_sell' => round($deliveredQty * $sellPrice, 2),
                ];

                if (! $preserveExistingCost) {
                    if ($deliveredQty <= 0.0001) {
                        $itemUpdates['unit_cost_snapshot'] = null;
                        $itemUpdates['unit_cost_price'] = 0.0;
                        $itemUpdates['subtotal_cost'] = 0.0;
                        $itemUpdates['is_cost_complete'] = true;
                    } else {
                        $itemUpdates['unit_cost_snapshot'] = $newSnapshot;
                        $itemUpdates['unit_cost_price'] = $newUnitCostPrice;
                        $itemUpdates['subtotal_cost'] = $newSubtotalCost;
                        $itemUpdates['is_cost_complete'] = $isCostComplete;
                    }
                }

                $item->update($itemUpdates);
            }

            $firstDelivery = $validated['status'] === 'delivered' && $lockedOrder->status !== 'delivered';
            if ($lockedOrder->status === 'delivered') {
                $changes = [];
                foreach ($rowsWithDelta as $row) {
                    if ($row['previous_delivered'] != $row['delivered_qty']) {
                        $changes[] = ['item' => $row['item']->raw_item_name, 'unit' => $row['item']->unit, 'before' => $row['previous_delivered'], 'after' => $row['delivered_qty']];
                    }
                }
                if ($changes) {
                    DB::table('delivery_corrections')->insert(['supply_order_id' => $lockedOrder->id, 'actor_id' => $actor->id, 'reason' => $validated['reason'], 'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now()]);
                }
            }
            if ($validated['status'] === 'delivered') {
                foreach ($rowsWithDelta as $row) {
                    if ($firstDelivery || $row['delivered_qty'] < $row['previous_delivered']) {
                        $row['item']->trimReceiptAllocations($row['delivered_qty']);
                    }
                }
            }
            $lockedOrder->loadMissing('customer');
            $lockedOrder->update([
                'status' => $validated['status'],
                'delivered_by' => $firstDelivery ? $actor->id : $lockedOrder->delivered_by,
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber($lockedOrder->customer, $lockedOrder->nota_category, $lockedOrder->order_date),
                'delivered_at' => $firstDelivery ? now()->setDateFrom($validated['realization_date'] ?? today()) : $lockedOrder->delivered_at,
            ]);

            if ($validated['status'] === 'delivered') {
                $lockedOrder->recalculateTotals();
            }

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
        if ($user->isCustomer()) {
            if ((int) $user->customer_id !== (int) $supplyOrder->customer_id) {
                abort(403, 'Akses Ditolak: Nota ini milik rumah sakit lain.');
            }

            $supplyOrder->loadMissing('customer:id,is_active');
            if (! ($supplyOrder->customer?->is_active ?? false)) {
                abort(403, 'Profil rumah sakit Anda sedang nonaktif.');
            }

            if ($request->routeIs('supply-orders.draft-nota-pdf')) {
                abort_unless($supplyOrder->hasDraftNota(), 404);
            } elseif ($supplyOrder->status !== 'delivered') {
                abort(403, 'Akses Ditolak: Nota pengiriman hanya tersedia untuk pesanan yang sudah terkirim.');
            }
        }

        $draft = $supplyOrder->hasDraftNota();
        if ((! $draft && $supplyOrder->status !== 'delivered') || empty($supplyOrder->nota_number)) {
            abort(404, 'Nota belum diterbitkan. Konfirmasi order terlebih dahulu.');
        }

        $supplyOrder->load(['customer', 'items.ingredient']);
        $version = $draft ? app(OrderRevisionService::class)->version($supplyOrder) : null;

        $pdf = Pdf::loadView('pdf.ptmas-nota', [
            'draft' => $draft,
            'version' => $version,
            'internal' => ! $user->isCustomer(),
            'order' => $supplyOrder,
            'showPrices' => ! $user->isGudang(),
            'printedAt' => now(),
        ])->setPaper('a4', 'portrait');

        $prefix = $draft ? "DRAF-v{$version}-" : '';
        $filename = $prefix.$supplyOrder->nota_number.'.pdf';
        $response = $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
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
