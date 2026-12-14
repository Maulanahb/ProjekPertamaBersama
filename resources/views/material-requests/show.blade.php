<x-app-layout>
    @php
        $mrNumber = '#MR-' . str_pad((string) $materialRequest->id, 4, '0', STR_PAD_LEFT);
        view()->share('resolvedPageTitle', 'Detail Permintaan Bahan ' . $mrNumber);
        $resolvedStatus = $materialRequest->resolvedStatus();
        $isPending = $materialRequest->isPending();
        $isApprovedWaiting = $materialRequest->isApprovedWaitingDelivery();
        $isPartiallyFulfilled = $materialRequest->isPartiallyFulfilled();
        $isFulfilled = $materialRequest->isFulfilled();
        $isRejected = $materialRequest->isRejected();
        $isStaffGudangOrAdmin = Auth::user()->isGudang() || Auth::user()->isAdmin();
        $canIssue = $materialRequest->canBeIssued() && $isStaffGudangOrAdmin;
        $canApproveOnly = $materialRequest->canBeApprovedWithoutDelivery() && $isStaffGudangOrAdmin;
        $canReject = $materialRequest->canBeRejected() && $isStaffGudangOrAdmin;

        $hasRemainingShortage = $materialRequest->details->contains(function ($detail): bool {
            $rem = $detail->remainingQuantity();
            $stock = (float) ($detail->ingredient?->current_stock ?? 0);

            return $rem > 0.0001 && $stock < $rem;
        });

        $rejectPresets = [
            'Stok gudang tidak mencukupi untuk memenuhi permintaan ini.',
            'Bahan baku yang diminta sedang tidak tersedia di gudang.',
            'Jumlah bahan yang diminta tidak sesuai dengan kebutuhan produksi.',
            'Perlu revisi jenis atau satuan bahan sebelum dikeluarkan.',
        ];

        $stockState = fn ($stock, $remaining) => $remaining <= 0.0001
            ? ['success', 'Terpenuhi']
            : ($stock <= 0 ? ['danger', 'Stok Kosong'] : ($stock < $remaining ? ['warning', 'Stok Kurang'] : ['success', 'Stok Cukup']));

        $submitButtonLabel = $isPartiallyFulfilled ? 'Kirim Sisa Bahan & Catat Stok OUT' : 'Kirim Bahan & Catat Stok OUT';
        $verifyConfirm = [
            'formId' => 'verify-form',
            'tone' => 'primary',
            'eyebrow' => $isPartiallyFulfilled ? 'Pengiriman susulan gudang' : 'Pengeluaran bahan gudang',
            'title' => $isPartiallyFulfilled ? 'Konfirmasi pengiriman sisa bahan?' : 'Konfirmasi penyerahan bahan ke dapur?',
            'subjectLabel' => 'Permintaan',
            'subject' => $mrNumber,
            'message' => 'Pastikan jumlah bahan yang akan diserahkan sudah sesuai dengan fisik barang.',
            'detail' => 'Stok gudang akan dikurangi tepat satu kali dan dicatat sebagai transaksi stok keluar (Stok OUT). Jika masih ada sisa belum dikirim, status menjadi Terpenuhi Sebagian.',
            'confirmLabel' => 'Ya, ' . $submitButtonLabel,
        ];
    @endphp

    {{-- Breadcrumb --}}
    <nav class="mb-2 flex items-center gap-2 text-small text-muted" aria-label="Breadcrumb">
        <span>Persediaan &amp; Bahan</span>
        <span aria-hidden="true">&rsaquo;</span>
        <a href="{{ route('material-requests.index') }}" class="transition hover:text-primary">Permintaan Bahan</a>
        <span aria-hidden="true">&rsaquo;</span>
        <span class="font-medium text-ink">Detail Permintaan</span>
    </nav>

    @php
        $mrSubtitle = match ($resolvedStatus) {
            \App\Enums\MaterialRequestStatus::Pending => 'Status: Menunggu Verifikasi — Permintaan bahan sedang menunggu pemeriksaan stok oleh Gudang.',
            \App\Enums\MaterialRequestStatus::ApprovedWaitingDelivery => 'Status: Disetujui Menunggu Diterima — Permintaan disetujui, menunggu penyerahan dan penerimaan bahan oleh Produksi.',
            \App\Enums\MaterialRequestStatus::PartiallyFulfilled => 'Status: Terpenuhi Sebagian — Sebagian bahan sudah diserahkan; sisa kekurangan masih menunggu pemenuhan.',
            \App\Enums\MaterialRequestStatus::Fulfilled => 'Status: Terpenuhi — Seluruh bahan baku yang diminta telah diserahkan dan diterima Produksi.',
            \App\Enums\MaterialRequestStatus::Rejected => 'Status: Ditolak — Permintaan bahan ditolak oleh Gudang.',
        };
    @endphp
    <x-page-header :title="'Permintaan Bahan ' . $mrNumber"
                   :subtitle="$mrSubtitle">
        <x-slot name="actions">
            @php
                $badgeVariant = match ($resolvedStatus) {
                    \App\Enums\MaterialRequestStatus::Fulfilled => 'success',
                    \App\Enums\MaterialRequestStatus::Rejected => 'danger',
                    \App\Enums\MaterialRequestStatus::ApprovedWaitingDelivery => 'info',
                    default => 'warning',
                };
            @endphp
            <x-badge :variant="$badgeVariant">
                <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                {{ $resolvedStatus->label() }}
            </x-badge>
        </x-slot>
    </x-page-header>

    <div class="space-y-6" x-data="{ rejectModalOpen: {{ $errors->has('rejection_reason') ? 'true' : 'false' }}, rejectReason: @js(old('rejection_reason', '')) }">

        <x-flash-alert />

        @if ($errors->any())
            <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
                <h4 class="mb-2 font-semibold">Proses Tidak Dapat Dilanjutkan:</h4>
                <ul class="list-inside list-disc space-y-1 text-small">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- CARD 1: Informasi permintaan --}}
        <x-card>
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-display text-h3 text-ink">Informasi Permintaan Bahan</h3>
                    <p class="text-small text-muted">Data ringkasan permintaan, relasi rencana produksi, dan pengadaan terkait.</p>
                </div>

                @if ($canIssue && $hasRemainingShortage)
                    <a href="{{ route('purchase-orders.create', ['material_request_id' => $materialRequest->id]) }}"
                       class="inline-flex items-center gap-2 rounded-input border border-primary bg-primary/5 px-4 py-2 text-xs font-semibold uppercase text-primary transition hover:bg-primary/10">
                        <x-icon name="plus" class="h-4 w-4" />
                        Buat PO dari Sisa Kekurangan
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-2 gap-5 md:grid-cols-4">
                <div>
                    <span class="mb-1 block text-label uppercase text-muted">Nomor Permintaan</span>
                    <span class="font-display text-h3 text-primary">{{ $mrNumber }}</span>
                </div>

                <div>
                    <span class="mb-1 block text-label uppercase text-muted">Tanggal Permintaan</span>
                    <span class="font-medium text-ink">
                        {{ $materialRequest->request_date ? \Carbon\Carbon::parse($materialRequest->request_date)->locale('id')->translatedFormat('d F Y') : '-' }}
                    </span>
                </div>

                <div>
                    <span class="mb-1 block text-label uppercase text-muted">Rencana Produksi</span>
                    @if ($materialRequest->productionPlan)
                        <a href="{{ route('production-plans.show', $materialRequest->productionPlan) }}"
                           class="font-medium text-primary transition hover:text-primary-dark">
                            {{ $materialRequest->productionPlan->plan_number }} &rarr;
                        </a>
                        <span class="block text-xs text-muted">Status Rencana: {{ $materialRequest->productionPlan->status->label() }}</span>
                    @else
                        <span class="text-small italic text-muted">Permintaan Mandiri (Tanpa Rencana)</span>
                    @endif
                </div>

                <div>
                    <span class="mb-1 block text-label uppercase text-muted">Diajukan Oleh</span>
                    <span class="font-medium text-ink">{{ $materialRequest->requestedBy?->name ?? 'Staff Dapur' }}</span>
                    <span class="block text-small text-muted">{{ $materialRequest->requestedBy?->role?->label() ?? 'Produksi' }}</span>
                </div>

                @if ($materialRequest->approvedBy)
                    <div>
                        <span class="mb-1 block text-label uppercase text-muted">Disetujui Oleh</span>
                        <span class="font-medium text-ink">{{ $materialRequest->approvedBy->name }}</span>
                        <span class="block text-xs text-muted">
                            {{ $materialRequest->approved_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '-' }}
                        </span>
                    </div>
                @endif

                @if ($materialRequest->verifiedBy && ($isFulfilled || $isPartiallyFulfilled))
                    <div>
                        <span class="mb-1 block text-label uppercase text-muted">Petugas Pengiriman Terakhir</span>
                        <span class="font-medium text-ink">{{ $materialRequest->verifiedBy->name }}</span>
                        <span class="block text-small text-muted">{{ $materialRequest->verifiedBy->role?->label() ?? 'Gudang' }}</span>
                    </div>
                @elseif ($isRejected)
                    <div>
                        <span class="mb-1 block text-label uppercase text-muted">Ditolak Oleh</span>
                        <span class="font-medium text-ink">{{ $materialRequest->rejectedBy?->name ?? 'Staff Gudang' }}</span>
                        <span class="block text-small text-muted">
                            {{ $materialRequest->rejectedBy?->role?->label() ?? 'Gudang' }}
                            @if ($materialRequest->rejected_at)
                                · {{ $materialRequest->rejected_at->locale('id')->translatedFormat('d M Y, H:i') }}
                            @endif
                        </span>
                    </div>
                @endif
            </div>

            @if ($materialRequest->purchaseOrders->isNotEmpty())
                <div class="mt-5 rounded-input border border-blue-200 bg-blue-50/70 p-3.5 text-small">
                    <span class="font-semibold text-blue-900">Purchase Order Pengadaan Terkait:</span>
                    <div class="mt-1.5 flex flex-wrap gap-2">
                        @foreach ($materialRequest->purchaseOrders as $po)
                            <a href="{{ route('purchase-orders.show', $po) }}"
                               class="inline-flex items-center gap-1.5 rounded-md border border-blue-200 bg-white px-2.5 py-1 text-xs font-medium text-blue-800 hover:bg-blue-100">
                                <span>{{ $po->order_number }}</span>
                                <span class="text-blue-600">({{ $po->status?->label() ?? '-' }})</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($isRejected)
                <div class="mt-5 rounded-input border border-danger-text/20 bg-danger-bg p-4" role="alert">
                    <span class="mb-1 block text-label uppercase text-danger-text">Alasan Penolakan Gudang</span>
                    <p class="whitespace-pre-line text-body font-medium leading-relaxed text-danger-text">{{ $materialRequest->rejection_reason ?? '-' }}</p>
                    <p class="mt-1.5 text-small text-danger-text/80">
                        Permintaan ini ditolak sehingga stok gudang tidak berkurang. Bagian dapur dapat mengajukan permintaan baru bila diperlukan.
                    </p>
                </div>
            @endif

            @if ($materialRequest->notes)
                <div class="mt-5 border-t border-line pt-4">
                    <span class="mb-1.5 block text-label uppercase text-muted">Catatan Permintaan &amp; Riwayat Pengiriman</span>
                    <p class="whitespace-pre-line rounded-input border border-line bg-primary/5 p-3.5 text-body leading-relaxed text-ink">{{ $materialRequest->notes }}</p>
                </div>
            @endif
        </x-card>

        {{-- CARD 2: Rincian bahan baku & Form Pengeluaran Awal / Susulan --}}
        <x-card :padding="false" class="overflow-hidden">
            <div class="flex flex-col gap-3 border-b border-line p-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="font-display text-h3 text-ink">Rincian Pemenuhan Bahan Baku</h3>
                    <p class="mt-0.5 text-small text-muted">
                        @if ($isPartiallyFulfilled)
                            Sebagian bahan telah dikirim. Gunakan form di bawah untuk mengirim sisa bahan pada Material Request yang sama setelah stok tersedia.
                        @elseif ($canIssue)
                            Periksa stok fisik gudang. Anda dapat menyerahkan seluruh bahan sekaligus, menyerahkan sebagian, menyetujui menunggu diterima Produksi, atau menolak dengan alasan.
                        @elseif ($isRejected)
                            Daftar bahan pada permintaan yang ditolak. Tidak ada stok keluar yang dicatat.
                        @else
                            Seluruh bahan pada permintaan ini telah terpenuhi dan dicatat pada Kartu Stok keluar.
                        @endif
                    </p>
                </div>

                @if ($canIssue)
                    <x-badge variant="warning" class="self-start sm:self-auto">
                        {{ $isPartiallyFulfilled ? 'Mode: Kirim Sisa Bahan (Susulan)' : 'Mode: Pengeluaran Gudang' }}
                    </x-badge>
                @endif
            </div>

            @if ($canIssue)
                <form method="POST" action="{{ route('material-requests.verify', $materialRequest) }}" id="verify-form">
                    @csrf

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-body">
                            <thead class="bg-primary/5">
                                <tr>
                                    <th class="px-6 py-3.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                                    <th class="px-3 py-3.5 text-right text-label uppercase text-muted">Stok Gudang</th>
                                    <th class="px-3 py-3.5 text-right text-label uppercase text-muted">Diminta</th>
                                    <th class="px-3 py-3.5 text-right text-label uppercase text-muted">Sudah Dikirim</th>
                                    <th class="px-3 py-3.5 text-right text-label uppercase text-muted">Sisa Belum Dikirim</th>
                                    <th class="w-44 px-4 py-3.5 text-right text-label uppercase text-muted">Kirim Sekarang</th>
                                    <th class="px-3 py-3.5 text-left text-label uppercase text-muted">Status Stok</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line bg-white">
                                @foreach ($materialRequest->details as $index => $detail)
                                    @php
                                        $currentStock = (float) ($detail->ingredient?->current_stock ?? 0);
                                        $requestedQty = (float) $detail->requested_quantity;
                                        $issuedQty = (float) $detail->issued_quantity;
                                        $remainingQty = $detail->remainingQuantity();
                                        $defaultSend = old("items.{$index}.issued_quantity", min($remainingQty, max(0, $currentStock)));
                                        [$stockVariant, $stockLabel] = $stockState($currentStock, $remainingQty);
                                    @endphp
                                    <tr class="transition hover:bg-primary/5">
                                        <td class="px-6 py-3.5">
                                            <div class="font-medium text-ink">{{ $detail->ingredient?->name ?? 'Bahan #' . $detail->ingredient_id }}</div>
                                            <div class="text-small text-muted">Satuan: {{ $detail->unit }}</div>
                                            <input type="hidden" name="items[{{ $index }}][detail_id]" value="{{ $detail->id }}">
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5 text-right tabular-nums {{ $currentStock < $remainingQty ? 'font-medium text-danger-text' : 'text-ink' }}">
                                            {{ number_format($currentStock, 2) }} {{ $detail->unit }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5 text-right tabular-nums text-muted">
                                            {{ number_format($requestedQty, 2) }} {{ $detail->unit }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5 text-right tabular-nums font-medium text-primary">
                                            {{ number_format($issuedQty, 2) }} {{ $detail->unit }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5 text-right tabular-nums font-semibold {{ $remainingQty > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                                            {{ number_format($remainingQty, 2) }} {{ $detail->unit }}
                                        </td>
                                        <td class="px-4 py-3.5 text-right">
                                            @if ($remainingQty > 0.0001)
                                                <x-text-input type="number" step="0.001" min="0" max="{{ $remainingQty }}"
                                                              name="items[{{ $index }}][issued_quantity]"
                                                              :value="$defaultSend" required
                                                              class="block w-full text-right font-medium tabular-nums" />
                                                @error("items.{$index}.issued_quantity")
                                                    <span class="mt-1 block text-left text-small font-medium text-danger-text">{{ $message }}</span>
                                                @enderror
                                            @else
                                                <input type="hidden" name="items[{{ $index }}][issued_quantity]" value="0">
                                                <span class="text-xs font-medium text-emerald-700">Sudah Penuh</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5">
                                            <x-badge :variant="$stockVariant">{{ $stockLabel }}</x-badge>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-1 space-y-4 border-t border-line bg-primary/5 p-6">
                        <div>
                            <x-input-label for="notes" value="Catatan Pengiriman Gudang (Opsional)" />
                            <x-textarea name="notes" id="notes" rows="2" class="mt-1.5 block bg-white"
                                        placeholder="Tambahkan catatan pengiriman awal/susulan, kondisi fisik, atau info pengadaan...">{{ old('notes') }}</x-textarea>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-3">
                            @if ($canReject)
                                <button type="button" @click="rejectModalOpen = true"
                                        class="inline-flex items-center justify-center gap-2 rounded-full border border-danger-text/30 bg-white px-5 py-2.5 text-body font-medium text-danger-text transition hover:bg-danger-bg focus:outline-none focus:ring-2 focus:ring-danger-text/20">
                                    Tolak Permintaan
                                </button>
                            @endif

                            @if ($canApproveOnly)
                                <button type="submit" formaction="{{ route('material-requests.approve', $materialRequest) }}" formnovalidate
                                        class="inline-flex items-center justify-center gap-2 rounded-full border border-blue-300 bg-white px-5 py-2.5 text-body font-medium text-blue-700 transition hover:bg-blue-50">
                                    Setujui (Menunggu Diterima Produksi)
                                </button>
                            @endif

                            <button type="button" @click="$el.form.reportValidity() && $dispatch('open-confirm', @js($verifyConfirm))"
                                    class="inline-flex items-center justify-center gap-2 rounded-full bg-primary px-5 py-2.5 text-body font-medium text-white shadow-card transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30">
                                <x-icon name="check" class="h-4 w-4" />
                                {{ $submitButtonLabel }}
                            </button>
                        </div>
                    </div>
                </form>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full text-body">
                        <thead class="bg-primary/5">
                            <tr>
                                <th class="px-6 py-3.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                                <th class="px-4 py-3.5 text-right text-label uppercase text-muted">Diminta</th>
                                <th class="px-4 py-3.5 text-right text-label uppercase text-muted">Sudah Dikirim</th>
                                <th class="px-4 py-3.5 text-right text-label uppercase text-muted">Sisa Belum Dikirim</th>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted">Status Pemenuhan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-white">
                            @foreach ($materialRequest->details as $detail)
                                @php
                                    $requestedQty = (float) $detail->requested_quantity;
                                    $issuedQty = (float) $detail->issued_quantity;
                                    $remainingQty = $detail->remainingQuantity();
                                @endphp
                                <tr class="transition hover:bg-primary/5">
                                    <td class="px-6 py-3.5">
                                        <div class="font-medium text-ink">{{ $detail->ingredient?->name ?? 'Bahan #' . $detail->ingredient_id }}</div>
                                        <div class="text-small text-muted">Satuan: {{ $detail->unit }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums text-muted">{{ number_format($requestedQty, 2) }} {{ $detail->unit }}</td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right font-medium tabular-nums text-ink">{{ number_format($issuedQty, 2) }} {{ $detail->unit }}</td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right font-medium tabular-nums {{ $remainingQty > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ number_format($remainingQty, 2) }} {{ $detail->unit }}</td>
                                    <td class="whitespace-nowrap px-4 py-3.5">
                                        @if ($isRejected)
                                            <x-badge variant="danger">Ditolak (Tidak Dikeluarkan)</x-badge>
                                        @elseif ($remainingQty <= 0.0001)
                                            <x-badge variant="success">Terpenuhi Penuh (100%)</x-badge>
                                        @elseif ($issuedQty > 0)
                                            <x-badge variant="warning">Sebagian ({{ round(($issuedQty / max(0.001, $requestedQty)) * 100) }}%)</x-badge>
                                        @else
                                            <x-badge variant="neutral">{{ $resolvedStatus->label() }}</x-badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- Riwayat transaksi kartu stok keluar (terpisah per pengiriman awal & susulan) --}}
            @if ($materialRequest->stockTransactions->isNotEmpty())
                <div class="mt-1 border-t border-line bg-primary/5 p-6">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h4 class="text-label uppercase text-ink">Riwayat Pengiriman / Stock-Out (Awal &amp; Susulan)</h4>
                        @if (in_array(Auth::user()->role?->value, ['admin', 'gudang', 'owner'], true))
                            <a href="{{ route('stock-cards.index') }}" class="text-xs font-medium text-primary hover:underline">Buka Buku Kartu Stok &rarr;</a>
                        @endif
                    </div>
                    <div class="overflow-x-auto rounded-input border border-line bg-white">
                        <table class="min-w-full text-small">
                            <thead class="bg-primary/5">
                                <tr>
                                    <th class="px-4 py-2.5 text-left text-label uppercase text-muted">Ref Kartu Stok</th>
                                    <th class="px-4 py-2.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                                    <th class="px-3 py-2.5 text-right text-label uppercase text-muted">Jumlah Keluar</th>
                                    <th class="px-3 py-2.5 text-left text-label uppercase text-muted">Petugas &amp; Waktu</th>
                                    <th class="px-3 py-2.5 text-left text-label uppercase text-muted">Keterangan Batch</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($materialRequest->stockTransactions as $tx)
                                    <tr class="transition hover:bg-primary/5">
                                        <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs text-primary">
                                            #TX-{{ str_pad((string) $tx->id, 5, '0', STR_PAD_LEFT) }}
                                        </td>
                                        <td class="px-4 py-2.5 font-medium text-ink">{{ $tx->ingredient?->name }}</td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium tabular-nums text-danger-text">
                                            -{{ number_format((float) $tx->quantity, 2) }} {{ $tx->ingredient?->unit }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-muted">
                                            <div class="font-medium text-ink">{{ $tx->creator?->name ?? 'Gudang' }}</div>
                                            <div class="text-xs">{{ $tx->created_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '-' }}</div>
                                        </td>
                                        <td class="px-3 py-2.5 text-muted">{{ $tx->notes ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </x-card>

        {{-- Modal Tolak Permintaan Bahan --}}
        @if ($canReject)
            <div x-show="rejectModalOpen" x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4 backdrop-blur-sm"
                 @keydown.escape.window="rejectModalOpen = false">
                <div class="w-full max-w-lg rounded-card border border-line bg-white p-6 shadow-card" @click.away="rejectModalOpen = false">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-label uppercase text-danger-text">Penolakan Gudang</p>
                            <h3 class="mt-1 font-display text-h3 text-ink">Tolak Permintaan {{ $mrNumber }}?</h3>
                        </div>
                        <button type="button" @click="rejectModalOpen = false" class="rounded-lg p-1.5 text-muted transition hover:bg-slate-100 hover:text-ink" aria-label="Tutup">
                            <x-icon name="close" class="h-4 w-4" />
                        </button>
                    </div>

                    <p class="mt-2 text-small text-muted">
                        Stok gudang <strong>tidak akan berkurang</strong> dan permintaan ini tidak dapat dikonfirmasi lagi setelah ditolak. Tuliskan alasan yang jelas untuk bagian dapur.
                    </p>

                    <div class="mt-4">
                        <span class="block text-xs font-medium text-muted">Pilih alasan cepat (opsional):</span>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($rejectPresets as $preset)
                                <button type="button" @click="rejectReason = @js($preset)"
                                        class="rounded-full border border-line bg-slate-50 px-3 py-1 text-xs font-medium text-ink transition hover:border-danger-text/30 hover:bg-danger-bg hover:text-danger-text">
                                    {{ Str::limit($preset, 36) }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <form method="POST" action="{{ route('material-requests.reject', $materialRequest) }}" class="mt-4 space-y-4">
                        @csrf
                        <div>
                            <x-input-label for="rejection_reason" value="Alasan Penolakan *" />
                            <x-textarea name="rejection_reason" id="rejection_reason" rows="3" required minlength="5" maxlength="1000"
                                        x-model="rejectReason"
                                        class="mt-1.5 block w-full bg-white"
                                        placeholder="Contoh: Stok gudang tidak cukup / bahan belum tersedia / jumlah tidak sesuai..."></x-textarea>
                            <x-input-error :messages="$errors->get('rejection_reason')" class="mt-1.5" />
                        </div>

                        <div class="flex items-center justify-end gap-2.5 border-t border-line pt-4">
                            <x-button type="button" variant="outline" @click="rejectModalOpen = false">Batal</x-button>
                            <x-button type="submit" variant="danger">Ya, Tolak Permintaan</x-button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

    </div>
</x-app-layout>
