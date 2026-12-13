@php
$user = auth()->user();
$role = $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role;
$roleLabel = [
    'admin' => 'Admin',
    'gudang' => 'Staf Gudang',
    'produksi' => 'Staf Produksi',
    'owner' => 'Owner',
][$role] ?? ucfirst($role);
$isDemoUser = method_exists($user, 'isDemo') && $user->isDemo();
$demoBlockedRoutes = ['admin.users.index', 'admin.account-requests.index', 'admin.password-resets.index'];
$groups = collect(config('menu.' . $role, []))
    ->map(function (array $group) use ($isDemoUser, $demoBlockedRoutes): array {
        if (! $isDemoUser) {
            return $group;
        }

        $group['items'] = collect($group['items'] ?? [])
            ->reject(function (array $item) use ($demoBlockedRoutes): bool {
                $routes = (array) ($item['route'] ?? []);

                return count(array_intersect($routes, $demoBlockedRoutes)) > 0;
            })
            ->values()
            ->all();

        return $group;
    })
    ->filter(fn (array $group): bool => ! empty($group['items']))
    ->values()
    ->all();

// Hitung total item menu navigasi pada sidebar role ini
$totalMenuItems = collect($groups)->sum(fn ($g) => count($g['items'] ?? []));

// Role dengan menu lebih dari 6 (mis. Admin) memakai accordion dropdown; sisanya flat.
$isDropdownRole = $totalMenuItems > 6;

$resolve = function ($candidates) {
    foreach ((array) $candidates as $name) {
        if (\Illuminate\Support\Facades\Route::has($name)) {
            return $name;
        }
    }
    return null;
};

$isActive = function (?string $name) {
    if (! $name) {
        return false;
    }
    if (! str_contains($name, '.')) {
        return request()->routeIs($name);
    }
    return request()->routeIs(\Illuminate\Support\Str::beforeLast($name, '.') . '.*');
};
@endphp

