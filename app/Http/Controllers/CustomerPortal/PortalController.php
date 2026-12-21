<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MonthlyInvoiceController;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\OrderIntakeParserService;
use App\Services\PtMas\OrderItemMatcherService;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\PricePeriodService;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function dashboard(Request $request): InertiaResponse
    {
        $customer = $this->requireCustomer($request);

        $recentOrders = SupplyOrder::query()
            ->with('items:id,supply_order_id,quantity,unit_sell_price')
            ->where('customer_id', $customer->id)
            ->withCount('items')
            ->with('monthlyInvoice:id,invoice_number,status')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(static function (SupplyOrder $o): array {
                $finalInvoice = $o->monthlyInvoice?->isFinal() ? $o->monthlyInvoice : null;

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'nota_number' => $o->nota_number,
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

        $draftIntakes = OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'customer_draft')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'source_type', 'parser_engine', 'external_po_number', 'delivery_date', 'original_filename', 'parsed_payload', 'created_at'])
            ->map(static fn (OrderIntake $it): array => [
                'id' => $it->id,
                'source_type' => $it->source_type,
                'parser_engine' => $it->parser_engine,
                'external_po_number' => $it->external_po_number ?: ($it->parsed_payload['external_po_number'] ?? $it->parsed_payload['po_number'] ?? sprintf('PO-%06d', $it->id)),
                'delivery_date' => $it->delivery_date?->toDateString(),
                'original_filename' => $it->original_filename,
                'items_count' => count((array) ($it->parsed_payload['items'] ?? [])),
                'created_at' => $it->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $pendingIntakes = OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'needs_review')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'source_type', 'external_po_number', 'delivery_date', 'original_filename', 'parsed_payload', 'created_at'])
            ->map(static fn (OrderIntake $it): array => [
                'id' => $it->id,
                'source_type' => $it->source_type,
                'external_po_number' => $it->external_po_number ?: ($it->parsed_payload['external_po_number'] ?? $it->parsed_payload['po_number'] ?? sprintf('PO-%06d', $it->id)),
                'delivery_date' => $it->delivery_date?->toDateString(),
                'original_filename' => $it->original_filename,
                'created_at' => $it->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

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
                'unpaid_invoices_total' => (float) MonthlyInvoice::query()->where('customer_id', $customer->id)->whereIn('status', MonthlyInvoice::RECEIVABLE_STATUSES)->sum('total_amount'),
            ],
            'recentOrders' => $recentOrders,
            'draftIntakes' => $draftIntakes,
            'pendingIntakes' => $pendingIntakes,
        ]);
    }

    public function catalog(Request $request): InertiaResponse
    {
        $customer = $this->requireCustomer($request);
        $period = now()->format('Y-m');
        $prices = PricePeriodService::pricesOn(today()->toDateString());
        $search = strtolower(trim((string) $request->query('search', '')));
        $category = trim((string) $request->query('category', ''));

        $query = Ingredient::query()->where('is_active', true)->orderBy('name');
        if ($prices !== null) {
            $query->whereIn('id', array_keys($prices));
        }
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
            ->latest('id')
            ->get()
            ->map(static function (SupplyOrder $o) use ($customer): array {
                $finalInvoice = $o->monthlyInvoice?->isFinal() ? $o->monthlyInvoice : null;

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'nota_number' => $o->nota_number,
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

        return Inertia::render('CustomerPortal/OrdersIndex', [
            'customerName' => $customer->name,
            'orders' => $orders,
        ]);
    }

    public function createOrder(Request $request): InertiaResponse
    {
        $prices = PricePeriodService::pricesOn(today()->toDateString());
        $customer = $this->requireCustomer($request);
        $period = now()->format('Y-m');

        $catalog = Ingredient::query()
            ->when($prices !== null, fn ($query) => $query->whereIn('id', array_keys($prices)))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category', 'selling_price'])
            ->map(fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'category' => $i->category,
                'contract_price' => $prices[$i->id]['price'],
            ])
            ->values()
            ->all();

        $lastOrder = SupplyOrder::query()
            ->where('customer_id', $customer->id)
            ->with('items:id,supply_order_id,ingredient_id,quantity,notes')
            ->latest('id')
            ->first();

        $repeatItems = $lastOrder
            ? $lastOrder->items
                ->filter(static fn (SupplyOrderItem $item): bool => $item->ingredient_id !== null)
                ->map(static fn (SupplyOrderItem $item): array => [
                    'ingredient_id' => (int) $item->ingredient_id,
                    'quantity' => (float) $item->quantity,
                    'notes' => $item->notes ?? '',
                ])
                ->values()
                ->all()
            : [];

        $poNumber = $request->session()->remember('portal_po_'.$customer->id, fn (): string => $this->newPoNumber());

        return Inertia::render('CustomerPortal/CreateOrder', [
            'poNumber' => $poNumber,
            'today' => now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString(),
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'city' => $customer->city,
                'preferred_intake_channel' => $customer->preferred_intake_channel ?? 'excel',
            ],
            'catalog' => $catalog,
            'repeatItems' => $repeatItems,
            'apiEndpoint' => url('/api/v1/supply-orders'),
        ]);
    }

    public function storeCatalogOrder(Request $request): RedirectResponse
    {
        $customer = $this->requireCustomer($request);
        $validated = $request->validate([
            'delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => [
                'required',
                Rule::exists('ingredients', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $period = now()->format('Y-m');

        $order = DB::transaction(function () use ($customer, $validated, $actor): SupplyOrder {
            $orderDate = now()->toDateString();
            $pricing = PricePeriodService::quote($orderDate);
            $ids = collect($validated['items'])->pluck('ingredient_id')->unique()->all();
            $ingredients = Ingredient::query()->whereIn('id', $ids)->get()->keyBy('id');

            $order = SupplyOrder::create([
                'order_number' => SupplyOrder::generateOrderNumber(),
                'customer_id' => $customer->id,
                'external_po_number' => $validated['external_po_number'] ?? null,
                'source_type' => 'portal',
                'order_date' => $orderDate ?? now()->toDateString(),
                'delivery_date' => Carbon::parse($validated['delivery_date'])->toDateString(),
                'status' => 'pending',
                'notes' => $validated['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($validated['items'] as $row) {
                /** @var Ingredient $ing */
                $ing = $ingredients->get((int) $row['ingredient_id']);
                $qty = round((float) $row['quantity'], 3);
                $sellPrice = $pricing->price($ing->id, $ing->unit);
                $resolvedCost = $ing->resolvePilotUnitCost();
                $costPrice = $resolvedCost !== null ? round($resolvedCost, 2) : 0.0;
                $costSnapshot = $resolvedCost !== null ? round($resolvedCost, 4) : null;

                SupplyOrderItem::create([
                    'supply_order_id' => $order->id,
                    'price_period_id' => $pricing->id,
                    'ingredient_id' => $ing->id,
                    'raw_item_name' => $ing->name,
                    'unit' => $ing->unit,
                    'quantity' => $qty,
                    'unit_sell_price' => $sellPrice,
                    'unit_cost_price' => $costPrice,
                    'unit_cost_snapshot' => $costSnapshot,
                    'subtotal_sell' => round($qty * $sellPrice, 2),
                    'subtotal_cost' => round($qty * ($costSnapshot ?? 0.0), 2),
                    'is_cost_complete' => $resolvedCost !== null,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                ]);
            }

            $order->recalculateTotals();

            return $order;
        });

        return redirect()
            ->route('portal.orders.show', $order)
            ->with('success', "Pesanan {$order->order_number} berhasil dikirim ke Admin PT MAS.");
    }

    private function newPoNumber(): string
    {
        return 'PO-'.now()->format('Ymd').'-'.Str::upper(Str::random(12));
    }

    public function intakePrices(Request $request): JsonResponse
    {
        $this->requireCustomer($request);
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];

        $quote = PricePeriodService::quote($date);

        return response()->json($quote->prices)->header('X-Price-Source', $quote->fallback ?? 'active')
            ->header('X-Price-Period', $quote->startsOn.' - '.$quote->endsOn);
    }

    public function storeIntakeOrder(Request $request): RedirectResponse
    {
        $customer = $this->requireCustomer($request);
        $validated = $request->validate([
            'source_type' => ['required', 'in:pdf,image,text,excel,csv'],
            'delivery_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'raw_text' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt'],
            'notes' => ['nullable', 'string', 'max:1000'],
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
                ->where('external_po_number', $externalPo)
                ->exists());

        /** @var User $actor */
        $actor = $request->user();
        $parsed['po_number'] = $request->session()->pull('portal_po_'.$customer->id) ?? $this->newPoNumber();
        if (isset($parsed['order_date'])) {
            $parsed['document_order_date'] = $parsed['order_date'];
        }
        unset($parsed['order_date']);
        $deliveryDate = ($validated['delivery_date'] ?? null) ?: ($parsed['delivery_date'] ?? null);

        $intake = OrderIntake::create([
            'customer_id' => $customer->id,
            'uploaded_by' => $actor->id,
            'source_type' => $validated['source_type'],
            'parser_engine' => $parsed['parser_engine'],
            'external_po_number' => $externalPo,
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
            ? 'Dokumen PO tersimpan untuk preview split-screen, namun belum ada baris yang terekstrak otomatis. Lengkapi tabel di sebelah kanan atau aktifkan GEMINI_API_KEY untuk ekstraksi foto/PDF otomatis.'
            : ($isDuplicate
                ? 'Hasil baca PO siap dicek (terdeteksi indikasi PO duplikat). Periksa & revisi tabel di bawah sebelum mengirim ke PT MAS.'
                : 'PO berhasil dibaca menjadi tabel. Silakan crosscheck & revisi bila ada hasil ekstraksi yang kurang tepat sebelum dikirim ke PT MAS.');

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

        $orderDate = $orderIntake->status === 'customer_draft' ? today()->toDateString() : ($orderIntake->parsed_payload['order_date'] ?? $orderIntake->created_at->toDateString());
        $period = substr($orderDate, 0, 7);
        $rawItems = (array) ($orderIntake->parsed_payload['items'] ?? []);

        $contractPrices = PricePeriodService::pricesOn($orderDate);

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

        $savedMatched = $orderIntake->parsed_payload['verified_items'] ?? null;
        if (is_array($savedMatched) && count($savedMatched) > 0) {
            $matchedItems = collect($savedMatched)->map(static function (array $row) use ($ingredientMap, $contractPrices): array {
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== null ? (int) $row['ingredient_id'] : null;
                /** @var Ingredient|null $ing */
                $ing = $ingId !== null ? $ingredientMap->get($ingId) : null;
                $contractPrice = $ing instanceof Ingredient
                    ? (float) ($contractPrices[$ing->id]['price'] ?? 0)
                    : 0.0;
                $poUnitPrice = isset($row['po_unit_price']) ? (float) $row['po_unit_price'] : null;

                return [
                    'raw_name' => (string) ($row['raw_name'] ?? ''),
                    'quantity' => round((float) ($row['quantity'] ?? 0), 3),
                    'unit' => (string) ($row['unit'] ?? ($ing?->unit ?? 'pcs')),
                    'po_unit_price' => $poUnitPrice,
                    'ingredient_id' => $ing?->id,
                    'matched_name' => $ing?->name,
                    'matched_unit' => $ing?->unit,
                    'match_status' => $ing instanceof Ingredient ? 'exact_master' : 'unmatched',
                    'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                    'candidates' => [],
                    'contract_price' => $contractPrice,
                    'price_discrepancy' => $poUnitPrice !== null && $contractPrice > 0 && abs($poUnitPrice - $contractPrice) > 1.0,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? (string) $row['notes'] : null,
                ];
            })->values()->all();
        } else {
            // PENTING: Jangan pernah kirim cost_price (harga beli modal PT MAS) ke Customer!
            $matchedItems = array_map(static function (array $row): array {
                unset($row['cost_price']);

                return $row;
            }, $this->matcher->matchItems($customer->id, $rawItems, $period, $contractPrices));
        }

        return Inertia::render('CustomerPortal/ReviewIntake', [
            'periodPricing' => true,
            'intake' => [
                'id' => $orderIntake->id,
                'po_number' => $orderIntake->parsed_payload['po_number'] ?? sprintf('PO-%06d', $orderIntake->id),
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_city' => $customer->city,
                'source_type' => $orderIntake->source_type,
                'parser_engine' => $orderIntake->parser_engine,
                'external_po_number' => $orderIntake->external_po_number,
                'delivery_date' => $orderIntake->delivery_date?->toDateString() ?? '',
                'order_date' => $orderDate,
                'original_filename' => $orderIntake->original_filename,
                'mime_type' => $orderIntake->mime_type,
                'has_file' => $orderIntake->file_path !== null && Storage::disk('local')->exists($orderIntake->file_path),
                'file_url' => $orderIntake->file_path !== null ? route('order-intakes.file', $orderIntake) : null,
                'is_duplicate' => (bool) $orderIntake->is_duplicate,
                'raw_text' => $orderIntake->raw_text,
                'status' => $orderIntake->status,
                'supply_order_id' => $orderIntake->supply_order_id,
                'warnings' => (array) ($orderIntake->parsed_payload['warnings'] ?? []),
                'notes' => $orderIntake->notes,
            ],
            'matchedItems' => $matchedItems,
            'catalog' => $catalog,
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
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'items.*.unit.required' => 'Lengkapi satuan barang pada baris :position.',
            'items.required' => 'Minimal satu baris barang wajib ada sebelum mengirim PO ke PT MAS.',
            'items.min' => 'Minimal satu baris barang wajib ada sebelum mengirim PO ke PT MAS.',
        ]);

        $contractPrices = PricePeriodService::pricesOn(today()->toDateString());
        $ids = collect($validated['items'])->pluck('ingredient_id')->filter()->unique()->all();
        $ingredients = $ids !== []
            ? Ingredient::query()->whereIn('id', $ids)->get()->keyBy('id')
            : collect();

        $verifiedParsedItems = [];
        $verifiedMatchedItems = [];

        foreach ($validated['items'] as $index => $row) {
            $sourceIndex = array_key_exists('source_index', $row) ? $row['source_index'] : $index;
            $originalPrice = $sourceIndex !== null ? ($originalItems[$sourceIndex]['po_unit_price'] ?? null) : null;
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
            $itemNotes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

            $verifiedParsedItems[] = [
                'raw_name' => $rawName,
                'quantity' => $qty,
                'unit' => $unit,
                'po_unit_price' => $poUnitPrice,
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
                'notes' => $itemNotes,
            ];
        }

        $externalPo = $orderIntake->external_po_number;

        $isDuplicate = OrderIntake::query()
            ->where('customer_id', $customer->id)
            ->where('id', '!=', $orderIntake->id)
            ->where('status', '!=', 'customer_draft')
            ->where(function ($q) use ($orderIntake, $externalPo): void {
                $q->where('file_hash', $orderIntake->file_hash);
                if ($externalPo !== null) {
                    $q->orWhere('external_po_number', $externalPo);
                }
            })
            ->exists()
            || ($externalPo !== null && SupplyOrder::query()
                ->where('customer_id', $customer->id)
                ->where('external_po_number', $externalPo)
                ->exists());

        $parsedPayload = (array) ($orderIntake->parsed_payload ?? []);
        $parsedPayload['external_po_number'] = $externalPo;
        $parsedPayload['delivery_date'] = Carbon::parse($validated['delivery_date'])->toDateString();
        $parsedPayload['original_items'] ??= $parsedPayload['items'] ?? [];
        $parsedPayload['order_date'] = today()->toDateString();
        $parsedPayload['items'] = $verifiedParsedItems;
        $parsedPayload['verified_items'] = $verifiedMatchedItems;

        $orderIntake->update([
            'external_po_number' => $externalPo,
            'delivery_date' => Carbon::parse($validated['delivery_date'])->toDateString(),
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
            'is_duplicate' => $isDuplicate,
            'parsed_payload' => $parsedPayload,
            'status' => 'needs_review',
        ]);

        return redirect()
            ->route('portal.dashboard')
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
        if ((int) $orderIntake->customer_id !== (int) $customer->id) {
            abort(403, 'Akses Ditolak: Draft PO ini milik rumah sakit lain.');
        }

        if ($orderIntake->status !== 'customer_draft') {
            return redirect()
                ->route('portal.intakes.review', $orderIntake)
                ->with('error', 'PO yang sudah dikirim ke PT MAS tidak dapat dihapus.');
        }

        $filePath = $orderIntake->file_path;
        $orderIntake->delete();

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

        $supplyOrder->load(['items.ingredient:id,name,unit', 'monthlyInvoice:id,invoice_number,status']);
        $finalInvoice = $supplyOrder->monthlyInvoice?->isFinal() ? $supplyOrder->monthlyInvoice : null;
        $draft = $supplyOrder->hasDraftNota();

        return Inertia::render('CustomerPortal/OrderShow', [
            'revision' => app(OrderRevisionService::class)->view($supplyOrder, false),
            'order' => [
                'id' => $supplyOrder->id,
                'order_number' => $supplyOrder->order_number,
                'nota_number' => $supplyOrder->nota_number,
                'customer_name' => $customer->name,
                'external_po_number' => $supplyOrder->external_po_number,
                'source_type' => $supplyOrder->source_type,
                'order_date' => $supplyOrder->order_date->toDateString(),
                'delivery_date' => $supplyOrder->delivery_date->toDateString(),
                'status' => $supplyOrder->status,
                'draft_nota_url' => $draft ? route('supply-orders.draft-nota-pdf', $supplyOrder) : null,
                'total_sell_amount' => $draft ? $supplyOrder->draftNotaTotal() : (float) $supplyOrder->total_sell_amount,
                'notes' => $supplyOrder->notes,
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
                    'notes' => $it->notes,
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
