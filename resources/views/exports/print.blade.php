<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} — FoodFlow</title>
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
        }
    </style>
</head>
<body class="min-h-screen bg-canvas p-6 font-sans text-ink antialiased"
      x-data="directSignatureExportApp('{{ $user?->name ?? 'Admin FoodFlow' }}')"
      x-init="init()">

    {{-- Toolbar Aksi Atas (Hanya tampil di layar browser, tersembunyi saat dicetak) --}}
    <div class="no-print sticky top-0 z-30 mb-6 border-b border-line bg-white/95 px-6 py-4 shadow-sm backdrop-blur-md">
        <div class="mx-auto flex max-w-5xl items-center justify-between">
            <div class="flex items-center gap-3">
                <button type="button" onclick="window.opener ? window.close() : history.back()" class="inline-flex items-center gap-2 rounded-full border border-line bg-white px-4 py-2 text-small font-medium text-ink transition hover:bg-primary/5">
                    <x-icon name="arrow-left" class="h-4 w-4" />
                    <span>Tutup Halaman</span>
                </button>
                <span class="text-body font-semibold text-ink">{{ $title }}</span>
            </div>
            <div class="flex items-center gap-2.5">
                <button type="button" @click="autoSign()" class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/5 px-4 py-2 text-small font-medium text-primary shadow-sm transition hover:bg-primary/10">
                    <span>⚡ Ttd Otomatis</span>
                </button>
                <button type="button" @click="clear()" x-show="hasSigned" class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-muted shadow-sm transition hover:bg-slate-50 hover:text-ink">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    <span>Hapus Ttd</span>
                </button>
                <button type="button" @click="validateAndPrint()"
                    class="inline-flex items-center gap-2 rounded-full bg-primary hover:bg-primary-dark text-white cursor-pointer shadow-card px-5 py-2 text-small font-semibold transition">
                    <x-icon name="printer" class="h-4 w-4" />
                    <span>Cetak Dokumen / Simpan PDF</span>
                </button>
            </div>
        </div>
        <div class="mx-auto mt-2 max-w-5xl flex items-center justify-between rounded-lg border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs text-ink">
            <span class="flex items-center gap-2">
                <svg class="h-4 w-4 text-primary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span><strong>Mode Cetak Fleksibel:</strong> Anda dapat menandatangani digital langsung (atau klik <strong>⚡ Ttd Otomatis</strong>), ataupun langsung mencetak dokumen untuk tanda tangan basah (manual pulpen). Nama penanggung jawab dapat diketik bebas.</span>
            </span>
            <span x-show="hasSigned" class="inline-flex items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                <span>✓ Ttd Digital Aktif</span>
            </span>
        </div>
    </div>

    {{-- Kertas Cetak A4 --}}
    <div class="print-container mx-auto my-6 max-w-5xl rounded-card border border-line bg-white p-8 shadow-card sm:p-12">
        {{-- KOP Surat --}}
        <div class="flex items-center justify-between border-b-2 border-primary/20 pb-6">
            <div class="flex items-center gap-4">
                <x-brand-logo class="h-12 w-16" />
                <div>
                    <h1 class="font-display text-h2 font-bold tracking-tight text-ink">FoodFlow Catering ERP</h1>
                    <p class="text-small text-muted">Sistem Terintegrasi Manajemen Dapur, Pengadaan, & Logistik Persediaan</p>
                </div>
            </div>
            <div class="text-right text-small text-muted">
                <div class="font-semibold text-ink">DOKUMEN RESMI</div>
                <div>Dicetak: {{ $printedAt->translatedFormat('d F Y, H:i') }} WIB</div>
                <div>Oleh: {{ $user?->name ?? 'Sistem' }}</div>
            </div>
        </div>

        {{-- Judul Laporan --}}
        <div class="my-6">
            <h2 class="font-display text-h3 font-semibold text-ink">{{ $title }}</h2>
            <p class="text-small text-muted">Total Data: {{ count($rows) }} baris terdaftar</p>
        </div>

        {{-- Tabel Data --}}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-small">
                <thead>
                    <tr class="border-b-2 border-line bg-primary/5 text-label uppercase text-ink">
                        @foreach ($headers as $header)
                            <th class="px-3 py-2.5 font-semibold">{{ $header }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($rows as $row)
                        <tr class="transition hover:bg-primary/5">
                            @foreach ($row as $col)
                                @php $isRupiah = is_string($col) && str_starts_with(trim($col), 'Rp'); @endphp
                                <td class="px-3 py-2 text-ink {{ $isRupiah ? 'text-right font-mono tabular-nums whitespace-nowrap' : '' }}">{{ $col }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($headers) }}" class="px-3 py-8 text-center text-muted">
                                Tidak ada data yang ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Kolom Pengesahan & Tanda Tangan Digital Langsung di Halaman --}}
        <div class="avoid-break mt-12 flex items-end justify-between border-t border-line pt-6 text-small text-muted">
            <div class="max-w-md">
                <p class="font-semibold text-ink">Status Dokumen:</p>
                <p>Dokumen ini diterbitkan secara elektronik oleh Sistem Terintegrasi FoodFlow ERP.</p>
                <p class="mt-1">Integritas data terverifikasi sah berdasarkan riwayat audit sistem pada tanggal {{ $printedAt->translatedFormat('d F Y, H:i') }} WIB.</p>
            </div>

            <div class="text-center">
                <p class="text-small font-medium text-ink">Penanggung Jawab Data / Dokumen,</p>
                
                {{-- Kotak Kanvas Tanda Tangan Digital Langsung --}}
                <div class="my-2.5 flex flex-col items-center justify-center">
                    <div class="relative overflow-hidden rounded-xl bg-slate-50">
                        <canvas id="directSignatureCanvas"
                                class="h-24 w-64 block cursor-crosshair rounded-xl border-2 border-dashed border-primary/30 bg-white transition hover:border-primary print:border-0"
                                @mousedown="start($event)"
                                @mousemove="draw($event)"
                                @mouseup="stop()"
                                @mouseleave="stop()"
                                @touchstart.prevent="start($event)"
                                @touchmove.prevent="draw($event)"
                                @touchend="stop()">
                        </canvas>
                    </div>

                    {{-- Tombol Aksi Kanvas Langsung --}}
                    <div class="no-print mt-1.5 flex items-center gap-2">
                        <button type="button" @click="autoSign()" class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-semibold text-primary bg-primary/10 hover:bg-primary/20 transition">
                            <span>⚡ Ttd Otomatis</span>
                        </button>
                        <button type="button" @click="clear()" x-show="hasSigned" class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-semibold text-danger-text bg-danger-bg hover:bg-red-100 transition">
                            <span>Hapus</span>
                        </button>
                    </div>

                    {{-- Label Cap Waktu Audit --}}
                    <div x-show="hasSigned" class="mt-1 text-[10px] text-muted print:text-[9px]">
                        Ditandatangani digital • <span x-text="timestamp"></span>
                    </div>
                </div>

                {{-- Kolom Input Nama Penanggung Jawab (Bisa diedit bebas) --}}
                <div class="inline-block border-b border-muted px-2 pb-0.5">
                    <input type="text" x-model="signerName"
                           class="no-print w-64 rounded border-0 bg-transparent px-2 py-0.5 text-center text-small font-semibold text-ink hover:bg-slate-50 focus:ring-1 focus:ring-primary transition"
                           placeholder="Ketik nama penanggung jawab...">
                    <span class="hidden font-semibold text-ink underline print:inline" x-text="signerName || '( ............................................ )'"></span>
                </div>
                <p class="mt-1 text-tiny text-muted">{{ ucfirst($user?->role?->value ?? 'Staf Terkait') }} FoodFlow</p>
            </div>
        </div>

        {{-- Catatan Kaki --}}
        <div class="mt-8 border-t border-line/60 pt-4 text-center text-tiny text-muted">
            <p>FoodFlow Catering ERP &bull; Dokumen Resmi Ekspor Data Master &bull; Halaman 1 dari 1</p>
        </div>
    </div>

    {{-- Script Kanvas Tanda Tangan Digital Langsung --}}
    <script>
    function directSignatureExportApp(defaultSigner = 'Admin FoodFlow') {
        return {
            signerName: defaultSigner,
            hasSigned: false,
            timestamp: '',
            canvas: null,
            ctx: null,
            isDrawing: false,

            init() {
                this.$nextTick(() => {
                    this.setupCanvas();
                });
            },

            setupCanvas() {
                this.canvas = document.getElementById('directSignatureCanvas');
                if (!this.canvas) return;

                const rect = this.canvas.getBoundingClientRect();
                const displayWidth = rect.width || 256;
                const displayHeight = rect.height || 96;

                this.canvas.width = displayWidth * 2;
                this.canvas.height = displayHeight * 2;
                this.ctx = this.canvas.getContext('2d');
                this.ctx.scale(2, 2);

                this.ctx.lineWidth = 2.4;
                this.ctx.lineCap = 'round';
                this.ctx.lineJoin = 'round';
                this.ctx.strokeStyle = '#1E1B4B';
            },

            getPos(e) {
                const rect = this.canvas.getBoundingClientRect();
                let clientX, clientY;
                if (e.touches && e.touches.length > 0) {
                    clientX = e.touches[0].clientX;
                    clientY = e.touches[0].clientY;
                } else {
                    clientX = e.clientX;
                    clientY = e.clientY;
                }
                return {
                    x: clientX - rect.left,
                    y: clientY - rect.top
                };
            },

            start(e) {
                this.isDrawing = true;
                const pos = this.getPos(e);
                this.ctx.beginPath();
                this.ctx.moveTo(pos.x, pos.y);
                this.hasSigned = true;
                this.updateTimestamp();
            },

            draw(e) {
                if (!this.isDrawing) return;
                const pos = this.getPos(e);
                this.ctx.lineTo(pos.x, pos.y);
                this.ctx.stroke();
            },

            stop() {
                if (this.isDrawing) {
                    this.isDrawing = false;
                    this.ctx.closePath();
                }
            },

            clear() {
                if (!this.ctx || !this.canvas) return;
                this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
                this.hasSigned = false;
                this.timestamp = '';
            },

            autoSign() {
                if (!this.ctx || !this.canvas) return;
                this.clear();
                const rect = this.canvas.getBoundingClientRect();
                const w = rect.width || 256;
                const h = rect.height || 96;

                this.ctx.save();
                this.ctx.strokeStyle = '#1E1B4B';
                this.ctx.lineWidth = 2.4;
                this.ctx.beginPath();

                // Goresan inisial artistik
                this.ctx.moveTo(w * 0.15, h * 0.70);
                this.ctx.bezierCurveTo(w * 0.20, h * 0.20, w * 0.30, h * 0.18, w * 0.34, h * 0.52);
                this.ctx.bezierCurveTo(w * 0.38, h * 0.82, w * 0.26, h * 0.85, w * 0.22, h * 0.62);
                this.ctx.bezierCurveTo(w * 0.18, h * 0.42, w * 0.30, h * 0.40, w * 0.42, h * 0.50);

                // Goresan sambung tengah
                this.ctx.bezierCurveTo(w * 0.48, h * 0.58, w * 0.52, h * 0.38, w * 0.56, h * 0.54);
                this.ctx.bezierCurveTo(w * 0.60, h * 0.64, w * 0.64, h * 0.36, w * 0.68, h * 0.50);
                this.ctx.bezierCurveTo(w * 0.72, h * 0.60, w * 0.76, h * 0.40, w * 0.80, h * 0.52);

                // Garis bawah tanda tangan (flourish)
                this.ctx.moveTo(w * 0.20, h * 0.76);
                this.ctx.bezierCurveTo(w * 0.40, h * 0.72, w * 0.62, h * 0.78, w * 0.85, h * 0.68);
                this.ctx.stroke();
                this.ctx.restore();

                this.hasSigned = true;
                this.updateTimestamp();
            },

            updateTimestamp() {
                if (!this.timestamp) {
                    const now = new Date();
                    const d = now.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
                    const t = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                    this.timestamp = `${d} ${t} WIB`;
                }
            },

            canPrint() {
                return true;
            },

            validateAndPrint() {
                window.print();
            }
        };
    }
    </script>

</body>
</html>
