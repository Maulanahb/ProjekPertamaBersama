<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\SupplyOrderFulfillmentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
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
        $rawTab = (string) $request->query('tab', '');
        $tab = in_array($rawTab, ['timbang', 'nota'], true) ? $rawTab : '';
        $search = trim((string) $request->query('search', ''));
        $rawCustomerId = $request->query('customer_id');
        $customerId = (is_string($rawCustomerId) || is_int($rawCustomerId)) && ctype_digit((string) $rawCustomerId) && (int) $rawCustomerId > 0
            ? (int) $rawCustomerId
            : null;
        $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();

        $query = SupplyOrder::query()
            ->with($canViewFinancials
                ? ['customer:id,name,city,phone', 'monthlyInvoice:id,invoice_number']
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

        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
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
                $row['customer_phone'] = $o->customer?->phone;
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

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        return Inertia::render('SupplyOrders/Index', [
            'orders' => $orders,
            'customers' => $customers,
            'pagination' => $pagination,
            'canViewFinancials' => $canViewFinancials,
            'today' => $today,
            'filters' => [
                'status' => $status,
                'search' => $search,
                'tab' => $tab,
                'customer_id' => $customerId !== null ? (string) $customerId : '',
            ],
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
            ? ['customer:id,name,city,address,phone,payment_term_days', 'items.ingredient:id,name,unit,current_stock', 'monthlyInvoice:id,invoice_number', 'intake:id,parsed_payload,created_at']
            : ['customer:id,name,city,address,phone', 'items.ingredient:id,name,unit,current_stock', 'intake:id,parsed_payload,created_at']);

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
                    'effective_quantity' => $it->effectiveQuantity(),
                    'notes' => $it->notes,
                ];

                if ($canViewFinancials) {
                    $itemRow['unit_sell_price'] = (float) $it->unit_sell_price;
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

        $backParams = [];
        $returnStatus = (string) $request->query('status', '');
        $returnTab = (string) $request->query('tab', '');
        $returnSearch = trim((string) $request->query('search', ''));
        $returnCustomerId = $request->integer('customer_id');
        $returnPage = $request->integer('page');

        if ($returnStatus !== '' && in_array($returnStatus, ['pending', 'confirmed', 'preparing', 'delivered', 'cancelled'], true)) {
            $backParams['status'] = $returnStatus;
        } elseif (in_array($returnTab, ['timbang', 'nota'], true)) {
            $backParams['tab'] = $returnTab;
        }
        if ($returnCustomerId > 0) {
            $backParams['customer_id'] = $returnCustomerId;
        }
        if ($returnSearch !== '') {
            $backParams['search'] = mb_substr($returnSearch, 0, 120);
        }
        if ($returnPage > 1) {
            $backParams['page'] = $returnPage;
        }

        return Inertia::render('SupplyOrders/Show', [
            'revision' => $revisionView,
            'order' => $orderPayload,
            'backUrl' => route('supply-orders.index', $backParams),
            'canViewFinancials' => $canViewFinancials,
            'fallbackLabel' => $canViewFinancials && $supplyOrder->status === 'pending' ? $this->fallbackLabel($supplyOrder) : null,
            'canConfirm' => $user->isAdmin() && $supplyOrder->status === 'pending' && $supplyOrder->monthly_invoice_id === null,
            'canFulfill' => ($user->isGudang() || $user->isAdmin())
                && $supplyOrder->monthly_invoice_id === null
                && (in_array($supplyOrder->status, ['confirmed', 'preparing'], true) || ($user->isSuperAdmin() && $supplyOrder->status === 'delivered')),
            'corrections' => $user->isAdmin()
                ? DB::table('delivery_corrections as dc')
                    ->leftJoin('users as u', 'u.id', '=', 'dc.actor_id')
                    ->where('dc.supply_order_id', $supplyOrder->id)
                    ->latest('dc.id')
                    ->get(['dc.id', 'dc.reason', 'dc.actor_id', 'u.name as actor_name', 'dc.created_at', 'dc.changes'])
                : [],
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

        $errorMessage = app(SupplyOrderFulfillmentService::class)->execute($supplyOrder, $validated, $actor);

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
