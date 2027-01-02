import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { DateInput, FORM_INPUT_CLASS, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDateTime, formatRupiah } from '@/lib/units';

interface HistoryEntry {
    id: string;
    type: 'po' | 'purchase' | 'delivery' | 'price' | 'invoice';
    type_label: string;
    reference: string;
    customer_id: number | null;
    customer_name: string;
    summary: string;
    amount: number | null;
    status: string;
    status_label: string;
    actor_name: string;
    timestamp: string;
    timestamp_label: string;
    date_iso: string;
    detail_url: string;
    detail_route: string;
}

interface Props {
    entries: HistoryEntry[];
    totalCount: number;
    customers: Array<{ id: number; name: string; city?: string | null }>;
    filters: {
        customer_id: string;
        type: string;
        status: string;
        from: string;
        to: string;
        search: string;
    };
}

const TYPE_OPTIONS = [
    { value: 'all', label: 'Semua Aktivitas' },
    { value: 'po', label: 'PO Masuk' },
    { value: 'purchase', label: 'Pembelian' },
    { value: 'delivery', label: 'Packing & Nota' },
    { value: 'price', label: 'Perubahan Harga' },
    { value: 'invoice', label: 'Invoice & Pembayaran' },
] as const;

function typeVariant(type: HistoryEntry['type'] | string): BadgeVariant {
    switch (type) {
        case 'po':
            return 'info';
        case 'purchase':
            return 'neutral';
        case 'delivery':
            return 'success';
        case 'price':
            return 'warning';
        case 'invoice':
            return 'info';
        default:
            return 'neutral';
    }
}

function statusVariant(status: string): BadgeVariant {
    if (['approved', 'confirmed', 'delivered', 'paid', 'updated'].includes(status)) {
        return 'success';
    }
    if (['rejected', 'cancelled'].includes(status)) {
        return 'danger';
    }
    return 'warning';
}

