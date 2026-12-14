@props([
    'action',
    'method' => 'POST',
    'submitLabel' => 'Simpan Draft Penerimaan',
    'receipt' => null,
    'purchaseOrders',
    'suppliers',
    'activeIngredients',
    'conditions',
    'selectedPoId' => null,
    'receiptDate' => null,
    'initialItems' => [],
])

@php
    $nonGoodConditions = collect($conditions)->filter(fn ($c) => ! $c->isAccepted())->values();
    $defaultDamagedCondition = $nonGoodConditions->first()?->value ?? \App\Enums\MaterialCondition::Rusak->value;

    $poPayloads = $purchaseOrders->mapWithKeys(function ($po) use ($defaultDamagedCondition) {
        $progress = $po->receiptProgress();
        $poItems = $po->details->map(function ($det) use ($progress, $defaultDamagedCondition) {
            $remaining = (float) ($progress['items'][$det->ingredient_id]['remaining'] ?? $det->quantity);

            return [
                'ingredient_id' => (string) $det->ingredient_id,
                'good_quantity' => $remaining > 0 ? $remaining : 0,
                'damaged_quantity' => 0,
                'damaged_condition' => $defaultDamagedCondition,
                'unit' => $det->unit ?? ($det->ingredient?->unit ?? ''),
                'unit_price' => $det->price !== null ? (string) (float) $det->price : '',
                'notes' => '',
            ];
        })->values();

        return [
            (string) $po->id => [
                'id' => (string) $po->id,
                'order_number' => $po->order_number,
                'vendor_id' => $po->vendor_id ? (string) $po->vendor_id : '',
                'vendor_name' => $po->vendor?->name ?? 'Supplier PO',
                'items' => $poItems,
            ],
        ];
    });

    $ingredientMeta = $activeIngredients->mapWithKeys(fn ($ing) => [
        (string) $ing->id => [
            'unit' => $ing->unit,
            'standard_price' => $ing->standard_price !== null && (float) $ing->standard_price > 0 ? (string) (float) $ing->standard_price : '',
        ],
    ]);

    $initialPo = (string) old('purchase_order_id', $receipt?->purchase_order_id ?? $selectedPoId ?? '');
    $initialSupplier = (string) old('supplier_id', $receipt?->supplier_id ?? '');

    if (is_array(old('items')) && count(old('items')) > 0) {
        $seedItems = collect(old('items'))->map(fn ($row) => [
            'ingredient_id' => (string) ($row['ingredient_id'] ?? ''),
            'good_quantity' => $row['good_quantity'] ?? ($row['quantity'] ?? 0),
            'damaged_quantity' => $row['damaged_quantity'] ?? 0,
            'damaged_condition' => (string) ($row['damaged_condition'] ?? $defaultDamagedCondition),
            'unit' => (string) ($row['unit'] ?? ''),
            'unit_price' => (string) ($row['unit_price'] ?? ''),
            'notes' => (string) ($row['notes'] ?? ''),
        ])->values()->all();
    } elseif (count($initialItems) > 0) {
        $seedItems = $initialItems;
    } elseif ($initialPo !== '' && isset($poPayloads[$initialPo])) {
        $seedItems = $poPayloads[$initialPo]['items']->all();
        if ($initialSupplier === '') {
            $initialSupplier = $poPayloads[$initialPo]['vendor_id'];
        }
    } else {
        $seedItems = [[
            'ingredient_id' => '',
            'good_quantity' => 1,
            'damaged_quantity' => 0,
            'damaged_condition' => $defaultDamagedCondition,
            'unit' => '',
            'unit_price' => '',
            'notes' => '',
        ]];
    }
@endphp

