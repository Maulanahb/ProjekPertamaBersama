<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\IngredientPriceLog;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TransactionHistoryController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'type' => ['nullable', 'in:all,po,purchase,delivery,price,invoice'],
            'status' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $customerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;
        $type = (string) ($validated['type'] ?? 'all');
        $statusFilter = trim((string) ($validated['status'] ?? ''));
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        $search = mb_strtolower(trim((string) ($validated['search'] ?? '')));

        $entries = [];
        $fromBoundary = $from !== null
            ? Carbon::createFromFormat('Y-m-d', $from, $tz)->startOfDay()->format('Y-m-d H:i:s')
            : null;
        $toBoundary = $to !== null
            ? Carbon::createFromFormat('Y-m-d', $to, $tz)->endOfDay()->format('Y-m-d H:i:s')
            : null;

        $applySqlDateRange = static function ($query, string $coalesceExpr) use ($fromBoundary, $toBoundary) {
            if ($fromBoundary !== null) {
                $query->whereRaw("{$coalesceExpr} >= ?", [$fromBoundary]);
            }
            if ($toBoundary !== null) {
                $query->whereRaw("{$coalesceExpr} <= ?", [$toBoundary]);
            }

            return $query;
        };

        $inDateRange = static function (?Carbon $timestamp) use ($from, $to, $tz): bool {
            if (! $timestamp instanceof Carbon) {
                return $from === null && $to === null;
            }
            $isoDate = $timestamp->copy()->timezone($tz)->toDateString();
            if ($from !== null && $isoDate < $from) {
                return false;
            }
            if ($to !== null && $isoDate > $to) {
                return false;
            }

            return true;
        };

        // 1. Riwayat PO (OrderIntake)
        if ($type === 'all' || $type === 'po') {
            $intakesQuery = OrderIntake::query()
                ->where('status', '!=', 'customer_draft')
                ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
                ->with(['customer:id,name', 'uploader:id,name', 'reviewer:id,name', 'approver:id,name']);
            $applySqlDateRange($intakesQuery, 'COALESCE(approved_at, reviewed_at, created_at)');
            $intakes = $intakesQuery->latest('id')->limit(100)->get();

            foreach ($intakes as $intake) {
                $ts = $intake->approved_at ?? $intake->reviewed_at ?? $intake->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $poNum = (string) (($intake->parsed_payload['po_number'] ?? null)
                    ?: $intake->external_po_number
                    ?: sprintf('PO-%06d', $intake->id));
                $actor = $intake->status === 'approved'
                    ? ($intake->approver?->name ?? $intake->uploader?->name ?? 'Sistem')
                    : ($intake->reviewer?->name ?? $intake->uploader?->name ?? 'Sistem');
                $statusLabel = match ($intake->status) {
                    'approved' => 'Disetujui',
                    'rejected' => 'Ditolak',
                    default => 'Perlu Ditinjau',
                };
                $entries[] = [
                    'id' => "po-{$intake->id}",
                    'type' => 'po',
                    'type_label' => 'PO Masuk',
                    'reference' => $poNum,
                    'customer_id' => $intake->customer_id,
                    'customer_name' => $intake->customer?->name ?? '-',
                    'summary' => trim(($intake->nota_category ? "Peruntukan {$intake->nota_category} · " : '').count((array) ($intake->parsed_payload['items'] ?? [])).' baris bahan'),
                    'amount' => null,
                    'status' => $intake->status,
                    'status_label' => $statusLabel,
                    'actor_name' => $actor,
                    'timestamp' => $ts?->copy()->timezone($tz)->toIso8601String() ?? '',
                    'timestamp_label' => $ts?->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                    'date_iso' => $ts?->copy()->timezone($tz)->toDateString() ?? '',
                    'detail_url' => route('order-intakes.review', $intake),
                    'detail_route' => 'order-intakes.review',
                ];
            }
        }

        // 2. Riwayat Pembelian (MaterialReceipt — hanya ketika tidak memfilter RS tertentu)
        if (($type === 'all' || $type === 'purchase') && $customerId === null) {
            $receiptsQuery = MaterialReceipt::query()
                ->with(['supplier:id,name', 'creator:id,name', 'confirmer:id,name', 'details:id,material_receipt_id,quantity,unit_price,ingredient_name_snapshot']);
            $applySqlDateRange($receiptsQuery, 'COALESCE(confirmed_at, created_at)');
            $receipts = $receiptsQuery->latest('id')->limit(100)->get();

            foreach ($receipts as $receipt) {
                $ts = $receipt->confirmed_at ?? $receipt->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $totalBuy = round($receipt->details->sum(static fn ($d): float => (float) $d->quantity * (float) $d->unit_price), 2);
                $statusVal = (string) ($receipt->status instanceof \BackedEnum ? $receipt->status->value : $receipt->status);
                $statusLabel = $receipt->resolvedStatus()->shortLabel();
                $entries[] = [
                    'id' => "rc-{$receipt->id}",
                    'type' => 'purchase',
                    'type_label' => 'Pembelian',
                    'reference' => $receipt->receipt_number,
                    'customer_id' => null,
                    'customer_name' => $receipt->resolvedSupplierName() ?? 'Pembelian Pasar Langsung',
                    'summary' => $receipt->details->count().' item · '.$receipt->details->take(3)->pluck('ingredient_name_snapshot')->filter()->implode(', '),
                    'amount' => $totalBuy,
                    'status' => $statusVal,
                    'status_label' => $statusLabel,
                    'actor_name' => $receipt->confirmer?->name ?? $receipt->creator?->name ?? 'Admin',
                    'timestamp' => $ts?->copy()->timezone($tz)->toIso8601String() ?? '',
                    'timestamp_label' => $ts?->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                    'date_iso' => $ts?->copy()->timezone($tz)->toDateString() ?? '',
                    'detail_url' => route('material-receipts.show', $receipt),
                    'detail_route' => 'material-receipts.show',
                ];
            }
        }

        // 3. Riwayat Packing & Nota (SupplyOrder)
        if ($type === 'all' || $type === 'delivery') {
            $ordersQuery = SupplyOrder::query()
                ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
                ->with(['customer:id,name', 'confirmer:id,name', 'creator:id,name'])
                ->withCount('items');
            $applySqlDateRange($ordersQuery, 'COALESCE(delivered_at, confirmed_at, created_at)');
            $orders = $ordersQuery->latest('id')->limit(100)->get();

            $delivererIds = $orders->pluck('delivered_by')->filter()->unique()->all();
            $delivererNames = $delivererIds !== []
                ? User::query()->whereIn('id', $delivererIds)->pluck('name', 'id')
                : collect();

            foreach ($orders as $order) {
                $ts = $order->delivered_at ?? $order->confirmed_at ?? $order->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $statusLabel = match ($order->status) {
                    'delivered' => 'Nota Final',
                    'preparing' => 'Sedang Packing',
                    'confirmed' => 'Siap Packing',
                    'cancelled' => 'Dibatalkan',
                    default => 'Menunggu',
                };
                $actor = $order->delivered_by
                    ? ($delivererNames[$order->delivered_by] ?? 'Admin')
                    : ($order->confirmer?->name ?? $order->creator?->name ?? 'Sistem');
                $entries[] = [
                    'id' => "so-{$order->id}",
                    'type' => 'delivery',
                    'type_label' => $order->status === 'delivered' ? 'Nota Harian' : 'Packing',
                    'reference' => $order->nota_number ?: $order->order_number,
                    'customer_id' => $order->customer_id,
                    'customer_name' => $order->customer?->name ?? '-',
                    'summary' => trim(($order->nota_category ? "{$order->nota_category} · " : '')."{$order->items_count} bahan · {$order->order_number}"),
                    'amount' => round((float) $order->total_sell_amount, 2),
                    'status' => $order->status,
                    'status_label' => $statusLabel,
                    'actor_name' => (string) $actor,
                    'timestamp' => $ts?->copy()->timezone($tz)->toIso8601String() ?? '',
                    'timestamp_label' => $ts?->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                    'date_iso' => $ts?->copy()->timezone($tz)->toDateString() ?? '',
                    'detail_url' => route('supply-orders.show', $order),
                    'detail_route' => 'supply-orders.show',
                ];
            }
        }

        // 4. Riwayat Perubahan Harga (IngredientPriceLog)
        if (($type === 'all' || $type === 'price') && $customerId === null) {
            $priceLogsQuery = IngredientPriceLog::query()
                ->with(['ingredient:id,name,unit', 'changer:id,name']);
            $applySqlDateRange($priceLogsQuery, 'COALESCE(recorded_at, created_at)');
            $priceLogs = $priceLogsQuery->latest('recorded_at')->latest('id')->limit(100)->get();

            foreach ($priceLogs as $log) {
                $ts = $log->recorded_at ?? $log->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $isContract = $log->price_type === 'sell_contract';
                $entries[] = [
                    'id' => "price-{$log->id}",
                    'type' => 'price',
                    'type_label' => $isContract ? 'Harga Kontrak' : 'Harga Pasar',
                    'reference' => $log->ingredient?->name ?? 'Bahan #'.$log->ingredient_id,
                    'customer_id' => null,
                    'customer_name' => $isContract ? 'Kontrak RS' : 'Harga Pasar Internal',
                    'summary' => sprintf(
                        'Rp%s -> Rp%s/%s · %s',
                        number_format((float) $log->old_price, 0, ',', '.'),
                        number_format((float) $log->new_price, 0, ',', '.'),
                        $log->ingredient?->unit ?? '-',
                        $log->reason ?: 'Pembaruan harga',
                    ),
                    'amount' => round((float) $log->new_price, 2),
                    'status' => 'updated',
                    'status_label' => 'Diperbarui',
                    'actor_name' => $log->changer?->name ?? 'Admin',
                    'timestamp' => $ts?->copy()->timezone($tz)->toIso8601String() ?? '',
                    'timestamp_label' => $ts?->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                    'date_iso' => $ts?->copy()->timezone($tz)->toDateString() ?? '',
                    'detail_url' => route('admin.price-periods.index'),
                    'detail_route' => 'admin.price-periods.index',
                ];
            }
        }

        // 5. Riwayat Invoice & Pembayaran (MonthlyInvoice)
        if ($type === 'all' || $type === 'invoice') {
            $invoicesQuery = MonthlyInvoice::query()
                ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
                ->with(['customer:id,name', 'creator:id,name', 'issuer:id,name', 'sender:id,name', 'payer:id,name']);
            $applySqlDateRange($invoicesQuery, 'COALESCE(paid_at, sent_at, issued_at, created_at)');
            $invoices = $invoicesQuery->latest('id')->limit(100)->get();

            foreach ($invoices as $invoice) {
                $ts = $invoice->paid_at ?? $invoice->sent_at ?? $invoice->issued_at ?? $invoice->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $actor = $invoice->payer?->name
                    ?? $invoice->sender?->name
                    ?? $invoice->issuer?->name
                    ?? $invoice->creator?->name
                    ?? 'Admin';
                $entries[] = [
                    'id' => "inv-{$invoice->id}",
                    'type' => 'invoice',
                    'type_label' => $invoice->isPaid() ? 'Pembayaran' : 'Invoice',
                    'reference' => $invoice->invoice_number,
                    'customer_id' => $invoice->customer_id,
                    'customer_name' => $invoice->customer?->name ?? '-',
                    'summary' => "Periode {$invoice->billing_period} · {$invoice->nota_count} nota".($invoice->payment_reference ? " · Ref {$invoice->payment_reference}" : ''),
                    'amount' => round((float) $invoice->total_amount, 2),
                    'status' => $invoice->status,
                    'status_label' => $invoice->statusLabel(),
                    'actor_name' => $actor,
                    'timestamp' => $ts?->copy()->timezone($tz)->toIso8601String() ?? '',
                    'timestamp_label' => $ts?->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                    'date_iso' => $ts?->copy()->timezone($tz)->toDateString() ?? '',
                    'detail_url' => route('monthly-invoices.show', $invoice),
                    'detail_route' => 'monthly-invoices.show',
                ];
            }
        }

        // Filter status & pencarian teks
        $filtered = array_values(array_filter($entries, static function (array $entry) use ($statusFilter, $search): bool {
            if ($statusFilter !== '' && $entry['status'] !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $entry['reference'],
                    $entry['customer_name'],
                    $entry['summary'],
                    $entry['actor_name'],
                    $entry['type_label'],
                    $entry['status_label'],
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        usort($filtered, static fn (array $a, array $b): int => strcmp($b['timestamp'], $a['timestamp']));
        $limited = array_slice($filtered, 0, 200);

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        return Inertia::render('TransactionHistory/Index', [
            'entries' => $limited,
            'totalCount' => count($filtered),
            'customers' => $customers,
            'filters' => [
                'customer_id' => $customerId !== null ? (string) $customerId : '',
                'type' => $type,
                'status' => $statusFilter,
                'from' => $from ?? '',
                'to' => $to ?? '',
                'search' => trim((string) ($validated['search'] ?? '')),
            ],
        ]);
    }
}
