<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\MonthlyInvoiceService;
use App\Services\PtMas\OwnerSignatureService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthlyInvoiceController extends Controller
{
    public function __construct(
        private readonly MonthlyInvoiceService $invoiceService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $rawPeriod = $request->query('billing_period');
        $selectedPeriod = is_string($rawPeriod) && preg_match(MonthlyInvoiceService::PERIOD_PATTERN, trim($rawPeriod))
            ? trim($rawPeriod)
            : now()->format('Y-m');
        $rawStatus = trim((string) $request->query('status', ''));
        $allowedStatuses = [
            MonthlyInvoice::STATUS_DRAFT,
            MonthlyInvoice::STATUS_ISSUED,
            MonthlyInvoice::STATUS_SENT,
            MonthlyInvoice::STATUS_PAID,
            'overdue',
        ];
        $statusFilter = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : '';
        $today = today();

        $invoiceQuery = MonthlyInvoice::query()
            ->with('customer:id,name,city,payment_term_days')
            ->latest('id');

        if ($statusFilter === 'overdue') {
            $invoiceQuery
                ->whereIn('status', MonthlyInvoice::RECEIVABLE_STATUSES)
                ->where('due_date', '<', $today->toDateString());
        } elseif ($statusFilter !== '') {
            $invoiceQuery->where('status', $statusFilter);
        }

        $invoices = $invoiceQuery
            ->get()
            ->map(static fn (MonthlyInvoice $inv): array => self::serializeInvoiceRow($inv, $today))
            ->values()
            ->all();

        $periodStart = $request->query('period_start');
        $periodEnd = $request->query('period_end');
        try {
            $window = $this->invoiceService->resolvePeriodWindow(
                $selectedPeriod,
                is_string($periodStart) ? $periodStart : null,
                is_string($periodEnd) ? $periodEnd : null,
            );
        } catch (ValidationException) {
            $window = $this->invoiceService->resolvePeriodWindow($selectedPeriod);
        }

        $deliveredStats = SupplyOrder::query()
            ->whereNull('monthly_invoice_id')
            ->where('status', 'delivered')
            ->realizedInPeriod($window['start'], $window['end'])
            ->get(['customer_id', 'total_sell_amount', 'billing_dispute_reason'])
            ->groupBy('customer_id');

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'payment_term_days'])
            ->map(static function (Customer $c) use ($deliveredStats): array {
                $orders = $deliveredStats->get($c->id, collect());
                $eligible = $orders->filter(static fn (SupplyOrder $o): bool => ! $o->isBillingDisputed());
                $disputed = $orders->filter(static fn (SupplyOrder $o): bool => $o->isBillingDisputed());

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'city' => $c->city,
                    'payment_term_days' => (int) ($c->payment_term_days ?? 30),
                    'unbilled_nota_count' => $eligible->count(),
                    'unbilled_total' => round((float) $eligible->sum('total_sell_amount'), 2),
                    'disputed_nota_count' => $disputed->count(),
                ];
            })
            ->values()
            ->all();

        $requestedCustomerId = (int) $request->query('customer_id', 0);
        $validCustomerIds = array_column($customers, 'id');
        if ($requestedCustomerId > 0 && in_array($requestedCustomerId, $validCustomerIds, true)) {
            $selectedCustomerId = $requestedCustomerId;
        } else {
            $firstWithUnbilled = collect($customers)->firstWhere('unbilled_nota_count', '>', 0);
            $selectedCustomerId = $firstWithUnbilled['id'] ?? ($customers[0]['id'] ?? 0);
        }

        $selection = $this->invoiceService->inspectPeriodCandidates(
            $selectedCustomerId,
            $window['billing_period'],
            $window['is_custom'] ? $window['start'] : null,
            $window['is_custom'] ? $window['end'] : null,
        );

        return Inertia::render('MonthlyInvoices/Index', [
            'invoices' => $invoices,
            'customers' => $customers,
            'defaultPeriod' => now()->format('Y-m'),
            'filters' => [
                'customer_id' => $selectedCustomerId > 0 ? (string) $selectedCustomerId : '',
                'billing_period' => $window['billing_period'],
                'period_start' => $window['start'],
                'period_end' => $window['end'],
                'is_custom_period' => $window['is_custom'],
                'status' => $statusFilter,
            ],
            'billingSummary' => $this->invoiceService->billingSummary($today),
            'selection' => $selection,
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'billing_period' => ['nullable', 'required_without:period_start', 'regex:'.MonthlyInvoiceService::PERIOD_PATTERN],
            'period_start' => ['nullable', 'required_with:period_end', 'date_format:Y-m-d'],
            'period_end' => ['nullable', 'required_with:period_start', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'billing_period.regex' => 'Format periode penagihan harus YYYY-MM (contoh: 2026-12).',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $invoice = $this->invoiceService->generateForCustomerPeriod(
            (int) $validated['customer_id'],
            $validated['billing_period'] ?? null,
            $actor,
            $validated['notes'] ?? null,
            $validated['period_start'] ?? null,
            $validated['period_end'] ?? null,
        );

        if (! $invoice instanceof MonthlyInvoice) {
            return back()->with('warning', 'Tidak ada Nota terkirim yang memenuhi syarat dan belum masuk invoice pada periode tersebut (mencegah invoice kosong atau duplikasi).');
        }

        return redirect()
            ->route('monthly-invoices.show', $invoice)
            ->with('success', "Draf invoice {$invoice->invoice_number} disiapkan dari {$invoice->nota_count} Nota. Periksa rincian sebelum menerbitkan.");
    }

    public function show(MonthlyInvoice $monthlyInvoice): InertiaResponse
    {
        $monthlyInvoice->load([
            'customer',
            'creator:id,name',
            'issuer:id,name',
            'sender:id,name',
            'payer:id,name',
            'supplyOrders' => static fn ($q) => $q->orderByRaw('COALESCE(DATE(delivered_at), delivery_date)')->orderBy('id'),
            'supplyOrders.items',
            'supplyOrders.intake:id,external_po_number',
        ]);

        $periodIds = $monthlyInvoice->supplyOrders
            ->flatMap(static fn (SupplyOrder $o) => $o->items->pluck('price_period_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $periodLabelsById = [];
        if ($periodIds !== []) {
            $periodRows = DB::table('price_periods')
                ->whereIn('id', $periodIds)
                ->get(['id', 'starts_on', 'ends_on']);

            foreach ($periodRows as $row) {
                $periodLabelsById[(int) $row->id] = "{$row->starts_on} s.d. {$row->ends_on}";
            }
        }

        $today = today();
        $hasPaymentProof = $monthlyInvoice->payment_proof_path !== null
            && Storage::disk('local')->exists($monthlyInvoice->payment_proof_path);
        $canDiscardDraft = $monthlyInvoice->isDraft();

        return Inertia::render('MonthlyInvoices/Show', [
            'invoice' => [
                'id' => $monthlyInvoice->id,
                'invoice_number' => $monthlyInvoice->invoice_number,
                'customer_id' => $monthlyInvoice->customer_id,
                'customer_name' => $monthlyInvoice->customer?->name ?? '-',
                'customer_city' => $monthlyInvoice->customer?->city,
                'customer_address' => $monthlyInvoice->customer?->address,
                'billing_period' => $monthlyInvoice->billing_period,
                'period_start' => $monthlyInvoice->resolvedPeriodStart()?->toDateString(),
                'period_end' => $monthlyInvoice->resolvedPeriodEnd()?->toDateString(),
                'period_label' => $monthlyInvoice->periodLabel(),
                'is_custom_period' => $monthlyInvoice->isCustomPeriod(),
                'issue_date' => $monthlyInvoice->issue_date->toDateString(),
                'due_date' => $monthlyInvoice->due_date->toDateString(),
                'payment_term_days' => $monthlyInvoice->resolvedPaymentTermDays(),
                'status' => $monthlyInvoice->status,
                'status_label' => $monthlyInvoice->statusLabel(),
                'can_discard_draft' => $canDiscardDraft,
                'nota_subtotal' => $monthlyInvoice->notaSubtotal(),
                'adjustment_amount' => round((float) ($monthlyInvoice->adjustment_amount ?? 0), 2),
                'total_amount' => round((float) $monthlyInvoice->total_amount, 2),
                'nota_count' => (int) $monthlyInvoice->nota_count,
                'is_overdue' => $monthlyInvoice->isOverdue($today),
                'overdue_days' => $monthlyInvoice->overdueDays($today),
                'issued_at' => $monthlyInvoice->issued_at?->locale('id')->translatedFormat('d M Y H:i'),
                'issued_by_name' => $monthlyInvoice->issuer?->name,
                'sent_at' => $monthlyInvoice->sent_at?->locale('id')->translatedFormat('d M Y H:i'),
                'sent_by_name' => $monthlyInvoice->sender?->name,
                'paid_at' => $monthlyInvoice->paid_at?->locale('id')->translatedFormat('d M Y H:i'),
                'paid_date' => $monthlyInvoice->paid_date?->toDateString(),
                'paid_amount' => $monthlyInvoice->paid_amount !== null ? round((float) $monthlyInvoice->paid_amount, 2) : null,
                'paid_by_name' => $monthlyInvoice->payer?->name,
                'payment_reference' => $monthlyInvoice->payment_reference,
                'has_payment_proof' => $hasPaymentProof,
                'payment_proof_name' => $hasPaymentProof ? $monthlyInvoice->payment_proof_name : null,
                'payment_proof_url' => $hasPaymentProof ? route('monthly-invoices.payment-proof', $monthlyInvoice) : null,
                'payment_check_note' => $monthlyInvoice->payment_check_note,
                'notes' => $monthlyInvoice->notes,
                'pdf_url' => route('monthly-invoices.pdf', $monthlyInvoice),
                'audit_trail' => is_array($monthlyInvoice->audit_trail) ? array_values($monthlyInvoice->audit_trail) : [],
                'orders' => $monthlyInvoice->supplyOrders->map(static function (SupplyOrder $o) use ($periodLabelsById): array {
                    $labels = $o->items
                        ->pluck('price_period_id')
                        ->filter()
                        ->unique()
                        ->map(static fn ($id): ?string => $periodLabelsById[(int) $id] ?? null)
                        ->filter()
                        ->values()
                        ->all();

                    return [
                        'id' => $o->id,
                        'order_number' => $o->order_number,
                        'nota_number' => $o->nota_number,
                        'external_po_number' => $o->external_po_number,
                        'intake_id' => $o->intake_id,
                        'order_date' => $o->order_date->toDateString(),
                        'realization_date' => $o->delivered_at?->toDateString(),
                        'scheduled_delivery_date' => $o->delivery_date->toDateString(),
                        'status' => $o->status,
                        'items_count' => $o->items->count(),
                        'total_sell_amount' => round((float) $o->total_sell_amount, 2),
                        'billing_dispute_reason' => $o->billing_dispute_reason,
                        'price_period_labels' => $labels,
                        'order_url' => route('supply-orders.show', $o),
                        'nota_pdf_url' => $o->nota_number ? route('supply-orders.nota-pdf', $o) : null,
                        'intake_url' => $o->intake_id !== null ? route('order-intakes.review', $o->intake_id) : null,
                    ];
                })->values()->all(),
            ],
            'today' => $today->toDateString(),
        ]);
    }

    public function refreshDraft(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $this->invoiceService->refreshDraft($monthlyInvoice, $actor);

        if ($result['added_count'] === 0 && $result['removed_count'] === 0) {
            return back()->with('info', 'Draf sudah sinkron. Tidak ada nota baru atau nota yang perlu dilepas.');
        }

        return back()->with('success', "Draf diperbarui: {$result['added_count']} nota ditambahkan, {$result['removed_count']} nota dilepas.");
    }

    public function discardDraft(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $this->invoiceService->discardDraft($monthlyInvoice, $actor);

        return redirect()
            ->route('monthly-invoices.index')
            ->with('success', "Draf {$result['invoice_number']} dibuang dan {$result['detached_count']} nota dilepas kembali.");
    }

    public function issue(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        $validated = $request->validate([
            'issue_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'issue_date.before_or_equal' => 'Tanggal terbit tidak boleh melebihi hari ini.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->invoiceService->issue(
            $monthlyInvoice,
            $actor,
            $validated['issue_date'] ?? null,
            $request->exists('notes') ? (string) ($validated['notes'] ?? '') : null,
        );

        if (! $result['changed']) {
            return back()->with('info', "Invoice {$monthlyInvoice->invoice_number} sudah diterbitkan sebelumnya.");
        }

        return back()->with('success', "Invoice {$monthlyInvoice->invoice_number} resmi diterbitkan. Piutang tercatat.");
    }

    public function markSent(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        $validated = $request->validate([
            'sent_note' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->invoiceService->markSent($monthlyInvoice, $actor, $validated['sent_note'] ?? null);

        if (! $result['changed']) {
            return back()->with('info', "Invoice {$monthlyInvoice->invoice_number} sudah berstatus {$result['invoice']->statusLabel()}.");
        }

        return back()->with('success', "Invoice {$monthlyInvoice->invoice_number} ditandai Terkirim.");
    }

    public function storeCorrection(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        $validated = $request->validate([
            'delta_amount' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'operation_id' => ['required', 'string', 'min:3', 'max:64'],
        ], [
            'delta_amount.not_in' => 'Nominal koreksi tidak boleh 0.',
            'reason.required' => 'Alasan koreksi wajib diisi.',
            'operation_id.required' => 'ID operasi koreksi wajib disertakan untuk mencegah duplikasi.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->invoiceService->recordCorrection(
            $monthlyInvoice,
            (float) $validated['delta_amount'],
            $validated['reason'],
            $actor,
            (string) $validated['operation_id'],
        );

        if (! $result['applied']) {
            return back()->with('info', 'Koreksi ini sudah tercatat sebelumnya.');
        }

        return back()->with('success', "Koreksi tagihan {$monthlyInvoice->invoice_number} tersimpan beserta jejak audit.");
    }

    public function uploadPaymentProof(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        $request->validate([
            'payment_proof' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp'],
        ], [
            'payment_proof.mimes' => 'Bukti transfer harus berupa PDF, JPG, JPEG, PNG, atau WEBP.',
            'payment_proof.extensions' => 'Ekstensi file bukti transfer harus PDF, JPG, JPEG, PNG, atau WEBP.',
            'payment_proof.max' => 'Ukuran file bukti transfer maksimal 5 MB.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $this->invoiceService->attachPaymentProof($monthlyInvoice, $request->file('payment_proof'), $actor);

        return back()->with('info', 'Bukti transfer tersimpan privat. Invoice tetap belum lunas sampai dana diverifikasi.');
    }

    public function paymentProof(MonthlyInvoice $monthlyInvoice): StreamedResponse
    {
        if ($monthlyInvoice->payment_proof_path === null || ! Storage::disk('local')->exists($monthlyInvoice->payment_proof_path)) {
            abort(404, 'Bukti pembayaran tidak ditemukan.');
        }

        $rawName = $monthlyInvoice->payment_proof_name ?: basename($monthlyInvoice->payment_proof_path);
        $safeName = preg_replace('/["\r\n\\\\\/]+/', '_', $rawName) ?: 'bukti-pembayaran';
        $storedExt = strtolower((string) pathinfo($monthlyInvoice->payment_proof_path, PATHINFO_EXTENSION));
        $baseName = trim((string) pathinfo($safeName, PATHINFO_FILENAME));
        $downloadName = $baseName !== '' ? $baseName : 'bukti-pembayaran';
        if ($storedExt !== '') {
            $downloadName .= '.'.$storedExt;
        }

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];

        if ($storedExt === 'pdf') {
            return Storage::disk('local')->download($monthlyInvoice->payment_proof_path, $downloadName, $headers);
        }

        return Storage::disk('local')->response($monthlyInvoice->payment_proof_path, $downloadName, $headers);
    }

    public function markPaid(Request $request, MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        $validated = $request->validate([
            'paid_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payment_proof' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp'],
        ], [
            'paid_date.required' => 'Tanggal bayar wajib diisi.',
            'paid_date.before_or_equal' => 'Tanggal bayar tidak boleh melebihi hari ini.',
            'paid_amount.required' => 'Nominal dana masuk wajib diisi.',
            'payment_proof.mimes' => 'Bukti transfer harus berupa PDF, JPG, JPEG, PNG, atau WEBP.',
            'payment_proof.extensions' => 'Ekstensi file bukti transfer harus PDF, JPG, JPEG, PNG, atau WEBP.',
            'payment_proof.max' => 'Ukuran file bukti transfer maksimal 5 MB.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->invoiceService->recordPayment(
            $monthlyInvoice,
            $validated,
            $actor,
            $request->file('payment_proof'),
        );

        return match ($result['outcome']) {
            'paid' => back()->with('success', $result['message']),
            'already_paid' => back()->with('info', $result['message']),
            default => back()->with('warning', $result['message']),
        };
    }

    /** @return array{invoice: MonthlyInvoice, printedAt: Carbon, ownerSignatureDataUri: string|null} */
    private function invoiceDocumentData(Request $request, MonthlyInvoice $monthlyInvoice): array
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->isCustomer()) {
            if ((int) $user->customer_id !== (int) $monthlyInvoice->customer_id) {
                abort(403, 'Akses Ditolak: Invoice ini milik rumah sakit lain.');
            }

            $monthlyInvoice->loadMissing('customer:id,is_active');
            if (! ($monthlyInvoice->customer?->is_active ?? false)) {
                abort(403, 'Profil rumah sakit Anda sedang nonaktif.');
            }

            if (! $monthlyInvoice->isFinal()) {
                abort(403, 'Akses Ditolak: Draf invoice belum diterbitkan untuk rumah sakit.');
            }
        }

        $monthlyInvoice->load([
            'customer',
            'supplyOrders' => static fn ($q) => $q->orderByRaw('COALESCE(DATE(delivered_at), delivery_date)')->orderBy('id'),
            'supplyOrders.items',
        ]);

        return [
            'invoice' => $monthlyInvoice,
            'printedAt' => now(),
            'ownerSignatureDataUri' => $monthlyInvoice->isDraft() ? null : app(OwnerSignatureService::class)->resolveDataUri(),
        ];
    }

    public function pdf(Request $request, MonthlyInvoice $monthlyInvoice): Response
    {
        $data = $this->invoiceDocumentData($request, $monthlyInvoice);
        $pdf = Pdf::loadView('pdf.ptmas-invoice', $data)->setPaper('a4', 'portrait');

        return $pdf->stream($monthlyInvoice->invoice_number.'.pdf')->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request, MonthlyInvoice $monthlyInvoice): Response
    {
        $user = $request->user();
        $data = $this->invoiceDocumentData($request, $monthlyInvoice);
        $data['canPersistOwnerSig'] = ! $monthlyInvoice->isDraft()
            && (method_exists($user, 'isSuperAdmin') ? $user->isSuperAdmin() : $user->isAdmin());
        $data['backUrl'] = $user->isCustomer()
            ? route('portal.invoices.index')
            : route('monthly-invoices.show', $monthlyInvoice);

        return response()->view('reports.invoice-print', $data)->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array<string, mixed>
     */
    public static function serializeInvoiceRow(MonthlyInvoice $inv, ?Carbon $today = null, bool $includeNotes = true): array
    {
        $row = [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'customer_id' => $inv->customer_id,
            'customer_name' => $inv->customer?->name ?? '-',
            'customer_city' => $inv->customer?->city,
            'billing_period' => $inv->billing_period,
            'period_start' => $inv->resolvedPeriodStart()?->toDateString(),
            'period_end' => $inv->resolvedPeriodEnd()?->toDateString(),
            'period_label' => $inv->periodLabel(),
            'is_custom_period' => $inv->isCustomPeriod(),
            'issue_date' => $inv->issue_date->toDateString(),
            'due_date' => $inv->due_date->toDateString(),
            'payment_term_days' => $inv->resolvedPaymentTermDays(),
            'status' => $inv->status,
            'status_label' => $inv->statusLabel(),
            'nota_subtotal' => $inv->notaSubtotal(),
            'adjustment_amount' => round((float) ($inv->adjustment_amount ?? 0), 2),
            'total_amount' => round((float) $inv->total_amount, 2),
            'nota_count' => (int) $inv->nota_count,
            'is_overdue' => $inv->isOverdue($today),
            'overdue_days' => $inv->overdueDays($today),
            'paid_at' => $inv->paid_at?->toDateTimeString(),
            'paid_date' => $inv->paid_date?->toDateString(),
            'paid_amount' => $inv->paid_amount !== null ? round((float) $inv->paid_amount, 2) : null,
        ];

        if ($includeNotes) {
            $row['notes'] = $inv->notes;
        }

        return $row;
    }
}
