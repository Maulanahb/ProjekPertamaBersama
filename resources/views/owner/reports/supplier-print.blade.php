<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
    <title>Laporan Rekapitulasi Mitra Supplier — FoodFlow</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 15mm 15mm 15mm;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                font-size: 11px;
                color: #000;
                background: #fff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .print-container {
                max-width: 100% !important;
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }

            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }

            thead {
                display: table-header-group;
            }

            tr {
                page-break-inside: avoid;
            }

            .avoid-break {
                page-break-inside: avoid;
            }

            .page-break {
                page-break-after: always;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-canvas p-6 font-sans text-ink" x-data="digitalSignatureApp('Staff Pengadaan & Logistik', @js(auth()->user()?->name ?? 'Owner FoodFlow'))" x-init="initSignatures()">

    <main class="print-container mx-auto max-w-4xl rounded-card bg-white p-8 shadow-card print:rounded-none print:p-0 print:shadow-none">

        {{-- Bilah atas (tidak ikut tercetak) --}}
        <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <a href="{{ route('owner.reports.index') }}" class="text-body font-medium text-primary hover:text-primary-dark">
                &larr; Kembali ke Pusat Laporan
            </a>
            <div class="flex items-center gap-2.5">
                <button type="button" @click="resetAll()" title="Bersihkan tanda tangan dan kembalikan nama ke awal" class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-muted shadow-sm transition hover:bg-slate-50 hover:text-ink">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Reset</span>
                </button>
                <button type="button" @click="openSignModal('signer2', signer2Name, 'Owner / Direktur Operasional')" class="inline-flex items-center gap-2 rounded-full border border-primary/30 bg-primary/5 px-4 py-2 text-small font-medium text-primary shadow-sm transition hover:bg-primary/10">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                    <span>Tanda Tangan Digital</span>
                </button>
                <button type="button" @click="validateAndExport()" 
                        class="inline-flex items-center gap-2 rounded-full bg-primary hover:bg-primary-dark text-white cursor-pointer shadow-card px-5 py-2 text-small font-semibold transition">
                    <x-icon name="printer" class="h-4 w-4" />
                    <span>Cetak Dokumen / Simpan PDF</span>
                </button>
            </div>

            <form method="GET" action="{{ route('owner.reports.suppliers') }}" class="flex w-full flex-wrap items-center gap-2 border-t border-line/60 pt-3 text-xs">
                <label for="filter_from_date" class="font-medium text-muted">Periode:</label>
                <input id="filter_from_date" type="date" name="from_date" value="{{ $fromDate }}"
                       class="h-8 rounded-lg border border-line bg-white px-2.5 text-xs text-ink focus:border-primary focus:ring-1 focus:ring-primary">
                <span class="text-muted">s/d</span>
                <input id="filter_to_date" type="date" name="to_date" value="{{ $toDate }}" aria-label="Sampai tanggal"
                       class="h-8 rounded-lg border border-line bg-white px-2.5 text-xs text-ink focus:border-primary focus:ring-1 focus:ring-primary">
                <button type="submit"
                        class="inline-flex h-8 items-center rounded-lg border border-primary/30 bg-primary/5 px-3 font-semibold text-primary transition hover:bg-primary/10">
                    Terapkan
                </button>
            </form>

            <div class="w-full mt-2 flex items-center justify-between rounded-lg border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs text-ink">
                <span class="flex items-center gap-2">
                    <svg class="h-4 w-4 text-primary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span><strong>Mode Cetak Fleksibel:</strong> Anda dapat membubuhkan tanda tangan digital (klik <em>Tanda Tangani Digital</em>), atau langsung mencetak dokumen untuk tanda tangan manual (basah) dengan pena. Nama penanggung jawab dapat diedit langsung.</span>
                </span>
                <span x-show="signatures.signer1 || signatures.signer2" class="inline-flex items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                    <span>✓ Ttd Digital Aktif</span>
                </span>
            </div>
        </div>

        {{-- KOP SURAT RESMI --}}
        <div class="mb-6 flex items-start justify-between border-b-2 border-ink pb-4">
            <div>
                <h1 class="font-display text-2xl font-bold tracking-tight text-ink">FOODFLOW CATERING &amp; LOGISTICS</h1>
                <p class="mt-0.5 text-small text-muted">Sistem Informasi Manajemen Persediaan &amp; Pengadaan Bahan Makanan Sehat</p>
                <p class="text-small text-muted">{{ config('mitra.address') }} | Telp: {{ config('mitra.phone_display') }}</p>
            </div>
            <div class="text-right">
                <span class="inline-block rounded-full bg-primary/10 px-3 py-1 text-label uppercase text-primary">DOKUMEN RESMI</span>
                <p class="mt-1 text-small text-muted">Dicetak: {{ $printedAt->format('d/m/Y H:i') }}</p>
            </div>
        </div>

        {{-- JUDUL LAPORAN --}}
        <div class="mb-6 text-center">
            <h2 class="font-display text-h3 uppercase tracking-wide text-ink">LAPORAN REKAPITULASI &amp; EVALUASI MITRA SUPPLIER</h2>
            <p class="mt-1 text-small font-medium text-muted">
                Periode: {{ \Carbon\Carbon::parse($fromDate)->translatedFormat('d F Y') }} s/d {{ \Carbon\Carbon::parse($toDate)->translatedFormat('d F Y') }}
            </p>
        </div>

        {{-- RINGKASAN METRIK --}}
        <div class="mb-6 grid grid-cols-3 gap-4">
            <div class="rounded-lg border border-line bg-canvas/40 p-3.5 text-center">
                <div class="text-label uppercase text-muted">Total Mitra Terdaftar</div>
                <div class="font-display text-xl font-bold text-ink mt-1">{{ count($reportData) }} Vendor</div>
            </div>
            <div class="rounded-lg border border-line bg-canvas/40 p-3.5 text-center">
                <div class="text-label uppercase text-muted">Total PO Periode Ini</div>
                <div class="font-display text-xl font-bold text-primary mt-1">{{ $totalAllPo }} Transaksi</div>
            </div>
            <div class="rounded-lg border border-line bg-canvas/40 p-3.5 text-center">
                <div class="text-label uppercase text-muted">Total Belanja Pengadaan</div>
                <div class="font-display text-xl font-bold text-ink mt-1">Rp {{ number_format($totalAllSpend, 0, ',', '.') }}</div>
            </div>
        </div>

        {{-- TABEL MITRA SUPPLIER --}}
        <div class="mb-8 overflow-x-auto">
            <table class="min-w-full border border-line text-small">
                <thead class="bg-primary/5 text-ink">
                    <tr>
                        <th class="px-3 py-2 text-left text-label uppercase">No.</th>
                        <th class="px-3 py-2 text-left text-label uppercase">Nama Supplier &amp; PIC</th>
                        <th class="px-3 py-2 text-left text-label uppercase">Kontak / WA</th>
                        <th class="px-3 py-2 text-left text-label uppercase">Alamat</th>
                        <th class="px-3 py-2 text-center text-label uppercase">PO Terbit</th>
                        <th class="px-3 py-2 text-right text-label uppercase">Total Belanja (Rp)</th>
                        <th class="px-3 py-2 text-center text-label uppercase">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($reportData as $index => $row)
                        @php
                            $s = $row['supplier'];
                        @endphp
                        <tr>
                            <td class="px-3 py-2 text-muted">{{ $index + 1 }}</td>
                            <td class="px-3 py-2 font-medium text-ink">
                                <div>{{ $s->name }}</div>
                            </td>
                            <td class="px-3 py-2 text-muted">
                                <div>{{ $s->phone ?? '—' }}</div>
                                <div class="text-[10px] text-muted">{{ $s->email ?? '' }}</div>
                            </td>
                            <td class="px-3 py-2 text-muted text-xs max-w-xs truncate">{{ $s->address ?? '—' }}</td>
                            <td class="px-3 py-2 text-center font-medium tabular-nums">{{ $row['po_count'] }}</td>
                            <td class="px-3 py-2 text-right font-semibold tabular-nums text-ink">
                                {{ $row['po_spend'] > 0 ? 'Rp ' . number_format($row['po_spend'], 0, ',', '.') : '—' }}
                            </td>
                            <td class="px-3 py-2 text-center">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $s->is_active ? 'bg-success-bg text-success-text' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $s->is_active ? 'Aktif' : 'Non-Aktif' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-3 py-6 text-center text-muted">
                                Tidak ada data supplier yang terdaftar.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- KOLOM TANDA TANGAN DIGITAL --}}
        <div class="avoid-break mt-8 grid grid-cols-2 gap-8 border-t border-line pt-6 text-center text-small">
            <div>
                <p class="text-muted">Penanggung Jawab Pengadaan &amp; Logistik,</p>
                
                <div class="relative my-2 flex h-20 items-center justify-center">
                    <template x-if="signatures.signer1">
                        <div class="group relative flex flex-col items-center">
                            <img :src="signatures.signer1" alt="Tanda Tangan" class="h-16 max-w-[200px] object-contain">
                            <span class="mt-0.5 text-[10px] text-muted print:text-[9px]">
                                Ditandatangani digital • <span x-text="timestamps.signer1"></span>
                            </span>
                            <div class="no-print absolute -top-2 right-0 hidden gap-1 rounded bg-white/95 p-0.5 shadow-sm group-hover:flex">
                                <button type="button" @click="openSignModal('signer1', signer1Name, 'Penanggung Jawab Pengadaan & Logistik')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:bg-primary/10">Ubah</button>
                                <button type="button" @click="removeSignature('signer1')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-danger-text hover:bg-danger-bg">Hapus</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="!signatures.signer1">
                        <div class="w-full">
                            <button type="button" @click="openSignModal('signer1', signer1Name, 'Penanggung Jawab Pengadaan & Logistik')" 
                                    class="no-print mx-auto flex h-16 w-52 flex-col items-center justify-center rounded-xl border-2 border-dashed border-primary/30 bg-primary/5 text-primary transition hover:border-primary hover:bg-primary/10">
                                <span class="flex items-center gap-1.5 text-xs font-semibold">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                    Tanda Tangani Digital
                                </span>
                                <span class="text-[10px] text-muted">Klik untuk gores kanvas</span>
                            </button>
                            <div class="hidden print:block h-16"></div>
                        </div>
                    </template>
                </div>

                <div class="inline-block border-b border-muted px-2 pb-0.5">
                    <input type="text" x-model="signer1Name" aria-label="Nama staf pengadaan"
                        class="no-print bg-transparent text-center font-semibold text-ink border-0 focus:ring-1 focus:ring-primary rounded px-2 py-0.5 text-small w-64 hover:bg-slate-50 transition"
                        placeholder="Ketik nama staf pengadaan...">
                    <span class="hidden print:inline font-semibold text-ink" x-text="signer1Name || '( ............................................ )'"></span>
                </div>
                <p class="mt-1 text-small text-muted">Divisi Pengadaan &amp; Logistik</p>
            </div>

            <div>
                <p class="text-muted">Mengetahui &amp; Menyetujui,</p>
                
                <div class="relative my-2 flex h-20 items-center justify-center">
                    <template x-if="signatures.signer2">
                        <div class="group relative flex flex-col items-center">
                            <img :src="signatures.signer2" alt="Tanda Tangan" class="h-16 max-w-[200px] object-contain">
                            <span class="mt-0.5 text-[10px] text-muted print:text-[9px]">
                                Ditandatangani digital • <span x-text="timestamps.signer2"></span>
                            </span>
                            <div class="no-print absolute -top-2 right-0 hidden gap-1 rounded bg-white/95 p-0.5 shadow-sm group-hover:flex">
                                <button type="button" @click="openSignModal('signer2', signer2Name, 'Owner / Direktur Operasional')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:bg-primary/10">Ubah</button>
                                <button type="button" @click="removeSignature('signer2')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-danger-text hover:bg-danger-bg">Hapus</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="!signatures.signer2">
                        <div class="w-full">
                            <button type="button" @click="openSignModal('signer2', signer2Name, 'Owner / Direktur Operasional')" 
                                    class="no-print mx-auto flex h-16 w-52 flex-col items-center justify-center rounded-xl border-2 border-dashed border-primary/30 bg-primary/5 text-primary transition hover:border-primary hover:bg-primary/10">
                                <span class="flex items-center gap-1.5 text-xs font-semibold">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                    Tanda Tangani Digital
                                </span>
                                <span class="text-[10px] text-muted">Klik untuk gores kanvas</span>
                            </button>
                            <div class="hidden print:block h-16"></div>
                        </div>
                    </template>
                </div>

                <div class="inline-block border-b border-muted px-2 pb-0.5">
                    <input type="text" x-model="signer2Name" aria-label="Nama owner atau direktur operasional"
                        class="no-print bg-transparent text-center font-semibold text-ink border-0 focus:ring-1 focus:ring-primary rounded px-2 py-0.5 text-small w-64 hover:bg-slate-50 transition"
                        placeholder="Ketik nama owner / direktur...">
                    <span class="hidden print:inline font-semibold text-ink" x-text="signer2Name || '( ............................................ )'"></span>
                </div>
                <p class="mt-1 text-small text-muted">Owner / Direktur Operasional</p>
            </div>
        </div>

    </main>

    @include('components.report-signature-modal')

</body>
</html>
