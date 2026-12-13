<x-app-layout>
    @php
    $search = $filters['search'] ?? '';
    $status = $filters['status'] ?? '';
    $hasFilter = $search !== '' || $status !== '';
    $total = method_exists($requests, 'total') ? $requests->total() : null;

    // Tab status membawa kata kunci pencarian
    $tabLink = fn ($s) => route('admin.password-resets.index', array_filter(['search' => $search, 'status' => $s]));

    $tabs = [['label' => 'Semua', 'value' => '']];
    foreach ($statuses as $statusOption) {
    $tabs[] = ['label' => $statusOption->label(), 'value' => $statusOption->value];
    }
    foreach ($tabs as $i => $tab) {
    $tabs[$i]['href'] = $tabLink($tab['value']);
    $tabs[$i]['active'] = (string) $status === (string) $tab['value'];
    if ($tabs[$i]['active'] && $total !== null) {
    $tabs[$i]['count'] = $total;
    }
    }
    @endphp

    <x-page-header eyebrow="Pengguna" :title="__('Permintaan Pemulihan Kata Sandi')"
        subtitle="Daftar permohonan reset password dari pengguna sesuai use case UC-02.">
        <x-slot name="actions">
            @if ($pendingCount > 0)
            <x-badge variant="warning">{{ $pendingCount }} Menunggu Proses</x-badge>
            @endif
            <x-button variant="outline" :href="route('admin.users.index')">&larr; Kelola Pengguna</x-button>
        </x-slot>
    </x-page-header>

    <div class="space-y-6" x-data="{
        processModalOpen: false,
        rejectModalOpen: false,
        selectedRequest: null,
        processAction: '',
        rejectAction: ''
    }" @keydown.escape.window="processModalOpen = false; rejectModalOpen = false">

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
            <p class="mb-1.5 font-semibold">Permintaan reset kata sandi tidak dapat diproses:</p>
            <ul class="list-inside list-disc space-y-1 text-small">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Filter & Search -->
        <x-filter-bar :action="route('admin.password-resets.index')" :search="$search"
            placeholder="Cari email atau nama pengguna..."
            :tabs="$tabs" :hidden="['status' => $status]">
            @if ($hasFilter)
            <a href="{{ route('admin.password-resets.index') }}" class="text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
            @endif
        </x-filter-bar>

        <!-- Tabel -->
        <x-card :padding="false" class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">Pengguna &amp; Email</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">Waktu Diajukan</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">Status</th>
                            <th scope="col" class="hidden px-4 py-3.5 text-left text-label uppercase text-muted xl:table-cell xl:px-6">Keterangan / Diproses Oleh</th>
                            <th scope="col" class="px-4 py-3.5 text-right text-label uppercase text-muted xl:px-6">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($requests as $item)
                        <tr class="transition hover:bg-primary/5">
                            <td class="px-4 py-4 xl:px-6">
                                <div class="font-medium text-ink">{{ $item->user?->name ?? 'User Tidak Ditemukan' }}</div>
                                <div class="break-all text-small text-muted">{{ $item->email }}</div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-small text-muted">
                                    <span>Role: {{ $item->user?->role?->label() ?? '-' }}</span>
                                    @if (! empty($item->user?->google_id))
                                        <span class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700 border border-blue-200">Google Terhubung</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">Email &amp; Kata Sandi</span>
                                    @endif
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-4 py-4 text-small text-ink xl:px-6">
                                {{ $item->created_at->locale('id')->translatedFormat('d M Y, H:i') }}
                                <div class="text-small text-muted">{{ $item->created_at->locale('id')->diffForHumans() }}</div>
                            </td>

                            <td class="whitespace-nowrap px-4 py-4 xl:px-6">
                                @php
                                $badgeVariant = match($item->status->value) {
                                'diajukan' => 'warning',
                                'diproses' => 'info',
                                'selesai' => 'success',
                                'gagal' => 'danger',
                                default => 'neutral',
                                };
                                @endphp
                                <x-badge :variant="$badgeVariant">{{ $item->status->label() }}</x-badge>
                            </td>

                            <td class="hidden px-4 py-4 text-small text-muted xl:table-cell xl:px-6">
                                @if ($item->processor)
                                <div class="font-medium text-ink">Oleh: {{ $item->processor->name }}</div>
                                <div class="text-small text-muted">{{ $item->processed_at?->locale('id')->translatedFormat('d M Y, H:i') }}</div>
                                @endif
                                @if ($item->admin_notes)
                                <div class="mt-1 italic text-muted">"{{ $item->admin_notes }}"</div>
                                @else
                                <div>-</div>
                                @endif
                            </td>

                            <!-- Aksi (teks, bukan tombol) -->
                            <td class="whitespace-nowrap px-4 py-4 text-right text-small font-medium xl:px-6">
                                @if ($item->isPending())
                                <div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-1">
                                    @if (empty($item->user?->google_id))
                                    <button type="button"
                                        @click="processModalOpen = true; selectedRequest = @js(($item->user?->name ?? '-') . ' (' . $item->email . ')'); processAction = @js(route('admin.password-resets.approve', $item)); $nextTick(() => $dispatch('auto-generate-reset-pass'))"
                                        class="text-primary transition hover:text-primary-dark">Proses</button>
                                    @else
                                    <span class="cursor-not-allowed text-muted" title="Akun Google SSO tidak memerlukan reset kata sandi manual">Masuk via Google</span>
                                    @endif

                                    <button type="button"
                                        @click="rejectModalOpen = true; selectedRequest = @js(($item->user?->name ?? '-') . ' (' . $item->email . ')'); rejectAction = @js(route('admin.password-resets.reject', $item))"
                                        class="text-danger-text transition hover:underline">Tolak</button>
                                </div>
                                @else
                                <span class="italic text-muted">Sudah Diproses</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-muted">
                                <div class="flex flex-col items-center justify-center">
                                    <x-icon name="key" class="mb-3 h-10 w-10 text-muted/50" />
                                    <p class="font-medium text-ink">Belum ada permohonan pemulihan kata sandi.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($requests->hasPages())
            <div class="border-t border-line bg-primary/5 px-6 py-4">
                {{ $requests->links() }}
            </div>
            @endif
        </x-card>

        <!-- Modal: Proses & Buat Password Baru -->
        <div x-show="processModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
            <div class="absolute inset-0 bg-ink/40 backdrop-blur-sm" @click="processModalOpen = false" aria-hidden="true"></div>

            <div x-show="processModalOpen" x-transition.opacity.duration.150ms
                class="relative w-full max-w-md rounded-3xl bg-white p-7 shadow-card">
                <h3 class="font-display text-h2 text-ink">Buat Kata Sandi Baru</h3>
                <p class="mb-5 mt-1 text-small text-muted">
                    Masukkan kata sandi baru untuk <strong class="text-ink" x-text="selectedRequest"></strong> sesuai UC-02 Langkah 7.
                </p>

                <form :action="processAction" method="POST" novalidate class="space-y-4"
                    x-data="{ mode: 'auto' }">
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
                        <p class="text-blue-800/90">Admin tidak perlu mengetik kata sandi manual. Sistem akan membuat kata sandi kuat 12 karakter (huruf besar, huruf kecil, dan angka) dan menampilkannya satu kali setelah disetujui.</p>
                    </div>

                    <div x-show="mode === 'manual'" x-cloak class="space-y-4">
                        <div>
                            <x-input-label for="approve_password" value="Kata Sandi Baru" />
                            <x-text-input type="password" name="password" id="approve_password"
                                x-bind:required="mode === 'manual'"
                                x-bind:disabled="mode === 'auto'"
                                minlength="10" placeholder="Min. 10 karakter (huruf besar, kecil & angka)" class="mt-1.5 block" />
                            <p class="mt-1 text-xs text-muted">Minimal 10 karakter, terdiri dari huruf besar, huruf kecil, dan angka, serta tidak mengandung alamat email.</p>
                            <x-input-error :messages="$errors->get('password')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="approve_password_confirmation" value="Konfirmasi Kata Sandi Baru" />
                            <x-text-input type="password" name="password_confirmation" id="approve_password_confirmation"
                                x-bind:required="mode === 'manual'"
                                x-bind:disabled="mode === 'auto'"
                                minlength="10" placeholder="Ulangi kata sandi" class="mt-1.5 block" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="approve_notes" value="Catatan Admin (Opsional)" />
                        <x-textarea name="notes" id="approve_notes" rows="2" placeholder="Contoh: Kata sandi sementara telah dikirimkan via WA/Email" class="mt-1.5 block"></x-textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-line pt-5">
                        <x-button type="button" variant="outline" @click="processModalOpen = false">Batal</x-button>
                        <x-button type="submit">Konfirmasi &amp; Aktifkan Kata Sandi</x-button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Tolak Permintaan -->
        <div x-show="rejectModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
            <div class="absolute inset-0 bg-ink/40 backdrop-blur-sm" @click="rejectModalOpen = false" aria-hidden="true"></div>

            <div x-show="rejectModalOpen" x-transition.opacity.duration.150ms
                class="relative w-full max-w-md rounded-3xl bg-white p-7 shadow-card">
                <h3 class="font-display text-h2 text-danger-text">Tolak Permintaan Pemulihan</h3>
                <p class="mb-5 mt-1 text-small text-muted">
                    Apakah Anda yakin ingin menolak permohonan dari <strong class="text-ink" x-text="selectedRequest"></strong>?
                </p>

                <form :action="rejectAction" method="POST" class="space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <x-input-label for="reject_notes" value="Alasan Penolakan" />
                        <x-textarea name="notes" id="reject_notes" rows="2" placeholder="Contoh: Email tidak valid atau permintaan dibatalkan" class="mt-1.5 block"></x-textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-line pt-5">
                        <x-button type="button" variant="outline" @click="rejectModalOpen = false">Batal</x-button>
                        <x-button type="submit" variant="danger">Tolak Permintaan</x-button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</x-app-layout>