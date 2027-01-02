@php
    $customer = $dataset['customer'];
    $summary = $dataset['summary'];
    $hospitalName = $customer['name'] ?? 'Pihak Rumah Sakit';
    $fmtQty = static fn (float $v): string => rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',') ?: '0';
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Invoice Bulanan Periode {{ $hospitalName }} {{ $dataset['billing_period'] }} — PT MAS Supply</title>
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

        @if ($summary['is_draft_banner'])
            @php
                $statusLabel = trim((string) ($summary['document_status_label'] ?? 'Draf'));
                $bannerText = str_starts_with(mb_strtolower($statusLabel), 'rekap tagihan periode')
                    ? mb_strtoupper($statusLabel).' — HANYA NOTA FINAL'
                    : 'REKAP TAGIHAN PERIODE · '.mb_strtoupper($statusLabel).' — HANYA NOTA FINAL';
            @endphp
            <div class="mb-4 rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-center text-xs font-bold text-amber-900">
                {{ $bannerText }}
            </div>
        @endif

        <header class="border-b-2 border-primary pb-3">
            <div class="flex flex-wrap items-center gap-3 sm:flex-nowrap print:flex-nowrap">
                <img src="{{ asset('images/logo-ptmas-mark.png') }}" alt="Logo PT. Manggala Areta Solusindo" width="363" height="108" class="h-8 w-auto shrink-0 object-contain">
                <div class="min-w-0">
                    <div class="font-display text-lg font-bold leading-tight text-primary">{{ config('mitra.name', 'PT. Manggala Areta Solusindo') }}</div>
                    <p class="mt-0.5 text-xs font-semibold text-ink">PT MAS Supply &mdash; Dokumen Penagihan Bulanan Rumah Sakit &mdash; Hanya Nota Final (Terkirim) dan Koreksi Tagihan</p>
                    <p class="mt-0.5 text-xs text-muted">{{ config('mitra.address') }} &middot; HP: {{ config('mitra.phone_display') }}</p>
                </div>
            </div>
            <h1 class="mt-2 font-display text-base font-bold text-ink">INVOICE BULANAN PERIODE {{ strtoupper($dataset['period_label']) }}</h1>
        </header>

        <div class="mt-4 grid grid-cols-1 gap-4 text-xs sm:grid-cols-2 print:grid-cols-2">
            <div>
                <p class="font-semibold text-ink">Ditagihkan kepada</p>
                <p class="font-semibold text-ink">{{ $hospitalName }}</p>
                @if (! empty($customer['address']))<p class="text-muted">{{ $customer['address'] }}</p>@endif
                @if (! empty($customer['city']))<p class="text-muted">{{ $customer['city'] }}</p>@endif
            </div>
            <div class="space-y-0.5">
                <p><strong>Periode tagihan:</strong> {{ $dataset['period_label'] }} ({{ $dataset['billing_period'] }})</p>
                <p><strong>Status dokumen:</strong> {{ $summary['document_status_label'] }}</p>
                <p><strong>Termin default RS:</strong> TOP {{ $customer['payment_term_days'] }} hari kalender</p>
                <p><strong>Jumlah nota final:</strong> {{ $summary['nota_count'] }} nota ({{ $summary['total_item_lines'] }} baris barang)</p>
                <p><strong>Total tagihan:</strong> Rp {{ number_format((float) $summary['grand_total'], 2, ',', '.') }}</p>
            </div>
        </div>

        <h2 class="mt-5 border-b border-slate-300 pb-1 text-xs font-bold text-blue-900">1. Ringkasan Tagihan &amp; Invoice Periode</h2>
        <table class="mt-2 w-full border-collapse text-xs">
            <thead>
                <tr class="bg-blue-50 text-left text-[11px] font-bold text-blue-900">
                    <th scope="col" class="border border-slate-300 px-2.5 py-1.5">Komponen Tagihan</th>
                    <th scope="col" class="w-40 border border-slate-300 px-2.5 py-1.5 text-right">Nominal</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="border border-slate-300 px-2.5 py-1.5">Subtotal Nota Final ({{ $summary['nota_count'] }} nota; Qty Aktual &times; Harga Kontrak Tersimpan)</td>
                    <td class="border border-slate-300 px-2.5 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $summary['nota_subtotal'], 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="border border-slate-300 px-2.5 py-1.5">Total Koreksi Tagihan</td>
                    <td class="border border-slate-300 px-2.5 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $summary['adjustment_total'], 2, ',', '.') }}</td>
                </tr>
                <tr class="bg-blue-50 font-bold text-blue-900">
                    <td class="border border-slate-300 px-2.5 py-2">TOTAL TAGIHAN PERIODE</td>
                    <td class="border border-slate-300 px-2.5 py-2 text-right tabular-nums">Rp {{ number_format((float) $summary['grand_total'], 2, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>

        @if ($dataset['corrections'] !== [])
            <h2 class="mt-5 border-b border-slate-300 pb-1 text-xs font-bold text-blue-900">Rincian Koreksi Tagihan</h2>
            <table class="mt-2 w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-blue-50 text-left text-[11px] font-bold text-blue-900">
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">No. Invoice</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">Waktu</th>
                        <th scope="col" class="w-32 border border-slate-300 px-2 py-1.5 text-right">Nominal</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">Alasan Koreksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dataset['corrections'] as $corr)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $corr['invoice_number'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $corr['at'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $corr['delta_amount'], 2, ',', '.') }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $corr['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2 class="mt-5 border-b border-slate-300 pb-1 text-xs font-bold text-blue-900">2. Rekap PO / Nota Final ({{ $summary['nota_count'] }} nota)</h2>
        <div class="mt-2 overflow-x-auto">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-blue-50 text-left text-[11px] font-bold text-blue-900">
                        <th scope="col" class="w-8 border border-slate-300 px-2 py-1.5 text-right">No</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">Tgl Realisasi</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">Tgl PO</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">No. Nota PT MAS</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">Ref. PO RS</th>
                        <th scope="col" class="border border-slate-300 px-2 py-1.5">No. Invoice</th>
                        <th scope="col" class="w-12 border border-slate-300 px-2 py-1.5 text-right">Item</th>
                        <th scope="col" class="w-32 border border-slate-300 px-2 py-1.5 text-right">Nominal Nota</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($dataset['orders'] as $order)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">{{ $loop->iteration }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order['realization_date'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order['document_order_date'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">
                                <strong>{{ $order['nota_number'] }}</strong>
                                <div class="text-[11px] text-muted">{{ $order['order_number'] }}</div>
                                @if ($order['nota_category'])<div class="text-[11px] text-muted">Peruntukan: {{ $order['nota_category'] }}</div>@endif
                            </td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order['external_po_number'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order['invoice_number'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">{{ $order['items_count'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $order['subtotal'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="border border-slate-300 px-2 py-4 text-center text-muted">
                                Belum ada nota final (Terkirim) untuk rumah sakit dan periode ini.
                            </td>
                        </tr>
                    @endforelse
                    <tr class="bg-slate-50 font-semibold">
                        <td colspan="7" class="border border-slate-300 px-2 py-1.5 text-right">Subtotal Nota Final ({{ $summary['nota_count'] }} nota)</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $summary['nota_subtotal'], 2, ',', '.') }}</td>
                    </tr>
                    @if (abs((float) $summary['adjustment_total']) >= 0.005)
                        <tr>
                            <td colspan="7" class="border border-slate-300 px-2 py-1.5 text-right">Koreksi Tagihan</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $summary['adjustment_total'], 2, ',', '.') }}</td>
                        </tr>
                    @endif
                    <tr class="bg-blue-50 font-bold text-blue-900">
                        <td colspan="7" class="border border-slate-300 px-2 py-2 text-right">TOTAL TAGIHAN</td>
                        <td class="border border-slate-300 px-2 py-2 text-right tabular-nums">Rp {{ number_format((float) $summary['grand_total'], 2, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h2 class="mt-5 border-b border-slate-300 pb-1 text-xs font-bold text-blue-900">3. Rincian Barang per Nota Final</h2>
        @forelse ($dataset['orders'] as $order)
            <div class="avoid-break mt-3">
                <div class="border border-b-0 border-slate-300 bg-slate-100 px-2.5 py-1.5 text-[11px]">
                    <strong>{{ $loop->iteration }}. {{ $order['nota_number'] }}</strong>
                    &middot; PO {{ $order['order_number'] }}
                    @if ($order['external_po_number'] !== '-') &middot; Ref. PO RS: {{ $order['external_po_number'] }} @endif
                    @if ($order['nota_category']) &middot; Peruntukan: {{ $order['nota_category'] }} @endif
                    &middot; Realisasi: {{ $order['realization_date'] }}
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
                        @foreach ($order['items'] as $item)
                            <tr>
                                <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">{{ $loop->iteration }}</td>
                                <td class="border border-slate-300 px-2 py-1">{{ $item['item_name'] }}</td>
                                <td class="border border-slate-300 px-2 py-1">{{ $item['unit'] }}</td>
                                <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">{{ $fmtQty((float) $item['ordered_qty']) }}</td>
                                <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">{{ $fmtQty((float) $item['actual_qty']) }}</td>
                                <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">Rp {{ number_format((float) $item['contract_price'], 2, ',', '.') }}</td>
                                <td class="border border-slate-300 px-2 py-1 text-right tabular-nums">Rp {{ number_format((float) $item['subtotal'], 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-slate-50 font-semibold">
                            <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">Subtotal {{ $order['nota_number'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $order['subtotal'], 2, ',', '.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @empty
            <p class="mt-2 text-xs text-muted">Tidak ada rincian barang karena belum terdapat nota final pada periode ini.</p>
        @endforelse

        <div class="avoid-break mt-5 rounded border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-ink">
            <strong>Catatan rekonsiliasi</strong><br>
            Tagihan hanya mencakup nota final (status Terkirim) yang dihitung dari Qty Aktual &times; Harga Kontrak Tersimpan pada masing-masing PO, ditambah koreksi tagihan resmi bila ada.
        </div>

        <x-document-signature-footer
            :canEditOwner="!empty($canPersistOwnerSig)"
            :ownerSignatureDataUri="$ownerSignatureDataUri ?? null"
            leftHeading="Hormat kami, PT MAS Supply"
            leftSub="Pemilik PT MAS Supply"
            rightHeading="Mengetahui / Diterima oleh, Pihak Rumah Sakit"
            rightSub="Perwakilan Rumah Sakit" />

        <p class="mt-6 text-right text-[11px] text-muted">
            Dicetak pada {{ $dataset['printed_at']->format('d/m/Y H:i') }} WIB
        </p>
    </main>

    @include('components.report-signature-modal')
</body>
</html>