export default function TransactionHistoryIndex({
    entries,
    totalCount,
    customers,
    filters,
}: Props) {
    const [customerId, setCustomerId] = useState(filters.customer_id);
    const [type, setType] = useState(filters.type || 'all');
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [search, setSearch] = useState(filters.search);

    const applyFilters = (patch?: Partial<Props['filters']>) => {
        const next = {
            customer_id: patch?.customer_id ?? filters.customer_id,
            type: patch?.type ?? (filters.type || 'all'),
            status: patch?.status ?? filters.status,
            from: patch?.from ?? filters.from,
            to: patch?.to ?? filters.to,
            search: patch?.search ?? filters.search,
        };
        const params: Record<string, string> = {};
        if (next.customer_id) params.customer_id = next.customer_id;
        if (next.type && next.type !== 'all') params.type = next.type;
        if (next.status) params.status = next.status;
        if (next.from) params.from = next.from;
        if (next.to) params.to = next.to;
        if (next.search.trim()) params.search = next.search.trim();

        router.get('/transaction-history', params, { preserveState: true, preserveScroll: true });
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        applyFilters({
            customer_id: customerId,
            type,
            from,
            to,
            search,
        });
    };

    const handleReset = () => {
        setCustomerId('');
        setType('all');
        setFrom('');
        setTo('');
        setSearch('');
        router.get('/transaction-history', {}, { preserveState: true, preserveScroll: true });
    };

    return (
        <ErpLayout title="Riwayat Transaksi">
            <PageHeader
                eyebrow="Audit & Penelusuran"
                title="Riwayat Transaksi"
                subtitle="Jejak terpusat seluruh PO, pembelian, packing, perubahan harga, nota harian, invoice, dan pelunasan."
            />

            <div className="space-y-5">
                <Card>
                    <search>
                        <form onSubmit={handleSubmit} className="space-y-3" aria-label="Filter riwayat transaksi">
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                <div className="min-w-0">
                                    <label htmlFor="history-rs" className="mb-1 block text-xs font-semibold text-ink">
                                        Rumah Sakit
                                    </label>
                                    <select
                                        id="history-rs"
                                        value={customerId}
                                        onChange={(e) => {
                                            setCustomerId(e.target.value);
                                            applyFilters({ customer_id: e.target.value });
                                        }}
                                        className={FORM_INPUT_CLASS}
                                    >
                                        <option value="">Semua Rumah Sakit</option>
                                        {customers.map((rs) => (
                                            <option key={rs.id} value={String(rs.id)}>
                                                {rs.city ? `${rs.name} (${rs.city})` : rs.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="min-w-0">
                                    <label htmlFor="history-type" className="mb-1 block text-xs font-semibold text-ink">
                                        Jenis Aktivitas
                                    </label>
                                    <select
                                        id="history-type"
                                        value={type}
                                        onChange={(e) => {
                                            setType(e.target.value);
                                            applyFilters({ type: e.target.value });
                                        }}
                                        className={FORM_INPUT_CLASS}
                                    >
                                        {TYPE_OPTIONS.map((opt) => (
                                            <option key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="min-w-0">
                                    <label htmlFor="history-from" className="mb-1 block text-xs font-semibold text-ink">
                                        Dari Tanggal
                                    </label>
                                    <DateInput id="history-from" value={from} onChange={setFrom} />
                                </div>

                                <div className="min-w-0">
                                    <label htmlFor="history-to" className="mb-1 block text-xs font-semibold text-ink">
                                        Sampai Tanggal
                                    </label>
                                    <DateInput id="history-to" value={to} onChange={setTo} />
                                </div>

                                <div className="min-w-0">
                                    <label htmlFor="history-search" className="mb-1 block text-xs font-semibold text-ink">
                                        Pencarian
                                    </label>
                                    <TextInput
                                        id="history-search"
                                        type="search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="No. PO, nota, RS, pelaku..."
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <p className="text-xs text-muted tabular-nums">
                                    {`Menampilkan ${entries.length} dari ${totalCount} aktivitas`}
                                </p>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button type="submit" size="sm">
                                        Terapkan Filter
                                    </Button>
                                    <Button type="button" size="sm" variant="outline" onClick={handleReset}>
                                        Atur Ulang
                                    </Button>
                                </div>
                            </div>
                        </form>
                    </search>
                </Card>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar riwayat transaksi operasional"
                        className="table-region overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        <table className="w-full min-w-[820px] text-left text-xs">
                            <thead className="border-b border-line bg-canvas text-[11px] font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-4 py-3">Waktu</th>
                                    <th scope="col" className="px-4 py-3">Aktivitas</th>
                                    <th scope="col" className="px-4 py-3">Referensi &amp; Pihak</th>
                                    <th scope="col" className="px-4 py-3">Ringkasan</th>
                                    <th scope="col" className="px-4 py-3 text-right">Nominal</th>
                                    <th scope="col" className="px-4 py-3">Status &amp; Pelaku</th>
                                    <th scope="col" className="px-4 py-3 text-right">Detail</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {entries.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-4 py-8 text-center text-muted">
                                            Belum ada riwayat transaksi yang sesuai dengan filter ini.
                                        </td>
                                    </tr>
                                ) : (
                                    entries.map((entry) => (
                                        <tr key={entry.id} className="hover:bg-canvas/70">
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-[11px] tabular-nums text-muted">
                                                {formatCompactDateTime(entry.timestamp || entry.timestamp_label)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge variant={typeVariant(entry.type)}>
                                                    {entry.type_label}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-mono font-semibold text-ink">{entry.reference}</p>
                                                <p className="text-[11px] text-muted">{entry.customer_name}</p>
                                            </td>
                                            <td className="max-w-xs break-words px-4 py-3 text-ink">
                                                {entry.summary}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right font-mono font-semibold tabular-nums text-ink">
                                                {entry.amount !== null ? formatRupiah(entry.amount) : '-'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant={statusVariant(entry.status)}>
                                                    {entry.status_label}
                                                </Badge>
                                                <p className="mt-1 text-[11px] text-muted">{entry.actor_name}</p>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <AppLink
                                                    href={entry.detail_url}
                                                    routeName={entry.detail_route}
                                                    className="inline-flex min-h-8 items-center rounded font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                >
                                                    Lihat Detail
                                                </AppLink>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>
        </ErpLayout>
    );
}
