<x-app-layout>
    <x-page-header eyebrow="Master Data" :title="__('Master Data Supplier')">
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                @if (! auth()->user()->isDemo())
                <a href="{{ route('export.data', ['module' => 'suppliers', 'format' => 'excel', 'search' => request('search')]) }}"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                    title="Ekspor format Excel / Spreadsheet">
                    <x-icon name="file" class="h-4 w-4 text-success-text" />
                    <span>Excel</span>
                </a>
                <a href="{{ route('export.data', ['module' => 'suppliers', 'format' => 'pdf', 'search' => request('search')]) }}"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                    title="Cetak Laporan / Simpan PDF">
                    <x-icon name="printer" class="h-4 w-4 text-primary" />
                    <span>PDF</span>
                </a>
                @endif
                @if (auth()->user()->isAdmin() && ! auth()->user()->isDemo())
                <x-button :href="route('suppliers.create')">
                    <x-icon name="plus" class="h-4 w-4" />
                    Tambah Supplier Baru
                </x-button>
                @endif
            </div>
        </x-slot>
    </x-page-header>

    <div class="space-y-6">

        <x-flash-alert />

        @if ($errors->any())
        <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Filter & Search Bar -->
        @php
        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? '';
        $total = method_exists($suppliers, 'total') ? $suppliers->total() : null;
        $tabLink = fn ($s) => route('suppliers.index', array_filter(['search' => $search, 'status' => $s]));
        $tabs = [
        ['label' => 'Semua', 'href' => $tabLink(''), 'active' => $status === ''],
        ['label' => 'Aktif', 'href' => $tabLink('active'), 'active' => $status === 'active'],
        ['label' => 'Nonaktif', 'href' => $tabLink('inactive'), 'active' => $status === 'inactive'],
        ];
        foreach ($tabs as $i => $tab) {
        if ($tab['active'] && $total !== null) {
        $tabs[$i]['count'] = $total;
        }
        }
        @endphp
        <x-filter-bar :action="route('suppliers.index')" :search="$search"
            placeholder="Cari nama vendor, nomor telepon, atau alamat..."
            :tabs="$tabs" :hidden="['status' => $status]">
            @if ($search !== '' || $status !== '')
            <a href="{{ route('suppliers.index') }}" class="text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
            @endif
        </x-filter-bar>

        <!-- Suppliers Table -->
        <x-card :padding="false" class="overflow-hidden">
            <div tabindex="0" role="region" aria-label="Daftar data supplier" class="table-region">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Nama Supplier / Vendor</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Kontak</th>
                            <th scope="col" class="hidden px-3 py-3 text-left text-label uppercase text-muted xl:table-cell">Alamat</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Status</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($suppliers as $item)
                        <tr class="transition hover:bg-primary/5">
                            <!-- Nama & Catatan -->
                            <td class="px-3 py-3">
                                <div class="max-w-[10.5rem] truncate font-medium text-ink" title="{{ $item->name }}">{{ $item->name }}</div>
                                @if ($item->notes)
                                <div class="mt-0.5 max-w-[10.5rem] truncate text-xs text-muted" title="{{ $item->notes }}">{{ $item->notes }}</div>
                                @endif
                            </td>

                            <!-- Kontak -->
                            <td class="whitespace-nowrap px-3 py-3">
                                <div class="text-xs font-medium text-ink">{{ $item->phone ?: '-' }}</div>
                                <div class="max-w-[9.5rem] truncate text-xs text-muted" title="{{ $item->email ?: '-' }}">{{ $item->email ?: '-' }}</div>
                            </td>

                            <!-- Alamat (tampil di layar lebar agar tombol aksi tidak kepotong di 1024px) -->
                            <td class="hidden px-3 py-3 xl:table-cell">
                                <div class="max-w-[10rem] truncate text-xs text-muted" title="{{ $item->address }}">
                                    {{ $item->address ?: '-' }}
                                </div>
                            </td>

                            <!-- Status -->
                            <td class="whitespace-nowrap px-3 py-3">
                                @if ($item->isActive())
                                <x-badge variant="success"><span class="h-1.5 w-1.5 rounded-full bg-success-text"></span> Aktif</x-badge>
                                @else
                                <x-badge variant="neutral"><span class="h-1.5 w-1.5 rounded-full bg-muted"></span> Nonaktif</x-badge>
                                @endif
                            </td>

                            <!-- Aksi (tombol pill nyaman sentuh) -->
                            <td class="whitespace-nowrap px-3 py-3 text-right text-xs font-medium">
                                <div class="flex items-center justify-end gap-1.5">
                                    <!-- Detail (Admin, Gudang, Owner) -->
                                    <a href="{{ route('suppliers.show', $item) }}"
                                       class="inline-flex items-center rounded-full border border-line bg-white px-2.5 py-1 text-xs font-medium text-ink shadow-sm transition hover:border-primary hover:text-primary">
                                        Detail
                                    </a>

                                    @if (auth()->user()->isAdmin() && ! auth()->user()->isDemo())
                                    <!-- Edit -->
                                    <a href="{{ route('suppliers.edit', $item) }}"
                                       class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary shadow-sm transition hover:bg-primary/20">
                                        Edit
                                    </a>

                                    <!-- Toggle Status (BR-02: Soft Toggle) -->
                                    @php
                                    $confirmData = [
                                    'formId' => 'toggle-supplier-' . $item->getKey(),
                                    'tone' => $item->isActive() ? 'danger' : 'primary',
                                    'eyebrow' => 'Ubah status supplier',
                                    'title' => $item->isActive() ? 'Nonaktifkan supplier ini?' : 'Aktifkan supplier ini?',
                                    'subjectLabel' => 'Supplier',
                                    'subject' => $item->name,
                                    'message' => 'Apakah Anda yakin ingin mengubah status supplier ini?',
                                    'detail' => 'Data dan riwayat supplier tidak dihapus.',
                                    'confirmLabel' => $item->isActive() ? 'Ya, Nonaktifkan Supplier' : 'Ya, Aktifkan Supplier',
                                    ];
                                    @endphp
                                    <form id="toggle-supplier-{{ $item->getKey() }}" method="POST" action="{{ route('suppliers.toggle-status', $item) }}" class="inline-block">
                                        @csrf
                                        @method('PATCH')
                                        <button type="button" @click="$dispatch('open-confirm', @js($confirmData))"
                                            class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium shadow-sm transition {{ $item->isActive() ? 'border-danger-text/20 bg-danger-bg/50 text-danger-text hover:bg-danger-bg' : 'border-success-text/20 bg-success-bg/50 text-success-text hover:bg-success-bg' }}">
                                            {{ $item->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-muted">
                                <div class="flex flex-col items-center justify-center">
                                    <x-icon name="truck" class="mb-3 h-10 w-10 text-muted/50" />
                                    <p class="font-medium text-ink">Tidak ada data supplier yang ditemukan.</p>
                                    <p class="mt-1 text-small text-muted">Coba sesuaikan kata kunci pencarian Anda.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if ($suppliers->hasPages())
            <div class="border-t border-line bg-primary/5 px-6 py-4">
                {{ $suppliers->links() }}
            </div>
            @endif
        </x-card>

    </div>
</x-app-layout>