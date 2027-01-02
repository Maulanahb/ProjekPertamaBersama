<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\IngredientPriceLog;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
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

        $historyRows = function (Builder $query, string $coalesceExpr) use ($fromBoundary, $toBoundary, $statusFilter, $search): LazyCollection {
            if ($statusFilter !== '' && ! ($query->getModel() instanceof IngredientPriceLog)) {
                $query->where('status', $statusFilter);
            }
            if ($search !== '') {
                $this->filterSearchCandidates($query, $search);
            }
            if ($fromBoundary !== null) {
                $query->whereRaw("{$coalesceExpr} >= ?", [$fromBoundary]);
            }
            if ($toBoundary !== null) {
                $query->whereRaw("{$coalesceExpr} <= ?", [$toBoundary]);
            }

            return $query->orderByRaw("{$coalesceExpr} DESC")->latest('id')->lazy(100);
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

        // A related name or note can match SQL without appearing in the displayed entry.
        // Only count verified matches towards the per-source limit.
        $append = static function (array $entry) use (&$entries, $statusFilter, $search): bool {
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

            $entries[] = $entry;

            return true;
        };

        // 1. Riwayat PO (OrderIntake)
        if ($type === 'all' || $type === 'po') {
            $intakesQuery = OrderIntake::query()
                ->where('status', '!=', 'customer_draft')
                ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
                ->with(['customer:id,name', 'uploader:id,name', 'reviewer:id,name', 'approver:id,name']);
            $intakes = $historyRows($intakesQuery, 'COALESCE(approved_at, reviewed_at, created_at)');
            $remaining = 100;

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
                if ($append([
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
                ]) && --$remaining === 0) {
                    break;
                }
            }
        }

        // 2. Riwayat Pembelian (MaterialReceipt — hanya ketika tidak memfilter RS tertentu)
        if (($type === 'all' || $type === 'purchase') && $customerId === null) {
            $receiptsQuery = MaterialReceipt::query()
                ->with(['supplier:id,name', 'creator:id,name', 'confirmer:id,name', 'details:id,material_receipt_id,quantity,unit_price,ingredient_name_snapshot']);
            $receipts = $historyRows($receiptsQuery, 'COALESCE(confirmed_at, created_at)');
            $remaining = 100;

            foreach ($receipts as $receipt) {
                $ts = $receipt->confirmed_at ?? $receipt->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $totalBuy = round($receipt->details->sum(static fn ($d): float => (float) $d->quantity * (float) $d->unit_price), 2);
                $statusVal = (string) ($receipt->status instanceof \BackedEnum ? $receipt->status->value : $receipt->status);
                $statusLabel = $receipt->resolvedStatus()->shortLabel();
                if ($append([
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
                ]) && --$remaining === 0) {
                    break;
                }
            }
        }

        // 3. Riwayat Packing & Nota (SupplyOrder)
        if ($type === 'all' || $type === 'delivery') {
            $ordersQuery = SupplyOrder::query()
                ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
                ->with(['customer:id,name', 'confirmer:id,name', 'creator:id,name'])
                ->withCount('items')
                ->addSelect(['deliverer_name' => User::query()->select('name')->whereColumn('users.id', 'supply_orders.delivered_by')]);
            $orders = $historyRows($ordersQuery, 'COALESCE(delivered_at, confirmed_at, created_at)');
            $remaining = 100;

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
                    ? ($order->deliverer_name ?? 'Admin')
                    : ($order->confirmer?->name ?? $order->creator?->name ?? 'Sistem');
                if ($append([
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
                ]) && --$remaining === 0) {
                    break;
                }
            }
        }

        // 4. Riwayat Perubahan Harga (IngredientPriceLog)
        if (($type === 'all' || $type === 'price') && $customerId === null && in_array($statusFilter, ['', 'updated'], true)) {
            $priceLogsQuery = IngredientPriceLog::query()
                ->with(['ingredient:id,name,unit', 'changer:id,name']);
            $priceLogs = $historyRows($priceLogsQuery, 'COALESCE(recorded_at, created_at)');
            $remaining = 100;

            foreach ($priceLogs as $log) {
                $ts = $log->recorded_at ?? $log->created_at;
                if (! $inDateRange($ts)) {
                    continue;
                }
                $isContract = $log->price_type === 'sell_contract';
                if ($append([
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
                ]) && --$remaining === 0) {
                    break;
                }
            }
        }

        // 5. Riwayat Invoice & Pembayaran (MonthlyInvoice)
        if ($type === 'all' || $type === 'invoice') {
            $invoicesQuery = MonthlyInvoice::query()
                ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
                ->with(['customer:id,name', 'creator:id,name', 'issuer:id,name', 'sender:id,name', 'payer:id,name']);
            $invoices = $historyRows($invoicesQuery, 'COALESCE(paid_at, sent_at, issued_at, created_at)');
            $remaining = 100;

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
                if ($append([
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
                ]) && --$remaining === 0) {
                    break;
                }
            }
        }

        usort($entries, static fn (array $a, array $b): int => strcmp($b['timestamp'], $a['timestamp']));
        $limited = array_slice($entries, 0, 200);

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        return Inertia::render('TransactionHistory/Index', [
            'entries' => $limited,
            'totalCount' => count($entries),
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

    private function filterSearchCandidates(Builder $query, string $search): void
    {
        // A phrase can span fields or comma-separated receipt items. Use its longest
        // fragment to narrow SQL candidates, then verify the full phrase in PHP.
        $words = preg_split('/[ ,]+/', $search, -1, PREG_SPLIT_NO_EMPTY);
        if (! $words) {
            return;
        }
        $word = collect($words)->sortByDesc(static fn (string $value): int => strlen($value))->first();
        $model = $query->getModel();
        [$columns, $relations, $labels] = match ($model::class) {
            OrderIntake::class => [
                ['external_po_number', 'parsed_payload->po_number', 'nota_category', 'notes'],
                ['customer', 'uploader', 'reviewer', 'approver'],
                'po masuk peruntukan ? baris bahan sistem -',
            ],
            MaterialReceipt::class => [
                ['receipt_number', 'supplier_name_snapshot', 'notes', 'confirmation_notes'],
                ['supplier', 'creator', 'confirmer', 'details.ingredient_name_snapshot'],
                'pembelian pasar langsung item ? admin menunggu konfirmasi terkonfirmasi ditolak dibatalkan',
            ],
            SupplyOrder::class => [
                ['nota_number', 'order_number', 'nota_category', 'notes'],
                ['customer', 'creator', 'confirmer'],
                'bahan ? admin sistem -',
            ],
            IngredientPriceLog::class => [
                ['reason'],
                ['ingredient', 'ingredient.unit', 'changer'],
                'bahan harga kontrak rs pasar internal pembaruan harga diperbarui admin ? ->',
            ],
            MonthlyInvoice::class => [
                ['invoice_number', 'payment_reference', 'billing_period', 'notes', 'status'],
                ['customer', 'creator', 'issuer', 'sender', 'payer'],
                'periode ? nota ref admin -',
            ],
        };

        // Counts and localized prices are formatted in PHP. SQLite LOWER is ASCII-only.
        if (str_contains($labels, $word) || ! mb_check_encoding($word, 'ASCII')
            || ctype_digit($word)
            || ($model instanceof IngredientPriceLog && preg_match('/[0-9.#\/]|^rp/', $word))) {
            return;
        }

        $pattern = '%'.addcslashes($word, '\\%_').'%';
        $like = static function (Builder $builder, string $column) use ($pattern): void {
            $wrapped = $builder->getQuery()->getGrammar()->wrap($column);
            $builder->orWhereRaw("LOWER({$wrapped}) LIKE ? ESCAPE '\\'", [$pattern]);
        };

        $query->where(static function (Builder $matches) use ($model, $word, $columns, $relations, $like): void {
            foreach ($columns as $column) {
                $like($matches, $column);
            }
            foreach ($relations as $field) {
                [$relation, $column] = array_pad(explode('.', $field), 2, 'name');
                $matches->orWhereHas($relation, static function (Builder $related) use ($like, $column): void {
                    $like($related, $column);
                });
            }

            if ($model instanceof OrderIntake && preg_match('/^(?:p?o-|-)\d*$/', $word)) {
                $matches->orWhereNull('external_po_number')->orWhereIn('external_po_number', ['', '0']);
            }
            if ($model instanceof SupplyOrder) {
                $users = User::query()->select('id');
                $like($users, 'name');
                $matches->orWhereIn('delivered_by', $users);
            }

            $statusLabels = match ($model::class) {
                OrderIntake::class => ['approved' => 'disetujui', 'rejected' => 'ditolak', '*' => 'perlu ditinjau'],
                SupplyOrder::class => ['delivered' => 'nota harian nota final', 'preparing' => 'packing sedang packing', 'confirmed' => 'packing siap packing', 'cancelled' => 'packing dibatalkan', '*' => 'packing menunggu'],
                MonthlyInvoice::class => ['draft' => 'invoice draf', 'issued' => 'invoice diterbitkan', 'sent' => 'invoice terkirim', 'paid' => 'pembayaran lunas', '*' => 'invoice'],
                default => [],
            };
            foreach ($statusLabels as $status => $label) {
                if (str_contains($label, $word)) {
                    if ($status === '*') {
                        $matches->orWhereNotIn('status', array_diff(array_keys($statusLabels), ['*']));
                    } else {
                        $matches->orWhere('status', $status);
                    }
                }
            }
        });
    }
}
