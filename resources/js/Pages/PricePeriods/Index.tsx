import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { DateInput, FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import ImportPreviewPanel, {
    type ApplyPreviewPayload,
    type ApplyPreviewResult,
    type CatalogItem,
} from './ImportPreviewPanel';

type Item = CatalogItem;
type CustomerOption = { id: number; name: string; city?: string | null; nota_code?: string | null };
type PriceEntry = { name: string; unit: string; price: number };
type Period = {
    id: number;
    customer_id: number | null;
    customer_name?: string | null;
    customer_nota_code?: string | null;
    starts_on: string;
    ends_on: string;
    published_at: string | null;
    prices: Record<number, PriceEntry>;
};
type Draft = {
    id: number | null;
    customer_id: string;
    starts_on: string;
    ends_on: string;
    prices: Record<number, string>;
};

function formatSignedPercent(diff: number, prev: number): string {
    if (prev <= 0) {
        return '';
    }
    const pct = (diff / prev) * 100;
    const sign = pct > 0 ? '+' : '';
    return `${sign}${pct.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
}

function findPreviousPublished(target: Period, allPeriods: Period[]): Period | null {
    const candidates = allPeriods
        .filter(
            (p) =>
                p.published_at !== null &&
                p.id !== target.id &&
                p.customer_id === target.customer_id &&
                p.starts_on < target.starts_on,
        )
        .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id);

    return candidates[0] ?? null;
}

function summarizeDiff(current: Record<number, PriceEntry>, prev: Period | null) {
    if (!prev) {
        return { up: 0, down: 0, added: 0, changed: 0 };
    }

    let up = 0;
    let down = 0;
    let added = 0;

    for (const [idKey, item] of Object.entries(current)) {
        const prevItem = prev.prices[Number(idKey)];
        if (!prevItem || prevItem.unit !== item.unit) {
            added++;
            continue;
        }
        const delta = Number((item.price - prevItem.price).toFixed(2));
        if (delta > 0) {
            up++;
        } else if (delta < 0) {
            down++;
        }
    }

    return { up, down, added, changed: up + down + added };
}

function DiffCell({ current, prev }: { current: number | null; prev: number | null }) {
    if (current === null) {
        return <span className="text-xs text-muted">—</span>;
    }
    if (prev === null) {
        return <Badge variant="info">Baru</Badge>;
    }
    const delta = Number((current - prev).toFixed(2));
    if (delta === 0) {
        return <span className="text-xs text-muted">Tetap</span>;
    }
    const pct = formatSignedPercent(delta, prev);
    const label = pct
        ? `${formatRupiah(delta, { signed: true })} (${pct})`
        : formatRupiah(delta, { signed: true });

    return (
        <Badge variant={delta > 0 ? 'danger' : 'success'}>
            <Icon name={delta > 0 ? 'arrow-up' : 'arrow-down'} className="h-3 w-3" />
            <span>{label}</span>
        </Badge>
    );
}

function resolveCustomerFilter(
    selectedCustomerId: number | string | null | undefined,
    customers: CustomerOption[],
): string {
    if (selectedCustomerId === null || selectedCustomerId === undefined || selectedCustomerId === '') {
        return 'all';
    }
    const normalized = String(selectedCustomerId);
    if (customers.length > 0 && !customers.some((c) => String(c.id) === normalized)) {
        return 'all';
    }
    return normalized;
}

export default function Index({
    catalog,
    periods,
    customers = [],
    selectedCustomerId = null,
}: {
    catalog: Item[];
    periods: Period[];
    customers?: CustomerOption[];
    selectedCustomerId?: number | string | null;
}) {
    const [selectedCustomerFilter, setSelectedCustomerFilter] = useState<string>(() =>
        resolveCustomerFilter(selectedCustomerId, customers),
    );
    const prevSelectedCustomerIdRef = useRef(selectedCustomerId);
    const [draftSessionKey, setDraftSessionKey] = useState(0);
    const [search, setSearch] = useState('');
    const [draftOnlyChanged, setDraftOnlyChanged] = useState(false);
    const [base, setBase] = useState<Record<number, string>>({});
    const [baseLabel, setBaseLabel] = useState<string | null>(null);
    const form = useForm<Draft>({ id: null, customer_id: '', starts_on: '', ends_on: '', prices: {} });
    const { auth, errors } = usePage().props;
    const canPublish = Boolean(auth.permissions['ptmas.prices.publish']);

    useEffect(() => {
        if (prevSelectedCustomerIdRef.current !== selectedCustomerId) {
            prevSelectedCustomerIdRef.current = selectedCustomerId;
            setSelectedCustomerFilter(resolveCustomerFilter(selectedCustomerId, customers));
        }
    }, [selectedCustomerId, customers]);

    const [viewing, setViewing] = useState<number | null>(null);
    const [viewSearch, setViewSearch] = useState('');
    const [viewOnlyChanged, setViewOnlyChanged] = useState(false);

    const visiblePeriods = useMemo(() => {
        if (selectedCustomerFilter === 'all') {
            return periods;
        }
        if (selectedCustomerFilter === 'global') {
            return periods.filter((p) => p.customer_id === null);
        }
        const targetId = Number(selectedCustomerFilter);
        return periods.filter((p) => p.customer_id === targetId);
    }, [periods, selectedCustomerFilter]);

    const latestPublished = useMemo(
        () =>
            visiblePeriods
                .filter((p) => p.published_at)
                .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id)[0] ?? null,
        [visiblePeriods],
    );

    function openDraft(period?: Period, edit = false) {
        const referencePeriod =
            edit && period ? findPreviousPublished(period, periods) ?? period : period ?? latestPublished;

        const prices: Record<number, string> = {};
        const baseline: Record<number, string> = {};

        for (const item of catalog) {
            const sourceEntry = period?.prices[item.id];
            prices[item.id] = period
                ? sourceEntry?.unit === item.unit
                    ? String(sourceEntry.price)
                    : ''
                : Number(item.selling_price) > 0
                  ? String(item.selling_price)
                  : '';

            const refEntry = referencePeriod?.prices[item.id];
            baseline[item.id] = referencePeriod
                ? refEntry?.unit === item.unit
                    ? String(refEntry.price)
                    : ''
                : Number(item.selling_price) > 0
                  ? String(item.selling_price)
                  : '';
        }

        const defaultCustomerId =
            period?.customer_id != null
                ? String(period.customer_id)
                : selectedCustomerFilter !== 'all' && selectedCustomerFilter !== 'global'
                  ? selectedCustomerFilter
                  : '';

        setBase(baseline);
        setBaseLabel(
            referencePeriod
                ? `${referencePeriod.customer_name ? `${referencePeriod.customer_name} · ` : ''}${formatCompactDate(referencePeriod.starts_on)} — ${formatCompactDate(referencePeriod.ends_on)}`
                : 'Harga dasar katalog',
        );
        setSearch('');
        setDraftOnlyChanged(false);
        setDraftSessionKey((k) => k + 1);
        form.setData({
            id: edit && period ? period.id : null,
            customer_id: defaultCustomerId,
            starts_on: edit && period ? period.starts_on : '',
            ends_on: edit && period ? period.ends_on : '',
            prices,
        });
    }

    const activeDraftCustomerLabel = useMemo(() => {
        if (!form.data.customer_id) {
            return '';
        }
        const match = customers.find((c) => String(c.id) === form.data.customer_id);
        if (!match) {
            return `RS #${form.data.customer_id}`;
        }
        return match.nota_code ? `${match.nota_code} — ${match.name}` : match.name;
    }, [customers, form.data.customer_id]);

    function handleApplyImportPreview(payload: ApplyPreviewPayload): ApplyPreviewResult {
        if (
            !payload.customerId ||
            payload.customerId !== form.data.customer_id ||
            payload.startsOn !== form.data.starts_on ||
            payload.endsOn !== form.data.ends_on
        ) {
            return {
                ok: false,
                message:
                    'Konteks rumah sakit atau tanggal periode berubah. Muat ulang pratinjau sebelum menerapkan ke draf.',
            };
        }

        const activeCatalogIds = new Set(catalog.map((item) => item.id));
        const seen = new Set<number>();
        for (const entry of payload.entries) {
            if (!activeCatalogIds.has(entry.ingredient_id)) {
                return {
                    ok: false,
                    message: `SKU #${entry.ingredient_id} tidak ada di katalog aktif.`,
                };
            }
            if (seen.has(entry.ingredient_id)) {
                return {
                    ok: false,
                    message: `SKU #${entry.ingredient_id} duplikat dan tidak dapat diterapkan.`,
                };
            }
            seen.add(entry.ingredient_id);
        }

        const nextPrices: Record<number, string> = {};
        let cleared = 0;
        let kept = 0;
        for (const item of catalog) {
            if (payload.replaceUnlisted) {
                if (!seen.has(item.id) && form.data.prices[item.id]) {
                    cleared += 1;
                }
                nextPrices[item.id] = '';
            } else {
                const currentValue = form.data.prices[item.id] ?? '';
                nextPrices[item.id] = currentValue;
                if (!seen.has(item.id) && currentValue !== '') {
                    kept += 1;
                }
            }
        }

        for (const entry of payload.entries) {
            nextPrices[entry.ingredient_id] = entry.price;
        }

        form.setData('prices', nextPrices);
        const detail = payload.replaceUnlisted
            ? cleared > 0
                ? ` ${cleared} SKU di luar berkas dikosongkan.`
                : ''
            : kept > 0
              ? ` ${kept} SKU lain tetap dipertahankan.`
              : '';

        return {
            ok: true,
            message: `${payload.entries.length} harga SKU berhasil diterapkan ke draf (belum tersimpan).${detail} Klik "Simpan Draf" untuk menyimpan.`,
        };
    }

    const draftStats = useMemo(() => {
        let up = 0;
        let down = 0;
        for (const item of catalog) {
            const curRaw = form.data.prices[item.id];
            const prevRaw = base[item.id];
            if (!curRaw || !prevRaw) continue;
            const delta = Number((Number(curRaw) - Number(prevRaw)).toFixed(2));
            if (delta > 0) up++;
            else if (delta < 0) down++;
        }
        return { up, down };
    }, [catalog, form.data.prices, base]);

    const isDraftOpen = Object.keys(base).length > 0;

    return (
        <ErpLayout title="Periode harga jual">
            <section className="space-y-4 text-ink">
                <PageHeader
                    title="Harga Jual per Rumah Sakit"
                    subtitle="Setiap rumah sakit memiliki daftar harga jual periode masing-masing. Harga PO mengikuti tanggal pesanan asli dan RS pengirim."
                    actions={
                        <Button variant="primary" onClick={() => openDraft(latestPublished ?? undefined)}>
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Buat Periode Harga</span>
                        </Button>
                    }
                />

                {customers.length > 0 && (
                    <div className="rounded-[20px] border border-line bg-white px-4 py-3">
                        <div className="flex items-center gap-2.5">
                            <span className="shrink-0 text-xs font-semibold text-muted">Filter RS:</span>
                            <div
                                role="region"
                                aria-label="Filter rumah sakit dapat digeser ke samping"
                                className="flex min-w-0 flex-1 flex-nowrap items-center gap-2 overflow-x-auto overscroll-x-contain pb-1 [scrollbar-width:thin]"
                            >
                                <button
                                    type="button"
                                    onClick={() => setSelectedCustomerFilter('all')}
                                    className={`inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-full px-3.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary ${
                                        selectedCustomerFilter === 'all'
                                            ? 'bg-primary text-white'
                                            : 'border border-line bg-white text-ink hover:bg-[#F5F7FA]'
                                    }`}
                                >
                                    {`Semua RS (${periods.length})`}
                                </button>
                                {customers.map((c) => {
                                    const count = periods.filter((p) => p.customer_id === c.id).length;
                                    const active = selectedCustomerFilter === String(c.id);
                                    return (
                                        <button
                                            key={c.id}
                                            type="button"
                                            onClick={() => setSelectedCustomerFilter(String(c.id))}
                                            className={`inline-flex h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-3.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary ${
                                                active
                                                    ? 'bg-primary text-white'
                                                    : 'border border-line bg-white text-ink hover:bg-[#F5F7FA]'
                                            }`}
                                        >
                                            <span>{c.nota_code ? `${c.nota_code} · ${c.name}` : c.name}</span>
                                            <span className={active ? 'text-white/80' : 'text-muted'}>({count})</span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                )}

                {Object.values(errors).map((error, i) => (
                    <div
                        role="alert"
                        key={i}
                        className="flex items-center gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-sm text-danger-text"
                    >
                        <Icon name="alert" className="h-4 w-4 shrink-0" />
                        <span>{String(error)}</span>
                    </div>
                ))}

                {visiblePeriods.map((period) => {
                    const prevPeriod = findPreviousPublished(period, periods);
                    const diffSummary = summarizeDiff(period.prices, prevPeriod);
                    const isViewing = viewing === period.id;

                    const viewRows = isViewing
                        ? Object.entries(period.prices)
                              .map(([idStr, item]) => {
                                  const numId = Number(idStr);
                                  const prevEntry = prevPeriod?.prices[numId];
                                  const prevPrice =
                                      prevEntry && prevEntry.unit === item.unit ? prevEntry.price : null;
                                  const delta = prevPrice !== null ? Number((item.price - prevPrice).toFixed(2)) : null;
                                  const isChanged = prevPeriod !== null && (prevPrice === null || delta !== 0);
                                  return { id: numId, item, prevPrice, delta, isChanged };
                              })
                              .filter((row) => {
                                  if (viewOnlyChanged && !row.isChanged) {
                                      return false;
                                  }
                                  if (!viewSearch.trim()) {
                                      return true;
                                  }
                                  return `#${row.id} ${row.item.name}`
                                      .toLowerCase()
                                      .includes(viewSearch.trim().toLowerCase());
                              })
                        : [];

                    const customerBadgeLabel = period.customer_name
                        ? period.customer_nota_code
                            ? `${period.customer_nota_code} · ${period.customer_name}`
                            : period.customer_name
                        : 'Umum (Semua RS)';

                    return (
                        <article key={period.id} className="overflow-hidden rounded-[20px] border border-line bg-white">
                            <div className="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center lg:justify-between lg:gap-4">
                                <div className="min-w-0 flex-1">
                                    <div className="flex min-w-0 flex-nowrap items-center gap-2">
                                        <Badge
                                            variant={period.customer_id ? 'info' : 'neutral'}
                                            className="min-w-0 max-w-full truncate"
                                            title={customerBadgeLabel}
                                        >
                                            {customerBadgeLabel}
                                        </Badge>
                                        <Badge variant={period.published_at ? 'success' : 'warning'} className="shrink-0">
                                            {period.published_at ? 'Terbit' : 'Draf'}
                                        </Badge>
                                        <Badge variant="neutral" className="shrink-0">
                                            {`${Object.keys(period.prices).length} barang`}
                                        </Badge>

                                        {prevPeriod && diffSummary.up > 0 && (
                                            <Badge variant="danger" className="shrink-0">
                                                <Icon name="arrow-up" className="h-3 w-3" />
                                                <span>{`${diffSummary.up} naik`}</span>
                                            </Badge>
                                        )}
                                        {prevPeriod && diffSummary.down > 0 && (
                                            <Badge variant="success" className="shrink-0">
                                                <Icon name="arrow-down" className="h-3 w-3" />
                                                <span>{`${diffSummary.down} turun`}</span>
                                            </Badge>
                                        )}
                                        {prevPeriod && diffSummary.added > 0 && (
                                            <Badge variant="info" className="shrink-0">{`${diffSummary.added} baru`}</Badge>
                                        )}
                                        {prevPeriod && diffSummary.changed === 0 && (
                                            <Badge variant="neutral" className="shrink-0">Sama dgn periode lalu</Badge>
                                        )}
                                    </div>
                                    <div className="mt-1.5 flex min-w-0 items-center gap-2 text-xs text-muted">
                                        <strong className="shrink-0 whitespace-nowrap text-sm font-bold text-ink">
                                            {`${formatCompactDate(period.starts_on)} — ${formatCompactDate(period.ends_on)}`}
                                        </strong>
                                        {prevPeriod && (
                                            <span className="min-w-0 truncate">
                                                {`· Pembanding: ${formatCompactDate(prevPeriod.starts_on)} — ${formatCompactDate(prevPeriod.ends_on)}`}
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div className="flex shrink-0 flex-nowrap items-center gap-1.5 overflow-x-auto overscroll-x-contain pb-0.5 [scrollbar-width:thin]">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="shrink-0 whitespace-nowrap"
                                        aria-expanded={isViewing}
                                        aria-controls={`prices-${period.id}`}
                                        onClick={() => {
                                            if (isViewing) {
                                                setViewing(null);
                                            } else {
                                                setViewing(period.id);
                                                setViewSearch('');
                                                setViewOnlyChanged(prevPeriod !== null && diffSummary.changed > 0);
                                            }
                                        }}
                                    >
                                        <Icon name={isViewing ? 'eye-off' : 'eye'} className="h-3.5 w-3.5" />
                                        <span>{isViewing ? 'Tutup' : 'Lihat Harga'}</span>
                                    </Button>

                                    <a
                                        className="inline-flex min-h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-[20px] border border-line bg-white px-3.5 py-1.5 text-xs font-medium text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                        href={`/admin/price-periods/${period.id}/export?format=xlsx`}
                                    >
                                        <Icon name="table" className="h-3.5 w-3.5 text-success-text" />
                                        <span>Unduh Excel</span>
                                    </a>

                                    {period.published_at ? (
                                        <>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="shrink-0 whitespace-nowrap"
                                                title="Membuat draf periode baru dari daftar harga ini tanpa mengubah periode terbit"
                                                onClick={() => openDraft(period)}
                                            >
                                                Salin Periode
                                            </Button>
                                            <a
                                                className="inline-flex min-h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-[20px] border border-line bg-white px-3.5 py-1.5 text-xs font-medium text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                href={`/admin/price-periods/${period.id}/pdf`}
                                            >
                                                <Icon name="file" className="h-3.5 w-3.5 text-primary" />
                                                <span>Unduh PDF</span>
                                            </a>
                                        </>
                                    ) : (
                                        <>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="shrink-0 whitespace-nowrap"
                                                onClick={() => openDraft(period, true)}
                                            >
                                                <Icon name="pencil" className="h-3.5 w-3.5" />
                                                <span>Edit Draf</span>
                                            </Button>
                                            {canPublish ? (
                                                <Button
                                                    variant="primary"
                                                    size="sm"
                                                    className="shrink-0 whitespace-nowrap"
                                                    onClick={() => {
                                                        if (confirm('Terbitkan draf tersimpan? Harga terbit akan dikunci.')) {
                                                            router.post(`/admin/price-periods/${period.id}/publish`);
                                                        }
                                                    }}
                                                >
                                                    Terbitkan
                                                </Button>
                                            ) : (
                                                <span className="shrink-0 whitespace-nowrap text-xs font-medium text-muted">
                                                    Menunggu penerbitan oleh Pemilik
                                                </span>
                                            )}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="shrink-0 whitespace-nowrap"
                                                onClick={() => openDraft(period)}
                                            >
                                                Salin Draf
                                            </Button>
                                        </>
                                    )}
                                </div>
                            </div>

                            {isViewing && (
                                <div id={`prices-${period.id}`} className="border-t border-line bg-[#F8FAFC] p-4">
                                    <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                                        <div className="relative min-w-[220px] flex-1 max-w-sm">
                                            <Icon
                                                name="search"
                                                className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                                            />
                                            <input
                                                type="search"
                                                aria-label="Cari barang pada periode ini"
                                                placeholder="Cari nama barang atau #kode..."
                                                value={viewSearch}
                                                onChange={(e) => setViewSearch(e.target.value)}
                                                className={`${FORM_INPUT_CLASS} h-9 w-full rounded-full bg-white pl-9 pr-3 text-xs`}
                                            />
                                        </div>

                                        {prevPeriod && (
                                            <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink">
                                                <input
                                                    type="checkbox"
                                                    className="rounded border-line text-primary focus:ring-primary"
                                                    checked={viewOnlyChanged}
                                                    onChange={(e) => setViewOnlyChanged(e.target.checked)}
                                                />
                                                <span>{`Tampilkan hanya yang berubah (${diffSummary.changed})`}</span>
                                            </label>
                                        )}
                                    </div>

                                    <div
                                        tabIndex={0}
                                        role="region"
                                        aria-label="Daftar harga periode"
                                        className="max-h-96 overflow-auto rounded-xl border border-line bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        <table className="w-full min-w-[620px] text-left text-sm tabular-nums">
                                            <thead className="sticky top-0 border-b border-line bg-[#F8FAFC] text-xs font-semibold uppercase tracking-wider text-muted">
                                                <tr>
                                                    <th scope="col" className="px-4 py-2.5">
                                                        Barang
                                                    </th>
                                                    <th scope="col" className="px-3 py-2.5">
                                                        Satuan
                                                    </th>
                                                    {prevPeriod && (
                                                        <th scope="col" className="px-3 py-2.5 text-right">
                                                            Periode Lalu
                                                        </th>
                                                    )}
                                                    <th scope="col" className="px-3 py-2.5 text-right">
                                                        Harga Periode Ini
                                                    </th>
                                                    {prevPeriod && (
                                                        <th scope="col" className="px-4 py-2.5 text-right">
                                                            Selisih
                                                        </th>
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-line">
                                                {viewRows.length === 0 ? (
                                                    <tr>
                                                        <td
                                                            colSpan={prevPeriod ? 5 : 3}
                                                            className="px-4 py-6 text-center text-xs text-muted"
                                                        >
                                                            Tidak ada barang yang cocok dengan filter ini.
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    viewRows.map(({ id, item, prevPrice }) => (
                                                        <tr key={id} className="hover:bg-[#F8FAFC]">
                                                            <td className="px-4 py-2.5 font-medium text-ink">
                                                                <span className="mr-1.5 text-xs text-muted">#{id}</span>
                                                                {item.name}
                                                            </td>
                                                            <td className="px-3 py-2.5 text-xs text-muted">{item.unit}</td>
                                                            {prevPeriod && (
                                                                <td className="px-3 py-2.5 text-right text-muted">
                                                                    {prevPrice !== null ? formatRupiah(prevPrice) : '—'}
                                                                </td>
                                                            )}
                                                            <td className="px-3 py-2.5 text-right font-semibold text-ink">
                                                                {formatRupiah(item.price)}
                                                            </td>
                                                            {prevPeriod && (
                                                                <td className="px-4 py-2.5 text-right">
                                                                    <DiffCell current={item.price} prev={prevPrice} />
                                                                </td>
                                                            )}
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}
                        </article>
                    );
                })}

                {isDraftOpen && (
                    <form
                        className="space-y-4 rounded-[20px] border border-line bg-white p-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/admin/price-periods', { onSuccess: () => setBase({}) });
                        }}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                            <div>
                                <h2 className="text-base font-bold text-ink">
                                    {form.data.id ? 'Edit Draf Periode Harga' : 'Buat Draf Periode Harga Baru'}
                                </h2>
                                {baseLabel && (
                                    <p className="text-xs text-muted">{`Selisih dibandingkan terhadap: ${baseLabel}`}</p>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {draftStats.up > 0 && <Badge variant="danger">{`${draftStats.up} naik`}</Badge>}
                                {draftStats.down > 0 && <Badge variant="success">{`${draftStats.down} turun`}</Badge>}
                                <Button type="button" variant="outline" size="sm" onClick={() => setBase({})}>
                                    Tutup Form
                                </Button>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-4">
                            <div>
                                <label htmlFor="draft-customer" className="mb-1 block text-xs font-semibold text-ink">
                                    Rumah Sakit
                                </label>
                                <select
                                    id="draft-customer"
                                    className={FORM_INPUT_CLASS}
                                    value={form.data.customer_id}
                                    onChange={(e) => form.setData('customer_id', e.target.value)}
                                >
                                    <option value="">Umum (Semua RS)</option>
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.nota_code ? `${c.nota_code} — ${c.name}` : c.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="starts_on" className="mb-1 block text-xs font-semibold text-ink">
                                    Mulai Berlaku
                                </label>
                                <DateInput
                                    id="starts_on"
                                    autoFocus
                                    required
                                    value={form.data.starts_on}
                                    onChange={(iso) => form.setData('starts_on', iso)}
                                />
                            </div>
                            <div>
                                <label htmlFor="ends_on" className="mb-1 block text-xs font-semibold text-ink">
                                    Sampai Dengan
                                </label>
                                <DateInput
                                    id="ends_on"
                                    required
                                    min={form.data.starts_on}
                                    value={form.data.ends_on}
                                    onChange={(iso) => form.setData('ends_on', iso)}
                                />
                            </div>
                            <div>
                                <label htmlFor="draft-search" className="mb-1 block text-xs font-semibold text-ink">
                                    Cari Nama atau Kode
                                </label>
                                <input
                                    id="draft-search"
                                    type="search"
                                    placeholder="Ketik nama barang..."
                                    className={FORM_INPUT_CLASS}
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>
                        </div>

                        <ImportPreviewPanel
                            key={draftSessionKey}
                            catalog={catalog}
                            customerId={form.data.customer_id}
                            customerName={activeDraftCustomerLabel}
                            startsOn={form.data.starts_on}
                            endsOn={form.data.ends_on}
                            onApply={handleApplyImportPreview}
                        />

                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                            <span>
                                Menyalin periode membuat draf baru tanpa mengubah periode terbit yang terkunci. Kosongkan harga untuk mengecualikan barang.
                            </span>
                            <label className="inline-flex cursor-pointer items-center gap-2 font-semibold text-ink">
                                <input
                                    type="checkbox"
                                    className="rounded border-line text-primary focus:ring-primary"
                                    checked={draftOnlyChanged}
                                    onChange={(e) => setDraftOnlyChanged(e.target.checked)}
                                />
                                <span>Hanya yang berubah</span>
                            </label>
                        </div>

                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Form input harga draf periode"
                            className="max-h-96 overflow-auto rounded-xl border border-line"
                        >
                            <table className="w-full min-w-[640px] text-left text-sm tabular-nums">
                                <thead className="sticky top-0 border-b border-line bg-[#F8FAFC] text-xs font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5">
                                            Barang
                                        </th>
                                        <th scope="col" className="px-3 py-2.5 text-right">
                                            Periode Lalu
                                        </th>
                                        <th scope="col" className="px-3 py-2.5 text-right">
                                            Harga Baru (Rp)
                                        </th>
                                        <th scope="col" className="px-4 py-2.5 text-right">
                                            Selisih
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {catalog
                                        .filter((x) => {
                                            if (
                                                search.trim() &&
                                                !(`#${x.id} ${x.name}`).toLowerCase().includes(search.trim().toLowerCase())
                                            ) {
                                                return false;
                                            }
                                            if (draftOnlyChanged) {
                                                const cur = form.data.prices[x.id];
                                                const prev = base[x.id];
                                                if (!cur || !prev) return Boolean(cur !== prev);
                                                return Number(cur) !== Number(prev);
                                            }
                                            return true;
                                        })
                                        .map((x) => {
                                            const value = form.data.prices[x.id];
                                            const curNum = value !== '' && value !== undefined ? Number(value) : null;
                                            const prevNum = base[x.id] ? Number(base[x.id]) : null;
                                            return (
                                                <tr className="hover:bg-[#F8FAFC]" key={x.id}>
                                                    <td className="px-4 py-2 font-medium text-ink">
                                                        <span className="mr-1.5 text-xs text-muted">#{x.id}</span>
                                                        {`${x.name} (${x.unit})`}
                                                    </td>
                                                    <td className="px-3 py-2 text-right text-muted">
                                                        {prevNum !== null ? formatRupiah(prevNum) : '—'}
                                                    </td>
                                                    <td className="min-w-36 px-3 py-1.5 text-right">
                                                        <input
                                                            aria-label={`Harga ${x.name} ${x.unit}`}
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            className={`${FORM_INPUT_CLASS} h-8 w-32 px-2.5 py-1 text-right text-xs tabular-nums`}
                                                            value={value}
                                                            onChange={(e) =>
                                                                form.setData('prices', {
                                                                    ...form.data.prices,
                                                                    [x.id]: e.target.value,
                                                                })
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-4 py-2 text-right">
                                                        <DiffCell current={curNum} prev={prevNum} />
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="submit" loading={form.processing} loadingText="Menyimpan...">
                                Simpan Draf
                            </Button>
                            <Button type="button" variant="outline" onClick={() => setBase({})}>
                                Batal
                            </Button>
                        </div>
                    </form>
                )}
            </section>
        </ErpLayout>
    );
}
