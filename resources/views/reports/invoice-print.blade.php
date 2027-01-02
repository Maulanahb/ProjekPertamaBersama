@php
    $hospitalName = $invoice->customer?->name ?? 'Pihak Rumah Sakit';
    $invoiceCorrections = collect(is_array($invoice->audit_trail) ? $invoice->audit_trail : [])
        ->filter(static fn (array $e): bool => ($e['type'] ?? null) === 'correction' && isset($e['delta_amount']))
        ->values();
    $hasAnyItemLines = $invoice->supplyOrders->contains(static fn ($o): bool => $o->items->isNotEmpty());
    $fmtQty = static fn (float $v): string => rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',') ?: '0';
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Invoice Bulanan {{ $invoice->invoice_number }} — PT MAS Supply</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4 portrait; margin: 12mm 14mm 14mm 14mm; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; color: #000; font-size: 10.5px; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .print-container { max-width: 100% !important; width: 100% !important; padding: 0 !important; margin: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
            table thead { display: table-header-group !important; }
            table tr, .avoid-break { page-break-inside: avoid !important; break-inside: avoid !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-canvas p-4 font-sans text-ink sm:p-6"
      x-data="digitalSignatureApp(@js('Iwan'), @js(''), @js($ownerSignatureDataUri ?? null), @js((bool) ($canPersistOwnerSig ?? false)), @js(!empty($canPersistOwnerSig) ? route('admin.owner-signature.store') : ''))"
      x-init="initSignatures()">

    <main class="print-container mx-auto max-w-4xl rounded-card bg-white p-6 shadow-card sm:p-8 print:rounded-none print:p-0 print:shadow-none">
        {{-- Bilah aksi web (tidak ikut tercetak) --}}
        <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <a href="{{ $backUrl }}" class="text-small font-medium text-primary hover:text-primary-dark">
                &larr; Kembali ke Invoice Bulanan
            </a>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="resetAll()"
                        class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-xs font-medium text-muted hover:bg-slate-50 hover:text-ink cursor-pointer">
                    Atur Ulang
                </button>
                @if (!empty($canPersistOwnerSig))
                    <button type="button" @click="openSignModal('signer1', signer1Name, @js('Pemilik PT MAS Supply'))"
                            class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/5 px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/10 cursor-pointer">
                        Ttd Iwan
                    </button>
                @endif
                <button type="button" @click="openSignModal('signer2', signer2Name, @js('Perwakilan Rumah Sakit'))"
                        class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/5 px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/10 cursor-pointer">
                    Ttd Rumah Sakit
                </button>
                <button type="button" @click="validateAndExport()"
                        class="inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-primary-dark cursor-pointer">
                    <x-icon name="printer" class="h-4 w-4" />
                    <span>Cetak / Simpan PDF</span>
                </button>
            </div>
            <div class="flex w-full items-center justify-between rounded-lg border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs text-ink">
                <span>Klik @if (!empty($canPersistOwnerSig))<strong>Ttd Iwan</strong> atau @endif<strong>Ttd Rumah Sakit</strong> untuk menggambar tanda tangan langsung di web, lalu klik <strong>Cetak / Simpan PDF</strong>.</span>
                <span x-show="signatures.signer1 || signatures.signer2" x-cloak class="ml-2 shrink-0 rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                    Ttd Digital Aktif
                </span>
            </div>
        </div>

        @if ($invoice->isDraft())
            <div class="mb-4 rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-center text-xs font-bold text-amber-900">
                DRAF INVOICE &mdash; BELUM DITERBITKAN
            </div>
        @endif

        <header class="border-b-2 border-primary pb-3">
            <div class="flex flex-wrap items-center gap-3 sm:flex-nowrap print:flex-nowrap">
                <img src="{{ asset('images/logo-ptmas-mark.png') }}" alt="Logo PT. Manggala Areta Solusindo" width="363" height="108" class="h-8 w-auto shrink-0 object-contain">
                <div class="min-w-0">
                    <div class="font-display text-lg font-bold leading-tight text-primary">{{ config('mitra.name', 'PT. Manggala Areta Solusindo') }}</div>
                    <p class="mt-0.5 text-xs font-semibold text-ink">PT MAS Supply</p>
                    <p class="mt-0.5 text-xs text-muted">{{ config('mitra.address') }} &middot; HP: {{ config('mitra.phone_display') }}</p>
                </div>
            </div>
            <h1 class="mt-2 font-display text-base font-bold text-ink">INVOICE BULANAN {{ $invoice->invoice_number }}</h1>
        </header>

        <div class="mt-4 grid grid-cols-1 gap-4 text-xs sm:grid-cols-2 print:grid-cols-2">
            <div>
                <p class="font-semibold text-ink">Ditagihkan kepada</p>
                <p class="font-semibold text-ink">{{ $hospitalName }}</p>
                @if ($invoice->customer?->address)<p class="text-muted">{{ $invoice->customer->address }}</p>@endif
                @if ($invoice->customer?->city)<p class="text-muted">{{ $invoice->customer->city }}</p>@endif
            </div>
            <div class="space-y-0.5">
                <p><strong>Periode tagihan:</strong> {{ $invoice->periodLabel() }}</p>
                <p><strong>{{ $invoice->isDraft() ? 'Rencana terbit' : 'Tanggal terbit' }}:</strong> {{ $invoice->issue_date?->format('d/m/Y') ?? '-' }}</p>
                <p><strong>Termin:</strong> TOP {{ $invoice->resolvedPaymentTermDays() }} hari kalender sejak terbit</p>
                <p><strong>Jatuh tempo:</strong> {{ $invoice->due_date?->format('d/m/Y') ?? '-' }}</p>
                <p><strong>Status:</strong> {{ $invoice->statusLabel() }}</p>
                @if ($invoice->isOverdue())
                    <p class="font-semibold text-amber-800">Lewat jatuh tempo {{ $invoice->overdueDays() }} hari</p>
                @endif
                @if ($invoice->paid_date)
                    <p><strong>Tanggal pelunasan:</strong> {{ $invoice->paid_date->format('d/m/Y') }}</p>
                @endif
            </div>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-blue-50 text-left text-[11px] font-bold text-blue-900">
                        <th scope="col" class="w-10 border border-slate-300 px-2 py-2 text-right">No</th>
                        <th scope="col" class="border border-slate-300 px-2 py-2">Tgl Realisasi</th>
                        <th scope="col" class="border border-slate-300 px-2 py-2">Tgl PO</th>
                        <th scope="col" class="border border-slate-300 px-2 py-2">No. Nota PT MAS</th>
                        <th scope="col" class="border border-slate-300 px-2 py-2">Ref. PO RS</th>
                        <th scope="col" class="w-14 border border-slate-300 px-2 py-2 text-right">Item</th>
                        <th scope="col" class="w-32 border border-slate-300 px-2 py-2 text-right">Nominal Nota</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->supplyOrders as $order)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">{{ $loop->iteration }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order->realizationDate()->format('d/m/Y') }}@if (! $order->delivered_at) <small class="text-muted">(jadwal lama)</small>@endif</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order->intake?->documentOrderDate() ? \Illuminate\Support\Carbon::parse($order->intake->documentOrderDate())->format('d/m/Y') : ($order->order_date?->format('d/m/Y') ?? '-') }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">
                                <span class="font-semibold">{{ $order->nota_number ?? $order->order_number }}</span>
                                @if ($order->nota_category)
                                    <div class="text-[11px] text-muted">Peruntukan: {{ $order->nota_category }}</div>
                                @endif
                            </td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order->external_po_number ?? '-' }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">{{ $order->items->count() }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $order->total_sell_amount, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">Subtotal Nota ({{ $invoice->nota_count }} nota)</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format($invoice->notaSubtotal(), 2, ',', '.') }}</td>
                    </tr>
                    @if ((float) $invoice->adjustment_amount != 0.0)
                        <tr>
                            <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">Koreksi Tagihan</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $invoice->adjustment_amount, 2, ',', '.') }}</td>
                        </tr>
                    @endif
                    <tr class="bg-blue-50 font-bold text-blue-900">
                        <td colspan="6" class="border border-slate-300 px-2 py-2 text-right">TOTAL TAGIHAN</td>
                        <td class="border border-slate-300 px-2 py-2 text-right tabular-nums">Rp {{ number_format((float) $invoice->total_amount, 2, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if ($invoiceCorrections->isNotEmpty())
            <h2 class="mt-5 text-xs font-bold text-blue-900">Rincian Koreksi Tagihan</h2>
            <table class="mt-2 w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-blue-50 text-left text-[11px] font-bold text-blue-900">
                        <th scope="col" class="w-40 border border-slate-300 px-2 py-1.5">Waktu</th>
                        <th scope="col" class="w-36 border border-slate-300 px-2 py-1.5 text-right">Nominal</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">Alasan Koreksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoiceCorrections as $corr)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1.5">{{ isset($corr['at']) ? \Illuminate\Support\Carbon::parse($corr['at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '-' }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $corr['delta_amount'], 2, ',', '.') }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $corr['reason'] ?? ($corr['detail'] ?? 'Koreksi tagihan') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($hasAnyItemLines)
            <h2 class="mt-6 text-xs font-bold text-blue-900">Rincian Barang per Nota (Qty Aktual &times; Harga Kontrak Tersimpan)</h2>
            @foreach ($invoice->supplyOrders as $order)
                @if ($order->items->isNotEmpty())
                    <div class="avoid-break mt-3">
                        <div class="border border-b-0 border-slate-300 bg-slate-100 px-2.5 py-1.5 text-[11px]">
                            <strong>{{ $order->nota_number ?? $order->order_number }}</strong>
                            &middot; PO {{ $order->order_number }}
                            @if ($order->external_po_number) &middot; Ref. PO RS: {{ $order->external_po_number }} @endif
                            @if ($order->nota_category) &middot; Peruntukan: {{ $order->nota_category }} @endif
                            &middot; Realisasi: {{ $order->realizationDate()->format('d/m/Y') }}
                        </div>
                        <table class="w-full border-collapse text-xs">
                            <thead>
                                <tr class="bg-blue-50 text-left text-[11px] font-bold text-blue-900">
                                    <th scope="col" class="w-10 border border-slate-300 px-2 py-1.5 text-right">No</th>
                                    <th scope="col" class="border border-slate-300 px-2 py-1.5">Nama Bahan</th>
                                    <th scope="col" class="w-16 border border-slate-300 px-2 py-1.5">Satuan</th>
                                    <th scope="col" class="w-20 border border-slate-300 px-2 py-1.5 text-right">Qty PO</th>
                                    <th scope="col" class="w-20 border border-slate-300 px-2 py-1.5 text-right">Qty Aktual</th>
                                    <th scope="col" class="w-28 border border-slate-300 px-2 py-1.5 text-right">Harga Kontrak</th>
                                    <th scope="col" class="w-32 border border-slate-300 px-2 py-1.5 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $orderLineSum = 0.0; @endphp
                                @foreach ($order->items as $item)
                                    @php
                                        $actualQty = round($item->effectiveQuantity(), 3);
                                        $contractPrice = round((float) $item->unit_sell_price, 2);
                                        $lineSubtotal = round($actualQty * $contractPrice, 2);
                                        $orderLineSum = round($orderLineSum + $lineSubtotal, 2);
                                    @endphp
                                    <tr>
                                        <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">{{ $loop->iteration }}</td>
                                        <td class="border border-slate-300 px-2 py-1">{{ $item->ingredient?->name ?? $item->raw_item_name }}</td>
                                        <td class="border border-slate-300 px-2 py-1">{{ $item->unit }}</td>
                                        <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">{{ $fmtQty((float) $item->quantity) }}</td>
                                        <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">{{ $fmtQty($actualQty) }}</td>
                                        <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">Rp {{ number_format($contractPrice, 2, ',', '.') }}</td>
                                        <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">Rp {{ number_format($lineSubtotal, 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-slate-50 font-semibold">
                                    <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">Subtotal {{ $order->nota_number ?? $order->order_number }}</td>
                                    <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format($orderLineSum, 2, ',', '.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            @endforeach
        @endif

        <div class="avoid-break mt-5 rounded border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-ink">
            <strong>Catatan rekonsiliasi</strong><br>
            Silakan cocokkan nomor nota, referensi PO, dan nominal dengan dokumen penerimaan rumah sakit.
            Jika ada perbedaan, hubungi PT MAS Supply dengan menyertakan nomor invoice dan nota terkait.
        </div>

        <x-document-signature-footer
            :canEditOwner="!empty($canPersistOwnerSig)"
            :ownerSignatureDataUri="$ownerSignatureDataUri ?? null"
            leftHeading="Hormat kami, PT MAS Supply"
            leftSub="Pemilik PT MAS Supply"
            rightHeading="Mengetahui / Diterima oleh, Pihak Rumah Sakit"
            rightSub="Perwakilan Rumah Sakit" />

        <p class="mt-6 text-right text-[11px] text-muted">
            Dicetak pada {{ $printedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
        </p>
    </main>

    @include('components.report-signature-modal')
</body>
</html>
