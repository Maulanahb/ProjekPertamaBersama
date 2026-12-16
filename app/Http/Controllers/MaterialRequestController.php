<?php

namespace App\Http\Controllers;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestDetail;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\PurchaseOrder;
use App\Services\MaterialRequestFulfillmentService;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MaterialRequestController extends Controller
{
    /**
     * Menampilkan daftar permintaan bahan baku (default: pending).
     */
    public function index(Request $request): InertiaResponse
    {
        $hasSearch = $request->filled('search');
        $statusFilter = $request->has('status')
            ? (string) $request->input('status', 'pending')
            : ($hasSearch ? 'all' : 'pending');

        $query = MaterialRequest::query()
            ->with([
                'productionPlan:id,plan_number',
                'requestedBy:id,name,role',
            ])
            ->withCount('details');

        if ($statusFilter === 'pending') {
            $query->pending();
        } elseif ($statusFilter === 'approved_waiting_delivery') {
            $query->approvedWaitingDelivery();
        } elseif ($statusFilter === 'partially_fulfilled') {
            $query->partiallyFulfilled();
        } elseif (in_array($statusFilter, ['approved', 'fulfilled'], true)) {
            $query->fulfilled();
        } elseif ($statusFilter === 'rejected') {
            $query->rejected();
        } elseif ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($hasSearch) {
            $search = trim((string) $request->input('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $parsedId = null;

            if (ctype_digit($search)) {
                $parsedId = (int) $search;
            } elseif (preg_match('/^#?mr-0*(\d+)$/i', $search, $matches)) {
                $parsedId = (int) $matches[1];
            }

            $query->where(function ($q) use ($search, $like, $parsedId) {
                if ($parsedId !== null && $parsedId > 0) {
                    $q->where('id', $parsedId)
                        ->orWhereHas('productionPlan', function ($planQuery) use ($search, $like) {
                            $planQuery->where('plan_number', $like, "%{$search}%");
                        })
                        ->orWhereHas('requestedBy', function ($userQuery) use ($search, $like) {
                            $userQuery->where('name', $like, "%{$search}%");
                        });
                } else {
                    $q->whereHas('productionPlan', function ($planQuery) use ($search, $like) {
                        $planQuery->where('plan_number', $like, "%{$search}%");
                    })
                        ->orWhereHas('requestedBy', function ($userQuery) use ($search, $like) {
                            $userQuery->where('name', $like, "%{$search}%");
                        });
                }
            });
        }

        $sort = strtolower($request->string('sort')->trim()->toString());
        $column = in_array($sort, ['id', 'request_date', 'details_count', 'status'], true) ? $sort : 'request_date';
        $direction = in_array($sort, ['asc', 'desc'], true)
            ? $sort
            : ($request->string('dir')->lower()->toString() === 'asc' ? 'asc' : 'desc');

        $query->orderBy($column, $direction);
        if ($column !== 'id') {
            $query->orderBy('id', $direction);
        }

        $materialRequests = $query->paginate(15)->withQueryString()
            ->through(fn (MaterialRequest $item): array => [
                ...$this->serializeSummary($item),
                'details_count' => (int) $item->details_count,
            ]);

        $rawCounts = MaterialRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pendingCount = 0;
        $approvedWaitingCount = 0;
        $partiallyFulfilledCount = 0;
        $fulfilledCount = 0;
        $rejectedCount = 0;

        foreach ($rawCounts as $rawStatus => $count) {
            $qty = (int) $count;
            match (MaterialRequestStatus::fromRaw((string) $rawStatus)) {
                MaterialRequestStatus::Pending => $pendingCount += $qty,
                MaterialRequestStatus::ApprovedWaitingDelivery => $approvedWaitingCount += $qty,
                MaterialRequestStatus::PartiallyFulfilled => $partiallyFulfilledCount += $qty,
                MaterialRequestStatus::Fulfilled => $fulfilledCount += $qty,
                MaterialRequestStatus::Rejected => $rejectedCount += $qty,
            };
        }

        return Inertia::render('MaterialRequests/Index', [
            'materialRequests' => $materialRequests,
            'filters' => [
                'status' => $statusFilter,
                'explicit_status' => $request->has('status'),
                'search' => (string) $request->input('search', ''),
                'sort' => $column,
                'dir' => $direction,
            ],
            'pendingCount' => $pendingCount,
            'approvedWaitingCount' => $approvedWaitingCount,
            'partiallyFulfilledCount' => $partiallyFulfilledCount,
            'fulfilledCount' => $fulfilledCount,
            'rejectedCount' => $rejectedCount,
        ]);
    }

    /**
     * Menampilkan formulir pembuatan permintaan bahan dari dapur (khusus Produksi & Admin).
     */
    public function create(): InertiaResponse
    {
        $user = auth()->user();
        if (! $user->isProduksi() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya staf produksi dan admin yang dapat membuat permintaan bahan.');
        }

        $productionPlans = ProductionPlan::query()
            ->whereIn('status', [ProductionPlanStatus::Scheduled, ProductionPlanStatus::InProgress, 'scheduled', 'in_progress', 'draft'])
            ->with(['details.product', 'materialRequests:id,production_plan_id,status'])
            ->orderByDesc('production_date')
            ->get();

        return Inertia::render('MaterialRequests/Create', [
            'today' => Carbon::today()->toDateString(),
            'productionPlans' => $productionPlans->map(static function (ProductionPlan $plan): array {
                $pending = $plan->materialRequests->firstWhere('status', 'pending')
                    ?? $plan->materialRequests->firstWhere('status', 'Pending');
                $approved = $plan->materialRequests->firstWhere('status', 'approved')
                    ?? $plan->materialRequests->firstWhere('status', 'Approved');

                return [
                    'id' => $plan->id,
                    'plan_number' => $plan->plan_number,
                    'production_date' => $plan->production_date?->format('d/m/Y'),
                    'pending_id' => $pending?->id,
                    'approved_id' => $approved?->id,
                    'details' => $plan->details->map(static fn (ProductionPlanDetail $detail): array => [
                        'product_name' => $detail->product?->name ?? $detail->resolvedProductName(),
                        'planned_quantity' => $detail->planned_quantity,
                    ]),
                ];
            }),
            'ingredients' => Ingredient::active()->orderBy('name')->get(['id', 'name', 'unit'])
                ->map(static fn (Ingredient $ingredient): array => [
                    'id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'unit' => $ingredient->unit,
                ]),
        ]);
    }

    /**
     * Mengajukan permintaan bahan baku secara otomatis dari kalkulasi rencana produksi (1-Click dari Rencana Produksi).
     */
    public function storeFromPlan(Request $request, ProductionPlan $productionPlan, ProductionIngredientCalculator $calculator): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isProduksi() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya staf produksi dan admin yang dapat mengajukan permintaan bahan.');
        }

        // Cek jika sudah ada permintaan aktif (belum terpenuhi / belum ditolak) untuk rencana ini
        $existingOpen = $productionPlan->materialRequests()->open()->first();
        if ($existingOpen) {
            return redirect()
                ->route('material-requests.show', $existingOpen)
                ->with('info', "Rencana produksi {$productionPlan->plan_number} sudah memiliki pengajuan permintaan bahan aktif (#MR-".str_pad($existingOpen->id, 4, '0', STR_PAD_LEFT).' — '.$existingOpen->statusLabel().').');
        }

        if (! $productionPlan->canSubmitMaterialRequest()) {
            return redirect()
                ->route('production-plans.show', $productionPlan)
                ->with('error', "Rencana produksi {$productionPlan->plan_number} sudah terkunci atau berstatus {$productionPlan->status->label()}, sehingga tidak dapat mengajukan permintaan bahan baru.");
        }

        $calculation = $calculator->calculateForPlan($productionPlan);
        $items = $calculation['items'] ?? [];
        $missingRecipes = $calculation['missing_recipes'] ?? [];

        if (! empty($missingRecipes) || empty($items)) {
            return redirect()->back()->with('error', 'Resep menu belum lengkap. Lengkapi komposisi resep seluruh menu sebelum mengajukan permintaan bahan ke gudang.');
        }

        $materialRequest = DB::transaction(function () use ($productionPlan, $items, $request, $user) {
            $req = MaterialRequest::create([
                'production_plan_id' => $productionPlan->id,
                'requested_by' => $user->id,
                'request_date' => Carbon::today()->toDateString(),
                'status' => 'pending',
                'notes' => $request->input('notes', "Permintaan bahan baku dapur untuk rencana produksi {$productionPlan->plan_number}"),
            ]);

            foreach ($items as $item) {
                $requiredQty = max(0.001, round((float) ($item['required_quantity'] ?? 0), 3));
                $req->details()->create([
                    'ingredient_id' => $item['ingredient_id'],
                    'requested_quantity' => $requiredQty,
                    'approved_quantity' => 0,
                    'issued_quantity' => 0,
                    'unit' => $item['unit'] ?? 'satuan',
                    'notes' => null,
                ]);
            }

            return $req;
        });

        return redirect()
            ->route('material-requests.show', $materialRequest)
            ->with('success', 'Permintaan bahan baku #MR-'.str_pad($materialRequest->id, 4, '0', STR_PAD_LEFT)." untuk rencana produksi {$productionPlan->plan_number} berhasil diajukan ke bagian gudang! Rencana akan otomatis berstatus Dijadwalkan setelah seluruh bahan dipenuhi oleh Gudang.");
    }

    /**
     * Menyimpan formulir pengajuan permintaan bahan baku manual.
     */
    public function store(Request $request, ProductionIngredientCalculator $calculator): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isProduksi() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya staf produksi dan admin yang dapat mengajukan permintaan bahan.');
        }

        $validated = $request->validate([
            'production_plan_id' => ['nullable', 'integer', 'exists:production_plans,id'],
            'request_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.ingredient_id' => ['required_with:items', 'exists:ingredients,id'],
            'items.*.requested_quantity' => ['required_with:items', 'numeric', 'min:0.001'],
            'items.*.unit' => ['required_with:items', 'string', 'max:50'],
        ], [
            'production_plan_id.integer' => 'Pilihan rencana produksi tidak valid.',
            'production_plan_id.exists' => 'Rencana produksi yang dipilih tidak ditemukan atau sudah dihapus.',
            'request_date.required' => 'Tanggal permintaan wajib diisi.',
            'request_date.date' => 'Format tanggal permintaan tidak valid.',
            'items.*.ingredient_id.exists' => 'Bahan baku yang dipilih tidak ditemukan.',
            'items.*.requested_quantity.min' => 'Jumlah bahan yang diminta minimal 0,001.',
        ]);

        /** @var ProductionPlan|null $plan */
        $plan = ! empty($validated['production_plan_id'])
            ? ProductionPlan::findOrFail($validated['production_plan_id'])
            : null;

        if ($plan && in_array($plan->status, [ProductionPlanStatus::Completed, ProductionPlanStatus::Cancelled], true)) {
            return redirect()->back()
                ->withInput()
                ->withErrors([
                    'production_plan_id' => "Rencana produksi {$plan->plan_number} berstatus {$plan->status->label()} tidak dapat diajukan permintaan bahan.",
                ]);
        }

        // Jika items tidak disertakan secara manual dan ada rencana produksi, kalkulasi otomatis dari resep rencana
        $items = $validated['items'] ?? [];
        if (empty($items) && $plan) {
            $calculation = $calculator->calculateForPlan($plan);
            foreach ($calculation['items'] ?? [] as $calcItem) {
                $items[] = [
                    'ingredient_id' => $calcItem['ingredient_id'],
                    'requested_quantity' => max(0.001, round((float) ($calcItem['required_quantity'] ?? 0), 3)),
                    'unit' => $calcItem['unit'] ?? 'satuan',
                ];
            }
        }

        if (empty($items)) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['items' => 'Minimal satu bahan baku wajib dimasukkan dalam pengajuan permintaan.']);
        }

        $materialRequest = DB::transaction(function () use ($validated, $items, $user, $plan) {
            $defaultNotes = $plan
                ? "Permintaan bahan baku dapur untuk rencana produksi {$plan->plan_number}"
                : 'Permintaan bahan baku mandiri dari dapur';

            $req = MaterialRequest::create([
                'production_plan_id' => $plan?->id,
                'requested_by' => $user->id,
                'request_date' => $validated['request_date'],
                'status' => 'pending',
                'notes' => $validated['notes'] ?? $defaultNotes,
            ]);

            foreach ($items as $item) {
                $req->details()->create([
                    'ingredient_id' => $item['ingredient_id'],
                    'requested_quantity' => $item['requested_quantity'],
                    'approved_quantity' => 0,
                    'issued_quantity' => 0,
                    'unit' => $item['unit'],
                    'notes' => null,
                ]);
            }

            return $req;
        });

        return redirect()
            ->route('material-requests.show', $materialRequest)
            ->with('success', 'Permintaan bahan baku #MR-'.str_pad($materialRequest->id, 4, '0', STR_PAD_LEFT).' berhasil diajukan ke Gudang! Petugas gudang dapat langsung memverifikasi penyerahan.');
    }

    /**
     * Menampilkan detail permintaan bahan baku dan form verifikasi / stock-out awal & susulan.
     */
    public function show(Request $request, MaterialRequest $materialRequest): InertiaResponse
    {
        $materialRequest->load([
            'productionPlan:id,plan_number,status',
            'requestedBy',
            'approvedBy',
            'verifiedBy',
            'rejectedBy',
            'details.ingredient',
            'purchaseOrders',
            'stockTransactions.ingredient',
            'stockTransactions.creator',
        ]);

        $canProcess = $request->user()->isGudang() || $request->user()->isAdmin();
        $canIssue = $canProcess && $materialRequest->canBeIssued();
        $details = $materialRequest->details->map(static fn (MaterialRequestDetail $detail): array => [
            'id' => $detail->id,
            'ingredient_name' => $detail->ingredient?->name ?? 'Bahan #'.$detail->ingredient_id,
            'unit' => $detail->unit,
            'requested_quantity' => (float) $detail->requested_quantity,
            'issued_quantity' => (float) $detail->issued_quantity,
            'remaining_quantity' => $detail->remainingQuantity(),
            'current_stock' => $canIssue ? (float) ($detail->ingredient?->current_stock ?? 0) : null,
        ]);

        return Inertia::render('MaterialRequests/Show', [
            'materialRequest' => [
                ...$this->serializeSummary($materialRequest),
                'subtitle' => match ($materialRequest->resolvedStatus()) {
                    MaterialRequestStatus::Pending => 'Status: Menunggu Verifikasi — Permintaan bahan sedang menunggu pemeriksaan stok oleh Gudang.',
                    MaterialRequestStatus::ApprovedWaitingDelivery => 'Status: Disetujui Menunggu Diterima — Permintaan disetujui, menunggu penyerahan dan penerimaan bahan oleh Produksi.',
                    MaterialRequestStatus::PartiallyFulfilled => 'Status: Terpenuhi Sebagian — Sebagian bahan sudah diserahkan; sisa kekurangan masih menunggu pemenuhan.',
                    MaterialRequestStatus::Fulfilled => 'Status: Terpenuhi — Seluruh bahan baku yang diminta telah diserahkan dan diterima Produksi.',
                    MaterialRequestStatus::Rejected => 'Status: Ditolak — Permintaan bahan ditolak oleh Gudang.',
                },
                'plan_status_label' => $materialRequest->productionPlan?->status?->label(),
                'notes' => $materialRequest->notes,
                'approved_by' => $materialRequest->approvedBy?->name,
                'approved_at' => $materialRequest->approved_at?->locale('id')->translatedFormat('d M Y, H:i'),
                'verified_by' => $materialRequest->verifiedBy?->name,
                'verified_role' => $materialRequest->verifiedBy?->role?->label(),
                'rejected_by' => $materialRequest->rejectedBy?->name,
                'rejected_role' => $materialRequest->rejectedBy?->role?->label(),
                'rejected_at' => $materialRequest->rejected_at?->locale('id')->translatedFormat('d M Y, H:i'),
                'can_issue' => $canIssue,
                'can_approve' => $canProcess && $materialRequest->canBeApprovedWithoutDelivery(),
                'can_reject' => $canProcess && $materialRequest->canBeRejected(),
                'has_shortage' => $canIssue && $details->contains(static fn (array $detail): bool => $detail['remaining_quantity'] > 0.0001 && $detail['current_stock'] < $detail['remaining_quantity']),
                'details' => $details,
                'purchase_orders' => $materialRequest->purchaseOrders->map(static fn (PurchaseOrder $order): array => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status_label' => $order->status?->label() ?? '-',
                ]),
                'stock_transactions' => $materialRequest->stockTransactions->map(static fn (IngredientStockTransaction $transaction): array => [
                    'id' => $transaction->id,
                    'ingredient_name' => $transaction->ingredient?->name,
                    'unit' => $transaction->ingredient?->unit,
                    'quantity' => (float) $transaction->quantity,
                    'creator' => $transaction->creator?->name,
                    'created_at' => $transaction->created_at?->locale('id')->translatedFormat('d M Y, H:i'),
                    'notes' => $transaction->notes,
                ]),
            ],
        ]);
    }

    /**
     * @return array{id: int, code: string, request_date: ?string, plan_id: ?int, plan_number: ?string, requested_by: ?string, requested_role: ?string, status: string, status_label: string, rejection_reason: ?string}
     */
    private function serializeSummary(MaterialRequest $item): array
    {
        return [
            'id' => $item->id,
            'code' => '#MR-'.str_pad((string) $item->id, 4, '0', STR_PAD_LEFT),
            'request_date' => $item->request_date?->format('d/m/Y'),
            'plan_id' => $item->productionPlan?->id,
            'plan_number' => $item->productionPlan?->plan_number,
            'requested_by' => $item->requestedBy?->name,
            'requested_role' => $item->requestedBy?->role?->label(),
            'status' => $item->resolvedStatus()->value,
            'status_label' => $item->statusLabel(),
            'rejection_reason' => $item->isRejected() ? $item->rejection_reason : null,
        ];
    }

    /**
     * Menyetujui permintaan bahan tanpa langsung mengeluarkan stok (Disetujui, Menunggu Pengiriman).
     */
    public function approve(
        Request $request,
        MaterialRequest $materialRequest,
        MaterialRequestFulfillmentService $fulfillmentService
    ): RedirectResponse {
        $user = $request->user();
        if (! $user->isGudang() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk menyetujui permintaan bahan.');
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $fulfillmentService->approveWithoutDelivery($materialRequest, $user, $validated['notes'] ?? null);

        return redirect()
            ->route('material-requests.show', $materialRequest)
            ->with('success', 'Permintaan bahan #MR-'.str_pad((string) $materialRequest->id, 4, '0', STR_PAD_LEFT).' disetujui (Menunggu Diterima Produksi). Stok belum dikurangi hingga bahan diserahkan ke dapur.');
    }

    /**
     * Memverifikasi permintaan bahan dan mencatat transaksi stok keluar (Stock-out awal maupun susulan - BR-05).
     */
    public function verify(
        Request $request,
        MaterialRequest $materialRequest,
        MaterialRequestFulfillmentService $fulfillmentService
    ): RedirectResponse {
        // Pastikan hanya role gudang dan admin yang dapat melakukan verifikasi/pengeluaran
        $user = $request->user();
        if (! $user->isGudang() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk memverifikasi permintaan bahan.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.detail_id' => ['required', 'integer'],
            'items.*.issued_quantity' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'items.required' => 'Daftar bahan yang diverifikasi wajib ada.',
            'items.*.issued_quantity.required' => 'Jumlah diserahkan wajib diisi.',
            'items.*.issued_quantity.numeric' => 'Jumlah diserahkan harus berupa angka.',
            'items.*.issued_quantity.min' => 'Jumlah diserahkan tidak boleh bernilai negatif.',
        ]);

        $result = $fulfillmentService->issueStock(
            $materialRequest,
            $validated['items'],
            $user,
            $validated['notes'] ?? null
        );

        $mrCode = '#MR-'.str_pad((string) $materialRequest->id, 4, '0', STR_PAD_LEFT);
        $message = $result['is_fulfilled']
            ? "Permintaan bahan {$mrCode} telah Terpenuhi penuh (Pengiriman #{$result['batch_number']}) dan transaksi stok keluar telah dicatat."
            : "Pengiriman sebagian (#{$result['batch_number']}) untuk {$mrCode} berhasil dicatat (Status: Terpenuhi Sebagian). Sisa kekurangan tetap tercatat untuk pengiriman susulan atau pembuatan PO.";

        return redirect()
            ->route('material-requests.show', $materialRequest)
            ->with('success', $message);
    }

    /**
     * Menolak permintaan bahan baku yang masih belum dikeluarkan stoknya (KHUSUS Gudang & Admin).
     */
    public function reject(Request $request, MaterialRequest $materialRequest): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isGudang() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya petugas gudang dan admin yang dapat menolak permintaan bahan.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter agar jelas bagi bagian dapur.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 1.000 karakter.',
        ]);

        $reason = trim((string) $validated['rejection_reason']);

        DB::transaction(function () use ($materialRequest, $user, $reason): void {
            /** @var MaterialRequest $lockedRequest */
            $lockedRequest = MaterialRequest::query()
                ->where('id', $materialRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->isFulfilled() || $lockedRequest->isPartiallyFulfilled()) {
                throw ValidationException::withMessages([
                    'status' => 'Permintaan bahan yang sudah dikeluarkan sebagian atau penuh tidak dapat ditolak.',
                ]);
            }

            if ($lockedRequest->isRejected()) {
                throw ValidationException::withMessages([
                    'status' => 'Permintaan bahan ini sudah ditolak sebelumnya.',
                ]);
            }

            if (! $lockedRequest->canBeRejected()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya permintaan bahan berstatus Menunggu Verifikasi atau Disetujui Menunggu Diterima Produksi yang dapat ditolak.',
                ]);
            }

            $lockedRequest->update([
                'status' => MaterialRequestStatus::Rejected->value,
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);
        });

        Log::info('material_request.rejected', [
            'actor_id' => $user->id,
            'actor_role' => $user->role?->value,
            'material_request_id' => $materialRequest->id,
            'production_plan_id' => $materialRequest->production_plan_id,
            'rejection_reason' => $reason,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('material-requests.show', $materialRequest)
            ->with('status', 'Permintaan bahan #MR-'.str_pad($materialRequest->id, 4, '0', STR_PAD_LEFT).' telah ditolak. Stok gudang tidak berkurang.');
    }
}
