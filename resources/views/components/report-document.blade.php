@props([
    'title',
    'subtitle' => null,
    'fromDate' => null,
    'toDate' => null,
    'printedAt' => null,
    'summaryCards' => [],
    'backUrl' => null,
])

@php
    $user = auth()->user();
    $roleValue = $user?->role?->value ?? '';
    $signerRoleLabel = match ($roleValue) {
        'admin' => 'Admin & Pemilik PT MAS',
        'gudang' => 'Staf Gudang & Pengiriman',
        'customer' => 'Portal Rumah Sakit',
        default => 'Petugas PT MAS',
    };
    $leftHeading = match ($roleValue) {
        'gudang' => 'Penanggung Jawab Gudang & Pengiriman,',
        'admin' => 'Penanggung Jawab Operasional PT MAS,',
        default => 'Disiapkan Oleh,',
    };
    $leftSub = match ($roleValue) {
        'gudang' => 'Divisi Gudang & Distribusi RS',
        'admin' => 'Divisi Administrasi & Supply',
        default => 'Tim Operasional PT MAS',
    };
    $rightHeading = 'Mengetahui & Menyetujui,';
    $rightRoleTitle = match ($roleValue) {
        'admin' => 'Admin & Pemilik PT MAS',
        'gudang' => 'Kepala Gudang & Pengiriman',
        default => 'Manajemen PT MAS',
    };
    $signerAriaLabel = 'Nama penanggung jawab ' . $signerRoleLabel;
    $signerName = $user?->name ?? 'Petugas';
    $printed = $printedAt ?? now(config('app.timezone', 'Asia/Jakarta'));
    $companyAddress = config('mitra.address', 'Malang Raya, Jawa Timur');
    $companyPhone = config('mitra.phone_display', '0812-3456-7890');
    $resolvedBackUrl = $backUrl ?? (\Illuminate\Support\Facades\Route::has('reports.index') ? route('reports.index') : route('dashboard'));
    $cardCount = count($summaryCards);
    $gridColsClass = $cardCount === 3 ? 'grid-cols-1 sm:grid-cols-3' : 'grid-cols-2 sm:grid-cols-4';
@endphp

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
    <title>{{ $title }} — PT MAS Supply</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        table.report-table thead th {
            background-color: #f0f5f2 !important;
            color: #0c291b !important;
            border-color: #dce5df !important;
        }
        table.report-table tbody td {
            border-color: #e4ece7 !important;
        }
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
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .print-container {
                max-width: 100% !important;
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }

            table.report-table {
                width: 100% !important;
                border-collapse: collapse !important;
            }

            table.report-table thead {
                display: table-header-group !important;
            }

            table.report-table tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .avoid-break {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
        }
    </style>
</head>

