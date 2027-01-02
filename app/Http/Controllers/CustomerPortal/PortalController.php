<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\MonthlyInvoiceController;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Notifications\WorkflowHandoffNotification;
use App\Services\PtMas\ActionQueueService;
use App\Services\PtMas\OrderIntakeParserService;
use App\Services\PtMas\OrderItemMatcherService;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\PricePeriodService;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PortalController extends Controller
{
    public function __construct(
        private readonly OrderIntakeParserService $parser,
        private readonly OrderItemMatcherService $matcher,
    ) {}

    private function requireCustomer(Request $request): Customer
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->isCustomer() || $user->customer_id === null) {
            abort(403, 'Akun Anda tidak terhubung ke profil rumah sakit.');
        }

        $customer = Customer::query()->findOrFail($user->customer_id);
        if (! $customer->is_active) {
            abort(403, 'Profil rumah sakit Anda sedang nonaktif.');
        }

        return $customer;
    }

    /**
     * @return list<array{
     *     id: int,
     *     source_type: string,
     *     parser_engine: string|null,
     *     external_po_number: string,
     *     delivery_date: string|null,
     *     original_filename: string|null,
     *     items_count: int,
     *     created_at: string|null,
     *     updated_at: string|null
     * }>
     */
    private function latestDraftIntakes(Customer $customer): array
    {
        return OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'customer_draft')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'source_type', 'parser_engine', 'external_po_number', 'delivery_date', 'original_filename', 'parsed_payload', 'created_at', 'updated_at'])
            ->map(static function (OrderIntake $it): array {
                $payload = is_array($it->parsed_payload) ? $it->parsed_payload : [];
                $itemsCount = array_key_exists('verified_items', $payload)
                    ? count((array) $payload['verified_items'])
                    : count((array) ($payload['items'] ?? []));

                return [
                    'id' => $it->id,
                    'source_type' => $it->source_type,
                    'parser_engine' => $it->parser_engine,
                    'external_po_number' => ($payload['po_number'] ?? null) ?: $it->external_po_number ?: ($payload['external_po_number'] ?? sprintf('PO-%06d', $it->id)),
                    'delivery_date' => $it->delivery_date?->toDateString(),
                    'original_filename' => $it->original_filename,
                    'items_count' => $itemsCount,
                    'created_at' => $it->created_at?->toIso8601String(),
                    'updated_at' => $it->updated_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    public function dashboard(Request $request, ActionQueueService $actionQueue): InertiaResponse
    {
        $customer = $this->requireCustomer($request);
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $nowTz = Carbon::now($tz);
        $todayDate = $nowTz->toDateString();
        $dueSoonLimit = $nowTz->copy()->addDays(7)->toDateString();
        $currentPeriod = $nowTz->format('Y-m');
        $currentMonthStart = $nowTz->copy()->startOfMonth()->toDateString();
        $currentMonthEnd = $nowTz->copy()->endOfMonth()->toDateString();
        $prevMonthCarbon = $nowTz->copy()->startOfMonth()->subMonth();
        $previousPeriod = $prevMonthCarbon->format('Y-m');
        $previousMonthStart = $prevMonthCarbon->copy()->startOfMonth()->toDateString();
        $previousMonthEnd = $prevMonthCarbon->copy()->endOfMonth()->toDateString();

        $recentOrders = SupplyOrder::query()
            ->with('items:id,supply_order_id,quantity,unit_sell_price')
            ->where('customer_id', $customer->id)
            ->withCount('items')
            ->with('monthlyInvoice:id,invoice_number,status')
            ->latest('order_date')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(static function (SupplyOrder $o): array {
                $finalInvoice = $o->monthlyInvoice?->isFinal() ? $o->monthlyInvoice : null;

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'nota_number' => $o->nota_number,
                    'nota_category' => $o->nota_category,
                    'external_po_number' => $o->external_po_number,
                    'source_type' => $o->source_type,
                    'order_date' => $o->order_date->toDateString(),
                    'delivery_date' => $o->delivery_date->toDateString(),
                    'status' => $o->status,
                    'items_count' => (int) $o->items_count,
                    'total_sell_amount' => $o->hasDraftNota() ? $o->draftNotaTotal() : (float) $o->total_sell_amount,
                    'monthly_invoice_id' => $finalInvoice?->id,
                    'invoice_number' => $finalInvoice?->invoice_number,
                ];
            })
            ->values()
            ->all();

        $pendingIntakes = OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'needs_review')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'source_type', 'external_po_number', 'delivery_date', 'original_filename', 'parsed_payload', 'created_at'])
            ->map(static fn (OrderIntake $it): array => [
                'id' => $it->id,
                'source_type' => $it->source_type,
                'external_po_number' => ($it->parsed_payload['po_number'] ?? null) ?: $it->external_po_number ?: ($it->parsed_payload['external_po_number'] ?? $it->parsed_payload['po_number'] ?? sprintf('PO-%06d', $it->id)),
                'delivery_date' => $it->delivery_date?->toDateString(),
                'items_count' => count((array) ($it->parsed_payload['items'] ?? [])),
                'original_filename' => $it->original_filename,
                'created_at' => $it->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $unpaidInvoices = MonthlyInvoice::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', MonthlyInvoice::RECEIVABLE_STATUSES)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get(['id', 'invoice_number', 'due_date', 'total_amount', 'status']);

        $overdueCount = 0;
        $overdueTotal = 0.0;
        $dueSoonCount = 0;
        $dueSoonTotal = 0.0;
        $nearestDueDate = null;
        $nearestDueInvoiceNumber = null;

        foreach ($unpaidInvoices as $inv) {
            $dueDate = $inv->due_date?->toDateString();
            $amount = (float) $inv->total_amount;
            if ($dueDate !== null && $nearestDueDate === null) {
                $nearestDueDate = $dueDate;
                $nearestDueInvoiceNumber = (string) $inv->invoice_number;
            }
            if ($dueDate !== null && $dueDate < $todayDate) {
                $overdueCount++;
                $overdueTotal += $amount;
            } elseif ($dueDate !== null && $dueDate <= $dueSoonLimit) {
                $dueSoonCount++;
                $dueSoonTotal += $amount;
            }
        }

        $computeCustomerNetSpend = static function (int $customerId, string $period, string $start, string $end): array {
            $orders = SupplyOrder::query()
                ->select([
                    'supply_orders.id',
                    'supply_orders.monthly_invoice_id',
                    'supply_orders.total_sell_amount',
                    'mi.id as final_invoice_id',
                    'mi.adjustment_amount as final_invoice_adjustment',
                ])
                ->leftJoin('monthly_invoices as mi', static function (JoinClause $join) use ($period): void {
                    $join->on('mi.id', '=', 'supply_orders.monthly_invoice_id')
                        ->on('mi.customer_id', '=', 'supply_orders.customer_id')
                        ->where('mi.billing_period', '=', $period)
                        ->whereIn('mi.status', MonthlyInvoice::FINAL_STATUSES);
                })
                ->where('supply_orders.customer_id', $customerId)
                ->where('supply_orders.status', 'delivered')
                ->realizedInPeriod($start, $end)
                ->get();

            $gross = 0.0;
            $adjustment = 0.0;
            $seenInvoices = [];

            foreach ($orders as $order) {
                $gross += round((float) $order->total_sell_amount, 2);
                $invId = $order->getAttribute('final_invoice_id');
                if ($invId !== null && ! isset($seenInvoices[(int) $invId])) {
                    $seenInvoices[(int) $invId] = true;
                    $adjustment += round((float) ($order->getAttribute('final_invoice_adjustment') ?? 0), 2);
                }
            }

            return [
                'net_spend' => round($gross + $adjustment, 2),
                'orders_count' => $orders->count(),
            ];
        };

        $currentSpend = $computeCustomerNetSpend((int) $customer->id, $currentPeriod, $currentMonthStart, $currentMonthEnd);
        $previousSpend = $computeCustomerNetSpend((int) $customer->id, $previousPeriod, $previousMonthStart, $previousMonthEnd);

        $currentMonthStartTs = $nowTz->copy()->startOfMonth()->startOfDay()->toDateTimeString();
        $nextMonthStart = $nowTz->copy()->startOfMonth()->addMonth()->toDateString();
        $nextMonthStartTs = $nowTz->copy()->startOfMonth()->addMonth()->startOfDay()->toDateTimeString();

        $categoryRows = DB::table('supply_order_items as soi')
            ->join('supply_orders as so', static function (JoinClause $join) use ($customer): void {
                $join->on('so.id', '=', 'soi.supply_order_id')
                    ->where('so.customer_id', '=', $customer->id)
                    ->where('so.status', '=', 'delivered')
                    ->whereNull('so.deleted_at');
            })
            ->leftJoin('ingredients as ing', 'ing.id', '=', 'soi.ingredient_id')
            ->where(static function ($periodQuery) use ($currentMonthStart, $nextMonthStart, $currentMonthStartTs, $nextMonthStartTs): void {
                $periodQuery
                    ->where(static function ($deliveredQuery) use ($currentMonthStartTs, $nextMonthStartTs): void {
                        $deliveredQuery->whereNotNull('so.delivered_at')
                            ->where('so.delivered_at', '>=', $currentMonthStartTs)
                            ->where('so.delivered_at', '<', $nextMonthStartTs);
                    })
                    ->orWhere(static function ($scheduledQuery) use ($currentMonthStart, $nextMonthStart): void {
                        $scheduledQuery->whereNull('so.delivered_at')
                            ->where('so.delivery_date', '>=', $currentMonthStart)
                            ->where('so.delivery_date', '<', $nextMonthStart);
                    });
            })
            ->selectRaw("COALESCE(NULLIF(TRIM(ing.category), ''), 'Lainnya') as category_name, SUM(soi.subtotal_sell) as total_spend, COUNT(*) as items_count")
            ->groupByRaw("COALESCE(NULLIF(TRIM(ing.category), ''), 'Lainnya')")
            ->orderByDesc('total_spend')
            ->get();

        $totalCategorySpend = (float) $categoryRows->sum(static fn (object $row): float => (float) ($row->total_spend ?? 0));
        $topCategories = $categoryRows->take(5)->map(static function (object $row) use ($totalCategorySpend): array {
            $spend = round((float) ($row->total_spend ?? 0), 2);

            return [
                'category' => (string) $row->category_name,
                'total_spend' => $spend,
                'items_count' => (int) ($row->items_count ?? 0),
                'share_pct' => $totalCategorySpend > 0 ? round(($spend / $totalCategorySpend) * 100, 1) : 0.0,
            ];
        })->values()->all();

        $spendAnalytics = [
            'period_label' => $nowTz->copy()->locale('id')->translatedFormat('M Y'),
            'previous_period_label' => $prevMonthCarbon->copy()->locale('id')->translatedFormat('M Y'),
            'current_spend' => $currentSpend['net_spend'],
            'current_orders_count' => $currentSpend['orders_count'],
            'previous_spend' => $previousSpend['net_spend'],
            'previous_orders_count' => $previousSpend['orders_count'],
            'mom_change_pct' => $previousSpend['net_spend'] > 0
                ? round((($currentSpend['net_spend'] - $previousSpend['net_spend']) / $previousSpend['net_spend']) * 100, 1)
                : null,
            'overdue_count' => $overdueCount,
            'overdue_total' => round($overdueTotal, 2),
            'due_soon_count' => $dueSoonCount,
            'due_soon_total' => round($dueSoonTotal, 2),
            'nearest_due_date' => $nearestDueDate,
            'nearest_due_invoice_number' => $nearestDueInvoiceNumber,
            'top_categories' => $topCategories,
        ];

        return Inertia::render('CustomerPortal/Dashboard', [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'city' => $customer->city,
                'address' => $customer->address,
                'payment_term_days' => (int) ($customer->payment_term_days ?? 30),
                'preferred_intake_channel' => $customer->preferred_intake_channel ?? 'excel',
            ],
            'stats' => [
                'active_orders' => SupplyOrder::query()->where('customer_id', $customer->id)->whereIn('status', ['pending', 'confirmed', 'preparing'])->count(),
                'delivered_orders' => SupplyOrder::query()->where('customer_id', $customer->id)->where('status', 'delivered')->count(),
                'draft_intakes' => OrderIntake::query()->where('customer_id', $customer->id)->where('status', 'customer_draft')->count(),
                'pending_intakes' => OrderIntake::query()->where('customer_id', $customer->id)->where('status', 'needs_review')->count(),
                'unpaid_invoices_total' => round((float) $unpaidInvoices->sum('total_amount'), 2),
            ],
            'actionQueue' => $actionQueue->forCustomerPortal(
                unpaidInvoices: $unpaidInvoices,
                draftIntakes: [],
                pendingIntakes: $pendingIntakes,
                today: $todayDate,
            ),
            'spendAnalytics' => $spendAnalytics,
            'recentOrders' => $recentOrders,
            'pendingIntakes' => $pendingIntakes,
        ]);
    }

    public function catalog(Request $request): InertiaResponse
    {
        $customer = $this->requireCustomer($request);
        $period = $request->validate(['period' => ['nullable', 'date_format:Y-m']])['period'] ?? today()->format('Y-m');
        $month = Carbon::createFromFormat('!Y-m', $period);
        $pricePeriod = DB::table('price_periods')
            ->whereNotNull('published_at')
            ->where(function (Builder $query) use ($customer): void {
                $query->where('customer_id', $customer->id)->orWhereNull('customer_id');
            })
            ->orderByRaw('CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END')
            ->where('starts_on', '<=', $month->isCurrentMonth() ? today()->toDateString() : $month->copy()->endOfMonth()->toDateString())
            ->latest('starts_on')->first(['prices', 'starts_on', 'ends_on', 'customer_id']);
        $prices = json_decode($pricePeriod?->prices ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        $search = strtolower(trim((string) $request->query('search', '')));
        $category = trim((string) $request->query('category', ''));

        $query = Ingredient::query()->where('is_active', true)->orderBy('name');
        $query->whereIn('id', array_keys($prices));
        if ($search !== '') {
            $query->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]);
        }
        if ($category !== '') {
            $query->where('category', $category);
        }

        // PENTING: Jangan pernah kirim standard_price (harga beli modal PT MAS) ke Customer!
        $items = $query->paginate(25)->withQueryString()->through(
            fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'category' => $i->category ?? 'Umum',
                'unit' => $i->unit,
                'contract_price' => $prices[$i->id]['price'],
            ],
        );

        $categories = Ingredient::query()
            ->where('is_active', true)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values()
            ->all();

        return Inertia::render('CustomerPortal/Catalog', [
            'customerName' => $customer->name,
            'period' => $period,
            'priceSource' => $pricePeriod ? [
                'start' => $pricePeriod->starts_on,
                'end' => $pricePeriod->ends_on,
                'fallback' => $pricePeriod->ends_on < ($month->isCurrentMonth() ? today() : $month)->toDateString(),
                'global' => $pricePeriod->customer_id === null,
            ] : null,
            'items' => $items,
            'categories' => $categories,
            'filters' => [
                'search' => $search,
                'category' => $category,
            ],
        ]);
    }

    public function ordersIndex(Request $request): InertiaResponse
    {
        $customer = $this->requireCustomer($request);

        $orders = SupplyOrder::query()
            ->with('items:id,supply_order_id,quantity,unit_sell_price')
            ->where('customer_id', $customer->id)
            ->withCount('items')
            ->with('monthlyInvoice:id,invoice_number,status')
            ->latest('order_date')
            ->latest('id')
            ->get()
            ->map(static function (SupplyOrder $o) use ($customer): array {
                $finalInvoice = $o->monthlyInvoice?->isFinal() ? $o->monthlyInvoice : null;

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'nota_number' => $o->nota_number,
                    'nota_category' => $o->nota_category,
                    'customer_id' => $o->customer_id,
                    'customer_name' => $customer->name,
                    'external_po_number' => $o->external_po_number,
                    'source_type' => $o->source_type,
                    'order_date' => $o->order_date->toDateString(),
                    'delivery_date' => $o->delivery_date->toDateString(),
                    'status' => $o->status,
                    'items_count' => (int) $o->items_count,
                    'total_sell_amount' => $o->hasDraftNota() ? $o->draftNotaTotal() : (float) $o->total_sell_amount,
                    'monthly_invoice_id' => $finalInvoice?->id,
                    'invoice_number' => $finalInvoice?->invoice_number,
                ];
            })
            ->values()
            ->all();

        $pendingIntakes = OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'needs_review')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'source_type', 'external_po_number', 'delivery_date', 'original_filename', 'parsed_payload', 'created_at'])
            ->map(static fn (OrderIntake $it): array => [
                'id' => $it->id,
                'source_type' => $it->source_type,
                'external_po_number' => ($it->parsed_payload['po_number'] ?? null) ?: $it->external_po_number ?: sprintf('PO-%06d', $it->id),
                'delivery_date' => $it->delivery_date?->toDateString(),
                'original_filename' => $it->original_filename,
                'items_count' => count((array) ($it->parsed_payload['items'] ?? [])),
                'submitted_at' => is_string($it->parsed_payload['submitted_at'] ?? null) ? $it->parsed_payload['submitted_at'] : null,
                'created_at' => $it->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('CustomerPortal/OrdersIndex', [
            'customerName' => $customer->name,
            'orders' => $orders,
            'pendingIntakes' => $pendingIntakes,
        ]);
    }

    public function lookupOrders(Request $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);
        $validated = $request->validate([
            'q' => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => LookupController::searchSupplyOrders(
                rawQuery: (string) ($validated['q'] ?? ''),
                limit: $request->integer('limit', 5),
                customerId: (int) $customer->id,
            ),
        ]);
    }

    public function createOrder(Request $request): InertiaResponse
    {
        $customer = $this->requireCustomer($request);
        $poNumber = OrderIntake::poNumber($customer);

        return Inertia::render('CustomerPortal/CreateOrder', [
            'poNumber' => $poNumber,
            'today' => now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString(),
            'draftIntakes' => $this->latestDraftIntakes($customer),
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'city' => $customer->city,
                'nota_categories' => $customer->nota_categories ?? [],
                'preferred_intake_channel' => $customer->preferred_intake_channel ?? 'excel',
            ],
        ]);
    }

    public function intakePrices(Request $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];

        $quote = PricePeriodService::quote($date, (int) $customer->id);

        return response()->json($quote->prices)
            ->header('X-Price-Source', $quote->fallback ?? 'active')
            ->header('X-Price-Period', $quote->startsOn.' - '.$quote->endsOn)
            ->header('X-Price-Scope', $quote->scope);
    }

    public function storeIntakeOrder(Request $request): RedirectResponse
    {
        $customer = $this->requireCustomer($request);
        $validated = $request->validate([
            'source_type' => ['required', 'in:pdf,image,text,excel,csv'],
            'document_order_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:delivery_date'],
            'delivery_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'nota_category' => ['nullable', 'string', 'max:40'],
            'raw_text' => ['nullable', 'string', 'max:20000'],
            'file' => ['bail', 'nullable', 'file', 'min:0.001', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'file.min' => 'Berkas PO kosong.',
            'file.mimes' => 'Format berkas PO tidak didukung.',
            'document_order_date.before_or_equal' => 'Tanggal dokumen PO tidak boleh melebihi tanggal pengiriman.',
        ]);

        if (! $request->hasFile('file') && trim((string) ($validated['raw_text'] ?? '')) === '') {
            return back()->withErrors(['raw_text' => 'Unggah file PO atau tempel teks pesanan terlebih dahulu.']);
        }

        $storedPath = null;
        $absolutePath = null;
        $originalFilename = null;
        $mimeType = null;

        if ($request->hasFile('file')) {
            $uploaded = $request->file('file');
            $storedPath = $uploaded->store('ptmas-intakes', 'local');
            $absolutePath = Storage::disk('local')->path($storedPath);
            $originalFilename = $uploaded->getClientOriginalName();
            $mimeType = $uploaded->getMimeType();
        }

        $parsed = $this->parser->parse(
            $validated['source_type'],
            $absolutePath,
            $validated['raw_text'] ?? null,
            $mimeType,
        );
        $fileHash = $this->parser->computeHash($absolutePath, $validated['raw_text'] ?? null);
        $externalPo = ($validated['external_po_number'] ?? null) ?: $parsed['external_po_number'];

        $isDuplicate = OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->whereDate('delivery_date', $validated['delivery_date'])
            ->where('status', '!=', 'customer_draft')
            ->where(function ($q) use ($fileHash, $externalPo): void {
                $q->where('file_hash', $fileHash);
                if ($externalPo !== null && $externalPo !== '') {
                    $q->orWhere('external_po_number', $externalPo);
                }
            })
            ->exists()
            || ($externalPo !== null && $externalPo !== '' && SupplyOrder::query()
                ->where('customer_id', $customer->id)
                ->whereDate('delivery_date', $validated['delivery_date'])
                ->where('external_po_number', $externalPo)
                ->exists());

        /** @var User $actor */
        $actor = $request->user();
        $parsed['po_number'] = OrderIntake::poNumber($customer, true);
        $docDate = OrderIntake::resolveIncomingDocumentDate($validated['document_order_date'] ?? null, $parsed);
        $inputDate = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $parsed['document_order_date'] = $docDate;
        $parsed['input_date'] = $inputDate;
        $parsed['order_date'] = $inputDate;
        $deliveryDate = ($validated['delivery_date'] ?? null) ?: ($parsed['delivery_date'] ?? null);

        $intake = OrderIntake::create([
            'customer_id' => $customer->id,
            'uploaded_by' => $actor->id,
            'source_type' => $validated['source_type'],
            'parser_engine' => $parsed['parser_engine'],
            'external_po_number' => $externalPo,
            'nota_category' => isset($validated['nota_category']) && trim((string) $validated['nota_category']) !== ''
                ? trim((string) $validated['nota_category'])
                : null,
            'delivery_date' => $deliveryDate,
            'original_filename' => $originalFilename,
            'mime_type' => $mimeType,
            'file_path' => $storedPath,
            'file_hash' => $fileHash,
            'is_duplicate' => $isDuplicate,
            'raw_text' => $validated['raw_text'] ?? null,
            'parsed_payload' => $parsed,
            'status' => 'customer_draft',
            'notes' => $validated['notes'] ?? null,
        ]);

        $hasExtractedItems = count((array) ($parsed['items'] ?? [])) > 0;
        $flashType = ($isDuplicate || ! $hasExtractedItems) ? 'warning' : 'success';
        $flashMessage = ! $hasExtractedItems
            ? 'Dokumen PO tersimpan untuk preview split-screen, namun belum ada baris yang terekstrak otomatis. Lengkapi tabel di sebelah kanan atau aktifkan layanan pembaca otomatis untuk ekstraksi foto/PDF.'
            : ($isDuplicate
                ? 'Hasil baca PO siap dicek (terdeteksi indikasi PO duplikat). Pastikan data sudah sesuai dengan pesanan Anda sebelum mengirim ke PT MAS.'
                : 'PO berhasil dibaca menjadi tabel. Pastikan data sudah sesuai dengan pesanan Anda sebelum dikirim ke PT MAS.');

        return redirect()
            ->route('portal.intakes.review', $intake)
            ->with($flashType, $flashMessage);
    }

    public function reviewIntake(Request $request, OrderIntake $orderIntake): InertiaResponse
    {
        $customer = $this->requireCustomer($request);
        if ((int) $orderIntake->customer_id !== (int) $customer->id) {
            abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
        }

        $orderDate = $orderIntake->effectiveOrderDate();
        $period = substr($orderDate, 0, 7);
        $rawItems = (array) ($orderIntake->parsed_payload['items'] ?? []);

        $approvedOrders = $orderIntake->status === 'approved'
            ? $orderIntake->supplyOrders()->with(['items.ingredient:id,name,unit'])->get()
            : collect();

        $contractPrices = $approvedOrders->isEmpty()
            ? PricePeriodService::pricesOn($orderDate, (int) $customer->id)
            : [];

        $ingredients = Ingredient::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category', 'selling_price']);

        $ingredientMap = $ingredients->keyBy('id');

        $catalog = $ingredients
            ->map(static fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'category' => $i->category,
                'contract_price' => (float) ($contractPrices[$i->id]['price'] ?? 0),
            ])
            ->values()
            ->all();

        if ($approvedOrders->isNotEmpty()) {
            // PENTING: Saat approved, baca item & snapshot harga dari pesanan aktual (tanpa cost_price).
            $matchedItems = $approvedOrders->flatMap(static function (SupplyOrder $so) {
                return $so->items->sortBy('id')->map(static function (SupplyOrderItem $it) use ($so): array {
                    $sellPrice = (float) $it->unit_sell_price;
                    $poUnitPrice = $it->po_unit_price !== null ? (float) $it->po_unit_price : null;

                    return [
                        'raw_name' => (string) $it->raw_item_name,
                        'quantity' => round((float) $it->quantity, 3),
                        'unit' => (string) $it->unit,
                        'po_unit_price' => $poUnitPrice,
                        'ingredient_id' => $it->ingredient_id,
                        'matched_name' => $it->ingredient?->name,
                        'matched_unit' => $it->ingredient?->unit,
                        'match_status' => $it->ingredient_id !== null ? 'exact_master' : 'unmatched',
                        'confidence' => $it->ingredient_id !== null ? 1.0 : 0.0,
                        'candidates' => [],
                        'contract_price' => $sellPrice,
                        'price_discrepancy' => $poUnitPrice !== null && $sellPrice > 0 && abs($poUnitPrice - $sellPrice) > 1.0,
                        'nota_category' => $so->nota_category,
                        'notes' => $it->notes,
                    ];
                });
            })->values()->all();
        } else {
            $payload = is_array($orderIntake->parsed_payload) ? $orderIntake->parsed_payload : [];
            if (array_key_exists('verified_items', $payload) && is_array($payload['verified_items'])) {
                $matchedItems = collect($payload['verified_items'])->map(static function (array $row) use ($ingredientMap, $contractPrices): array {
                    $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== null ? (int) $row['ingredient_id'] : null;
                    /** @var Ingredient|null $ing */
                    $ing = $ingId !== null ? $ingredientMap->get($ingId) : null;
                    $contractPrice = $ing instanceof Ingredient
                        ? (float) ($contractPrices[$ing->id]['price'] ?? 0)
                        : 0.0;
                    $poUnitPrice = isset($row['po_unit_price']) ? (float) $row['po_unit_price'] : null;
                    $sourceIndex = array_key_exists('source_index', $row) && $row['source_index'] !== null
                        ? (int) $row['source_index']
                        : null;

                    return [
                        'source_index' => $sourceIndex,
                        'raw_name' => (string) ($row['raw_name'] ?? ''),
                        'quantity' => round((float) ($row['quantity'] ?? 0), 3),
                        'unit' => (string) ($row['unit'] ?? ''),
                        'po_unit_price' => $poUnitPrice,
                        'ingredient_id' => $ing?->id,
                        'matched_name' => $ing?->name,
                        'matched_unit' => $ing?->unit,
                        'match_status' => $ing instanceof Ingredient ? 'exact_master' : 'unmatched',
                        'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                        'candidates' => [],
                        'contract_price' => $contractPrice,
                        'price_discrepancy' => $poUnitPrice !== null && $contractPrice > 0 && abs($poUnitPrice - $contractPrice) > 1.0,
                        'nota_category' => isset($row['nota_category']) && trim((string) $row['nota_category']) !== '' ? trim((string) $row['nota_category']) : null,
                        'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? (string) $row['notes'] : null,
                    ];
                })->values()->all();
            } else {
                // PENTING: Jangan pernah kirim cost_price (harga beli modal PT MAS) ke Customer!
                $matchedItems = array_map(static function (array $row): array {
                    unset($row['cost_price'], $row['notes']);

                    return $row;
                }, $this->matcher->matchItems($customer->id, $rawItems, $period, $contractPrices));
            }
        }

        return Inertia::render('CustomerPortal/ReviewIntake', [
            'periodPricing' => $approvedOrders->isEmpty(),
            'intake' => [
                'id' => $orderIntake->id,
                'po_number' => $orderIntake->parsed_payload['po_number'] ?? sprintf('PO-%06d', $orderIntake->id),
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_city' => $customer->city,
                'customer_nota_categories' => $customer->nota_categories ?? [],
                'nota_category' => $orderIntake->nota_category,
                'source_type' => $orderIntake->source_type,
                'parser_engine' => $orderIntake->parser_engine,
                'external_po_number' => $orderIntake->external_po_number,
                'document_order_date' => $orderIntake->documentOrderDate(),
                'input_date' => $orderIntake->inputDate(),
                'delivery_date' => $orderIntake->delivery_date?->toDateString() ?? '',
                'order_date' => $orderDate,
                'original_filename' => $orderIntake->original_filename,
                'mime_type' => $orderIntake->mime_type,
                'has_file' => $orderIntake->file_path !== null && Storage::disk('local')->exists($orderIntake->file_path),
                'file_url' => $orderIntake->file_path !== null ? route('order-intakes.file', $orderIntake) : null,
                'is_duplicate' => (bool) $orderIntake->is_duplicate,
                'raw_text' => $orderIntake->raw_text,
                'status' => $orderIntake->status,
                'submitted_at' => is_string($orderIntake->parsed_payload['submitted_at'] ?? null)
                    ? $orderIntake->parsed_payload['submitted_at']
                    : null,
                'supply_order_id' => $orderIntake->supply_order_id,
                'split_orders' => $approvedOrders->map(static fn (SupplyOrder $so): array => [
                    'id' => $so->id,
                    'order_number' => $so->order_number,
                    'nota_number' => $so->nota_number,
                    'nota_category' => $so->nota_category,
                    'status' => $so->status,
                ])->values()->all(),
                'warnings' => (array) ($orderIntake->parsed_payload['warnings'] ?? []),
                'notes' => $orderIntake->notes,
            ],
            'matchedItems' => $matchedItems,
            'catalog' => $catalog,
        ]);
    }

    public function saveIntakeDraft(Request $request, OrderIntake $orderIntake): JsonResponse
    {
        $customer = $this->requireCustomer($request);
        if ((int) $orderIntake->customer_id !== (int) $customer->id) {
            abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
        }

        if ($orderIntake->status !== 'customer_draft') {
            return response()->json([
                'message' => 'PO ini sudah dikirim ke PT MAS dan tidak dapat diubah ulang.',
            ], 409);
        }

        $originalItems = array_values((array) ($orderIntake->parsed_payload['items'] ?? []));
        $validated = $request->validate([
            'delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'nota_category' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['present', 'array', 'max:500'],
            'items.*.source_index' => ['nullable', 'integer', 'distinct:strict', Rule::in(array_keys($originalItems))],
            'items.*.raw_name' => ['nullable', 'string', 'max:255'],
            'items.*.ingredient_id' => [
                'nullable',
                'integer',
                Rule::exists('ingredients', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.nota_category' => ['nullable', 'string', 'max:40'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $ids = collect($validated['items'])->pluck('ingredient_id')->filter()->unique()->all();
        $ingredients = $ids !== []
            ? Ingredient::query()->whereIn('id', $ids)->get()->keyBy('id')
            : collect();

        $saved = DB::transaction(function () use ($customer, $orderIntake, $validated, $ingredients): ?OrderIntake {
            /** @var OrderIntake $locked */
            $locked = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            if ((int) $locked->customer_id !== (int) $customer->id) {
                abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
            }
            if ($locked->status !== 'customer_draft') {
                return null;
            }

            $lockedOriginalItems = array_values((array) ($locked->parsed_payload['items'] ?? []));
            $effectiveOrderDate = $locked->effectiveOrderDate();
            $contractPrices = PricePeriodService::pricesOn($effectiveOrderDate, (int) $customer->id);

            $draftItems = [];
            foreach ($validated['items'] as $row) {
                $sourceIndex = isset($row['source_index']) && $row['source_index'] !== '' ? (int) $row['source_index'] : null;
                $originalPrice = $sourceIndex !== null ? ($lockedOriginalItems[$sourceIndex]['po_unit_price'] ?? null) : null;
                $poUnitPrice = $originalPrice !== null ? round((float) $originalPrice, 2) : null;
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== '' ? (int) $row['ingredient_id'] : null;
                /** @var Ingredient|null $ing */
                $ing = $ingId !== null ? $ingredients->get($ingId) : null;
                $contractPrice = $ing instanceof Ingredient
                    ? (float) ($contractPrices[$ing->id]['price'] ?? 0)
                    : 0.0;
                $itemNotaCategory = isset($row['nota_category']) && trim((string) $row['nota_category']) !== '' ? trim((string) $row['nota_category']) : null;
                $itemNotes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

                $draftItems[] = [
                    'source_index' => $sourceIndex,
                    'raw_name' => trim((string) ($row['raw_name'] ?? '')),
                    'quantity' => isset($row['quantity']) && $row['quantity'] !== '' ? round((float) $row['quantity'], 3) : 0.0,
                    'unit' => trim((string) ($row['unit'] ?? '')),
                    'po_unit_price' => $poUnitPrice,
                    'ingredient_id' => $ing?->id,
                    'matched_name' => $ing?->name,
                    'matched_unit' => $ing?->unit,
                    'match_status' => $ing instanceof Ingredient ? 'exact_master' : 'unmatched',
                    'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                    'candidates' => [],
                    'contract_price' => $contractPrice,
                    'price_discrepancy' => $poUnitPrice !== null && $contractPrice > 0 && abs($poUnitPrice - $contractPrice) > 1.0,
                    'nota_category' => $itemNotaCategory,
                    'notes' => $itemNotes,
                ];
            }

            $parsedPayload = (array) ($locked->parsed_payload ?? []);
            $parsedPayload['verified_items'] = $draftItems;

            $deliveryDate = isset($validated['delivery_date']) && $validated['delivery_date'] !== ''
                ? $validated['delivery_date']
                : $locked->delivery_date?->toDateString();
            if ($deliveryDate !== null) {
                $parsedPayload['delivery_date'] = $deliveryDate;
            }

            $locked->update([
                'nota_category' => array_key_exists('nota_category', $validated)
                    ? (trim((string) ($validated['nota_category'] ?? '')) !== '' ? trim((string) $validated['nota_category']) : null)
                    : $locked->nota_category,
                'delivery_date' => $deliveryDate,
                'notes' => array_key_exists('notes', $validated)
                    ? (trim((string) ($validated['notes'] ?? '')) !== '' ? trim((string) $validated['notes']) : null)
                    : $locked->notes,
                'parsed_payload' => $parsedPayload,
            ]);

            return $locked->fresh();
        });

        if ($saved === null) {
            return response()->json([
                'message' => 'PO ini sudah dikirim ke PT MAS dan tidak dapat diubah ulang.',
            ], 409);
        }

        return response()->json([
            'saved_at' => $saved->updated_at?->toIso8601String(),
            'items_count' => count((array) ($saved->parsed_payload['verified_items'] ?? [])),
        ]);
    }

    public function submitIntake(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        $customer = $this->requireCustomer($request);
        if ((int) $orderIntake->customer_id !== (int) $customer->id) {
            abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
        }

        if ($orderIntake->status !== 'customer_draft') {
            return redirect()
                ->route('portal.intakes.review', $orderIntake)
                ->with('info', 'PO ini sudah dikirim ke PT MAS dan tidak dapat diubah ulang.');
        }

        $originalItems = array_values($orderIntake->parsed_payload['items'] ?? []);
        $validated = $request->validate([
            'delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'nota_category' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.raw_name' => ['required', 'string', 'max:255'],
            'items.*.source_index' => ['nullable', 'integer', 'distinct:strict', Rule::in(array_keys($originalItems))],
            'items.*.po_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.ingredient_id' => [
                'nullable',
                Rule::exists('ingredients', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.nota_category' => ['nullable', 'string', 'max:40'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'items.*.unit.required' => 'Lengkapi satuan barang pada baris :position.',
            'items.required' => 'Minimal satu baris barang wajib ada sebelum mengirim PO ke PT MAS.',
            'items.min' => 'Minimal satu baris barang wajib ada sebelum mengirim PO ke PT MAS.',
        ]);

        $ids = collect($validated['items'])->pluck('ingredient_id')->filter()->unique()->all();
        $ingredients = $ids !== []
            ? Ingredient::query()->whereIn('id', $ids)->get()->keyBy('id')
            : collect();

        $actorName = (string) ($request->user()?->name ?? $customer->name);

        $result = DB::transaction(function () use ($customer, $orderIntake, $validated, $ingredients, $actorName): array {
            /** @var OrderIntake $locked */
            $locked = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            if ((int) $locked->customer_id !== (int) $customer->id) {
                abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
            }
            if ($locked->status !== 'customer_draft') {
                return ['submitted' => false, 'is_duplicate' => (bool) $locked->is_duplicate];
            }

            $lockedOriginalItems = array_values($locked->parsed_payload['items'] ?? []);
            $effectiveOrderDate = $locked->effectiveOrderDate();
            $contractPrices = PricePeriodService::pricesOn($effectiveOrderDate, (int) $customer->id);

            $verifiedParsedItems = [];
            $verifiedMatchedItems = [];

            foreach ($validated['items'] as $index => $row) {
                $sourceIndex = array_key_exists('source_index', $row) ? $row['source_index'] : $index;
                $originalPrice = $sourceIndex !== null ? ($lockedOriginalItems[$sourceIndex]['po_unit_price'] ?? null) : null;
                $poUnitPrice = $originalPrice !== null ? round((float) $originalPrice, 2) : null;
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== '' ? (int) $row['ingredient_id'] : null;
                /** @var Ingredient|null $ing */
                $ing = $ingId !== null ? $ingredients->get($ingId) : null;
                $qty = round((float) $row['quantity'], 3);
                $unit = UnitNormalizer::normalize((string) $row['unit']);
                $contractPrice = $ing instanceof Ingredient
                    ? (float) ($contractPrices[$ing->id]['price'] ?? 0)
                    : 0.0;
                $rawName = trim((string) $row['raw_name']);
                $itemNotaCategory = isset($row['nota_category']) && trim((string) $row['nota_category']) !== '' ? trim((string) $row['nota_category']) : null;
                $itemNotes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

                $verifiedParsedItems[] = [
                    'raw_name' => $rawName,
                    'quantity' => $qty,
                    'unit' => $unit,
                    'po_unit_price' => $poUnitPrice,
                    'nota_category' => $itemNotaCategory,
                    'notes' => $itemNotes,
                ];

                $verifiedMatchedItems[] = [
                    'raw_name' => $rawName,
                    'quantity' => $qty,
                    'unit' => $unit,
                    'po_unit_price' => $poUnitPrice,
                    'ingredient_id' => $ing?->id,
                    'matched_name' => $ing?->name,
                    'matched_unit' => $ing?->unit,
                    'match_status' => $ing instanceof Ingredient ? 'exact_master' : 'unmatched',
                    'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                    'candidates' => [],
                    'contract_price' => $contractPrice,
                    'price_discrepancy' => $poUnitPrice !== null && $contractPrice > 0 && abs($poUnitPrice - $contractPrice) > 1.0,
                    'nota_category' => $itemNotaCategory,
                    'notes' => $itemNotes,
                ];
            }

            $externalPo = $locked->external_po_number;

            $isDuplicate = OrderIntake::query()
                ->where('customer_id', $customer->id)
                ->whereDate('delivery_date', $validated['delivery_date'])
                ->where('id', '!=', $locked->id)
                ->where('status', '!=', 'customer_draft')
                ->where(function ($q) use ($locked, $externalPo): void {
                    $q->where('file_hash', $locked->file_hash);
                    if ($externalPo !== null) {
                        $q->orWhere('external_po_number', $externalPo);
                    }
                })
                ->exists()
                || ($externalPo !== null && SupplyOrder::query()
                    ->where('customer_id', $customer->id)
                    ->whereDate('delivery_date', $validated['delivery_date'])
                    ->where('external_po_number', $externalPo)
                    ->exists());

            $submittedAt = now((string) config('app.timezone', 'Asia/Jakarta'));
            $parsedPayload = (array) ($locked->parsed_payload ?? []);
            $parsedPayload['external_po_number'] = $externalPo;
            $parsedPayload['delivery_date'] = Carbon::parse($validated['delivery_date'])->toDateString();
            $parsedPayload['original_items'] ??= $parsedPayload['items'] ?? [];
            $parsedPayload['input_date'] ??= $locked->inputDate();
            $parsedPayload['order_date'] = $effectiveOrderDate;
            $parsedPayload['submitted_at'] = $submittedAt->toIso8601String();
            $parsedPayload['items'] = $verifiedParsedItems;
            $parsedPayload['verified_items'] = $verifiedMatchedItems;

            $locked->update([
                'external_po_number' => $externalPo,
                'nota_category' => array_key_exists('nota_category', $validated)
                    ? (trim((string) ($validated['nota_category'] ?? '')) !== '' ? trim((string) $validated['nota_category']) : null)
                    : $locked->nota_category,
                'delivery_date' => Carbon::parse($validated['delivery_date'])->toDateString(),
                'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
                'is_duplicate' => $isDuplicate,
                'parsed_payload' => $parsedPayload,
                'status' => 'needs_review',
                'submitted_at' => $submittedAt,
            ]);

            $poLabel = ($parsedPayload['po_number'] ?? null) ?: ($externalPo ?: sprintf('PO-%06d', $locked->id));
            $refSuffix = ($externalPo !== null && $externalPo !== '' && $externalPo !== $poLabel) ? " (Ref. {$externalPo})" : '';
            $deliveryDateLabel = Carbon::parse($validated['delivery_date'])->locale('id')->translatedFormat('d M Y');
            $itemsCount = count($verifiedParsedItems);
            $intakeId = (int) $locked->id;
            $customerId = (int) $customer->id;
            $customerName = (string) $customer->name;
            $targetUrl = route('order-intakes.review', $intakeId, false);

            DB::afterCommit(static function () use ($customerId, $customerName, $poLabel, $refSuffix, $deliveryDateLabel, $itemsCount, $isDuplicate, $actorName, $targetUrl): void {
                $recipients = User::query()
                    ->notArchived()
                    ->whereIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value])
                    ->where('status', UserStatus::Aktif->value)
                    ->get();

                if ($recipients->isEmpty()) {
                    return;
                }

                $duplicateNote = $isDuplicate ? ' (indikasi duplikat)' : '';

                Notification::send($recipients, new WorkflowHandoffNotification([
                    'kind' => 'customer_po_submitted',
                    'title' => "Pesanan (PO) Masuk baru dari {$customerName}",
                    'message' => "PO {$poLabel}{$refSuffix}{$duplicateNote} · kirim {$deliveryDateLabel} · {$itemsCount} baris barang menunggu tinjauan Admin.",
                    'url' => $targetUrl,
                    'customer_id' => $customerId,
                    'order_number' => $poLabel,
                    'actor_name' => $actorName,
                ]));
            });

            return ['submitted' => true, 'is_duplicate' => $isDuplicate];
        });

        if (! $result['submitted']) {
            return redirect()
                ->route('portal.intakes.review', $orderIntake)
                ->with('info', 'PO ini sudah dikirim ke PT MAS dan tidak dapat diubah ulang.');
        }

        $isDuplicate = $result['is_duplicate'];

        return redirect()
            ->route('portal.intakes.review', $orderIntake)
            ->with(
                $isDuplicate ? 'warning' : 'success',
                $isDuplicate
                    ? 'PO berhasil dikirim dengan tanda indikasi duplikat — Admin PT MAS akan memverifikasi agar tidak terjadi pengiriman ganda.'
                    : 'Tabel PO yang sudah Anda crosscheck berhasil dikirim ke Admin PT MAS untuk diproses.',
            );
    }

    public function destroyIntake(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        $customer = $this->requireCustomer($request);
        $result = DB::transaction(function () use ($customer, $orderIntake): array {
            /** @var OrderIntake $locked */
            $locked = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            if ((int) $locked->customer_id !== (int) $customer->id) {
                abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
            }
            if ($locked->status !== 'customer_draft') {
                return ['deleted' => false, 'file_path' => null];
            }

            $filePath = $locked->file_path;
            $locked->delete();

            return ['deleted' => true, 'file_path' => $filePath];
        });

        if (! $result['deleted']) {
            return redirect()
                ->route('portal.intakes.review', $orderIntake)
                ->with('error', 'PO yang sudah dikirim ke PT MAS tidak dapat dihapus.');
        }

        $filePath = $result['file_path'];
        if ($filePath !== null && Storage::disk('local')->exists($filePath)) {
            $stillReferenced = OrderIntake::query()->where('file_path', $filePath)->exists();
            if (! $stillReferenced) {
                Storage::disk('local')->delete($filePath);
            }
        }

        return redirect()
            ->route('portal.orders.create')
            ->with('info', 'Draft PO dibatalkan. Silakan unggah ulang atau masukkan pesanan baru.');
    }

    public function showOrder(Request $request, SupplyOrder $supplyOrder): InertiaResponse
    {
        $customer = $this->requireCustomer($request);
        if ((int) $supplyOrder->customer_id !== (int) $customer->id) {
            abort(403, 'Akses Ditolak: Anda hanya dapat melihat pesanan milik rumah sakit Anda.');
        }

        $supplyOrder->load([
            'items.ingredient:id,name,unit',
            'monthlyInvoice:id,invoice_number,status',
            'intake:id,parsed_payload,created_at',
        ]);
        $finalInvoice = $supplyOrder->monthlyInvoice?->isFinal() ? $supplyOrder->monthlyInvoice : null;
        $draft = $supplyOrder->hasDraftNota();
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        $siblingOrders = $supplyOrder->intake_id !== null
            ? SupplyOrder::query()
                ->where('intake_id', $supplyOrder->intake_id)
                ->where('customer_id', $customer->id)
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
            : [];

        return Inertia::render('CustomerPortal/OrderShow', [
            'revision' => app(OrderRevisionService::class)->view($supplyOrder, false),
            'order' => [
                'id' => $supplyOrder->id,
                'order_number' => $supplyOrder->order_number,
                'nota_number' => $supplyOrder->nota_number,
                'nota_category' => $supplyOrder->nota_category,
                'sibling_orders' => $siblingOrders,
                'customer_name' => $customer->name,
                'external_po_number' => $supplyOrder->external_po_number,
                'source_type' => $supplyOrder->source_type,
                'document_order_date' => $supplyOrder->intake?->documentOrderDate(),
                'input_date' => $supplyOrder->intake?->inputDate() ?? $supplyOrder->created_at?->copy()->timezone($tz)->toDateString(),
                'order_date' => $supplyOrder->order_date->toDateString(),
                'delivery_date' => $supplyOrder->delivery_date->toDateString(),
                'realization_date' => $supplyOrder->delivered_at?->toDateString(),
                'status' => $supplyOrder->status,
                'draft_nota_url' => $draft ? route('supply-orders.draft-nota-pdf', $supplyOrder) : null,
                'total_sell_amount' => $draft ? $supplyOrder->draftNotaTotal() : (float) $supplyOrder->total_sell_amount,
                'monthly_invoice_id' => $finalInvoice?->id,
                'invoice_number' => $finalInvoice?->invoice_number,
                'nota_pdf_url' => ($supplyOrder->status === 'delivered' && $supplyOrder->nota_number)
                    ? route('supply-orders.nota-pdf', $supplyOrder)
                    : null,
                'invoice_pdf_url' => $finalInvoice ? route('monthly-invoices.pdf', $finalInvoice) : null,
                'items' => $supplyOrder->items->map(static fn (SupplyOrderItem $it): array => [
                    'id' => $it->id,
                    'ingredient_id' => $it->ingredient_id,
                    'ingredient_name' => $it->ingredient?->name,
                    'raw_item_name' => $it->raw_item_name,
                    'unit' => $it->unit,
                    'quantity' => (float) $it->quantity,
                    'delivered_quantity' => ! $draft && $it->delivered_quantity !== null ? (float) $it->delivered_quantity : null,
                    'effective_quantity' => $draft ? (float) $it->quantity : $it->effectiveQuantity(),
                    'po_unit_price' => $it->po_unit_price !== null ? (float) $it->po_unit_price : null,
                    'unit_sell_price' => (float) $it->unit_sell_price,
                    'subtotal_sell' => $draft ? $it->orderedSubtotal() : (float) $it->subtotal_sell,
                    'has_price_discrepancy' => (bool) $it->has_price_discrepancy,
                ])->values()->all(),
            ],
        ]);
    }

    public function invoicesIndex(Request $request): InertiaResponse
    {
        $customer = $this->requireCustomer($request);

        $today = today();

        $invoices = MonthlyInvoice::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', MonthlyInvoice::FINAL_STATUSES)
            ->with('customer:id,name,city,payment_term_days')
            ->latest('id')
            ->get()
            ->map(static fn (MonthlyInvoice $inv): array => MonthlyInvoiceController::serializeInvoiceRow($inv, $today, includeNotes: false))
            ->values()
            ->all();

        $rawPhone = trim((string) config('mitra.phone_display', ''));
        $rawEmail = trim((string) config('mitra.email', ''));
        $phone = ($rawPhone !== '' && $rawPhone !== '0812-3456-7890') ? $rawPhone : null;
        $email = ($rawEmail !== '' && ! str_ends_with(strtolower($rawEmail), '.test')) ? $rawEmail : null;

        return Inertia::render('CustomerPortal/InvoicesIndex', [
            'customerName' => $customer->name,
            'invoices' => $invoices,
            'paymentGuide' => [
                'company_name' => (string) config('mitra.name', 'PT MAS Supply'),
                'phone_display' => $phone,
                'email' => $email,
                'hours_label' => ($phone !== null || $email !== null)
                    ? (string) config('mitra.hours_label', '')
                    : null,
            ],
        ]);
    }
}
