@php
    $switcher = app(\App\Services\DemoRoleSwitcherService::class);
    $currentUser = auth()->user();
    $canSwitch = $switcher->canUseSwitcher($currentUser, request());
    $currentRoleValue = $currentUser?->role?->value ?? '';
    $roleOptions = [
        'admin' => 'Admin',
        'gudang' => 'Gudang',
        'produksi' => 'Produksi',
        'owner' => 'Owner',
    ];
@endphp

@if ($canSwitch)
    <form method="POST" action="{{ route('demo.switch-role') }}"
          x-data="{ switching: false }"
          class="flex items-center gap-2 rounded-lg border border-amber-300/80 bg-amber-50/90 px-2.5 py-1 text-xs shadow-xs"
          aria-label="Pengalih Peran Mode Demo">
        @csrf
        <span class="hidden items-center gap-1.5 font-semibold text-amber-800 sm:inline-flex">
            <span class="h-1.5 w-1.5 rounded-full bg-amber-500" :class="{ 'animate-pulse': switching }" aria-hidden="true"></span>
            <span x-text="switching ? 'Memindahkan...' : 'Demo:'">Demo:</span>
        </span>
        <label for="demo-role-switcher-select" class="sr-only">Pilih peran mode demo</label>
        <select id="demo-role-switcher-select" name="role"
                :class="{ 'pointer-events-none opacity-60': switching }"
                @change="if ($event.target.value !== '{{ $currentRoleValue }}' && !switching) { switching = true; $el.form.submit(); }"
                class="min-h-[32px] rounded-md border border-amber-300 bg-white py-1.5 pl-2.5 pr-8 text-xs font-semibold leading-normal text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary">
            @foreach ($roleOptions as $value => $label)
                <option value="{{ $value }}" @selected($currentRoleValue === $value)>
                    {{ $label }}{{ $currentRoleValue === $value ? ' (Aktif)' : '' }}
                </option>
            @endforeach
        </select>
        <noscript>
            <button type="submit" class="rounded-md bg-amber-600 px-2 py-1 text-[11px] font-semibold text-white hover:bg-amber-700">
                Pindah
            </button>
        </noscript>
    </form>
@endif
