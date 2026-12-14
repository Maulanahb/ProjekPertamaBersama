<x-app-layout>
    @php view()->share('resolvedPageTitle', 'Edit Pengguna: ' . $user->name); @endphp
    {{-- Header --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <nav class="flex items-center gap-2 text-small font-medium" aria-label="Breadcrumb">
                <a href="{{ route('admin.users.index') }}" class="text-muted transition hover:text-primary">Daftar Pengguna</a>
                <svg class="h-3.5 w-3.5 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
                <span class="text-primary">Edit Pengguna</span>
            </nav>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold text-ink">Edit Pengguna: {{ $user->name }}</h1>
            </div>
            <p class="mt-1 text-small text-muted">Kelola data akun, perbarui peran, atau atur status akun.</p>
        </div>

        <a href="{{ route('admin.users.index') }}"
            class="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali ke Daftar
        </a>
    </div>

    <div class="space-y-6">
        <x-flash-alert />

        <x-card class="w-full sm:p-8">

            @if ($errors->any())
            <div class="mb-6 rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
                <p class="mb-2 font-semibold">Terdapat kesalahan pada formulir:</p>
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="space-y-6">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <!-- Nama -->
                    <div>
                        <x-input-label for="name" :value="__('Nama Lengkap')" />
                        <x-text-input id="name" class="mt-1.5 block w-full" type="text" name="name" :value="old('name', $user->name)" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <!-- Email -->
                    <div>
                        <x-input-label for="email" :value="__('Alamat Email')" />
                        <x-text-input id="email" class="mt-1.5 block w-full" type="email" name="email" :value="old('email', $user->email)" required />
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        <p class="mt-1 text-small text-muted">Jika alamat email diubah pada akun yang sudah tertaut ke Google, tautan Google SSO lama akan dilepas otomatis demi keamanan.</p>
                    </div>

                    <!-- Peran -->
                    <div>
                        <x-input-label for="role" :value="__('Peran (Role)')" />
                        <x-select id="role" name="role" required class="mt-1.5 block w-full">
                            @foreach ($roles as $roleOption)
                            <option value="{{ $roleOption->value }}" {{ old('role', $user->role?->value) === $roleOption->value ? 'selected' : '' }}>
                                {{ $roleOption->label() }}
                            </option>
                            @endforeach
                        </x-select>
                        <x-input-error :messages="$errors->get('role')" class="mt-1" />
                    </div>

                    <!-- Status -->
                    <div>
                        <x-input-label for="status" :value="__('Status Akun')" />
                        <x-select id="status" name="status" required class="mt-1.5 block w-full">
                            @foreach ($statuses as $statusOption)
                            <option value="{{ $statusOption->value }}" {{ old('status', $user->status?->value) === $statusOption->value ? 'selected' : '' }}>
                                {{ $statusOption->label() }}
                            </option>
                            @endforeach
                        </x-select>
                        <x-input-error :messages="$errors->get('status')" class="mt-1" />
                        <p class="mt-1 text-small text-muted">Jika status disetel ke Tidak Aktif, pengguna tidak akan dapat login ke sistem.</p>
                    </div>
                </div>

                <!-- Tombol Aksi -->
                <div class="flex items-center justify-end gap-3 border-t border-line pt-6">
                    <x-button variant="outline" :href="route('admin.users.index')">Batal</x-button>
                    <x-button type="submit">Simpan Perubahan</x-button>
                </div>
            </form>
        </x-card>

        {{-- Status & Kontrol Tautan Google SSO --}}
        @php
            $googleStatus = $user->googleSsoStatus();
        @endphp
        <x-card class="w-full sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-semibold text-ink">Integrasi Google SSO</h2>
                        @if ($googleStatus['code'] === 'connected')
                            <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700">
                                {{ $googleStatus['label'] }}
                            </span>
                        @elseif ($googleStatus['code'] === 'ready')
                            <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                {{ $googleStatus['label'] }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full border border-line bg-slate-50 px-2.5 py-0.5 text-xs font-medium text-muted">
                                {{ $googleStatus['label'] }}
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 text-small text-muted">
                        {{ $googleStatus['description'] }}
                    </p>
                </div>

                @if ($user->google_id)
                    <form method="POST" action="{{ route('admin.users.unlink-google', $user) }}"
                        onsubmit="return confirm('Putuskan tautan Google SSO untuk {{ addslashes($user->name) }}? Staf dapat menautkan ulang saat login berikutnya.');">
                        @csrf
                        @method('PATCH')
                        <x-button type="submit" variant="danger">Putuskan Tautan Google</x-button>
                    </form>
                @endif
            </div>
        </x-card>

        {{-- Arsipkan Akun Staf (Soft Delete) --}}
        @if ($user->id !== Auth::id())
            <x-card class="w-full sm:p-6" x-data="{ archiveOpen: false }">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-ink">Arsipkan Akun Staf</h2>
                        <p class="mt-1 text-small text-muted">
                            @if ($user->isActive())
                                Akun berstatus <strong>Aktif</strong> tidak dapat langsung diarsipkan. Ubah status akun menjadi <strong>Nonaktif</strong> terlebih dahulu agar dapat diarsipkan.
                            @else
                                Mengarsipkan akun (soft delete) akan memblokir login, mencabut sesi &amp; token aktif, tetap menjaga riwayat operasional, dan akun hanya dapat dipulihkan dari tab <strong>Terarsip</strong>.
                            @endif
                        </p>
                    </div>

                    @if ($user->isActive())
                        <button type="button" disabled
                            class="inline-flex cursor-not-allowed items-center justify-center rounded-full border border-line bg-slate-100 px-4 py-2 text-small font-medium text-muted">
                            Arsipkan (Nonaktifkan Dulu)
                        </button>
                    @else
                        <x-button type="button" variant="danger" @click="archiveOpen = true">Arsipkan Akun</x-button>
                    @endif
                </div>

                @if (! $user->isActive())
                    <div x-show="archiveOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" @keydown.escape.window="archiveOpen = false">
                        <div class="flex min-h-screen items-center justify-center px-4 py-8">
                            <div class="fixed inset-0 bg-black/50" @click="archiveOpen = false" aria-hidden="true"></div>
                            <div class="relative w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                                <h3 class="text-lg font-semibold text-ink">Arsipkan Akun Staf?</h3>
                                <div class="mt-3 rounded-input border border-danger-text/20 bg-danger-bg p-3.5 text-small text-danger-text space-y-1.5">
                                    <p class="font-semibold">Periksa detail akun yang akan diarsipkan:</p>
                                    <ul class="list-inside list-disc space-y-1 text-xs">
                                        <li>Nama: <strong>{{ $user->name }}</strong></li>
                                        <li>Email: <strong class="font-mono">{{ $user->email }}</strong></li>
                                        <li>Peran: <strong>{{ $user->role?->label() ?? 'Tanpa Role' }}</strong></li>
                                        <li>Akun tidak dapat login, seluruh sesi/token dicabut, riwayat tetap disimpan, dan hanya dapat dipulihkan dari tab <strong>Terarsip</strong>.</li>
                                    </ul>
                                </div>
                                <form method="POST" action="{{ route('admin.users.archive', $user) }}" class="mt-4 space-y-4">
                                    @csrf
                                    @method('DELETE')
                                    <div>
                                        <x-input-label for="edit_archive_reason" value="Alasan Pengarsipan (Opsional)" />
                                        <x-textarea name="archive_reason" id="edit_archive_reason" rows="2" maxlength="500"
                                            class="mt-1.5 block w-full bg-white"
                                            placeholder="Contoh: Staf sudah tidak bertugas..."></x-textarea>
                                    </div>
                                    <div class="flex items-center justify-end gap-3 border-t border-line pt-4">
                                        <x-button type="button" variant="outline" @click="archiveOpen = false">Batal</x-button>
                                        <x-button type="submit" variant="danger">Ya, Arsipkan Akun</x-button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif
            </x-card>
        @endif
    </div>
</x-app-layout>