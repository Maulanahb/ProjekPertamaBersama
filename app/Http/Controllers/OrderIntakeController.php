<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\OrderIntakeApprovalService;
use App\Services\PtMas\OrderIntakeParserService;
use App\Services\PtMas\OrderItemMatcherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    public function index(Request $request): InertiaResponse
    {
        $status = (string) $request->query('status', '');
        $query = OrderIntake::query()
            ->where('status', '!=', 'customer_draft')
            ->with(['customer:id,name,city,preferred_intake_channel', 'uploader:id,name', 'supplyOrder:id,order_number,nota_number'])
            ->latest('id');

        if ($status !== '' && in_array($status, ['needs_review', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $intakes = $query->limit(50)->get()->map(static function (OrderIntake $intake): array {
            $itemsCount = count((array) ($intake->parsed_payload['items'] ?? []));

            return [
                'id' => $intake->id,
                'customer_id' => $intake->customer_id,
                'customer_name' => $intake->customer?->name ?? '-',
                'customer_city' => $intake->customer?->city,
                'source_type' => $intake->source_type,
                'parser_engine' => $intake->parser_engine,
                'external_po_number' => $intake->external_po_number,
                'delivery_date' => $intake->delivery_date?->toDateString(),
                'original_filename' => $intake->original_filename,
                'is_duplicate' => (bool) $intake->is_duplicate,
                'items_count' => $itemsCount,
                'status' => $intake->status,
                'supply_order_id' => $intake->supply_order_id,
                'order_number' => $intake->supplyOrder?->order_number,
                'nota_number' => $intake->supplyOrder?->nota_number,
                'uploader_name' => $intake->uploader?->name ?? 'Sistem',
                'created_at' => $intake->created_at?->locale('id')->translatedFormat('d M Y H:i'),
            ];
        })->values()->all();

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'preferred_intake_channel']);

        return Inertia::render('OrderIntakes/Index', [
            'intakes' => $intakes,
            'customers' => $customers,
            'geminiEnabled' => trim((string) config('services.gemini.api_key', '')) !== '',
            'filters' => [
                'status' => $status,
            ],
            'stats' => [
                'needs_review' => OrderIntake::query()->where('status', 'needs_review')->count(),
                'approved' => OrderIntake::query()->where('status', 'approved')->count(),
                'rejected' => OrderIntake::query()->where('status', 'rejected')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'source_type' => ['required', 'in:pdf,image,text,excel,csv'],
            'delivery_date' => ['nullable', 'date'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'raw_text' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,xlsx,xls,csv,txt'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'customer_id.required' => 'Rumah sakit pengirim PO wajib dipilih.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        if (! $request->hasFile('file') && trim((string) ($validated['raw_text'] ?? '')) === '') {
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

        $fileHash = $this->parser->computeHash($absolutePath, $validated['raw_text'] ?? null);
        $externalPo = ($validated['external_po_number'] ?? null) ?: $parsed['external_po_number'];

        $isDuplicate = OrderIntake::query()
            ->where('customer_id', $validated['customer_id'])
            ->where('status', '!=', 'customer_draft')
            ->where(function ($q) use ($fileHash, $externalPo): void {
                $q->where('file_hash', $fileHash);
                if ($externalPo !== null && $externalPo !== '') {
                    $q->orWhere('external_po_number', $externalPo);
                }
            })
            ->exists()
            || ($externalPo !== null && $externalPo !== '' && SupplyOrder::query()
                ->where('customer_id', $validated['customer_id'])
                ->where('external_po_number', $externalPo)
                ->exists());

        /** @var User $actor */
        $actor = $request->user();

        $intake = OrderIntake::create([
            'customer_id' => (int) $validated['customer_id'],
            'uploaded_by' => $actor->id,
            'source_type' => $validated['source_type'],
            'parser_engine' => $parsed['parser_engine'],
            'external_po_number' => $externalPo,
            'delivery_date' => ($validated['delivery_date'] ?? null) ?: ($parsed['delivery_date'] ?: now()->addDay()->toDateString()),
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
        $validated = $request->validate([
            'preset' => ['required', 'in:pdf_pasuruan,image_malang,text_kepanjen,excel_bali'],
        ]);

        $presets = [
            'pdf_pasuruan' => [
                'city' => 'Pasuruan',
                'source_type' => 'pdf',
                'po' => 'PO/RSB/2026/12/'.random_int(100, 999),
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
                'po' => 'IMG-RSSA-'.random_int(100, 999),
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
                'po' => 'WA-KPJ-'.random_int(100, 999),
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
                'po' => 'XLS-BALI-'.random_int(100, 999),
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
        $customer = Customer::query()->where('city', $cfg['city'])->first()
            ?? Customer::query()->firstOrFail();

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

    public function review(OrderIntake $orderIntake): InertiaResponse
    {
        if ($orderIntake->status === 'customer_draft') {
            abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
        }

        $orderIntake->load(['customer:id,name,city,payment_term_days', 'supplyOrder:id,order_number,nota_number']);
        $rawItems = (array) ($orderIntake->parsed_payload['items'] ?? []);
        $period = $orderIntake->delivery_date?->format('Y-m') ?? now()->format('Y-m');

        $savedMatched = $orderIntake->parsed_payload['verified_items'] ?? null;
        if (is_array($savedMatched) && count($savedMatched) > 0) {
            $ids = collect($savedMatched)->pluck('ingredient_id')->filter()->unique()->all();
            $ingMap = $ids !== []
                ? Ingredient::query()->where('is_active', true)->whereIn('id', $ids)->get()->keyBy('id')
                : collect();

            $matchedItems = collect($savedMatched)->map(function (array $row) use ($ingMap, $orderIntake, $period): array {
                $ingId = isset($row['ingredient_id']) && $row['ingredient_id'] !== null ? (int) $row['ingredient_id'] : null;
                /** @var Ingredient|null $ing */
                $ing = $ingId !== null ? $ingMap->get($ingId) : null;
                $contractPrice = $ing instanceof Ingredient
                    ? $ing->resolveContractPriceFor($orderIntake->customer_id, $period)
                    : 0.0;
                $poPrice = isset($row['po_unit_price']) && is_numeric($row['po_unit_price']) ? (float) $row['po_unit_price'] : null;

                return [
                    'raw_name' => (string) ($row['raw_name'] ?? ''),
                    'quantity' => round((float) ($row['quantity'] ?? 0), 3),
                    'unit' => (string) ($row['unit'] ?? ($ing?->unit ?? 'pcs')),
                    'po_unit_price' => $poPrice,
                    'ingredient_id' => $ing?->id,
                    'matched_name' => $ing?->name,
                    'matched_unit' => $ing?->unit,
                    'match_status' => $ing instanceof Ingredient ? 'exact_master' : 'unmatched',
                    'confidence' => $ing instanceof Ingredient ? 1.0 : 0.0,
                    'candidates' => [],
                    'contract_price' => $contractPrice,
                    'price_discrepancy' => $poPrice !== null && $contractPrice > 0 && abs($poPrice - $contractPrice) > 1.0,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? (string) $row['notes'] : null,
                ];
            })->values()->all();
        } else {
            $matchedItems = $this->matcher->matchItems($orderIntake->customer_id, $rawItems, $period);
        }

        $catalog = Ingredient::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category', 'selling_price', 'standard_price'])
            ->map(fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'category' => $i->category,
                'contract_price' => $i->resolveContractPriceFor($orderIntake->customer_id, $period),
            ])
            ->values()
            ->all();

        return Inertia::render('OrderIntakes/Review', [
            'intake' => [
                'id' => $orderIntake->id,
                'customer_id' => $orderIntake->customer_id,
                'customer_name' => $orderIntake->customer?->name ?? '-',
                'customer_city' => $orderIntake->customer?->city,
                'source_type' => $orderIntake->source_type,
                'parser_engine' => $orderIntake->parser_engine,
                'external_po_number' => $orderIntake->external_po_number,
                'delivery_date' => $orderIntake->delivery_date?->toDateString() ?? now()->addDay()->toDateString(),
                'original_filename' => $orderIntake->original_filename,
                'mime_type' => $orderIntake->mime_type,
                'has_file' => $orderIntake->file_path !== null && Storage::disk('local')->exists($orderIntake->file_path),
                'file_url' => $orderIntake->file_path !== null ? route('order-intakes.file', $orderIntake) : null,
                'is_duplicate' => (bool) $orderIntake->is_duplicate,
                'raw_text' => $orderIntake->raw_text,
                'status' => $orderIntake->status,
                'supply_order_id' => $orderIntake->supply_order_id,
                'order_number' => $orderIntake->supplyOrder?->order_number,
                'nota_number' => $orderIntake->supplyOrder?->nota_number,
                'warnings' => (array) ($orderIntake->parsed_payload['warnings'] ?? []),
                'notes' => $orderIntake->notes,
            ],
            'matchedItems' => $matchedItems,
            'catalog' => $catalog,
        ]);
    }

    public function approve(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        if ($orderIntake->status === 'customer_draft') {
            abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
        }

        if ($orderIntake->status === 'approved' && $orderIntake->supply_order_id !== null) {
            return redirect()
                ->route('supply-orders.show', $orderIntake->supply_order_id)
                ->with('info', 'Intake ini sudah pernah disetujui.');
        }

        $validated = $request->validate([
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'delivery_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.raw_name' => ['required', 'string', 'max:255'],
            'items.*.ingredient_id' => ['nullable', 'exists:ingredients,id'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.po_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_sell_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.save_alias' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'items.required' => 'Minimal satu baris barang wajib tersedia sebelum menyetujui PO.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $order = $this->approvalService->approve($orderIntake, $validated, $actor);

        return redirect()
            ->route('supply-orders.show', $order)
            ->with('success', "PO masuk resmi menjadi Order {$order->order_number} & Nota {$order->nota_number}.");
    }

    public function reject(Request $request, OrderIntake $orderIntake): RedirectResponse
    {
        return DB::transaction(function () use ($request, $orderIntake): RedirectResponse {
            $lockedIntake = OrderIntake::query()->lockForUpdate()->findOrFail($orderIntake->id);
            if ($lockedIntake->status === 'customer_draft') {
                abort(404, 'Draft PO ini masih dalam tahap crosscheck oleh pihak rumah sakit.');
            }

            if ($lockedIntake->status !== 'needs_review') {
                return redirect()
                    ->route('order-intakes.review', $lockedIntake)
                    ->with('warning', 'Hanya PO yang menunggu verifikasi Admin yang dapat ditolak.');
            }

            $lockedIntake->update([
                'status' => 'rejected',
                'notes' => trim((string) $request->input('notes', $lockedIntake->notes ?? 'Ditolak saat review')),
            ]);

            return redirect()
                ->route('order-intakes.index')
                ->with('info', 'Draft intake ditolak dan diarsipkan.');
        });
    }

    public function file(Request $request, OrderIntake $orderIntake): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->isCustomer() && (int) $user->customer_id !== (int) $orderIntake->customer_id) {
            abort(403, 'Akses Ditolak: Lampiran ini milik rumah sakit lain.');
        }

        if ($orderIntake->file_path === null || ! Storage::disk('local')->exists($orderIntake->file_path)) {
            abort(404, 'Lampiran asli tidak ditemukan.');
        }

        return Storage::disk('local')->response($orderIntake->file_path, $orderIntake->original_filename ?? 'lampiran-po');
    }
}
