<x-app-layout>
    @php
        view()->share('resolvedPageTitle', 'Buat Rencana Produksi');
        $inputClass = 'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink placeholder:text-muted focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';
        $readonlyClass = 'block w-full rounded-input border border-line bg-slate-50 px-3 py-2.5 text-body text-slate-600 cursor-not-allowed';
        $labelClass = 'mb-1.5 block text-label uppercase text-muted';
    @endphp

    {{-- Header --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <nav class="flex items-center gap-2 text-small font-medium" aria-label="Breadcrumb">
                <a href="{{ route('production-plans.index') }}" class="text-muted transition hover:text-primary">Rencana Produksi</a>
                <svg class="h-3.5 w-3.5 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
                <span class="text-primary">Buat Rencana Baru</span>
            </nav>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold text-ink">Susun Rencana Produksi &amp; Jadwal Masak</h1>
            </div>
            <p class="mt-1 text-small text-muted">Pilih pesanan katering terkonfirmasi. Tanggal masak, menu, dan target porsi terkunci otomatis mengikuti pesanan.</p>
        </div>

        <a href="{{ route('production-plans.index') }}"
            class="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali ke Daftar
        </a>
    </div>

    <div class="space-y-6">

        @if ($errors->any())
        <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
            <p class="mb-2 font-semibold">Mohon periksa kembali input Anda:</p>
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        @if ($availableOrders->isEmpty())
        <div class="rounded-input border border-amber-200 bg-amber-50 p-4 text-body text-amber-800" role="alert">
            <p class="font-semibold">Belum ada pesanan katering terkonfirmasi yang menunggu rencana produksi.</p>
            <p class="mt-1 text-small">Pastikan Admin sudah mencatat dan mengonfirmasi pesanan katering, atau periksa daftar rencana produksi yang sudah ada.</p>
        </div>
        @endif

        <form method="POST" action="{{ route('production-plans.store') }}"
              novalidate
              x-data="productionPlanForm({
                  availableOrders: @js($availableOrders ?? []),
                  selectedOrderId: @js(old('catering_order_id', $selectedOrderId ?? '')),
                  defaultDate: @js(old('production_date', $defaultProductionDate ?? $today)),
                  oldNotesByProduct: @js(collect(old('items', []))->pluck('notes', 'product_id')->all())
              })"
              class="space-y-6">
            @csrf

            <!-- Bagian 1 -->
            <x-card class="w-full sm:p-8">
                <div class="border-b border-line pb-4">
                    <h2 class="text-lg font-semibold text-ink">Informasi Pesanan &amp; Jadwal Pelaksanaan</h2>
                    <p class="mt-0.5 text-small text-muted">Rencana produksi wajib terhubung ke pesanan katering berstatus Dikonfirmasi yang belum memiliki rencana aktif.</p>
                </div>

                <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="catering_order_id" class="{{ $labelClass }}">Pesanan Catering <span class="text-danger-text">*</span></label>
                        <select name="catering_order_id" id="catering_order_id" x-model="cateringOrderId" @change="onOrderSelect()" required class="{{ $inputClass }}">
                            <option value="">-- Pilih Pesanan Catering Terkonfirmasi --</option>
                            <template x-for="ord in availableOrders" :key="ord.id">
                                <option :value="ord.id" :selected="cateringOrderId == ord.id"
                                    x-text="ord.order_number + ' — ' + ord.customer_name + ' (Acara: ' + ord.delivery_date_label + ' · ' + ord.total_portions + ' porsi)'"></option>
                            </template>
                        </select>
                        <p class="mt-1 text-small text-muted">Hanya pesanan berstatus Dikonfirmasi dan belum memiliki rencana aktif yang dapat dipilih.</p>
                        @error('catering_order_id')
                        <p class="mt-1 text-small text-danger-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="plan_date" class="{{ $labelClass }}">Tanggal Perencanaan <span class="text-danger-text">*</span></label>
                        <input type="date" name="plan_date" id="plan_date" value="{{ old('plan_date', $defaultPlanDate ?? $today) }}" required class="{{ $inputClass }}">
                        <p class="mt-1 text-small text-muted">Tanggal saat dokumen rencana ini dibuat.</p>
                    </div>

                    <div>
                        <label for="production_date" class="{{ $labelClass }}">Tanggal Jadwal Masak / Produksi <span class="text-danger-text">*</span></label>
                        <input type="date" name="production_date" id="production_date" x-model="productionDate" value="{{ old('production_date', $defaultProductionDate ?? $today) }}" readonly required class="{{ $readonlyClass }}">
                        <p class="mt-1 text-small text-muted">Terkunci otomatis mengikuti tanggal pesanan katering yang dipilih.</p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="notes" class="{{ $labelClass }}">Catatan Operasional / Instruksi Khusus (Opsional)</label>
                        <textarea name="notes" id="notes" rows="2"
                                  placeholder="Contoh: Shift pagi, pesanan katering kantor dinas, packing box ramah lingkungan..."
                                  class="{{ $inputClass }}">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </x-card>

            <!-- Bagian 2 -->
            <x-card class="w-full sm:p-8">
                <div class="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-ink">Daftar Menu Hidangan (Terkunci dari Pesanan)</h2>
                        <p class="mt-0.5 text-small text-muted">Menu dan jumlah porsi diambil langsung dari snapshot pesanan katering agar sinkron dengan BOM, Material Request, dan Realisasi.</p>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700 border border-blue-200/70">
                        <x-icon name="lock" class="h-3.5 w-3.5" />
                        Menu &amp; Porsi Terkunci
                    </span>
                </div>

                <div class="mt-6">
                    <template x-if="items.length === 0">
                        <div class="rounded-input border border-dashed border-line bg-slate-50 p-6 text-center text-small text-muted">
                            Pilih <strong>Pesanan Catering</strong> di atas untuk memuat daftar menu dan jumlah porsi yang terkunci.
                        </div>
                    </template>

                    <div class="space-y-4" x-show="items.length > 0">
                        <template x-for="(item, index) in items" :key="item.product_id + '-' + index">
                            <div class="rounded-input border border-line bg-primary/5 p-4">
                                <div class="mb-3 flex items-center justify-between">
                                    <span class="text-label uppercase text-muted" x-text="'Menu #' + (index + 1)"></span>
                                    <span class="text-xs font-medium text-blue-700">Dari Pesanan</span>
                                </div>

                                <input type="hidden" :name="'items[' + index + '][product_id]'" :value="item.product_id">
                                <input type="hidden" :name="'items[' + index + '][planned_quantity]'" :value="item.planned_quantity">

                                <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
                                    <div class="md:col-span-6">
                                        <div class="{{ $labelClass }}">Menu Makanan</div>
                                        <div class="{{ $readonlyClass }} font-medium text-ink" x-text="item.product_name"></div>
                                        <div class="mt-1.5">
                                            <template x-if="item.recipe_items_count > 0">
                                                <span class="text-small font-medium text-primary">
                                                    Resep bahan siap (<span x-text="item.recipe_items_count"></span> bahan)
                                                </span>
                                            </template>
                                            <template x-if="!item.recipe_items_count">
                                                <span class="text-small font-medium text-amber-700">
                                                    Resep belum diracik, kebutuhan bahan belum dapat dihitung otomatis
                                                </span>
                                            </template>
                                        </div>
                                    </div>

                                    <div class="md:col-span-3">
                                        <div class="{{ $labelClass }}">Target Porsi</div>
                                        <div class="{{ $readonlyClass }} font-semibold text-ink" x-text="item.planned_quantity + ' porsi'"></div>
                                    </div>

                                    <div class="md:col-span-3">
                                        <label :for="'plan_notes_' + index" class="{{ $labelClass }}">Catatan Khusus (Opsional)</label>
                                        <input :id="'plan_notes_' + index" type="text" :name="'items[' + index + '][notes]'" aria-label="Catatan khusus rencana produksi" x-model="item.notes"
                                               placeholder="Contoh: pisah kuah, rendah garam" class="{{ $inputClass }}">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-line pt-6">
                    <div>
                        <div class="text-label uppercase text-muted">Total Ragam Menu</div>
                        <div class="mt-1 text-body font-medium text-ink" x-text="items.length + ' menu'"></div>
                    </div>
                    <div>
                        <div class="text-label uppercase text-muted">Total Target Masak</div>
                        <div class="mt-1 text-2xl font-semibold text-primary" x-text="totalPlannedQuantity() + ' porsi'"></div>
                    </div>
                </div>
            </x-card>

            <div class="flex items-center justify-end gap-3">
                <x-button variant="outline" :href="route('production-plans.index')">Batal</x-button>
                <x-button type="submit" x-bind:disabled="!cateringOrderId || items.length === 0">Simpan Rencana Produksi</x-button>
            </div>
        </form>
    </div>

    <script>
        function productionPlanForm(config) {
            return {
                availableOrders: config.availableOrders || [],
                cateringOrderId: config.selectedOrderId || '',
                productionDate: config.defaultDate || '',
                oldNotesByProduct: config.oldNotesByProduct || {},
                items: [],
                init() {
                    if (this.cateringOrderId) {
                        this.onOrderSelect();
                    }
                },
                onOrderSelect() {
                    if (!this.cateringOrderId) {
                        this.items = [];
                        return;
                    }
                    const ord = this.availableOrders.find(o => o.id == this.cateringOrderId);
                    if (!ord) {
                        this.items = [];
                        return;
                    }
                    if (ord.delivery_date) {
                        this.productionDate = ord.delivery_date;
                        const planDateInput = document.getElementById('plan_date');
                        if (planDateInput && planDateInput.value && planDateInput.value > ord.delivery_date) {
                            planDateInput.value = ord.delivery_date;
                        }
                    }
                    if (Array.isArray(ord.items) && ord.items.length > 0) {
                        this.items = ord.items.map(it => ({
                            product_id: it.product_id,
                            product_name: it.product_name || 'Menu',
                            recipe_items_count: it.recipe_items_count || 0,
                            planned_quantity: it.planned_quantity,
                            notes: this.oldNotesByProduct[it.product_id] ?? (it.notes || '')
                        }));
                    } else {
                        this.items = [];
                    }
                },
                totalPlannedQuantity() {
                    return this.items.reduce((total, item) => {
                        const qty = parseInt(item.planned_quantity, 10);
                        return total + (isNaN(qty) ? 0 : qty);
                    }, 0);
                }
            };
        }
    </script>
</x-app-layout>
