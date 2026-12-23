import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DateInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';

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
    customer_id: number | null;
    po: string;
    number: string;
    rs: string | null;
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
    overdue?: boolean;
    overdueCount?: number;
    sources: Source[];
    admin: boolean;
};

type ViewMode = 'per_rs' | 'gabungan';

const pillBtn =
    'inline-flex min-h-9 items-center justify-center rounded-full border border-line bg-white px-3.5 text-xs font-medium text-ink transition-colors duration-150 hover:bg-[#F5F7FA] disabled:cursor-not-allowed disabled:opacity-50';
const pillActive =
    'inline-flex min-h-9 items-center justify-center rounded-full bg-[#E4EDF9] px-3.5 text-xs font-semibold text-[#24457A] transition-colors duration-150 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500';

const fmt = (n: number) => n.toLocaleString('id-ID', { maximumFractionDigits: 3 });
const formatDate = (s: string) => s.slice(0, 10).split('-').reverse().join('/');
const orderTitle = (o: Order) => o.po + (o.number === o.po ? '' : ' · ' + o.number);
const fullOrderLabel = (o: Order) => (o.rs ?? 'Tanpa RS') + ' · ' + orderTitle(o);
const leftQty = (line: Line) => Math.round((line.quantity - line.reserved) * 1000) / 1000;
const formatItemUnit = (name: string, unit: string) => {
    const cleanName = name.trim();
    const cleanUnit = unit.trim();
    return cleanUnit && cleanName.toLowerCase().endsWith(cleanUnit.toLowerCase()) ? cleanName : `${cleanName} · ${cleanUnit}`;
};
const remainingText = (value: number, unit: string, prefix = 'Sisa') =>
    value < 0 ? `Alokasi berlebih ${fmt(Math.abs(value))} ${unit}` : `${prefix} ${fmt(value)} ${unit}`;

