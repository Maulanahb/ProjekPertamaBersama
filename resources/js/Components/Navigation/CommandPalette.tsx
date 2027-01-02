import { router, usePage } from '@inertiajs/react';
import { Command } from 'cmdk';
import { useEffect, useMemo, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { shouldUseInertiaNavigation } from '@/lib/navigation';

export interface CommandPaletteProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

interface QuickActionItem {
    id: string;
    label: string;
    hint: string;
    icon: string;
    routeName: string;
    permission: string;
    keywords: string;
}

interface LookupIngredient {
    id: number;
    name: string;
    category: string | null;
    unit: string;
    current_stock?: number;
    minimum_stock?: number;
}

const QUICK_ACTION_DEFS: QuickActionItem[] = [
    {
        id: 'ptmas-intake',
        label: 'Pesanan (PO) Masuk (PDF / Foto / WA / Excel)',
        hint: 'PT MAS',
        icon: 'inbox',
        routeName: 'order-intakes.index',
        permission: 'ptmas.intake.manage',
        keywords: 'pesanan po masuk intake pdf foto gambar wa excel upload parser rs',
    },
    {
        id: 'ptmas-orders',
        label: 'Pesanan & Nota Pengiriman RS',
        hint: 'PT MAS',
        icon: 'cart',
        routeName: 'supply-orders.index',
        permission: 'ptmas.orders.view',
        keywords: 'order nota surat jalan timbang kirim rumah sakit',
    },
    {
        id: 'ptmas-invoices',
        label: 'Rekap Invoice Bulanan RS',
        hint: 'Penagihan',
        icon: 'file',
        routeName: 'monthly-invoices.index',
        permission: 'ptmas.invoices.manage',
        keywords: 'invoice bulanan rekap tagihan tukar faktur',
    },
    {
        id: 'ptmas-margin',
        label: 'Beranda Margin & Laba Pemilik',
        hint: 'Keuangan',
        icon: 'activity',
        routeName: 'admin.margin.index',
        permission: 'ptmas.margin.view',
        keywords: 'margin profit laba harga pasar kontrak audit',
    },
    {
        id: 'portal-create-order',
        label: 'Kirim Pesanan Bahan (Portal RS)',
        hint: 'Portal RS',
        icon: 'cart',
        routeName: 'portal.orders.create',
        permission: 'portal.access',
        keywords: 'pesan order upload po katalog repeat order',
    },
    {
        id: 'create-po',
        label: 'Buat PO Belanja Vendor',
        hint: 'Pengadaan',
        icon: 'file',
        routeName: 'purchase-orders.create',
        permission: 'purchase-orders.manage',
        keywords: 'po pengadaan beli vendor pasar bahan',
    },
    {
        id: 'create-receipt',
        label: 'Catat Penerimaan Bahan Vendor',
        hint: 'Pengadaan',
        icon: 'inbox',
        routeName: 'material-receipts.create',
        permission: 'material-receipts.create',
        keywords: 'penerimaan barang masuk draft gudang retur',
    },
    {
        id: 'create-adjustment',
        label: 'Opname & Penyesuaian Stok',
        hint: 'Persediaan',
        icon: 'bar',
        routeName: 'stock-adjustments.create',
        permission: 'stock-adjustments.create',
        keywords: 'stok opname koreksi penyesuaian kartu stok',
    },
    {
        id: 'create-ingredient',
        label: 'Tambah Bahan Baku Baru (SKU)',
        hint: 'Master Data',
        icon: 'package',
        routeName: 'ingredients.create',
        permission: 'ingredients.manage',
        keywords: 'bahan baku sku baru master katalog',
    },
    {
        id: 'create-customer',
        label: 'Tambah Rumah Sakit / Klien Baru',
        hint: 'Master Data',
        icon: 'user-plus',
        routeName: 'customers.create',
        permission: 'customers.create',
        keywords: 'pelanggan rumah sakit customer klien baru',
    },
    {
        id: 'edit-profile',
        label: 'Pengaturan Akun, Profil & 2FA',
        hint: 'Akun',
        icon: 'settings',
        routeName: 'profile.edit',
        permission: 'profile.edit',
        keywords: 'profil akun password kata sandi 2fa keamanan',
    },
];

const QTY_FMT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

export default function CommandPalette({
    open,
    onOpenChange,
}: CommandPaletteProps) {
    const { auth, navigation, navBadges, migratedRoutes } = usePage().props;
    const [query, setQuery] = useState('');
    const [loadingLookup, setLoadingLookup] = useState(false);
    const [ingredients, setIngredients] = useState<LookupIngredient[]>([]);

    const canSearchIngredients = Boolean(auth.permissions['ingredients.view']);
    const canViewStock = Boolean(auth.permissions['ingredients.stock.view']);

    const navItems = useMemo(
        () =>
            navigation.groups.flatMap((group) =>
                group.items
                    .filter((item) => item.available && item.href)
                    .map((item) => ({
                        ...item,
                        groupTitle: group.title,
                        badge: item.routeName
                            ? (navBadges?.[item.routeName] ?? 0)
                            : 0,
                    })),
            ),
        [navigation.groups, navBadges],
    );

    const quickActions = useMemo(
        () =>
            QUICK_ACTION_DEFS.filter((action) =>
                Boolean(auth.permissions[action.permission]),
            ),
        [auth.permissions],
    );

    useEffect(() => {
        if (!open) {
            setQuery('');
            setIngredients([]);
            setLoadingLookup(false);
        }
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const trimmed = query.trim();
        if (trimmed.length < 2 || !canSearchIngredients) {
            setIngredients([]);
            setLoadingLookup(false);
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setLoadingLookup(true);
            try {
                await fetch(
                    route('lookup.ingredients', {
                        q: trimmed,
                        limit: 5,
                    }),
                    {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    },
                )
                    .then((res) => (res.ok ? res.json() : { data: [] }))
                    .then((json: { data?: LookupIngredient[] }) => {
                        setIngredients(
                            Array.isArray(json.data) ? json.data : [],
                        );
                    })
                    .catch(() => {
                        if (!controller.signal.aborted) {
                            setIngredients([]);
                        }
                    });
            } finally {
                if (!controller.signal.aborted) {
                    setLoadingLookup(false);
                }
            }
        }, 220);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [open, query, canSearchIngredients]);

    const navigateTo = (href: string, routeName?: string | null) => {
        onOpenChange(false);

        if (shouldUseInertiaNavigation(migratedRoutes, routeName, href)) {
            router.visit(href);
            return;
        }

        window.location.assign(href);
    };

    const hasLiveResults = ingredients.length > 0;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-xl overflow-hidden p-0">
                <DialogTitle className="sr-only">
                    Pencarian Cepat Navigasi &amp; Data PT MAS
                </DialogTitle>
                <DialogDescription className="sr-only">
                    Ketik nama halaman, aksi cepat, atau bahan baku SKU untuk
                    berpindah secara instan.
                </DialogDescription>

                <Command loop className="flex flex-col">
                    <div className="flex items-center gap-2.5 border-b border-line px-4 py-3">
                        <Icon
                            name="search"
                            className="h-4 w-4 shrink-0 text-muted"
                        />
                        <Command.Input
                            value={query}
                            onValueChange={setQuery}
                            placeholder="Cari halaman, aksi cepat, atau bahan baku (SKU)..."
                            aria-label="Pencarian cepat"
                            className="w-full border-0 bg-transparent p-0 text-sm text-ink placeholder:text-muted focus:outline-none focus:ring-0"
                        />
                        {loadingLookup && (
                            <Icon
                                name="loader"
                                className="h-4 w-4 shrink-0 animate-spin text-primary"
                            />
                        )}
                        <kbd className="hidden shrink-0 rounded border border-line bg-slate-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-muted sm:inline-block">
                            ESC
                        </kbd>
                    </div>

                    <Command.List className="max-h-[min(60dvh,420px)] overflow-y-auto overscroll-contain p-2">
                        <Command.Empty className="px-4 py-8 text-center text-sm text-muted">
                            {loadingLookup
                                ? 'Mencari data...'
                                : 'Tidak ada halaman atau data yang cocok.'}
                        </Command.Empty>

                        {quickActions.length > 0 && (
                            <Command.Group
                                heading="Aksi Cepat"
                                className="[&_[cmdk-group-heading]]:px-2.5 [&_[cmdk-group-heading]]:py-1.5 [&_[cmdk-group-heading]]:text-[11px] [&_[cmdk-group-heading]]:font-bold [&_[cmdk-group-heading]]:uppercase [&_[cmdk-group-heading]]:tracking-wider [&_[cmdk-group-heading]]:text-muted"
                            >
                                {quickActions.map((action) => (
                                    <Command.Item
                                        key={action.id}
                                        value={`${action.label} ${action.hint} ${action.keywords}`}
                                        onSelect={() =>
                                            navigateTo(
                                                route(action.routeName),
                                                action.routeName,
                                            )
                                        }
                                        className="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-sm text-ink transition aria-selected:bg-primary/10 aria-selected:text-primary"
                                    >
                                        <span className="flex min-w-0 items-center gap-2.5">
                                            <Icon
                                                name={action.icon}
                                                className="h-4 w-4 shrink-0 text-primary"
                                            />
                                            <span className="truncate font-medium">
                                                {action.label}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-xs text-muted">
                                            {action.hint}
                                        </span>
                                    </Command.Item>
                                ))}
                            </Command.Group>
                        )}

                        {navItems.length > 0 && (
                            <Command.Group
                                heading="Navigasi Modul"
                                className="mt-1 [&_[cmdk-group-heading]]:px-2.5 [&_[cmdk-group-heading]]:py-1.5 [&_[cmdk-group-heading]]:text-[11px] [&_[cmdk-group-heading]]:font-bold [&_[cmdk-group-heading]]:uppercase [&_[cmdk-group-heading]]:tracking-wider [&_[cmdk-group-heading]]:text-muted"
                            >
                                {navItems.map((item) => (
                                    <Command.Item
                                        key={`${item.groupTitle}-${item.label}`}
                                        value={`${item.label} ${item.groupTitle} ${item.routeName ?? ''}`}
                                        onSelect={() => {
                                            if (item.href) {
                                                navigateTo(
                                                    item.href,
                                                    item.routeName,
                                                );
                                            }
                                        }}
                                        className="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-sm text-ink transition aria-selected:bg-primary/10 aria-selected:text-primary"
                                    >
                                        <span className="flex min-w-0 items-center gap-2.5">
                                            <Icon
                                                name={item.icon}
                                                className="h-4 w-4 shrink-0 text-slate-500"
                                            />
                                            <span className="truncate font-medium">
                                                {item.label}
                                            </span>
                                        </span>
                                        <span className="flex shrink-0 items-center gap-2">
                                            {item.badge > 0 && (
                                                <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">
                                                    {item.badge > 99
                                                        ? '99+'
                                                        : item.badge}
                                                </span>
                                            )}
                                            <span className="text-xs text-muted">
                                                {item.groupTitle}
                                            </span>
                                        </span>
                                    </Command.Item>
                                ))}
                            </Command.Group>
                        )}

                        {ingredients.length > 0 && (
                            <Command.Group
                                heading="Bahan Baku"
                                className="mt-1 [&_[cmdk-group-heading]]:px-2.5 [&_[cmdk-group-heading]]:py-1.5 [&_[cmdk-group-heading]]:text-[11px] [&_[cmdk-group-heading]]:font-bold [&_[cmdk-group-heading]]:uppercase [&_[cmdk-group-heading]]:tracking-wider [&_[cmdk-group-heading]]:text-muted"
                            >
                                {ingredients.map((item) => {
                                    const showStock =
                                        canViewStock &&
                                        item.current_stock !== undefined;
                                    const isLow =
                                        showStock &&
                                        Number(item.current_stock) <=
                                            Number(item.minimum_stock ?? 0);
                                    return (
                                        <Command.Item
                                            key={`ing-${item.id}`}
                                            value={`bahan ${item.name} ${item.category ?? ''} ${query}`}
                                            onSelect={() =>
                                                navigateTo(
                                                    route(
                                                        'ingredients.show',
                                                        item.id,
                                                    ),
                                                    'ingredients.show',
                                                )
                                            }
                                            className="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-sm text-ink transition aria-selected:bg-primary/10 aria-selected:text-primary"
                                        >
                                            <span className="flex min-w-0 items-center gap-2.5">
                                                <Icon
                                                    name="package"
                                                    className="h-4 w-4 shrink-0 text-slate-500"
                                                />
                                                <span className="truncate font-medium">
                                                    {item.name}
                                                </span>
                                            </span>
                                            {showStock && (
                                                <span
                                                    className={`shrink-0 text-xs font-medium ${
                                                        isLow
                                                            ? 'text-warning-text'
                                                            : 'text-muted'
                                                    }`}
                                                >
                                                    Stok{' '}
                                                    {QTY_FMT.format(
                                                        item.current_stock!,
                                                    )}{' '}
                                                    {item.unit}
                                                </span>
                                            )}
                                        </Command.Item>
                                    );
                                })}
                            </Command.Group>
                        )}

                    </Command.List>

                    <div className="flex items-center justify-between border-t border-line bg-slate-50/80 px-4 py-2 text-[11px] text-muted">
                        <span>
                            {hasLiveResults
                                ? 'Menampilkan hasil pencarian langsung katalog bahan baku'
                                : 'Ketik minimal 2 huruf untuk mencari bahan baku (SKU)'}
                        </span>
                        <span className="hidden items-center gap-1 sm:inline-flex">
                            <kbd className="rounded border border-line bg-white px-1 py-0.5 font-mono text-[10px]">
                                ↑↓
                            </kbd>
                            <span>pilih</span>
                            <kbd className="ml-1 rounded border border-line bg-white px-1 py-0.5 font-mono text-[10px]">
                                Enter
                            </kbd>
                            <span>buka</span>
                        </span>
                    </div>
                </Command>
            </DialogContent>
        </Dialog>
    );
}
