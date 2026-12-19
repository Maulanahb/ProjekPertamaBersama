<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\MonthlyInvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MonthlyInvoiceController extends Controller
{
    public function __construct(
        private readonly MonthlyInvoiceService $invoiceService,
    ) {}

    public function index(): InertiaResponse
    {
        $invoices = MonthlyInvoice::query()
            ->with('customer:id,name,city')
            ->latest('id')
            ->get()
            ->map(static fn (MonthlyInvoice $inv): array => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'customer_id' => $inv->customer_id,
                'customer_name' => $inv->customer?->name ?? '-',
                'customer_city' => $inv->customer?->city,
                'billing_period' => $inv->billing_period,
                'issue_date' => $inv->issue_date->toDateString(),
                'due_date' => $inv->due_date->toDateString(),
                'status' => $inv->status,
                'total_amount' => (float) $inv->total_amount,
                'nota_count' => (int) $inv->nota_count,
                'paid_at' => $inv->paid_at?->toDateTimeString(),
                'notes' => $inv->notes,
            ])
            ->values()
            ->all();

        $defaultPeriod = now()->format('Y-m');
        $periodStart = now()->startOfMonth()->toDateString();
        $periodEnd = now()->endOfMonth()->toDateString();

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'payment_term_days'])
            ->map(static function (Customer $c) use ($periodStart, $periodEnd): array {
                $unbilled = SupplyOrder::query()
                    ->where('customer_id', $c->id)
                    ->whereNull('monthly_invoice_id')
                    ->where('status', 'delivered')
                    ->whereDate('delivery_date', '>=', $periodStart)
                    ->whereDate('delivery_date', '<=', $periodEnd)
                    ->get();

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'city' => $c->city,
                    'payment_term_days' => (int) ($c->payment_term_days ?? 30),
                    'unbilled_nota_count' => $unbilled->count(),
                    'unbilled_total' => (float) $unbilled->sum('total_sell_amount'),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('MonthlyInvoices/Index', [
            'invoices' => $invoices,
            'customers' => $customers,
            'defaultPeriod' => $defaultPeriod,
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'billing_period' => ['required', 'regex:'.MonthlyInvoiceService::PERIOD_PATTERN],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'billing_period.regex' => 'Format periode penagihan harus YYYY-MM (contoh: 2026-12).',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $invoice = $this->invoiceService->generateForCustomerPeriod(
            (int) $validated['customer_id'],
            $validated['billing_period'],
            $actor,
            $validated['notes'] ?? null,
        );

        if (! $invoice instanceof MonthlyInvoice) {
            return back()->with('warning', 'Tidak ada Nota terkirim/terkonfirmasi baru yang belum masuk invoice pada periode tersebut (mencegah duplikasi).');
        }

        return redirect()
            ->route('monthly-invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} berhasil dibuat dari {$invoice->nota_count} Nota tanpa selisih.");
    }

    public function show(MonthlyInvoice $monthlyInvoice): InertiaResponse
    {
        $monthlyInvoice->load(['customer', 'supplyOrders.items']);

        return Inertia::render('MonthlyInvoices/Show', [
            'invoice' => [
                'id' => $monthlyInvoice->id,
                'invoice_number' => $monthlyInvoice->invoice_number,
                'customer_name' => $monthlyInvoice->customer?->name ?? '-',
                'customer_city' => $monthlyInvoice->customer?->city,
                'customer_address' => $monthlyInvoice->customer?->address,
                'billing_period' => $monthlyInvoice->billing_period,
                'issue_date' => $monthlyInvoice->issue_date->toDateString(),
                'due_date' => $monthlyInvoice->due_date->toDateString(),
                'status' => $monthlyInvoice->status,
                'total_amount' => (float) $monthlyInvoice->total_amount,
                'nota_count' => (int) $monthlyInvoice->nota_count,
                'paid_at' => $monthlyInvoice->paid_at?->locale('id')->translatedFormat('d M Y H:i'),
                'notes' => $monthlyInvoice->notes,
                'pdf_url' => route('monthly-invoices.pdf', $monthlyInvoice),
                'orders' => $monthlyInvoice->supplyOrders->map(static fn (SupplyOrder $o): array => [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'nota_number' => $o->nota_number,
                    'external_po_number' => $o->external_po_number,
                    'delivery_date' => $o->delivery_date->toDateString(),
                    'items_count' => $o->items->count(),
                    'total_sell_amount' => (float) $o->total_sell_amount,
                ])->values()->all(),
            ],
        ]);
    }

    public function markPaid(MonthlyInvoice $monthlyInvoice): RedirectResponse
    {
        $updated = MonthlyInvoice::query()
            ->whereKey($monthlyInvoice->id)
            ->where('status', '!=', 'paid')
            ->update(['status' => 'paid', 'paid_at' => now()]);

        if ($updated === 0) {
            return back()->with('info', "Invoice {$monthlyInvoice->invoice_number} sudah berstatus lunas.");
        }

        return back()->with('success', "Invoice {$monthlyInvoice->invoice_number} ditandai LUNAS.");
    }

    public function pdf(Request $request, MonthlyInvoice $monthlyInvoice): Response
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->isCustomer() && (int) $user->customer_id !== (int) $monthlyInvoice->customer_id) {
            abort(403, 'Akses Ditolak: Invoice ini milik rumah sakit lain.');
        }

        $monthlyInvoice->load(['customer', 'supplyOrders.items']);

        $pdf = Pdf::loadView('pdf.ptmas-invoice', [
            'invoice' => $monthlyInvoice,
            'printedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream($monthlyInvoice->invoice_number.'.pdf');
    }
}
