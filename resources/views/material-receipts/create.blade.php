<x-app-layout>
    <nav class="mb-2 flex items-center gap-2 text-small text-muted" aria-label="Breadcrumb">
        <span>Pengadaan &amp; Penerimaan</span>
        <span aria-hidden="true">&rsaquo;</span>
        <a href="{{ route('material-receipts.index') }}" class="transition hover:text-primary">Penerimaan Bahan</a>
        <span aria-hidden="true">&rsaquo;</span>
        <span class="font-medium text-ink">Catat Penerimaan Baru</span>
    </nav>

    <x-page-header title="Catat Penerimaan Bahan Baku"
                   subtitle="Isi data penerimaan dari PO maupun penerimaan langsung (tanpa PO). Data akan diteruskan ke Gudang untuk konfirmasi fisik." />

    @include('material-receipts._form', [
        'action' => route('material-receipts.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan & Ajukan Konfirmasi Gudang',
        'purchaseOrders' => $purchaseOrders,
        'suppliers' => $suppliers,
        'activeIngredients' => $activeIngredients,
        'conditions' => $conditions,
        'selectedPoId' => $selectedPoId,
        'receiptDate' => $today,
    ])
</x-app-layout>