<body class="min-h-screen bg-canvas p-4 font-sans text-ink sm:p-6"
      x-data="digitalSignatureApp(@js($signerName), @js($signerName))"
      x-init="initSignatures()">

    <main class="print-container mx-auto max-w-4xl rounded-card bg-white p-6 shadow-card sm:p-8 print:rounded-none print:p-0 print:shadow-none">

        {{-- Bilah atas (tidak ikut tercetak) --}}
        <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <a href="{{ $resolvedBackUrl }}" class="text-body font-medium text-ink hover:text-primary">
                &larr; Kembali ke Pusat Laporan
            </a>
            <div class="flex flex-wrap items-center gap-2.5">
                <button type="button" @click="resetAll()" title="Bersihkan tanda tangan dan kembalikan nama ke awal"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3.5 py-2 text-small font-medium text-slate-600 shadow-sm transition hover:bg-slate-50 hover:text-ink cursor-pointer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Atur Ulang</span>
                </button>
                <button type="button" @click="openSignModal('signer2', signer2Name, @js($rightRoleTitle))"
                        class="inline-flex items-center gap-2 rounded-full border border-slate-300 bg-white px-4 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-slate-50 cursor-pointer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                    <span>Tanda Tangan Digital</span>
                </button>
                <button type="button" @click="validateAndExport()"
                        class="inline-flex items-center gap-2 rounded-full bg-[#0C291B] px-5 py-2 text-small font-semibold text-white shadow-card transition hover:bg-[#153E2A] cursor-pointer">
                    <x-icon name="printer" class="h-4 w-4" />
                    <span>Cetak Dokumen / Simpan PDF</span>
                </button>
            </div>

            @if ($fromDate && $toDate)
            @php
                $formatIdDate = static fn (string $iso): string => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $iso;
            @endphp
            <form method="GET" action="{{ url()->current() }}"
                  x-data="{
                      fromIso: @js($fromDate),
                      toIso: @js($toDate),
                      fromDisp: @js($formatIdDate($fromDate)),
                      toDisp: @js($formatIdDate($toDate)),
                      toId(iso) { return /^(\d{4})-(\d{2})-(\d{2})$/.test(iso) ? iso.replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3/$2/$1') : iso; },
                      sync(kind, val) {
                          const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(val.trim());
                          if (m) {
                              const iso = `${m[3]}-${m[2]}-${m[1]}`;
                              if (kind === 'from') this.fromIso = iso; else this.toIso = iso;
                          }
                      }
                  }"
                  class="flex w-full flex-wrap items-center gap-2 border-t border-line/60 pt-3 text-xs">
                <label for="filter_from_date" class="font-medium text-muted">Periode:</label>
                <span class="relative inline-flex items-center">
                    <input id="filter_from_date" type="text" inputmode="numeric" placeholder="hh/bb/tttt"
                           x-model="fromDisp" @input="sync('from', fromDisp)"
                           class="h-8 w-32 rounded-lg border border-line bg-white pl-2.5 pr-7 text-xs text-ink focus:border-primary focus:ring-1 focus:ring-primary">
                    <input type="hidden" name="from_date" :value="fromIso">
                    <button type="button" aria-label="Pilih tanggal mulai dari kalender"
                            @click="$refs.fromPicker.showPicker ? $refs.fromPicker.showPicker() : $refs.fromPicker.click()"
                            class="absolute right-1.5 text-muted hover:text-primary">
                        <x-icon name="calendar" class="h-3.5 w-3.5" />
                    </button>
                    <input x-ref="fromPicker" type="date" tabindex="-1" aria-hidden="true" :value="fromIso"
                           @change="fromIso = $event.target.value; fromDisp = toId(fromIso)"
                           class="pointer-events-none absolute right-1 top-1/2 h-0 w-0 opacity-0">
                </span>
                <span class="text-muted">s/d</span>
                <span class="relative inline-flex items-center">
                    <input id="filter_to_date" type="text" inputmode="numeric" placeholder="hh/bb/tttt" aria-label="Sampai tanggal"
                           x-model="toDisp" @input="sync('to', toDisp)"
                           class="h-8 w-32 rounded-lg border border-line bg-white pl-2.5 pr-7 text-xs text-ink focus:border-primary focus:ring-1 focus:ring-primary">
                    <input type="hidden" name="to_date" :value="toIso">
                    <button type="button" aria-label="Pilih tanggal akhir dari kalender"
                            @click="$refs.toPicker.showPicker ? $refs.toPicker.showPicker() : $refs.toPicker.click()"
                            class="absolute right-1.5 text-muted hover:text-primary">
                        <x-icon name="calendar" class="h-3.5 w-3.5" />
                    </button>
                    <input x-ref="toPicker" type="date" tabindex="-1" aria-hidden="true" :value="toIso"
                           @change="toIso = $event.target.value; toDisp = toId(toIso)"
                           class="pointer-events-none absolute right-1 top-1/2 h-0 w-0 opacity-0">
                </span>
                <button type="submit"
                        class="inline-flex h-8 items-center rounded-full border border-[#9EE04B]/70 bg-[#EBF9D8]/60 px-4 text-xs font-semibold text-[#0C291B] transition hover:bg-[#EBF9D8] cursor-pointer">
                    Terapkan
                </button>
            </form>
            @endif

            <div class="mt-2 flex w-full items-center justify-between rounded-xl border border-[#9EE04B]/60 bg-[#EBF9D8]/50 px-4 py-2.5 text-xs text-[#0C291B]">
                <span class="flex items-center gap-2">
                    <svg class="h-4 w-4 shrink-0 text-[#3D7A68]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span><strong>Mode Cetak Fleksibel:</strong> Anda dapat membubuhkan tanda tangan digital (klik <em>Tanda Tangani Digital</em>), atau langsung mencetak dokumen untuk tanda tangan manual (basah) dengan pena. Nama penanggung jawab dapat diedit langsung.</span>
                </span>
                <span x-show="signatures.signer1 || signatures.signer2" x-cloak class="inline-flex shrink-0 items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                    <span>Ttd Digital Aktif</span>
                </span>
            </div>
        </div>

        {{-- KOP SURAT RESMI (Soft Pine & Lime) --}}
        <div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-[#9EE04B]/60 bg-[#EBF9D8]/50 p-5 sm:flex-row sm:items-start sm:p-6">
            <div class="flex items-start gap-3.5">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full border border-[#DCE5DF] bg-white p-1">
                    <img src="{{ asset('images/logo-ptmas.png') }}" alt="Logo PT. Manggala Areta Solusindo" class="h-full w-full object-contain">
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-tight text-[#0C291B]">
                        PT MAS SUPPLY
                    </h1>
                    <p class="mt-0.5 text-xs font-semibold text-[#3D7A68]">
                        PT. Manggala Areta Solusindo · Hospital Raw-Food Supply &amp; Distribution
                    </p>
                    <p class="mt-2 text-xs text-[#46574D]">
                        Sistem Supply &amp; Penagihan Bahan Makanan Rumah Sakit
                    </p>
                    <p class="mt-0.5 text-xs text-[#46574D]">
                        {{ $companyAddress }} | Telp {{ $companyPhone }}
                    </p>
                </div>
            </div>

            <div class="sm:text-right">
                <span class="inline-flex items-center rounded-full bg-[#9EE04B] px-3 py-1 text-[11px] font-bold uppercase tracking-wide text-[#0C291B]">
                    LAPORAN RESMI
                </span>
                <p class="mt-2 text-xs font-semibold text-[#0C291B] tabular-nums">
                    Dicetak: {{ $printed->format('d/m/Y H:i') }} WIB
                </p>
                <p class="mt-0.5 text-xs text-[#46574D]">
                    {{ $signerRoleLabel }}
                </p>
            </div>
        </div>

        {{-- JUDUL LAPORAN --}}
        <div class="mb-6 text-center">
            <h2 class="font-display text-h3 uppercase tracking-wide text-ink">{{ $title }}</h2>
            @if ($subtitle)
            <p class="mt-1 text-small text-muted">{{ $subtitle }}</p>
            @endif
            @if ($fromDate && $toDate)
            <p class="mt-1 text-small font-medium text-muted">
                Periode: {{ \Illuminate\Support\Carbon::parse($fromDate)->locale('id')->translatedFormat('d F Y') }} s/d {{ \Illuminate\Support\Carbon::parse($toDate)->locale('id')->translatedFormat('d F Y') }}
            </p>
            @endif
        </div>

        {{-- RINGKASAN KPI --}}
        @if (! empty($summaryCards))
        <div class="avoid-break mb-6 grid {{ $gridColsClass }} gap-4">
            @foreach ($summaryCards as $card)
            <div class="rounded-2xl border {{ $loop->last ? 'border-[#9EE04B]/70 bg-[#EBF9D8]/50' : 'border-[#DCE5DF] bg-white' }} p-4 text-center">
                <span class="text-label uppercase text-muted">{{ $card['label'] }}</span>
                <p class="mt-1 font-display text-h3 font-bold text-ink">{{ $card['value'] }}</p>
                @if (! empty($card['note']))
                <p class="mt-0.5 text-[11px] text-muted">{{ $card['note'] }}</p>
                @endif
            </div>
            @endforeach
        </div>
        @endif

        {{-- TABEL DATA --}}
        <div class="mb-8 overflow-x-auto">
            {{ $slot }}
        </div>

        {{-- KOLOM TANDA TANGAN DIGITAL (2 Kolom — Identik dengan format Mutia) --}}
        <div class="avoid-break mt-8 grid grid-cols-2 gap-8 border-t border-line pt-6 text-center text-small">
            <div>
                <p class="text-muted">{{ $leftHeading }}</p>

                <div class="relative my-2 flex h-20 items-center justify-center">
                    <template x-if="signatures.signer1">
                        <div class="group relative flex flex-col items-center">
                            <img :src="signatures.signer1" alt="Tanda Tangan" class="h-16 max-w-[200px] object-contain">
                            <span class="mt-0.5 text-[10px] text-muted print:text-[9px]">
                                Ditandatangani digital • <span x-text="timestamps.signer1"></span>
                            </span>
                            <div class="no-print absolute -top-2 right-0 hidden gap-1 rounded bg-white/95 p-0.5 shadow-sm group-hover:flex">
                                <button type="button" @click="openSignModal('signer1', signer1Name, @js($leftSub))" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:bg-primary/10">Ubah</button>
                                <button type="button" @click="removeSignature('signer1')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-danger-text hover:bg-danger-bg">Hapus</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="!signatures.signer1">
                        <div class="w-full">
                            <button type="button" @click="openSignModal('signer1', signer1Name, @js($leftSub))"
                                    class="no-print mx-auto flex h-16 w-52 flex-col items-center justify-center rounded-xl border-2 border-dashed border-primary/30 bg-primary/5 text-primary transition hover:border-primary hover:bg-primary/10 cursor-pointer">
                                <span class="flex items-center gap-1.5 text-xs font-semibold">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                    Tanda Tangani Digital
                                </span>
                                <span class="text-[10px] text-muted">Klik untuk gores kanvas</span>
                            </button>
                            <div class="hidden h-16 print:block"></div>
                        </div>
                    </template>
                </div>

                <div class="inline-block border-b border-muted px-2 pb-0.5">
                    <input type="text" x-model="signer1Name" aria-label="Nama penanggung jawab operasional"
                        class="no-print w-60 rounded border-0 bg-transparent px-2 py-0.5 text-center text-small font-semibold text-ink transition hover:bg-slate-50 focus:ring-1 focus:ring-primary"
                        placeholder="Ketik nama penanggung jawab...">
                    <span class="hidden font-semibold text-ink print:inline" x-text="signer1Name || '( ............................................ )'"></span>
                </div>
                <p class="mt-1 text-small text-muted">{{ $leftSub }}</p>
            </div>

            <div>
                <p class="text-muted">{{ $rightHeading }}</p>

                <div class="relative my-2 flex h-20 items-center justify-center">
                    <template x-if="signatures.signer2">
                        <div class="group relative flex flex-col items-center">
                            <img :src="signatures.signer2" alt="Tanda Tangan" class="h-16 max-w-[200px] object-contain">
                            <span class="mt-0.5 text-[10px] text-muted print:text-[9px]">
                                Ditandatangani digital • <span x-text="timestamps.signer2"></span>
                            </span>
                            <div class="no-print absolute -top-2 right-0 hidden gap-1 rounded bg-white/95 p-0.5 shadow-sm group-hover:flex">
                                <button type="button" @click="openSignModal('signer2', signer2Name, @js($rightRoleTitle))" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:bg-primary/10">Ubah</button>
                                <button type="button" @click="removeSignature('signer2')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-danger-text hover:bg-danger-bg">Hapus</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="!signatures.signer2">
                        <div class="w-full">
                            <button type="button" @click="openSignModal('signer2', signer2Name, @js($rightRoleTitle))"
                                    class="no-print mx-auto flex h-16 w-52 flex-col items-center justify-center rounded-xl border-2 border-dashed border-primary/30 bg-primary/5 text-primary transition hover:border-primary hover:bg-primary/10 cursor-pointer">
                                <span class="flex items-center gap-1.5 text-xs font-semibold">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                    Tanda Tangani Digital
                                </span>
                                <span class="text-[10px] text-muted">Klik untuk gores kanvas</span>
                            </button>
                            <div class="hidden h-16 print:block"></div>
                        </div>
                    </template>
                </div>

                <div class="inline-block border-b border-muted px-2 pb-0.5">
                    <input type="text" x-model="signer2Name" aria-label="{{ $signerAriaLabel }}"
                        class="no-print w-60 rounded border-0 bg-transparent px-2 py-0.5 text-center text-small font-semibold text-ink transition hover:bg-slate-50 focus:ring-1 focus:ring-primary"
                        placeholder="Ketik nama penanggung jawab...">
                    <span class="hidden font-semibold text-ink print:inline" x-text="signer2Name || '( ............................................ )'"></span>
                </div>
                <p class="mt-1 text-small text-muted">{{ $rightRoleTitle }}</p>
            </div>
        </div>

    </main>

    @include('components.report-signature-modal')

</body>

</html>
