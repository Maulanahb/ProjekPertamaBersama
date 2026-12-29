import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { DateInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import NotaInvoiceTabs from '@/Components/Navigation/NotaInvoiceTabs';
import BelanjaPackingWorkspace, {
    type ShoppingLine,
    type ShoppingOrder,
} from '@/Components/Shopping/BelanjaPackingWorkspace';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';
import ReceiptForm from '@/Pages/MaterialReceipts/ReceiptForm';
import type { ReceiptCreateProps } from '@/types/inventory';

type Line = ShoppingLine;
type Order = ShoppingOrder;

type CustomerFilterOption = {
    id: number;
    name: string;
    city?: string | null;
};

type Source = {
    id: number;
    sku: number;
    name: string;
    receipt: string;
    date: string;
    unit: string;
    remaining: number;
    earlier: boolean;
    destinations: { id: number; order_number: string; quantity: number }[];
};

type RecentReceiptRow = {
    id: number;
    receipt_number: string;
    receipt_date: string | null;
    supplier_name: string | null;
    po_number: string | null;
    status: string;
    status_short_label: string;
    status_variant: 'info' | 'success' | 'warning' | 'danger' | 'neutral';
    ingredient_names: string[];
    good_quantity: number;
    damaged_quantity: number;
    total_amount?: number;
};

type Props = {
    rows: Order[];
    mode?: 'rs' | 'stock';
    purchaseForm?: ReceiptCreateProps;
    recentReceipts?: RecentReceiptRow[];
    customers?: CustomerFilterOption[];
    selectedCustomerId?: string;
    activeOrderId?: number | null;
    initialSearch?: string;
    today: string;
    tomorrow: string;
    from: string;
    to: string;
    all: boolean;
    overdue?: boolean;
    overdueCount?: number;
    upcomingCount?: number;
    sources: Source[];
    admin: boolean;
    canInputMarketPrice?: boolean;
};

type ViewMode = 'per_rs' | 'gabungan';

type CombinedOrigin = {
    orderId: number;
    lineId: number;
    customerKey: string;
    rsName: string;
    po: string;
    number: string;
    notaCategory: string | null;
    orderUrl: string;
    need: number;
    reserved: number;
    remaining: number;
};

type CombinedItem = {
    key: string;
    day: string;
    sku: number | null;
    name: string;
    unit: string;
    need: number;
    reserved: number;
    remaining: number;
    origins: CombinedOrigin[];
};

type DateHospitalGroup = {
    date: string;
    hospitals: {
        customerKey: string;
        rsName: string;
        orders: Order[];
    }[];
};

const pillBtn =
    'inline-flex min-h-9 items-center justify-center gap-1.5 rounded-full border border-outline bg-white px-3.5 text-xs font-medium text-ink transition-colors duration-150 hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-not-allowed disabled:opacity-50';
const pillActive =
    'inline-flex min-h-9 items-center justify-center gap-1.5 rounded-full border border-primary/40 bg-[#E4EDF9] px-3.5 text-xs font-semibold text-[#24457A] transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500';

const toMilli = (n: number) => Math.round(n * 1000);
const fromMilli = (m: number) => m / 1000;
const fmt = (n: number) => n.toLocaleString('id-ID', { maximumFractionDigits: 3 });
const formatDate = (s: string) => s.slice(0, 10).split('-').reverse().join('/');
const orderTitle = (o: Order) => o.po + (o.number === o.po ? '' : ' · ' + o.number);
const fullOrderLabel = (o: Order) =>
    `${o.rs ?? 'Tanpa RS'} · ${orderTitle(o)}${o.nota_category ? ` (${o.nota_category})` : ''}`;
const leftQty = (line: Line) => fromMilli(toMilli(line.quantity) - toMilli(line.reserved));
const formatItemUnit = (name: string, unit: string) => {
    const cleanName = name.trim();
    const cleanUnit = unit.trim();
    return cleanUnit && cleanName.toLowerCase().endsWith(cleanUnit.toLowerCase()) ? cleanName : `${cleanName} · ${cleanUnit}`;
};
const remainingText = (value: number, unit: string, prefix = 'Sisa') =>
    value < 0 ? `Alokasi berlebih ${fmt(Math.abs(value))} ${unit}` : `${prefix} ${fmt(value)} ${unit}`;

function compareStrings(a: string, b: string): number {
    return a.localeCompare(b, 'id', { sensitivity: 'base' });
}

function sortLines(lines: Line[]): Line[] {
    return [...lines].sort(
        (a, b) => compareStrings(a.name, b.name) || compareStrings(a.unit, b.unit) || a.id - b.id,
    );
}

function sortOrders(ordersList: Order[]): Order[] {
    return [...ordersList].sort(
        (a, b) =>
            a.date.localeCompare(b.date) ||
            compareStrings(a.rs ?? '', b.rs ?? '') ||
            compareStrings(a.po, b.po) ||
            compareStrings(a.number, b.number) ||
            a.id - b.id,
    );
}

/**
 * Pengelompokan deterministik: tanggal -> RS -> PO -> barang.
 */
function groupOrdersByDateAndCustomer(ordersList: Order[]): DateHospitalGroup[] {
    const sorted = sortOrders(ordersList);
    const dateMap = new Map<
        string,
        Map<string, { customerKey: string; rsName: string; orders: Order[] }>
    >();

    for (const order of sorted) {
        if (!dateMap.has(order.date)) {
            dateMap.set(order.date, new Map());
        }
        const rsMap = dateMap.get(order.date)!;
        const customerKey = order.customer_id !== null ? `customer-${order.customer_id}` : `order-${order.id}`;
        if (!rsMap.has(customerKey)) {
            rsMap.set(customerKey, {
                customerKey,
                rsName: order.rs ?? 'Tanpa RS',
                orders: [],
            });
        }
        rsMap.get(customerKey)!.orders.push({
            ...order,
            lines: sortLines(order.lines),
        });
    }

    return Array.from(dateMap.entries()).map(([date, rsMap]) => ({
        date,
        hospitals: Array.from(rsMap.values()),
    }));
}

/**
 * Agregasi Gabungan deterministik memakai milli-unit bulat (dipakai bersama oleh layar, cetak, dan TXT).
 */
function aggregateCombinedItems(ordersList: Order[]): CombinedItem[] {
    const sorted = sortOrders(ordersList);
    const groups = new Map<
        string,
        {
            key: string;
            day: string;
            sku: number | null;
            name: string;
            unit: string;
            needMilli: number;
            reservedMilli: number;
            origins: CombinedOrigin[];
        }
    >();

    for (const order of sorted) {
        for (const line of sortLines(order.lines)) {
            const key = [order.date, line.sku ?? `line-${line.id}`, line.unit].join(':');
            const needMilli = toMilli(line.quantity);
            const reservedMilli = toMilli(line.reserved);
            const customerKey = order.customer_id !== null ? `customer-${order.customer_id}` : `order-${order.id}`;

            if (!groups.has(key)) {
                groups.set(key, {
                    key,
                    day: order.date,
                    sku: line.sku,
                    name: line.name,
                    unit: line.unit,
                    needMilli: 0,
                    reservedMilli: 0,
                    origins: [],
                });
            }

            const entry = groups.get(key)!;
            entry.needMilli += needMilli;
            entry.reservedMilli += reservedMilli;
            entry.origins.push({
                orderId: order.id,
                lineId: line.id,
                customerKey,
                rsName: order.rs ?? 'Tanpa RS',
                po: order.po,
                number: order.number,
                notaCategory: order.nota_category ?? null,
                orderUrl: order.order_url ?? `/supply-orders/${order.id}`,
                need: fromMilli(needMilli),
                reserved: fromMilli(reservedMilli),
                remaining: fromMilli(needMilli - reservedMilli),
            });
        }
    }

    return Array.from(groups.values())
        .map((entry) => ({
            key: entry.key,
            day: entry.day,
            sku: entry.sku,
            name: entry.name,
            unit: entry.unit,
            need: fromMilli(entry.needMilli),
            reserved: fromMilli(entry.reservedMilli),
            remaining: fromMilli(entry.needMilli - entry.reservedMilli),
            origins: entry.origins,
        }))
        .sort(
            (a, b) =>
                a.day.localeCompare(b.day) ||
                compareStrings(a.name, b.name) ||
                String(a.sku ?? '').localeCompare(String(b.sku ?? '')) ||
                compareStrings(a.unit, b.unit),
        );
}

function Stock({ line, order }: { line: Line; order: Order }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const submittingRef = useRef(false);
    const [error, setError] = useState('');
    const max = Math.min(line.quantity, fromMilli(toMilli(line.free) + toMilli(line.reserved)));
    if (!max && line.reserved <= 0) return null;

    return (
        <div className="mt-1.5 print:hidden">
            <button
                type="button"
                className="text-xs font-semibold text-blue-700 hover:underline"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                {line.reserved > 0 ? 'Ubah cadangan' : 'Gunakan stok'} · {fmt(line.free)} {line.unit} bebas
            </button>
            {open && (
                <form
                    className="mt-2 space-y-2 rounded-xl border border-line bg-white p-3.5 text-xs"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (submittingRef.current || busy) return;
                        submittingRef.current = true;
                        setBusy(true);
                        setError('');
                        router.post(
                            '/shopping-list/' + order.id + '/reserve',
                            {
                                line: line.id,
                                quantity: String(new FormData(e.currentTarget).get('quantity')),
                                needed: line.quantity,
                                reserved: line.reserved,
                                free: line.free,
                                checked: true,
                            },
                            {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                                onError: (errors) => setError(String(Object.values(errors)[0])),
                                onFinish: () => {
                                    submittingRef.current = false;
                                    setBusy(false);
                                },
                            },
                        );
                    }}
                >
                    <p className="text-muted">
                        Saldo gudang · {line.incoming ? 'Terakhir masuk ' + formatDate(line.incoming) : 'Tanggal masuk belum tercatat'} · Stok bebas hanya berkurang setelah dikonfirmasi.
                    </p>
                    <label className="block font-medium text-ink">
                        Total cadangan untuk PO ini ({line.unit})
                        <input
                            key={max + ':' + line.reserved}
                            name="quantity"
                            type="number"
                            required
                            min="0"
                            max={max}
                            step="0.001"
                            defaultValue={line.reserved > 0 ? line.reserved : max}
                            className="mt-1 block w-32 rounded-lg border border-outline bg-white px-3 py-1.5 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        />
                    </label>
                    <p className="text-muted">Kurangi angka untuk memakai sebagian. Isi 0 untuk melepas cadangan.</p>
                    <label className="flex items-start gap-2">
                        <input required type="checkbox" className="mt-0.5" />
                        <span>Saya sudah memeriksa jumlah dan memastikan stok yang dipakai layak serta belum kedaluwarsa.</span>
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <button type="submit" className={pillActive} disabled={busy}>
                            {busy ? 'Menyimpan...' : 'Konfirmasi Cadangan'}
                        </button>
                        <button className={pillBtn} type="button" onClick={() => setOpen(false)}>
                            Batal
                        </button>
                    </div>
                </form>
            )}
            {error && (
                <p role="alert" className="mt-1 text-xs text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}

function Allocation({ sources, chosen, rows, purchaseHref }: Pick<Props, 'sources' | 'rows'> & { chosen: Order[]; purchaseHref: string }) {
    const [id, setId] = useState('');
    const [manual, setManual] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const submittingRef = useRef(false);
    const [error, setError] = useState('');
    const source = sources.find((s) => String(s.id) === id);
    const eligible = (l: Line) => l.sku === source?.sku && l.unit === source?.unit && leftQty(l) > 0;
    const parts = sortOrders(chosen).flatMap((order) =>
        sortLines(order.lines)
            .filter(eligible)
            .map((line) => ({ order, line })),
    );
    const limit = Math.min(source?.remaining ?? 0, parts[0]?.line.free ?? 0);
    const days = new Map<string, number>();
    for (const p of parts) {
        days.set(p.order.date, fromMilli(toMilli(days.get(p.order.date) ?? 0) + toMilli(leftQty(p.line))));
    }
    let balanceMilli = toMilli(limit);
    const preview = parts.map(({ order, line }) => ({
        order,
        line,
        need: leftQty(line),
    }));
    const proposals = new Map<string, boolean>();
    for (const [day, total] of days) {
        const totalMilli = toMilli(total);
        proposals.set(day, totalMilli <= balanceMilli);
        balanceMilli = Math.max(0, balanceMilli - totalMilli);
    }
    const entries = preview.map(({ order, line, need }) => ({
        order: order.id,
        id: line.id,
        open: need,
        qty: Number(manual[line.id] ?? (proposals.get(order.date) ? need : 0)),
    }));
    const total = fromMilli(entries.reduce((n, r) => n + toMilli(Number.isFinite(r.qty) ? r.qty : 0), 0));
    const earlier =
        source?.earlier ||
        rows.some((o) => o.date < (parts[0]?.order.date ?? '') && !chosen.includes(o) && o.lines.some(eligible));

    return (
        <div className="rounded-xl border border-line bg-[#F8FAFC] p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-semibold text-ink">
                    Alokasi pembelian · {sources.filter((s) => s.remaining > 0).length} baris nota bersisa
                </p>
                <AppLink
                    href={purchaseHref}
                    routeName="material-receipts.create"
                    className="text-xs font-semibold text-blue-700 hover:underline"
                >
                    Catat Pembelian
                </AppLink>
            </div>
            <p className="mt-1 text-xs text-muted">
                Hanya penerimaan kondisi baik yang sudah dikonfirmasi gudang. Alokasi dibatasi sisa nota dan saldo bebas bersama (tidak dihitung ganda).
            </p>
            <select
                className="mt-2 block w-full rounded-xl border border-outline bg-white px-3 py-2 text-xs font-medium text-ink focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                aria-label="Nota pembelian"
                value={id}
                onChange={(e) => {
                    setId(e.target.value);
                    setManual({});
                    setError('');
                }}
            >
                <option value="">Pilih nota pembelian dan barang</option>
                {sources.map((s) => (
                    <option key={s.id} value={s.id}>
                        {formatDate(s.date)} · {s.receipt} · {s.name} · {remainingText(s.remaining, s.unit)}
                    </option>
                ))}
            </select>
            {source && (
                <form
                    className="mt-3 space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (submittingRef.current || busy || total <= 0 || total > limit) return;
                        submittingRef.current = true;
                        setBusy(true);
                        router.post(
                            '/shopping-list/allocate',
                            { detail: source.id, remaining: source.remaining, rows: entries },
                            {
                                preserveScroll: true,
                                onError: (errors) => setError(String(Object.values(errors)[0])),
                                onSuccess: () => {
                                    setManual({});
                                    setError('');
                                    setId('');
                                },
                                onFinish: () => {
                                    submittingRef.current = false;
                                    setBusy(false);
                                },
                            },
                        );
                    }}
                >
                    {source.destinations.map((d, i) => (
                        <p key={i} className="text-xs text-muted">
                            Sudah dialokasikan ke {d.order_number} · {fmt(Number(d.quantity))} {source.unit}
                        </p>
                    ))}
                    {earlier && (
                        <p role="alert" className="text-xs font-medium text-amber-800">
                            Ada PO lebih awal di luar pilihan. Pilihan Anda tetap dipertahankan.
                        </p>
                    )}
                    {!parts.length ? (
                        <p className="text-xs text-muted">Tidak ada kebutuhan yang cocok pada PO terpilih.</p>
                    ) : (
                        <>
                            <p className="text-xs text-muted">
                                Prioritas tanggal kirim terdekat. Jika stok kurang untuk satu tanggal, bagi manual pada tanggal tersebut.
                            </p>
                            {preview.map(({ order, line, need }, i) => (
                                <label
                                    key={line.id}
                                    className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2 text-xs"
                                >
                                    <span className="min-w-0">
                                        {formatDate(order.date)} · {fullOrderLabel(order)} · Kurang {fmt(need)} {line.unit}
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="number"
                                            className="w-24 rounded-lg border border-outline bg-white px-2.5 py-1 text-right text-xs tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                            required
                                            min="0"
                                            max={need}
                                            step="0.001"
                                            value={manual[line.id] ?? entries[i].qty}
                                            onChange={(e) => setManual({ ...manual, [line.id]: e.target.value })}
                                        />
                                        <span className={need - entries[i].qty < 0 ? 'font-semibold text-red-700' : 'text-muted'}>
                                            {remainingText(fromMilli(toMilli(need) - toMilli(entries[i].qty)), line.unit)}
                                        </span>
                                    </div>
                                </label>
                            ))}
                            <p className="text-xs tabular-nums">
                                Alokasi {fmt(total)} dari {fmt(limit)} {source.unit} tersedia ·{' '}
                                <span className={source.remaining - total < 0 ? 'font-semibold text-red-700' : undefined}>
                                    {remainingText(fromMilli(toMilli(source.remaining) - toMilli(total)), source.unit, 'Sisa nota')}
                                </span>
                            </p>
                            <button type="submit" className={pillActive} disabled={busy || total <= 0 || total > limit}>
                                {busy ? 'Menyimpan...' : 'Simpan pembagian'}
                            </button>
                        </>
                    )}
                    {error && (
                        <p role="alert" className="text-xs text-red-700">
                            {error}
                        </p>
                    )}
                </form>
            )}
        </div>
    );
}

export default function ShoppingList({
    rows,
    mode = 'rs',
    purchaseForm,
    recentReceipts = [],
    customers = [],
    selectedCustomerId = '',
    activeOrderId = null,
    initialSearch = '',
    today,
    tomorrow,
    from,
    to,
    all,
    overdue = false,
    overdueCount = 0,
    upcomingCount = 0,
    sources,
    admin,
    canInputMarketPrice,
}: Props) {
    const isStockMode = mode === 'stock';
    const allowMarketPrice = canInputMarketPrice ?? admin;
    const [viewMode, setViewMode] = useState<ViewMode>('per_rs');
    const viewTabRefs = useRef<Partial<Record<ViewMode, HTMLButtonElement | null>>>({});
    const viewModes: readonly ViewMode[] = ['per_rs', 'gabungan'];

    const handleViewModeKeyDown = (event: KeyboardEvent<HTMLButtonElement>, currentIndex: number) => {
        let nextIndex: number | null = null;
        if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % viewModes.length;
        else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + viewModes.length) % viewModes.length;
        else if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = viewModes.length - 1;

        if (nextIndex !== null) {
            event.preventDefault();
            const nextMode = viewModes[nextIndex];
            setViewMode(nextMode);
            viewTabRefs.current[nextMode]?.focus();
        }
    };

    const [showDatePicker, setShowDatePicker] = useState(
        !all && !overdue && (from !== today || to !== today) && (from !== tomorrow || to !== tomorrow),
    );
    const [showPoPicker, setShowPoPicker] = useState(false);
    const [showAllocation, setShowAllocation] = useState(false);
    const [query, setQuery] = useState(initialSearch);
    const [selected, setSelected] = useState<number[]>(() => rows.filter((o) => o.selected).map((o) => o.id));
    const [savingSelection, setSavingSelection] = useState(false);
    const [openPackingOrderId, setOpenPackingOrderId] = useState<number | null>(() => {
        if (activeOrderId && rows.some((r) => r.id === activeOrderId)) {
            return activeOrderId;
        }
        return rows.length > 0 ? rows[0].id : null;
    });
    const [liveEstimate, setLiveEstimate] = useState<{
        totalSell: number;
        totalBuy: number;
        diff: number;
        complete: boolean;
    } | null>(null);
    const handleEstimateChange = useCallback(
        (est: { totalSell: number; totalBuy: number; diff: number; complete: boolean } | null) => {
            setLiveEstimate(est);
        },
        [],
    );

    const rowsSignature = `${from}|${to}|${all ? 1 : 0}|${overdue ? 1 : 0}|${selectedCustomerId}|${rows.map((r) => `${r.id}:${r.selected ? 1 : 0}`).join(',')}`;
    const prevRowsSignatureRef = useRef(rowsSignature);
    useEffect(() => {
        if (prevRowsSignatureRef.current !== rowsSignature) {
            prevRowsSignatureRef.current = rowsSignature;
            setSelected(rows.filter((o) => o.selected).map((o) => o.id));
        }
        if (activeOrderId && rows.some((r) => r.id === activeOrderId)) {
            setOpenPackingOrderId(activeOrderId);
        } else if (rows.length > 0) {
            setOpenPackingOrderId((prev) => (prev && rows.some((r) => r.id === prev) ? prev : rows[0].id));
        } else {
            setOpenPackingOrderId(null);
        }
    }, [rowsSignature, rows, activeOrderId, selectedCustomerId]);

    useEffect(() => {
        setQuery(initialSearch);
    }, [initialSearch, from, to, all, overdue, selectedCustomerId]);

    const draftContextKey = `${overdue ? 'overdue' : all ? 'all' : `${from}:${to}`}:rs-${selectedCustomerId || 'all'}`;
    const validOrderIds = useMemo(() => new Set(rows.map((r) => r.id)), [rows]);
    const selectionDraftData = useMemo(() => ({ selectedIds: selected }), [selected]);
    const allRowsSelectionDirty = rows.some((o) => selected.includes(o.id) !== o.selected);

    const {
        clearDraft: clearSelectionDraft,
        discardDraft: discardSelectionDraft,
        notice: selectionDraftNotice,
    } = useFormDraft<{ selectedIds: number[] }>({
        key: `shopping-list:selection:${draftContextKey}`,
        data: selectionDraftData,
        dirty: allRowsSelectionDirty,
        version: rowsSignature,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object' || !Array.isArray(saved.selectedIds)) {
                return;
            }
            const nextIds = Array.from(
                new Set(
                    saved.selectedIds.filter(
                        (id): id is number => typeof id === 'number' && validOrderIds.has(id),
                    ),
                ),
            );
            setSelected(nextIds);
        },
        onDiscard: () => {
            setSelected(rows.filter((o) => o.selected).map((o) => o.id));
        },
    });

    const visitShoppingList = (params: Record<string, string | number | undefined>) => {
        const clean: Record<string, string | number> = {};
        for (const [k, v] of Object.entries(params)) {
            if (v !== undefined && v !== '') {
                clean[k] = v;
            }
        }
        router.get('/shopping-list', clean, { preserveScroll: true });
    };

    const handleHospitalChange = (nextCustomerId: string) => {
        const nextParams: Record<string, string | number | undefined> = {
            mode: isStockMode ? 'stock' : undefined,
            customer_id: nextCustomerId || undefined,
        };
        if (!isStockMode) {
            if (overdue) {
                nextParams.overdue = 1;
            } else if (all) {
                nextParams.all = 1;
            } else if (from !== today || to !== today) {
                nextParams.from = from;
                nextParams.to = to;
            }
        }
        visitShoppingList(nextParams);
    };

    const activePackingOrder = openPackingOrderId
        ? rows.find((r) => r.id === openPackingOrderId) ?? null
        : null;

    const notaNextHref = selectedCustomerId
        ? `/supply-orders?tab=nota&customer_id=${encodeURIComponent(selectedCustomerId)}`
        : '/supply-orders?tab=nota';

    const sortedRows = sortOrders(rows);
    const q = query.trim().toLowerCase();
    const matches = sortedRows.filter((o) => {
        if (!q) return true;
        return (
            (o.rs ?? '').toLowerCase().includes(q) ||
            o.po.toLowerCase().includes(q) ||
            o.number.toLowerCase().includes(q) ||
            (o.nota_category ?? '').toLowerCase().includes(q)
        );
    });

    const chosen = matches.filter((o) => selected.includes(o.id));
    const purchaseHref = admin ? route('material-receipts.create', chosen.length
        ? { shopping: chosen.map((order) => order.id).join(',') }
        : {}) : '';
    const unselectedMatches = matches.filter((o) => !selected.includes(o.id));
    const selectionDirty = matches.some((o) => selected.includes(o.id) !== o.selected);

    const buildOrderShowHref = (orderId: number): string => {
        const params = new URLSearchParams({ from: 'shopping-list' });
        if (overdue) {
            params.set('sl_overdue', '1');
        } else if (all) {
            params.set('sl_all', '1');
        } else {
            params.set('sl_from', from);
            params.set('sl_to', to);
        }
        if (selectedCustomerId) {
            params.set('sl_customer_id', selectedCustomerId);
        }
        if (query.trim() !== '') {
            params.set('sl_search', query.trim().slice(0, 120));
        }
        return `/supply-orders/${orderId}?${params.toString()}`;
    };

    const dateRsGroups = groupOrdersByDateAndCustomer(matches);
    const chosenDateRsGroups = groupOrdersByDateAndCustomer(chosen);
    const combinedItems = aggregateCombinedItems(chosen);
    const openSourcesCount = sources.filter((s) => s.remaining > 0).length;

    const modeLabel = viewMode === 'per_rs' ? 'Per RS' : 'Gabungan';
    const periodLabel = overdue
        ? 'PO Terlambat'
        : all
          ? 'Semua tanggal'
          : formatDate(from) + (from === to ? '' : ' – ' + formatDate(to));
    const summary =
        unselectedMatches.length > 0
            ? `${modeLabel} · ${periodLabel} · ${chosen.length} dari ${matches.length} PO terpilih`
            : `${modeLabel} · ${periodLabel} · ${matches.length} PO`;

    const isTodayActive = !all && !overdue && from === today && to === today;
    const isTomorrowActive = !all && !overdue && from === tomorrow && to === tomorrow;

    const toggleOrderSelection = (orderId: number, checked: boolean) => {
        setSelected((prev) =>
            checked ? (prev.includes(orderId) ? prev : [...prev, orderId]) : prev.filter((id) => id !== orderId),
        );
    };

    const handleSaveSelection = () => {
        if (savingSelection) return;
        setSavingSelection(true);
        router.post(
            '/shopping-list/selection',
            { scope: matches.map((o) => o.id), selected: chosen.map((o) => o.id) },
            {
                preserveScroll: true,
                preserveState: false,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error) {
                        clearSelectionDraft();
                    }
                },
                onFinish: () => setSavingSelection(false),
            },
        );
    };

    function downloadTxt() {
        const lines: string[] = [`Daftar Belanja PT MAS Supply · ${summary}`];
        if (unselectedMatches.length > 0) {
            lines.push(
                `Catatan: ${unselectedMatches.length} PO tidak dicentang dikecualikan (${unselectedMatches.map(fullOrderLabel).join(', ')})`,
            );
        }

        if (viewMode === 'per_rs') {
            for (const dateGroup of chosenDateRsGroups) {
                lines.push('');
                lines.push(`=== Tanggal Kirim ${formatDate(dateGroup.date)} ===`);
                for (const hospital of dateGroup.hospitals) {
                    lines.push(`-- ${hospital.rsName} (${hospital.orders.length} PO) --`);
                    for (const order of hospital.orders) {
                        const categoryPart = order.nota_category ? ` · Peruntukan: ${order.nota_category}` : '';
                        lines.push(`  [${formatDate(order.date)}] ${orderTitle(order)}${categoryPart}`);
                        for (const line of order.lines) {
                            const buy = leftQty(line);
                            lines.push(
                                `    - ${formatItemUnit(line.name, line.unit)} | Pesan ${fmt(line.quantity)} | Cadangan ${fmt(line.reserved)} | Beli ${fmt(buy)} ${line.unit}`,
                            );
                        }
                    }
                }
            }
        } else {
            for (const item of combinedItems) {
                lines.push('');
                lines.push(
                    [
                        formatDate(item.day),
                        item.name,
                        item.unit,
                        'Pesan ' + fmt(item.need),
                        'Cadangan ' + fmt(item.reserved),
                        'Beli ' + fmt(item.remaining),
                    ].join(' | '),
                );
                for (const origin of item.origins) {
                    const categoryPart = origin.notaCategory ? ` · ${origin.notaCategory}` : '';
                    lines.push(
                        `  - ${origin.rsName} · ${origin.po}${origin.number !== origin.po ? ` (${origin.number})` : ''}${categoryPart}: Pesan ${fmt(origin.need)} · Cadangan ${fmt(origin.reserved)} · Beli ${fmt(origin.remaining)} ${item.unit}`,
                    );
                }
            }
        }

        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([lines.join('\r\n')], { type: 'text/plain;charset=utf-8' }));
        link.download = viewMode === 'per_rs' ? 'daftar-belanja-per-rs.txt' : 'daftar-belanja-gabungan.txt';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }

    const canExport = viewMode === 'per_rs' ? chosenDateRsGroups.length > 0 : combinedItems.length > 0;

    return (
        <ErpLayout title="Belanja & Packing">
            <div className="mb-4 hidden border-b border-line pb-2 print:block">
                <p className="text-base font-bold text-ink">Daftar Belanja &amp; Packing PT MAS Supply</p>
                <p className="text-xs text-muted">{summary}</p>
            </div>

            <PageHeader
                eyebrow="Operasional"
                title="Belanja & Packing"
                subtitle={summary}
                actions={
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <button type="button" className={pillBtn} disabled={!canExport} onClick={downloadTxt}>
                            Unduh TXT
                        </button>
                        <button type="button" className={pillActive} disabled={!canExport} onClick={() => window.print()}>
                            Cetak
                        </button>
                        {admin ? (
                            <>
                                <AppLink
                                    href={purchaseHref}
                                    routeName="material-receipts.create"
                                    className={pillBtn}
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    Catat Pembelian
                                </AppLink>
                                <AppLink
                                    href={notaNextHref}
                                    routeName="supply-orders.index"
                                    className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-primary px-3.5 text-xs font-semibold text-white transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <span>Lanjut ke Nota Harian</span>
                                    <Icon name="arrow-right" className="h-3.5 w-3.5" />
                                </AppLink>
                            </>
                        ) : (
                            <>
                                <AppLink
                                    href="/material-receipts"
                                    routeName="material-receipts.index"
                                    className={pillBtn}
                                >
                                    Penerimaan Bahan
                                </AppLink>
                                <AppLink
                                    href="/stock-cards"
                                    routeName="stock-cards.index"
                                    className={pillBtn}
                                >
                                    Kartu Stok
                                </AppLink>
                                <AppLink
                                    href={notaNextHref}
                                    routeName="supply-orders.index"
                                    className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-primary px-3.5 text-xs font-semibold text-white transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <span>Surat Jalan Hari Ini</span>
                                    <Icon name="arrow-right" className="h-3.5 w-3.5" />
                                </AppLink>
                            </>
                        )}
                    </div>
                }
            />

            {/* Header Rumah Sakit + Estimasi Selisih di Pojok Kanan Atas (Khusus Admin) */}
            <section
                aria-label="Filter Rumah Sakit dan ringkasan selisih"
                className="mb-3 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 sm:flex-row sm:items-center sm:justify-between print:hidden"
            >
                <div className="min-w-0 flex-1">
                    <label
                        htmlFor="shopping-hospital-filter"
                        className="block text-xs font-medium text-muted"
                    >
                        Rumah sakit
                    </label>
                    <select
                        id="shopping-hospital-filter"
                        value={selectedCustomerId}
                        onChange={(e) => handleHospitalChange(e.target.value)}
                        className="mt-1 block w-full max-w-md rounded-xl border border-outline bg-canvas/60 px-3.5 py-2 text-sm font-bold text-ink focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/30"
                    >
                        <option value="">Semua Rumah Sakit</option>
                        {customers.map((rs) => (
                            <option key={rs.id} value={String(rs.id)}>
                                {rs.city ? `${rs.name} (${rs.city})` : rs.name}
                            </option>
                        ))}
                    </select>
                </div>

                {admin && (
                    <div className="shrink-0 text-left sm:text-right">
                        <p className="text-xs font-medium text-muted">
                            {liveEstimate ? 'Estimasi selisih · Admin' : 'Estimasi tagihan · Admin'}
                        </p>
                        <p
                            className={`mt-0.5 text-xl font-bold tabular-nums ${
                                liveEstimate
                                    ? !liveEstimate.complete
                                        ? 'text-emerald-600'
                                        : liveEstimate.diff < 0
                                          ? 'text-danger-text'
                                          : 'text-emerald-600'
                                    : 'text-ink'
                            }`}
                        >
                            {liveEstimate
                                ? liveEstimate.complete
                                    ? formatRupiah(liveEstimate.diff, { signed: true })
                                    : 'Belum lengkap'
                                : formatRupiah(
                                      chosen.reduce(
                                          (sum, o) =>
                                              sum +
                                              o.lines.reduce(
                                                  (ls, l) =>
                                                      ls + Math.round(l.quantity * (l.unit_sell_price ?? 0) * 100) / 100,
                                                  0,
                                              ),
                                          0,
                                      ),
                                  )}
                        </p>
                    </div>
                )}
            </section>

            {/* Tab Terpadu: Admin (3 tab) atau Gudang (2 tab: Belanja & Packing | Surat Jalan Hari Ini) */}
            <NotaInvoiceTabs
                active="belanja"
                mode={admin ? 'admin' : 'gudang'}
                customerId={selectedCustomerId}
            />

            {/* Switch jenis belanja: Pesanan RS vs Untuk Persediaan (menggabungkan Pembelian Bahan Baku) */}
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
                <div
                    role="group"
                    aria-label="Jenis belanja"
                    className="inline-flex rounded-full border border-outline bg-[#F5F7FA] p-1"
                >
                    <button
                        type="button"
                        aria-pressed={!isStockMode}
                        onClick={() =>
                            visitShoppingList({
                                mode: 'rs',
                                customer_id: selectedCustomerId || undefined,
                                ...(overdue ? { overdue: 1 } : all ? { all: 1 } : from !== today || to !== today ? { from, to } : {}),
                            })
                        }
                        className={`min-h-9 rounded-full px-4 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            !isStockMode
                                ? 'bg-primary text-white shadow-sm'
                                : 'text-muted hover:text-ink'
                        }`}
                    >
                        Pesanan RS
                    </button>
                    <button
                        type="button"
                        aria-pressed={isStockMode}
                        onClick={() =>
                            visitShoppingList({
                                mode: 'stock',
                                customer_id: selectedCustomerId || undefined,
                            })
                        }
                        className={`min-h-9 rounded-full px-4 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            isStockMode
                                ? 'bg-primary text-white shadow-sm'
                                : 'text-muted hover:text-ink'
                        }`}
                    >
                        Untuk Persediaan
                    </button>
                </div>

                {isStockMode && (
                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        {admin ? (
                            <>
                                <AppLink
                                    href={route('material-receipts.index')}
                                    routeName="material-receipts.index"
                                    className={pillBtn}
                                >
                                    Riwayat Pembelian
                                </AppLink>
                                <AppLink
                                    href={route('purchase-orders.index')}
                                    routeName="purchase-orders.index"
                                    className={pillBtn}
                                >
                                    Pesanan Vendor
                                </AppLink>
                                <AppLink
                                    href={route('suppliers.index')}
                                    routeName="suppliers.index"
                                    className={pillBtn}
                                >
                                    Daftar &amp; Riwayat Vendor
                                </AppLink>
                            </>
                        ) : (
                            <AppLink
                                href={route('material-receipts.index')}
                                routeName="material-receipts.index"
                                className={pillBtn}
                            >
                                Penerimaan Fisik
                            </AppLink>
                        )}
                    </div>
                )}
            </div>

            {isStockMode ? (
                <div className="space-y-6 print:hidden">
                    <section className="rounded-2xl border border-line bg-white p-5 sm:p-6">
                        <div className="mb-4 border-b border-line pb-3">
                            <h2 className="text-base font-bold text-ink">
                                Pembelian Stok (Untuk Persediaan)
                            </h2>
                            <p className="mt-0.5 text-xs text-muted">
                                Catat pembelian langsung untuk stok gudang tanpa terikat pesanan RS. Bisa foto/unggah nota AI atau isi manual; vendor bersifat opsional.
                            </p>
                        </div>
                        {purchaseForm && <ReceiptForm {...purchaseForm} embedded />}
                    </section>

                    <section className="overflow-hidden rounded-2xl border border-line bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
                            <h2 className="text-sm font-bold text-ink">
                                Riwayat Pembelian &amp; Penerimaan Terbaru
                            </h2>
                            <AppLink
                                href={route('material-receipts.index')}
                                routeName="material-receipts.index"
                                className="text-xs font-semibold text-primary hover:underline"
                            >
                                Lihat Semua
                            </AppLink>
                        </div>
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Riwayat pembelian terbaru"
                            className="table-region"
                        >
                            <table className="w-full min-w-[640px] text-left text-xs">
                                <thead className="border-b border-line bg-slate-50 text-muted">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5">No. Penerimaan</th>
                                        <th scope="col" className="px-4 py-2.5">Tanggal</th>
                                        <th scope="col" className="px-4 py-2.5">Vendor / Sumber</th>
                                        <th scope="col" className="px-4 py-2.5">Bahan</th>
                                        {admin && <th scope="col" className="px-4 py-2.5 text-right">Total</th>}
                                        <th scope="col" className="px-4 py-2.5">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {recentReceipts.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={admin ? 6 : 5}
                                                className="px-4 py-6 text-center text-muted"
                                            >
                                                Belum ada pembelian persediaan yang tercatat.
                                            </td>
                                        </tr>
                                    ) : (
                                        recentReceipts.map((rc) => (
                                            <tr key={rc.id} className="hover:bg-slate-50/70">
                                                <td className="px-4 py-3 font-semibold">
                                                    <AppLink
                                                        href={route('material-receipts.show', rc.id)}
                                                        routeName="material-receipts.show"
                                                        className="text-primary hover:underline"
                                                    >
                                                        {rc.receipt_number}
                                                    </AppLink>
                                                </td>
                                                <td className="px-4 py-3 tabular-nums">
                                                    {formatCompactDate(rc.receipt_date)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {rc.supplier_name ?? 'Tanpa vendor'}
                                                    {rc.po_number && (
                                                        <span className="ml-1.5 text-[11px] text-muted">
                                                            {`· ${rc.po_number}`}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="text-ink">
                                                        {rc.ingredient_names.slice(0, 2).join(', ') || '-'}
                                                        {rc.ingredient_names.length > 2 &&
                                                            ` +${rc.ingredient_names.length - 2} lainnya`}
                                                    </span>
                                                    <span className="ml-1.5 text-[11px] text-muted tabular-nums">
                                                        {`(Baik ${formatDecimal(rc.good_quantity, 3)})`}
                                                    </span>
                                                </td>
                                                {admin && (
                                                    <td className="px-4 py-3 text-right font-mono font-semibold tabular-nums">
                                                        {rc.total_amount !== undefined
                                                            ? formatRupiah(rc.total_amount)
                                                            : '-'}
                                                    </td>
                                                )}
                                                <td className="px-4 py-3">
                                                    <Badge variant={rc.status_variant}>
                                                        {rc.status_short_label}
                                                    </Badge>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            ) : (
                <>
            {upcomingCount > 0 && !all && rows.length === 0 && (
                <div
                    role="status"
                    className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-info-border bg-info-bg px-4 py-3 text-xs text-info-text print:hidden"
                >
                    <span className="font-semibold">
                        {`Ada ${upcomingCount} PO disetujui untuk jadwal kirim berikutnya.`}
                    </span>
                    <button
                        type="button"
                        onClick={() => visitShoppingList({ all: 1, customer_id: selectedCustomerId || undefined })}
                        className="inline-flex min-h-8 items-center rounded-full border border-primary bg-white px-3.5 py-1 font-semibold text-primary hover:bg-primary-soft/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Lihat Semua PO Disetujui
                    </button>
                </div>
            )}

            {/* Panel Terpadu Belanja & Packing Satu Halaman untuk PO Aktif */}
            {activePackingOrder && (
                <BelanjaPackingWorkspace
                    key={activePackingOrder.id}
                    order={activePackingOrder}
                    today={today}
                    admin={admin}
                    canInputMarketPrice={allowMarketPrice}
                    onClose={() => setOpenPackingOrderId(null)}
                    onEstimateChange={handleEstimateChange}
                />
            )}

            {overdue ? (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950 print:hidden">
                    <span className="font-semibold">
                        {`Menampilkan PO terlambat yang belum terkirim (${rows.length} PO).`}
                    </span>
                    <button
                        type="button"
                        className="inline-flex min-h-8 items-center rounded-full border border-amber-700 bg-white px-3.5 py-1 font-semibold text-amber-950 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        onClick={() => visitShoppingList({ customer_id: selectedCustomerId || undefined })}
                    >
                        Kembali ke Hari ini
                    </button>
                </div>
            ) : (
                overdueCount > 0 && (
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-xs text-danger-text print:hidden">
                        <span className="font-semibold">
                            {`Ada ${overdueCount} PO terlambat yang belum terkirim.`}
                        </span>
                        <button
                            type="button"
                            className="inline-flex min-h-8 items-center rounded-full border border-danger-text bg-white px-3.5 py-1 font-semibold text-danger-text hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            onClick={() => visitShoppingList({ overdue: 1, customer_id: selectedCustomerId || undefined })}
                        >
                            Lihat PO Terlambat
                        </button>
                    </div>
                )
            )}

            {/* Bar Kontrol Utama: Tanggal, Mode Per RS | Gabungan, Pilihan PO & Alokasi di Bagian Atas */}
            <section className="mb-5 space-y-3 rounded-2xl border border-line bg-white p-4 text-sm print:hidden">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            className={isTodayActive ? pillActive : pillBtn}
                            onClick={() => {
                                setShowDatePicker(false);
                                visitShoppingList({ customer_id: selectedCustomerId || undefined });
                            }}
                        >
                            {`Hari ini (${formatDate(today)})`}
                        </button>
                        <button
                            type="button"
                            className={isTomorrowActive ? pillActive : pillBtn}
                            onClick={() => {
                                setShowDatePicker(false);
                                visitShoppingList({
                                    from: tomorrow,
                                    to: tomorrow,
                                    customer_id: selectedCustomerId || undefined,
                                });
                            }}
                        >
                            Besok
                        </button>
                        <button
                            type="button"
                            aria-expanded={showDatePicker}
                            className={showDatePicker || (!isTodayActive && !isTomorrowActive && !overdue) ? pillActive : pillBtn}
                            onClick={() => setShowDatePicker((prev) => !prev)}
                        >
                            Pilih tanggal
                        </button>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <div
                            role="tablist"
                            aria-label="Mode tampilan daftar belanja"
                            className="inline-flex w-full gap-1 rounded-full border border-line bg-[#F5F7FA] p-1 sm:w-auto"
                        >
                            {([
                                ['per_rs', 'Per RS', 'shopping-tab-per-rs', 'shopping-panel-per-rs'],
                                ['gabungan', 'Gabungan', 'shopping-tab-gabungan', 'shopping-panel-gabungan'],
                            ] as const).map(([mode, label, tabId, panelId], index) => {
                                const isTabSelected = viewMode === mode;
                                return (
                                    <button
                                        key={mode}
                                        ref={(el) => {
                                            viewTabRefs.current[mode] = el;
                                        }}
                                        id={tabId}
                                        type="button"
                                        role="tab"
                                        aria-selected={isTabSelected}
                                        aria-controls={panelId}
                                        tabIndex={isTabSelected ? 0 : -1}
                                        onClick={() => setViewMode(mode)}
                                        onKeyDown={(event) => handleViewModeKeyDown(event, index)}
                                        className={`flex-1 rounded-full border px-4 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:flex-none ${
                                            isTabSelected
                                                ? 'border-primary bg-white text-primary shadow-sm'
                                                : 'border-outline bg-transparent text-muted hover:border-primary hover:bg-white/70 hover:text-ink'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                );
                            })}
                        </div>

                        {matches.length > 0 && (
                            <button
                                type="button"
                                aria-expanded={showPoPicker}
                                className={showPoPicker ? pillActive : pillBtn}
                                onClick={() => setShowPoPicker((prev) => !prev)}
                            >
                                {`Pilih PO (${chosen.length}/${matches.length})`}
                            </button>
                        )}

                        {admin && matches.length > 0 && (
                            <button
                                type="button"
                                aria-expanded={showAllocation}
                                className={showAllocation ? pillActive : pillBtn}
                                onClick={() => setShowAllocation((prev) => !prev)}
                            >
                                {`Alokasi Pembelian (${openSourcesCount})`}
                            </button>
                        )}
                    </div>
                </div>

                {showDatePicker && (
                    <form
                        className="flex flex-wrap items-center gap-2 border-t border-line pt-3 text-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const data = new FormData(e.currentTarget);
                            visitShoppingList({
                                from: String(data.get('from')),
                                to: String(data.get('to')),
                                customer_id: selectedCustomerId || undefined,
                            });
                        }}
                    >
                        <DateInput
                            key={`from-${from}`}
                            aria-label="Mulai kirim"
                            name="from"
                            required
                            defaultValue={from}
                            className="w-full sm:w-40"
                        />
                        <span className="text-muted">sampai</span>
                        <DateInput
                            key={`to-${to}`}
                            aria-label="Akhir kirim"
                            name="to"
                            required
                            defaultValue={to}
                            className="w-full sm:w-40"
                        />
                        <button type="submit" className={pillActive}>
                            Terapkan
                        </button>
                        <button
                            type="button"
                            className={all ? pillActive : pillBtn}
                            onClick={() =>
                                visitShoppingList({
                                    all: 1,
                                    customer_id: selectedCustomerId || undefined,
                                })
                            }
                        >
                            Semua tanggal
                        </button>
                    </form>
                )}

                <search>
                    <input
                        type="search"
                        aria-label="Cari RS, nomor PO, atau peruntukan"
                        placeholder="Cari nama RS, nomor PO, atau peruntukan..."
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        className="w-full rounded-full border border-outline bg-[#F8FAFC] px-4 py-2 text-sm text-ink placeholder:text-muted focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20"
                    />
                </search>

                {/* Panel Pilihan PO langsung di bagian atas (tanpa perlu gulir ke dasar) */}
                {showPoPicker && matches.length > 0 && (
                    <div className="space-y-3 rounded-xl border border-line bg-[#F8FAFC] p-3.5 text-xs">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label className="flex items-center gap-2 font-semibold text-ink">
                                <input
                                    type="checkbox"
                                    checked={chosen.length === matches.length && matches.length > 0}
                                    onChange={(e) =>
                                        setSelected(
                                            e.target.checked
                                                ? [...new Set([...selected, ...matches.map((o) => o.id)])]
                                                : selected.filter((id) => !matches.some((o) => o.id === id)),
                                        )
                                    }
                                />
                                <span>{`Pilih semua PO (${chosen.length}/${matches.length})`}</span>
                            </label>
                            {admin ? (
                                <button
                                    type="button"
                                    disabled={savingSelection}
                                    className={pillActive}
                                    onClick={handleSaveSelection}
                                >
                                    {savingSelection
                                        ? 'Menyimpan...'
                                        : `Simpan pilihan untuk Gudang (${chosen.length} PO)`}
                                </button>
                            ) : (
                                <span className="text-muted">
                                    Pilihan awal mengikuti Admin. Perubahan centang berlaku pada tampilan, cetak, dan TXT ini.
                                </span>
                            )}
                        </div>

                        <div className="grid max-h-56 gap-2 overflow-auto rounded-lg border border-line bg-white p-3">
                            {matches.map((o) => (
                                <label key={o.id} className="flex items-center justify-between gap-3">
                                    <span className="flex min-w-0 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={selected.includes(o.id)}
                                            onChange={(e) => toggleOrderSelection(o.id, e.target.checked)}
                                        />
                                        <span className="truncate">
                                            {`${formatDate(o.date)} · ${fullOrderLabel(o)}`}
                                        </span>
                                    </span>
                                    <div className="flex shrink-0 items-center gap-1.5">
                                        {o.nota_category && (
                                            <Badge variant="neutral">{o.nota_category}</Badge>
                                        )}
                                        {o.date < today && (
                                            <Badge variant="danger">Terlambat</Badge>
                                        )}
                                    </div>
                                </label>
                            ))}
                        </div>
                    </div>
                )}

                {/* Panel Alokasi Pembelian langsung di bagian atas untuk Admin */}
                {admin && showAllocation && matches.length > 0 && (
                    <Allocation
                        key={chosen.map((o) => o.id).join(',')}
                        sources={sources}
                        chosen={chosen}
                        purchaseHref={purchaseHref}
                        rows={sortedRows}
                    />
                )}
            </section>

            <div className="print:hidden">{selectionDraftNotice}</div>

            {selectionDirty && matches.length > 0 && (
                <div
                    role="status"
                    className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-warning-border bg-warning-bg px-4 py-3 text-xs text-warning-text print:hidden"
                >
                    <span className="font-semibold">
                        {admin
                            ? `Perubahan pilihan PO belum disimpan untuk Gudang (${chosen.length}/${matches.length} PO terpilih).`
                            : `Pilihan centang diubah sementara (${chosen.length}/${matches.length} PO) untuk tampilan, cetak, dan TXT ini.`}
                    </span>
                    <div className="flex flex-wrap items-center gap-2">
                        {admin && (
                            <button
                                type="button"
                                disabled={savingSelection}
                                onClick={handleSaveSelection}
                                className="inline-flex min-h-8 items-center rounded-full bg-primary px-3.5 py-1 font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50"
                            >
                                {savingSelection
                                    ? 'Menyimpan...'
                                    : `Simpan pilihan untuk Gudang (${chosen.length} PO)`}
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={discardSelectionDraft}
                            className="inline-flex min-h-8 items-center rounded-full border border-warning-text bg-white px-3 py-1 font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            Batalkan Perubahan
                        </button>
                    </div>
                </div>
            )}

            {/* Daftar Utama: Per RS (Tanggal -> RS -> PO -> Barang) atau Gabungan */}
            {(() => {
                const hasDateHeading = dateRsGroups.length > 1 || all || overdue;
                const HospitalHeading = hasDateHeading ? 'h3' : 'h2';
                const emptyText =
                    rows.length === 0
                        ? 'Tidak ada pesanan berstatus Siap Disiapkan atau Sedang Disiapkan pada periode ini.'
                        : 'Tidak ada RS, nomor PO, atau peruntukan yang cocok dengan pencarian.';

                return (
                    <>
                        <div
                            id="shopping-panel-per-rs"
                            role="tabpanel"
                            aria-labelledby="shopping-tab-per-rs"
                            hidden={viewMode !== 'per_rs'}
                            tabIndex={viewMode === 'per_rs' && !matches.length ? 0 : undefined}
                        >
                            {!matches.length ? (
                                <div className="rounded-2xl border border-line bg-white p-6 text-sm text-muted">
                                    {emptyText}
                                </div>
                            ) : (
                <div className="space-y-5">
                    {unselectedMatches.length > 0 && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950 print:hidden">
                            <span className="font-semibold">
                                {`${chosen.length} dari ${matches.length} PO terpilih untuk Cetak, TXT, dan Gabungan.`}
                            </span>{' '}
                            {`${unselectedMatches.length} PO tidak dicentang ditandai redup dan tidak ikut dicetak.`}
                        </div>
                    )}

                    {dateRsGroups.map((dateGroup) => (
                        <div key={dateGroup.date} className="space-y-3">
                            {hasDateHeading && (
                                <div className="flex items-center justify-between gap-2 px-1">
                                    <h2 className="text-xs font-bold uppercase tracking-wider text-muted">
                                        {`Tanggal Kirim ${formatDate(dateGroup.date)}${dateGroup.date < today ? ' · Terlambat' : ''}`}
                                    </h2>
                                </div>
                            )}

                            {dateGroup.hospitals.map((hospital) => (
                                <section
                                    key={`${dateGroup.date}-${hospital.customerKey}`}
                                    className="overflow-hidden rounded-2xl border border-line bg-white"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-[#F8FAFC] px-4 py-3">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <HospitalHeading className="text-base font-bold text-ink">
                                                {hospital.rsName}
                                            </HospitalHeading>
                                            <span className="rounded-full bg-[#E4EDF9] px-2.5 py-0.5 text-xs font-semibold text-[#24457A] tabular-nums">
                                                {`${hospital.orders.length} PO`}
                                            </span>
                                        </div>
                                        <span className="text-xs text-muted tabular-nums">
                                            {`Kirim ${formatDate(dateGroup.date)}`}
                                        </span>
                                    </div>

                                    <div className="divide-y divide-line">
                                        {hospital.orders.map((order) => {
                                            const isSelected = selected.includes(order.id);
                                            const orderUrl = buildOrderShowHref(order.id);

                                            return (
                                                <div
                                                    key={order.id}
                                                    className={`p-4 ${!isSelected ? 'bg-slate-50/80 opacity-80 print:hidden' : ''}`}
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div className="flex min-w-0 items-start gap-2.5">
                                                            <input
                                                                type="checkbox"
                                                                aria-label={`Pilih PO ${fullOrderLabel(order)}`}
                                                                checked={isSelected}
                                                                onChange={(e) =>
                                                                    toggleOrderSelection(order.id, e.target.checked)
                                                                }
                                                                className="mt-0.5 shrink-0 print:hidden"
                                                            />
                                                            <div className="min-w-0">
                                                                <p className="break-words text-sm font-semibold text-ink">
                                                                    {orderTitle(order)}
                                                                </p>
                                                                <div className="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                                                    <span className="text-muted">
                                                                        {`Kirim ${formatDate(order.date)}`}
                                                                    </span>
                                                                    {order.nota_category && (
                                                                        <Badge variant="info">
                                                                            {`Peruntukan: ${order.nota_category}`}
                                                                        </Badge>
                                                                    )}
                                                                    {order.date < today && (
                                                                        <Badge variant="danger">Terlambat</Badge>
                                                                    )}
                                                                    {!isSelected && (
                                                                        <Badge variant="warning">Tidak dicentang</Badge>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div className="flex shrink-0 flex-wrap items-center gap-2 print:hidden">
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setOpenPackingOrderId(order.id);
                                                                    window.scrollTo({ top: 0, behavior: 'smooth' });
                                                                }}
                                                                className="inline-flex min-h-8 items-center gap-1 rounded-full bg-primary px-3 py-1 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                            >
                                                                <Icon name="package" className="h-3.5 w-3.5" />
                                                                {openPackingOrderId === order.id ? 'Sedang Dibuka' : 'Belanja & Packing'}
                                                            </button>
                                                            <AppLink
                                                                href={orderUrl}
                                                                routeName="supply-orders.show"
                                                                className="inline-flex min-h-8 items-center gap-1 rounded-full border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                            >
                                                                Detail PO
                                                            </AppLink>
                                                        </div>
                                                    </div>

                                                    {order.changes.length > 0 && (
                                                        <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                                            Revisi terakhir:{' '}
                                                            {order.changes
                                                                .map((c) => `${c.name} ${c.delta > 0 ? '+' : ''}${fmt(c.delta)} ${c.unit}`)
                                                                .join(', ')}
                                                        </p>
                                                    )}

                                                    {order.lines.length === 0 ? (
                                                        <p className="mt-2 text-xs text-muted">PO belum memiliki barang.</p>
                                                    ) : (
                                                        <div className="mt-3 overflow-hidden rounded-xl border border-line bg-[#FCFDFE]">
                                                            <div className="hidden grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_7rem] gap-2 border-b border-line bg-slate-50 px-3 py-2 text-[11px] font-semibold uppercase tracking-wider text-muted sm:grid">
                                                                <span>Barang &amp; Satuan</span>
                                                                <span className="text-right">Pesan</span>
                                                                <span className="text-right">Cadangan</span>
                                                                <span className="text-right">Beli</span>
                                                            </div>
                                                            <ul className="divide-y divide-line/70">
                                                                {order.lines.map((line) => {
                                                                    const netBuy = leftQty(line);
                                                                    const lineAllocations = sources.flatMap((s) =>
                                                                        s.destinations
                                                                            .filter((d) => d.id === line.id)
                                                                            .map((d) => ({
                                                                                receipt: s.receipt,
                                                                                quantity: Number(d.quantity),
                                                                                unit: s.unit,
                                                                            })),
                                                                    );

                                                                    return (
                                                                        <li key={line.id} className="px-3 py-2.5 text-sm">
                                                                            <div className="grid gap-1.5 sm:grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_7rem] sm:items-baseline sm:gap-2">
                                                                                <div className="min-w-0">
                                                                                    <span className="break-words font-medium text-ink">
                                                                                        {formatItemUnit(line.name, line.unit)}
                                                                                    </span>
                                                                                    {lineAllocations.length > 0 && (
                                                                                        <p className="mt-0.5 text-xs text-muted">
                                                                                            {lineAllocations
                                                                                                .map(
                                                                                                    (a) =>
                                                                                                        `Alokasi ${a.receipt}: ${fmt(a.quantity)} ${a.unit}`,
                                                                                                )
                                                                                                .join(' · ')}
                                                                                        </p>
                                                                                    )}
                                                                                </div>
                                                                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs tabular-nums sm:contents sm:text-sm">
                                                                                    <span className="text-muted sm:text-right sm:text-ink">
                                                                                        <span className="sm:hidden">Pesan </span>
                                                                                        {`${fmt(line.quantity)} ${line.unit}`}
                                                                                    </span>
                                                                                    <span
                                                                                        className={`sm:text-right ${line.reserved > 0 ? 'font-medium text-emerald-700' : 'text-muted'}`}
                                                                                    >
                                                                                        <span className="sm:hidden">Cadangan </span>
                                                                                        {`${fmt(line.reserved)} ${line.unit}`}
                                                                                    </span>
                                                                                    <strong
                                                                                        className={`sm:text-right ${
                                                                                            netBuy < 0
                                                                                                ? 'text-red-700'
                                                                                                : netBuy > 0
                                                                                                  ? 'text-blue-700'
                                                                                                  : 'text-emerald-700'
                                                                                        }`}
                                                                                    >
                                                                                        <span className="sm:hidden">Beli </span>
                                                                                        {`${fmt(netBuy)} ${line.unit}`}
                                                                                    </strong>
                                                                                </div>
                                                                            </div>
                                                                            <Stock order={order} line={line} />
                                                                        </li>
                                                                    );
                                                                })}
                                                            </ul>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </section>
                            ))}
                        </div>
                    ))}
                </div>
                            )}
                        </div>
                        <div
                            id="shopping-panel-gabungan"
                            role="tabpanel"
                            aria-labelledby="shopping-tab-gabungan"
                            hidden={viewMode !== 'gabungan'}
                            tabIndex={viewMode === 'gabungan' && (!matches.length || !combinedItems.length) ? 0 : undefined}
                        >
                            {!matches.length ? (
                                <div className="rounded-2xl border border-line bg-white p-6 text-sm text-muted">
                                    {emptyText}
                                </div>
                            ) : (
                <div className="space-y-3">
                    {unselectedMatches.length > 0 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950">
                            <span>
                                <strong className="font-semibold">
                                    {`Total Gabungan menghitung ${chosen.length} PO terpilih.`}
                                </strong>{' '}
                                {`${unselectedMatches.length} PO tidak dicentang (${unselectedMatches.map(fullOrderLabel).join(', ')}).`}
                            </span>
                            <button
                                type="button"
                                className="inline-flex min-h-8 items-center rounded-full border border-amber-700 bg-white px-3 py-1 font-semibold text-amber-950 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary print:hidden"
                                onClick={() => setShowPoPicker(true)}
                            >
                                Ubah Pilihan PO
                            </button>
                        </div>
                    )}

                    {!combinedItems.length ? (
                        <div className="rounded-2xl border border-line bg-white p-6 text-sm text-muted">
                            Tidak ada PO yang dicentang. Klik tombol <strong>Pilih PO</strong> di atas untuk mengaktifkan PO dalam perhitungan Gabungan.
                        </div>
                    ) : (
                        <div className="overflow-hidden rounded-2xl border border-line bg-white">
                            <div className="hidden grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_7.5rem] gap-2 border-b border-line bg-slate-50 px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted sm:grid">
                                <span>Barang &amp; Asal PO</span>
                                <span className="text-right">Pesan</span>
                                <span className="text-right">Cadangan</span>
                                <span className="text-right">Beli</span>
                            </div>
                            <div className="divide-y divide-line">
                                {combinedItems.map((item) => (
                                    <article key={item.key} className="break-inside-avoid p-4 text-sm">
                                        <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_7.5rem] sm:items-baseline">
                                            <div className="min-w-0">
                                                <h2 className="break-words font-semibold text-ink">
                                                    {formatItemUnit(item.name, item.unit)}
                                                </h2>
                                                <p className="text-xs text-muted">
                                                    {`Kirim ${formatDate(item.day)}${item.day < today ? ' · Terlambat' : ''}`}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs tabular-nums sm:contents sm:text-sm">
                                                <span className="text-muted sm:text-right sm:text-ink">
                                                    <span className="sm:hidden">Pesan </span>
                                                    {`${fmt(item.need)} ${item.unit}`}
                                                </span>
                                                <span
                                                    className={`sm:text-right ${item.reserved > 0 ? 'font-medium text-emerald-700' : 'text-muted'}`}
                                                >
                                                    <span className="sm:hidden">Cadangan </span>
                                                    {`${fmt(item.reserved)} ${item.unit}`}
                                                </span>
                                                <strong
                                                    className={`sm:text-right ${
                                                        item.remaining < 0
                                                            ? 'text-red-700'
                                                            : item.remaining > 0
                                                              ? 'text-blue-700'
                                                              : 'text-emerald-700'
                                                    }`}
                                                >
                                                    <span className="sm:hidden">Beli </span>
                                                    {`${fmt(item.remaining)} ${item.unit}`}
                                                </strong>
                                            </div>
                                        </div>

                                        <ul className="mt-2.5 space-y-1.5">
                                            {item.origins.map((origin) => (
                                                <li
                                                    key={`${item.key}-${origin.orderId}-${origin.lineId}`}
                                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line bg-[#F8FAFC] px-3 py-1.5 text-xs text-ink"
                                                >
                                                    <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                                        <span className="font-semibold">{origin.rsName}</span>
                                                        <span className="text-muted">·</span>
                                                        <span className="font-mono text-[11px] text-ink">
                                                            {origin.po}
                                                            {origin.number !== origin.po ? ` (${origin.number})` : ''}
                                                        </span>
                                                        {origin.notaCategory && (
                                                            <Badge variant="info">{origin.notaCategory}</Badge>
                                                        )}
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-3 tabular-nums">
                                                        <span className="text-muted">
                                                            {`Pesan ${fmt(origin.need)} · Cadangan ${fmt(origin.reserved)} · `}
                                                            <strong className="text-ink">
                                                                {`Beli ${fmt(origin.remaining)} ${item.unit}`}
                                                            </strong>
                                                        </span>
                                                        <AppLink
                                                            href={buildOrderShowHref(origin.orderId)}
                                                            routeName="supply-orders.show"
                                                            className="font-semibold text-primary hover:underline print:hidden"
                                                        >
                                                            Timbang
                                                        </AppLink>
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    </article>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
                            )}
                        </div>
                    </>
                );
            })()}
                </>
            )}
        </ErpLayout>
    );
}
