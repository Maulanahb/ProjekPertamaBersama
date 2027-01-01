@php
    $hospitalName = $invoice->customer?->name ?? 'Pihak Rumah Sakit';
    $draft = $invoice->isDraft();
    $canEditOwnerSig = ! $draft && (bool) ($canPersistOwnerSig ?? false);
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Invoice Bulanan {{ $invoice->invoice_number }} — PT MAS Supply</title>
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
      @if ($draft)
          x-data="{}"
      @else
          x-data="digitalSignatureApp(@js('Iwan'), @js(''), @js($ownerSignatureDataUri ?? null), @js($canEditOwnerSig), @js($canEditOwnerSig ? route('admin.owner-signature.store') : ''), @js($canEditOwnerSig))"
          x-init="initSignatures()"
      @endif>

    <main class="print-container mx-auto max-w-4xl rounded-card bg-white p-6 shadow-card sm:p-8 print:rounded-none print:p-0 print:shadow-none">
        {{-- Bilah aksi web (tidak ikut tercetak) --}}
        <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <a href="{{ $backUrl }}" class="text-small font-medium text-primary hover:text-primary-dark">
                &larr; Kembali ke Invoice Bulanan
            </a>
            <div class="flex flex-wrap items-center gap-2">
                @if (! $draft)
                    <button type="button" @click="resetAll()"
                            class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-xs font-medium text-muted hover:bg-slate-50 hover:text-ink cursor-pointer">
                        Atur Ulang
                    </button>
                    @if ($canEditOwnerSig)
                        <button type="button" @click="openSignModal('signer1', signer1Name, @js('Pemilik PT MAS Supply'))"
                                class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/5 px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/10 cursor-pointer">
                            Ttd Iwan
                        </button>
                    @endif
                    <button type="button" @click="openSignModal('signer2', signer2Name, @js('Perwakilan Rumah Sakit'))"
                            class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/5 px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/10 cursor-pointer">
                        Ttd Rumah Sakit
                    </button>
                @endif
                <button type="button" @click="window.print()"
                        class="inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-primary-dark cursor-pointer">
                    <x-icon name="printer" class="h-4 w-4" />
                    <span>Cetak / Simpan PDF</span>
                </button>
            </div>
            @if (! $draft)
                <div class="flex w-full items-center justify-between rounded-lg border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs text-ink">
                    <span>
                        @if ($canEditOwnerSig)
                            Klik <strong>Ttd Iwan</strong> atau <strong>Ttd Rumah Sakit</strong> untuk menggambar tanda tangan langsung di web, lalu klik <strong>Cetak / Simpan PDF</strong>.
                        @else
                            Klik <strong>Ttd Rumah Sakit</strong> untuk menggambar tanda tangan perwakilan rumah sakit langsung di web, lalu klik <strong>Cetak / Simpan PDF</strong>.
                        @endif
                    </span>
                    <span x-show="signatures.signer1 || signatures.signer2" x-cloak class="ml-2 shrink-0 rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                        Ttd Digital Aktif
                    </span>
                </div>
            @endif
        </div>

        @if ($draft)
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

        <div class="mt-5 overflow-x-auto print:overflow-visible">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-primary-soft text-left text-[11px] font-bold text-primary-dark">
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
                            <td class="border border-slate-300 px-2 py-1.5">{{ $order->order_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="border border-slate-300 px-2 py-1.5">
                                <span class="font-semibold">{{ $order->nota_number ?? $order->order_number }}</span>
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
                    <tr class="bg-primary-soft font-bold text-primary-dark">
                        <td colspan="6" class="border border-slate-300 px-2 py-2 text-right">TOTAL TAGIHAN</td>
                        <td class="border border-slate-300 px-2 py-2 text-right tabular-nums">Rp {{ number_format((float) $invoice->total_amount, 2, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="avoid-break mt-5 rounded border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-ink">
            <strong>Catatan rekonsiliasi</strong><br>
            Silakan cocokkan nomor nota, referensi PO, dan nominal dengan dokumen penerimaan rumah sakit.
            Jika ada perbedaan, hubungi PT MAS Supply dengan menyertakan nomor invoice dan nota terkait.
        </div>

        @if (! $draft)
            <x-document-signature-footer
                leftHeading="Hormat kami, PT MAS Supply"
                leftSub="Pemilik PT MAS Supply"
                rightHeading="Mengetahui / Diterima oleh, Pihak Rumah Sakit"
                rightSub="Perwakilan Rumah Sakit"
                :canEditOwner="$canEditOwnerSig"
                :ownerSignatureDataUri="$ownerSignatureDataUri ?? null" />
        @endif
        <p class="mt-6 text-right text-[11px] text-muted">
            Dicetak pada {{ $printedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
        </p>
    </main>

    @if (! $draft)
        @include('components.report-signature-modal')
    @endif
</body>
</html>
