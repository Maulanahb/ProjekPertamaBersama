<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveOrderIntakeDraftRequest;
use App\Http\Requests\StoreIngredientRequest;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\GeminiOrderParser;
use App\Services\PtMas\OrderIntakeApprovalService;
use App\Services\PtMas\OrderIntakeParserService;
use App\Services\PtMas\OrderItemMatcherService;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderIntakeController extends Controller
{
    public function __construct(
        private readonly OrderIntakeParserService $parser,
        private readonly OrderItemMatcherService $matcher,
        private readonly OrderIntakeApprovalService $approvalService,
    ) {}

    private function demoPresetsEnabled(): bool
    {
        return ! app()->isProduction() && (bool) config('services.ptmas.demo_presets_enabled', false);
    }

    public function index(Request $request): InertiaResponse
    {
        $status = (string) $request->query('status', 'needs_review');
        $overdue = $request->boolean('overdue');
        $search = trim((string) $request->query('search', ''));
        $rawCustomerId = $request->query('customer_id');
        $customerId = (is_string($rawCustomerId) || is_int($rawCustomerId)) && ctype_digit((string) $rawCustomerId)
            ? (int) $rawCustomerId
            : null;
        $rawSort = (string) $request->query('sort', '');
        $defaultSort = $overdue ? 'delivery_date' : 'latest';
        $sort = in_array($rawSort, ['latest', 'delivery_date', 'customer', 'status'], true) ? $rawSort : $defaultSort;
        $rawDir = strtolower((string) $request->query('dir', ''));
        $defaultDir = ($sort === 'customer' || ($overdue && $sort === 'delivery_date')) ? 'asc' : 'desc';
        $dir = in_array($rawDir, ['asc', 'desc'], true) ? $rawDir : $defaultDir;
        $rawView = $request->query('view');
        $rawPage = $request->query('page');
        $hasLegacyPage = $rawView === null
            && (is_string($rawPage) || is_int($rawPage))
            && ctype_digit((string) $rawPage)
            && (int) $rawPage > 1;
        $view = ($rawView === 'all' || $hasLegacyPage) ? 'all' : 'preview';

        $query = OrderIntake::query()
            ->where('order_intakes.status', '!=', 'customer_draft')
            ->with([
                'customer:id,name,city,preferred_intake_channel',
                'uploader:id,name',
                'reviewer:id,name',
                'approver:id,name',
                'supplyOrder:id,order_number,nota_number,confirmed_by,confirmed_at',
                'supplyOrder.confirmer:id,name',
            ])
            ->withCount('supplyOrders');

        if ($status !== '' && $status !== 'all' && in_array($status, ['needs_review', 'approved', 'rejected'], true)) {
            $query->where('order_intakes.status', $status);
        }

        if ($overdue) {
            $todayTz = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
            $query->whereNotNull('order_intakes.delivery_date')
                ->whereDate('order_intakes.delivery_date', '<', $todayTz);
        }

        if ($customerId !== null) {
            $query->where('order_intakes.customer_id', $customerId);
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = "%{$search}%";
            $query->where(static function ($sub) use ($search, $like, $pattern): void {
                $sub->where('order_intakes.external_po_number', $like, $pattern)
                    ->orWhere('order_intakes.original_filename', $like, $pattern)
                    ->orWhere('order_intakes.nota_category', $like, $pattern)
                    ->orWhere('order_intakes.parsed_payload->po_number', $like, $pattern)
                    ->orWhereHas('customer', static function ($cq) use ($like, $pattern): void {
                        $cq->where('name', $like, $pattern)
                            ->orWhere('city', $like, $pattern)
                            ->orWhere('nota_code', $like, $pattern);
                    })
                    ->orWhereHas('supplyOrder', static function ($sq) use ($like, $pattern): void {
                        $sq->where('order_number', $like, $pattern)
                            ->orWhere('nota_number', $like, $pattern);
                    });

                if (ctype_digit($search)) {
                    $sub->orWhere('order_intakes.id', (int) $search);
                }
            });
        }

        if ($sort === 'delivery_date') {
            $query->orderByRaw('CASE WHEN order_intakes.delivery_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('order_intakes.delivery_date', $dir)
                ->orderBy('order_intakes.id', $dir);
        } elseif ($sort === 'customer') {
            $query->orderBy(
                Customer::query()->select('name')->whereColumn('customers.id', 'order_intakes.customer_id')->limit(1),
                $dir,
            )->orderBy('order_intakes.id', 'desc');
        } elseif ($sort === 'status') {
            $query->orderBy('order_intakes.status', $dir)->orderBy('order_intakes.id', 'desc');
        } else {
            $query->orderBy('order_intakes.id', $dir);
        }

        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        $paginator = $query->paginate($view === 'all' ? 25 : 5)->withQueryString();
        if ($view === 'all') {
            $paginator->appends(['view' => 'all']);
        }
        $paginator = $paginator->through(static function (OrderIntake $intake) use ($tz): array {
            $hasReviewDraft = $intake->hasReviewDraft();
            $draft = $intake->status === 'needs_review' && $hasReviewDraft ? $intake->review_draft : null;
            $itemsCount = is_array($draft) && array_key_exists('items', $draft)
                ? count((array) $draft['items'])
                : count((array) ($intake->parsed_payload['items'] ?? []));
            $draftExternalPo = is_array($draft) && array_key_exists('external_po_number', $draft)
                ? $draft['external_po_number']
                : null;
            $draftNotaCategory = is_array($draft) && array_key_exists('nota_category', $draft)
                ? $draft['nota_category']
                : null;
            $draftDeliveryDate = is_array($draft) && array_key_exists('delivery_date', $draft)
                ? $draft['delivery_date']
                : null;
            $approvedByName = $intake->status === 'approved'
                ? ($intake->approver?->name ?? $intake->supplyOrder?->confirmer?->name)
                : null;
            $approvedAt = $intake->status === 'approved'
                ? ($intake->approved_at ?? $intake->supplyOrder?->confirmed_at)
                : null;

            return [
                'id' => $intake->id,
                'customer_id' => $intake->customer_id,
                'customer_name' => $intake->customer?->name ?? '-',
                'customer_city' => $intake->customer?->city,
                'source_type' => $intake->source_type,
                'parser_engine' => $intake->parser_engine,
                'po_number' => $intake->parsed_payload['po_number'] ?? $intake->supplyOrder?->order_number,
                'external_po_number' => is_array($draft)
                    ? ($draftExternalPo ?: $intake->external_po_number)
                    : $intake->external_po_number,
                'nota_category' => is_array($draft)
                    ? ($draftNotaCategory ?: null)
                    : $intake->nota_category,
                'document_order_date' => $intake->documentOrderDate(),
                'input_date' => $intake->inputDate(),
                'order_date' => $intake->effectiveOrderDate(),
                'delivery_date' => is_array($draft)
                    ? ($draftDeliveryDate ?: null)
                    : $intake->delivery_date?->toDateString(),
                'original_filename' => $intake->original_filename,
                'is_duplicate' => (bool) $intake->is_duplicate,
                'items_count' => $itemsCount,
                'status' => $intake->status,
                'review_version' => $intake->reviewVersion(),
                'has_review_draft' => $hasReviewDraft,
                'supply_order_id' => $intake->supply_order_id,
                'split_orders_count' => (int) $intake->supply_orders_count,
                'order_number' => $intake->supplyOrder?->order_number,
                'nota_number' => $intake->supplyOrder?->nota_number,
                'uploader_name' => $intake->uploader?->name ?? 'Sistem',
                'reviewer_name' => $intake->reviewer?->name,
                'reviewed_at' => $intake->reviewed_at?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i'),
                'approver_name' => $approvedByName,
                'approved_at' => $approvedAt?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i'),
                'created_at' => $intake->created_at?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i'),
            ];
        });

        $paginatorArray = $paginator->toArray();

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'nota_code', 'nota_categories', 'preferred_intake_channel']);

        return Inertia::render('OrderIntakes/Index', [
            'today' => today()->toDateString(),
            'intakes' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'first_page_url' => $paginatorArray['first_page_url'],
                'last_page_url' => $paginatorArray['last_page_url'],
                'next_page_url' => $paginator->nextPageUrl(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'path' => $paginator->path(),
                'links' => $paginatorArray['links'],
            ],
            'customers' => $customers,
            'geminiEnabled' => GeminiOrderParser::isConfigured(),
            'demoPresetsEnabled' => $this->demoPresetsEnabled(),
            'filters' => [
                'status' => $status,
                'overdue' => $overdue,
                'search' => $search,
                'customer_id' => $customerId !== null ? (string) $customerId : '',
                'sort' => $sort,
                'dir' => $dir,
                'view' => $view,
            ],
            'stats' => [
                'needs_review' => OrderIntake::query()->where('status', 'needs_review')->count(),
                'approved' => OrderIntake::query()->where('status', 'approved')->count(),
                'rejected' => OrderIntake::query()->where('status', 'rejected')->count(),
                'active_orders' => SupplyOrder::query()->whereIn('status', ['pending', 'confirmed', 'preparing'])->count(),
                'delivered_orders' => SupplyOrder::query()->where('status', 'delivered')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id,is_active,1'],
            'source_type' => ['required', 'in:pdf,image,text,excel,csv,manual'],
            'document_order_date' => array_filter([
                'nullable',
                'date_format:Y-m-d',
                $request->filled('delivery_date') ? 'before_or_equal:delivery_date' : null,
            ]),
            'delivery_date' => ['nullable', 'date'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'nota_category' => ['nullable', 'string', 'max:40'],
            'raw_text' => ['nullable', 'string', 'max:20000'],
            'file' => ['bail', 'nullable', 'file', 'min:0.001', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'customer_id.required' => 'Rumah sakit pengirim PO wajib dipilih.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
            'file.min' => 'Berkas PO kosong.',
            'file.mimes' => 'Format berkas PO tidak didukung.',
            'document_order_date.before_or_equal' => 'Tanggal dokumen PO tidak boleh melebihi tanggal pengiriman.',
        ]);

        if ($validated['source_type'] !== 'manual' && ! $request->hasFile('file') && trim((string) ($validated['raw_text'] ?? '')) === '') {
            return back()->withErrors(['raw_text' => 'Unggah berkas PO atau tempel teks pesanan WhatsApp terlebih dahulu.']);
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

        $fileHash = $validated['source_type'] === 'manual' ? hash('sha256', (string) Str::uuid()) : $this->parser->computeHash($absolutePath, $validated['raw_text'] ?? null);
        $externalPo = ($validated['external_po_number'] ?? null) ?: $parsed['external_po_number'];

        $isDuplicate = $this->isDuplicate((int) $validated['customer_id'], $fileHash, $externalPo);

        /** @var User $actor */
        $actor = $request->user();

        $docDate = OrderIntake::resolveIncomingDocumentDate($validated['document_order_date'] ?? null, $parsed);
        $inputDate = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $parsed['document_order_date'] = $docDate;
        $parsed['input_date'] = $inputDate;
        $parsed['order_date'] = $docDate ?? $inputDate;
        $parsed['po_number'] = OrderIntake::poNumber(Customer::findOrFail($validated['customer_id']), true);
        $intake = OrderIntake::create([
            'customer_id' => (int) $validated['customer_id'],
            'uploaded_by' => $actor->id,
            'source_type' => $validated['source_type'],
            'parser_engine' => $parsed['parser_engine'],
            'external_po_number' => $externalPo,
            'nota_category' => isset($validated['nota_category']) && trim((string) $validated['nota_category']) !== ''
                ? trim((string) $validated['nota_category'])
                : null,
            'delivery_date' => $validated['delivery_date'] ?? null,
            'original_filename' => $originalFilename,
            'mime_type' => $mimeType,
            'file_path' => $storedPath,
            'file_hash' => $fileHash,
            'is_duplicate' => $isDuplicate,
            'raw_text' => $validated['raw_text'] ?? null,
            'parsed_payload' => $parsed,
            'status' => 'needs_review',
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()
            ->route('order-intakes.review', $intake)
            ->with(
                $isDuplicate ? 'warning' : 'success',
                $isDuplicate
                    ? 'Peringatan duplikat: Berkas atau nomor PO yang sama pernah masuk sebelumnya. Harap periksa sebelum menyetujui.'
                    : 'PO berhasil diekstrak ke layar verifikasi.',
            );
    }

    /**
     * Memuat 1 dari 4 preset contoh nyata (PDF Pasuruan, Foto Malang, WA Kepanjen, Excel Bali) agar demo Selasa aman walau offline.
     */
    public function demoPreset(Request $request): RedirectResponse
    {
        abort_unless($this->demoPresetsEnabled(), 403, 'Simulasi demo dinonaktifkan pada lingkungan ini.');

        $validated = $request->validate([
            'preset' => ['required', 'in:pdf_pasuruan,image_malang,text_kepanjen,excel_bali'],
        ]);

        $ym = now()->format('Y/m');
        $presets = [
            'pdf_pasuruan' => [
                'city' => 'Pasuruan',
                'source_type' => 'pdf',
                'po' => "PO/RSB/{$ym}/".random_int(100, 999),
                'filename' => 'SIMRS-PO-RSUD-Bangil-Pasuruan.pdf',
                'raw_text' => "SURAT PESANAN BAHAN MAKANAN (SIMRS PDF)\nRSUD Bangil Pasuruan\nTanggal Kirim: ".now()->addDay()->toDateString()."\n1. Ayam Dada/Paha — 30 kg @ Rp 42.500\n2. Ikan Gurami Fillet — 15 kg @ Rp 44.000 (harga lama)\n3. Sawi Hijau — 10 kg @ Rp 16.500 (harga lama)\n4. Bawang Merah — 7,5 kg\n5. Brokoli — 12 kg",
                'items' => [
                    ['raw_name' => 'Ayam Dada/Paha', 'quantity' => 30.0, 'unit' => 'kg', 'po_unit_price' => 42500.0, 'notes' => 'potong 8'],
                    ['raw_name' => 'Ikan Gurami Fillet', 'quantity' => 15.0, 'unit' => 'kg', 'po_unit_price' => 44000.0, 'notes' => 'PO masih harga lama'],
                    ['raw_name' => 'Sawi Hijau', 'quantity' => 10.0, 'unit' => 'kg', 'po_unit_price' => 16500.0, 'notes' => 'PO masih harga lama'],
                    ['raw_name' => 'Bawang Merah', 'quantity' => 7.5, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                    ['raw_name' => 'Brokoli', 'quantity' => 12.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => 'segar'],
                ],
            ],
            'image_malang' => [
                'city' => 'Malang',
                'source_type' => 'image',
                'po' => "PO/RSSA/{$ym}/".random_int(100, 999),
                'filename' => 'foto-nota-gizi-rs-malang.jpg',
                'raw_text' => "[Hasil Ekstraksi Vision dari Foto Catatan Dapur RS Malang]\n- Ayam Fillet Dada 25 kg\n- Selada Keriting 12 ikat\n- Bayam 30 ikat\n- Parsley 3 ikat\n- Bawang Putih 6,5 kg",
                'items' => [
                    ['raw_name' => 'Ayam Fillet Dada', 'quantity' => 25.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => 'tanpa kulit'],
                    ['raw_name' => 'Selada Keriting', 'quantity' => 12.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => 'auto match alias ikat'],
                    ['raw_name' => 'Bayam', 'quantity' => 30.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => null],
                    ['raw_name' => 'Parsley', 'quantity' => 3.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => 'perlu pilih kecil/besar'],
                    ['raw_name' => 'Bawang Putih', 'quantity' => 6.5, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                ],
            ],
            'text_kepanjen' => [
                'city' => 'Kepanjen',
                'source_type' => 'text',
                'po' => "PO/RSWH/{$ym}/".random_int(100, 999),
                'filename' => null,
                'raw_text' => "Halo Pak Iwan, order RS Wava Husada Kepanjen kirim besok pagi:\n- ayam dada 18 kg\n- brambang merah 4,5 kg\n- buncis baby 6 kg\n- tahu / tempe request khusus 15 pack\n- bayam 20 ikat",
                'items' => [
                    ['raw_name' => 'ayam dada', 'quantity' => 18.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                    ['raw_name' => 'Brambang Merah', 'quantity' => 4.5, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                    ['raw_name' => 'buncis baby', 'quantity' => 6.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                    ['raw_name' => 'tempe organik khusus', 'quantity' => 15.0, 'unit' => 'pack', 'po_unit_price' => null, 'notes' => 'contoh item non-katalog'],
                    ['raw_name' => 'bayam', 'quantity' => 20.0, 'unit' => 'ikat', 'po_unit_price' => null, 'notes' => null],
                ],
            ],
            'excel_bali' => [
                'city' => 'Denpasar',
                'source_type' => 'excel',
                'po' => "PO/RSKI/{$ym}/".random_int(100, 999),
                'filename' => 'Rekap-Order-RS-Kasih-Ibu-Bali.xlsx',
                'raw_text' => "Sheet: ORDER_MINGGU_3 (RS Kasih Ibu Denpasar Bali)\nAyam Dada/Paha | 45 | kg\nGurami Filet | 20 | kg\nJagung manis frozen 1kg GF | 15 | kg\nKeju cheddar | 4 | kg",
                'items' => [
                    ['raw_name' => 'ayam dada/paha', 'quantity' => 45.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => 'harga kontrak khusus Bali'],
                    ['raw_name' => 'gurami filet', 'quantity' => 20.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => 'harga kontrak khusus Bali'],
                    ['raw_name' => 'Jagung manis frozen 1kg GF', 'quantity' => 15.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => 'cold-chain'],
                    ['raw_name' => 'keju cheddar', 'quantity' => 4.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
                ],
            ],
        ];

        $cfg = $presets[$validated['preset']];
        $customer = Customer::query()
            ->where('is_active', true)
            ->where('city', $cfg['city'])
            ->first();

        if (! $customer) {
            return redirect()
                ->route('order-intakes.index')
                ->with('error', "Rumah sakit demo aktif untuk kota {$cfg['city']} belum tersedia.");
        }

        /** @var User $actor */
        $actor = $request->user();

        $intake = OrderIntake::create([
            'customer_id' => $customer->id,
            'uploaded_by' => $actor->id,
            'source_type' => $cfg['source_type'],
            'parser_engine' => $cfg['source_type'] === 'excel' ? 'local_spreadsheet' : 'demo_preset_ai',
            'external_po_number' => $cfg['po'],
            'delivery_date' => now()->addDay()->toDateString(),
            'original_filename' => $cfg['filename'],
            'file_hash' => hash('sha256', $cfg['po'].microtime(true)),
            'raw_text' => $cfg['raw_text'],
            'parsed_payload' => [
                'external_po_number' => $cfg['po'],
                'po_number' => OrderIntake::poNumber($customer, true),
                'document_order_date' => null,
                'input_date' => now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString(),
                'order_date' => now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString(),
                'delivery_date' => now()->addDay()->toDateString(),
                'items' => $cfg['items'],
                'warnings' => [],
            ],
            'status' => 'needs_review',
            'notes' => 'Simulasi contoh PO '.$customer->name,
        ]);

        return redirect()
            ->route('order-intakes.review', $intake)
            ->with('success', "Contoh PO {$customer->name} ({$cfg['source_type']}) siap diverifikasi.");
    }

    private function isDuplicate(int $customerId, string $fileHash, ?string $externalPo, ?int $exceptId = null): bool
    {
        return OrderIntake::query()
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where('customer_id', $customerId)
            ->where('status', '!=', 'customer_draft')
            ->where(function ($q) use ($fileHash, $externalPo): void {
                $q->where('file_hash', $fileHash);
                if ($externalPo !== null && $externalPo !== '') {
                    $q->orWhere('external_po_number', $externalPo);
                }
            })
            ->exists()
            || ($externalPo !== null && $externalPo !== '' && SupplyOrder::query()
                ->where('customer_id', $customerId)
                ->where('external_po_number', $externalPo)
                ->exists());
    }

    /**
     * Ekstrak hanya parameter filter/paginasi antrean PO yang diizinkan untuk propagasi tautan kembali.
     *
     * @return array<string, int|string>
     */
    private function extractQueueQuery(Request $request): array
    {
        $params = [];
        $status = $request->query('status');
        if (is_string($status) && in_array($status, ['all', 'needs_review', 'approved', 'rejected'], true)) {
            $params['status'] = $status;
        }

        if ($request->boolean('overdue')) {
            $params['overdue'] = 1;
        }

        $search = $request->query('search');
        if (is_string($search)) {
            $trimmed = trim($search);
            if ($trimmed !== '') {
                $params['search'] = mb_substr($trimmed, 0, 120);
            }
        }

        $customerId = $request->query('customer_id');
        if ((is_string($customerId) || is_int($customerId)) && ctype_digit((string) $customerId) && (int) $customerId > 0) {
            $params['customer_id'] = (int) $customerId;
        }

        $sort = $request->query('sort');
        $validSort = is_string($sort) && in_array($sort, ['latest', 'delivery_date', 'customer', 'status'], true)
            ? $sort
            : null;
        $rawDir = $request->query('dir');
        $validDir = is_string($rawDir) && in_array(strtolower($rawDir), ['asc', 'desc'], true)
            ? strtolower($rawDir)
            : null;

        if ($validSort !== null && ($validSort !== 'latest' || ($validDir !== null && $validDir !== 'desc'))) {
            $params['sort'] = $validSort;
        }

        $defaultDir = ($validSort ?? 'latest') === 'customer' ? 'asc' : 'desc';
        if ($validDir !== null && ($validDir !== $defaultDir || isset($params['sort']))) {
            $params['dir'] = $validDir;
        }

        $rawPage = $request->query('page');
        if ((is_string($rawPage) || is_int($rawPage)) && ctype_digit((string) $rawPage) && (int) $rawPage > 1) {
            $params['page'] = (int) $rawPage;
        }

        if ($request->query('view') === 'all') {
            $params['view'] = 'all';
        }

        return $params;
    }

    public function addIngredient(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        if (isset($orderIntake->parsed_payload['po_number'])) {
            $previewDate = OrderIntake::validIsoDate($request->input('corrected_order_date'));
            $request->merge(['order_date' => $previewDate ?? $this->orderDate($orderIntake)]);
        }
        $rules = (new StoreIngredientRequest)->rules();
        $data = $request->validate([
            'name' => $rules['name'], 'unit' => $rules['unit'], 'category' => $rules['category'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'selling_price' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
        ]);

        DB::transaction(function () use ($orderIntake, $data): void {
            $draft = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            abort_unless($draft->status === 'needs_review', 409);
            $period = PricePeriodService::forDate($data['order_date'], (int) $draft->customer_id);
            $item = Ingredient::create(array_intersect_key($data, array_flip(['name', 'category', 'unit'])) + [
                'current_stock' => 0, 'minimum_stock' => 0, 'standard_price' => 0, 'is_active' => true,
                'selling_price' => 0,
            ]);
            if ($period) {
                $record = DB::table('price_periods')->where('id', $period->id)->lockForUpdate()->first();
                $prices = json_decode($record->prices, true, 512, JSON_THROW_ON_ERROR);
                $prices[$item->id] = ['name' => $item->name, 'unit' => $item->unit, 'price' => (float) $data['selling_price']];
                DB::table('price_periods')->where('id', $period->id)->update([
                    'prices' => json_encode($prices, JSON_THROW_ON_ERROR), 'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('order-intakes.review', ['orderIntake' => $orderIntake, ...$this->extractQueueQuery($request)]);
    }

    public function fillWithGemini(Request $request, OrderIntake $orderIntake, GeminiOrderParser $gemini): RedirectResponse
    {
        abort_if($orderIntake->status !== 'needs_review' || $orderIntake->source_type !== 'manual', 409);
        $validated = $request->validate([
            'raw_text' => ['required', 'string', 'max:20000'],
            'review_version' => ['nullable', 'integer', 'min:1'],
        ]);
        $text = $validated['raw_text'];
        $expectedVersion = isset($validated['review_version']) ? (int) $validated['review_version'] : null;

        if ($expectedVersion !== null || $orderIntake->hasReviewDraft()) {
            $this->approvalService->assertReviewVersionMatches($orderIntake, $expectedVersion);
        }

        $parsed = $gemini->parse('text', null, $text, null);
        if (empty($parsed['items'])) {
            return back()->withErrors(['raw_text' => 'Pembaca otomatis belum berhasil membaca barang. Periksa pesan, coba lagi atau lanjutkan input manual.']);
        }

        DB::transaction(function () use ($orderIntake, $parsed, $text, $expectedVersion): void {
            $draft = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            abort_if($draft->status !== 'needs_review' || $draft->source_type !== 'manual', 409);
            if ($expectedVersion !== null || $draft->hasReviewDraft()) {
                $this->approvalService->assertReviewVersionMatches($draft, $expectedVersion);
            }
            $hash = $this->parser->computeHash(null, $text);
            $number = $draft->external_po_number ?: Str::limit($parsed['external_po_number'] ?? '', 120, '');

            $existingPayload = is_array($draft->parsed_payload) ? $draft->parsed_payload : [];
            $existingDocDate = $draft->documentOrderDate();
            $parsedWarnings = array_values((array) ($parsed['warnings'] ?? []));
            $rawParsedDate = $parsed['order_date'] ?? null;
            $validParsedDocDate = OrderIntake::validIsoDate($rawParsedDate);

            if (is_string($rawParsedDate) && trim($rawParsedDate) !== '' && $validParsedDocDate === null) {
                $parsedWarnings[] = 'Tanggal dokumen PO yang terbaca otomatis tidak valid sehingga diabaikan.';
            }

            if ($existingDocDate !== null && $validParsedDocDate !== null && $existingDocDate !== $validParsedDocDate) {
                $parsedWarnings[] = "Tanggal dokumen PO sebelumnya ({$existingDocDate}) dipertahankan; hasil pembacaan otomatis menunjukkan {$validParsedDocDate}.";
            }

            $nextDocDate = $existingDocDate ?? $validParsedDocDate;
            $inputDate = $draft->inputDate();
            $hasCorrection = ! empty($existingPayload['order_date_corrected_at']);
            $nextEffectiveOrderDate = $hasCorrection
                ? (OrderIntake::validIsoDate($existingPayload['order_date'] ?? null) ?? $nextDocDate ?? $inputDate)
                : ($nextDocDate ?? $inputDate);

            $mergedPayload = array_replace($existingPayload, $parsed, [
                'po_number' => $existingPayload['po_number'] ?? null,
                'document_order_date' => $nextDocDate,
                'input_date' => $inputDate,
                'order_date' => $nextEffectiveOrderDate,
                'warnings' => array_values(array_unique(array_merge(
                    (array) ($existingPayload['warnings'] ?? []),
                    $parsedWarnings,
                ))),
            ]);

            $nextReviewDraft = $draft->review_draft;
            if (is_array($nextReviewDraft) && array_key_exists('items', $nextReviewDraft)) {
                $existingDraftItems = is_array($nextReviewDraft['items']) ? $nextReviewDraft['items'] : [];
                $appendedItems = array_map(static fn (array $item): array => [
                    'raw_name' => trim((string) ($item['raw_name'] ?? '')),
                    'ingredient_id' => null,
                    'unit' => trim((string) ($item['unit'] ?? '')),
                    'quantity' => isset($item['quantity']) && is_numeric($item['quantity']) ? round((float) $item['quantity'], 3) : null,
                    'po_unit_price' => isset($item['po_unit_price']) && is_numeric($item['po_unit_price']) ? round((float) $item['po_unit_price'], 2) : null,
                    'nota_category' => null,
                    'notes' => isset($item['notes']) && trim((string) $item['notes']) !== '' ? trim((string) $item['notes']) : null,
                ], (array) ($parsed['items'] ?? []));
                $nextReviewDraft['items'] = array_values(array_merge($existingDraftItems, $appendedItems));
            }

            $draft->update([
                'source_type' => 'text', 'raw_text' => $text, 'file_hash' => $hash,
                'parser_engine' => $parsed['parser_engine'], 'parsed_payload' => $mergedPayload,
                'review_draft' => $nextReviewDraft,
                'review_version' => $draft->reviewVersion() + 1,
                'external_po_number' => $number ?: null, 'delivery_date' => $draft->delivery_date,
                'is_duplicate' => $this->isDuplicate($draft->customer_id, $hash, $number, $draft->id),
            ]);
        });

        return redirect()->route('order-intakes.review', ['orderIntake' => $orderIntake, ...$this->extractQueueQuery($request)]);
    }

    public function saveDraft(SaveOrderIntakeDraftRequest $request, OrderIntake $orderIntake): RedirectResponse
    {
        if ($orderIntake->status === 'customer_draft') {
            abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
        }

        /** @var User $actor */
        $actor = $request->user();
        $saved = $this->approvalService->saveReviewDraft($orderIntake, $request->validated(), $actor);

        return redirect()
            ->route('order-intakes.index', $this->extractQueueQuery($request))
            ->with('success', "Draf tinjauan PO tersimpan (v{$saved->reviewVersion()}). PO belum disetujui dan stok belum berubah.");
    }

    private function orderDate(OrderIntake $intake): string
    {
        return $intake->effectiveOrderDate();
    }

    public function review(Request $request, OrderIntake $orderIntake): InertiaResponse
    {
        if ($orderIntake->status === 'customer_draft') {
            abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
        }

        $orderIntake->load([
            'customer:id,name,city,nota_code,nota_categories,payment_term_days',
            'uploader:id,name',
            'reviewer:id,name',
            'approver:id,name',
            'supplyOrder:id,order_number,nota_number,nota_category,order_date,confirmed_by,confirmed_at',
            'supplyOrder.confirmer:id,name',
            'supplyOrders' => static fn ($q) => $q->orderBy('id')->select(['id', 'intake_id', 'order_number', 'nota_number', 'nota_category', 'status', 'total_sell_amount', 'order_date']),
            'supplyOrders.items' => static fn ($q) => $q->orderBy('id')->select(['id', 'supply_order_id', 'price_period_id', 'raw_item_name', 'ingredient_id', 'quantity', 'unit', 'po_unit_price', 'unit_sell_price', 'notes']),
        ]);
        $rawItems = (array) ($orderIntake->parsed_payload['items'] ?? []);
        $orderDate = $this->orderDate($orderIntake);
        $hasReviewDraft = $orderIntake->hasReviewDraft();
        $activeReviewDraft = $orderIntake->status === 'needs_review' && $hasReviewDraft
            ? $orderIntake->review_draft
            : null;
        $draftCorrectedDate = is_array($activeReviewDraft)
            ? OrderIntake::validIsoDate($activeReviewDraft['corrected_order_date'] ?? null)
            : null;
        $previewOrderDate = $draftCorrectedDate ?? $orderDate;
        $period = $previewOrderDate ? substr($previewOrderDate, 0, 7) : now()->format('Y-m');

        $approvedOrders = $orderIntake->status === 'approved' ? $orderIntake->supplyOrders : collect();
        $approvedOrder = $orderIntake->status === 'approved' ? ($approvedOrders->first() ?? $orderIntake->supplyOrder) : null;
        $approvedPricePeriod = null;
        if ($approvedOrder) {
            $sourceOrdersForPeriod = $approvedOrders->isNotEmpty() ? $approvedOrders : collect([$approvedOrder]);
            $periodId = $sourceOrdersForPeriod->flatMap(static fn (SupplyOrder $so) => $so->items->pluck('price_period_id'))->filter()->first();
            if ($periodId !== null) {
                $periodRow = DB::table('price_periods')->where('id', $periodId)->first(['id', 'customer_id', 'starts_on', 'ends_on']);
                if ($periodRow) {
                    $approvedPricePeriod = [
                        'id' => (int) $periodRow->id,
                        'starts_on' => (string) $periodRow->starts_on,
                        'ends_on' => (string) $periodRow->ends_on,
                        'scope' => $periodRow->customer_id !== null ? 'customer' : 'global',
                    ];
                }
            }
        }
        $prices = $previewOrderDate && ! $approvedOrder ? PricePeriodService::pricesOn($previewOrderDate, (int) $orderIntake->customer_id) : [];
        $savedMatched = $orderIntake->parsed_payload['verified_items'] ?? null;
        $usingReviewDraftItems = ! $approvedOrder && is_array($activeReviewDraft) && array_key_exists('items', $activeReviewDraft);
        if ($approvedOrder) {
            $sourceOrders = $approvedOrders->isNotEmpty() ? $approvedOrders : collect([$approvedOrder]);
            $savedMatched = $sourceOrders->flatMap(static function (SupplyOrder $so) {
                $items = $so->relationLoaded('items')
                    ? $so->items
                    : $so->items()->orderBy('id')->get([
                        'id', 'supply_order_id', 'raw_item_name', 'ingredient_id', 'quantity', 'unit',
                        'po_unit_price', 'unit_sell_price', 'notes',
                    ]);

                return $items->map(static fn ($it): array => [
                    'raw_name' => $it->raw_item_name,
                    'ingredient_id' => $it->ingredient_id,
                    'quantity' => $it->quantity,
                    'unit' => $it->unit,
                    'po_unit_price' => $it->po_unit_price,
                    'unit_sell_price' => $it->unit_sell_price,
                    'notes' => $it->notes,
                    'nota_category' => $so->nota_category,
                ]);
            })->values()->all();
        }
        if ($usingReviewDraftItems) {
            $draftItems = (array) ($activeReviewDraft['items'] ?? []);
            $ids = collect($draftItems)->pluck('ingredient_id')->filter()->unique()->all();
            $ingMap = $ids !== []
                ? Ingredient::query()->where('is_active', true)->whereIn('id', $ids)->get()->keyBy('id')
                : collect();

            $unmappedRows = [];
            foreach ($draftItems as $idx => $row) {
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== null ? (int) $row['ingredient_id'] : null;
                $rawName = trim((string) ($row['raw_name'] ?? ''));
                if (($ingId === null || ! $ingMap->has($ingId)) && $rawName !== '') {
                    $unmappedRows[$idx] = [
                        'raw_name' => $rawName,
                        'quantity' => isset($row['quantity']) && is_numeric($row['quantity']) ? round((float) $row['quantity'], 3) : 0.0,
                        'unit' => (string) ($row['unit'] ?? ''),
                        'po_unit_price' => isset($row['po_unit_price']) && is_numeric($row['po_unit_price']) ? (float) $row['po_unit_price'] : null,
                        'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? (string) $row['notes'] : null,
                    ];
                }
            }

            $suggestionsByIndex = [];
            if ($unmappedRows !== []) {
                $unmappedKeys = array_keys($unmappedRows);
                $matchedSuggestions = $this->matcher->matchItems(
                    $orderIntake->customer_id,
                    array_values($unmappedRows),
                    $period,
                    $prices,
                );
                foreach ($unmappedKeys as $pos => $origIdx) {
                    $suggestionsByIndex[$origIdx] = (array) ($matchedSuggestions[$pos]['candidates'] ?? []);
                }
            }

            $matchedItems = collect($draftItems)->values()->map(static function (array $row, int $idx) use ($ingMap, $prices, $suggestionsByIndex): array {
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== null ? (int) $row['ingredient_id'] : null;
                /** @var Ingredient|null $ing */
                $ing = $ingId !== null ? $ingMap->get($ingId) : null;
                $contractPrice = $ing instanceof Ingredient
                    ? (float) ($prices[$ing->id]['price'] ?? 0)
                    : 0.0;
                $poPrice = isset($row['po_unit_price']) && is_numeric($row['po_unit_price']) ? (float) $row['po_unit_price'] : null;
                $candidates = $ing instanceof Ingredient ? [] : (array) ($suggestionsByIndex[$idx] ?? []);

                return [
                    'raw_name' => (string) ($row['raw_name'] ?? ''),
                    'quantity' => isset($row['quantity']) && is_numeric($row['quantity']) ? round((float) $row['quantity'], 3) : 0.0,
                    'unit' => (string) ($row['unit'] ?? ''),
                    'po_unit_price' => $poPrice,
                    'manual_price' => $row['manual_price'] ?? null,
                    'save_to_contract' => ! empty($row['save_to_contract']),
                    'ingredient_id' => $ing?->id,
                    'matched_name' => $ing?->name,
                    'matched_unit' => $ing?->unit,
                    'match_status' => $ing instanceof Ingredient ? 'exact_master' : ($candidates !== [] ? 'fuzzy' : 'unmatched'),
                    'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                    'candidates' => $candidates,
                    'contract_price' => $contractPrice,
                    'price_discrepancy' => $poPrice !== null && $contractPrice > 0 && abs($poPrice - $contractPrice) > 1.0,
                    'nota_category' => isset($row['nota_category']) && trim((string) $row['nota_category']) !== '' ? trim((string) $row['nota_category']) : null,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? (string) $row['notes'] : null,
                ];
            })->all();
        } elseif ($approvedOrder || (is_array($savedMatched) && count($savedMatched) > 0)) {
            $ids = collect($savedMatched)->pluck('ingredient_id')->filter()->unique()->all();
            $ingMap = $ids !== []
                ? Ingredient::query()->when(! $approvedOrder, fn ($query) => $query->where('is_active', true))->whereIn('id', $ids)->get()->keyBy('id')
                : collect();

            $matchedItems = collect($savedMatched)->map(function (array $row) use ($ingMap, $prices, $approvedOrder): array {
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== null ? (int) $row['ingredient_id'] : null;
                /** @var Ingredient|null $ing */
                $ing = $ingId !== null ? $ingMap->get($ingId) : null;
                $contractPrice = $approvedOrder
                    ? (float) $row['unit_sell_price']
                    : (float) ($prices[$ing?->id]['price'] ?? 0);
                $poPrice = isset($row['po_unit_price']) && is_numeric($row['po_unit_price']) ? (float) $row['po_unit_price'] : null;

                return [
                    'raw_name' => (string) ($row['raw_name'] ?? ''),
                    'quantity' => round((float) ($row['quantity'] ?? 0), 3),
                    'unit' => (string) ($row['unit'] ?? ($ing?->unit ?? 'pcs')),
                    'po_unit_price' => $poPrice,
                    'ingredient_id' => $approvedOrder ? $ingId : $ing?->id,
                    'matched_name' => $ing?->name,
                    'matched_unit' => $ing?->unit,
                    'match_status' => $ing instanceof Ingredient ? 'exact_master' : 'unmatched',
                    'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                    'candidates' => [],
                    'contract_price' => $contractPrice,
                    'price_discrepancy' => $poPrice !== null && $contractPrice > 0 && abs($poPrice - $contractPrice) > 1.0,
                    'nota_category' => isset($row['nota_category']) && trim((string) $row['nota_category']) !== '' ? trim((string) $row['nota_category']) : null,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? (string) $row['notes'] : null,
                ];
            })->values()->all();
        } else {
            $matchedItems = $this->matcher->matchItems($orderIntake->customer_id, $rawItems, $period, $prices);
        }

        $canViewMargin = (bool) $request->user()?->canViewProfitAndMargin();
        if (! $canViewMargin) {
            $matchedItems = array_map(static fn (array $item): array => Arr::except($item, 'cost_price'), $matchedItems);
        }

        $catalog = Ingredient::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category', 'selling_price'])
            ->map(fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'category' => $i->category,
                'contract_price' => (float) ($prices[$i->id]['price'] ?? 0),
            ])
            ->values()
            ->all();

        $warnings = (array) ($orderIntake->parsed_payload['warnings'] ?? []);
        $detectedName = trim($orderIntake->parsed_payload['customer_name'] ?? '');
        if ($detectedName !== '' && strcasecmp($detectedName, $orderIntake->customer?->name ?? '') !== 0) {
            $warnings[] = "Nama RS pada dokumen ($detectedName) berbeda. Periksa RS sebelum menyetujui.";
        }
        $previous = OrderIntake::query()->where('customer_id', $orderIntake->customer_id)
            ->where('id', '<', $orderIntake->id)->whereIn('status', ['needs_review', 'approved', 'rejected'])
            ->where(function ($query) use ($orderIntake): void {
                $query->where('file_hash', $orderIntake->file_hash);
                if ($orderIntake->external_po_number) {
                    $query->orWhere('external_po_number', $orderIntake->external_po_number);
                }
            })->latest('id')->first();

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $approvedByName = $orderIntake->status === 'approved'
            ? ($orderIntake->approver?->name ?? $orderIntake->supplyOrder?->confirmer?->name)
            : null;
        $approvedAt = $orderIntake->status === 'approved'
            ? ($orderIntake->approved_at ?? $orderIntake->supplyOrder?->confirmed_at)
            : null;

        return Inertia::render('OrderIntakes/Review', [
            'geminiEnabled' => GeminiOrderParser::isConfigured(),
            'backUrl' => route('order-intakes.index', $this->extractQueueQuery($request), false),
            'intake' => [
                'id' => $orderIntake->id,
                'customer_id' => $orderIntake->customer_id,
                'customer_name' => $orderIntake->customer?->name ?? '-',
                'customer_city' => $orderIntake->customer?->city,
                'customer_nota_code' => $orderIntake->customer?->nota_code,
                'customer_nota_categories' => $orderIntake->customer?->nota_categories ?? [],
                'nota_category' => $orderIntake->nota_category,
                'source_type' => $orderIntake->source_type,
                'parser_engine' => $orderIntake->parser_engine,
                'po_number' => ($orderIntake->parsed_payload['po_number'] ?? null) ?: $orderIntake->external_po_number
                    ?: ($orderIntake->parsed_payload['external_po_number'] ?? $orderIntake->parsed_payload['po_number'] ?? sprintf('PO-%06d', $orderIntake->id)),
                'external_po_number' => $orderIntake->external_po_number,
                'document_order_date' => $orderIntake->documentOrderDate(),
                'input_date' => $orderIntake->inputDate(),
                'delivery_date' => $orderIntake->delivery_date?->toDateString() ?? '',
                'order_date' => $orderDate,
                'order_date_correction' => ! empty($orderIntake->parsed_payload['order_date_corrected_at'])
                    ? [
                        'corrected_from' => $orderIntake->parsed_payload['order_date_corrected_from'] ?? null,
                        'reason' => $orderIntake->parsed_payload['order_date_correction_reason'] ?? null,
                        'corrected_at' => $orderIntake->parsed_payload['order_date_corrected_at'],
                    ]
                    : null,
                'original_filename' => $orderIntake->original_filename,
                'mime_type' => $orderIntake->mime_type,
                'has_file' => $orderIntake->file_path !== null && Storage::disk('local')->exists($orderIntake->file_path),
                'file_url' => $orderIntake->file_path !== null ? route('order-intakes.file', $orderIntake) : null,
                'is_duplicate' => (bool) $orderIntake->is_duplicate,
                'raw_text' => $orderIntake->raw_text,
                'status' => $orderIntake->status,
                'review_version' => $orderIntake->reviewVersion(),
                'has_review_draft' => $hasReviewDraft,
                'review_draft' => is_array($activeReviewDraft)
                    ? [
                        'external_po_number' => $activeReviewDraft['external_po_number'] ?? null,
                        'nota_category' => $activeReviewDraft['nota_category'] ?? null,
                        'delivery_date' => $activeReviewDraft['delivery_date'] ?? null,
                        'corrected_order_date' => $activeReviewDraft['corrected_order_date'] ?? null,
                        'order_date_correction_reason' => $activeReviewDraft['order_date_correction_reason'] ?? null,
                        'notes' => $activeReviewDraft['notes'] ?? null,
                    ]
                    : null,
                'uploader_name' => $orderIntake->uploader?->name ?? 'Sistem',
                'uploaded_at' => $orderIntake->created_at?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i'),
                'reviewer_name' => $orderIntake->reviewer?->name,
                'reviewed_at' => $orderIntake->reviewed_at?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i'),
                'approver_name' => $approvedByName,
                'approved_at' => $approvedAt?->timezone($tz)->locale('id')->translatedFormat('d M Y H:i'),
                'supply_order_id' => $orderIntake->supply_order_id,
                'order_number' => $orderIntake->supplyOrder?->order_number,
                'nota_number' => $orderIntake->supplyOrder?->nota_number,
                'split_orders' => $approvedOrders->map(static fn (SupplyOrder $so): array => [
                    'id' => $so->id,
                    'order_number' => $so->order_number,
                    'nota_number' => $so->nota_number,
                    'nota_category' => $so->nota_category,
                    'status' => $so->status,
                    'total_sell_amount' => round((float) $so->total_sell_amount, 2),
                ])->values()->all(),
                'warnings' => $warnings,
                'previous_url' => $previous ? route('order-intakes.review', $previous) : null,
                'notes' => $orderIntake->notes,
                'approved_price_period' => $approvedPricePeriod,
            ],
            'canViewMargin' => $canViewMargin,
            'matchedItems' => $matchedItems,
            'catalog' => $catalog,
            'periodPricing' => $approvedOrder === null,
        ]);
    }

    public function approve(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        if ($orderIntake->status === 'customer_draft') {
            abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
        }

        $hasExplicitVersion = $request->has('review_version')
            && $request->input('review_version') !== null
            && $request->input('review_version') !== '';

        if (! $hasExplicitVersion) {
            if ($orderIntake->status === 'approved' && $orderIntake->supply_order_id !== null) {
                return redirect()
                    ->route('supply-orders.show', $orderIntake->supply_order_id)
                    ->with('info', 'Intake ini sudah pernah disetujui.');
            }

            if ($orderIntake->status !== 'needs_review') {
                return back()->withErrors(['status' => 'Hanya PO yang menunggu verifikasi Admin yang dapat disetujui.']);
            }

            if ($orderIntake->hasReviewDraft()) {
                $this->approvalService->assertReviewVersionMatches($orderIntake, null);
            }
        } else {
            $versionData = $request->validate([
                'review_version' => ['required', 'integer', 'min:1'],
            ]);
            $this->approvalService->assertReviewVersionMatches($orderIntake, (int) $versionData['review_version']);
        }

        if (isset($orderIntake->parsed_payload['po_number'])) {
            $request->merge(['order_date' => $this->orderDate($orderIntake)]);
        }
        $request->mergeIfMissing(['order_date' => $this->orderDate($orderIntake)]);
        $hasCorrectionInput = $request->filled('corrected_order_date');
        $validated = $request->validate([
            'review_version' => ['nullable', 'integer', 'min:1'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'nota_category' => ['nullable', 'string', 'max:40'],
            'order_date' => array_filter([
                'required',
                'date_format:Y-m-d',
                ! $hasCorrectionInput ? 'before_or_equal:delivery_date' : null,
            ]),
            'corrected_order_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:delivery_date'],
            'order_date_correction_reason' => ['nullable', 'string', 'max:500'],
            'confirmed_price_source' => ['nullable', 'string', 'max:50'],
            'delivery_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.raw_name' => ['required', 'string', 'max:255'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id,is_active,1'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.po_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_sell_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.manual_price' => ['nullable', 'numeric', 'min:0.01', 'max:999999999999', 'decimal:0,2'],
            'items.*.save_to_contract' => ['nullable', 'boolean'],
            'items.*.nota_category' => ['nullable', 'string', 'max:40'],
            'items.*.save_alias' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'next_step' => ['nullable', 'in:order,shopping,queue'],
        ], [
            'items.required' => 'Minimal satu baris barang wajib tersedia sebelum menyetujui PO.',
            'corrected_order_date.before_or_equal' => 'Tanggal koreksi acuan harga tidak boleh melebihi tanggal pengiriman.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $orders = $this->approvalService->approveMany($orderIntake, $validated, $actor);
        /** @var SupplyOrder $primary */
        $primary = $orders->firstOrFail();
        $rsName = $primary->customer?->name ?? 'Rumah Sakit';
        $nextStep = (string) ($validated['next_step'] ?? 'queue');

        $flashMessage = $orders->count() > 1
            ? "PO {$rsName} disetujui dan dipecah menjadi ".$orders->count().' pesanan di antrean Gudang: '
                .$orders->map(static fn (SupplyOrder $o): string => ($o->nota_number ?: $o->order_number).($o->nota_category ? " ({$o->nota_category})" : ''))->implode(', ').'.'
            : "PO {$rsName} ({$primary->order_number}) disetujui dan dikirim ke antrean Gudang.";

        if ($nextStep === 'shopping' && $actor->canAccessWarehouse()) {
            return redirect()
                ->route('shopping-list.index', [
                    'customer_id' => $primary->customer_id,
                    'order_id' => $primary->id,
                ])
                ->with('success', $flashMessage);
        }

        if ($nextStep === 'order') {
            return redirect()
                ->route('supply-orders.show', $primary)
                ->with('success', $flashMessage);
        }

        return redirect()
            ->route('order-intakes.index', $this->extractQueueQuery($request))
            ->with('success', $flashMessage);
    }

    public function reject(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        $validated = $request->validate([
            'review_version' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $hasExplicitVersion = array_key_exists('review_version', $validated) && $validated['review_version'] !== null;
        $expectedVersion = $hasExplicitVersion ? (int) $validated['review_version'] : null;

        return DB::transaction(function () use ($request, $orderIntake, $hasExplicitVersion, $expectedVersion): RedirectResponse {
            $lockedIntake = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            if ($lockedIntake->status === 'customer_draft') {
                abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
            }

            if ($hasExplicitVersion || ($lockedIntake->status === 'needs_review' && $lockedIntake->hasReviewDraft())) {
                $this->approvalService->assertReviewVersionMatches($lockedIntake, $expectedVersion);
            } elseif ($lockedIntake->status !== 'needs_review') {
                return redirect()
                    ->route('order-intakes.review', ['orderIntake' => $lockedIntake, ...$this->extractQueueQuery($request)])
                    ->with('warning', 'Hanya PO yang menunggu verifikasi Admin yang dapat ditolak.');
            }

            $lockedIntake->update([
                'status' => 'rejected',
                'notes' => trim((string) $request->input('notes', $lockedIntake->notes ?? 'Ditolak saat review')),
                'review_version' => $lockedIntake->reviewVersion() + 1,
            ]);

            return redirect()
                ->route('order-intakes.index', $this->extractQueueQuery($request))
                ->with('info', 'Draft intake ditolak dan diarsipkan.');
        });
    }

    public function file(Request $request, OrderIntake $orderIntake): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->isCustomer()) {
            if ((int) $user->customer_id !== (int) $orderIntake->customer_id) {
                abort(403, 'Akses Ditolak: Lampiran ini milik rumah sakit lain.');
            }

            $orderIntake->loadMissing('customer:id,is_active');
            if (! ($orderIntake->customer?->is_active ?? false)) {
                abort(403, 'Profil rumah sakit Anda sedang nonaktif.');
            }
        }

        if ($orderIntake->file_path === null || ! Storage::disk('local')->exists($orderIntake->file_path)) {
            abort(404, 'Lampiran asli tidak ditemukan.');
        }

        $rawName = $orderIntake->original_filename ?: basename($orderIntake->file_path);
        $safeName = preg_replace('/["\r\n\\\\\/]+/', '_', $rawName) ?: 'lampiran-po';
        $storedExt = strtolower((string) pathinfo($orderIntake->file_path, PATHINFO_EXTENSION));
        $baseName = trim((string) pathinfo($safeName, PATHINFO_FILENAME));
        $downloadName = $baseName !== '' ? $baseName : 'lampiran-po';
        if ($storedExt !== '') {
            $downloadName .= '.'.$storedExt;
        }

        if (in_array($storedExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return Storage::disk('local')->response($orderIntake->file_path, $downloadName, [
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]);
        }

        if ($storedExt === 'pdf') {
            return Storage::disk('local')->response($orderIntake->file_path, $downloadName, [
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'; object-src 'self'",
            ]);
        }

        return Storage::disk('local')->download($orderIntake->file_path, $downloadName, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
