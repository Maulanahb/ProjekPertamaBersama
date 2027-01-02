@php
    $hospitalName = $order->customer?->name ?? 'Pihak Rumah Sakit';
    $docTitle = ! $showPrices
        ? 'SURAT JALAN / PACKING LIST GUDANG'
        : ($draft ? 'BUKTI PESANAN DISETUJUI (DRAF)' : 'NOTA PENGIRIMAN & PENAGIHAN HARIAN');
    $canInteractiveSign = ! $draft && $showPrices;
    $canEditOwnerSig = $canInteractiveSign && (bool) ($canPersistOwnerSig ?? false);
    $fmtQty = static fn (float $n): string => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',') ?: '0';
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $draft ? 'Draf Nota v'.$version : ($showPrices ? 'Nota Harian' : 'Surat Jalan') }} {{ $order->nota_number }} — PT MAS Supply</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4 portrait; margin: 12mm 14mm 14mm 14mm; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; color: #000; font-size: 11px; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .print-container { max-width: 100% !important; width: 100% !important; padding: 0 !important; margin: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
            table thead { display: table-header-group !important; }
            table tr, .avoid-break { page-break-inside: avoid !important; break-inside: avoid !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-canvas p-4 font-sans text-ink sm:p-6"
      @if (! $canInteractiveSign)
          x-data="{}"
      @else
          x-data="digitalSignatureApp(@js('Iwan'), @js(''), @js($ownerSignatureDataUri ?? null), @js($canEditOwnerSig), @js($canEditOwnerSig ? route('admin.owner-signature.store') : ''))"
          x-init="initSignatures()"
      @endif>

    <main class="print-container mx-auto max-w-4xl rounded-card bg-white p-6 shadow-card sm:p-8 print:rounded-none print:p-0 print:shadow-none">
        {{-- Bilah aksi web (tidak ikut tercetak) --}}
        <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <a href="{{ $backUrl }}" class="text-small font-medium text-primary hover:text-primary-dark">
                &larr; Kembali ke Detail Pesanan
            </a>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canInteractiveSign)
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
                    <button type="button" @click="openSignModal('signer2', signer2Name, @js('Instalasi Gizi / Penerima RS'))"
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
            @if ($canInteractiveSign)
                <div class="flex w-full items-center justify-between rounded-lg border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs text-ink">
                    <span>
                        @if ($canEditOwnerSig)
                            Klik <strong>Ttd Iwan</strong> atau <strong>Ttd Rumah Sakit</strong> untuk menggambar tanda tangan langsung di web, lalu klik <strong>Cetak / Simpan PDF</strong>.
                        @else
                            Klik <strong>Ttd Rumah Sakit</strong> untuk menggambar tanda tangan penerima langsung di web, lalu klik <strong>Cetak / Simpan PDF</strong>.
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
                DRAF &mdash; BELUM MENJADI TAGIHAN (Versi {{ $version }})
            </div>
        @endif

        <header class="border-b-2 border-primary pb-3">
            <div class="flex flex-wrap items-center gap-3 sm:flex-nowrap print:flex-nowrap">
                <img src="{{ asset('images/logo-ptmas-mark.png') }}" alt="Logo PT. Manggala Areta Solusindo" width="363" height="108" class="h-8 w-auto shrink-0 object-contain">
                <div class="min-w-0">
                    <div class="font-display text-lg font-bold leading-tight text-primary">{{ config('mitra.name', 'PT. Manggala Areta Solusindo') }}</div>
                    <p class="mt-0.5 text-xs font-semibold text-ink">PT MAS Supply &mdash; Pasokan Harian Bahan Segar, Hewani, Frozen &amp; Groceries</p>
                    <p class="mt-0.5 text-xs text-muted">{{ config('mitra.address') }} &middot; HP: {{ config('mitra.phone_display') }}</p>
                </div>
            </div>
            <h1 class="mt-2 font-display text-base font-bold text-ink">{{ $docTitle }}</h1>
        </header>

        <div class="mt-4 grid grid-cols-1 gap-4 text-xs sm:grid-cols-2 print:grid-cols-2">
            <div>
                <p class="font-semibold text-ink">Kepada Yth:</p>
                <p class="font-semibold text-ink">{{ $hospitalName }}</p>
                @if ($order->customer?->address || $order->customer?->city)
                    <p class="text-muted">{{ $order->customer?->address }} {{ $order->customer?->city ? '('.$order->customer->city.')' : '' }}</p>
                @endif
            </div>
            <div class="space-y-0.5">
                <p><strong>No. Nota:</strong> {{ $order->nota_number ?? '-' }}</p>
                <p><strong>No. PO:</strong> {{ $order->order_number }}</p>
                <p><strong>Ref. PO RS:</strong> {{ $order->external_po_number ?? '-' }}</p>
                <p><strong>{{ $order->status === 'delivered' ? 'Tgl Realisasi' : 'DRAF · Jadwal Kirim' }}:</strong> {{ $order->realizationDate()->format('d/m/Y') }}</p>
            </div>
        </div>

        <div class="mt-5 overflow-x-auto print:overflow-visible">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-primary-soft text-left text-[11px] font-bold uppercase text-primary-dark">
                        <th scope="col" class="w-10 border border-slate-300 px-2.5 py-2 text-center">No</th>
                        <th scope="col" class="border border-slate-300 px-2.5 py-2">Uraian Bahan Makanan</th>
                        <th scope="col" class="w-20 border border-slate-300 px-2.5 py-2 text-right">Qty PO</th>
                        <th scope="col" class="w-24 border border-slate-300 px-2.5 py-2 text-right">Qty Kirim</th>
                        <th scope="col" class="w-16 border border-slate-300 px-2.5 py-2">Satuan</th>
                        @if ($showPrices)
                            <th scope="col" class="w-28 border border-slate-300 px-2.5 py-2 text-right">Harga Kontrak</th>
                            <th scope="col" class="w-32 border border-slate-300 px-2.5 py-2 text-right">Subtotal</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $idx => $item)
                        <tr>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center">{{ $idx + 1 }}</td>
                            <td class="border border-slate-300 px-2.5 py-1.5">
                                <span class="font-semibold text-ink">{{ $item->ingredient?->name ?? $item->raw_item_name }}</span>
                                @if ($internal && $item->notes)
                                    <div class="text-[11px] text-muted">{{ $item->notes }}</div>
                                @endif
                            </td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-right tabular-nums">{{ $fmtQty((float) $item->quantity) }}</td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-right font-semibold tabular-nums">{{ $draft ? '-' : $fmtQty($item->effectiveQuantity()) }}</td>
                            <td class="border border-slate-300 px-2.5 py-1.5">{{ $item->unit }}</td>
                            @if ($showPrices)
                                <td class="border border-slate-300 px-2.5 py-1.5 text-right tabular-nums">Rp {{ number_format((float) $item->unit_sell_price, 0, ',', '.') }}</td>
                                <td class="border border-slate-300 px-2.5 py-1.5 text-right tabular-nums">Rp {{ number_format($draft ? $item->orderedSubtotal() : (float) $item->subtotal_sell, 0, ',', '.') }}</td>
                            @endif
                        </tr>
                    @endforeach
                    @if ($showPrices)
                        <tr class="bg-slate-50 font-bold text-ink">
                            <td colspan="6" class="border border-slate-300 px-2.5 py-2 text-right">{{ $draft ? 'ESTIMASI PESANAN' : 'TOTAL NOTA' }}</td>
                            <td class="border border-slate-300 px-2.5 py-2 text-right tabular-nums">Rp {{ number_format($draft ? $order->draftNotaTotal() : (float) $order->total_sell_amount, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        @if ($internal && ! empty($order->notes))
            <div class="mt-4 rounded border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-ink">
                <strong>Catatan Pengiriman:</strong> {{ $order->notes }}
            </div>
        @endif

        @if ($draft)
            <p class="mt-4 text-xs text-muted">Nilai mengikuti PO terakhir yang disetujui. Tagihan mengikuti nota final berdasarkan realisasi.</p>
        @elseif (! $showPrices)
            <div class="avoid-break mt-10 grid grid-cols-2 gap-8 border-t border-line pt-6 text-center text-small">
                <div>
                    <p class="text-muted">Hormat kami, PT MAS Supply</p>
                    <div class="my-2 flex h-24 items-end justify-center">
                        @if (! empty($ownerSignatureDataUri))
                            <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Iwan" class="max-h-20 w-auto object-contain">
                        @endif
                    </div>
                    <div class="inline-block border-b border-line px-6 pb-0.5 font-semibold text-ink">Iwan</div>
                    <p class="mt-1 text-xs text-muted">Pemilik PT MAS Supply</p>
                </div>
                <div>
                    <p class="text-muted">Penerima, Pihak Rumah Sakit</p>
                    <div class="my-2 h-24"></div>
                    <div class="inline-block border-b border-line px-6 pb-0.5 font-semibold text-ink">( ............................................ )</div>
                    <p class="mt-1 text-xs text-muted">Instalasi Gizi / Penerima RS</p>
                </div>
            </div>
        @else
            <x-document-signature-footer
                leftHeading="Hormat kami, PT MAS Supply"
                leftSub="Pemilik PT MAS Supply"
                rightHeading="Penerima, Pihak Rumah Sakit"
                rightSub="Instalasi Gizi / Penerima RS"
                :canEditOwner="$canEditOwnerSig"
                :ownerSignatureDataUri="$ownerSignatureDataUri ?? null" />
        @endif

        <p class="mt-6 text-right text-[11px] text-muted">
            Dicetak dari Sistem PT MAS pada {{ $printedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
        </p>
    </main>

    @if ($canInteractiveSign)
        @include('components.report-signature-modal')
    @endif
</body>
</html>
