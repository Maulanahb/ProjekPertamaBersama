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
        'owner' => 'Owner / Manajemen',
        'admin' => 'Staff Operasional (Admin)',
        'gudang' => 'Staff Gudang & Persediaan',
        'produksi' => 'Staff Produksi Dapur',
        default => 'Petugas FoodFlow',
    };
    $signerAriaLabel = $roleValue === 'owner'
        ? 'Nama owner atau direktur operasional'
        : 'Nama penanggung jawab ' . $signerRoleLabel;
    $signerName = $user?->name ?? 'Petugas';
    $printed = $printedAt ?? now(config('app.timezone', 'Asia/Jakarta'));
    $companyAddress = config('mitra.address', 'Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127');
    $companyPhone = config('mitra.phone_display', '0853-3477-2234');
    $resolvedBackUrl = $backUrl ?? (\Illuminate\Support\Facades\Route::has('reports.index') ? route('reports.index') : route('dashboard'));
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — FoodFlow</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        table.report-table thead th {
            background-color: #1D4ED8 !important;
            color: #FFFFFF !important;
            border-color: #1E40AF !important;
        }
        table.report-table tbody tr:nth-child(even) {
            background-color: #F8FAFF;
        }
        table.report-table tbody td {
            border-color: #DBEAFE !important;
        }
        @page {
            size: A4 portrait;
            margin: 12mm 12mm 14mm 12mm;
        }
        @media print {
            .no-print { display: none !important; }
            body {
                background: #ffffff !important;
                color: #0f172a !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .report-sheet {
                box-shadow: none !important;
                border-left: none !important;
                border-right: none !important;
                border-bottom: none !important;
                padding: 12px 0 0 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
            }
            table.report-table {
                width: 100% !important;
                border-collapse: collapse !important;
                font-size: 9pt !important;
            }
            table.report-table thead {
                display: table-header-group !important;
            }
            table.report-table tfoot {
                display: table-footer-group !important;
            }
            table.report-table tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .signature-block {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
        }
    </style>
</head>
<body class="bg-blue-50/40 text-ink antialiased">

    {{-- Toolbar Aksi Cetak & Filter Periode (disembunyikan saat print) --}}
    <div class="no-print sticky top-0 z-30 border-b border-blue-100 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ $resolvedBackUrl }}" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50/60 px-3 py-1.5 text-xs font-semibold text-primary hover:bg-blue-100/70 transition">
                    &larr; Kembali ke Pusat Laporan
                </a>

                @if ($fromDate && $toDate)
                <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2 text-xs">
                    <label for="filter_from_date" class="sr-only">Dari Tanggal</label>
                    <input type="date" id="filter_from_date" name="from_date" value="{{ $fromDate }}"
                        class="rounded border border-blue-200 bg-white px-2 py-1 text-xs text-ink focus:border-primary focus:ring-1 focus:ring-primary">
                    <span class="text-muted">s/d</span>
                    <label for="filter_to_date" class="sr-only">Sampai Tanggal</label>
                    <input type="date" id="filter_to_date" name="to_date" value="{{ $toDate }}"
                        class="rounded border border-blue-200 bg-white px-2 py-1 text-xs text-ink focus:border-primary focus:ring-1 focus:ring-primary">
                    <button type="submit" class="rounded border border-primary/30 bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary hover:bg-primary/20 cursor-pointer transition">
                        Terapkan
                    </button>
                </form>
                @endif
            </div>

            <button type="button" onclick="window.print()"
                class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-primary-dark cursor-pointer">
                <x-icon name="printer" class="h-4 w-4" />
                <span>Cetak Dokumen / Simpan PDF</span>
            </button>
        </div>
    </div>

    {{-- Lembar Dokumen Laporan Resmi --}}
    <main class="print-container mx-auto my-6 max-w-5xl px-4 sm:px-6">
        <article class="report-sheet rounded-xl border border-blue-100 border-t-4 border-t-primary bg-white p-6 shadow-sm sm:p-10">

            {{-- Kop Perusahaan Seragam FoodFlow (Aksen Biru) --}}
            <header class="flex flex-col gap-4 border-b-2 border-primary pb-5 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <div class="font-display text-2xl font-bold tracking-tight text-primary">
                        FOODFLOW Catering &amp; Logistics
                    </div>
                    <p class="mt-0.5 text-sm font-semibold text-blue-900">Sistem Informasi Manajemen Katering</p>
                    <p class="mt-1 text-xs text-slate-600">{{ $companyAddress }}</p>
                    <p class="text-xs font-medium text-blue-800">Telp {{ $companyPhone }}</p>
                </div>

                <div class="sm:text-right">
                    <div class="inline-block rounded-md bg-primary px-3.5 py-1 text-xs font-bold uppercase tracking-widest text-white shadow-xs">
                        LAPORAN
                    </div>
                    <div class="mt-2 text-xs text-slate-600">
                        Dicetak: <span class="font-semibold text-slate-900">{{ $printed->locale('id')->translatedFormat('d F Y, H:i') }} WIB</span>
                    </div>
                    <div class="text-xs text-slate-600">
                        Unit / Peran: <span class="font-semibold text-primary">{{ $signerRoleLabel }}</span>
                    </div>
                </div>
            </header>

            {{-- Judul & Periode Laporan --}}
            <section class="mt-6 rounded-lg border-l-4 border-primary bg-blue-50/60 px-4 py-3">
                <h1 class="font-display text-xl font-bold uppercase tracking-tight text-blue-950">{{ $title }}</h1>
                @if ($subtitle)
                    <p class="mt-1 text-xs text-slate-600">{{ $subtitle }}</p>
                @endif
                @if ($fromDate && $toDate)
                    <p class="mt-1.5 text-xs font-medium text-blue-900">
                        Periode: <span class="font-semibold">{{ \Illuminate\Support\Carbon::parse($fromDate)->locale('id')->translatedFormat('d F Y') }}</span>
                        s/d
                        <span class="font-semibold">{{ \Illuminate\Support\Carbon::parse($toDate)->locale('id')->translatedFormat('d F Y') }}</span>
                    </p>
                @endif
            </section>

            {{-- Ringkasan Metrik --}}
            @if (! empty($summaryCards))
            <section class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($summaryCards as $card)
                <div class="rounded-lg border border-blue-200/80 bg-blue-50/50 p-3.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-blue-700">{{ $card['label'] }}</div>
                    <div class="mt-1 text-lg font-bold text-blue-950">{{ $card['value'] }}</div>
                    @if (! empty($card['note']))
                        <div class="mt-0.5 text-[11px] text-slate-600">{{ $card['note'] }}</div>
                    @endif
                </div>
                @endforeach
            </section>
            @endif

            {{-- Konten Tabel Utama --}}
            <section class="mt-6 overflow-x-auto">
                {{ $slot }}
            </section>

            {{-- Blok Tanda Tangan Digital / Manual (Mode Cetak Fleksibel) --}}
            <section class="signature-block mt-10 border-t border-blue-100 pt-6" x-data="digitalSignatureApp(@js($signerName), @js($signerRoleLabel))">
                <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50/50 p-3 text-xs">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-semibold text-blue-900">Mode Cetak Fleksibel:</span>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700">
                            <input type="radio" x-model="mode" value="manual" class="text-primary"> Manual (Cetak)
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700">
                            <input type="radio" x-model="mode" value="digital" class="text-primary"> Tanda Tangani Digital
                        </label>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="signer_name_input" class="text-blue-900 font-medium">Penanggung Jawab:</label>
                        <input id="signer_name_input" type="text" x-model="signer" aria-label="{{ $signerAriaLabel }}"
                            class="rounded border border-blue-200 bg-white px-2 py-1 text-xs text-slate-900 focus:border-primary focus:ring-1 focus:ring-primary">
                    </div>
                </div>

                <div class="flex justify-end">
                    <div class="w-64 text-center">
                        <div class="text-xs text-slate-600">Kota Kediri, {{ $printed->locale('id')->translatedFormat('d F Y') }}</div>
                        <div class="mt-0.5 text-xs font-semibold text-blue-900" x-text="roleTitle"></div>

                        <template x-if="mode === 'digital'">
                            <div class="my-4 rounded border border-blue-200 bg-blue-50 px-3 py-2 text-[11px] text-blue-900">
                                <div class="font-semibold text-primary">Ditandatangani Secara Elektronik</div>
                                <div>FoodFlow ERP &middot; {{ $printed->format('d/m/Y H:i') }} WIB</div>
                            </div>
                        </template>

                        <template x-if="mode === 'manual'">
                            <div class="h-16"></div>
                        </template>

                        <div class="border-b-2 border-primary/50"></div>
                        <div class="mt-1.5 text-sm font-bold text-slate-900" x-text="signer"></div>
                        <div class="text-xs font-medium text-primary" x-text="roleTitle"></div>
                    </div>
                </div>
            </section>
        </article>
    </main>

    <script>
        function digitalSignatureApp(defaultSigner, defaultRole) {
            return {
                mode: 'manual',
                signer: defaultSigner || 'Petugas',
                roleTitle: defaultRole || 'Petugas FoodFlow',
            };
        }
    </script>
</body>
</html>
