<x-app-layout>
    @php
    view()->share('resolvedPageTitle', 'Detail Purchase Order ' . $order->order_number);
    $canManagePo = Auth::user()->isAdmin() || Auth::user()->isGudang();
    $hasReceipts = $order->materialReceipts->isNotEmpty();
    $canReceivePo = in_array($order->status, [
        \App\Enums\PurchaseOrderStatus::Draft,
        \App\Enums\PurchaseOrderStatus::Ordered,
        \App\Enums\PurchaseOrderStatus::PartiallyReceived,
    ], true);
    $receiptProgress = $order->receiptProgress();
    @endphp

    {{-- Header: breadcrumb + nomor + status, tombol di kanan --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between print:hidden">
        <div>
            <nav class="flex items-center gap-2 text-small font-medium" aria-label="Breadcrumb">
                <a href="{{ route('purchase-orders.index') }}" class="text-muted transition hover:text-primary">Daftar Purchase Order</a>
                <svg class="h-3.5 w-3.5 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
                <span class="text-primary">Detail Purchase Order</span>
            </nav>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold text-ink">{{ $order->order_number }}</h1>
                @if ($order->status)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                    <span class="h-1.5 w-1.5 rounded-full bg-primary"></span>
                    {{ $order->status->label() }}
                </span>
                @endif
            </div>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('purchase-orders.index') }}"
                class="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali ke Daftar
            </a>

            @if (Auth::user()->isAdmin() && $canReceivePo)
            <a href="{{ route('material-receipts.create', ['purchase_order_id' => $order->id]) }}"
                class="inline-flex items-center gap-2 rounded-input border border-primary bg-primary/5 px-4 py-2.5 text-label uppercase text-primary transition hover:bg-primary/10">
                Catat Penerimaan Bahan
            </a>
            @endif

            <button type="button" onclick="window.print()"
                class="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark">
                Cetak Surat PO
            </button>
        </div>
    </div>

    <div class="space-y-6">

        <x-flash-alert />

        <!-- Informasi PO -->
        <x-card class="w-full sm:p-8">
            <div class="flex flex-col gap-3 border-b border-line pb-4 md:flex-row md:items-center md:justify-between">
                <p class="text-small text-muted">
                    Dibuat pada
                    <span class="font-medium text-ink">{{ $order->created_at?->locale('id')->translatedFormat('d F Y, H:i') ?? '-' }}</span>
                    @if ($order->materialRequest)
                        <span class="mx-1.5 text-muted">&middot;</span>
                        <span>Terkait MR:</span>
                        <a href="{{ route('material-requests.show', $order->materialRequest) }}" class="font-semibold text-primary hover:underline">
                            #MR-{{ str_pad((string) $order->materialRequest->id, 4, '0', STR_PAD_LEFT) }}
                        </a>
                        <span class="text-xs text-muted">({{ $order->materialRequest->statusLabel() }})</span>
                    @endif
                </p>

                {{-- Ubah status (Admin & Gudang; Diterima wajib lewat Penerimaan Bahan; terkunci jika sudah Diterima/Dibatalkan) --}}
                @php
                    $isPoLocked = in_array($order->status, [\App\Enums\PurchaseOrderStatus::Received, \App\Enums\PurchaseOrderStatus::Cancelled], true);
                @endphp
                @if ($canManagePo && ! $isPoLocked)
                <form id="po-status-form" method="POST" action="{{ route('purchase-orders.update-status', $order) }}"
                    x-data="{
                        currentStatus: '{{ $order->status?->value ?? '' }}',
                        selectedStatus: '{{ $order->status?->value ?? '' }}',
                        statusLabels: {
                            draft: 'Draft',
                            ordered: 'Dipesan',
                            partially_received: 'Diterima Sebagian',
                            received: 'Diterima',
                            cancelled: 'Dibatalkan'
                        },
                        requestConfirm() {
                            if (this.selectedStatus === this.currentStatus) return;
                            const isCancel = this.selectedStatus === 'cancelled';
                            const targetLabel = this.statusLabels[this.selectedStatus] || this.selectedStatus;
                            $dispatch('open-confirm', {
                                title: isCancel ? 'Batalkan Purchase Order?' : 'Perbarui Status Purchase Order?',
                                message: isCancel
                                    ? 'Purchase Order {{ $order->order_number }} akan diubah menjadi Dibatalkan. Pastikan pembatalan ini memang disengaja.'
                                    : 'Status Purchase Order {{ $order->order_number }} akan diubah menjadi ' + targetLabel + '.',
                                confirmText: isCancel ? 'Ya, Batalkan PO' : 'Ya, Simpan Status',
                                danger: isCancel,
                                formId: 'po-status-form'
                            });
                        }
                    }"
                    class="flex flex-wrap items-center gap-2.5 print:hidden">
                    @csrf
                    @method('PATCH')
                    <label for="po-status" class="text-label uppercase text-muted">Ubah Status</label>
                    <select id="po-status" name="status" x-model="selectedStatus"
                        class="rounded-input border border-line bg-white px-3 py-2 text-body text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary">
                        @foreach (\App\Enums\PurchaseOrderStatus::cases() as $st)
                        @php
                            $requiresReceipt = in_array($st, [
                                \App\Enums\PurchaseOrderStatus::PartiallyReceived,
                                \App\Enums\PurchaseOrderStatus::Received,
                            ], true) && ! $hasReceipts;
                        @endphp
                        <option value="{{ $st->value }}"
                            {{ $order->status === $st ? 'selected' : '' }}
                            {{ $requiresReceipt ? 'disabled' : '' }}>
                            {{ $st->label() }}{{ $requiresReceipt ? ' (Otomatis dari Penerimaan Bahan)' : '' }}
                        </option>
                        @endforeach
                    </select>
                    <button type="button"
                        @click="requestConfirm()"
                        :disabled="selectedStatus === currentStatus"
                        class="inline-flex items-center rounded-input bg-primary px-3.5 py-2 text-small font-semibold text-white transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-50">
                        Simpan Status
                    </button>
                </form>
                @elseif ($canManagePo && $isPoLocked)
                <span class="inline-flex items-center rounded-input bg-slate-100 px-3 py-1.5 text-small text-muted print:hidden">
                    {{ $order->status === \App\Enums\PurchaseOrderStatus::Received ? 'PO sudah diterima (terkunci)' : 'PO telah dibatalkan (terkunci)' }}
                </span>
                @endif
            </div>

            <dl class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Nomor PO</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $order->order_number }}</dd>
                </div>

                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Vendor / Supplier</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $order->vendor?->name ?? '-' }}</dd>
                </div>

                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Tanggal Pesan</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $order->order_date?->locale('id')->translatedFormat('d F Y') ?? '-' }}</dd>
                </div>

                <div class="rounded-input border border-line bg-primary/5 p-4">
                    <dt class="text-label uppercase text-muted">Tanggal Pengiriman Diharapkan</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $order->expected_date?->locale('id')->translatedFormat('d F Y') ?? '-' }}</dd>
                </div>

                <div class="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                    <dt class="text-label uppercase text-muted">Dibuat Oleh</dt>
                    <dd class="mt-1.5 text-body font-medium text-ink">{{ $order->creator?->name ?? '-' }}</dd>
                </div>

                @if ($order->notes)
                <div class="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                    <dt class="text-label uppercase text-muted">Catatan</dt>
                    <dd class="mt-1.5 whitespace-pre-line text-body font-medium text-ink">{{ $order->notes }}</dd>
                </div>
                @endif
            </dl>
        </x-card>

        <!-- Rincian bahan baku -->
        <x-card :padding="false" class="overflow-hidden">
            <div class="border-b border-line px-6 py-5">
                <h2 class="text-lg font-semibold text-ink">Rincian Bahan Baku yang Dipesan</h2>
                <p class="mt-0.5 text-small text-muted">Jumlah, satuan, harga, dan subtotal tiap bahan baku.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="w-12 px-6 py-3.5 text-center text-label uppercase text-muted">#</th>
                            <th scope="col" class="px-6 py-3.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                            <th scope="col" class="px-6 py-3.5 text-right text-label uppercase text-muted">Dipesan</th>
                            <th scope="col" class="px-6 py-3.5 text-right text-label uppercase text-muted">Diterima Baik</th>
                            <th scope="col" class="px-6 py-3.5 text-right text-label uppercase text-muted">Sisa</th>
                            <th scope="col" class="px-6 py-3.5 text-left text-label uppercase text-muted">Satuan</th>
                            <th scope="col" class="px-6 py-3.5 text-right text-label uppercase text-muted">Harga / Satuan</th>
                            <th scope="col" class="px-6 py-3.5 text-right text-label uppercase text-muted">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($order->details as $i => $detail)
                        @php
                            $itemProg = $receiptProgress['items'][$detail->ingredient_id] ?? ['accepted' => 0, 'rejected' => 0, 'remaining' => (float) $detail->quantity];
                        @endphp
                        <tr class="transition hover:bg-primary/5">
                            <td class="px-6 py-4 text-center text-small text-muted">{{ $i + 1 }}</td>
                            <td class="px-6 py-4 font-medium text-ink">
                                {{ $detail->ingredient?->name ?? '-' }}
                                @if (($itemProg['rejected'] ?? 0) > 0)
                                    <span class="mt-0.5 block text-[11px] font-normal text-danger-text">
                                        Rusak/Ditolak: {{ number_format((float) $itemProg['rejected'], 2, ',', '.') }} {{ $detail->unit }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-6 py-4 text-right text-ink">{{ number_format((float) $detail->quantity, 2, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-6 py-4 text-right font-medium text-success-text">{{ number_format((float) $itemProg['accepted'], 2, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-6 py-4 text-right font-medium {{ ($itemProg['remaining'] ?? 0) > 0 ? 'text-warning-text' : 'text-muted' }}">{{ number_format((float) $itemProg['remaining'], 2, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-6 py-4 text-muted">{{ $detail->unit }}</td>
                            <td class="whitespace-nowrap px-6 py-4 text-right text-ink">Rp {{ number_format((float) $detail->price, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-6 py-4 text-right font-medium text-ink">Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="px-6 py-8 text-center text-muted">Tidak ada detail bahan baku dalam PO ini.</td>
                        </tr>
                        @endforelse
                    </tbody>
                    @if ($order->details->isNotEmpty())
                    <tfoot class="border-t border-line bg-primary/5">
                        <tr>
                            <td colspan="7" class="px-6 py-4 text-right text-label uppercase text-muted">Grand Total Estimasi</td>
                            <td class="px-6 py-4 text-right text-lg font-semibold text-primary">Rp {{ number_format($order->grandTotal(), 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
        </x-card>

        <!-- Riwayat Penerimaan Bahan Terhubung -->
        <x-card :padding="false" class="overflow-hidden print:hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-5">
                <div>
                    <h2 class="text-lg font-semibold text-ink">Riwayat Penerimaan Bahan Baku</h2>
                    <p class="mt-0.5 text-small text-muted">Status PO hanya menjadi Diterima setelah pemeriksaan fisik dicatat di Penerimaan Bahan.</p>
                </div>
                @if (Auth::user()->isAdmin() && $canReceivePo)
                <a href="{{ route('material-receipts.create', ['purchase_order_id' => $order->id]) }}"
                    class="text-small font-semibold text-primary hover:underline">+ Catat Penerimaan Sekarang</a>
                @endif
            </div>

            @if ($hasReceipts)
            <div class="overflow-x-auto">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-label uppercase text-muted">No. Penerimaan</th>
                            <th scope="col" class="px-6 py-3 text-left text-label uppercase text-muted">Tanggal Terima</th>
                            <th scope="col" class="px-6 py-3 text-left text-label uppercase text-muted">Petugas</th>
                            <th scope="col" class="px-6 py-3 text-left text-label uppercase text-muted">Status</th>
                            <th scope="col" class="px-6 py-3 text-right text-label uppercase text-muted">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @foreach ($order->materialReceipts as $rc)
                        @php $rcStatus = $rc->resolvedStatus(); @endphp
                        <tr class="transition hover:bg-primary/5">
                            <td class="whitespace-nowrap px-6 py-3 font-medium text-primary">
                                <a href="{{ route('material-receipts.show', $rc) }}" class="hover:underline">{{ $rc->receipt_number }}</a>
                            </td>
                            <td class="whitespace-nowrap px-6 py-3 text-ink">{{ $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-muted">{{ $rc->confirmer?->name ?? $rc->creator?->name ?? $rc->receiver?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-6 py-3">
                                <x-badge :variant="$rcStatus->badgeVariant()">{{ $rcStatus->shortLabel() }}</x-badge>
                            </td>
                            <td class="whitespace-nowrap px-6 py-3 text-right text-small font-medium">
                                <a href="{{ route('material-receipts.show', $rc) }}" class="text-primary hover:text-primary-dark">Lihat Bukti</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="px-6 py-8 text-center text-small text-muted">
                Belum ada catatan penerimaan fisik bahan baku untuk PO ini.
            </div>
            @endif
        </x-card>

    </div>
</x-app-layout>