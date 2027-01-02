import { router, usePage } from '@inertiajs/react';
import { Command } from 'cmdk';
import { useEffect, useMemo, useRef, useState } from 'react';
import Badge from '@/Components/Ui/Badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { shouldUseInertiaNavigation } from '@/lib/navigation';
import { getSupplyOrderStatus } from '@/lib/statuses';

export interface CommandPaletteProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRestoreFocus?: () => void;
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

interface LookupOrder {
    id: number;
    order_number: string;
    nota_number: string | null;
    external_po_number: string | null;
    customer_name?: string;
    status: string;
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

const LOOKUP_GROUP_CLASS =
    'mt-1 [&_[cmdk-group-heading]]:px-2.5 [&_[cmdk-group-heading]]:py-1.5 [&_[cmdk-group-heading]]:text-[11px] [&_[cmdk-group-heading]]:font-bold [&_[cmdk-group-heading]]:uppercase [&_[cmdk-group-heading]]:tracking-wider [&_[cmdk-group-heading]]:text-muted';

export default function CommandPalette({
    open,
    onOpenChange,
    onRestoreFocus,
}: CommandPaletteProps) {
    const { auth, navigation, navBadges, migratedRoutes } = usePage().props;
    const [query, setQuery] = useState('');
    const [loadingLookup, setLoadingLookup] = useState(false);
    const [ingredients, setIngredients] = useState<LookupIngredient[]>([]);
    const [orders, setOrders] = useState<LookupOrder[]>([]);
    const navigatingRef = useRef(false);

    const canSearchIngredients = Boolean(auth.permissions['ingredients.view']);
    const canSearchStaffOrders = Boolean(auth.permissions['ptmas.orders.view']);
    const canSearchPortalOrders =
        !canSearchStaffOrders && Boolean(auth.permissions['portal.access']);
    const canSearchOrders = canSearchStaffOrders || canSearchPortalOrders;
    const canRunLiveSearch = canSearchIngredients || canSearchOrders;

    const navItems = useMemo(
        () =>
            navigation.groups.flatMap((group) =>
                group.items
                    .filter((item) => item.available && item.href)
                    .map((item) => {
                        const badgeLookup =
                            item.badgeKey === undefined
                                ? item.routeName
                                : item.badgeKey;

                        return {
                            ...item,
                            groupTitle: group.title,
                            badge: badgeLookup
                                ? (navBadges?.[badgeLookup] ?? 0)
                                : 0,
                        };
                    }),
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
        if (open) {
            navigatingRef.current = false;
            return;
        }
        setQuery('');
        setIngredients([]);
        setOrders([]);
        setLoadingLookup(false);
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const trimmed = query.trim();
        setIngredients([]);
        setOrders([]);

        if (trimmed.length < 2 || !canRunLiveSearch) {
            setLoadingLookup(false);
            return;
        }

        setLoadingLookup(true);
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            const fetchList = async <T,>(url: string): Promise<T[]> => {
                try {
                    const res = await fetch(url, {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    });
                    if (!res.ok || controller.signal.aborted) {
                        return [];
                    }
                    const json = (await res.json()) as { data?: unknown };
                    if (controller.signal.aborted || !Array.isArray(json.data)) {
                        return [];
                    }
                    return json.data as T[];
                } catch {
                    return [];
                }
            };

            const orderLookupRoute = canSearchStaffOrders
                ? 'lookup.orders'
                : 'portal.orders.lookup';

            try {
                const [nextIngredients, nextOrders] = await Promise.all([
                    canSearchIngredients
                        ? fetchList<LookupIngredient>(
                              route('lookup.ingredients', {
                                  q: trimmed,
                                  limit: 5,
                              }),
                          )
                        : Promise.resolve<LookupIngredient[]>([]),
                    canSearchOrders
                        ? fetchList<LookupOrder>(
                              route(orderLookupRoute, {
                                  q: trimmed,
                                  limit: 5,
                              }),
                          )
                        : Promise.resolve<LookupOrder[]>([]),
                ]);

                if (controller.signal.aborted) {
                    return;
                }

                setIngredients(
                    nextIngredients.filter(
                        (item) =>
                            typeof item?.id === 'number' &&
                            typeof item?.name === 'string',
                    ),
                );
                setOrders(
                    nextOrders.filter(
                        (item) =>
                            typeof item?.id === 'number' &&
                            typeof item?.order_number === 'string',
                    ),
                );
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
    }, [
        open,
        query,
        canRunLiveSearch,
        canSearchIngredients,
        canSearchOrders,
        canSearchStaffOrders,
    ]);

    const navigateTo = (href: string, routeName?: string | null) => {
        navigatingRef.current = true;
        onOpenChange(false);

        if (shouldUseInertiaNavigation(migratedRoutes, routeName, href)) {
            router.visit(href);
            return;
        }

        window.location.assign(href);
    };

    const hasLiveResults = ingredients.length > 0 || orders.length > 0;
    const trimmedQuery = query.trim();
    const orderDetailRouteName = canSearchStaffOrders
        ? 'supply-orders.show'
        : 'portal.orders.show';
    const searchPlaceholder = canSearchIngredients
        ? 'Cari halaman, aksi, bahan baku, no. order, atau nota...'
        : 'Cari halaman, aksi, no. pesanan, PO, atau nota...';
    const searchDescription = canSearchIngredients
        ? 'Ketik nama halaman, aksi cepat, bahan baku SKU, nomor order, atau nomor nota untuk berpindah secara instan.'
        : 'Ketik nama halaman, aksi cepat, nomor pesanan, nomor PO, atau nomor nota milik rumah sakit Anda.';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className="max-w-xl overflow-hidden p-0"
                onCloseAutoFocus={(event) => {
                    if (!navigatingRef.current && onRestoreFocus) {
                        event.preventDefault();
                        onRestoreFocus();
                    }
                }}
            >
                <DialogTitle className="sr-only">
                    Pencarian Cepat Navigasi &amp; Data PT MAS
                </DialogTitle>
                <DialogDescription className="sr-only">
                    {searchDescription}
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
                            placeholder={searchPlaceholder}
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

                        {/* Keep async groups mounted while open so cmdk v1.1.1 never sorts an unmounted group ID. */}
                        {canSearchOrders && (
                            <Command.Group
                                key="lookup-orders"
                                heading="Pesanan & Nota"
                                className={
                                    orders.length > 0
                                        ? LOOKUP_GROUP_CLASS
                                        : 'hidden'
                                }
                            >
                                {orders.map((order) => {
                                    const statusMeta = getSupplyOrderStatus(
                                        order.status,
                                    );
                                    const metaParts = [
                                        order.nota_number
                                            ? `Nota: ${order.nota_number}`
                                            : null,
                                        order.external_po_number
                                            ? `PO RS: ${order.external_po_number}`
                                            : null,
                                        canSearchStaffOrders &&
                                        order.customer_name
                                            ? order.customer_name
                                            : null,
                                    ].filter(Boolean);

                                    return (
                                        <Command.Item
                                            key={`ord-${order.id}`}
                                            value={`pesanan order nota ${order.order_number} ${order.nota_number ?? ''} ${order.external_po_number ?? ''} ${order.customer_name ?? ''} ${trimmedQuery}`}
                                            onSelect={() =>
                                                navigateTo(
                                                    route(
                                                        orderDetailRouteName,
                                                        order.id,
                                                    ),
                                                    orderDetailRouteName,
                                                )
                                            }
                                            className="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-sm text-ink transition aria-selected:bg-primary/10 aria-selected:text-primary"
                                        >
                                            <span className="flex min-w-0 items-center gap-2.5">
                                                <Icon
                                                    name="file"
                                                    className="h-4 w-4 shrink-0 text-slate-500"
                                                />
                                                <span className="min-w-0">
                                                    <span className="block truncate font-mono text-xs font-semibold tabular-nums">
                                                        {order.order_number}
                                                    </span>
                                                    {metaParts.length > 0 && (
                                                        <span className="block truncate text-xs text-muted">
                                                            {metaParts.join(
                                                                ' · ',
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                            </span>
                                            <Badge
                                                variant={statusMeta.variant}
                                                className="shrink-0"
                                            >
                                                {statusMeta.label}
                                            </Badge>
                                        </Command.Item>
                                    );
                                })}
                            </Command.Group>
                        )}

                        {canSearchIngredients && (
                            <Command.Group
                                key="lookup-ingredients"
                                heading="Bahan Baku"
                                className={
                                    ingredients.length > 0
                                        ? LOOKUP_GROUP_CLASS
                                        : 'hidden'
                                }
                            >
                                {ingredients.map((item) => {
                                    const hasStock =
                                        typeof item.current_stock ===
                                            'number' &&
                                        typeof item.minimum_stock === 'number';
                                    const isLow =
                                        hasStock &&
                                        Number(item.current_stock) <=
                                            Number(item.minimum_stock);
                                    return (
                                        <Command.Item
                                            key={`ing-${item.id}`}
                                            value={`bahan ${item.name} ${item.category ?? ''} ${trimmedQuery}`}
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
                                            {hasStock ? (
                                                <span
                                                    className={`shrink-0 text-xs font-medium ${
                                                        isLow
                                                            ? 'text-warning-text'
                                                            : 'text-muted'
                                                    }`}
                                                >
                                                    Stok{' '}
                                                    {QTY_FMT.format(
                                                        item.current_stock ?? 0,
                                                    )}{' '}
                                                    {item.unit}
                                                </span>
                                            ) : (
                                                <span className="shrink-0 text-xs text-muted">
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
                                ? canSearchIngredients
                                    ? 'Menampilkan hasil pencarian langsung pesanan, nota, dan bahan baku'
                                    : 'Menampilkan hasil pencarian langsung pesanan dan nota RS Anda'
                                : canSearchIngredients
                                  ? 'Ketik minimal 2 karakter untuk mencari bahan baku, no. order, atau nota'
                                  : 'Ketik minimal 2 karakter untuk mencari no. pesanan, PO, atau nota RS'}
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