function Stock({ line, order }: { line: Line; order: Order }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const max = Math.min(line.quantity, Number((line.free + line.reserved).toFixed(3)));
    if (!max) return null;

    return (
        <div className="mt-2 print:hidden">
            <button
                type="button"
                className="text-xs font-semibold text-blue-700 hover:underline"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                {line.reserved ? 'Ubah cadangan' : 'Gunakan stok'} · {fmt(line.free)} {line.unit} bebas
            </button>
            {open && (
                <form
                    className="mt-2 space-y-2 rounded-xl border border-line bg-white p-3.5 text-xs"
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
                    <p className="text-muted">
                        Saldo gudang · {line.incoming ? 'Terakhir masuk ' + formatDate(line.incoming) : 'Tanggal masuk belum tercatat'}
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
                            defaultValue={max}
                            className="mt-1 block w-32 rounded-lg border border-line bg-white px-3 py-1.5 text-sm text-ink"
                        />
                    </label>
                    <p className="text-muted">Kurangi angka untuk memakai sebagian. Isi 0 untuk melepas cadangan.</p>
                    <label className="flex items-start gap-2">
                        <input required type="checkbox" className="mt-0.5" />
                        <span>Saya sudah memeriksa jumlah dan memastikan stok yang dipakai layak serta belum kedaluwarsa.</span>
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <button className={pillActive} disabled={busy}>
                            Konfirmasi
                        </button>
                        <button className={pillBtn} type="button" onClick={() => setOpen(false)}>
                            Abaikan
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

function Allocation({ sources, chosen, rows }: Pick<Props, 'sources' | 'rows'> & { chosen: Order[] }) {
    const [id, setId] = useState('');
    const [manual, setManual] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const source = sources.find((s) => String(s.id) === id);
    const eligible = (l: Line) => l.sku === source?.sku && l.unit === source?.unit && leftQty(l) > 0;
    const parts = chosen.flatMap((order) => order.lines.filter(eligible).map((line) => ({ order, line })));
    const limit = Math.min(source?.remaining ?? 0, parts[0]?.line.free ?? 0);
    const days = new Map<string, number>();
    for (const p of parts) days.set(p.order.date, (days.get(p.order.date) ?? 0) + leftQty(p.line));
    let balance = limit;
    const preview = parts.map(({ order, line }) => {
        const need = leftQty(line);
        return { order, line, need };
    });
    const proposals = new Map<string, boolean>();
    for (const [day, total] of days) {
        proposals.set(day, Number(total.toFixed(3)) <= balance);
        balance = Math.max(0, Number((balance - total).toFixed(3)));
    }
    const entries = preview.map(({ order, line, need }) => ({
        order: order.id,
        id: line.id,
        open: need,
        qty: Number(manual[line.id] ?? (proposals.get(order.date) ? need : 0)),
    }));
    const total = Number(entries.reduce((n, r) => n + r.qty, 0).toFixed(3));
    const earlier = source?.earlier || rows.some((o) => o.date < parts[0]?.order.date && !chosen.includes(o) && o.lines.some(eligible));

    return (
        <div className="rounded-xl border border-line bg-[#F8FAFC] p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-semibold text-ink">
                    Alokasi pembelian · {sources.filter((s) => s.remaining > 0).length} baris nota bersisa
                </p>
                <a href="/material-receipts/create" className="text-xs font-semibold text-blue-700 hover:underline">
                    Catat pembelian
                </a>
            </div>
            <p className="mt-1 text-xs text-muted">Hanya penerimaan layak yang dikonfirmasi gudang. Jumlah dibatasi saldo bebas bersama.</p>
            <select
                className="mt-2 block w-full rounded-xl border border-line bg-white px-3 py-2 text-xs font-medium text-ink"
                aria-label="Nota pembelian"
                value={id}
                onChange={(e) => {
                    setId(e.target.value);
                    setManual({});
                    setError('');
                }}
            >
                <option value="">Pilih nota dan barang</option>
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
                                <label key={line.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2 text-xs">
                                    <span>
                                        {formatDate(order.date)} · {fullOrderLabel(order)} · Kurang {fmt(need)} {line.unit}
                                    </span>
                                    <input
                                        type="number"
                                        className="w-24 rounded-lg border border-line bg-white px-2.5 py-1 text-right text-xs"
                                        required
                                        min="0"
                                        max={need}
                                        step="0.001"
                                        value={manual[line.id] ?? entries[i].qty}
                                        onChange={(e) => setManual({ ...manual, [line.id]: e.target.value })}
                                    />
                                    <span className={need - entries[i].qty < 0 ? 'font-semibold text-red-700' : 'text-muted'}>
                                        {remainingText(need - entries[i].qty, line.unit)}
                                    </span>
                                </label>
                            ))}
                            <p className="text-xs">
                                Alokasi {fmt(total)} dari {fmt(limit)} {source.unit} tersedia ·{' '}
                                <span className={source.remaining - total < 0 ? 'font-semibold text-red-700' : undefined}>
                                    {remainingText(source.remaining - total, source.unit, 'Sisa nota')}
                                </span>
                            </p>
                            <button className={pillActive} disabled={busy || total <= 0 || total > limit}>
                                Simpan pembagian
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

function groupOrdersByCustomer(ordersList: Order[]) {
    const map = new Map<string, { customerKey: string; rsName: string; orders: Order[] }>();
    for (const order of ordersList) {
        const customerKey = order.customer_id !== null ? `customer-${order.customer_id}` : `order-${order.id}`;
        if (!map.has(customerKey)) {
            map.set(customerKey, {
                customerKey,
                rsName: order.rs ?? 'Tanpa RS',
                orders: [],
            });
        }
        map.get(customerKey)!.orders.push(order);
    }
    return Array.from(map.values());
}

function aggregateCombinedItems(ordersList: Order[]) {
    const groups = new Map<string, { order: Order; line: Line }[]>();
    for (const order of ordersList) {
        for (const line of order.lines) {
            const key = [order.date, line.sku ?? 'line-' + line.id, line.unit].join(':');
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key)!.push({ order, line });
        }
    }

    return Array.from(groups.values()).map((parts) => {
        const { order, line } = parts[0];
        const need = parts.reduce((v, p) => v + p.line.quantity, 0);
        const reserved = parts.reduce((v, p) => v + p.line.reserved, 0);

        // Rincian jumlah per RS berdasarkan customer_id
        const byRsMap = new Map<string, { customerKey: string; rsName: string; quantity: number; reserved: number }>();
        for (const p of parts) {
            const customerKey = p.order.customer_id !== null ? `customer-${p.order.customer_id}` : `order-${p.order.id}`;
            if (!byRsMap.has(customerKey)) {
                byRsMap.set(customerKey, {
                    customerKey,
                    rsName: p.order.rs ?? 'Tanpa RS',
                    quantity: 0,
                    reserved: 0,
                });
            }
            const entry = byRsMap.get(customerKey)!;
            entry.quantity += p.line.quantity;
            entry.reserved += p.line.reserved;
        }

        return {
            parts,
            line,
            day: order.date,
            need: Number(need.toFixed(3)),
            reserved: Number(reserved.toFixed(3)),
            remaining: Number((need - reserved).toFixed(3)),
            rsBreakdown: Array.from(byRsMap.values()),
        };
    });
}

export default function ShoppingList({
    rows,
    today,
    tomorrow,
    from,
    to,
    all,
    overdue = false,
    overdueCount = 0,
    sources,
    admin,
}: Props) {
    const [viewMode, setViewMode] = useState<ViewMode>('per_rs');
    const [showDatePicker, setShowDatePicker] = useState(!all && !overdue && (from !== today || to !== today) && (from !== tomorrow || to !== tomorrow));
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<number[]>(() => rows.filter((o) => o.selected).map((o) => o.id));

    const q = query.trim().toLowerCase();
    const matches = rows.filter((o) => {
        if (!q) return true;
        return (
            (o.rs ?? '').toLowerCase().includes(q) ||
            o.po.toLowerCase().includes(q) ||
            o.number.toLowerCase().includes(q)
        );
    });

    // Mode Per RS dan Gabungan menampilkan semua PO pada tanggal terpilih;
    // 'chosen' adalah PO yang dicentang (untuk total Gabungan, Cetak, dan Unduh TXT).
    const chosen = matches.filter((o) => selected.includes(o.id));
    const unselectedMatches = matches.filter((o) => !selected.includes(o.id));

    const rsGroups = groupOrdersByCustomer(matches);
    const chosenRsGroups = groupOrdersByCustomer(chosen);
    const combinedItems = aggregateCombinedItems(chosen);

    const modeLabel = viewMode === 'per_rs' ? 'Per RS' : 'Gabungan';
    const periodLabel = overdue
        ? 'PO Terlambat'
        : all
          ? 'Semua tanggal'
          : formatDate(from) + (from === to ? '' : ' – ' + formatDate(to));
    const summary =
        unselectedMatches.length > 0
            ? `${modeLabel} · ${periodLabel} · ${chosen.length} dari ${matches.length} PO dicentang`
            : `${modeLabel} · ${periodLabel} · ${matches.length} PO`;

    const isTodayActive = !all && !overdue && from === today && to === today;
    const isTomorrowActive = !all && !overdue && from === tomorrow && to === tomorrow;

    function downloadTxt() {
        const lines: string[] = [summary];
        if (unselectedMatches.length > 0) {
            lines.push(`Catatan: ${unselectedMatches.length} PO tidak dicentang dikecualikan (${unselectedMatches.map(fullOrderLabel).join(', ')})`);
        }
        if (viewMode === 'per_rs') {
            for (const group of chosenRsGroups) {
                lines.push('');
                lines.push(`=== ${group.rsName} (${group.orders.length} PO) ===`);
                for (const order of group.orders) {
                    lines.push(`  [${formatDate(order.date)}] ${orderTitle(order)}`);
                    for (const line of order.lines) {
                        lines.push(`    - ${formatItemUnit(line.name, line.unit)}: ${fmt(line.quantity)} ${line.unit}${line.reserved > 0 ? ` (Cadangan ${fmt(line.reserved)})` : ''}`);
                    }
                }
            }
        } else {
            for (const item of combinedItems) {
                lines.push(
                    [
                        formatDate(item.day),
                        item.line.name,
                        item.line.unit,
                        'Butuh ' + fmt(item.need),
                        'Cadangan ' + fmt(item.reserved),
                        'Beli ' + fmt(item.remaining),
                    ].join(' | '),
                );
                for (const rs of item.rsBreakdown) {
                    lines.push(`  - ${rs.rsName}: ${fmt(rs.quantity)} ${item.line.unit}`);
                }
            }
        }

        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([lines.join('\r\n')], { type: 'text/plain;charset=utf-8' }));
        link.download = viewMode === 'per_rs' ? 'daftar-belanja-per-rs.txt' : 'daftar-belanja-gabungan.txt';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }

    const canExport = viewMode === 'per_rs' ? chosenRsGroups.length > 0 : combinedItems.length > 0;

    return (
        <ErpLayout title="Daftar Belanja">
            <PageHeader
                eyebrow="Operasional"
                title="Daftar Belanja"
                subtitle={summary}
                actions={
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <button type="button" className={pillBtn} disabled={!canExport} onClick={downloadTxt}>
                            Unduh TXT
                        </button>
                        <button type="button" className={pillActive} disabled={!canExport} onClick={() => window.print()}>
                            Cetak
                        </button>
                        {admin && (
                            <AppLink
                                href="/supply-orders?tab=timbang"
                                routeName="supply-orders.index"
                                className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-primary px-3.5 text-xs font-semibold text-white transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                <span>Lanjut ke Timbang</span>
                                <Icon name="arrow-right" className="h-3.5 w-3.5" />
                            </AppLink>
                        )}
                    </div>
                }
            />

            {/* Peringatan PO Terlambat / Tombol Kembali ke Hari Ini */}
            {overdue ? (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950 print:hidden">
                    <span className="font-semibold">
                        Menampilkan PO terlambat yang belum terkirim ({rows.length} PO).
                    </span>
                    <button
                        type="button"
                        className="inline-flex min-h-8 items-center rounded-full border border-amber-300 bg-white px-3.5 py-1 font-semibold text-amber-950 hover:bg-amber-100"
                        onClick={() => router.get('/shopping-list')}
                    >
                        Kembali ke Hari ini
                    </button>
                </div>
            ) : (
                overdueCount > 0 && (
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-xs text-danger-text print:hidden">
                        <span className="font-semibold">
                            Ada {overdueCount} PO terlambat yang belum terkirim.
                        </span>
                        <button
                            type="button"
                            className="inline-flex min-h-8 items-center rounded-full border border-danger-border bg-white px-3.5 py-1 font-semibold text-danger-text hover:bg-red-50"
                            onClick={() => router.get('/shopping-list', { overdue: 1 })}
                        >
                            Lihat PO Terlambat
                        </button>
                    </div>
                )
            )}

            {/* Bar Kontrol Ringkas: Tanggal, Tab Per RS | Gabungan, dan Pencarian */}
            <section className="mb-5 space-y-3 rounded-2xl border border-line bg-white p-4 text-sm print:hidden">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            className={isTodayActive ? pillActive : pillBtn}
                            onClick={() => {
                                setShowDatePicker(false);
                                router.get('/shopping-list');
                            }}
                        >
                            Hari ini
                        </button>
                        <button
                            type="button"
                            className={isTomorrowActive ? pillActive : pillBtn}
                            onClick={() => {
                                setShowDatePicker(false);
                                router.get('/shopping-list', { from: tomorrow, to: tomorrow });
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

                    <div role="tablist" aria-label="Mode tampilan daftar belanja" className="inline-flex w-full rounded-full border border-line bg-[#F5F7FA] p-1 sm:w-auto">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={viewMode === 'per_rs'}
                            onClick={() => setViewMode('per_rs')}
                            className={`flex-1 rounded-full px-4 py-1.5 text-xs font-semibold transition-colors sm:flex-none ${
                                viewMode === 'per_rs' ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'
                            }`}
                        >
                            Per RS
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={viewMode === 'gabungan'}
                            onClick={() => setViewMode('gabungan')}
                            className={`flex-1 rounded-full px-4 py-1.5 text-xs font-semibold transition-colors sm:flex-none ${
                                viewMode === 'gabungan' ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'
                            }`}
                        >
                            Gabungan
                        </button>
                    </div>
                </div>

                {showDatePicker && (
                    <form
                        className="flex flex-wrap items-center gap-2 border-t border-line pt-3 text-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const data = new FormData(e.currentTarget);
                            router.get('/shopping-list', { from: String(data.get('from')), to: String(data.get('to')) });
                        }}
                    >
                        <DateInput key={`from-${from}`} aria-label="Mulai kirim" name="from" required defaultValue={from} className="w-full sm:w-40" />
                        <span className="text-muted">sampai</span>
                        <DateInput key={`to-${to}`} aria-label="Akhir kirim" name="to" required defaultValue={to} className="w-full sm:w-40" />
                        <button className={pillActive}>Terapkan</button>
                        <button
                            type="button"
                            className={all ? pillActive : pillBtn}
                            onClick={() => router.get('/shopping-list', { all: 1 })}
                        >
                            Semua tanggal
                        </button>
                    </form>
                )}

                <div>
                    <input
                        type="search"
                        aria-label="Cari RS atau nomor PO"
                        placeholder="Cari nama RS atau nomor PO..."
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        className="w-full rounded-full border border-line bg-[#F8FAFC] px-4 py-2 text-sm text-ink placeholder:text-muted focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20"
                    />
                </div>
            </section>

            {/* Daftar Utama */}
            {!matches.length ? (
                <div className="rounded-2xl border border-line bg-white p-6 text-sm text-muted">
                    {rows.length === 0
                        ? 'Tidak ada pesanan berstatus Siap Disiapkan atau Sedang Disiapkan pada periode ini.'
                        : 'Tidak ada RS atau nomor PO yang cocok dengan pencarian.'}
                </div>
            ) : viewMode === 'per_rs' ? (
                <div className="space-y-4">
                    {rsGroups.map((group) => (
                        <section key={group.customerKey} className="overflow-hidden rounded-2xl border border-line bg-white">
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-[#F8FAFC] px-4 py-3">
                                <h2 className="text-base font-bold text-ink">{group.rsName}</h2>
                                <span className="rounded-full bg-[#E4EDF9] px-2.5 py-0.5 text-xs font-semibold text-[#24457A] tabular-nums">
                                    {group.orders.length} PO
                                </span>
                            </div>

                            <div className="divide-y divide-line">
                                {group.orders.map((order) => {
                                    const isSelected = selected.includes(order.id);
                                    return (
                                        <div
                                            key={order.id}
                                            className={`p-4 ${!isSelected ? 'bg-slate-50/80 print:hidden' : ''}`}
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="break-words text-sm font-semibold text-ink">
                                                        {orderTitle(order)}
                                                    </p>
                                                    <p className="text-xs text-muted">
                                                        Kirim {formatDate(order.date)}
                                                    </p>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {order.date < today && (
                                                        <span className="rounded-full bg-danger-bg px-2.5 py-0.5 text-xs font-semibold text-danger-text">
                                                            Terlambat
                                                        </span>
                                                    )}
                                                    {!isSelected && (
                                                        <span className="rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
                                                            Tidak dicentang
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            {order.changes.length > 0 && (
                                                <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                                    Revisi terakhir: {order.changes.map((c) => `${c.name} ${c.delta > 0 ? '+' : ''}${fmt(c.delta)} ${c.unit}`).join(', ')}
                                                </p>
                                            )}

                                            {order.lines.length === 0 ? (
                                                <p className="mt-2 text-xs text-muted">PO belum memiliki barang.</p>
                                            ) : (
                                                <ul className="mt-3 divide-y divide-line/70 rounded-xl border border-line bg-[#FCFDFE]">
                                                    {order.lines.map((line) => (
                                                        <li key={line.id} className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-3 py-2.5 text-sm">
                                                            <span className="min-w-0 flex-1 break-words font-medium text-ink">
                                                                {line.name}
                                                            </span>
                                                            <span className="shrink-0 font-semibold text-ink tabular-nums">
                                                                {fmt(line.quantity)} {line.unit}
                                                                {line.reserved > 0 && (
                                                                    <span className="ml-2 text-xs font-normal text-emerald-700">
                                                                        (cadangan {fmt(line.reserved)})
                                                                    </span>
                                                                )}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                    ))}
                </div>
            ) : (
                <div className="space-y-3">
                    {unselectedMatches.length > 0 && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950">
                            <span className="font-semibold">
                                Total Gabungan menghitung {chosen.length} PO yang dicentang.
                            </span>{' '}
                            {unselectedMatches.length} PO tidak dicentang ({unselectedMatches.map(fullOrderLabel).join(', ')}). Ubah pilihan di bagian Kelola di bawah.
                        </div>
                    )}

                    {!combinedItems.length ? (
                        <div className="rounded-2xl border border-line bg-white p-6 text-sm text-muted">
                            Tidak ada PO yang dicentang. Aktifkan centang PO di bagian Kelola di bawah untuk melihat total Gabungan.
                        </div>
                    ) : (
                        <div className="divide-y divide-line rounded-2xl border border-line bg-white">
                            {combinedItems.map((item) => (
                                <article key={`${item.day}:${item.line.sku ?? item.line.id}:${item.line.unit}`} className="break-inside-avoid p-4 text-sm">
                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="min-w-0">
                                            <h3 className="break-words font-semibold text-ink">
                                                {formatItemUnit(item.line.name, item.line.unit)}
                                            </h3>
                                            <p className="text-xs text-muted">
                                                Kirim {formatDate(item.day)} {item.day < today ? '· Terlambat' : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs tabular-nums sm:text-sm">
                                            <span className="text-muted">Butuh {fmt(item.need)}</span>
                                            <span className="text-muted">Cadangan {fmt(item.reserved)}</span>
                                            <strong className={item.remaining > 0 ? 'text-blue-700' : 'text-emerald-700'}>
                                                Beli {fmt(item.remaining)} {item.line.unit}
                                            </strong>
                                        </div>
                                    </div>

                                    <ul className="mt-2.5 flex flex-wrap gap-2">
                                        {item.rsBreakdown.map((rs) => (
                                            <li
                                                key={rs.customerKey}
                                                className="rounded-lg border border-line bg-[#F8FAFC] px-2.5 py-1 text-xs text-ink tabular-nums"
                                            >
                                                <span className="font-medium">{rs.rsName}:</span> {fmt(rs.quantity)} {item.line.unit}
                                            </li>
                                        ))}
                                    </ul>
                                </article>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* Bagian Kelola: Tertutup Secara Default */}
            {matches.length > 0 && (
                <details className="mt-6 rounded-2xl border border-line bg-white p-4 text-sm print:hidden">
                    <summary className="cursor-pointer font-semibold text-ink">
                        Kelola (Pilih PO, Alokasi Pembelian &amp; Cadangan Stok)
                    </summary>

                    <div className="mt-4 space-y-5 border-t border-line pt-4">
                        {/* 1. Centang PO */}
                        <div>
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <label className="flex items-center gap-2 text-xs font-semibold text-ink">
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
                                    <span>Pilih semua PO ({chosen.length}/{matches.length})</span>
                                </label>
                                {admin ? (
                                    <button
                                        type="button"
                                        className={pillBtn}
                                        onClick={() =>
                                            router.post(
                                                '/shopping-list/selection',
                                                { scope: matches.map((o) => o.id), selected: chosen.map((o) => o.id) },
                                                { preserveScroll: true, preserveState: false },
                                            )
                                        }
                                    >
                                        Simpan pilihan untuk Gudang ({chosen.length} PO)
                                    </button>
                                ) : (
                                    <span className="text-xs text-muted">
                                        Pilihan awal mengikuti Admin. Perubahan centang hanya berlaku di tampilan ini.
                                    </span>
                                )}
                            </div>

                            <div className="grid max-h-52 gap-2 overflow-auto rounded-xl border border-line bg-[#F8FAFC] p-3 text-xs">
                                {matches.map((o) => (
                                    <label key={o.id} className="flex items-center justify-between gap-3">
                                        <span className="flex min-w-0 items-center gap-2">
                                            <input
                                                type="checkbox"
                                                checked={selected.includes(o.id)}
                                                onChange={(e) =>
                                                    setSelected(
                                                        e.target.checked
                                                            ? [...selected, o.id]
                                                            : selected.filter((id) => id !== o.id),
                                                    )
                                                }
                                            />
                                            <span className="truncate">
                                                {formatDate(o.date)} · {fullOrderLabel(o)}
                                            </span>
                                        </span>
                                        {o.date < today && (
                                            <span className="shrink-0 rounded-full bg-danger-bg px-2 py-0.5 text-[11px] font-semibold text-danger-text">
                                                Terlambat
                                            </span>
                                        )}
                                    </label>
                                ))}
                            </div>
                        </div>

                        {/* 2. Alokasi Pembelian (khusus Admin) */}
                        {admin && <Allocation key={chosen.map((o) => o.id).join(',')} sources={sources} chosen={chosen} rows={rows} />}

                        {/* 3. Cadangan Stok per PO */}
                        <div className="space-y-3">
                            <h3 className="text-xs font-bold uppercase tracking-wider text-muted">
                                Cadangan Stok &amp; Sumber Pembelian per PO
                            </h3>
                            {matches.map((order) => (
                                <div key={order.id} className="rounded-xl border border-line bg-[#F8FAFC] p-3.5 text-xs">
                                    <p className="font-semibold text-ink">
                                        {formatDate(order.date)} · {fullOrderLabel(order)}
                                    </p>
                                    <div className="mt-2 divide-y divide-line">
                                        {order.lines.map((line) => (
                                            <div key={line.id} className="py-2 first:pt-0 last:pb-0">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="font-medium text-ink">{formatItemUnit(line.name, line.unit)}</span>
                                                    <span className="tabular-nums text-muted">
                                                        Pesan {fmt(line.quantity)} · Cadangan {fmt(line.reserved)} ·{' '}
                                                        <strong className={leftQty(line) < 0 ? 'text-red-700' : 'text-ink'}>
                                                            {remainingText(leftQty(line), line.unit)}
                                                        </strong>
                                                    </span>
                                                </div>
                                                {sources.flatMap((s) =>
                                                    s.destinations
                                                        .filter((d) => d.id === line.id)
                                                        .map((d, i) => (
                                                            <p key={s.id + '-' + i} className="mt-0.5 text-muted">
                                                                {s.receipt} · {fmt(Number(d.quantity))} {s.unit}
                                                            </p>
                                                        )),
                                                )}
                                                <Stock order={order} line={line} />
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </details>
            )}
        </ErpLayout>
    );
}
