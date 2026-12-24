import { router } from '@inertiajs/react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { DateInput, FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getSupplyOrderStatus } from '@/lib/statuses';

type Line = {
    id: number;
    sku: number | null;
    name: string;
    unit: string;
    quantity: number;
    reserved: number;
    free: number;
    incoming: string | null;
};

type Order = {
    selected: boolean;
    id: number;
    customer_id?: number | null;
    po: string;
    number: string;
    nota_category?: string | null;
    status?: string;
    order_url?: string;
    rs: string;
    date: string;
    lines: Line[];
    changes: { name: string; delta: number; unit: string }[];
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

type Props = {
    rows: Order[];
    today: string;
    tomorrow: string;
    from: string;
    to: string;
    all: boolean;
    sources: Source[];
    admin: boolean;
};

const fmt = (n: number) => n.toLocaleString('id-ID', { maximumFractionDigits: 3 });
const formatDate = (s: string) => s.slice(0, 10).split('-').reverse().join('/');
const orderLabel = (o: Order) => o.rs + ' · ' + o.po + (o.number === o.po ? '' : ' · ' + o.number);
const matchesOrderQuery = (o: Order, q: string) =>
    `${orderLabel(o)} ${o.nota_category ?? ''}`.toLowerCase().includes(q.trim().toLowerCase());
const toMilli = (value: number) => Math.round(value * 1000);
const fromMilli = (milli: number) => milli / 1000;
const itemAggKey = (date: string, line: Line) => [date, line.sku ?? 'line-' + line.id, line.unit].join(':');
const remainingQtyMilli = (line: Line) => toMilli(line.quantity) - toMilli(line.reserved);
const remainingQty = (line: Line) => fromMilli(remainingQtyMilli(line));

const formatItemUnit = (name: string, unit: string) => {
    const cleanName = name.trim();
    const cleanUnit = unit.trim();
    return cleanUnit && cleanName.toLowerCase().endsWith(cleanUnit.toLowerCase())
        ? cleanName
        : `${cleanName} · ${cleanUnit}`;
};

const remainingText = (value: number, unit: string, prefix = 'Sisa') =>
    value < 0 ? `Alokasi berlebih ${fmt(Math.abs(value))} ${unit}` : `${prefix} ${fmt(value)} ${unit}`;

const pillBase =
    'inline-flex h-8 items-center justify-center rounded-full px-3.5 text-xs font-medium transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2';
const pillInactive = `${pillBase} border border-line bg-white text-ink hover:bg-[#F5F7FA]`;
const pillActive = `${pillBase} bg-primary text-white font-semibold shadow-sm`;

function StockReservePanel({ line, order }: { line: Line; order: Order }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const max = Math.min(line.quantity, Number((line.free + line.reserved).toFixed(3)));

    if (!max) {
        return null;
    }

    return (
        <div className="mt-2.5 print:hidden">
            <Button
                variant={line.reserved > 0 ? 'outline' : 'secondary'}
                size="sm"
                aria-expanded={open}
                onClick={() => {
                    setOpen((prev) => !prev);
                    setError('');
                }}
            >
                <Icon name="package" className="h-3.5 w-3.5" />
                <span>
                    {line.reserved > 0
                        ? `Ubah Cadangan (${fmt(line.free)} ${line.unit} bebas)`
                        : `Pakai Stok Gudang (${fmt(line.free)} ${line.unit} bebas)`}
                </span>
            </Button>

            {open && (
                <form
                    className="mt-3 space-y-3 rounded-xl border border-line bg-white p-4 shadow-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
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
                                onFinish: () => setBusy(false),
                            },
                        );
                    }}
                >
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 text-xs text-muted">
                        <span className="font-semibold text-ink">Cadangkan Stok Gudang untuk PO Ini</span>
                        <span>
                            {line.incoming
                                ? `Terakhir masuk: ${formatDate(line.incoming)}`
                                : 'Tanggal masuk belum tercatat'}
                        </span>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <label className="text-xs font-medium text-ink" htmlFor={`reserve-qty-${line.id}`}>
                            {`Total cadangan (${line.unit}):`}
                        </label>
                        <input
                            id={`reserve-qty-${line.id}`}
                            key={`${max}:${line.reserved}`}
                            name="quantity"
                            type="number"
                            required
                            min="0"
                            max={max}
                            step="0.001"
                            defaultValue={max}
                            className={`${FORM_INPUT_CLASS} h-9 w-32 px-3 py-1.5 text-right text-sm tabular-nums`}
                        />
                        <span className="text-xs text-muted">
                            {`Maks. ${fmt(max)} ${line.unit}. Isi 0 untuk melepas cadangan.`}
                        </span>
                    </div>

                    <label className="flex items-start gap-2.5 text-xs text-ink">
                        <input
                            required
                            type="checkbox"
                            className="mt-0.5 rounded border-line text-primary focus:ring-primary"
                        />
                        <span>
                            Saya sudah memeriksa fisik barang dan memastikan stok layak serta belum kedaluwarsa.
                        </span>
                    </label>

                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <Button type="submit" size="sm" loading={busy} loadingText="Menyimpan...">
                            Konfirmasi Cadangan
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={() => setOpen(false)}>
                            Batal
                        </Button>
                    </div>
                </form>
            )}

            {error && (
                <p role="alert" className="mt-2 text-xs font-medium text-danger-text">
                    {error}
                </p>
            )}
        </div>
    );
}