<div x-data="{
    poId: @js($initialPo),
    supplierId: @js($initialSupplier),
    poMap: @js($poPayloads),
    ingredientMap: @js($ingredientMeta),
    defaultDamagedCond: @js($defaultDamagedCondition),
    items: @js($seedItems),
    blankRow() {
        return {
            ingredient_id: '',
            good_quantity: 1,
            damaged_quantity: 0,
            damaged_condition: this.defaultDamagedCond,
            unit: '',
            unit_price: '',
            notes: ''
        };
    },
    onPoChange() {
        if (this.poId && this.poMap[this.poId]) {
            const po = this.poMap[this.poId];
            this.supplierId = po.vendor_id || '';
            this.items = JSON.parse(JSON.stringify(po.items));
            if (this.items.length === 0) {
                this.items = [this.blankRow()];
            }
        } else {
            this.supplierId = '';
            this.items = [this.blankRow()];
        }
    },
    onIngredientChange(index) {
        const ingId = String(this.items[index].ingredient_id || '');
        const meta = this.ingredientMap[ingId];
        if (meta) {
            this.items[index].unit = meta.unit || '';
            if (! this.items[index].unit_price && meta.standard_price) {
                this.items[index].unit_price = meta.standard_price;
            }
        } else {
            this.items[index].unit = '';
        }
    },
    addRow() {
        this.items.push(this.blankRow());
    },
    removeRow(index) {
        if (this.items.length > 1) {
            this.items.splice(index, 1);
        }
    }
}" class="space-y-6">
    @if ($errors->any())
        <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
            <h3 class="mb-2 font-semibold">Gagal Menyimpan Penerimaan Bahan:</h3>
            <ul class="list-inside list-disc space-y-1 text-small">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="flex items-start gap-3 rounded-input border border-warning-text/20 bg-warning-bg p-4 text-small text-ink">
        <x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0 text-warning-text" />
        <div>
            <p class="font-semibold text-ink">Alur Konfirmasi 2 Langkah (Admin &rarr; Gudang)</p>
            <p class="mt-0.5 text-muted">
                Simpanan ini akan berstatus <strong>Menunggu Konfirmasi Gudang</strong>. Stok bahan baku dan Kartu Stok belum berubah sampai petugas Gudang melakukan pemeriksaan fisik dan menekan <strong>Konfirmasi</strong>. Barang rusak dicatat untuk audit tanpa menambah stok.
            </p>
        </div>
    </div>

    <form method="POST" action="{{ $action }}" class="space-y-6">
        @csrf
        @if (strtoupper($method) !== 'POST')
            @method($method)
        @endif

        <x-card>
            <h2 class="mb-4 font-display text-h3 text-ink">Informasi Penerimaan</h2>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                <div>
                    <x-input-label for="purchase_order_id" value="Referensi Purchase Order (Opsional)" />
                    <select id="purchase_order_id" name="purchase_order_id" x-model="poId" @change="onPoChange()"
                            class="mt-1.5 block w-full rounded-input border-line bg-white text-body shadow-sm focus:border-primary focus:ring-primary">
                        <option value="">Penerimaan Mandiri / Langsung (Tanpa PO)</option>
                        @foreach ($purchaseOrders as $po)
                            <option value="{{ $po->id }}">
                                {{ $po->order_number }} — {{ $po->vendor?->name ?? 'Supplier' }} ({{ $po->status->label() }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label for="supplier_id" value="Supplier (Opsional untuk Langsung)" />
                    <select id="supplier_id" name="supplier_id" x-model="supplierId"
                            :class="poId ? 'bg-slate-50' : 'bg-white'"
                            class="mt-1.5 block w-full rounded-input border-line text-body shadow-sm focus:border-primary focus:ring-primary">
                        <option value="">-- Tanpa Supplier / Pembelian Langsung --</option>
                        @foreach ($suppliers as $sup)
                            <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                        @endforeach
                    </select>
                    <p x-show="poId" class="mt-1 text-xs text-muted">Otomatis mengikuti vendor dari Purchase Order terpilih.</p>
                </div>

                <div>
                    <x-input-label for="receipt_date" value="Tanggal Penerimaan *" />
                    <x-text-input id="receipt_date" name="receipt_date" type="date"
                                  :value="old('receipt_date', $receiptDate ?? now()->format('Y-m-d'))"
                                  required class="mt-1.5 block w-full" />
                </div>

                <div class="md:col-span-2 lg:col-span-3">
                    <x-input-label for="notes" value="Catatan Umum / Surat Jalan / Alasan Kelebihan PO (Opsional)" />
                    <x-textarea id="notes" name="notes" rows="2" class="mt-1.5 block w-full"
                                placeholder="Contoh: Barang dikirim via kurir pagi, kemasan lengkap sesuai nota...">{{ old('notes', $receipt?->notes ?? '') }}</x-textarea>
                </div>
            </div>
        </x-card>

        <x-card>
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-display text-h3 text-ink">Rincian Bahan Diterima</h2>
                    <p class="text-small text-muted">Pisahkan jumlah kondisi Baik (menambah stok saat dikonfirmasi) dan Rusak/Ditolak (tidak menambah stok).</p>
                </div>
                <x-button type="button" variant="outline" @click="addRow()">
                    <x-icon name="plus" class="h-4 w-4" />
                    Tambah Baris Bahan
                </x-button>
            </div>

            <div class="space-y-4">
                <template x-for="(item, index) in items" :key="index">
                    <div class="rounded-input border border-line bg-slate-50/70 p-4">
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
                            <div class="md:col-span-4">
                                <label :for="'item_ing_' + index" class="block text-xs font-semibold text-ink">Bahan Baku *</label>
                                <select :id="'item_ing_' + index" :name="'items[' + index + '][ingredient_id]'"
                                        x-model="item.ingredient_id" @change="onIngredientChange(index)" required
                                        class="mt-1 block w-full rounded-input border-line bg-white text-small shadow-sm focus:border-primary focus:ring-primary">
                                    <option value="">-- Pilih Bahan Baku --</option>
                                    @foreach ($activeIngredients as $ing)
                                        <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label :for="'item_good_' + index" class="block text-xs font-semibold text-success-text">Jumlah Baik</label>
                                <input :id="'item_good_' + index" type="number" step="0.001" min="0"
                                       :name="'items[' + index + '][good_quantity]'" x-model="item.good_quantity"
                                       class="mt-1 block w-full rounded-input border-line bg-white text-small tabular-nums shadow-sm focus:border-primary focus:ring-primary">
                            </div>

                            <div class="md:col-span-2">
                                <label :for="'item_bad_' + index" class="block text-xs font-semibold text-danger-text">Jumlah Rusak</label>
                                <input :id="'item_bad_' + index" type="number" step="0.001" min="0"
                                       :name="'items[' + index + '][damaged_quantity]'" x-model="item.damaged_quantity"
                                       class="mt-1 block w-full rounded-input border-line bg-white text-small tabular-nums shadow-sm focus:border-primary focus:ring-primary">
                            </div>

                            <div class="md:col-span-2">
                                <label :for="'item_cond_' + index" class="block text-xs font-semibold text-muted">Jenis Kendala</label>
                                <select :id="'item_cond_' + index" :name="'items[' + index + '][damaged_condition]'"
                                        x-model="item.damaged_condition"
                                        class="mt-1 block w-full rounded-input border-line bg-white text-small shadow-sm focus:border-primary focus:ring-primary">
                                    @foreach ($nonGoodConditions as $cond)
                                        <option value="{{ $cond->value }}">{{ $cond->label() }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label :for="'item_unit_' + index" class="block text-xs font-semibold text-muted">Satuan</label>
                                <input :id="'item_unit_' + index" type="text"
                                       :name="'items[' + index + '][unit]'" x-model="item.unit"
                                       placeholder="kg / L / pcs"
                                       class="mt-1 block w-full rounded-input border-line bg-white text-small shadow-sm focus:border-primary focus:ring-primary">
                            </div>

                            <div class="md:col-span-4">
                                <label :for="'item_price_' + index" class="block text-xs font-medium text-muted">Harga Satuan (Rp) — Opsional</label>
                                <input :id="'item_price_' + index" type="number" step="0.01" min="0"
                                       :name="'items[' + index + '][unit_price]'" x-model="item.unit_price"
                                       placeholder="Contoh: 15000"
                                       class="mt-1 block w-full rounded-input border-line bg-white text-small tabular-nums shadow-sm focus:border-primary focus:ring-primary">
                            </div>

                            <div class="md:col-span-6">
                                <label :for="'item_note_' + index" class="block text-xs font-medium text-muted">Catatan Baris (Opsional)</label>
                                <input :id="'item_note_' + index" type="text"
                                       :name="'items[' + index + '][notes]'" x-model="item.notes"
                                       placeholder="Misal: 1 karung sedikit basah di bagian sudut"
                                       class="mt-1 block w-full rounded-input border-line bg-white text-small shadow-sm focus:border-primary focus:ring-primary">
                            </div>

                            <div class="flex items-end justify-end md:col-span-2">
                                <button type="button" @click="removeRow(index)" x-show="items.length > 1"
                                        class="inline-flex h-9 items-center gap-1 rounded-input border border-danger-text/30 bg-white px-3 text-xs font-medium text-danger-text transition hover:bg-danger-bg">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                <a href="{{ $receipt ? route('material-receipts.show', $receipt) : route('material-receipts.index') }}"
                   class="inline-flex items-center rounded-input border border-line bg-white px-4 py-2.5 text-body font-medium text-ink transition hover:bg-slate-50">
                    Batal
                </a>
                <x-button type="submit">{{ $submitLabel }}</x-button>
            </div>
        </x-card>
    </form>
</div>
