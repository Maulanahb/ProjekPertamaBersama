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
                border: none !important;
                padding: 0 !important;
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
<body class="bg-slate-100 text-ink antialiased">

    {{-- Toolbar Aksi Cetak & Filter Periode (disembunyikan saat print) --}}
    <div class="no-print sticky top-0 z-30 border-b border-line bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ $resolvedBackUrl }}" class="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50">
                    &larr; Kembali ke Pusat Laporan
                </a>

                @if ($fromDate && $toDate)
                <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2 text-xs">
                    <label for="filter_from_date" class="sr-only">Dari Tanggal</label>
                    <input type="date" id="filter_from_date" name="from_date" value="{{ $fromDate }}"
                        class="rounded border border-line bg-white px-2 py-1 text-xs text-ink">
                    <span class="text-muted">s/d</span>
                    <label for="filter_to_date" class="sr-only">Sampai Tanggal</label>
                    <input type="date" id="filter_to_date" name="to_date" value="{{ $toDate }}"
                        class="rounded border border-line bg-white px-2 py-1 text-xs text-ink">
                    <button type="submit" class="rounded border border-line bg-slate-100 px-2.5 py-1 text-xs font-semibold text-ink hover:bg-slate-200 cursor-pointer">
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
        <article class="report-sheet rounded-xl border border-line bg-white p-6 shadow-sm sm:p-10">

            {{-- Kop Perusahaan Seragam --}}
            <header class="flex flex-col gap-4 border-b-2 border-slate-900 pb-5 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <div class="font-display text-2xl font-bold tracking-tight text-slate-900">
                        FOODFLOW Catering &amp; Logistics
                    </div>
                    <p class="mt-0.5 text-sm font-semibold text-slate-700">Sistem Informasi Manajemen Katering</p>
                    <p class="mt-1 text-xs text-slate-600">{{ $companyAddress }}</p>
                    <p class="text-xs text-slate-600">Telp {{ $companyPhone }}</p>
                </div>

                <div class="sm:text-right">
                    <div class="inline-block rounded bg-slate-900 px-3 py-1 text-xs font-bold uppercase tracking-widest text-white">
                        LAPORAN
                    </div>
                    <div class="mt-2 text-xs text-slate-600">
                        Dicetak: <span class="font-semibold text-slate-900">{{ $printed->locale('id')->translatedFormat('d F Y, H:i') }} WIB</span>
                    </div>
                    <div class="text-xs text-slate-600">
                        Unit / Peran: <span class="font-semibold text-slate-900">{{ $signerRoleLabel }}</span>
                    </div>
                </div>
            </header>

            {{-- Judul & Periode Laporan --}}
            <section class="mt-6">
                <h1 class="font-display text-xl font-bold uppercase tracking-tight text-slate-900">{{ $title }}</h1>
                @if ($subtitle)
                    <p class="mt-1 text-xs text-slate-600">{{ $subtitle }}</p>
                @endif
                @if ($fromDate && $toDate)
                    <p class="mt-1.5 text-xs font-medium text-slate-700">
                        Periode: <span class="font-semibold text-slate-900">{{ \Illuminate\Support\Carbon::parse($fromDate)->locale('id')->translatedFormat('d F Y') }}</span>
                        s/d
                        <span class="font-semibold text-slate-900">{{ \Illuminate\Support\Carbon::parse($toDate)->locale('id')->translatedFormat('d F Y') }}</span>
                    </p>
                @endif
            </section>

            {{-- Ringkasan Metrik --}}
            @if (! empty($summaryCards))
            <section class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($summaryCards as $card)
                <div class="rounded-lg border border-slate-200 bg-slate-50/80 p-3.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ $card['label'] }}</div>
                    <div class="mt-1 text-lg font-bold text-slate-900">{{ $card['value'] }}</div>
                    @if (! empty($card['note']))
                        <div class="mt-0.5 text-[11px] text-slate-500">{{ $card['note'] }}</div>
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
            <section class="signature-block mt-10 border-t border-slate-200 pt-6" x-data="digitalSignatureApp(@js($signerName), @js($signerRoleLabel))">
                <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-semibold text-slate-700">Mode Cetak Fleksibel:</span>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" x-model="mode" value="manual" class="text-primary"> Manual (Cetak)
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" x-model="mode" value="digital" class="text-primary"> Tanda Tangani Digital
                        </label>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="signer_name_input" class="text-slate-600">Penanggung Jawab:</label>
                        <input id="signer_name_input" type="text" x-model="signer" aria-label="{{ $signerAriaLabel }}"
                            class="rounded border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900">
                    </div>
                </div>

                <div class="flex justify-end">
                    <div class="w-64 text-center">
                        <div class="text-xs text-slate-600">Kota Kediri, {{ $printed->locale('id')->translatedFormat('d F Y') }}</div>
                        <div class="mt-0.5 text-xs font-semibold text-slate-900" x-text="roleTitle"></div>

                        <template x-if="mode === 'digital'">
                            <div class="my-4 rounded border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-[11px] text-emerald-800">
                                <div class="font-semibold">Ditandatangani Secara Elektronik</div>
                                <div>FoodFlow ERP &middot; {{ $printed->format('d/m/Y H:i') }} WIB</div>
                            </div>
                        </template>

                        <template x-if="mode === 'manual'">
                            <div class="h-16"></div>
                        </template>

                        <div class="border-b border-slate-400"></div>
                        <div class="mt-1.5 text-sm font-bold text-slate-900" x-text="signer"></div>
                        <div class="text-xs text-slate-500" x-text="roleTitle"></div>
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