function AllocationPanel({
    sources,
    chosen,
    rows,
}: Pick<Props, 'sources' | 'rows'> & { chosen: Order[] }) {
    const [open, setOpen] = useState(false);
    const [id, setId] = useState('');
    const [manual, setManual] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const remainingSourcesCount = sources.filter((s) => s.remaining > 0).length;
    const source = sources.find((s) => String(s.id) === id);
    const eligible = (l: Line) => l.sku === source?.sku && l.unit === source?.unit && remainingQty(l) > 0;
    const parts = chosen.flatMap((order) => order.lines.filter(eligible).map((line) => ({ order, line })));
    const limit = Math.min(source?.remaining ?? 0, parts[0]?.line.free ?? 0);

    const days = new Map<string, number>();
    for (const p of parts) {
        days.set(p.order.date, (days.get(p.order.date) ?? 0) + remainingQty(p.line));
    }

    let balance = limit;
    const preview = parts.map(({ order, line }) => {
        const need = remainingQty(line);
        return { order, line, need };
    });

    const proposals = new Map<string, boolean>();
    for (const [day, dayTotal] of days) {
        proposals.set(day, Number(dayTotal.toFixed(3)) <= balance);
        balance = Math.max(0, Number((balance - dayTotal).toFixed(3)));
    }

    const entries = preview.map(({ order, line, need }) => ({
        order: order.id,
        id: line.id,
        open: need,
        qty: Number(manual[line.id] ?? (proposals.get(order.date) ? need : 0)),
    }));

    const total = Number(entries.reduce((n, r) => n + r.qty, 0).toFixed(3));
    const earlier =
        source?.earlier ||
        rows.some((o) => o.date < parts[0]?.order.date && !chosen.includes(o) && o.lines.some(eligible));

    return (
        <section className="mb-5 overflow-hidden rounded-[20px] border border-line bg-white print:hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen((prev) => !prev)}
                    className="flex min-w-0 flex-1 items-center gap-3 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 rounded-lg"
                >
                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-info-bg text-primary">
                        <Icon name="cart" className="h-4 w-4" />
                    </span>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-sm font-bold text-ink">Alokasi Pembelian dari Nota Pasar</span>
                            <Badge variant={remainingSourcesCount > 0 ? 'info' : 'neutral'}>
                                {`${remainingSourcesCount} nota bersisa`}
                            </Badge>
                        </div>
                        <p className="text-xs text-muted">
                            Hubungkan barang yang baru dibeli (dan sudah dikonfirmasi Gudang) ke PO terpilih agar sisa belanja berkurang.
                        </p>
                    </div>
                    <Icon
                        name="chevron"
                        className={`ml-auto h-4 w-4 shrink-0 text-muted transition-transform duration-150 ${open ? 'rotate-180' : ''}`}
                    />
                </button>

                <Button
                    variant="outline"
                    size="sm"
                    href="/material-receipts/create"
                    routeName="material-receipts.create"
                >
                    <Icon name="plus" className="h-3.5 w-3.5" />
                    <span>Catat Pembelian</span>
                </Button>
            </div>

            {open && (
                <div className="border-t border-line bg-[#F8FAFC] px-5 py-4 text-sm">
                    <div className="mb-3">
                        <label htmlFor="allocation-source-select" className="mb-1.5 block text-xs font-semibold text-ink">
                            Pilih Nota Penerimaan Terkonfirmasi
                        </label>
                        <select
                            id="allocation-source-select"
                            aria-label="Nota pembelian"
                            className={`${FORM_INPUT_CLASS} h-10 w-full bg-white text-sm`}
                            value={id}
                            onChange={(e) => {
                                setId(e.target.value);
                                setManual({});
                                setError('');
                            }}
                        >
                            <option value="">-- Pilih nota penerimaan & barang --</option>
                            {sources.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {`${formatDate(s.date)} · ${s.receipt} · ${s.name} · ${remainingText(s.remaining, s.unit)}`}
                                </option>
                            ))}
                        </select>
                        <p className="mt-1.5 text-xs text-muted">
                            Hanya penerimaan kondisi baik yang sudah dikonfirmasi Gudang yang muncul di daftar ini.
                        </p>
                    </div>

                    {source && (
                        <form
                            className="space-y-3 rounded-xl border border-line bg-white p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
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
                                        onFinish: () => setBusy(false),
                                    },
                                );
                            }}
                        >
                            {source.destinations.length > 0 && (
                                <div className="rounded-lg bg-[#F5F7FA] p-3 text-xs text-muted">
                                    <p className="mb-1 font-semibold text-ink">Riwayat alokasi nota ini:</p>
                                    <ul className="space-y-0.5">
                                        {source.destinations.map((d, i) => (
                                            <li key={i} className="tabular-nums">
                                                {`${d.order_number} · ${fmt(Number(d.quantity))} ${source.unit}`}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            {earlier && (
                                <div
                                    role="alert"
                                    className="flex items-start gap-2 rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text"
                                >
                                    <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                                    <span>Ada PO dengan jadwal kirim lebih awal di luar pilihan Anda. Pilihan saat ini tetap dipertahankan.</span>
                                </div>
                            )}

                            {!parts.length ? (
                                <p className="text-xs text-muted">
                                    Tidak ada kebutuhan barang yang cocok dengan nota ini pada PO yang sedang dipilih.
                                </p>
                            ) : (
                                <>
                                    <p className="text-xs text-muted">
                                        Tanggal kirim terdekat diprioritaskan otomatis. Ubah angka bila perlu membagi stok secara manual.
                                    </p>

                                    <div className="divide-y divide-line rounded-lg border border-line">
                                        {preview.map(({ order, line, need }, i) => {
                                            const diff = need - entries[i].qty;
                                            return (
                                                <div
                                                    key={line.id}
                                                    className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5"
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <p className="truncate text-xs font-semibold text-ink">
                                                            {`${formatDate(order.date)} · ${orderLabel(order)}`}
                                                        </p>
                                                        <p className="text-xs text-muted tabular-nums">
                                                            {`Kurang ${fmt(need)} ${line.unit}`}
                                                        </p>
                                                    </div>
                                                    <div className="flex items-center gap-3">
                                                        <input
                                                            type="number"
                                                            aria-label={`Jumlah alokasi ${order.po}`}
                                                            className={`${FORM_INPUT_CLASS} h-8 w-28 px-2.5 py-1 text-right text-xs tabular-nums`}
                                                            required
                                                            min="0"
                                                            max={need}
                                                            step="0.001"
                                                            value={manual[line.id] ?? entries[i].qty}
                                                            onChange={(e) =>
                                                                setManual({ ...manual, [line.id]: e.target.value })
                                                            }
                                                        />
                                                        <span
                                                            className={`min-w-[96px] text-right text-xs tabular-nums ${
                                                                diff < 0 ? 'font-semibold text-danger-text' : 'text-muted'
                                                            }`}
                                                        >
                                                            {remainingText(diff, line.unit)}
                                                        </span>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                        <p className="text-xs text-muted tabular-nums">
                                            {`Dialokasikan ${fmt(total)} dari ${fmt(limit)} ${source.unit} tersedia · `}
                                            <span
                                                className={
                                                    source.remaining - total < 0
                                                        ? 'font-semibold text-danger-text'
                                                        : 'font-semibold text-ink'
                                                }
                                            >
                                                {remainingText(source.remaining - total, source.unit, 'Sisa nota')}
                                            </span>
                                        </p>
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={busy || total <= 0 || total > limit}
                                            loading={busy}
                                            loadingText="Menyimpan..."
                                        >
                                            Simpan Pembagian
                                        </Button>
                                    </div>
                                </>
                            )}

                            {error && (
                                <p role="alert" className="text-xs font-medium text-danger-text">
                                    {error}
                                </p>
                            )}
                        </form>
                    )}
                </div>
            )}
        </section>
    );
}

type ShoppingViewMode = 'by_rs' | 'combined' | 'per_po';

export default function ShoppingList({ rows, today, tomorrow, from, to, all, sources, admin }: Props) {
    const [viewMode, setViewMode] = useState<ShoppingViewMode>('by_rs');
    const single = viewMode === 'per_po';
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState(rows.filter((o) => o.selected).map((o) => o.id));
    const [one, setOne] = useState<number | undefined>(rows[0]?.id);
    const prevRowIdsRef = useRef<Set<number>>(new Set(rows.map((o) => o.id)));
    const [expandedKeys, setExpandedKeys] = useState<Record<string, boolean>>({});
    const [savingSelection, setSavingSelection] = useState(false);

    useEffect(() => {
        const nextRowIds = new Set(rows.map((o) => o.id));
        const prevRowIds = prevRowIdsRef.current;
        setSelected((prevSelected) => {
            const prevSelectedSet = new Set(prevSelected);
            const reconciled = rows
                .filter((o) => (prevRowIds.has(o.id) ? prevSelectedSet.has(o.id) : o.selected))
                .map((o) => o.id);
            if (reconciled.length === prevSelected.length && reconciled.every((id, idx) => id === prevSelected[idx])) {
                return prevSelected;
            }
            return reconciled;
        });
        setOne((prevOne) => {
            const matchingRows = rows.filter((o) => matchesOrderQuery(o, query));
            if (prevOne !== undefined && matchingRows.some((o) => o.id === prevOne)) {
                return prevOne;
            }
            return matchingRows[0]?.id;
        });
        prevRowIdsRef.current = nextRowIds;
    }, [rows, query]);

    const matches = rows.filter((o) => matchesOrderQuery(o, query));
    const chosen = matches.filter((o) => (single ? o.id === one : selected.includes(o.id)));

    const groups = new Map<string, { order: Order; line: Line }[]>();
    for (const order of chosen) {
        for (const line of order.lines) {
            const key = itemAggKey(order.date, line);
            if (!groups.has(key)) {
                groups.set(key, []);
            }
            groups.get(key)!.push({ order, line });
        }
    }

    const items = Array.from(groups.entries()).map(([key, parts]) => {
        const { order, line } = parts[0];
        const needMilli = parts.reduce((v, p) => v + toMilli(p.line.quantity), 0);
        const reservedMilli = parts.reduce((v, p) => v + toMilli(p.line.reserved), 0);
        return {
            key,
            parts,
            line,
            day: order.date,
            need: fromMilli(needMilli),
            reserved: fromMilli(reservedMilli),
            remaining: fromMilli(needMilli - reservedMilli),
        };
    });

    const hospitalDateSections = (() => {
        const byDate = new Map<
            string,
            Map<
                string,
                {
                    key: string;
                    date: string;
                    name: string;
                    orders: Order[];
                    itemMap: Map<string, { key: string; name: string; unit: string; needMilli: number; reservedMilli: number }>;
                }
            >
        >();

        for (const order of chosen) {
            if (!byDate.has(order.date)) {
                byDate.set(order.date, new Map());
            }
            const dateMap = byDate.get(order.date)!;
            const rsKey = String(order.customer_id ?? order.rs);
            if (!dateMap.has(rsKey)) {
                dateMap.set(rsKey, { key: `${order.date}:${rsKey}`, date: order.date, name: order.rs, orders: [], itemMap: new Map() });
            }
            const bucket = dateMap.get(rsKey)!;
            bucket.orders.push(order);
            for (const line of order.lines) {
                const key = itemAggKey(order.date, line);
                const prev = bucket.itemMap.get(key) ?? {
                    key,
                    name: line.name,
                    unit: line.unit,
                    needMilli: 0,
                    reservedMilli: 0,
                };
                prev.needMilli += toMilli(line.quantity);
                prev.reservedMilli += toMilli(line.reserved);
                bucket.itemMap.set(key, prev);
            }
        }

        return Array.from(byDate.entries())
            .sort(([dateA], [dateB]) => dateA.localeCompare(dateB))
            .map(([date, dateMap]) => ({
                date,
                hospitals: Array.from(dateMap.values())
                    .sort((a, b) => a.name.localeCompare(b.name, 'id'))
                    .map((section) => {
                        const totals = Array.from(section.itemMap.values()).map((entry) => ({
                            key: entry.key,
                            name: entry.name,
                            unit: entry.unit,
                            need: fromMilli(entry.needMilli),
                            reserved: fromMilli(entry.reservedMilli),
                            remaining: fromMilli(entry.needMilli - entry.reservedMilli),
                        }));
                        return {
                            key: section.key,
                            date: section.date,
                            name: section.name,
                            orders: section.orders,
                            totals,
                            needToBuyCount: totals.filter((t) => t.remaining > 0).length,
                            coveredCount: totals.filter((t) => t.remaining <= 0).length,
                        };
                    }),
            }));
    })();

    const needToBuyCount = items.filter((i) => i.remaining > 0).length;
    const coveredCount = items.filter((i) => i.remaining <= 0).length;
    const freeStockCount = items.filter((i) => i.line.free > 0 && i.remaining > 0).length;

    const mode = viewMode === 'by_rs' ? 'Per RS' : viewMode === 'per_po' ? 'Per PO' : 'Gabungan';
    const period = all ? 'Semua tanggal' : formatDate(from) + (from === to ? '' : ' – ' + formatDate(to));
    const summary = `${mode} · ${period} · ${chosen.length} PO terpilih`;

    function toggleExpand(key: string) {
        setExpandedKeys((prev) => ({ ...prev, [key]: !isRowExpanded(key) }));
    }

    function isRowExpanded(key: string): boolean {
        if (key in expandedKeys) {
            return expandedKeys[key];
        }
        return single;
    }

    function downloadTxt() {
        const lines =
            viewMode === 'by_rs'
                ? [
                      summary,
                      ...hospitalDateSections.flatMap((dateGroup) => [
                          '',
                          `##### TANGGAL KIRIM: ${formatDate(dateGroup.date)} #####`,
                          ...dateGroup.hospitals.flatMap((section) => [
                              '',
                              `=== ${section.name} (${section.orders.length} PO) ===`,
                              ...section.orders.flatMap((order) => {
                                  const statusLabel = order.status ? getSupplyOrderStatus(order.status).label : '-';
                                  const orderMeta = [
                                      formatDate(order.date),
                                      `PO: ${order.po}`,
                                      `SO: ${order.number}`,
                                      order.nota_category ? `Peruntukan: ${order.nota_category}` : null,
                                      `Status: ${statusLabel}`,
                                  ]
                                      .filter(Boolean)
                                      .join(' | ');
                                  return [
                                      `  ${orderMeta}`,
                                      ...order.lines.map(
                                          (line) =>
                                              `    - ${line.name} (${line.unit}) | Kebutuhan ${fmt(line.quantity)} | Cadangan ${fmt(line.reserved)} | Beli ${fmt(remainingQty(line))}`,
                                      ),
                                  ];
                              }),
                              `  Subtotal ${section.name} (${formatDate(dateGroup.date)}):`,
                              ...section.totals.map(
                                  (t) =>
                                      `    * ${t.name} (${t.unit}) | Butuh ${fmt(t.need)} | Cadangan ${fmt(t.reserved)} | Beli ${fmt(t.remaining)}`,
                              ),
                          ]),
                      ]),
                      '',
                      '=== TOTAL GABUNGAN SEMUA RS ===',
                      ...items.map((item) =>
                          [
                              formatDate(item.day),
                              item.line.name,
                              item.line.unit,
                              'Kebutuhan ' + fmt(item.need),
                              'Cadangan ' + fmt(item.reserved),
                              'Beli ' + fmt(item.remaining),
                          ].join(' | '),
                      ),
                  ]
                : [
                      summary,
                      ...items.flatMap((item) => [
                          [
                              formatDate(item.day),
                              item.line.name,
                              item.line.unit,
                              'Kebutuhan ' + fmt(item.need),
                              'Cadangan ' + fmt(item.reserved),
                              'Beli ' + fmt(item.remaining),
                          ].join(' | '),
                          ...item.parts.map(
                              (p) =>
                                  '  ' + orderLabel(p.order) + ' · Sisa ' + fmt(remainingQty(p.line)) + ' ' + p.line.unit,
                          ),
                      ]),
                  ];
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([lines.join('\r\n')], { type: 'text/plain;charset=utf-8' }));
        link.download = 'daftar-belanja.txt';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }

    return (
        <ErpLayout title="Daftar Belanja">
            <PageHeader
                title="Daftar Belanja"
                subtitle={`${summary}. Bila stok gudang sudah mencukupi, pengiriman dapat langsung diproses di Pesanan & Nota Kirim tanpa belanja baru.`}
                actions={
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <Button variant="outline" size="sm" href="/supply-orders" routeName="supply-orders.index">
                            <Icon name="truck" className="h-4 w-4" />
                            <span>Pesanan &amp; Kirim</span>
                        </Button>
                        <Button variant="outline" size="sm" disabled={!items.length} onClick={downloadTxt}>
                            <Icon name="file" className="h-4 w-4" />
                            <span>Unduh TXT</span>
                        </Button>
                        <Button variant="primary" size="sm" disabled={!items.length} onClick={() => window.print()}>
                            <Icon name="printer" className="h-4 w-4" />
                            <span>Cetak Daftar</span>
                        </Button>
                    </div>
                }
            />

            {/* Ringkasan cepat status belanja */}
            <div className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4 print:hidden">
                <div className="rounded-[20px] border border-line bg-white px-4 py-3.5">
                    <p className="text-xs font-medium text-muted">PO Terpilih</p>
                    <p className="mt-1 text-xl font-bold text-ink tabular-nums">
                        {`${chosen.length} / ${matches.length}`}
                    </p>
                </div>
                <div className="rounded-[20px] border border-line bg-white px-4 py-3.5">
                    <p className="text-xs font-medium text-muted">Item Perlu Dibeli</p>
                    <p className="mt-1 text-xl font-bold text-primary tabular-nums">{needToBuyCount}</p>
                </div>
                <div className="rounded-[20px] border border-line bg-white px-4 py-3.5">
                    <p className="text-xs font-medium text-muted">Sudah Tercakup Stok</p>
                    <p className="mt-1 text-xl font-bold text-success-text tabular-nums">{coveredCount}</p>
                </div>
                <div className="rounded-[20px] border border-line bg-white px-4 py-3.5">
                    <p className="text-xs font-medium text-muted">Punya Stok Bebas</p>
                    <p className="mt-1 text-xl font-bold text-ink tabular-nums">{freeStockCount}</p>
                </div>
            </div>

            {/* Panel 1: Filter Jadwal & Seleksi PO */}
            <section className="mb-5 overflow-hidden rounded-[20px] border border-line bg-white print:hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="mr-1 text-xs font-semibold text-muted">Jadwal Kirim:</span>
                        {(['Hari ini', 'Besok', 'Semua'] as const).map((labelText, i) => {
                            const day = [today, tomorrow, ''][i];
                            const isSelected = day ? !all && from === day && to === day : all;
                            return (
                                <button
                                    key={labelText}
                                    type="button"
                                    className={isSelected ? pillActive : pillInactive}
                                    onClick={() => router.get('/shopping-list', day ? { from: day, to: day } : { all: 1 })}
                                >
                                    {labelText}
                                </button>
                            );
                        })}
                    </div>

                    <form
                        className="flex flex-wrap items-center gap-2 text-xs text-muted"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const data = new FormData(e.currentTarget);
                            router.get('/shopping-list', {
                                from: String(data.get('from')),
                                to: String(data.get('to')),
                            });
                        }}
                    >
                        <DateInput
                            key={`from-${from}`}
                            aria-label="Mulai kirim"
                            name="from"
                            required
                            defaultValue={from}
                            className="h-8 w-36 text-xs"
                        />
                        <span>sampai</span>
                        <DateInput
                            key={`to-${to}`}
                            aria-label="Akhir kirim"
                            name="to"
                            required
                            defaultValue={to}
                            className="h-8 w-36 text-xs"
                        />
                        <Button type="submit" variant="outline" size="sm">
                            Terapkan
                        </Button>
                    </form>
                </div>

                {/* Mode Tampilan & Cari PO */}
                <div className="flex flex-wrap items-center gap-3 border-b border-line bg-[#F8FAFC] px-5 py-3">
                    <div
                        role="tablist"
                        aria-label="Mode tampilan daftar belanja"
                        className="inline-flex rounded-full border border-line bg-white p-0.5"
                    >
                        {(
                            [
                                { id: 'by_rs', label: 'Per RS' },
                                { id: 'combined', label: 'Gabungan' },
                                { id: 'per_po', label: 'Per PO' },
                            ] as const
                        ).map((tab) => {
                            const active = viewMode === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    className={
                                        active
                                            ? 'rounded-full bg-primary px-3.5 py-1 text-xs font-semibold text-white transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary'
                                            : 'rounded-full px-3.5 py-1 text-xs font-medium text-muted hover:text-ink transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary'
                                    }
                                    onClick={() => {
                                        setViewMode(tab.id);
                                        if (tab.id === 'per_po') {
                                            setOne(chosen[0]?.id ?? matches[0]?.id);
                                        }
                                    }}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="relative min-w-[200px] flex-1">
                        <Icon
                            name="search"
                            className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                        />
                        <input
                            type="search"
                            aria-label="Cari PO atau RS"
                            placeholder="Cari nomor PO, SO, atau nama rumah sakit..."
                            value={query}
                            onChange={(e) => {
                                const q = e.target.value;
                                setQuery(q);
                                setOne(rows.find((o) => matchesOrderQuery(o, q))?.id);
                            }}
                            className={`${FORM_INPUT_CLASS} h-9 w-full rounded-full bg-white pl-9 pr-4 text-xs`}
                        />
                    </div>

                    {!single && matches.length > 0 && (
                        <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink">
                            <input
                                type="checkbox"
                                className="rounded border-line text-primary focus:ring-primary"
                                checked={chosen.length === matches.length}
                                onChange={(e) =>
                                    setSelected(
                                        e.target.checked
                                            ? [...new Set([...selected, ...matches.map((o) => o.id)])]
                                            : selected.filter((id) => !matches.some((o) => o.id === id)),
                                    )
                                }
                            />
                            <span>{`Pilih semua (${matches.length})`}</span>
                        </label>
                    )}
                </div>

                {/* Daftar Pilihan PO */}
                <div className="max-h-52 divide-y divide-line overflow-y-auto px-5 py-1">
                    {matches.length === 0 ? (
                        <p className="py-4 text-center text-xs text-muted">
                            Tidak ada PO berstatus Confirmed atau Preparing pada jadwal ini.
                        </p>
                    ) : (
                        matches.map((o) => {
                            const isChecked = single ? o.id === one : selected.includes(o.id);
                            const isLate = o.date < today;
                            return (
                                <label
                                    key={o.id}
                                    className={`flex cursor-pointer items-center justify-between gap-3 py-2.5 text-sm transition-colors ${
                                        isChecked ? 'text-ink' : 'text-muted'
                                    }`}
                                >
                                    <span className="flex min-w-0 items-center gap-3">
                                        <input
                                            type={single ? 'radio' : 'checkbox'}
                                            name="orders"
                                            className="rounded border-line text-primary focus:ring-primary"
                                            checked={isChecked}
                                            onChange={(e) =>
                                                single
                                                    ? setOne(o.id)
                                                    : setSelected(
                                                          e.target.checked
                                                              ? [...selected, o.id]
                                                              : selected.filter((id) => id !== o.id),
                                                      )
                                            }
                                        />
                                        <span className="shrink-0 rounded-md bg-[#F5F7FA] px-2 py-0.5 text-xs font-semibold text-ink tabular-nums">
                                            {formatDate(o.date)}
                                        </span>
                                        <span className="min-w-0 truncate font-medium text-ink">{o.rs}</span>
                                        <span className="hidden shrink-0 text-xs text-muted sm:inline tabular-nums">
                                            {o.po}
                                            {o.number !== o.po ? ` · ${o.number}` : ''}
                                        </span>
                                    </span>

                                    <span className="flex shrink-0 items-center gap-2">
                                        <Badge variant="neutral">{`${o.lines.length} item`}</Badge>
                                        {isLate && <Badge variant="danger">Terlambat</Badge>}
                                    </span>
                                </label>
                            );
                        })
                    )}
                </div>

                {/* Footer Opsional: Sinkron Pilihan ke Gudang */}
                {!single && matches.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line bg-[#F8FAFC] px-5 py-2.5 text-xs text-muted">
                        {admin ? (
                            <>
                                <span className="inline-flex items-center gap-1.5">
                                    <Icon name="info" className="h-3.5 w-3.5 shrink-0 text-primary" />
                                    <span>Opsional: simpan centangan ini agar tampilan awal akun Gudang otomatis sama.</span>
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    loading={savingSelection}
                                    loadingText="Menyimpan..."
                                    onClick={() => {
                                        setSavingSelection(true);
                                        router.post(
                                            '/shopping-list/selection',
                                            { scope: matches.map((o) => o.id), selected: chosen.map((o) => o.id) },
                                            {
                                                preserveScroll: true,
                                                preserveState: false,
                                                onFinish: () => setSavingSelection(false),
                                            },
                                        );
                                    }}
                                >
                                    {`Simpan Pilihan untuk Gudang (${chosen.length} PO)`}
                                </Button>
                            </>
                        ) : (
                            <span>Pilihan awal mengikuti Admin. Perubahan centangan di sini hanya berlaku sementara di layar Anda.</span>
                        )}
                    </div>
                )}
            </section>

            {/* Panel 2: Alokasi Pembelian (khusus Admin) */}
            {admin && <AllocationPanel key={chosen.map((o) => o.id).join(',')} sources={sources} chosen={chosen} rows={rows} />}

            {/* Peringatan Revisi Terakhir */}
            {chosen
                .filter((o) => o.changes.length > 0)
                .map((o) => (
                    <div
                        key={o.id}
                        className="mb-4 flex items-start gap-2.5 rounded-xl border border-warning-border bg-warning-bg px-4 py-3 text-sm text-warning-text"
                    >
                        <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                        <div>
                            <span className="font-semibold">{`Revisi terakhir · ${orderLabel(o)}: `}</span>
                            <span>
                                {o.changes.map((c) => `${c.name} ${c.delta > 0 ? '+' : ''}${fmt(c.delta)} ${c.unit}`).join(', ')}
                            </span>
                        </div>
                    </div>
                ))}

            {/* Panel 3: Tabel Kebutuhan Belanja */}
            {!items.length ? (
                <div className="rounded-[20px] border border-line bg-white p-10 text-center">
                    <div className="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-full bg-[#F5F7FA] text-muted">
                        <Icon name="clipboard" className="h-5 w-5" />
                    </div>
                    <p className="text-sm font-semibold text-ink">
                        {!matches.length
                            ? 'Belum ada PO aktif pada jadwal ini'
                            : !chosen.length
                              ? 'Belum ada PO yang dipilih'
                              : 'PO terpilih belum memiliki baris barang'}
                    </p>
                    <p className="mt-1 text-xs text-muted">
                        {!matches.length
                            ? 'Setujui Intake PO terlebih dahulu atau ganti filter ke "Semua".'
                            : 'Centang minimal satu PO pada daftar di atas untuk menghitung kebutuhan belanja.'}
                    </p>
                </div>
            ) : viewMode === 'by_rs' ? (
                <div className="space-y-6">
                    {hospitalDateSections.map((dateGroup) => (
                        <div key={dateGroup.date} className="space-y-4">
                            <div className="flex flex-wrap items-center gap-2 border-b border-line pb-2">
                                <h2 className="text-sm font-bold text-ink">
                                    {`Jadwal Kirim ${formatDate(dateGroup.date)}`}
                                </h2>
                                {dateGroup.date < today && <Badge variant="danger">Terlambat</Badge>}
                                <span className="text-xs text-muted">{`${dateGroup.hospitals.length} rumah sakit`}</span>
                            </div>

                            {dateGroup.hospitals.map((section) => (
                        <section
                            key={section.key}
                            className="overflow-hidden rounded-[20px] border border-line bg-white"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-[#F8FAFC] px-5 py-3.5">
                                <div>
                                    <h3 className="text-sm font-bold text-ink">{section.name}</h3>
                                    <p className="text-xs text-muted">
                                        {`${formatDate(section.date)} · ${section.orders.length} PO aktif · ${section.totals.length} jenis barang`}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant={section.needToBuyCount > 0 ? 'info' : 'success'}>
                                        {section.needToBuyCount > 0
                                            ? `${section.needToBuyCount} barang perlu dibeli`
                                            : 'Semua tercakup stok'}
                                    </Badge>
                                    {section.coveredCount > 0 && section.needToBuyCount > 0 && (
                                        <Badge variant="success">{`${section.coveredCount} tercakup`}</Badge>
                                    )}
                                </div>
                            </div>

                            <div className="border-b border-line bg-blue-50/40 px-5 py-2.5">
                                <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted">
                                    {`Subtotal ${section.name} (${formatDate(section.date)} · ${section.orders.length} PO)`}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {section.totals.map((item) => (
                                        <span
                                            key={item.key}
                                            className="inline-flex flex-wrap items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1 text-xs tabular-nums"
                                        >
                                            <span className="font-semibold text-ink">{item.name}</span>
                                            <span className="text-muted">{`butuh ${fmt(item.need)} ${item.unit}`}</span>
                                            <span className="text-muted">{`cadangan ${fmt(item.reserved)} ${item.unit}`}</span>
                                            <span
                                                className={
                                                    item.remaining > 0
                                                        ? 'font-bold text-primary'
                                                        : 'font-semibold text-success-text'
                                                }
                                            >
                                                {item.remaining > 0
                                                    ? `beli ${fmt(item.remaining)}`
                                                    : 'cukup (0)'}
                                            </span>
                                        </span>
                                    ))}
                                </div>
                            </div>

                            <div className="divide-y divide-line">
                                {section.orders.map((order) => {
                                    const statusMeta = order.status ? getSupplyOrderStatus(order.status) : null;
                                    const isLate = order.date < today;
                                    return (
                                        <div key={order.id} className="p-5">
                                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono text-xs font-bold text-ink">
                                                        {order.po}
                                                    </span>
                                                    {order.number !== order.po && (
                                                        <span className="font-mono text-xs text-muted">
                                                            {order.number}
                                                        </span>
                                                    )}
                                                    {order.nota_category && (
                                                        <Badge variant="info">{order.nota_category}</Badge>
                                                    )}
                                                    {statusMeta && (
                                                        <Badge variant={statusMeta.variant}>{statusMeta.label}</Badge>
                                                    )}
                                                    <span className="text-xs text-muted tabular-nums">
                                                        {`Kirim ${formatDate(order.date)}`}
                                                    </span>
                                                    {isLate && <Badge variant="danger">Terlambat</Badge>}
                                                </div>
                                                {order.order_url && (
                                                    <AppLink
                                                        href={order.order_url}
                                                        routeName="supply-orders.show"
                                                        className="text-xs font-semibold text-primary hover:underline print:hidden"
                                                    >
                                                        Buka Detail PO
                                                    </AppLink>
                                                )}
                                            </div>

                                            <div
                                                tabIndex={0}
                                                role="region"
                                                aria-label={`Rincian barang ${section.name} ${order.po}`}
                                                className="overflow-x-auto"
                                            >
                                                <table className="w-full min-w-[600px] text-left font-sans text-sm">
                                                    <thead className="border-b border-line bg-[#F8FAFC] text-xs font-semibold uppercase tracking-wider text-muted">
                                                        <tr>
                                                            <th scope="col" className="px-3 py-2">
                                                                Barang &amp; Status Stok
                                                            </th>
                                                            <th scope="col" className="px-3 py-2 text-right">
                                                                Kebutuhan
                                                            </th>
                                                            <th scope="col" className="px-3 py-2 text-right">
                                                                Cadangan
                                                            </th>
                                                            <th scope="col" className="px-3 py-2 text-right">
                                                                Sisa Beli
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-line">
                                                        {order.lines.map((line) => {
                                                            const lineLeft = remainingQty(line);
                                                            const receipts = sources.flatMap((s) =>
                                                                s.destinations
                                                                    .filter((d) => d.id === line.id)
                                                                    .map((d, i) => ({
                                                                        key: `${s.id}-${i}`,
                                                                        receipt: s.receipt,
                                                                        qty: d.quantity,
                                                                        unit: s.unit,
                                                                    })),
                                                            );
                                                            return (
                                                                <tr key={line.id} className="align-top">
                                                                    <td className="px-3 py-3">
                                                                        <div className="font-semibold text-ink">
                                                                            {formatItemUnit(line.name, line.unit)}
                                                                        </div>
                                                                        <div className="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted">
                                                                            {line.free > 0 && (
                                                                                <Badge variant="success" className="print:hidden">
                                                                                    {`Stok bebas ${fmt(line.free)} ${line.unit}`}
                                                                                </Badge>
                                                                            )}
                                                                            {receipts.map((r) => (
                                                                                <Badge key={r.key} variant="info">
                                                                                    {`Nota ${r.receipt}: ${fmt(Number(r.qty))} ${r.unit}`}
                                                                                </Badge>
                                                                            ))}
                                                                        </div>
                                                                        <StockReservePanel order={order} line={line} />
                                                                    </td>
                                                                    <td className="px-3 py-3 text-right font-medium text-ink tabular-nums">
                                                                        {`${fmt(line.quantity)} ${line.unit}`}
                                                                    </td>
                                                                    <td className="px-3 py-3 text-right text-muted tabular-nums">
                                                                        {`${fmt(line.reserved)} ${line.unit}`}
                                                                    </td>
                                                                    <td className="px-3 py-3 text-right tabular-nums">
                                                                        {lineLeft > 0 ? (
                                                                            <span className="inline-block rounded-full bg-info-bg px-2.5 py-0.5 text-xs font-bold text-primary">
                                                                                {`Beli ${fmt(lineLeft)} ${line.unit}`}
                                                                            </span>
                                                                        ) : (
                                                                            <Badge variant="success">Cukup (0)</Badge>
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            );
                                                        })}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                            ))}
                        </div>
                    ))}
                </div>
            ) : (
                <section className="overflow-hidden rounded-[20px] border border-line bg-white">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
                        <div>
                            <h2 className="text-sm font-bold text-ink">
                                {`Kebutuhan Barang Belanja (${items.length} baris)`}
                            </h2>
                            <p className="text-xs text-muted">
                                Perlu Beli = Kebutuhan dikurangi Cadangan. Stok bebas belum mengurangi angka beli sebelum dicadangkan.
                            </p>
                        </div>
                        {!items.some((i) => i.remaining > 0) && (
                            <Badge variant="success">Semua kebutuhan sudah tercakup cadangan</Badge>
                        )}
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Tabel daftar kebutuhan belanja"
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[680px] text-left font-sans text-sm">
                            <thead className="border-b border-line bg-[#F8FAFC] text-xs font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-5 py-3">
                                        Bahan &amp; Jadwal Kirim
                                    </th>
                                    <th scope="col" className="px-4 py-3 text-right">
                                        Kebutuhan
                                    </th>
                                    <th scope="col" className="px-4 py-3 text-right">
                                        Cadangan
                                    </th>
                                    <th scope="col" className="px-4 py-3 text-right">
                                        Perlu Beli
                                    </th>
                                    <th scope="col" className="px-5 py-3 text-right print:hidden">
                                        Rincian PO &amp; Stok
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {items.map(({ key, parts, line, day, need, reserved, remaining }) => {
                                    const expanded = isRowExpanded(key);
                                    const isLate = day < today;

                                    return (
                                        <Fragment key={key}>
                                            <tr className="break-inside-avoid transition-colors hover:bg-[#F8FAFC]">
                                                <td className="px-5 py-3.5 align-top">
                                                    <div className="font-semibold text-ink">
                                                        {formatItemUnit(line.name, line.unit)}
                                                    </div>
                                                    <div className="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted">
                                                        <span className="tabular-nums">{formatDate(day)}</span>
                                                        {isLate && <Badge variant="danger">Terlambat</Badge>}
                                                        <span>·</span>
                                                        <span>{line.sku ? `SKU #${line.sku}` : 'Belum terpetakan'}</span>
                                                        {line.free > 0 && (
                                                            <Badge variant="success" className="print:hidden">
                                                                {`Stok bebas ${fmt(line.free)} ${line.unit}`}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <div className="mt-1.5 flex flex-wrap gap-1.5 text-[11px] text-muted">
                                                        {parts.map((p) => (
                                                            <span
                                                                key={p.line.id}
                                                                className="rounded-md bg-[#F5F7FA] px-2 py-0.5 tabular-nums"
                                                            >
                                                                {`${p.order.rs}: ${fmt(remainingQty(p.line))} ${line.unit}`}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </td>

                                                <td className="px-4 py-3.5 text-right align-top font-medium text-ink tabular-nums">
                                                    {`${fmt(need)} ${line.unit}`}
                                                </td>

                                                <td className="px-4 py-3.5 text-right align-top text-muted tabular-nums">
                                                    {`${fmt(reserved)} ${line.unit}`}
                                                </td>

                                                <td className="px-4 py-3.5 text-right align-top tabular-nums">
                                                    {remaining > 0 ? (
                                                        <span className="inline-block rounded-full bg-info-bg px-2.5 py-0.5 text-xs font-bold text-primary">
                                                            {`Beli ${fmt(remaining)} ${line.unit}`}
                                                        </span>
                                                    ) : (
                                                        <Badge variant="success">Cukup (0)</Badge>
                                                    )}
                                                </td>

                                                <td className="px-5 py-3.5 text-right align-top print:hidden">
                                                    <button
                                                        type="button"
                                                        aria-expanded={expanded}
                                                        onClick={() => toggleExpand(key)}
                                                        className="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                    >
                                                        <span>{`Rincian (${parts.length})`}</span>
                                                        <Icon
                                                            name="chevron"
                                                            className={`h-3.5 w-3.5 transition-transform duration-150 ${expanded ? 'rotate-180' : ''}`}
                                                        />
                                                    </button>
                                                </td>
                                            </tr>

                                            {expanded && (
                                                <tr className="bg-[#F8FAFC] print:hidden">
                                                    <td colSpan={5} className="px-5 py-4">
                                                        {line.free > 0 && (
                                                            <div className="mb-3 flex items-center gap-2 rounded-lg border border-success-border bg-success-bg px-3 py-2 text-xs text-success-text">
                                                                <Icon name="check" className="h-4 w-4 shrink-0" />
                                                                <span>
                                                                    {`Tersedia stok bebas gudang ${fmt(line.free)} ${line.unit}. Periksa kelayakan fisik sebelum mencadangkan ke PO di bawah.`}
                                                                </span>
                                                            </div>
                                                        )}

                                                        <div className="space-y-2.5">
                                                            {parts.map((p) => {
                                                                const lineLeft = remainingQty(p.line);
                                                                const receipts = sources.flatMap((s) =>
                                                                    s.destinations
                                                                        .filter((d) => d.id === p.line.id)
                                                                        .map((d, i) => ({
                                                                            key: `${s.id}-${i}`,
                                                                            receipt: s.receipt,
                                                                            qty: d.quantity,
                                                                            unit: s.unit,
                                                                        })),
                                                                );

                                                                return (
                                                                    <div
                                                                        key={p.line.id}
                                                                        className="rounded-xl border border-line bg-white p-3.5"
                                                                    >
                                                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                                                            <div>
                                                                                <p className="text-xs font-bold text-ink">
                                                                                    {p.order.rs}
                                                                                </p>
                                                                                <p className="text-xs text-muted tabular-nums">
                                                                                    {p.order.po}
                                                                                    {p.order.number !== p.order.po
                                                                                        ? ` · ${p.order.number}`
                                                                                        : ''}
                                                                                </p>
                                                                            </div>

                                                                            <div className="flex flex-wrap items-center gap-3 text-xs tabular-nums">
                                                                                <span className="text-muted">
                                                                                    {`Pesan ${fmt(p.line.quantity)} ${line.unit}`}
                                                                                </span>
                                                                                <span className="text-muted">
                                                                                    {`Cadangan ${fmt(p.line.reserved)} ${line.unit}`}
                                                                                </span>
                                                                                <span
                                                                                    className={
                                                                                        lineLeft < 0
                                                                                            ? 'font-semibold text-danger-text'
                                                                                            : 'font-semibold text-ink'
                                                                                    }
                                                                                >
                                                                                    {remainingText(lineLeft, line.unit)}
                                                                                </span>
                                                                            </div>
                                                                        </div>

                                                                        {receipts.length > 0 && (
                                                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                                                {receipts.map((r) => (
                                                                                    <Badge key={r.key} variant="info">
                                                                                        {`Nota ${r.receipt}: ${fmt(Number(r.qty))} ${r.unit}`}
                                                                                    </Badge>
                                                                                ))}
                                                                            </div>
                                                                        )}

                                                                        <StockReservePanel order={p.order} line={p.line} />
                                                                    </div>
                                                                );
                                                            })}
                                                        </div>
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </ErpLayout>
    );
}
