<x-app-layout>
    <nav class="mb-2 flex items-center gap-2 text-small text-muted" aria-label="Breadcrumb">
        <span>Pengadaan &amp; Penerimaan</span>
        <span aria-hidden="true">&rsaquo;</span>
        <a href="{{ route('material-receipts.index') }}" class="transition hover:text-primary">Penerimaan Bahan</a>
        <span aria-hidden="true">&rsaquo;</span>
        <a href="{{ route('material-receipts.show', $receipt) }}" class="transition hover:text-primary">{{ $receipt->receipt_number }}</a>
        <span aria-hidden="true">&rsaquo;</span>
        <span class="font-medium text-ink">Edit Draft</span>
    </nav>

    <x-page-header :title="'Edit Draft ' . $receipt->receipt_number"
                   subtitle="Perbarui rincian bahan selama penerimaan masih berstatus Menunggu Konfirmasi Gudang." />

    @include('material-receipts._form', [
        'action' => route('material-receipts.update', $receipt),
        'method' => 'PUT',
        'submitLabel' => 'Simpan Perubahan Draft',
        'receipt' => $receipt,
        'purchaseOrders' => $purchaseOrders,
        'suppliers' => $suppliers,
        'activeIngredients' => $activeIngredients,
        'conditions' => $conditions,
        'selectedPoId' => $receipt->purchase_order_id,
        'receiptDate' => $receipt->receipt_date?->format('Y-m-d'),
        'initialItems' => $initialItems,
    ])
</x-app-layout>
