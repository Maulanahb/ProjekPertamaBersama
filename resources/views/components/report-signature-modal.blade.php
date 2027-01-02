<style>
    dialog:modal { overscroll-behavior: contain; }
    dialog::backdrop { overflow: hidden; overscroll-behavior: contain; background: rgb(0 0 0 / 60%); }
</style>
<dialog x-ref="signatureDialog" aria-labelledby="sign-modal-title" closedby="any"
        class="no-print m-auto w-full max-w-lg rounded-2xl border border-line bg-white p-0 shadow-2xl">
    <div class="p-6">
        <div class="flex items-start justify-between border-b border-line pb-4">
            <div>
                <h1 id="sign-modal-title" class="font-display text-lg font-bold text-ink">Bubuhkan Tanda Tangan Digital</h1>
                <p class="text-xs text-muted mt-1">
                    Atas nama: <strong class="text-ink" x-text="activeName"></strong> (<span x-text="activeRole"></span>)
                </p>
            </div>
            <button type="button" @click="$refs.signatureDialog.close()" autofocus aria-label="Tutup modal tanda tangan" class="text-muted hover:text-ink text-2xl font-bold leading-none p-1">&times;</button>
        </div>

        {{-- Canvas Area --}}
        <div class="mt-4">
            <div class="mb-2 flex items-center justify-between text-xs text-muted">
                <span class="flex items-center gap-1.5 font-medium">
                    <svg class="h-3.5 w-3.5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                    Goreskan tanda tangan pakai mouse, stylus, atau sentuhan jari:
                </span>
                @if (!isset($canPersistOwnerSig) || $canPersistOwnerSig)
                    <button type="button" x-show="!canPersistOwnerSig || activeKey === 'signer1'" @click="usePresetSignature()" class="font-bold text-primary hover:text-primary-dark transition-colors flex items-center gap-1">
                        <span>Ttd Otomatis</span>
                    </button>
                @endif
            </div>

            <div class="relative overflow-hidden rounded-xl border-2 border-line bg-canvas">
                <canvas id="signatureCanvas" aria-label="Kanvas tanda tangan"
                        class="block h-48 w-full touch-none cursor-crosshair bg-white"
                        @mousedown="startDrawing($event)"
                        @mousemove="draw($event)"
                        @mouseup="stopDrawing()"
                        @mouseleave="stopDrawing()"
                        @touchstart.passive="startDrawing($event)"
                        @touchmove="draw($event)"
                        @touchend="stopDrawing()">
                </canvas>
                {{-- Garis panduan tanda tangan --}}
                <div class="pointer-events-none absolute bottom-9 left-8 right-8 border-b border-dashed border-slate-300">
                    <span class="text-[9px] uppercase tracking-wider text-slate-400">Garis Panduan Tanda Tangan</span>
                </div>
            </div>
        </div>

        {{-- Status Feedback Persistensi TTD Pemilik --}}
        <p x-show="persistMessage" x-cloak :role="persistError ? 'alert' : 'status'"
           :class="persistError ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-800'"
           class="mt-3 rounded-lg border px-3 py-2 text-xs font-medium"
           x-text="persistMessage"></p>

        {{-- Action Buttons --}}
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
            <button type="button" @click="clearCanvas()" class="inline-flex items-center gap-1.5 rounded-xl border border-line px-3.5 py-2 text-xs font-semibold text-muted hover:bg-slate-50 transition">
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Bersihkan Kanvas
            </button>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="$refs.signatureDialog.close()" class="rounded-xl px-4 py-2 text-xs font-semibold text-muted hover:text-ink transition">
                    Batal
                </button>
                @if ($canPersistOwnerSig ?? false)
                    <button type="button"
                            x-show="canPersistOwnerSig && activeKey === 'signer1' && saveOwnerSigUrl && defaultSig1DataUri"
                            x-cloak
                            :disabled="persistingOwnerSig || deletingOwnerSig"
                            @click="deleteOwnerSignaturePermanently()"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-red-300 bg-red-50 px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-100 disabled:opacity-60 transition">
                        <span x-text="deletingOwnerSig ? 'Menghapus...' : 'Hapus TTD Permanen'"></span>
                    </button>
                    <button type="button"
                            x-show="canPersistOwnerSig && activeKey === 'signer1' && saveOwnerSigUrl"
                            x-cloak
                            :disabled="persistingOwnerSig || deletingOwnerSig"
                            @click="saveOwnerSignaturePermanently()"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-primary bg-primary/5 px-4 py-2 text-xs font-semibold text-primary hover:bg-primary/10 disabled:opacity-60 transition">
                        <span x-text="persistingOwnerSig ? 'Menyimpan...' : 'Simpan Permanen (TTD Pemilik)'"></span>
                    </button>
                @endif
                <button type="button" @click="saveSignature()" class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2 text-xs font-semibold text-white shadow-md hover:bg-primary-dark transition">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Terapkan Tanda Tangan
                </button>
            </div>
        </div>

    </div>
