<?php

namespace App\Services\PtMas;

use App\Models\MonthlyInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ActionQueueService
{
    /** @var array<string, int> */
    private const SEVERITY_RANK = [
        'critical' => 0,
        'warning' => 1,
        'info' => 2,
    ];

    private const MAX_ITEMS = 5;

    /**
     * @param  array<int, array<string, mixed>>  $reviewQueue
     * @param  array<int, array<string, mixed>>  $activeOrders
     * @param  Collection<int, MonthlyInvoice>  $finalInvoices
     * @return list<array{
     *     id: string,
     *     severity: 'critical'|'warning'|'info',
     *     title: string,
     *     detail: string,
     *     age_label: string,
     *     owner_label: string,
     *     action_label: string,
     *     href: string,
     *     route_name: string
     * }>
     */
    public function forAdminDashboard(
        array $reviewQueue,
        array $activeOrders,
        Collection $finalInvoices,
        ?int $selectedCustomerId,
        string $period,
        string $today,
        bool $canViewProfit,
        bool $canAccessWarehouse,
        int $unbilledNotas,
        int $incompleteLinesCount = 0,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $todayCarbon = Carbon::createFromFormat('!Y-m-d', $today, $tz)->startOfDay();
        $items = [];
        $overdueIntakeIds = [];

        foreach ($reviewQueue as $entry) {
            $deliveryDate = isset($entry['delivery_date']) && is_string($entry['delivery_date'])
                ? $entry['delivery_date']
                : null;
            if ($deliveryDate === null || $deliveryDate >= $today) {
                continue;
            }

            $intakeId = (int) ($entry['id'] ?? 0);
            $overdueIntakeIds[$intakeId] = true;
            $daysLate = $this->daysBetween($deliveryDate, $todayCarbon, $tz);
            $poNumber = (string) ($entry['po_number'] ?? sprintf('PO-%06d', $intakeId));
            $customerName = (string) ($entry['customer_name'] ?? '-');

            $items[] = [
                '_group' => 0,
                '_urgency' => -$daysLate,
                '_sort_key' => $intakeId,
                'id' => "po-overdue-{$intakeId}",
                'severity' => 'critical',
                'title' => "PO lewat jadwal kirim: {$poNumber}",
                'detail' => "{$customerName} · jadwal ".$this->formatShortDate($deliveryDate, $tz),
                'age_label' => "Lewat {$daysLate} hari",
                'owner_label' => 'Admin',
                'action_label' => 'Tinjau PO',
                'href' => (string) ($entry['review_url'] ?? route('order-intakes.review', $intakeId)),
                'route_name' => 'order-intakes.review',
            ];
        }

        if ($canAccessWarehouse) {
            foreach ($activeOrders as $order) {
                $status = (string) ($order['status'] ?? '');
                $deliveryDate = isset($order['delivery_date']) && is_string($order['delivery_date'])
                    ? $order['delivery_date']
                    : null;
                if (! in_array($status, ['confirmed', 'preparing'], true) || $deliveryDate === null || $deliveryDate >= $today) {
                    continue;
                }

                $orderId = (int) ($order['id'] ?? 0);
                $daysLate = $this->daysBetween($deliveryDate, $todayCarbon, $tz);
                $label = (string) (($order['nota_number'] ?? null) ?: ($order['external_po_number'] ?? null) ?: ($order['order_number'] ?? "SO-{$orderId}"));
                $customerName = (string) ($order['customer_name'] ?? '-');
                $itemsCount = (int) ($order['items_count'] ?? 0);

                $items[] = [
                    '_group' => 1,
                    '_urgency' => -$daysLate,
                    '_sort_key' => $orderId,
                    'id' => "order-overdue-{$orderId}",
                    'severity' => 'critical',
                    'title' => "Pengiriman tertunda: {$label}",
                    'detail' => "{$customerName} · {$itemsCount} bahan belum terkirim",
                    'age_label' => "Lewat {$daysLate} hari",
                    'owner_label' => 'Gudang',
                    'action_label' => 'Belanja & Packing',
                    'href' => (string) ($order['shopping_url'] ?? route('shopping-list.index', array_filter([
                        'customer_id' => $order['customer_id'] ?? null,
                        'order_id' => $orderId,
                    ]))),
                    'route_name' => 'shopping-list.index',
                ];
            }
        }

        foreach ($finalInvoices as $inv) {
            if (! in_array($inv->status, MonthlyInvoice::RECEIVABLE_STATUSES, true)) {
                continue;
            }
            if ($selectedCustomerId !== null && (int) $inv->customer_id !== $selectedCustomerId) {
                continue;
            }
            $dueDate = $inv->due_date?->toDateString();
            if ($dueDate === null || $dueDate >= $today) {
                continue;
            }

            $daysLate = $this->daysBetween($dueDate, $todayCarbon, $tz);
            $customerName = (string) ($inv->getAttribute('customer_name') ?: $inv->customer?->name ?: '-');

            $items[] = [
                '_group' => 2,
                '_urgency' => -$daysLate,
                '_sort_key' => $inv->id,
                'id' => "invoice-overdue-{$inv->id}",
                'severity' => 'critical',
                'title' => "Invoice lewat jatuh tempo: {$inv->invoice_number}",
                'detail' => "{$customerName} · ".$this->formatRupiah((float) $inv->total_amount),
                'age_label' => "Jatuh tempo {$daysLate} hari lalu",
                'owner_label' => $canViewProfit ? 'Pemilik' : 'Admin',
                'action_label' => $canViewProfit ? 'Cek Tagihan' : 'Lihat Invoice',
                'href' => route('monthly-invoices.show', $inv->id),
                'route_name' => 'monthly-invoices.show',
            ];
        }

        if ($canViewProfit && $incompleteLinesCount > 0) {
            $analyticsParams = array_filter([
                'period' => $period,
                'customer_id' => $selectedCustomerId,
            ], static fn (mixed $v): bool => $v !== null && $v !== '');
            $periodShortLabel = Carbon::createFromFormat('!Y-m', $period, $tz)->locale('id')->translatedFormat('M Y');

            $items[] = [
                '_group' => 3,
                '_urgency' => -$incompleteLinesCount,
                '_sort_key' => 0,
                'id' => 'hpp-incomplete',
                'severity' => 'warning',
                'title' => "Lengkapi HPP {$incompleteLinesCount} baris nota",
                'detail' => 'Sebagian baris nota terkirim belum memiliki harga beli terverifikasi.',
                'age_label' => $periodShortLabel,
                'owner_label' => 'Pemilik',
                'action_label' => 'Tinjau HPP',
                'href' => route('admin.analytics', $analyticsParams),
                'route_name' => 'admin.analytics',
            ];
        }

        foreach ($reviewQueue as $entry) {
            $intakeId = (int) ($entry['id'] ?? 0);
            if (isset($overdueIntakeIds[$intakeId])) {
                continue;
            }
            $deliveryDate = isset($entry['delivery_date']) && is_string($entry['delivery_date'])
                ? $entry['delivery_date']
                : null;
            $isToday = $deliveryDate === $today;
            $isNew = (bool) ($entry['is_new'] ?? false);
            if (! $isToday && ! $isNew) {
                continue;
            }

            $poNumber = (string) ($entry['po_number'] ?? sprintf('PO-%06d', $intakeId));
            $customerName = (string) ($entry['customer_name'] ?? '-');

            $items[] = [
                '_group' => 4,
                '_urgency' => $isToday ? -1 : 0,
                '_sort_key' => $intakeId,
                'id' => "po-today-{$intakeId}",
                'severity' => 'warning',
                'title' => $isToday ? "PO kirim hari ini: {$poNumber}" : "PO baru perlu tinjau: {$poNumber}",
                'detail' => $customerName,
                'age_label' => $isToday ? 'Kirim hari ini' : 'Baru hari ini',
                'owner_label' => 'Admin',
                'action_label' => 'Tinjau PO',
                'href' => (string) ($entry['review_url'] ?? route('order-intakes.review', $intakeId)),
                'route_name' => 'order-intakes.review',
            ];
        }

        if ($unbilledNotas > 0) {
            $invoiceParams = array_filter([
                'billing_period' => $period,
                'customer_id' => $selectedCustomerId,
            ], static fn (mixed $v): bool => $v !== null && $v !== '');

            $items[] = [
                '_group' => 5,
                '_urgency' => -$unbilledNotas,
                '_sort_key' => 0,
                'id' => 'notas-unbilled',
                'severity' => 'warning',
                'title' => "{$unbilledNotas} nota siap dibuatkan invoice",
                'detail' => "Nota terkirim bebas selisih periode {$period}.",
                'age_label' => 'Siap rekap',
                'owner_label' => 'Admin',
                'action_label' => $canViewProfit ? 'Buat Invoice' : 'Siapkan Invoice',
                'href' => route('monthly-invoices.index', $invoiceParams),
                'route_name' => 'monthly-invoices.index',
            ];
        }

        return $this->finalizeQueue($items);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fulfillmentQueue
     * @param  array<int, array<string, mixed>>  $lowStockItems
     * @param  array<int, array<string, mixed>>  $pendingReceipts
     * @param  array<int, array<string, mixed>>  $poShortfalls
     * @return list<array{
     *     id: string,
     *     severity: 'critical'|'warning'|'info',
     *     title: string,
     *     detail: string,
     *     age_label: string,
     *     owner_label: string,
     *     action_label: string,
     *     href: string,
     *     route_name: string
     * }>
     */
    public function forGudangDashboard(
        array $fulfillmentQueue,
        array $lowStockItems,
        array $pendingReceipts,
        string $today,
        ?int $selectedCustomerId,
        array $poShortfalls = [],
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $todayCarbon = Carbon::createFromFormat('!Y-m-d', $today, $tz)->startOfDay();
        $items = [];

        foreach ($poShortfalls as $shortfallItem) {
            $itemId = (int) ($shortfallItem['id'] ?? 0);
            $name = (string) ($shortfallItem['name'] ?? '-');
            $unit = (string) ($shortfallItem['unit'] ?? '');
            $available = (float) ($shortfallItem['available'] ?? 0);
            $needed = (float) ($shortfallItem['needed'] ?? 0);
            $shortfall = (float) ($shortfallItem['shortfall'] ?? 0);
            $orderCount = (int) ($shortfallItem['order_count'] ?? 1);
            $href = (string) ($shortfallItem['order_url'] ?? route('shopping-list.index'));

            $items[] = [
                '_group' => 0,
                '_urgency' => -$shortfall,
                '_sort_key' => $itemId,
                'id' => "gudang-po-shortfall-{$itemId}",
                'severity' => 'critical',
                'title' => "Stok kurang untuk PO: {$name}",
                'detail' => 'Kurang '.$this->formatQty($shortfall)." {$unit} (tersedia ".$this->formatQty($available)." {$unit} dari butuh ".$this->formatQty($needed)." {$unit})",
                'age_label' => "{$orderCount} PO aktif",
                'owner_label' => 'Gudang',
                'action_label' => 'Belanja & Packing',
                'href' => $href,
                'route_name' => 'shopping-list.index',
            ];
        }

        foreach ($fulfillmentQueue as $row) {
            $deliveryDate = isset($row['delivery_date']) && is_string($row['delivery_date'])
                ? $row['delivery_date']
                : null;
            if ($deliveryDate === null) {
                continue;
            }

            $orderId = (int) ($row['id'] ?? 0);
            $label = (string) (($row['nota_number'] ?? null) ?: ($row['external_po_number'] ?? null) ?: ($row['order_number'] ?? "SO-{$orderId}"));
            $customerName = (string) ($row['customer_name'] ?? '-');
            $itemsCount = (int) ($row['items_count'] ?? 0);
            $shoppingUrl = (string) ($row['shopping_url'] ?? route('shopping-list.index', array_filter([
                'customer_id' => $row['customer_id'] ?? $selectedCustomerId,
                'order_id' => $orderId,
            ])));

            if ($deliveryDate < $today) {
                $daysLate = $this->daysBetween($deliveryDate, $todayCarbon, $tz);
                $items[] = [
                    '_group' => 1,
                    '_urgency' => -$daysLate,
                    '_sort_key' => $orderId,
                    'id' => "gudang-overdue-{$orderId}",
                    'severity' => 'critical',
                    'title' => "Pengiriman terlambat: {$label}",
                    'detail' => "{$customerName} · {$itemsCount} bahan belum dikirim",
                    'age_label' => "Lewat {$daysLate} hari",
                    'owner_label' => 'Gudang',
                    'action_label' => 'Belanja & Packing',
                    'href' => $shoppingUrl,
                    'route_name' => 'shopping-list.index',
                ];
            } elseif ($deliveryDate === $today) {
                $items[] = [
                    '_group' => 4,
                    '_urgency' => 0,
                    '_sort_key' => $orderId,
                    'id' => "gudang-today-{$orderId}",
                    'severity' => 'warning',
                    'title' => "Jadwal kirim hari ini: {$label}",
                    'detail' => "{$customerName} · {$itemsCount} bahan",
                    'age_label' => 'Hari ini',
                    'owner_label' => 'Gudang',
                    'action_label' => 'Belanja & Packing',
                    'href' => $shoppingUrl,
                    'route_name' => 'shopping-list.index',
                ];
            }
        }

        $sortedLowStock = $lowStockItems;
        usort($sortedLowStock, static function (array $a, array $b): int {
            $stockA = (float) ($a['current_stock'] ?? 0);
            $stockB = (float) ($b['current_stock'] ?? 0);
            $outA = $stockA <= 0.0001 ? 0 : 1;
            $outB = $stockB <= 0.0001 ? 0 : 1;
            if ($outA !== $outB) {
                return $outA <=> $outB;
            }
            $minA = (float) ($a['minimum_stock'] ?? 0);
            $minB = (float) ($b['minimum_stock'] ?? 0);
            $ratioA = $minA > 0 ? $stockA / $minA : 0.0;
            $ratioB = $minB > 0 ? $stockB / $minB : 0.0;

            return $ratioA <=> $ratioB;
        });

        foreach ($sortedLowStock as $stockItem) {
            $itemId = (int) ($stockItem['id'] ?? 0);
            $name = (string) ($stockItem['name'] ?? '-');
            $unit = (string) ($stockItem['unit'] ?? '');
            $currentStock = (float) ($stockItem['current_stock'] ?? 0);
            $minimumStock = (float) ($stockItem['minimum_stock'] ?? 0);
            $isOutOfStock = $currentStock <= 0.0001;
            $ratio = $minimumStock > 0 ? $currentStock / $minimumStock : 0.0;

            $items[] = [
                '_group' => 2,
                '_urgency' => ($isOutOfStock ? -1000.0 : 0.0) + $ratio,
                '_sort_key' => $itemId,
                'id' => "gudang-stock-{$itemId}",
                'severity' => 'critical',
                'title' => $isOutOfStock ? "Stok habis: {$name}" : "Stok menipis: {$name}",
                'detail' => $this->formatQty($currentStock)." {$unit} tersisa (min ".$this->formatQty($minimumStock)." {$unit})",
                'age_label' => $isOutOfStock ? 'Habis' : 'Stok kritis',
                'owner_label' => 'Gudang',
                'action_label' => $isOutOfStock ? 'Catat Pembelian' : 'Cek Stok',
                'href' => $isOutOfStock
                    ? route('material-receipts.create', ['from' => 'gudang-dashboard'])
                    : route('ingredients.index'),
                'route_name' => $isOutOfStock ? 'material-receipts.create' : 'ingredients.index',
            ];
        }

        $receiptFlowParams = ['from' => 'gudang-dashboard'];
        if ($selectedCustomerId !== null) {
            $receiptFlowParams['gd_customer_id'] = $selectedCustomerId;
        }

        foreach ($pendingReceipts as $receipt) {
            $receiptId = (int) ($receipt['id'] ?? 0);
            $receiptNumber = (string) ($receipt['receipt_number'] ?? "RC-{$receiptId}");
            $supplierName = (string) ($receipt['supplier_name'] ?? 'Pembelian Pasar Langsung');

            $items[] = [
                '_group' => 3,
                '_urgency' => 0,
                '_sort_key' => -$receiptId,
                'id' => "gudang-receipt-{$receiptId}",
                'severity' => 'warning',
                'title' => "Konfirmasi fisik: {$receiptNumber}",
                'detail' => $supplierName,
                'age_label' => 'Menunggu cek',
                'owner_label' => 'Gudang',
                'action_label' => 'Konfirmasi Fisik',
                'href' => route('material-receipts.show', ['materialReceipt' => $receiptId, ...$receiptFlowParams]),
                'route_name' => 'material-receipts.show',
            ];
        }

        return $this->finalizeQueue($items);
    }

    /**
     * @param  Collection<int, MonthlyInvoice>  $unpaidInvoices
     * @param  array<int, array<string, mixed>>  $draftIntakes
     * @param  array<int, array<string, mixed>>  $pendingIntakes
     * @return list<array{
     *     id: string,
     *     severity: 'critical'|'warning'|'info',
     *     title: string,
     *     detail: string,
     *     age_label: string,
     *     owner_label: string,
     *     action_label: string,
     *     href: string,
     *     route_name: string
     * }>
     */
    public function forCustomerPortal(
        Collection $unpaidInvoices,
        array $draftIntakes,
        array $pendingIntakes,
        string $today,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $todayCarbon = Carbon::createFromFormat('!Y-m-d', $today, $tz)->startOfDay();
        $dueSoonLimit = $todayCarbon->copy()->addDays(7)->toDateString();
        $items = [];

        foreach ($unpaidInvoices as $inv) {
            $dueDate = $inv->due_date?->toDateString();
            if ($dueDate === null) {
                continue;
            }

            if ($dueDate < $today) {
                $daysLate = $this->daysBetween($dueDate, $todayCarbon, $tz);
                $items[] = [
                    '_group' => 0,
                    '_urgency' => -$daysLate,
                    '_sort_key' => $inv->id,
                    'id' => "portal-invoice-overdue-{$inv->id}",
                    'severity' => 'critical',
                    'title' => "Invoice lewat jatuh tempo: {$inv->invoice_number}",
                    'detail' => 'Tagihan '.$this->formatRupiah((float) $inv->total_amount).' · jatuh tempo '.$this->formatShortDate($dueDate, $tz),
                    'age_label' => "Lewat {$daysLate} hari",
                    'owner_label' => 'Tim RS',
                    'action_label' => 'Lihat Invoice',
                    'href' => route('portal.invoices.index'),
                    'route_name' => 'portal.invoices.index',
                ];
            } elseif ($dueDate <= $dueSoonLimit) {
                $daysLeft = max(0, (int) $todayCarbon->diffInDays(Carbon::createFromFormat('!Y-m-d', $dueDate, $tz)->startOfDay(), false));
                $items[] = [
                    '_group' => 2,
                    '_urgency' => $daysLeft,
                    '_sort_key' => $inv->id,
                    'id' => "portal-invoice-due-{$inv->id}",
                    'severity' => 'warning',
                    'title' => "Invoice segera jatuh tempo: {$inv->invoice_number}",
                    'detail' => 'Tagihan '.$this->formatRupiah((float) $inv->total_amount).' · jatuh tempo '.$this->formatShortDate($dueDate, $tz),
                    'age_label' => $daysLeft === 0 ? 'Hari ini' : "Sisa {$daysLeft} hari",
                    'owner_label' => 'Tim RS',
                    'action_label' => 'Lihat Invoice',
                    'href' => route('portal.invoices.index'),
                    'route_name' => 'portal.invoices.index',
                ];
            }
        }

        foreach ($draftIntakes as $draft) {
            $draftId = (int) ($draft['id'] ?? 0);
            $poLabel = (string) ($draft['external_po_number'] ?? "Draf #{$draftId}");
            $itemsCount = (int) ($draft['items_count'] ?? 0);

            $items[] = [
                '_group' => 1,
                '_urgency' => 0,
                '_sort_key' => -$draftId,
                'id' => "portal-draft-{$draftId}",
                'severity' => 'warning',
                'title' => "Draf PO belum dikirim: {$poLabel}",
                'detail' => "{$itemsCount} barang siap diperiksa ulang.",
                'age_label' => 'Menunggu kirim',
                'owner_label' => 'Tim RS',
                'action_label' => 'Periksa & Kirim PO',
                'href' => route('portal.intakes.review', $draftId),
                'route_name' => 'portal.intakes.review',
            ];
        }

        foreach ($pendingIntakes as $pending) {
            $pendingId = (int) ($pending['id'] ?? 0);
            $poLabel = (string) ($pending['external_po_number'] ?? "Draf #{$pendingId}");

            $items[] = [
                '_group' => 3,
                '_urgency' => 0,
                '_sort_key' => -$pendingId,
                'id' => "portal-pending-{$pendingId}",
                'severity' => 'info',
                'title' => "PO menunggu tinjauan: {$poLabel}",
                'detail' => 'Sedang diverifikasi oleh Admin PT MAS.',
                'age_label' => 'Diproses',
                'owner_label' => 'Admin PT MAS',
                'action_label' => 'Pantau Status',
                'href' => route('portal.intakes.review', $pendingId),
                'route_name' => 'portal.intakes.review',
            ];
        }

        return $this->finalizeQueue($items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{
     *     id: string,
     *     severity: 'critical'|'warning'|'info',
     *     title: string,
     *     detail: string,
     *     age_label: string,
     *     owner_label: string,
     *     action_label: string,
     *     href: string,
     *     route_name: string
     * }>
     */
    private function finalizeQueue(array $items): array
    {
        usort($items, static fn (array $a, array $b): int => [
            self::SEVERITY_RANK[(string) $a['severity']] ?? 9,
            $a['_group'] ?? 99,
            $a['_urgency'] ?? 0,
            $a['_sort_key'] ?? 0,
        ] <=> [
            self::SEVERITY_RANK[(string) $b['severity']] ?? 9,
            $b['_group'] ?? 99,
            $b['_urgency'] ?? 0,
            $b['_sort_key'] ?? 0,
        ]);

        return array_map(static function (array $item): array {
            unset($item['_group'], $item['_urgency'], $item['_sort_key']);

            return $item;
        }, array_slice($items, 0, self::MAX_ITEMS));
    }

    private function daysBetween(string $pastDate, Carbon $referenceCarbon, string $tz): int
    {
        $past = Carbon::createFromFormat('!Y-m-d', $pastDate, $tz)->startOfDay();

        return max(1, (int) $past->diffInDays($referenceCarbon, false));
    }

    private function formatShortDate(string $isoDate, string $tz): string
    {
        return Carbon::createFromFormat('!Y-m-d', $isoDate, $tz)->locale('id')->translatedFormat('j M Y');
    }

    private function formatRupiah(float $value): string
    {
        $rounded = round($value);
        $prefix = $rounded < 0 ? '-Rp' : 'Rp';

        return $prefix.number_format(abs($rounded), 0, ',', '.');
    }

    private function formatQty(float $value): string
    {
        $formatted = number_format($value, 3, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}
