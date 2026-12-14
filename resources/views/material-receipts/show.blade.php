<x-app-layout>
    @php
        $user = Auth::user();
        $isAdmin = $user->isAdmin();
        $isGudang = $user->isGudang();
        $statusEnum = $receipt->resolvedStatus();
        $isPending = $receipt->isPendingConfirmation();
        $canAdminModify = $isAdmin && $isPending;
        $canGudangDecide = $isGudang && $isPending;
        $poNumber = $receipt->resolvedPoNumber();
        $supplierName = $receipt->resolvedSupplierName();

        $rejectPresets = [
            'Fisik barang belum diterima di gudang.',
            'Jenis atau jumlah barang tidak sesuai dengan surat jalan.',
            'Seluruh bahan diterima dalam kondisi rusak atau kedaluwarsa.',
            'Data draft perlu diperbaiki ulang oleh Admin.',
        ];
    @endphp

    <nav class="mb-2 flex items-center gap-2 text-small text-muted" aria-label="Breadcrumb">
        <span>Pengadaan &amp; Penerimaan</span>
        <span aria-hidden="true">&rsaquo;</span>
        <a href="{{ route('material-receipts.index') }}" class="transition hover:text-primary">Penerimaan Bahan</a>
        <span aria-hidden="true">&rsaquo;</span>
        <span class="font-medium text-ink">{{ $receipt->receipt_number }}</span>
    </nav>

    <x-page-header :title="$receipt->receipt_number"
                   subtitle="Rincian penerimaan bahan baku, status konfirmasi gudang, dan jejak audit.">
        <x-slot name="actions">
            <x-badge :variant="$statusEnum->badgeVariant()">{{ $statusEnum->label() }}</x-badge>

            @if ($canAdminModify)
                <x-button :href="route('material-receipts.edit', $receipt)" variant="outline">
                    Edit Draft
                </x-button>
            @endif

            <a href="{{ route('material-receipts.index') }}"
               class="inline-flex items-center rounded-input border border-line bg-white px-4 py-2 text-small font-medium text-ink transition hover:bg-slate-50">
                Kembali ke Daftar
            </a>
        </x-slot>
    </x-page-header>

    <div class="space-y-6" x-data="{
        rejectModalOpen: {{ $errors->has('rejection_reason') ? 'true' : 'false' }},
        rejectReason: @js(old('rejection_reason', '')),
        cancelModalOpen: {{ $errors->has('cancellation_reason') ? 'true' : 'false' }}
    }">
        <x-flash-alert />

        @if ($errors->any())
            <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
                <h3 class="mb-1.5 font-semibold">Permintaan Tidak Dapat Diproses:</h3>
                <ul class="list-inside list-disc space-y-1 text-small">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($receipt->isPendingConfirmation())
            <div class="flex items-start gap-3 rounded-input border border-warning-text/20 bg-warning-bg p-4 text-small text-ink">
                <x-icon name="clock" class="mt-0.5 h-5 w-5 shrink-0 text-warning-text" />
                <div>
                    <p class="font-semibold text-ink">Menunggu Konfirmasi Petugas Gudang</p>
                    <p class="mt-0.5 text-muted">
                        Penerimaan ini sudah dicatat Admin, namun <strong>stok bahan baku dan Kartu Stok belum bertambah</strong> sebelum petugas Gudang melakukan konfirmasi fisik.
                    </p>
                </div>
            </div>
        @elseif ($receipt->isRejected())
            <div class="flex items-start gap-3 rounded-input border border-danger-text/20 bg-danger-bg p-4 text-small text-danger-text">
                <x-icon name="alert" class="mt-0.5 h-5 w-5 shrink-0 text-danger-text" />
                <div>
                    <p class="font-semibold">Ditolak oleh Gudang</p>
                    <p class="mt-0.5">Alasan: <strong>{{ $receipt->rejection_reason ?? '-' }}</strong></p>
                    <p class="mt-1 text-xs">Stok gudang tidak bertambah dan penerimaan ini sudah terkunci.</p>
                </div>
            </div>
        @elseif ($receipt->isCancelled())
            <div class="flex items-start gap-3 rounded-input border border-line bg-slate-50 p-4 text-small text-muted">
                <x-icon name="info" class="mt-0.5 h-5 w-5 shrink-0 text-muted" />
                <div>
                    <p class="font-semibold text-ink">Draft Dibatalkan</p>
                    @if ($receipt->cancellation_reason)
                        <p class="mt-0.5">Alasan: {{ $receipt->cancellation_reason }}</p>
                    @endif
                </div>
            </div>
        @endif

        {{-- Informasi Header & Jejak Audit --}}
        <x-card>
            <h2 class="mb-4 font-display text-h3 text-ink">Informasi Penerimaan &amp; Audit</h2>

            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Tanggal Penerimaan</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">
                        {{ $receipt->receipt_date?->locale('id')->translatedFormat('d F Y') ?? '-' }}
                    </dd>
                </div>

                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Referensi Purchase Order</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">
                        @if ($poNumber)
                            @if ($receipt->purchaseOrder)
                                <a href="{{ route('purchase-orders.show', $receipt->purchaseOrder) }}" class="text-primary hover:underline">
                                    {{ $poNumber }}
                                </a>
                            @else
                                {{ $poNumber }}
                            @endif
                        @else
                            <span class="text-muted">Penerimaan Langsung (Tanpa PO)</span>
                        @endif
                    </dd>
                </div>

                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Supplier</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $supplierName ?? 'Pembelian Langsung / Umum' }}</dd>
                </div>

                <div class="rounded-input border border-line bg-white p-4">
                    <dt class="text-label uppercase text-muted">Diinput Oleh (Admin)</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $receipt->creator?->name ?? $receipt->receiver?->name ?? '-' }}</dd>
                </div>

                @if ($receipt->isConfirmed())
                    <div class="rounded-input border border-success-text/20 bg-success-bg/50 p-4">
                        <dt class="text-label uppercase text-success-text">Dikonfirmasi Oleh (Gudang)</dt>
                        <dd class="mt-1.5 text-body font-medium text-ink">{{ $receipt->confirmer?->name ?? $receipt->receiver?->name ?? '-' }}</dd>
                        @if ($receipt->confirmed_at)
                            <dd class="mt-0.5 text-xs text-muted">{{ $receipt->confirmed_at->locale('id')->translatedFormat('d M Y H:i') }}</dd>
                        @endif
                    </div>
                @elseif ($receipt->isRejected())
                    <div class="rounded-input border border-danger-text/20 bg-danger-bg/50 p-4">
                        <dt class="text-label uppercase text-danger-text">Ditolak Oleh (Gudang)</dt>
                        <dd class="mt-1.5 text-body font-medium text-ink">{{ $receipt->rejecter?->name ?? '-' }}</dd>
                        @if ($receipt->rejected_at)
                            <dd class="mt-0.5 text-xs text-muted">{{ $receipt->rejected_at->locale('id')->translatedFormat('d M Y H:i') }}</dd>
                        @endif
                    </div>
                @elseif ($receipt->isCancelled())
                    <div class="rounded-input border border-line bg-slate-50 p-4">
                        <dt class="text-label uppercase text-muted">Dibatalkan Oleh</dt>
                        <dd class="mt-1.5 text-body font-medium text-ink">{{ $receipt->canceller?->name ?? '-' }}</dd>
                        @if ($receipt->cancelled_at)
                            <dd class="mt-0.5 text-xs text-muted">{{ $receipt->cancelled_at->locale('id')->translatedFormat('d M Y H:i') }}</dd>
                        @endif
                    </div>
                @endif

                @if ($receipt->notes)
                    <div class="rounded-input border border-line bg-white p-4 sm:col-span-2 lg:col-span-3">
                        <dt class="text-label uppercase text-muted">Catatan Penerimaan</dt>
                        <dd class="mt-1.5 text-body text-ink">{{ $receipt->notes }}</dd>
                    </div>
                @endif

                @if ($receipt->confirmation_notes)
                    <div class="rounded-input border border-success-text/20 bg-success-bg/30 p-4 sm:col-span-2 lg:col-span-3">
                        <dt class="text-label uppercase text-success-text">Catatan Konfirmasi Gudang</dt>
                        <dd class="mt-1.5 text-body text-ink">{{ $receipt->confirmation_notes }}</dd>
                    </div>
                @endif
            </dl>
        </x-card>

        {{-- Rincian Bahan Baku --}}
        <x-card :padding="false" class="overflow-hidden">
            <div class="border-b border-line px-6 py-4">
                <h2 class="font-display text-h3 text-ink">Rincian Bahan Baku</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th class="px-6 py-3.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                            <th class="px-4 py-3.5 text-right text-label uppercase text-muted">Jumlah</th>
                            <th class="px-4 py-3.5 text-left text-label uppercase text-muted">Kondisi</th>
                            <th class="px-4 py-3.5 text-right text-label uppercase text-muted">Harga Satuan</th>
                            <th class="px-6 py-3.5 text-left text-label uppercase text-muted">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @foreach ($receipt->details as $det)
                            @php
                                $isGood = $det->condition->isAccepted();
                            @endphp
                            <tr class="transition hover:bg-primary/5">
                                <td class="px-6 py-3.5 font-medium text-ink">
                                    {{ $det->resolvedIngredientName() }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right font-semibold tabular-nums {{ $isGood ? 'text-success-text' : 'text-danger-text' }}">
                                    {{ rtrim(rtrim(number_format((float) $det->quantity, 3, '.', ''), '0'), '.') }} {{ $det->unit }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    <x-badge :variant="$isGood ? 'success' : 'danger'">
                                        {{ $det->condition->label() }}
                                    </x-badge>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums text-muted">
                                    {{ $det->unit_price !== null ? 'Rp ' . number_format((float) $det->unit_price, 0, ',', '.') : '-' }}
                                </td>
                                <td class="px-6 py-3.5 text-small text-muted">
                                    {{ $det->notes ?: ($isGood ? 'Layak masuk stok gudang' : 'Tidak menambah stok gudang') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        {{-- Panel Aksi Gudang: Konfirmasi atau Tolak --}}
        @if ($canGudangDecide)
            <x-card class="border-primary/30 bg-primary/5">
                <h2 class="font-display text-h3 text-ink">Keputusan Petugas Gudang</h2>
                <p class="mt-1 text-small text-muted">
                    Periksa kesesuaian fisik barang kondisi <strong>Baik</strong> dan <strong>Rusak</strong> sebelum menyetujui. Hanya jumlah kondisi Baik yang akan menambah saldo stok bahan baku dan Kartu Stok.
                </p>

                <div class="mt-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <form method="POST" action="{{ route('material-receipts.confirm', $receipt) }}" class="flex-1 space-y-3">
                        @csrf
                        <div>
                            <x-input-label for="confirmation_notes" value="Catatan Konfirmasi Gudang (Opsional)" />
                            <x-text-input id="confirmation_notes" name="confirmation_notes" type="text"
                                          :value="old('confirmation_notes')"
                                          placeholder="Misal: Barang diterima lengkap di rak gudang B"
                                          class="mt-1 block w-full bg-white" />
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-button type="submit">
                                <x-icon name="check" class="h-4 w-4" />
                                Konfirmasi Penerimaan &amp; Tambah Stok
                            </x-button>
                            <x-button type="button" variant="danger" @click="rejectModalOpen = true">
                                Tolak Penerimaan
                            </x-button>
                        </div>
                    </form>
                </div>
            </x-card>
        @endif

        {{-- Panel Aksi Admin untuk Draft Menunggu Konfirmasi --}}
        @if ($canAdminModify)
            <x-card>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h3 class="font-display text-h3 text-ink">Kelola Draft Sebelum Dikonfirmasi</h3>
                        <p class="text-small text-muted">Selama Gudang belum mengonfirmasi, Admin masih dapat mengedit atau membatalkan draft ini.</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <x-button :href="route('material-receipts.edit', $receipt)" variant="outline">
                            Edit Draft
                        </x-button>
                        <x-button type="button" variant="danger" @click="cancelModalOpen = true">
                            Batalkan Draft
                        </x-button>
                    </div>
                </div>
            </x-card>
        @endif

        {{-- Modal Tolak Penerimaan (Gudang) --}}
        @if ($canGudangDecide)
            <div x-show="rejectModalOpen" x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4 backdrop-blur-sm"
                 @keydown.escape.window="rejectModalOpen = false">
                <div class="w-full max-w-lg rounded-card border border-line bg-white p-6 shadow-card" @click.away="rejectModalOpen = false">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-label uppercase text-danger-text">Penolakan Gudang</p>
                            <h3 class="mt-1 font-display text-h3 text-ink">Tolak Penerimaan {{ $receipt->receipt_number }}?</h3>
                        </div>
                        <button type="button" @click="rejectModalOpen = false" class="rounded-lg p-1.5 text-muted transition hover:bg-slate-100 hover:text-ink" aria-label="Tutup">
                            <x-icon name="close" class="h-4 w-4" />
                        </button>
                    </div>

                    <p class="mt-2 text-small text-muted">
                        Stok gudang <strong>tidak akan bertambah</strong> dan draft ini tidak dapat dikonfirmasi ulang setelah ditolak.
                    </p>

                    <div class="mt-4">
                        <span class="block text-xs font-medium text-muted">Pilih alasan cepat (opsional):</span>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($rejectPresets as $preset)
                                <button type="button" @click="rejectReason = @js($preset)"
                                        class="rounded-full border border-line bg-slate-50 px-3 py-1 text-xs font-medium text-ink transition hover:border-danger-text/30 hover:bg-danger-bg hover:text-danger-text">
                                    {{ Str::limit($preset, 40) }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <form method="POST" action="{{ route('material-receipts.reject', $receipt) }}" class="mt-4 space-y-4">
                        @csrf
                        <div>
                            <x-input-label for="rejection_reason" value="Alasan Penolakan *" />
                            <x-textarea id="rejection_reason" name="rejection_reason" rows="3" required minlength="5" maxlength="1000"
                                        x-model="rejectReason" class="mt-1.5 block w-full bg-white"
                                        placeholder="Jelaskan alasan penolakan minimal 5 karakter..."></x-textarea>
                            <x-input-error :messages="$errors->get('rejection_reason')" class="mt-1.5" />
                        </div>

                        <div class="flex items-center justify-end gap-2.5 border-t border-line pt-4">
                            <x-button type="button" variant="outline" @click="rejectModalOpen = false">Batal</x-button>
                            <x-button type="submit" variant="danger">Ya, Tolak Penerimaan</x-button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        {{-- Modal Batalkan Draft (Admin) --}}
        @if ($canAdminModify)
            <div x-show="cancelModalOpen" x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4 backdrop-blur-sm"
                 @keydown.escape.window="cancelModalOpen = false">
                <div class="w-full max-w-md rounded-card border border-line bg-white p-6 shadow-card" @click.away="cancelModalOpen = false">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-label uppercase text-danger-text">Pembatalan Draft</p>
                            <h3 class="mt-1 font-display text-h3 text-ink">Batalkan {{ $receipt->receipt_number }}?</h3>
                        </div>
                        <button type="button" @click="cancelModalOpen = false" class="rounded-lg p-1.5 text-muted transition hover:bg-slate-100 hover:text-ink" aria-label="Tutup">
                            <x-icon name="close" class="h-4 w-4" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('material-receipts.cancel', $receipt) }}" class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')
                        <div>
                            <x-input-label for="cancellation_reason" value="Alasan Pembatalan (Opsional)" />
                            <x-textarea id="cancellation_reason" name="cancellation_reason" rows="2" maxlength="500"
                                        class="mt-1.5 block w-full bg-white"
                                        placeholder="Misal: Salah input supplier atau duplikasi draft...">{{ old('cancellation_reason') }}</x-textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 border-t border-line pt-4">
                            <x-button type="button" variant="outline" @click="cancelModalOpen = false">Tutup</x-button>
                            <x-button type="submit" variant="danger">Ya, Batalkan Draft</x-button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