</dialog>

<script>
function digitalSignatureApp(
    defaultSigner1 = '',
    defaultSigner2 = '',
    defaultSig1DataUri = null,
    canPersistOwnerSig = false,
    saveOwnerSigUrl = '',
    allowOwnerEdit = true,
) {
    return {
        signer1Name: defaultSigner1,
        signer2Name: defaultSigner2,
        defaultSig1DataUri: defaultSig1DataUri || null,
        canPersistOwnerSig: Boolean(canPersistOwnerSig),
        allowOwnerEdit: Boolean(allowOwnerEdit),
        saveOwnerSigUrl: saveOwnerSigUrl || '',
        persistingOwnerSig: false,
        deletingOwnerSig: false,
        persistMessage: '',
        persistError: false,
        activeKey: '',
        activeName: '',
        activeRole: '',
        isDrawing: false,
        hasDrawn: false,
        signatures: {
            signer1: null,
            signer2: null
        },
        timestamps: {
            signer1: '',
            signer2: ''
        },
        canvas: null,
        ctx: null,

        initSignatures() {
            this.signatures.signer1 = this.defaultSig1DataUri || null;
            this.signatures.signer2 = null;
            this.timestamps.signer1 = this.defaultSig1DataUri ? 'Tanda tangan pemilik tersimpan' : '';
            this.timestamps.signer2 = '';

            // Bersihkan sisa penyimpanan sesi agar tidak menempel lintas akun/dokumen
            try {
                ['signer1', 'signer2'].forEach(k => {
                    sessionStorage.removeItem(`foodflow_sig_${k}`);
                    sessionStorage.removeItem(`foodflow_sig_time_${k}`);
                });
            } catch (err) {}
        },

        resetAll() {
            this.signer1Name = defaultSigner1;
            this.signer2Name = defaultSigner2;
            this.initSignatures();
        },

        openSignModal(key, name, role) {
            if (key === 'signer1' && !this.allowOwnerEdit) return;
            this.activeKey = key;
            this.activeName = name;
            this.activeRole = role;
            this.persistMessage = '';
            this.persistError = false;
            this.$refs.signatureDialog.showModal();
            this.setupCanvas();
        },

        setupCanvas() {
            this.canvas = document.getElementById('signatureCanvas');
            if (!this.canvas) return;

            const rect = this.canvas.getBoundingClientRect();
            const w = rect.width > 0 ? rect.width : (this.canvas.offsetWidth || 448);
            const h = rect.height > 0 ? rect.height : (this.canvas.offsetHeight || 192);

            this.canvas.width = w * 2;
            this.canvas.height = h * 2;
            this.ctx = this.canvas.getContext('2d');
            this.ctx.scale(2, 2);

            this.ctx.lineWidth = 2.6;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#1E1B4B';

            this.isDrawing = false;
            this.clearCanvas();
        },

        getPointerPos(e) {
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

        startDrawing(e) {
            this.isDrawing = true;
            const pos = this.getPointerPos(e);
            this.ctx.beginPath();
            this.ctx.moveTo(pos.x, pos.y);
        },

        draw(e) {
            if (!this.isDrawing) return;
            if (e.cancelable) e.preventDefault();
            const pos = this.getPointerPos(e);
            this.ctx.lineTo(pos.x, pos.y);
            this.ctx.stroke();
            this.hasDrawn = true;
        },

        stopDrawing() {
            if (this.isDrawing) {
                this.isDrawing = false;
                this.ctx.closePath();
            }
        },

        clearCanvas() {
            if (!this.ctx || !this.canvas) return;
            const rect = this.canvas.getBoundingClientRect();
            this.ctx.clearRect(0, 0, rect.width, rect.height);
            this.hasDrawn = false;
        },

        @if (!isset($canPersistOwnerSig) || $canPersistOwnerSig)
        usePresetSignature() {
            if (!this.ctx || !this.canvas) return;
            this.clearCanvas();
            const rect = this.canvas.getBoundingClientRect();
            const w = rect.width;
            const h = rect.height;

            @if ($canPersistOwnerSig ?? false)
            const img = new Image();
            const context = this.ctx;
            img.onload = () => {
                if (this.ctx !== context || !this.$refs.signatureDialog.open || this.activeKey !== 'signer1') return;
                const maxW = w * 0.94;
                const maxH = h * 0.98;
                const scale = Math.min(maxW / img.width, maxH / img.height);
                const drawW = img.width * scale;
                const drawH = img.height * scale;
                const dx = (w - drawW) / 2;
                const dy = (h - drawH) / 2;
                this.ctx.drawImage(img, dx, dy, drawW, drawH);
                this.hasDrawn = true;
            };
            img.onerror = () => {
                this.persistError = true;
                this.persistMessage = 'Gambar tanda tangan tidak dapat dimuat.';
            };
            img.src = @js(route('admin.owner-signature.preset'));
            @else
            // Gambar goresan tanda tangan digital natural dan elegan
            this.ctx.save();
            this.ctx.strokeStyle = '#1E1B4B';
            this.ctx.lineWidth = 2.6;
            this.ctx.beginPath();

            // Huruf kapital awal dengan lengkungan estetik
            this.ctx.moveTo(w * 0.18, h * 0.70);
            this.ctx.bezierCurveTo(w * 0.22, h * 0.20, w * 0.32, h * 0.18, w * 0.35, h * 0.52);
            this.ctx.bezierCurveTo(w * 0.38, h * 0.82, w * 0.26, h * 0.85, w * 0.23, h * 0.62);
            this.ctx.bezierCurveTo(w * 0.20, h * 0.42, w * 0.32, h * 0.40, w * 0.44, h * 0.50);

            // Goresan sambung tengah
            this.ctx.bezierCurveTo(w * 0.50, h * 0.58, w * 0.54, h * 0.38, w * 0.58, h * 0.54);
            this.ctx.bezierCurveTo(w * 0.62, h * 0.64, w * 0.65, h * 0.36, w * 0.70, h * 0.50);
            this.ctx.bezierCurveTo(w * 0.74, h * 0.60, w * 0.78, h * 0.40, w * 0.82, h * 0.52);

            // Garis bawah tanda tangan (underline flourish)
            this.ctx.moveTo(w * 0.22, h * 0.76);
            this.ctx.bezierCurveTo(w * 0.42, h * 0.72, w * 0.65, h * 0.78, w * 0.86, h * 0.68);
            this.ctx.stroke();
            this.ctx.restore();

            this.hasDrawn = true;
            @endif
        },

        @endif
        saveSignature() {
            if (!this.hasDrawn) {
                alert('Silakan goreskan tanda tangan pada kanvas terlebih dahulu.');
                return;
            }

            const dataUrl = this.canvas.toDataURL('image/png');
            this.signatures[this.activeKey] = dataUrl;

            const now = new Date();
            const dateStr = now.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
            const timeStr = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            const timeLabel = `${dateStr} ${timeStr} WIB`;

            this.timestamps[this.activeKey] = timeLabel;

            try {
                sessionStorage.setItem(`foodflow_sig_${this.activeKey}`, dataUrl);
                sessionStorage.setItem(`foodflow_sig_time_${this.activeKey}`, timeLabel);
            } catch (err) {
                console.warn('SessionStorage limit exceeded:', err);
            }

            this.$refs.signatureDialog.close();
        },

        @if ($canPersistOwnerSig ?? false)
        readCsrfHeaders() {
            const headers = {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            };
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta && meta.content) {
                headers['X-CSRF-TOKEN'] = meta.content;
                return headers;
            }
            const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
            if (match && match[1]) {
                headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]);
            }
            return headers;
        },

        async saveOwnerSignaturePermanently() {
            if (!this.canPersistOwnerSig || this.activeKey !== 'signer1' || !this.saveOwnerSigUrl) {
                return;
            }
            if (!this.hasDrawn) {
                this.persistError = true;
                this.persistMessage = 'Silakan goreskan tanda tangan pada kanvas terlebih dahulu, atau klik "Ttd Otomatis".';
                return;
            }

            const dataUrl = this.canvas.toDataURL('image/png');
            this.persistingOwnerSig = true;
            this.persistError = false;
            this.persistMessage = '';

            try {
                const response = await fetch(this.saveOwnerSigUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: this.readCsrfHeaders(),
                    body: JSON.stringify({ signature_data_url: dataUrl }),
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok || !payload.ok) {
                    const errText = payload?.errors?.signature_data_url?.[0]
                        || payload?.message
                        || 'Gagal menyimpan tanda tangan pemilik.';
                    this.persistError = true;
                    this.persistMessage = errText;
                    return;
                }

                this.defaultSig1DataUri = dataUrl;
                this.signatures.signer1 = dataUrl;
                this.timestamps.signer1 = 'Tanda tangan pemilik tersimpan';
                this.persistError = false;
                this.persistMessage = payload.message || 'Tanda tangan pemilik berhasil disimpan permanen.';
            } catch (err) {
                this.persistError = true;
                this.persistMessage = 'Terjadi gangguan koneksi saat menyimpan tanda tangan pemilik.';
            } finally {
                this.persistingOwnerSig = false;
            }
        },

        async deleteOwnerSignaturePermanently() {
            if (!this.canPersistOwnerSig || this.activeKey !== 'signer1' || !this.saveOwnerSigUrl || !this.defaultSig1DataUri) {
                return;
            }

            this.deletingOwnerSig = true;
            this.persistError = false;
            this.persistMessage = '';

            try {
                const response = await fetch(this.saveOwnerSigUrl, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: this.readCsrfHeaders(),
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok || !payload.ok) {
                    this.persistError = true;
                    this.persistMessage = payload?.message || 'Gagal menghapus tanda tangan pemilik permanen.';
                    return;
                }

                this.defaultSig1DataUri = null;
                this.signatures.signer1 = null;
                this.timestamps.signer1 = '';
                this.clearCanvas();
                try {
                    sessionStorage.removeItem('foodflow_sig_signer1');
                    sessionStorage.removeItem('foodflow_sig_time_signer1');
                } catch (err) {}
                this.persistError = false;
                this.persistMessage = payload.message || 'Tanda tangan pemilik permanen dihapus. Kolom tanda tangan kembali kosong untuk tinta basah.';
            } catch (err) {
                this.persistError = true;
                this.persistMessage = 'Terjadi gangguan koneksi saat menghapus tanda tangan pemilik.';
            } finally {
                this.deletingOwnerSig = false;
            }
        },

        @endif
        removeSignature(key) {
            if (key === 'signer1' && !this.allowOwnerEdit) return;
            this.signatures[key] = null;
            this.timestamps[key] = '';
            try {
                sessionStorage.removeItem(`foodflow_sig_${key}`);
                sessionStorage.removeItem(`foodflow_sig_time_${key}`);
            } catch (err) {}
        },

        canExport() {
            return true;
        },

        validateAndExport() {
            window.print();
        }
    };
}
</script>
