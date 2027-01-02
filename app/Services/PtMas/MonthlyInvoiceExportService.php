<?php

namespace App\Services\PtMas;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Services\ExportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use ZipArchive;

class MonthlyInvoiceExportService
{
    public function __construct(
        private readonly MonthlyInvoiceService $invoiceService,
    ) {}

    /**
     * Kumpulkan dataset ekspor invoice (ringkasan, rekap PO, rincian barang per nota, koreksi) untuk 1 RS & 1 periode.
     * Hanya menyertakan nota final (Delivered) yang sah masuk tagihan; pesanan belum selesai/batal dikecualikan.
     *
     * @return array<string, mixed>
     */
    public function buildPeriodInvoiceDataset(int $customerId, string $billingPeriod): array
    {
        $month = $this->invoiceService->validatePeriod($billingPeriod);
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $customer = Customer::query()->findOrFail($customerId);

        $invoices = MonthlyInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('billing_period', $billingPeriod)
            ->with([
                'supplyOrders' => static fn ($q) => $q
                    ->where('customer_id', $customer->id)
                    ->orderByRaw('COALESCE(DATE(delivered_at), delivery_date)')
                    ->orderBy('id'),
                'supplyOrders.items' => static fn ($q) => $q->orderBy('id'),
                'supplyOrders.items.ingredient:id,name,unit',
                'supplyOrders.intake:id,external_po_number,parsed_payload,created_at',
            ])
            ->orderBy('id')
            ->get();

        $unbilledOrders = SupplyOrder::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'delivered')
            ->whereNull('monthly_invoice_id')
            ->realizedInPeriod($start, $end)
            ->with([
                'items' => static fn ($q) => $q->orderBy('id'),
                'items.ingredient:id,name,unit',
                'intake:id,external_po_number,parsed_payload,created_at',
            ])
            ->orderByRaw('COALESCE(DATE(delivered_at), delivery_date)')
            ->orderBy('id')
            ->get()
            ->filter(static fn (SupplyOrder $order): bool => ! $order->isBillingDisputed())
            ->values();

