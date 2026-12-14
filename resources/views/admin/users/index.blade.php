<x-app-layout>
    @php
    $search = $filters['search'] ?? '';
    $role = $filters['role'] ?? '';
    $status = $activeTab ?? ($filters['status'] ?? 'aktif');
    $hasFilter = $search !== '' || $role !== '' || $status !== 'aktif';
    $counts = $tabCounts ?? ['aktif' => 0, 'tidak_aktif' => 0, 'archived' => 0, 'all' => 0];

    $selectClass = 'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';
    $inputClass = 'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink placeholder:text-muted focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';

    // Tab status membawa pencarian dan peran
    $tabLink = fn ($s) => route('admin.users.index', array_filter([
    'search' => $search,
    'role' => $role,
    'status' => $s,
    ], fn ($v) => $v !== ''));

    $tabs = [
        ['label' => 'Aktif', 'value' => 'aktif', 'count' => $counts['aktif'] ?? 0],
        ['label' => 'Nonaktif', 'value' => 'tidak_aktif', 'count' => $counts['tidak_aktif'] ?? 0],
        ['label' => 'Terarsip', 'value' => 'archived', 'count' => $counts['archived'] ?? 0],
        ['label' => 'Semua', 'value' => 'all', 'count' => $counts['all'] ?? 0],
    ];
    foreach ($tabs as $i => $tab) {
        $tabs[$i]['active'] = (string) $status === (string) $tab['value'];
        $tabs[$i]['text'] = $tab['label'] . ' (' . $tab['count'] . ')';
    }
    @endphp

    <x-page-header eyebrow="Pengguna" :title="__('Kelola Data Pengguna & Hak Akses')"
        subtitle="Daftar pengguna dan pengelolaan hak akses sistem.">
        <x-slot name="actions">
            <x-button :href="route('admin.users.create')">
                <x-icon name="plus" class="h-4 w-4" />
                Tambah Pengguna Baru
            </x-button>
        </x-slot>
    </x-page-header>

    <div class="space-y-6" x-data="{
        resetModalOpen: false,
        selectedUser: null,
        resetAction: '',
        restoreModalOpen: false,
        restoreUser: { name: '', email: '', role: '', archivedAt: '', needsNewEmail: false, action: '' },
        archiveModalOpen: false,
        archiveUser: { name: '', email: '', role: '', action: '' }
    }">

        <x-flash-alert />

        @if (session('generated_password'))
        <div class="rounded-input border border-emerald-300 bg-emerald-50 p-4 text-body text-emerald-950 space-y-2" role="status" x-data="{ copied: false }">
            <div class="font-semibold text-emerald-900">Kata Sandi Sementara Otomatis Berhasil Dibuat</div>
            <p class="text-small text-emerald-900/90">
                Pengguna: <strong>{{ session('generated_password_user') }}</strong>. Kata sandi ini hanya ditampilkan <strong>satu kali</strong> — salin dan kirimkan melalui kanal internal ke staf terkait.
            </p>
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <code class="rounded-lg border border-emerald-300 bg-white px-3 py-1.5 font-mono text-sm font-bold tracking-wider text-ink select-all">{{ session('generated_password') }}</code>
                <button type="button"
                    @click="navigator.clipboard?.writeText(@js(session('generated_password'))); copied = true; setTimeout(() => copied = false, 2000)"
                    class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-800"
                    x-text="copied ? 'Tersalin!' : 'Salin Kata Sandi'"></button>
            </div>
        </div>
        @endif

        @if ($errors->any())
        <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Filter: pencarian + peran + tab status dalam satu card -->
        <x-card>
            <form method="GET" action="{{ route('admin.users.index') }}"
                class="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-[1fr_14rem_auto]">
                <input type="hidden" name="status" value="{{ $status }}">

                <div>
                    <label for="search" class="mb-1.5 block text-label uppercase text-muted">Cari Nama / Email</label>
                    <input id="search" type="text" name="search" value="{{ $search }}"
                        placeholder="Ketik nama atau email..." class="{{ $inputClass }}">
                </div>

                <div>
                    <label for="role" class="mb-1.5 block text-label uppercase text-muted">Peran</label>
                    <select id="role" name="role" onchange="this.form.submit()" class="{{ $selectClass }}">
                        <option value="">Semua Peran</option>
                        @foreach ($roles as $roleOption)
                        <option value="{{ $roleOption->value }}" {{ $role === $roleOption->value ? 'selected' : '' }}>
                            {{ $roleOption->label() }}
                        </option>
                        @endforeach
                    </select>
                </div>

                {{-- Tab status: sejajar dengan Peran --}}
                <div>
                    <span class="mb-1.5 block text-label uppercase text-muted">Status</span>
                    <nav class="flex items-center gap-1 overflow-x-auto rounded-full bg-primary/5 p-1" aria-label="Filter status akun">
                        @foreach ($tabs as $tab)
                        <a href="{{ $tabLink($tab['value']) }}"
                            class="whitespace-nowrap rounded-full px-4 py-1.5 text-center text-small font-semibold transition {{ $tab['active'] ? 'bg-primary text-white shadow-sm' : 'text-ink hover:text-primary' }}">
                            {{ $tab['text'] }}
                        </a>
                        @endforeach
                    </nav>
                </div>

                @if ($hasFilter)
                <div class="xl:col-span-3">
                    <a href="{{ route('admin.users.index') }}"
                        class="text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
                </div>
                @endif

                {{-- Enter pada kolom pencarian tetap mengirim form --}}
                <button type="submit" class="sr-only">Cari</button>
            </form>
        </x-card>

        <!-- Tabel Pengguna -->
        <x-card :padding="false" class="overflow-hidden">
            <div tabindex="0" role="region" aria-label="Daftar data pengguna dan hak akses" class="table-region">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Pengguna</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Peran</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Status</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Terdaftar</th>
                            <th scope="col" class="px-4 py-3.5 text-right text-label uppercase text-muted">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($users as $userItem)
                        @php
                            $isArchived = $userItem->isArchived();
                            $archivedAt = $userItem->archivedAt();
                            $hasInvalidEmail = $userItem->hasInvalidArchiveEmail();
                            $googleStatus = $userItem->googleSsoStatus();
                        @endphp
                        <tr class="transition {{ $isArchived ? 'bg-slate-50/70 hover:bg-slate-100/70' : 'hover:bg-primary/5' }}">
                            <td class="px-4 py-3.5">
                                <div class="max-w-[14rem] truncate font-medium text-ink" title="{{ $userItem->name }}">{{ $userItem->name }}</div>
                                <div class="max-w-[14rem] truncate text-small text-muted" title="{{ $userItem->email }}">{{ $userItem->email }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    @if ($googleStatus['code'] === 'connected')
                                        <span class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700">
                                            {{ $googleStatus['label'] }}
                                        </span>
                                    @elseif ($googleStatus['code'] === 'ready')
                                        <span class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                            {{ $googleStatus['label'] }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full border border-line bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-muted">
                                            {{ $googleStatus['label'] }}
                                        </span>
                                    @endif

                                    @if ($hasInvalidEmail)
                                        <span class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                            Email arsip (.invalid)
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-4 py-3.5 text-ink">
                                <div>{{ $userItem->role?->label() ?? 'Tanpa Role' }}</div>
                                @if ($isArchived)
                                    <div class="text-[11px] text-muted">Peran tidak aktif selama terarsip</div>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if ($isArchived)
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-small font-medium text-amber-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Terarsip
                                    </span>
                                    @if ($archivedAt)
                                        <div class="mt-1 text-[11px] text-muted">Diarsipkan: {{ $archivedAt->format('d/m/Y') }}</div>
                                    @endif
                                @elseif ($userItem->isActive())
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                                        <span class="h-1.5 w-1.5 rounded-full bg-primary"></span> Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-small font-medium text-gray-600">
                                        <span class="h-1.5 w-1.5 rounded-full bg-gray-400"></span> Nonaktif
                                    </span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-4 py-3.5 text-small tabular-nums text-muted">{{ $userItem->created_at?->format('d/m/Y, H:i') ?? '-' }}</td>

                            <!-- Aksi (teks, bukan tombol) -->
                            <td class="whitespace-nowrap px-4 py-3.5 text-right text-small font-medium">
                                <div class="flex items-center justify-end gap-2.5">
                                    @if ($isArchived)
                                        <button type="button"
                                            @click="restoreUser = @js([
                                                'name' => $userItem->name,
                                                'email' => $userItem->email,
                                                'role' => $userItem->role?->label() ?? 'Tanpa Role',
                                                'archivedAt' => $archivedAt?->format('d/m/Y H:i') ?? '-',
                                                'needsNewEmail' => $hasInvalidEmail,
                                                'action' => route('admin.users.restore', $userItem),
                                            ]); restoreModalOpen = true"
                                            class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900 transition hover:bg-amber-100">
                                            Pulihkan
                                        </button>
                                    @else
                                        <a href="{{ route('admin.users.edit', $userItem) }}" class="text-primary transition hover:text-primary-dark">Edit</a>

                                        @if (empty($userItem->google_id))
                                        <button type="button"
                                            @click="resetModalOpen = true; selectedUser = @js($userItem->name); resetAction = @js(route('admin.users.reset-password', $userItem))"
                                            class="text-primary transition hover:text-primary-dark">Atur Ulang Sandi</button>
                                        @else
                                        <span class="cursor-not-allowed text-muted" title="Akun ini terhubung dengan Google SSO; gunakan Masuk dengan Google atau putuskan tautan Google pada halaman Edit.">Google SSO</span>
                                        @endif

                                        @if ($userItem->id !== Auth::id())
                                        @php
                                        $toggleConfirm = [
                                        'formId' => 'toggle-user-' . $userItem->getKey(),
                                        'tone' => $userItem->isActive() ? 'danger' : 'primary',
                                        'eyebrow' => 'Ubah status akun',
                                        'title' => $userItem->isActive() ? 'Nonaktifkan akun ini?' : 'Aktifkan akun ini?',
                                        'subjectLabel' => 'Pengguna',
                                        'subject' => $userItem->name,
                                        'message' => 'Apakah Anda yakin ingin mengubah status akun ini?',
                                        'detail' => '',
                                        'confirmLabel' => $userItem->isActive() ? 'Ya, Nonaktifkan Akun' : 'Ya, Aktifkan Akun',
                                        ];
                                        @endphp
                                        <form id="toggle-user-{{ $userItem->getKey() }}" method="POST" action="{{ route('admin.users.toggle-status', $userItem) }}" class="inline-block">
                                            @csrf
                                            @method('PATCH')
                                            <button type="button" @click="$dispatch('open-confirm', @js($toggleConfirm))"
                                                class="text-small font-medium transition {{ $userItem->isActive() ? 'text-danger-text hover:underline' : 'text-primary hover:text-primary-dark' }}">
                                                {{ $userItem->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>

                                        @if (! $userItem->isActive())
                                            <button type="button"
                                                @click="archiveUser = @js([
                                                    'name' => $userItem->name,
                                                    'email' => $userItem->email,
                                                    'role' => $userItem->role?->label() ?? 'Tanpa Role',
                                                    'action' => route('admin.users.archive', $userItem),
                                                ]); archiveModalOpen = true"
                                                class="text-small font-medium text-danger-text transition hover:underline">
                                                Arsipkan
                                            </button>
                                        @endif
                                        @else
                                        <span class="text-muted">(Akun Anda)</span>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-muted">
                                <p class="font-medium text-ink">Tidak ada data pengguna yang sesuai dengan kriteria pencarian.</p>
                                @if ($hasFilter)
                                <a href="{{ route('admin.users.index') }}" class="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
                                @endif
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if ($users->hasPages())
            <div class="border-t border-line bg-primary/5 px-6 py-4">
                {{ $users->links() }}
            </div>
            @endif
        </x-card>

        <!-- Modal reset password -->
        <div x-show="resetModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="modal-title" role="dialog" aria-modal="true"
            @keydown.escape.window="resetModalOpen = false">
            <div class="flex min-h-screen items-center justify-center px-4 py-8">
                <div class="fixed inset-0 bg-black/50" @click="resetModalOpen = false" aria-hidden="true"></div>

                <div x-show="resetModalOpen" x-transition
                    class="relative w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                    <h3 class="text-lg font-semibold text-ink" id="modal-title">Atur Ulang Kata Sandi Pengguna</h3>
                    <p class="mb-4 mt-1 text-small text-muted">
                        Masukkan kata sandi baru untuk <span class="font-medium text-ink" x-text="selectedUser"></span>.
                    </p>

                    <form :action="resetAction" method="POST" novalidate class="space-y-4" x-data="{ mode: 'auto' }">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-2 gap-2 rounded-input bg-primary/5 p-1">
                            <button type="button" @click="mode = 'auto'"
                                :class="mode === 'auto' ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-3 py-2 text-xs font-semibold transition">
                                Otomatis Sistem
                            </button>
                            <button type="button" @click="mode = 'manual'"
                                :class="mode === 'manual' ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-3 py-2 text-xs font-semibold transition">
                                Ketik Manual
                            </button>
                        </div>
                        <input type="hidden" name="mode" :value="mode">

                        <div x-show="mode === 'auto'" class="rounded-input border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-900 space-y-1">
                            <div class="font-semibold">Kata Sandi Sementara Dibuat Otomatis oleh Sistem</div>
                            <p class="text-blue-800/90">Sistem akan membuat kata sandi kuat 12 karakter dan menampilkannya satu kali setelah disimpan.</p>
                        </div>

                        <div x-show="mode === 'manual'" x-cloak class="space-y-4">
                            <div>
                                <label for="modal_password" class="mb-1.5 block text-label uppercase text-muted">Kata Sandi Baru</label>
                                <input type="password" name="password" id="modal_password"
                                    x-bind:required="mode === 'manual'"
                                    x-bind:disabled="mode === 'auto'"
                                    minlength="10" placeholder="Min. 10 karakter (huruf besar, kecil & angka)" class="{{ $inputClass }}">
                                <p class="mt-1 text-xs text-muted">Minimal 10 karakter, mengandung huruf besar, huruf kecil, dan angka, serta tidak memuat alamat email.</p>
                            </div>

                            <div>
                                <label for="modal_password_confirmation" class="mb-1.5 block text-label uppercase text-muted">Konfirmasi Kata Sandi Baru</label>
                                <input type="password" name="password_confirmation" id="modal_password_confirmation"
                                    x-bind:required="mode === 'manual'"
                                    x-bind:disabled="mode === 'auto'"
                                    minlength="10" placeholder="Ulangi kata sandi baru" class="{{ $inputClass }}">
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-line pt-4">
                            <x-button type="button" variant="outline" @click="resetModalOpen = false">Batal</x-button>
                            <x-button type="submit">Simpan Kata Sandi Baru</x-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Pulihkan Akun Terarsip -->
        <div x-show="restoreModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="restore-modal-title" role="dialog" aria-modal="true"
            @keydown.escape.window="restoreModalOpen = false">
            <div class="flex min-h-screen items-center justify-center px-4 py-8">
                <div class="fixed inset-0 bg-black/50" @click="restoreModalOpen = false" aria-hidden="true"></div>

                <div x-show="restoreModalOpen" x-transition
                    class="relative w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                    <h3 class="text-lg font-semibold text-ink" id="restore-modal-title">Pulihkan Akun Terarsip?</h3>
                    <div class="mt-3 rounded-input border border-amber-200 bg-amber-50 p-3.5 text-small text-amber-950 space-y-1.5">
                        <p class="font-semibold">Peringatan Pemulihan Akun Arsip:</p>
                        <ul class="list-inside list-disc space-y-1 text-xs">
                            <li>Akun ini berstatus <strong>Terarsip</strong> (<span x-text="restoreUser.archivedAt"></span>).</li>
                            <li>Email saat ini: <strong class="font-mono" x-text="restoreUser.email"></strong></li>
                            <li>Peran yang akan dipulihkan: <strong x-text="restoreUser.role"></strong></li>
                            <li>Setelah dipulihkan, akun akan berstatus <strong>Nonaktif</strong> terlebih dahulu. Pastikan Anda memeriksa <strong>email, tautan Google SSO, dan 2FA</strong> sebelum mengaktifkan akun secara terpisah.</li>
                        </ul>
                    </div>

                    <form :action="restoreUser.action" method="POST" class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')

                        <div x-show="restoreUser.needsNewEmail" x-cloak>
                            <label for="restore_email" class="mb-1.5 block text-label uppercase text-muted">Alamat Email Baru (Wajib untuk Email .invalid) *</label>
                            <input type="email" name="email" id="restore_email"
                                x-bind:required="restoreUser.needsNewEmail"
                                x-bind:disabled="!restoreUser.needsNewEmail"
                                placeholder="nama.staf@contoh.id"
                                class="{{ $inputClass }}">
                            <p class="mt-1 text-xs text-muted">Email baru harus valid, unik (termasuk terhadap akun terarsip), dan tidak boleh berakhiran .invalid.</p>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-line pt-4">
                            <x-button type="button" variant="outline" @click="restoreModalOpen = false">Batal</x-button>
                            <x-button type="submit">Ya, Pulihkan sebagai Nonaktif</x-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Arsipkan Akun Staf (Soft Delete) -->
        <div x-show="archiveModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="archive-modal-title" role="dialog" aria-modal="true"
            @keydown.escape.window="archiveModalOpen = false">
            <div class="flex min-h-screen items-center justify-center px-4 py-8">
                <div class="fixed inset-0 bg-black/50" @click="archiveModalOpen = false" aria-hidden="true"></div>

                <div x-show="archiveModalOpen" x-transition
                    class="relative w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                    <h3 class="text-lg font-semibold text-ink" id="archive-modal-title">Arsipkan Akun Staf?</h3>
                    <div class="mt-3 rounded-input border border-danger-text/20 bg-danger-bg p-3.5 text-small text-danger-text space-y-1.5">
                        <p class="font-semibold">Periksa detail akun yang akan diarsipkan:</p>
                        <ul class="list-inside list-disc space-y-1 text-xs">
                            <li>Nama: <strong x-text="archiveUser.name"></strong></li>
                            <li>Email: <strong class="font-mono" x-text="archiveUser.email"></strong></li>
                            <li>Peran: <strong x-text="archiveUser.role"></strong></li>
                            <li>Akun yang diarsipkan <strong>tidak dapat login</strong> (kata sandi maupun Google SSO) dan seluruh sesi/token aktif akan dicabut.</li>
                            <li><strong>Riwayat transaksi &amp; audit tetap disimpan</strong> (soft delete). Akun hanya dapat dipulihkan melalui tab <strong>Terarsip</strong>.</li>
                        </ul>
                    </div>

                    <form :action="archiveUser.action" method="POST" class="mt-4 space-y-4">
                        @csrf
                        @method('DELETE')

                        <div>
                            <label for="archive_reason" class="mb-1.5 block text-label uppercase text-muted">Alasan Pengarsipan (Opsional)</label>
                            <textarea name="archive_reason" id="archive_reason" rows="2" maxlength="500"
                                placeholder="Contoh: Staf sudah tidak bertugas / akun uji sudah selesai digunakan..."
                                class="{{ $inputClass }}"></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-line pt-4">
                            <x-button type="button" variant="outline" @click="archiveModalOpen = false">Batal</x-button>
                            <x-button type="submit" variant="danger">Ya, Arsipkan Akun</x-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</x-app-layout>