<aside
    class="fixed inset-y-0 left-0 z-40 flex h-dvh max-h-dvh w-64 -translate-x-full flex-col overflow-hidden border-r border-slate-800 bg-[#0F172A] text-slate-200 shadow-2xl transition-transform duration-200 lg:sticky lg:top-0 lg:bottom-auto lg:h-dvh lg:max-h-dvh lg:shrink-0 lg:self-start lg:translate-x-0"
    :class="{ '!translate-x-0': sidebarOpen }"
    aria-label="Navigasi utama">

    {{-- 1. Logo & Branding Katering --}}
    <div class="flex shrink-0 items-center justify-between border-b border-slate-800/80 bg-[#0B132B]/50 px-5 py-4">
        <a href="{{ route('dashboard') }}" class="group flex items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-white/30 bg-white/95 p-1 shadow-sm transition group-hover:bg-white">
                <x-brand-logo class="h-full w-full object-contain" />
            </div>
            <div class="leading-tight">
                <div class="flex items-center gap-1.5 font-display text-base font-bold tracking-tight text-white">
                    FoodFlow
                </div>
                <div class="text-xs text-slate-400">Operasional &amp; Dapur</div>
            </div>
        </a>
        <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden" @click="sidebarOpen = false" aria-label="Tutup menu">
            <x-icon name="close" class="h-5 w-5" />
        </button>
    </div>

    {{-- 2. Menu Navigasi (area yang scroll) --}}
    <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overflow-x-hidden overscroll-contain px-3 py-3 pb-10 [scrollbar-width:thin] [scrollbar-color:#334155_transparent]">
        @foreach ($groups as $group)
        @php
        $items = collect($group['items'])->map(function ($item) use ($resolve, $isActive) {
            $item['resolved'] = $resolve($item['route']);
            $item['active'] = $isActive($item['resolved']);
            return $item;
        });
        $groupActive = $items->contains('active', true);

        // Dropdown hanya untuk role dengan menu > 6 dan grup bukan 'Utama'
        $isDropdown = $isDropdownRole && ($group['title'] !== 'Utama');
        @endphp

        @if ($isDropdown)
        {{-- Grup dengan Accordion Dropdown --}}
        <div x-data="{ open: {{ $groupActive ? 'true' : 'false' }} }" class="pt-3 first:pt-0.5">
            <button type="button" @click="open = !open" :aria-expanded="open.toString()" data-sidebar-toggle="true"
                class="flex min-h-[40px] w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 transition hover:bg-slate-800/60 hover:text-slate-200">
                <span class="truncate">{{ $group['title'] }}</span>
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded text-slate-500 transition-transform" :class="{ 'rotate-180 text-blue-400': open }">
                    <x-icon name="chevron" class="h-3.5 w-3.5" />
                </span>
            </button>

            <ul x-show="open" x-cloak class="mt-1 space-y-0.5">
                @foreach ($items as $item)
                <li>
                    @if ($item['resolved'])
                    <a href="{{ route($item['resolved']) }}" @click="sidebarOpen = false"
                        @if ($item['active']) aria-current="page" @endif
                        class="flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm transition lg:min-h-0
                               {{ $item['active']
                                   ? 'bg-blue-600 font-semibold text-white shadow-md shadow-blue-950/60 ring-1 ring-blue-400/30'
                                   : 'text-slate-300 hover:bg-slate-800/80 hover:text-white' }}">
                        <x-icon :name="$item['icon']" class="h-4 w-4 shrink-0 {{ $item['active'] ? 'text-white' : 'text-slate-400' }}" />
                        <span class="truncate">{{ $item['label'] }}</span>
                    </a>
                    @else
                    <div class="flex cursor-not-allowed items-center gap-3 rounded-lg border border-slate-800/60 bg-slate-900/60 px-3 py-2 text-sm text-slate-500"
                        title="Fitur ini belum tersedia">
                        <x-icon :name="$item['icon']" class="h-4 w-4 shrink-0 text-slate-600" />
                        <span class="truncate">{{ $item['label'] }}</span>
                        <span class="ml-auto rounded bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold text-slate-400">Segera</span>
                    </div>
                    @endif
                </li>
                @endforeach
            </ul>
        </div>
        @else
        {{-- Grup Flat / Non-Dropdown --}}
        <div class="pt-3 first:pt-0.5">
            <div class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ $group['title'] }}</div>

            <ul class="space-y-0.5">
                @foreach ($items as $item)
                <li>
                    @if ($item['resolved'])
                    <a href="{{ route($item['resolved']) }}" @click="sidebarOpen = false"
                        @if ($item['active']) aria-current="page" @endif
                        class="flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm transition lg:min-h-0
                               {{ $item['active']
                                   ? 'bg-blue-600 font-semibold text-white shadow-md shadow-blue-950/60 ring-1 ring-blue-400/30'
                                   : 'text-slate-300 hover:bg-slate-800/80 hover:text-white' }}">
                        <x-icon :name="$item['icon']" class="h-4 w-4 shrink-0 {{ $item['active'] ? 'text-white' : 'text-slate-400' }}" />
                        <span class="truncate">{{ $item['label'] }}</span>
                    </a>
                    @else
                    <div class="flex cursor-not-allowed items-center gap-3 rounded-lg border border-slate-800/60 bg-slate-900/60 px-3 py-2 text-sm text-slate-500"
                        title="Fitur ini belum tersedia">
                        <x-icon :name="$item['icon']" class="h-4 w-4 shrink-0 text-slate-600" />
                        <span class="truncate">{{ $item['label'] }}</span>
                        <span class="ml-auto rounded bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold text-slate-400">Segera</span>
                    </div>
                    @endif
                </li>
                @endforeach
            </ul>
        </div>
        @endif
        @endforeach
    </nav>

    {{-- 3. Bawah: Kartu Profil Pengguna (menempel, tidak ikut scroll) --}}
    <div class="shrink-0 border-t border-slate-800 bg-[#0B132B] p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
        <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-800/90 bg-slate-900/90 p-2.5 shadow-inner">
            <div class="flex min-w-0 flex-1 items-center gap-2.5">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-600 font-display text-xs font-bold text-white shadow-sm ring-1 ring-blue-400/40">
                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}
                </div>
                <div class="min-w-0 flex-1 leading-tight">
                    <div class="truncate text-xs font-bold text-white" title="{{ $user->name }}">{{ $user->name }}</div>
                    <div class="truncate text-[10px] text-slate-400">{{ $roleLabel }}</div>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-0.5">
                @if (\Illuminate\Support\Facades\Route::has('profile.edit'))
                <a href="{{ route('profile.edit') }}" title="Pengaturan Akun &amp; Profil"
                   class="flex h-9 w-9 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-800 hover:text-white lg:h-7 lg:w-7">
                    <x-icon name="settings" class="h-3.5 w-3.5" />
                </a>
                @endif

                <button type="button" @click="sidebarOpen = false; $dispatch('open-logout')" title="Keluar Sistem"
                        class="flex h-9 w-9 items-center justify-center rounded-md text-rose-400 transition hover:bg-rose-950/40 hover:text-rose-300 lg:h-7 lg:w-7">
                    <x-icon name="logout" class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>
    </div>
</aside>