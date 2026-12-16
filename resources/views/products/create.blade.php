<x-app-layout>
    @php
    view()->share('resolvedPageTitle', 'Tambah Menu & Gizi');
    $isProduksi = auth()->user()->role?->value === 'produksi';
    $inputClass = 'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink placeholder:text-muted focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';
    $hasIngredients = ($availableIngredients ?? collect())->isNotEmpty();

    $nutrients = [
    ['name' => 'calories', 'model' => 'calories', 'label' => 'Energi Kalori', 'hint' => 'Total energi per porsi', 'unit' => 'kkal', 'required' => true],
    ['name' => 'protein', 'model' => 'protein', 'label' => 'Protein', 'hint' => 'Kandungan protein', 'unit' => 'g', 'required' => true],
    ['name' => 'fat', 'model' => 'fat', 'label' => 'Lemak Total', 'hint' => 'Lemak sehat & jenuh', 'unit' => 'g', 'required' => true],
    ['name' => 'carbohydrates', 'model' => 'carbs', 'label' => 'Karbohidrat', 'hint' => 'Karbohidrat gizi', 'unit' => 'g', 'required' => true],
    ['name' => 'dietary_fiber', 'model' => 'fiber', 'label' => 'Serat Pangan', 'hint' => 'Serat sayur & buah', 'unit' => 'g', 'required' => false],
    ];

    $oldRecipeItems = old('items', $hasIngredients ? [['ingredient_id' => '', 'quantity_per_unit' => '', 'unit' => '']] : []);
    @endphp

    {{-- Header: breadcrumb + judul, tombol di kanan --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <nav class="flex items-center gap-2 text-small font-medium" aria-label="Breadcrumb">
                <a href="{{ route('products.index') }}" class="text-muted transition hover:text-primary">Daftar Menu</a>
                <svg class="h-3.5 w-3.5 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
                <span class="text-primary">Tambah Menu Baru</span>
            </nav>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold text-ink">Tambah Menu Katering Baru</h1>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('products.index') }}"
                class="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali ke Daftar
            </a>
        </div>
    </div>

    <div class="space-y-6" x-data="productForm({
        sellingPrice: {{ old('selling_price', 0) }},
        calories: {{ old('calories', 0) }},
        protein: {{ old('protein', 0) }},
        fat: {{ old('fat', 0) }},
        carbs: {{ old('carbohydrates', 0) }},
        fiber: {{ old('dietary_fiber', 0) }},
        availableIngredients: @js($availableIngredients ?? []),
        initialItems: @js($oldRecipeItems)
    })">

        <!-- Peringatan jika belum ada master bahan baku aktif -->
        @if (!$hasIngredients)
        <div class="rounded-input border border-amber-300 bg-amber-50 p-4 text-body text-amber-900" role="alert">
            <p class="font-semibold">Belum Ada Bahan Baku Aktif</p>
            <p class="mt-1 text-small">
                Menu baru tidak dapat dibuat karena belum ada bahan baku aktif yang terdaftar di sistem. Silakan minta petugas Gudang atau Admin untuk menambahkan Master Bahan Baku terlebih dahulu sebelum membuat menu.
            </p>
        </div>
        @endif

        <!-- Alert Validasi -->
        @if ($errors->any())
        <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
            <p class="mb-2 font-semibold">Terdapat kesalahan pada formulir:</p>
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <form method="POST" action="{{ route('products.store') }}" class="space-y-6">
            @csrf

            <!-- Bagian 1: Informasi Menu -->
            <x-card class="w-full sm:p-8">
                <div class="border-b border-line pb-4">
                    <h2 class="text-lg font-semibold text-ink">Informasi Menu Masakan</h2>
                    <p class="mt-0.5 text-small text-muted">Identitas hidangan sehat yang akan ditawarkan kepada pelanggan katering.</p>
                </div>

                <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                    <!-- Nama -->
                    <div class="md:col-span-2">
                        <x-input-label for="name">Nama Menu Masakan <span class="text-danger-text">*</span></x-input-label>
                        <x-text-input type="text" name="name" id="name" :value="old('name')" required placeholder="Contoh: Nasi Merah Dada Ayam Panggang Rosemary" class="mt-1.5 block w-full" />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <!-- Satuan -->
                    <div>
                        <x-input-label for="unit">Satuan Porsi <span class="text-danger-text">*</span></x-input-label>
                        <x-text-input type="text" name="unit" id="unit" :value="old('unit', 'porsi')" required placeholder="Contoh: porsi, box, paket" class="mt-1.5 block w-full" />
                        <x-input-error :messages="$errors->get('unit')" class="mt-1" />
                    </div>

                    <!-- Harga -->
                    <div>
                        <x-input-label for="selling_price">Harga Jual per Porsi <span class="text-danger-text">*</span></x-input-label>
                        <div class="relative mt-1.5">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-small font-medium text-muted">Rp</span>
                            <input type="number" step="100" min="0" name="selling_price" id="selling_price"
                                x-model="sellingPrice"
                                @focus="handleNumberFocus('sellingPrice')"
                                @input="handleNumberInput('sellingPrice')"
                                @blur="handleNumberBlur('sellingPrice')"
                                class="{{ $inputClass }} pl-10" required>
                        </div>
                        <x-input-error :messages="$errors->get('selling_price')" class="mt-1" />
                    </div>

                    <!-- Deskripsi -->
                    <div class="md:col-span-2">
                        <x-input-label for="description" value="Deskripsi Menu & Saran Penyajian" />
                        <x-textarea name="description" id="description" rows="3" placeholder="Tuliskan catatan rasa, bahan utama, atau saran penyajian..." class="mt-1.5 block w-full">{{ old('description') }}</x-textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>

                    <!-- Status Aktif -->
                    <div class="md:col-span-2">
                        <input type="hidden" name="is_active" value="0">
                        <label class="inline-flex cursor-pointer items-center">
                            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-muted/50 text-primary focus:ring-primary/20" {{ old('is_active', true) ? 'checked' : '' }}>
                            <span class="ms-2 text-body font-medium text-ink">Menu Aktif Ditawarkan</span>
                        </label>
                        <p class="mt-1 text-small text-muted">Menu yang aktif dapat dipilih saat pembuatan pesanan katering dan jadwal masak.</p>
                        <x-input-error :messages="$errors->get('is_active')" class="mt-1" />
                    </div>
                </div>
            </x-card>

            <!-- Bagian 2: Komposisi Bahan Baku (Wajib Minimal 1 Bahan) -->
            <x-card class="w-full sm:p-8">
                <div class="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-ink">Komposisi Bahan Baku per Porsi <span class="text-danger-text">*</span></h2>
                        <p class="mt-0.5 text-small text-muted">Wajib minimal 1 bahan baku. Estimasi HPP bahan dan profil gizi otomatis dihitung dari komposisi ini.</p>
                    </div>
                    <div class="self-start rounded-full bg-primary/10 px-3 py-1 text-small font-medium text-primary sm:self-center">
                        Total: <span x-text="validItemCount()">0</span> bahan terisi
                    </div>
                </div>

                @if ($hasIngredients)
                <!-- Ringkasan Kalkulasi Komposisi Menu -->
                <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="rounded-input border border-line bg-primary/5 p-4">
                        <dt class="text-label uppercase text-muted">Estimasi HPP Bahan / Porsi</dt>
                        <dd class="mt-1 text-lg font-bold text-primary" x-text="formatRupiah(totalHpp())">Rp 0</dd>
                        <dd class="mt-0.5 text-xs text-muted">Otomatis dari takaran &times; harga satuan bahan</dd>
                    </div>
                    <div class="rounded-input border border-line bg-primary/5 p-4">
                        <dt class="text-label uppercase text-muted">Estimasi Margin Kotor</dt>
                        <dd class="mt-1 text-lg font-bold" :class="Number(sellingPrice || 0) <= 0 ? 'text-muted' : (marginAmount() >= 0 ? 'text-emerald-700' : 'text-danger-text')"
                            x-text="Number(sellingPrice || 0) <= 0 ? 'Isi harga jual dulu' : `${formatRupiah(marginAmount())} (${marginPercent()}%)`">-</dd>
                        <dd class="mt-0.5 text-xs text-muted">Harga jual dikurangi HPP bahan</dd>
                    </div>
                    <div class="rounded-input border border-line bg-primary/5 p-4">
                        <dt class="text-label uppercase text-muted">Kalkulasi Gizi dari Bahan</dt>
                        <dd class="mt-1 text-small font-semibold text-ink">
                            <span x-text="recipeNutrition().calories">0</span> kkal &middot;
                            P <span x-text="recipeNutrition().protein">0</span>g &middot;
                            L <span x-text="recipeNutrition().fat">0</span>g &middot;
                            K <span x-text="recipeNutrition().carbs">0</span>g
                        </dd>
                        <button type="button" @click="applyNutritionFromRecipe()"
                            class="mt-1.5 inline-flex items-center text-xs font-semibold text-primary hover:underline">
                            Terapkan ke Kolom Nilai Gizi &darr;
                        </button>
                    </div>
                </dl>

                <div x-show="Number(sellingPrice || 0) > 0 && totalHpp() > Number(sellingPrice || 0)" x-cloak
                     class="mt-4 rounded-input border border-danger-text/25 bg-danger-bg px-4 py-3 text-small font-medium text-danger-text" role="alert">
                    Peringatan: Estimasi HPP bahan (<strong x-text="formatRupiah(totalHpp())"></strong>) melebihi harga jual (<strong x-text="formatRupiah(sellingPrice)"></strong>).
                </div>

                <!-- Tabel Input Bahan -->
                <div class="mt-5 overflow-x-auto rounded-input border border-line">
                    <table class="min-w-full text-body">
                        <thead class="bg-primary/5">
                            <tr>
                                <th class="px-4 py-3 text-left text-label uppercase text-muted">Bahan Baku</th>
                                <th class="px-4 py-3 text-left text-label uppercase text-muted w-36">Takaran / Porsi</th>
                                <th class="px-4 py-3 text-left text-label uppercase text-muted w-32">Satuan</th>
                                <th class="px-4 py-3 text-right text-label uppercase text-muted w-40">Estimasi Biaya</th>
                                <th class="px-4 py-3 text-right text-label uppercase text-muted w-16">Hapus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-white">
                            <template x-for="(item, index) in items" :key="index">
                                <tr>
                                    <td class="px-4 py-3">
                                        <select :name="`items[${index}][ingredient_id]`" x-model="item.ingredient_id" @change="onIngredientChange(index)" required class="{{ $inputClass }}">
                                            <option value="">-- Pilih Bahan Baku --</option>
                                            <template x-for="ing in availableIngredients" :key="ing.id">
                                                <option :value="String(ing.id)" x-text="`${ing.name} (${ing.unit})`" :selected="String(item.ingredient_id) === String(ing.id)"></option>
                                            </template>
                                        </select>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="number" step="0.001" min="0.001" :name="`items[${index}][quantity_per_unit]`"
                                            x-model="item.quantity_per_unit" required placeholder="0.15"
                                            class="{{ $inputClass }} text-right tabular-nums">
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text" :name="`items[${index}][unit]`" x-model="item.unit" required placeholder="kg / g / ml"
                                            class="{{ $inputClass }}">
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono text-small">
                                        <div class="font-medium text-ink" x-text="formatRupiah(rowCost(item))">Rp 0</div>
                                        <div class="text-xs text-muted" x-show="ingredientUnitCost(item.ingredient_id) > 0"
                                            x-text="`${formatRupiah(ingredientUnitCost(item.ingredient_id))} / ${ingredientUnit(item.ingredient_id)}`"></div>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <button type="button" @click="removeItem(index)" :disabled="items.length <= 1"
                                            class="rounded-md px-2 py-1 text-small font-medium text-danger-text transition hover:bg-danger-bg disabled:cursor-not-allowed disabled:opacity-40">
                                            Hapus
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <button type="button" @click="addItem()"
                        class="inline-flex items-center gap-1.5 rounded-input border border-primary/30 bg-primary/5 px-4 py-2 text-small font-semibold text-primary transition hover:bg-primary/10">
                        + Tambah Bahan Baku
                    </button>
                    <p class="text-xs text-muted">Tips: Satuan takaran mendukung konversi otomatis (mis. stok <code>kg</code> bisa ditakar dalam <code>g</code>, <code>liter</code> dalam <code>ml</code>).</p>
                </div>
                <x-input-error :messages="$errors->get('items')" class="mt-2" />
                @else
                <div class="mt-5 rounded-input border border-dashed border-amber-300 bg-amber-50/60 px-6 py-8 text-center text-small text-amber-900">
                    Tidak ada bahan baku aktif yang bisa dipilih. Tambahkan Master Bahan Baku terlebih dahulu di modul Gudang.
                </div>
                @endif
            </x-card>

            <!-- Bagian 3: Kandungan Gizi -->
            <x-card class="w-full sm:p-8">
                <div class="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-ink">Kandungan Gizi per Porsi</h2>
                        <p class="mt-0.5 text-small text-muted">Informasi takaran gizi untuk 1 satuan porsi hidangan (dikelola oleh Staff Produksi / Ahli Gizi).</p>
                    </div>
                    <div class="self-start rounded-full bg-primary/10 px-3 py-1 text-small font-medium text-primary sm:self-center">
                        Total Makronutrisi: <span x-text="totalMacros()">0</span> g
                    </div>
                </div>

                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($nutrients as $n)
                    <div class="min-w-0 rounded-input border border-line bg-primary/5 p-4">
                        <label for="{{ $n['name'] }}" class="block text-label uppercase text-muted">
                            {{ $n['label'] }} @if ($isProduksi && $n['required'])<span class="text-danger-text">*</span>@endif
                        </label>
                        <p class="mt-0.5 text-small text-muted">{{ $n['hint'] }}</p>
                        <div class="mt-3 flex items-center gap-2">
                            <input type="number" step="0.1" min="0" name="{{ $n['name'] }}" id="{{ $n['name'] }}"
                                x-model="{{ $n['model'] }}"
                                @focus="handleNumberFocus('{{ $n['model'] }}')"
                                @input="handleNumberInput('{{ $n['model'] }}')"
                                @blur="handleNumberBlur('{{ $n['model'] }}')"
                                class="{{ $inputClass }} min-w-0 text-right font-medium tabular-nums"
                                @if ($isProduksi && $n['required']) required @endif>
                            <span class="shrink-0 text-small font-medium text-muted">{{ $n['unit'] }}</span>
                        </div>
                        <x-input-error :messages="$errors->get($n['name'])" class="mt-1" />
                    </div>
                    @endforeach
                </div>
            </x-card>

            <!-- Tombol Aksi -->
            <div class="flex items-center justify-end gap-3">
                <x-button variant="outline" :href="route('products.index')">Batal</x-button>
                @if ($hasIngredients)
                <x-button type="submit">Simpan Menu Baru</x-button>
                @else
                <button type="button" disabled
                    class="inline-flex cursor-not-allowed items-center rounded-input bg-slate-200 px-5 py-2.5 text-small font-semibold text-slate-500">
                    Simpan Menu Baru (Bahan Baku Belum Tersedia)
                </button>
                @endif
            </div>
        </form>
    </div>

    {{-- Script Helper Form Angka & Kalkulasi Komposisi Menu --}}
    <script>
        function productForm(initData) {
            return {
                sellingPrice: initData.sellingPrice ?? 0,
                calories: initData.calories ?? 0,
                protein: initData.protein ?? 0,
                fat: initData.fat ?? 0,
                carbs: initData.carbs ?? 0,
                fiber: initData.fiber ?? 0,
                availableIngredients: initData.availableIngredients ?? [],
                items: (initData.initialItems && initData.initialItems.length > 0)
                    ? initData.initialItems.map(i => ({
                        ingredient_id: i.ingredient_id ? String(i.ingredient_id) : '',
                        quantity_per_unit: i.quantity_per_unit ?? '',
                        unit: i.unit ?? ''
                    }))
                    : [],

                findIngredient(id) {
                    return this.availableIngredients.find(i => String(i.id) === String(id)) || null;
                },

                addItem() {
                    this.items.push({ ingredient_id: '', quantity_per_unit: '', unit: '' });
                },

                removeItem(index) {
                    if (this.items.length > 1) {
                        this.items.splice(index, 1);
                    }
                },

                onIngredientChange(index) {
                    const ing = this.findIngredient(this.items[index].ingredient_id);
                    if (ing) {
                        this.items[index].unit = ing.unit || '';
                    }
                },

                validItemCount() {
                    return this.items.filter(i => i.ingredient_id && parseFloat(i.quantity_per_unit || 0) > 0).length;
                },

                convertFactor(fromUnit, toUnit) {
                    const f = String(fromUnit || '').trim().toLowerCase();
                    const t = String(toUnit || '').trim().toLowerCase();
                    if (!f || !t || f === t) return 1;
                    const groups = [
                        { mg: 0.001, g: 1, gr: 1, gram: 1, ons: 100, kg: 1000, kilogram: 1000 },
                        { ml: 1, cc: 1, l: 1000, liter: 1000, ltr: 1000 },
                    ];
                    for (const grp of groups) {
                        if (f in grp && t in grp) {
                            return grp[f] / grp[t];
                        }
                    }
                    return 1;
                },

                ingredientUnit(id) {
                    return this.findIngredient(id)?.unit || '';
                },

                ingredientUnitCost(id) {
                    return Number(this.findIngredient(id)?.unit_cost || 0);
                },

                rowCost(item) {
                    const ing = this.findIngredient(item.ingredient_id);
                    if (!ing) return 0;
                    const qty = parseFloat(item.quantity_per_unit || 0);
                    if (qty <= 0) return 0;
                    const convertedQty = qty * this.convertFactor(item.unit || ing.unit, ing.unit);
                    return convertedQty * Number(ing.unit_cost || 0);
                },

                totalHpp() {
                    return this.items.reduce((sum, item) => sum + this.rowCost(item), 0);
                },

                marginAmount() {
                    return Number(this.sellingPrice || 0) - this.totalHpp();
                },

                marginPercent() {
                    const sp = Number(this.sellingPrice || 0);
                    if (sp <= 0) return '0.0';
                    return ((this.marginAmount() / sp) * 100).toFixed(1);
                },

                recipeNutrition() {
                    let calories = 0, protein = 0, fat = 0, carbs = 0;
                    for (const item of this.items) {
                        const ing = this.findIngredient(item.ingredient_id);
                        const qty = parseFloat(item.quantity_per_unit || 0);
                        if (!ing || qty <= 0) continue;
                        const factor = qty * this.convertFactor(item.unit || ing.unit, ing.unit);
                        calories += factor * Number(ing.calories || 0);
                        protein += factor * Number(ing.protein || 0);
                        fat += factor * Number(ing.fat || 0);
                        carbs += factor * Number(ing.carbohydrates || 0);
                    }
                    return {
                        calories: calories.toFixed(1),
                        protein: protein.toFixed(1),
                        fat: fat.toFixed(1),
                        carbs: carbs.toFixed(1),
                    };
                },

                applyNutritionFromRecipe() {
                    const n = this.recipeNutrition();
                    this.calories = parseFloat(n.calories);
                    this.protein = parseFloat(n.protein);
                    this.fat = parseFloat(n.fat);
                    this.carbs = parseFloat(n.carbs);
                },

                formatRupiah(val) {
                    return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
                },

                totalMacros() {
                    return (parseFloat(this.protein || 0) + parseFloat(this.fat || 0) + parseFloat(this.carbs || 0)).toFixed(1);
                },

                handleNumberFocus(field) {
                    if (this[field] === 0 || this[field] === '0') {
                        this[field] = '';
                    }
                },

                handleNumberInput(field) {
                    if (this[field] !== null && this[field] !== undefined) {
                        let str = this[field].toString();
                        if (/^0+[1-9]/.test(str)) {
                            this[field] = str.replace(/^0+(?=\d)/, '');
                        }
                    }
                },

                handleNumberBlur(field) {
                    if (this[field] === '' || this[field] === null || this[field] === undefined) {
                        this[field] = 0;
                    }
                }
            };
        }
    </script>
</x-app-layout>