        return $this->assembleInvoiceDataset($customer, $billingPeriod, $month, $invoices, $unbilledOrders);
    }

    /**
     * Kumpulkan dataset ekspor untuk satu MonthlyInvoice spesifik.
     *
     * @return array<string, mixed>
     */
    public function buildSingleInvoiceDataset(MonthlyInvoice $monthlyInvoice): array
    {
        $monthlyInvoice->load([
            'customer',
            'supplyOrders' => static fn ($q) => $q
                ->where('customer_id', $monthlyInvoice->customer_id)
                ->orderByRaw('COALESCE(DATE(delivered_at), delivery_date)')
                ->orderBy('id'),
            'supplyOrders.items' => static fn ($q) => $q->orderBy('id'),
            'supplyOrders.items.ingredient:id,name,unit',
            'supplyOrders.intake:id,external_po_number,parsed_payload,created_at',
        ]);

        $customer = $monthlyInvoice->customer ?? Customer::query()->findOrFail($monthlyInvoice->customer_id);
        $month = $this->invoiceService->validatePeriod($monthlyInvoice->billing_period);

        $dataset = $this->assembleInvoiceDataset(
            $customer,
            $monthlyInvoice->billing_period,
            $month,
            collect([$monthlyInvoice]),
            collect(),
        );
        if ($monthlyInvoice->isCustomPeriod()) {
            $dataset['period_label'] = $monthlyInvoice->periodLabel();
        }

        return $dataset;
    }

    /**
     * Kumpulkan dataset rekap seluruh PO RS pada bulan terpilih (termasuk yang belum selesai & dibatalkan),
     * terpisah secara tegas dari dokumen tagihan/invoice.
     *
     * @return array<string, mixed>
     */
    public function buildPeriodPoRecapDataset(int $customerId, string $billingPeriod): array
    {
        $month = $this->invoiceService->validatePeriod($billingPeriod);
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $customer = Customer::query()->findOrFail($customerId);

        $orders = SupplyOrder::query()
            ->where('customer_id', $customer->id)
            ->realizedInPeriod($start, $end)
            ->with([
                'monthlyInvoice:id,invoice_number,status',
                'items' => static fn ($q) => $q->orderBy('id'),
                'items.ingredient:id,name,unit',
                'intake:id,external_po_number,parsed_payload,created_at',
            ])
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (SupplyOrder $order): string => $order->realizationDate()->toDateString().'-'.str_pad((string) $order->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $statusMeta = [
            'delivered' => ['label' => 'Terkirim (Final)', 'count' => 0, 'estimated_total' => 0.0, 'final_total' => 0.0],
            'preparing' => ['label' => 'Sedang Disiapkan', 'count' => 0, 'estimated_total' => 0.0, 'final_total' => 0.0],
            'confirmed' => ['label' => 'Siap Disiapkan', 'count' => 0, 'estimated_total' => 0.0, 'final_total' => 0.0],
            'pending' => ['label' => 'Menunggu Konfirmasi', 'count' => 0, 'estimated_total' => 0.0, 'final_total' => 0.0],
            'cancelled' => ['label' => 'Dibatalkan', 'count' => 0, 'estimated_total' => 0.0, 'final_total' => 0.0],
        ];

        $billingCounts = [
            'already_billed' => 0,
            'eligible' => 0,
            'disputed' => 0,
            'not_delivered' => 0,
            'cancelled' => 0,
        ];

        $mappedOrders = [];
        $allItemLines = [];
        $deliveredFinalTotal = 0.0;
        $openEstimatedTotal = 0.0;
        $cancelledEstimatedTotal = 0.0;

        foreach ($orders as $order) {
            $status = (string) $order->status;
            $isFinal = $status === 'delivered';
            $isCancelled = $status === 'cancelled';

            if ($isCancelled) {
                $billingCategory = 'cancelled';
                $billingStatusLabel = 'Dibatalkan (Tidak Ditagih)';
                $reason = 'Pesanan dibatalkan sehingga tidak masuk penagihan.';
            } elseif ($order->monthly_invoice_id !== null) {
                $billingCategory = 'already_billed';
                $invNumber = $order->monthlyInvoice?->invoice_number ?? '#'.$order->monthly_invoice_id;
                $invStatus = $order->monthlyInvoice?->statusLabel() ?? 'Tercatat';
                $billingStatusLabel = "Sudah Masuk Invoice ({$invNumber})";
                $reason = "Terekap di {$invNumber} ({$invStatus}).";
            } elseif ($isFinal && $order->isBillingDisputed()) {
                $billingCategory = 'disputed';
                $billingStatusLabel = 'Masih Berselisih (Ditahan)';
                $reason = (string) $order->billing_dispute_reason;
            } elseif (! $isFinal) {
                $billingCategory = 'not_delivered';
                $billingStatusLabel = 'Belum Selesai (Bukan Tagihan)';
                $reason = 'Masih berstatus '.$this->poStatusLabel($status).', belum berstatus Terkirim.';
            } else {
                $billingCategory = 'eligible';
                $billingStatusLabel = 'Nota Final Siap Ditagih';
                $reason = 'Nota final memenuhi syarat masuk invoice.';
            }

            $billingCounts[$billingCategory]++;

            $items = [];
            $estimatedFromItems = 0.0;
            $finalFromItems = 0.0;

            foreach ($order->items as $item) {
                $orderedQty = round((float) $item->quantity, 3);
                $actualQty = $isFinal ? round($item->effectiveQuantity(), 3) : null;
                $contractPrice = round((float) $item->unit_sell_price, 2);
                $estimatedSubtotal = round($orderedQty * $contractPrice, 2);
                $finalSubtotal = $isFinal && $actualQty !== null ? round($actualQty * $contractPrice, 2) : null;

                $estimatedFromItems = round($estimatedFromItems + $estimatedSubtotal, 2);
                if ($finalSubtotal !== null) {
                    $finalFromItems = round($finalFromItems + $finalSubtotal, 2);
                }

                $line = [
                    'item_name' => (string) ($item->ingredient?->name ?? $item->raw_item_name),
                    'unit' => (string) $item->unit,
                    'ordered_qty' => $orderedQty,
                    'actual_qty' => $actualQty,
                    'contract_price' => $contractPrice,
                    'estimated_subtotal' => $estimatedSubtotal,
                    'final_subtotal' => $finalSubtotal,
                ];
                $items[] = $line;
                $allItemLines[] = array_merge($line, [
                    'order_number' => $order->order_number,
                    'nota_number' => $order->nota_number ?? '-',
                    'external_po_number' => $order->external_po_number ?? '-',
                    'nota_category' => $order->nota_category ?? '-',
                    'po_status_label' => $this->poStatusLabel($status),
                    'billing_status_label' => $billingStatusLabel,
                    'document_order_date' => $this->formatDocumentOrderDate($order),
                    'schedule_or_realization_date' => $order->delivered_at
                        ? $order->delivered_at->format('d/m/Y')
                        : ($order->delivery_date?->format('d/m/Y') ?? '-'),
                ]);
            }

            $estimatedTotal = $items !== [] ? $estimatedFromItems : round((float) $order->total_sell_amount, 2);
            $finalTotal = $isFinal
                ? ($items !== [] ? $finalFromItems : round((float) $order->total_sell_amount, 2))
                : 0.0;

            if (! array_key_exists($status, $statusMeta)) {
                $statusMeta[$status] = ['label' => $this->poStatusLabel($status), 'count' => 0, 'estimated_total' => 0.0, 'final_total' => 0.0];
            }
            $statusMeta[$status]['count']++;
            $statusMeta[$status]['estimated_total'] = round($statusMeta[$status]['estimated_total'] + $estimatedTotal, 2);
            $statusMeta[$status]['final_total'] = round($statusMeta[$status]['final_total'] + $finalTotal, 2);

            if ($isFinal) {
                $deliveredFinalTotal = round($deliveredFinalTotal + $finalTotal, 2);
            } elseif ($isCancelled) {
                $cancelledEstimatedTotal = round($cancelledEstimatedTotal + $estimatedTotal, 2);
            } else {
                $openEstimatedTotal = round($openEstimatedTotal + $estimatedTotal, 2);
            }

            $mappedOrders[] = [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'nota_number' => $order->nota_number ?? '-',
                'nota_category' => $order->nota_category,
                'external_po_number' => $order->external_po_number ?? '-',
                'document_order_date' => $this->formatDocumentOrderDate($order),
                'scheduled_delivery_date' => $order->delivery_date?->format('d/m/Y') ?? '-',
                'realization_date' => $order->delivered_at?->format('d/m/Y'),
                'is_legacy_schedule' => $isFinal && $order->delivered_at === null,
                'po_status' => $status,
                'po_status_label' => $this->poStatusLabel($status),
                'billing_category' => $billingCategory,
                'billing_status_label' => $billingStatusLabel,
                'invoice_number' => $order->monthlyInvoice?->invoice_number ?? '-',
                'reason' => $reason,
                'is_final' => $isFinal,
                'is_cancelled' => $isCancelled,
                'items_count' => count($items),
                'estimated_total' => $estimatedTotal,
                'final_total' => $finalTotal,
                'items' => $items,
            ];
        }

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'address' => $customer->address,
                'city' => $customer->city,
                'nota_code' => $customer->nota_code,
                'payment_term_days' => max(0, (int) ($customer->payment_term_days ?? 30)),
            ],
            'billing_period' => $billingPeriod,
            'period_label' => $month->copy()->locale('id')->translatedFormat('F Y'),
            'printed_at' => now((string) config('app.timezone', 'Asia/Jakarta')),
            'summary' => [
                'total_po_count' => count($mappedOrders),
                'delivered_count' => $statusMeta['delivered']['count'],
                'open_count' => $statusMeta['pending']['count'] + $statusMeta['confirmed']['count'] + $statusMeta['preparing']['count'],
                'cancelled_count' => $statusMeta['cancelled']['count'],
                'delivered_final_total' => $deliveredFinalTotal,
                'open_estimated_total' => $openEstimatedTotal,
                'cancelled_estimated_total' => $cancelledEstimatedTotal,
                'billing_counts' => $billingCounts,
                'status_breakdown' => array_values($statusMeta),
            ],
            'orders' => $mappedOrders,
            'item_lines' => $allItemLines,
        ];
    }

    /**
     * Hasilkan nama berkas aman untuk ekspor PDF/XLSX per RS & periode.
     */
    public function buildFileBasename(string $prefix, Customer $customer, string $billingPeriod): string
    {
        $rawCode = trim((string) ($customer->nota_code ?: $customer->name));
        $slug = preg_replace('/[^A-Za-z0-9]+/', '-', $rawCode) ?: 'RS-'.$customer->id;
        $slug = trim($slug, '-');
        if (strlen($slug) > 32) {
            $slug = substr($slug, 0, 32);
        }

        return "{$prefix}-{$slug}-{$billingPeriod}";
    }

    /**
     * Tulis berkas XLSX Invoice Bulanan (3 sheet: Ringkasan, Rekap PO, Rincian Barang).
     *
     * @param  array<string, mixed>  $dataset
     */
    public function writeInvoiceXlsx(array $dataset, string $path): void
    {
        $customer = $dataset['customer'];
        $summary = $dataset['summary'];
        $printedWib = $dataset['printed_at']->format('d/m/Y H:i').' WIB';
        $addressLine = trim(implode(', ', array_filter([$customer['address'] ?? null, $customer['city'] ?? null])));

        // Sheet 1: Ringkasan
        $s1Rows = [
            [$this->cellStr('PT MAS SUPPLY — INVOICE BULANAN PERIODE', 1)],
            [$this->cellStr('Hanya mencakup Nota Final (Terkirim) dan Koreksi Tagihan pada periode terpilih.', 0)],
            [],
            [$this->cellStr('Rumah Sakit', 2), $this->cellStr($customer['name'], 0), $this->cellStr('Periode Tagihan', 2), $this->cellStr("{$dataset['period_label']} ({$dataset['billing_period']})", 0)],
            [$this->cellStr('Alamat / Kota', 2), $this->cellStr($addressLine !== '' ? $addressLine : '-', 0), $this->cellStr('Termin Default RS', 2), $this->cellStr("TOP {$customer['payment_term_days']} hari kalender", 0)],
            [$this->cellStr('Dicetak Pada', 2), $this->cellStr($printedWib, 0), $this->cellStr('Status Rekap', 2), $this->cellStr($summary['document_status_label'], 0)],
            [],
            [$this->cellStr('RINGKASAN TAGIHAN', 2)],
            [$this->cellStr('Komponen', 3), $this->cellStr('Nilai', 3)],
            [$this->cellStr('Jumlah Nota Final', 4), $this->cellNum($summary['nota_count'], 5)],
            [$this->cellStr('Jumlah Baris Barang', 4), $this->cellNum($summary['total_item_lines'], 5)],
            [$this->cellStr('Subtotal Nota Final (Qty Aktual x Harga Kontrak)', 4), $this->cellNum($summary['nota_subtotal'], 7)],
            [$this->cellStr('Total Koreksi Tagihan', 4), $this->cellNum($summary['adjustment_total'], 7)],
            [$this->cellStr('TOTAL TAGIHAN', 8), $this->cellNum($summary['grand_total'], 9)],
        ];

        if ($dataset['invoices'] !== []) {
            $s1Rows[] = [];
            $s1Rows[] = [$this->cellStr('DAFTAR INVOICE PERIODE', 2)];
            $s1Rows[] = [
                $this->cellStr('No. Invoice', 3),
                $this->cellStr('Status', 3),
                $this->cellStr('Tgl Terbit', 3),
                $this->cellStr('Jatuh Tempo', 3),
                $this->cellStr('Termin (Hari)', 3),
                $this->cellStr('Jml Nota', 3),
                $this->cellStr('Subtotal Nota', 3),
                $this->cellStr('Koreksi', 3),
                $this->cellStr('Total Invoice', 3),
            ];
            foreach ($dataset['invoices'] as $inv) {
                $s1Rows[] = [
                    $this->cellStr($inv['invoice_number'], 4),
                    $this->cellStr($inv['status_label'], 4),
                    $this->cellStr($inv['issue_date'], 4),
                    $this->cellStr($inv['due_date'], 4),
                    $this->cellNum($inv['payment_term_days'], 5),
                    $this->cellNum($inv['nota_count'], 5),
                    $this->cellNum($inv['nota_subtotal'], 7),
                    $this->cellNum($inv['adjustment_amount'], 7),
                    $this->cellNum($inv['total_amount'], 7),
                ];
            }
        }

        if ($dataset['corrections'] !== []) {
            $s1Rows[] = [];
            $s1Rows[] = [$this->cellStr('RINCIAN KOREKSI TAGIHAN', 2)];
            $s1Rows[] = [
                $this->cellStr('No. Invoice', 3),
                $this->cellStr('Waktu Koreksi', 3),
                $this->cellStr('Nominal Koreksi', 3),
                $this->cellStr('Alasan Koreksi', 3),
            ];
            foreach ($dataset['corrections'] as $corr) {
                $s1Rows[] = [
                    $this->cellStr($corr['invoice_number'], 4),
                    $this->cellStr($corr['at'], 4),
                    $this->cellNum($corr['delta_amount'], 7),
                    $this->cellStr($corr['reason'], 4),
                ];
            }
        }

        // Sheet 2: Rekap PO (hanya nota final)
        $s2Rows = [
            [$this->cellStr("REKAP PO / NOTA FINAL — {$customer['name']} ({$dataset['period_label']})", 1)],
            [],
            [
                $this->cellStr('No', 3),
                $this->cellStr('Tgl Realisasi', 3),
                $this->cellStr('Tgl PO', 3),
                $this->cellStr('No. Nota PT MAS', 3),
                $this->cellStr('No. PO Internal', 3),
                $this->cellStr('Ref. PO RS', 3),
                $this->cellStr('Peruntukan', 3),
                $this->cellStr('No. Invoice', 3),
                $this->cellStr('Status Invoice', 3),
                $this->cellStr('Jml Item', 3),
                $this->cellStr('Nominal Nota', 3),
            ],
        ];

        foreach ($dataset['orders'] as $idx => $order) {
            $realizationText = $order['realization_date'].($order['is_legacy_schedule'] ? ' (jadwal lama)' : '');
            $s2Rows[] = [
                $this->cellNum($idx + 1, 5),
                $this->cellStr($realizationText, 4),
                $this->cellStr($order['document_order_date'], 4),
                $this->cellStr($order['nota_number'], 4),
                $this->cellStr($order['order_number'], 4),
                $this->cellStr($order['external_po_number'], 4),
                $this->cellStr($order['nota_category'] ?? '-', 4),
                $this->cellStr($order['invoice_number'], 4),
                $this->cellStr($order['invoice_status_label'], 4),
                $this->cellNum($order['items_count'], 5),
                $this->cellNum($order['subtotal'], 7),
            ];
        }

        if ($dataset['orders'] === []) {
            $s2Rows[] = [$this->cellStr('Belum ada nota final untuk rumah sakit dan periode ini.', 4)];
        }

        $s2Rows[] = [
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr("Subtotal Nota ({$summary['nota_count']} nota)", 8),
            $this->cellNum($summary['total_item_lines'], 5),
            $this->cellNum($summary['nota_subtotal'], 9),
        ];

        if (abs((float) $summary['adjustment_total']) >= 0.005) {
            $s2Rows[] = [
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('Koreksi Tagihan', 4),
                $this->cellStr('', 4),
                $this->cellNum($summary['adjustment_total'], 7),
            ];
        }

        $s2Rows[] = [
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('TOTAL TAGIHAN', 8),
            $this->cellStr('', 8),
            $this->cellNum($summary['grand_total'], 9),
        ];

        // Sheet 3: Rincian Barang per Nota Final
        $s3Rows = [
            [$this->cellStr("RINCIAN BARANG PER NOTA FINAL — {$customer['name']} ({$dataset['period_label']})", 1)],
            [$this->cellStr('Perhitungan: Qty Aktual x Harga Kontrak Tersimpan pada PO/Nota.', 0)],
            [],
            [
                $this->cellStr('No', 3),
                $this->cellStr('No. Nota PT MAS', 3),
                $this->cellStr('No. PO Internal', 3),
                $this->cellStr('Ref. PO RS', 3),
                $this->cellStr('Peruntukan', 3),
                $this->cellStr('Tgl Realisasi', 3),
                $this->cellStr('Tgl PO', 3),
                $this->cellStr('Nama Bahan', 3),
                $this->cellStr('Satuan', 3),
                $this->cellStr('Qty PO', 3),
                $this->cellStr('Qty Aktual', 3),
                $this->cellStr('Harga Kontrak', 3),
                $this->cellStr('Subtotal', 3),
            ],
        ];

        foreach ($dataset['item_lines'] as $idx => $line) {
            $s3Rows[] = [
                $this->cellNum($idx + 1, 5),
                $this->cellStr($line['nota_number'], 4),
                $this->cellStr($line['order_number'], 4),
                $this->cellStr($line['external_po_number'], 4),
                $this->cellStr($line['nota_category'] ?? '-', 4),
                $this->cellStr($line['realization_date'], 4),
                $this->cellStr($line['document_order_date'], 4),
                $this->cellStr($line['item_name'], 4),
                $this->cellStr($line['unit'], 4),
                $this->cellNum($line['ordered_qty'], 6),
                $this->cellNum($line['actual_qty'], 6),
                $this->cellNum($line['contract_price'], 7),
                $this->cellNum($line['subtotal'], 7),
            ];
        }

        if ($dataset['item_lines'] === []) {
            $s3Rows[] = [$this->cellStr('Tidak ada rincian baris barang pada nota final periode ini.', 4)];
        }

        $s3Rows[] = [
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('Subtotal Nota Final', 8),
            $this->cellNum($summary['nota_subtotal'], 9),
        ];

        if (abs((float) $summary['adjustment_total']) >= 0.005) {
            $s3Rows[] = [
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('', 4),
                $this->cellStr('Koreksi Tagihan', 4),
                $this->cellNum($summary['adjustment_total'], 7),
            ];
        }

        $s3Rows[] = [
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('', 8),
            $this->cellStr('TOTAL TAGIHAN', 8),
            $this->cellNum($summary['grand_total'], 9),
        ];

        $this->writeWorkbook($path, [
            [
                'name' => 'Ringkasan',
                'widths' => [34, 24, 20, 32, 16, 12, 20, 18, 20],
                'rows' => $s1Rows,
            ],
            [
                'name' => 'Rekap PO',
                'widths' => [6, 18, 14, 22, 20, 22, 16, 20, 18, 10, 20],
                'rows' => $s2Rows,
            ],
            [
                'name' => 'Rincian Barang',
                'widths' => [6, 20, 18, 20, 14, 14, 14, 34, 10, 12, 12, 18, 20],
                'rows' => $s3Rows,
            ],
        ]);
    }

    /**
     * Tulis berkas XLSX Rekap Semua PO RS (3 sheet: Ringkasan PO, Daftar Semua PO, Rincian Barang PO).
     *
     * @param  array<string, mixed>  $dataset
     */
    public function writePoRecapXlsx(array $dataset, string $path): void
    {
        $customer = $dataset['customer'];
        $summary = $dataset['summary'];
        $printedWib = $dataset['printed_at']->format('d/m/Y H:i').' WIB';
        $addressLine = trim(implode(', ', array_filter([$customer['address'] ?? null, $customer['city'] ?? null])));

        // Sheet 1: Ringkasan PO
        $s1Rows = [
            [$this->cellStr('PT MAS SUPPLY — REKAP SEMUA PO RUMAH SAKIT (NON-TAGIHAN)', 1)],
            [$this->cellStr('BUKAN DOKUMEN TAGIHAN / INVOICE. Mencakup seluruh PO bulan terpilih termasuk yang belum selesai, berselisih, dan dibatalkan.', 10)],
            [],
            [$this->cellStr('Rumah Sakit', 2), $this->cellStr($customer['name'], 0), $this->cellStr('Periode', 2), $this->cellStr("{$dataset['period_label']} ({$dataset['billing_period']})", 0)],
            [$this->cellStr('Alamat / Kota', 2), $this->cellStr($addressLine !== '' ? $addressLine : '-', 0), $this->cellStr('Dicetak Pada', 2), $this->cellStr($printedWib, 0)],
            [],
            [$this->cellStr('RINGKASAN STATUS PO', 2)],
            [
                $this->cellStr('Status PO', 3),
                $this->cellStr('Jumlah PO', 3),
                $this->cellStr('Estimasi Nilai PO', 3),
                $this->cellStr('Nilai Nota Final', 3),
            ],
        ];

        foreach ($summary['status_breakdown'] as $row) {
            $s1Rows[] = [
                $this->cellStr($row['label'], 4),
                $this->cellNum($row['count'], 5),
                $this->cellNum($row['estimated_total'], 7),
                $this->cellNum($row['final_total'], 7),
            ];
        }

        $totalEstimatedAll = round(array_sum(array_column($summary['status_breakdown'], 'estimated_total')), 2);
        $s1Rows[] = [
            $this->cellStr('TOTAL SEMUA PO', 8),
            $this->cellNum($summary['total_po_count'], 5),
            $this->cellNum($totalEstimatedAll, 9),
            $this->cellNum($summary['delivered_final_total'], 9),
        ];

        $s1Rows[] = [];
        $s1Rows[] = [$this->cellStr('KLASIFIKASI KELAYAKAN PENAGIHAN', 2)];
        $s1Rows[] = [$this->cellStr('Kategori', 3), $this->cellStr('Jumlah PO', 3)];
        $s1Rows[] = [$this->cellStr('Sudah Masuk Invoice', 4), $this->cellNum($summary['billing_counts']['already_billed'], 5)];
        $s1Rows[] = [$this->cellStr('Nota Final Siap Ditagih', 4), $this->cellNum($summary['billing_counts']['eligible'], 5)];
        $s1Rows[] = [$this->cellStr('Masih Berselisih (Ditahan)', 4), $this->cellNum($summary['billing_counts']['disputed'], 5)];
        $s1Rows[] = [$this->cellStr('Belum Selesai (Bukan Tagihan)', 4), $this->cellNum($summary['billing_counts']['not_delivered'], 5)];
        $s1Rows[] = [$this->cellStr('Dibatalkan (Tidak Ditagih)', 4), $this->cellNum($summary['billing_counts']['cancelled'], 5)];

        // Sheet 2: Daftar Semua PO
        $s2Rows = [
            [$this->cellStr("DAFTAR SEMUA PO — {$customer['name']} ({$dataset['period_label']})", 1)],
            [$this->cellStr('BUKAN DOKUMEN TAGIHAN / INVOICE. Nilai Nota Final hanya terisi untuk PO berstatus Terkirim (Final).', 10)],
            [],
            [
                $this->cellStr('No', 3),
                $this->cellStr('Tgl PO', 3),
                $this->cellStr('Jadwal Kirim', 3),
                $this->cellStr('Tgl Realisasi', 3),
                $this->cellStr('No. PO Internal', 3),
                $this->cellStr('No. Nota', 3),
                $this->cellStr('Ref. PO RS', 3),
                $this->cellStr('Peruntukan', 3),
                $this->cellStr('Status PO', 3),
                $this->cellStr('Status Penagihan', 3),
                $this->cellStr('No. Invoice', 3),
                $this->cellStr('Keterangan', 3),
                $this->cellStr('Jml Item', 3),
                $this->cellStr('Estimasi Nilai PO', 3),
                $this->cellStr('Nilai Nota Final', 3),
            ],
        ];

        foreach ($dataset['orders'] as $idx => $order) {
            $realizationText = $order['realization_date'] !== null
                ? $order['realization_date']
                : ($order['is_legacy_schedule'] ? $order['scheduled_delivery_date'].' (jadwal lama)' : '-');
            $s2Rows[] = [
                $this->cellNum($idx + 1, 5),
                $this->cellStr($order['document_order_date'], 4),
                $this->cellStr($order['scheduled_delivery_date'], 4),
                $this->cellStr($realizationText, 4),
                $this->cellStr($order['order_number'], 4),
                $this->cellStr($order['nota_number'], 4),
                $this->cellStr($order['external_po_number'], 4),
                $this->cellStr($order['nota_category'] ?? '-', 4),
                $this->cellStr($order['po_status_label'], 4),
                $this->cellStr($order['billing_status_label'], 4),
                $this->cellStr($order['invoice_number'], 4),
                $this->cellStr($order['reason'], 4),
                $this->cellNum($order['items_count'], 5),
                $this->cellNum($order['estimated_total'], 7),
                $this->cellNum($order['final_total'], 7),
            ];
        }

        if ($dataset['orders'] === []) {
            $s2Rows[] = [$this->cellStr('Tidak ada pesanan untuk rumah sakit dan periode ini.', 4)];
        }

        // Sheet 3: Rincian Barang PO
        $s3Rows = [
            [$this->cellStr("RINCIAN BARANG SEMUA PO — {$customer['name']} ({$dataset['period_label']})", 1)],
            [$this->cellStr('BUKAN DOKUMEN TAGIHAN / INVOICE. Qty Aktual & Nilai Nota Final hanya berlaku pada PO berstatus Terkirim (Final).', 10)],
            [],
            [
                $this->cellStr('No', 3),
                $this->cellStr('No. PO Internal', 3),
                $this->cellStr('No. Nota', 3),
                $this->cellStr('Ref. PO RS', 3),
                $this->cellStr('Status PO', 3),
                $this->cellStr('Status Penagihan', 3),
                $this->cellStr('Peruntukan', 3),
                $this->cellStr('Tgl PO', 3),
                $this->cellStr('Jadwal / Realisasi', 3),
                $this->cellStr('Nama Bahan', 3),
                $this->cellStr('Satuan', 3),
                $this->cellStr('Qty PO', 3),
                $this->cellStr('Qty Aktual', 3),
                $this->cellStr('Harga Kontrak', 3),
                $this->cellStr('Estimasi PO', 3),
                $this->cellStr('Nilai Nota Final', 3),
            ],
        ];

        foreach ($dataset['item_lines'] as $idx => $line) {
            $s3Rows[] = [
                $this->cellNum($idx + 1, 5),
                $this->cellStr($line['order_number'], 4),
                $this->cellStr($line['nota_number'], 4),
                $this->cellStr($line['external_po_number'], 4),
                $this->cellStr($line['po_status_label'], 4),
                $this->cellStr($line['billing_status_label'], 4),
                $this->cellStr($line['nota_category'], 4),
                $this->cellStr($line['document_order_date'], 4),
                $this->cellStr($line['schedule_or_realization_date'], 4),
                $this->cellStr($line['item_name'], 4),
                $this->cellStr($line['unit'], 4),
                $this->cellNum($line['ordered_qty'], 6),
                $line['actual_qty'] !== null ? $this->cellNum($line['actual_qty'], 6) : $this->cellStr('-', 4),
                $this->cellNum($line['contract_price'], 7),
                $this->cellNum($line['estimated_subtotal'], 7),
                $line['final_subtotal'] !== null ? $this->cellNum($line['final_subtotal'], 7) : $this->cellStr('-', 4),
            ];
        }

        if ($dataset['item_lines'] === []) {
            $s3Rows[] = [$this->cellStr('Tidak ada rincian barang pada periode ini.', 4)];
        }

        $this->writeWorkbook($path, [
            [
                'name' => 'Ringkasan PO',
                'widths' => [34, 18, 22, 24],
                'rows' => $s1Rows,
            ],
            [
                'name' => 'Daftar Semua PO',
                'widths' => [6, 13, 14, 18, 18, 18, 20, 14, 20, 26, 18, 34, 10, 20, 20],
                'rows' => $s2Rows,
            ],
            [
                'name' => 'Rincian Barang PO',
                'widths' => [6, 18, 18, 20, 18, 24, 14, 13, 16, 32, 10, 12, 12, 18, 18, 18],
                'rows' => $s3Rows,
            ],
        ]);
    }

    /**
     * @param  Collection<int, MonthlyInvoice>  $invoices
     * @param  Collection<int, SupplyOrder>  $unbilledOrders
     * @return array<string, mixed>
     */
    private function assembleInvoiceDataset(
        Customer $customer,
        string $billingPeriod,
        Carbon $month,
        Collection $invoices,
        Collection $unbilledOrders,
    ): array {
        $today = today((string) config('app.timezone', 'Asia/Jakarta'));
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        $seenOrderIds = [];
        $orderEntries = [];
        $invoiceSummaries = [];
        $corrections = [];
        $adjustmentTotal = 0.0;

        foreach ($invoices as $invoice) {
            $invoiceAdjustment = round((float) ($invoice->adjustment_amount ?? 0), 2);
            $adjustmentTotal = round($adjustmentTotal + $invoiceAdjustment, 2);

            $invoiceOrderSubtotal = 0.0;
            $invoiceNotaCount = 0;

            foreach ($invoice->supplyOrders as $order) {
                if ((int) $order->customer_id !== (int) $customer->id) {
                    continue;
                }
                if ($order->status !== 'delivered') {
                    continue;
                }
                if (! $invoice->isFinal() && $order->isBillingDisputed()) {
                    continue;
                }
                if (isset($seenOrderIds[$order->id])) {
                    continue;
                }
                $seenOrderIds[$order->id] = true;

                $built = $this->mapFinalOrder($order, $invoice->invoice_number, $invoice->statusLabel());
                $orderEntries[] = $built;
                $invoiceOrderSubtotal = round($invoiceOrderSubtotal + $built['subtotal'], 2);
                $invoiceNotaCount++;
            }

            $invoiceSummaries[] = [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'status' => $invoice->status,
                'status_label' => $invoice->statusLabel(),
                'is_draft' => $invoice->isDraft(),
                'issue_date' => $invoice->issue_date?->format('d/m/Y') ?? '-',
                'due_date' => $invoice->due_date?->format('d/m/Y') ?? '-',
                'payment_term_days' => $invoice->resolvedPaymentTermDays(),
                'nota_count' => $invoiceNotaCount,
                'nota_subtotal' => $invoiceOrderSubtotal,
                'adjustment_amount' => $invoiceAdjustment,
                'total_amount' => round($invoiceOrderSubtotal + $invoiceAdjustment, 2),
                'paid_date' => $invoice->paid_date?->format('d/m/Y'),
                'is_overdue' => $invoice->isOverdue($today),
                'overdue_days' => $invoice->overdueDays($today),
            ];

            $foundCorrectionAudit = false;
            foreach (is_array($invoice->audit_trail) ? $invoice->audit_trail : [] as $entry) {
                if (($entry['type'] ?? null) !== 'correction' || ! isset($entry['delta_amount'])) {
                    continue;
                }
                $foundCorrectionAudit = true;
                $atText = isset($entry['at'])
                    ? Carbon::parse((string) $entry['at'])->timezone($tz)->format('d/m/Y H:i').' WIB'
                    : '-';
                $corrections[] = [
                    'invoice_number' => $invoice->invoice_number,
                    'at' => $atText,
                    'delta_amount' => round((float) $entry['delta_amount'], 2),
                    'reason' => trim((string) ($entry['reason'] ?? ($entry['detail'] ?? 'Koreksi tagihan'))),
                ];
            }

            if (! $foundCorrectionAudit && abs($invoiceAdjustment) >= 0.005) {
                $corrections[] = [
                    'invoice_number' => $invoice->invoice_number,
                    'at' => $invoice->updated_at?->copy()->timezone($tz)->format('d/m/Y H:i').' WIB',
                    'delta_amount' => $invoiceAdjustment,
                    'reason' => 'Koreksi tagihan tersimpan',
                ];
            }
        }

        $hasUnbilledNotas = false;
        foreach ($unbilledOrders as $order) {
            if ((int) $order->customer_id !== (int) $customer->id || $order->status !== 'delivered' || $order->isBillingDisputed()) {
                continue;
            }
            if (isset($seenOrderIds[$order->id])) {
                continue;
            }
            $seenOrderIds[$order->id] = true;
            $hasUnbilledNotas = true;
            $orderEntries[] = $this->mapFinalOrder($order, 'Belum Masuk Draf', 'Nota Final Siap Tagih');
        }

        usort($orderEntries, static fn (array $a, array $b): int => strcmp($a['sort_key'], $b['sort_key']));

        $notaSubtotal = 0.0;
        $itemLines = [];
        foreach ($orderEntries as $orderEntry) {
            $notaSubtotal = round($notaSubtotal + $orderEntry['subtotal'], 2);
            foreach ($orderEntry['items'] as $item) {
                $itemLines[] = array_merge($item, [
                    'nota_number' => $orderEntry['nota_number'],
                    'order_number' => $orderEntry['order_number'],
                    'external_po_number' => $orderEntry['external_po_number'],
                    'nota_category' => $orderEntry['nota_category'],
                    'realization_date' => $orderEntry['realization_date'],
                    'document_order_date' => $orderEntry['document_order_date'],
                ]);
            }
        }

        $grandTotal = round($notaSubtotal + $adjustmentTotal, 2);
        $hasFinalInvoice = $invoices->contains(static fn (MonthlyInvoice $inv): bool => $inv->isFinal());
        $hasDraftInvoice = $invoices->contains(static fn (MonthlyInvoice $inv): bool => $inv->isDraft());

        if ($invoices->count() === 1 && ! $hasUnbilledNotas) {
            $documentStatusLabel = $invoices->first()->statusLabel();
            $isDraftBanner = $invoices->first()->isDraft();
        } elseif ($hasFinalInvoice && ! $hasDraftInvoice && ! $hasUnbilledNotas) {
            $documentStatusLabel = 'Invoice Final ('.$invoices->count().' dokumen)';
            $isDraftBanner = false;
        } elseif ($orderEntries === []) {
            $documentStatusLabel = 'Belum Ada Nota Final';
            $isDraftBanner = true;
        } else {
            $documentStatusLabel = 'Rekap Tagihan Periode ('.($hasFinalInvoice ? 'Sebagian Final' : 'Draf / Siap Tagih').')';
            $isDraftBanner = true;
        }

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'address' => $customer->address,
                'city' => $customer->city,
                'nota_code' => $customer->nota_code,
                'payment_term_days' => max(0, (int) ($customer->payment_term_days ?? 30)),
            ],
            'billing_period' => $billingPeriod,
            'period_label' => $month->copy()->locale('id')->translatedFormat('F Y'),
            'printed_at' => now($tz),
            'invoices' => $invoiceSummaries,
            'corrections' => $corrections,
            'orders' => $orderEntries,
            'item_lines' => $itemLines,
            'summary' => [
                'invoice_count' => count($invoiceSummaries),
                'nota_count' => count($orderEntries),
                'total_item_lines' => count($itemLines),
                'nota_subtotal' => $notaSubtotal,
                'adjustment_total' => $adjustmentTotal,
                'grand_total' => $grandTotal,
                'is_draft_banner' => $isDraftBanner,
                'has_unbilled_notas' => $hasUnbilledNotas,
                'document_status_label' => $documentStatusLabel,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapFinalOrder(SupplyOrder $order, string $invoiceNumber, string $invoiceStatusLabel): array
    {
        $items = [];
        $itemsSubtotal = 0.0;

        /** @var SupplyOrderItem $item */
        foreach ($order->items as $item) {
            $orderedQty = round((float) $item->quantity, 3);
            $actualQty = round($item->effectiveQuantity(), 3);
            $contractPrice = round((float) $item->unit_sell_price, 2);
            $subtotal = round($actualQty * $contractPrice, 2);
            $itemsSubtotal = round($itemsSubtotal + $subtotal, 2);

            $items[] = [
                'item_name' => (string) ($item->ingredient?->name ?? $item->raw_item_name),
                'unit' => (string) $item->unit,
                'ordered_qty' => $orderedQty,
                'actual_qty' => $actualQty,
                'contract_price' => $contractPrice,
                'subtotal' => $subtotal,
            ];
        }

        $orderSubtotal = $items !== [] ? $itemsSubtotal : round((float) $order->total_sell_amount, 2);

        return [
            'id' => $order->id,
            'sort_key' => $order->realizationDate()->toDateString().'-'.str_pad((string) $order->id, 10, '0', STR_PAD_LEFT),
            'nota_number' => $order->nota_number ?: $order->order_number,
            'order_number' => $order->order_number,
            'external_po_number' => $order->external_po_number ?? '-',
            'nota_category' => $order->nota_category,
            'document_order_date' => $this->formatDocumentOrderDate($order),
            'realization_date' => $order->realizationDate()->format('d/m/Y'),
            'is_legacy_schedule' => $order->delivered_at === null,
            'invoice_number' => $invoiceNumber,
            'invoice_status_label' => $invoiceStatusLabel,
            'items_count' => count($items),
            'subtotal' => $orderSubtotal,
            'items' => $items,
        ];
    }

    private function formatDocumentOrderDate(SupplyOrder $order): string
    {
        $docDate = $order->intake?->documentOrderDate();
        if ($docDate !== null && $docDate !== '') {
            return Carbon::parse($docDate)->format('d/m/Y');
        }

        return $order->order_date?->format('d/m/Y') ?? '-';
    }

    private function poStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Konfirmasi',
            'confirmed' => 'Siap Disiapkan',
            'preparing' => 'Sedang Disiapkan',
            'delivered' => 'Terkirim (Final)',
            'cancelled' => 'Dibatalkan',
            default => ucfirst($status),
        };
    }

    /**
     * @return array{type: 's', value: string, style: int}
     */
    private function cellStr(string $value, int $style = 0): array
    {
        return ['type' => 's', 'value' => $value, 'style' => $style];
    }

    /**
     * @return array{type: 'n', value: float|int, style: int}
     */
    private function cellNum(float|int $value, int $style = 5): array
    {
        return ['type' => 'n', 'value' => $value, 'style' => $style];
    }

    /**
     * Tulis workbook OpenXML .xlsx multi-sheet murni PHP (tanpa dependensi eksternal) dengan netralisasi formula.
     *
     * @param  list<array{name: string, widths: list<int|float>, rows: list<list<array{type: 's'|'n', value: string|float|int, style: int}>>}>  $sheets
     */
    private function writeWorkbook(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat berkas Excel (.xlsx).');
        }

        $esc = static fn (string $v): string => htmlspecialchars(
            ExportService::neutralizeCsvCell($v),
            ENT_XML1 | ENT_QUOTES,
            'UTF-8',
        );
        $escRaw = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $contentTypesOverrides = '';
        $workbookSheetsXml = '';
        $workbookRelsXml = '';

        foreach ($sheets as $idx => $sheet) {
            $sheetNo = $idx + 1;
            $safeName = preg_replace('/[\\\\\/\?\*\[\]:]/', '-', $sheet['name']) ?: "Sheet{$sheetNo}";
            $safeName = substr($safeName, 0, 31);

            $contentTypesOverrides .= "  <Override PartName=\"/xl/worksheets/sheet{$sheetNo}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>\n";
            $workbookSheetsXml .= "    <sheet name=\"{$escRaw($safeName)}\" sheetId=\"{$sheetNo}\" r:id=\"rId{$sheetNo}\"/>\n";
            $workbookRelsXml .= "  <Relationship Id=\"rId{$sheetNo}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$sheetNo}.xml\"/>\n";

            $colsXml = '';
            foreach ($sheet['widths'] as $cIdx => $width) {
                $colNum = $cIdx + 1;
                $colsXml .= "    <col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>\n";
            }

            $rowsXml = '';
            foreach ($sheet['rows'] as $rIdx => $cells) {
                $rNum = $rIdx + 1;
                if ($cells === []) {
                    continue;
                }
                $rowsXml .= "<row r=\"{$rNum}\">";
                foreach ($cells as $cIdx => $cell) {
                    $colLetters = $this->columnIndexToLetters($cIdx);
                    $styleAttr = $cell['style'] > 0 ? " s=\"{$cell['style']}\"" : '';
                    if ($cell['type'] === 'n') {
                        $numVal = is_int($cell['value']) ? (string) $cell['value'] : rtrim(rtrim(number_format((float) $cell['value'], 4, '.', ''), '0'), '.');
                        if ($numVal === '' || $numVal === '-0') {
                            $numVal = '0';
                        }
                        $rowsXml .= "<c r=\"{$colLetters}{$rNum}\" t=\"n\"{$styleAttr}><v>{$numVal}</v></c>";
                    } else {
                        $text = (string) $cell['value'];
                        $rowsXml .= "<c r=\"{$colLetters}{$rNum}\" t=\"inlineStr\"{$styleAttr}><is><t>{$esc($text)}</t></is></c>";
                    }
                }
                $rowsXml .= '</row>';
            }

            $sheetXml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'."\n"
                ."  <cols>\n{$colsXml}  </cols>\n"
                ."  <sheetData>{$rowsXml}</sheetData>\n"
                .'</worksheet>';

            $zip->addFromString("xl/worksheets/sheet{$sheetNo}.xml", $sheetXml);
        }

        $stylesRelId = count($sheets) + 1;
        $workbookRelsXml .= "  <Relationship Id=\"rId{$stylesRelId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>\n";

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'."\n"
            .'  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'."\n"
            .'  <Default Extension="xml" ContentType="application/xml"/>'."\n"
            .'  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'."\n"
            .'  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'."\n"
            .$contentTypesOverrides
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'."\n"
            .'  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'."\n"
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'."\n"
            ."  <sheets>\n{$workbookSheetsXml}  </sheets>\n"
            .'</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'."\n"
            .$workbookRelsXml
            .'</Relationships>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="3">
    <numFmt numFmtId="164" formatCode="#,##0"/>
    <numFmt numFmtId="165" formatCode="#,##0.###"/>
    <numFmt numFmtId="166" formatCode="&quot;Rp&quot;\ #,##0.00;-&quot;Rp&quot;\ #,##0.00;&quot;Rp&quot;\ 0.00"/>
  </numFmts>
  <fonts count="4">
    <font><sz val="10"/><name val="Calibri"/><color rgb="FF0F172A"/></font>
    <font><b/><sz val="12"/><name val="Calibri"/><color rgb="FF1D4ED8"/></font>
    <font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF1E3A8A"/></font>
    <font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF92400E"/></font>
  </fonts>
  <fills count="4">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFFFBEB"/></patternFill></fill>
  </fills>
  <borders count="3">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFCBD5E1"/></left>
      <right style="thin"><color rgb="FFCBD5E1"/></right>
      <top style="thin"><color rgb="FFCBD5E1"/></top>
      <bottom style="thin"><color rgb="FFCBD5E1"/></bottom>
      <diagonal/>
    </border>
    <border>
      <left style="thin"><color rgb="FFF59E0B"/></left>
      <right style="thin"><color rgb="FFF59E0B"/></right>
      <top style="thin"><color rgb="FFF59E0B"/></top>
      <bottom style="thin"><color rgb="FFF59E0B"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="11">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0"/>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>
    <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0"/>
    <xf numFmtId="166" fontId="2" fillId="2" borderId="1" xfId="0" applyNumberFormat="1"/>
    <xf numFmtId="0" fontId="3" fillId="3" borderId="2" xfId="0"/>
  </cellXfs>
</styleSheet>');

        $zip->close();
    }

    private function columnIndexToLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem).$letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }
}
