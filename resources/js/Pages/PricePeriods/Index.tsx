import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { DateInput, FORM_INPUT_CLASS, RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';
import type {
    PreviousMonthPurchaseReferenceItem,
    PreviousMonthPurchaseReferenceResponse,
} from '@/types/ptmas';
import ImportPreviewPanel, {
    type ApplyPreviewPayload,
    type ApplyPreviewResult,
    type CatalogItem,
} from './ImportPreviewPanel';
import PurchaseReferencePanel, {
    previewPreviousCalendarMonth,
    ReferenceTransactionsDialog,
} from './PurchaseReferencePanel';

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
type DraftRowFilter = 'all' | 'missing' | 'changed' | 'zero';

const REFERENCE_ENDPOINT = '/admin/price-periods/purchase-reference';
const MAX_REF_BATCH = 100;

function formatSignedPercent(diff: number, prev: number): string {
    if (prev <= 0) {
        return '';
    }
    const pct = (diff / prev) * 100;
    const sign = pct > 0 ? '+' : '';
    return `${sign}${pct.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
}

function getTodayJakartaIso(): string {
    try {
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date());
    } catch {
        const now = new Date();
        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    }
}

type PeriodLifecycleStatus = {
    key: 'draft' | 'scheduled' | 'active' | 'ended';
    label: 'Draf' | 'Terjadwal' | 'Aktif' | 'Berakhir';
    variant: 'warning' | 'info' | 'success' | 'neutral';
    textClass: string;
};

function getPeriodLifecycleStatus(period: Period, todayIso: string): PeriodLifecycleStatus {
    if (!period.published_at) {
        return { key: 'draft', label: 'Draf', variant: 'warning', textClass: 'text-amber-700' };
    }
    if (period.starts_on > todayIso) {
        return { key: 'scheduled', label: 'Terjadwal', variant: 'info', textClass: 'text-info-text' };
    }
    if (period.ends_on < todayIso) {
        return { key: 'ended', label: 'Berakhir', variant: 'neutral', textClass: 'text-slate-600' };
    }
    return { key: 'active', label: 'Aktif', variant: 'success', textClass: 'text-emerald-700' };
}

function pickDisplayPublishedPeriod(list: Period[], todayIso: string): Period | null {
    const published = list
        .filter((p) => p.published_at !== null)
        .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id);

    if (published.length === 0) {
        return null;
    }

    return (
        published.find((p) => p.starts_on <= todayIso && p.ends_on >= todayIso) ??
        published[0]
    );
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
        return { up: 0, down: 0, added: 0, same: 0, changed: 0 };
    }

    let up = 0;
    let down = 0;
    let added = 0;
    let same = 0;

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
        } else {
            same++;
        }
    }

    return { up, down, added, same, changed: up + down + added };
}

function DiffCell({
    current,
    prev,
    isEmpty = false,
}: {
    current: number | null;
    prev: number | null;
    isEmpty?: boolean;
}) {
    if (isEmpty || current === null) {
        return <Badge variant="neutral">Kosong</Badge>;
    }
    if (current === 0) {
        return <Badge variant="warning">Rp0 (nol)</Badge>;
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

function summarizeTrend(refItem: PreviousMonthPurchaseReferenceItem): {
    label: string;
    variant: 'danger' | 'success' | 'neutral' | 'warning';
} | null {
    const points = refItem.daily_trend.filter((pt) => pt.weighted_avg_buy_price !== null);
    if (points.length >= 2) {
        const first = points[0].weighted_avg_buy_price as number;
        const last = points[points.length - 1].weighted_avg_buy_price as number;
        const delta = Number((last - first).toFixed(2));
        if (delta > 0) {
            return { label: `Tren naik ${formatRupiah(delta, { signed: true })}`, variant: 'danger' };
        }
        if (delta < 0) {
            return { label: `Tren turun ${formatRupiah(delta, { signed: true })}`, variant: 'success' };
        }
        return { label: 'Tren stabil', variant: 'neutral' };
    }
    if (refItem.multi_price_dates.length > 0) {
        return { label: 'Multi-harga', variant: 'warning' };
    }
    return null;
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
    today,
}: {
    catalog: Item[];
    periods: Period[];
    customers?: CustomerOption[];
    selectedCustomerId?: number | string | null;
    today?: string;
}) {
    const [selectedCustomerFilter, setSelectedCustomerFilter] = useState<string>(() =>
        resolveCustomerFilter(selectedCustomerId, customers),
    );
    const [selectedYearFilter, setSelectedYearFilter] = useState<string>('all');
    const [selectedStatusFilter, setSelectedStatusFilter] = useState<'all' | 'published' | 'draft'>('all');
    const [periodSearch, setPeriodSearch] = useState<string>('');
    const prevSelectedCustomerIdRef = useRef(selectedCustomerId);
    const draftSectionRef = useRef<HTMLFormElement>(null);
    const draftHeadingRef = useRef<HTMLHeadingElement>(null);
    const inlineRefAbortRef = useRef<AbortController | null>(null);
    const prevDraftStartsOnRef = useRef('');

    const [draftSessionKey, setDraftSessionKey] = useState(0);
    const [search, setSearch] = useState('');
    const [draftFilter, setDraftFilter] = useState<DraftRowFilter>('all');
    const [base, setBase] = useState<Record<number, string>>({});
    const [baseLabel, setBaseLabel] = useState<string | null>(null);
    const [createScope, setCreateScope] = useState<string>(() => {
        const initial = resolveCustomerFilter(selectedCustomerId, customers);
        return initial === 'global' ? 'all' : initial;
    });
    const [initialFormSnapshot, setInitialFormSnapshot] = useState('');
    const form = useForm<Draft>({ id: null, customer_id: '', starts_on: '', ends_on: '', prices: {} });
    const { errors, auth, app } = usePage().props;
    const canPublish = Boolean(auth.permissions['ptmas.prices.publish']);
    const canViewPurchaseReference = Boolean(auth.permissions['ptmas.margin.view']);
    const todayIso = useMemo(() => {
        if (today && /^\d{4}-\d{2}-\d{2}$/.test(today)) {
            return today;
        }
        if (app.operationalDateIso && /^\d{4}-\d{2}-\d{2}$/.test(app.operationalDateIso)) {
            return app.operationalDateIso;
        }
        return getTodayJakartaIso();
    }, [today, app.operationalDateIso]);

    const [inlineRefById, setInlineRefById] = useState<Record<number, PreviousMonthPurchaseReferenceItem>>({});
    const [inlineRefMeta, setInlineRefMeta] = useState<{
        label: string;
        start: string;
        end: string;
    } | null>(null);
    const [inlineRefLoading, setInlineRefLoading] = useState(false);
    const [inlineRefError, setInlineRefError] = useState('');

    const [publishTargetId, setPublishTargetId] = useState<number | null>(null);
    const [publishing, setPublishing] = useState(false);

    useEffect(() => {
        if (prevSelectedCustomerIdRef.current !== selectedCustomerId) {
            prevSelectedCustomerIdRef.current = selectedCustomerId;
            setSelectedCustomerFilter(resolveCustomerFilter(selectedCustomerId, customers));
        }
    }, [selectedCustomerId, customers]);

    useEffect(() => {
        return () => {
            inlineRefAbortRef.current?.abort();
        };
    }, []);

    useEffect(() => {
        if (prevDraftStartsOnRef.current !== form.data.starts_on) {
            prevDraftStartsOnRef.current = form.data.starts_on;
            inlineRefAbortRef.current?.abort();
            inlineRefAbortRef.current = null;
            setInlineRefLoading(false);
            setInlineRefById({});
            setInlineRefMeta(null);
            setInlineRefError('');
        }
    }, [form.data.starts_on]);

    const [viewing, setViewing] = useState<number | null>(null);
    const [viewSearch, setViewSearch] = useState('');
    const [viewOnlyChanged, setViewOnlyChanged] = useState(false);

    const globalPeriods = useMemo(() => periods.filter((p) => p.customer_id === null), [periods]);
    const latestPublishedGlobal = useMemo(
        () =>
            globalPeriods
                .filter((p) => p.published_at)
                .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id)[0] ?? null,
        [globalPeriods],
    );
    const displayPublishedGlobal = useMemo(
        () => pickDisplayPublishedPeriod(globalPeriods, todayIso),
        [globalPeriods, todayIso],
    );

    const availableYears = useMemo(() => {
        const years = new Set<string>();
        for (const p of periods) {
            if (p.starts_on && p.starts_on.length >= 4) {
                years.add(p.starts_on.slice(0, 4));
            }
        }
        return Array.from(years).sort((a, b) => b.localeCompare(a));
    }, [periods]);

    const visiblePeriods = useMemo(() => {
        const needle = periodSearch.trim().toLowerCase();
        return periods
            .filter((p) => {
                if (selectedCustomerFilter === 'global' && p.customer_id !== null) {
                    return false;
                }
                if (
                    selectedCustomerFilter !== 'all' &&
                    selectedCustomerFilter !== 'global' &&
                    p.customer_id !== Number(selectedCustomerFilter)
                ) {
                    return false;
                }
                if (selectedYearFilter !== 'all' && !p.starts_on.startsWith(selectedYearFilter)) {
                    return false;
                }
                if (selectedStatusFilter === 'published' && !p.published_at) {
                    return false;
                }
                if (selectedStatusFilter === 'draft' && p.published_at) {
                    return false;
                }
                if (needle) {
                    const hay = `${p.customer_name ?? 'Harga Umum'} ${p.customer_nota_code ?? ''} ${p.starts_on} ${p.ends_on}`.toLowerCase();
                    if (!hay.includes(needle)) {
                        return false;
                    }
                }
                return true;
            })
            .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id);
    }, [periods, selectedCustomerFilter, selectedYearFilter, selectedStatusFilter, periodSearch]);

    const groupedHospitalPeriods = useMemo(() => {
        const groups: Array<{
            key: string;
            customerId: number | null;
            title: string;
            notaCode: string | null;
            city: string | null;
            periods: Period[];
            latestPublished: Period | null;
            displayPublished: Period | null;
        }> = [];

        const byCustomer = new Map<number, Period[]>();
        const globalList: Period[] = [];
        for (const p of visiblePeriods) {
            if (p.customer_id === null) {
                globalList.push(p);
            } else {
                const list = byCustomer.get(p.customer_id) ?? [];
                list.push(p);
                byCustomer.set(p.customer_id, list);
            }
        }

        const filteredCustomers =
            selectedCustomerFilter === 'global'
                ? []
                : selectedCustomerFilter === 'all'
                  ? customers
                  : customers.filter((c) => String(c.id) === selectedCustomerFilter);

        for (const c of filteredCustomers) {
            const list = byCustomer.get(c.id) ?? [];
            const needle = periodSearch.trim().toLowerCase();
            if (list.length === 0 && (selectedYearFilter !== 'all' || selectedStatusFilter !== 'all' || needle !== '')) {
                if (!needle || !`${c.name} ${c.nota_code ?? ''} ${c.city ?? ''}`.toLowerCase().includes(needle)) {
                    continue;
                }
            }
            const customerPeriods = periods.filter((p) => p.customer_id === c.id);
            const latestPub =
                customerPeriods
                    .filter((p) => p.published_at !== null)
                    .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id)[0] ?? null;

            groups.push({
                key: `rs-${c.id}`,
                customerId: c.id,
                title: c.name,
                notaCode: c.nota_code ?? null,
                city: c.city ?? null,
                periods: list,
                latestPublished: latestPub,
                displayPublished: pickDisplayPublishedPeriod(customerPeriods, todayIso),
            });
        }

        if (selectedCustomerFilter === 'all' || selectedCustomerFilter === 'global') {
            if (globalList.length > 0 || selectedCustomerFilter === 'global') {
                groups.push({
                    key: 'global',
                    customerId: null,
                    title: 'Harga Umum (Acuan Semua RS)',
                    notaCode: null,
                    city: null,
                    periods: globalList,
                    latestPublished: latestPublishedGlobal,
                    displayPublished: displayPublishedGlobal,
                });
            }
        }

        return groups;
    }, [
        visiblePeriods,
        customers,
        periods,
        latestPublishedGlobal,
        displayPublishedGlobal,
        todayIso,
        selectedCustomerFilter,
        selectedYearFilter,
        selectedStatusFilter,
        periodSearch,
    ]);

    const latestPublished = useMemo(
        () =>
            visiblePeriods
                .filter((p) => p.published_at)
                .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id)[0] ?? null,
        [visiblePeriods],
    );
    const displayPublished = useMemo(
        () => pickDisplayPublishedPeriod(visiblePeriods, todayIso),
        [visiblePeriods, todayIso],
    );

    const selectedCustomerObj = useMemo(() => {
        if (selectedCustomerFilter === 'all' || selectedCustomerFilter === 'global') {
            return null;
        }
        return customers.find((c) => String(c.id) === selectedCustomerFilter) ?? null;
    }, [customers, selectedCustomerFilter]);

    const isDraftOpen = Object.keys(base).length > 0;

    useEffect(() => {
        if (!isDraftOpen || draftSessionKey === 0) {
            return;
        }
        draftSectionRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        draftHeadingRef.current?.focus({ preventScroll: true });
    }, [isDraftOpen, draftSessionKey]);

    function buildDraftBaseline(period?: Period, edit = false) {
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

        const label = referencePeriod
            ? `${referencePeriod.customer_name ? `Khusus RS · ${referencePeriod.customer_name} · ` : 'Umum (Semua RS) · '}${formatCompactDate(referencePeriod.starts_on)} — ${formatCompactDate(referencePeriod.ends_on)}`
            : 'Harga dasar katalog';

        return { prices, baseline, label };
    }

    function openDraft(period?: Period, edit = false, customerIdOverride?: string) {
        const { prices, baseline, label } = buildDraftBaseline(period, edit);

        const defaultCustomerId =
            customerIdOverride !== undefined
                ? customerIdOverride
                : period?.customer_id != null
                  ? String(period.customer_id)
                  : selectedCustomerFilter !== 'all' && selectedCustomerFilter !== 'global'
                    ? selectedCustomerFilter
                    : '';

        const nextDraft: Draft = {
            id: edit && period ? period.id : null,
            customer_id: defaultCustomerId,
            starts_on: edit && period ? period.starts_on : '',
            ends_on: edit && period ? period.ends_on : '',
            prices,
        };

        if (!(edit && period)) {
            setCreateScope(defaultCustomerId || 'all');
        }

        inlineRefAbortRef.current?.abort();
        setInlineRefById({});
        setInlineRefMeta(null);
        setInlineRefError('');
        setBase(baseline);
        setBaseLabel(label);
        setSearch('');
        setDraftFilter('all');
        setInitialFormSnapshot(JSON.stringify(nextDraft));
        setDraftSessionKey((k) => k + 1);
        form.setData(nextDraft);
    }

    const formSerialized = useMemo(() => JSON.stringify(form.data), [form.data]);
    const isFormDirty = isDraftOpen && initialFormSnapshot !== '' && formSerialized !== initialFormSnapshot;

    const createDraft = useFormDraft<Draft>({
        key: `price-period:create:${createScope}`,
        data: form.data,
        dirty: isFormDirty && form.data.id === null,
        enabled: !isDraftOpen || form.data.id === null,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            const { prices: defaultPrices, baseline, label } = buildDraftBaseline(latestPublished ?? undefined);
            const restoredDraft: Draft = {
                id: null,
                customer_id: typeof saved.customer_id === 'string' ? saved.customer_id : '',
                starts_on: typeof saved.starts_on === 'string' ? saved.starts_on : '',
                ends_on: typeof saved.ends_on === 'string' ? saved.ends_on : '',
                prices:
                    saved.prices && typeof saved.prices === 'object'
                        ? { ...defaultPrices, ...saved.prices }
                        : defaultPrices,
            };
            const baselineDraft: Draft = {
                id: null,
                customer_id: createScope === 'all' ? '' : createScope,
                starts_on: '',
                ends_on: '',
                prices: defaultPrices,
            };
            setBase(baseline);
            setBaseLabel(label);
            setInitialFormSnapshot(JSON.stringify(baselineDraft));
            setDraftSessionKey((k) => k + 1);
            form.setData(restoredDraft);
        },
        onDiscard: () => {
            const { prices: defaultPrices, baseline, label } = buildDraftBaseline(latestPublished ?? undefined);
            const resetDraft: Draft = {
                id: null,
                customer_id: createScope === 'all' ? '' : createScope,
                starts_on: '',
                ends_on: '',
                prices: defaultPrices,
            };
            setBase(baseline);
            setBaseLabel(label);
            setInitialFormSnapshot(JSON.stringify(resetDraft));
            form.setData(resetDraft);
        },
    });

    const editDraft = useFormDraft<Draft>({
        key: `price-period:edit:${form.data.id ?? 0}`,
        data: form.data,
        dirty: isFormDirty && form.data.id !== null,
        enabled: isDraftOpen && form.data.id !== null,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object' || form.data.id === null) {
                return;
            }
            form.setData((prev) => ({
                ...prev,
                customer_id: typeof saved.customer_id === 'string' ? saved.customer_id : prev.customer_id,
                starts_on: typeof saved.starts_on === 'string' ? saved.starts_on : prev.starts_on,
                ends_on: typeof saved.ends_on === 'string' ? saved.ends_on : prev.ends_on,
                prices:
                    saved.prices && typeof saved.prices === 'object'
                        ? { ...prev.prices, ...saved.prices }
                        : prev.prices,
            }));
        },
        onDiscard: () => {
            const target = periods.find((p) => p.id === form.data.id);
            if (!target) {
                setBase({});
                return;
            }
            openDraft(target, true);
        },
    });

    const activeDraftNotice = form.data.id !== null ? editDraft.notice : createDraft.notice;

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
        let added = 0;
        let missing = 0;
        let zero = 0;
        let priced = 0;

        for (const item of catalog) {
            const curRaw = (form.data.prices[item.id] ?? '').trim();
            const prevRaw = (base[item.id] ?? '').trim();
            if (curRaw === '') {
                missing++;
                continue;
            }
            priced++;
            const curNum = Number(curRaw);
            if (Number.isFinite(curNum) && curNum === 0) {
                zero++;
            }
            if (prevRaw === '') {
                added++;
                continue;
            }
            const delta = Number((curNum - Number(prevRaw)).toFixed(2));
            if (delta > 0) up++;
            else if (delta < 0) down++;
        }

        return { up, down, added, missing, zero, priced, changed: up + down + added };
    }, [catalog, form.data.prices, base]);

    const filteredDraftCatalog = useMemo(() => {
        const needle = search.trim().toLowerCase();
        return catalog.filter((x) => {
            if (needle && !`#${x.id} ${x.name} ${x.unit}`.toLowerCase().includes(needle)) {
                return false;
            }
            const raw = (form.data.prices[x.id] ?? '').trim();
            const prevRaw = (base[x.id] ?? '').trim();

            if (draftFilter === 'missing') {
                return raw === '';
            }
            if (draftFilter === 'zero') {
                return raw !== '' && Number(raw) === 0;
            }
            if (draftFilter === 'changed') {
                if (raw === '' || prevRaw === '') {
                    return raw !== prevRaw;
                }
                return Number(raw) !== Number(prevRaw);
            }
            return true;
        });
    }, [catalog, search, draftFilter, form.data.prices, base]);

    const draftRefWindow = useMemo(
        () => previewPreviousCalendarMonth(form.data.starts_on),
        [form.data.starts_on],
    );

    const mergeReferenceResponse = (res: PreviousMonthPurchaseReferenceResponse | null) => {
        if (!res) {
            return;
        }
        setInlineRefMeta({
            label: res.reference_period_label,
            start: res.reference_start,
            end: res.reference_end,
        });
        setInlineRefById((prev) => {
            const next = { ...prev };
            for (const item of res.items) {
                next[item.ingredient_id] = item;
            }
            return next;
        });
    };

    const loadInlineReference = async (targetIds: number[]) => {
        if (!canViewPurchaseReference) {
            return;
        }
        if (!form.data.starts_on) {
            setInlineRefError('Isi tanggal Mulai Berlaku terlebih dahulu untuk memuat acuan beli bulan lalu.');
            return;
        }
        const uniqueIds = Array.from(new Set(targetIds)).filter((id) => Number.isInteger(id) && id > 0);
        if (uniqueIds.length === 0) {
            return;
        }

        inlineRefAbortRef.current?.abort();
        const controller = new AbortController();
        inlineRefAbortRef.current = controller;

        setInlineRefLoading(true);
        setInlineRefError('');

        try {
            for (let offset = 0; offset < uniqueIds.length; offset += MAX_REF_BATCH) {
                const batch = uniqueIds.slice(offset, offset + MAX_REF_BATCH);
                const params = new URLSearchParams({ starts_on: form.data.starts_on });
                for (const id of batch) {
                    params.append('ingredient_ids[]', String(id));
                }

                const response = await fetch(`${REFERENCE_ENDPOINT}?${params.toString()}`, {
                    method: 'GET',
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                const payload = await response.json().catch(() => null);
                if (controller.signal.aborted) {
                    return;
                }
                if (!response.ok) {
                    const msg =
                        payload && typeof payload === 'object' && 'message' in payload
                            ? String(payload.message)
                            : 'Gagal memuat acuan beli bulan sebelumnya.';
                    setInlineRefError(msg);
                    return;
                }

                if (
                    payload &&
                    typeof payload === 'object' &&
                    Array.isArray((payload as { items?: unknown }).items)
                ) {
                    mergeReferenceResponse(payload as PreviousMonthPurchaseReferenceResponse);
                }
            }
        } catch (err) {
            if ((err as { name?: string })?.name === 'AbortError') {
                return;
            }
            setInlineRefError('Koneksi gagal saat memuat acuan beli bulan sebelumnya.');
        } finally {
            if (!controller.signal.aborted) {
                inlineRefAbortRef.current = null;
                setInlineRefLoading(false);
            }
        }
    };

    useEffect(() => {
        if (!canViewPurchaseReference || !isDraftOpen || !draftRefWindow) return;
        const timer = window.setTimeout(() => {
            void loadInlineReference(catalog.map(item => item.id));
        }, 350);
        return () => {
            window.clearTimeout(timer);
            inlineRefAbortRef.current?.abort();
        };
    }, [canViewPurchaseReference, isDraftOpen, draftSessionKey, form.data.starts_on]);

    const publishTarget = useMemo(
        () => (publishTargetId !== null ? (periods.find((p) => p.id === publishTargetId) ?? null) : null),
        [publishTargetId, periods],
    );

    const publishSummary = useMemo(() => {
        if (!publishTarget) {
            return null;
        }
        const prev = findPreviousPublished(publishTarget, periods);
        const diff = summarizeDiff(publishTarget.prices, prev);
        const pricedEntries = Object.entries(publishTarget.prices);
        const pricedIds = new Set(pricedEntries.map(([id]) => Number(id)));
        const missingItems = catalog.filter((item) => !pricedIds.has(item.id));
        const zeroItems = pricedEntries
            .filter(([, entry]) => Number(entry.price) === 0)
            .map(([id, entry]) => ({ id: Number(id), name: entry.name, unit: entry.unit }));
        const overlap = periods.find(
            (p) =>
                p.id !== publishTarget.id &&
                p.published_at !== null &&
                p.customer_id === publishTarget.customer_id &&
                p.starts_on <= publishTarget.ends_on &&
                p.ends_on >= publishTarget.starts_on,
        );

        return {
            period: publishTarget,
            prev,
            diff,
            pricedCount: pricedEntries.length,
            missingItems,
            zeroItems,
            overlap: overlap ?? null,
        };
    }, [publishTarget, periods, catalog]);

    const confirmPublish = () => {
        if (!publishTarget || publishing) {
            return;
        }
        const publishedId = publishTarget.id;
        setPublishing(true);
        router.post(
            `/admin/price-periods/${publishedId}/publish`,
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error && form.data.id === publishedId) {
                        editDraft.clearDraft();
                        setBase({});
                    }
                },
                onFinish: () => {
                    setPublishing(false);
                    setPublishTargetId(null);
                },
            },
        );
    };

    return (
        <ErpLayout title="Periode harga jual">
            <section className="space-y-4 text-ink">
                <PageHeader
                    title="Harga Jual per Rumah Sakit"
                    subtitle="Kelola kontrak khusus per rumah sakit atau harga umum. Harga PO mengacu pada tanggal dokumen/pesanan asli dan sumber kontrak yang berlaku."
                    actions={
                        <Button variant="primary" onClick={() => openDraft(latestPublished ?? undefined)}>
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Buat Periode Harga</span>
                        </Button>
                    }
                />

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

                {/* Formulir Draf Harga di Bagian Atas dalam Fokus */}
                {isDraftOpen && (
                    <form
                        ref={draftSectionRef}
                        aria-labelledby="draft-period-heading"
                        className="space-y-4 rounded-[20px] border-2 border-primary bg-white p-5 shadow-sm ring-2 ring-primary/10"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const editingPeriod = form.data.id !== null;
                            form.post('/admin/price-periods', {
                                onSuccess: (page) => {
                                    const flash = (page.props as { flash?: { error?: string } }).flash;
                                    if (!flash?.error) {
                                        if (editingPeriod) {
                                            editDraft.clearDraft();
                                        } else {
                                            createDraft.clearDraft();
                                        }
                                        setBase({});
                                    }
                                },
                            });
                        }}
                    >
                        {activeDraftNotice}
                        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-3">
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2
                                        id="draft-period-heading"
                                        ref={draftHeadingRef}
                                        tabIndex={-1}
                                        className="text-base font-bold text-ink focus:outline-none"
                                    >
                                        {form.data.id ? 'Edit Draf Periode Harga' : 'Buat Draf Periode Harga Baru'}
                                    </h2>
                                    <Badge variant={form.data.customer_id ? 'info' : 'neutral'}>
                                        {form.data.customer_id
                                            ? `Kontrak Khusus RS · ${activeDraftCustomerLabel}`
                                            : 'Harga Umum (Semua RS)'}
                                    </Badge>
                                    {form.data.starts_on && form.data.ends_on && (
                                        <Badge variant="neutral">
                                            {`${formatCompactDate(form.data.starts_on)} — ${formatCompactDate(form.data.ends_on)}`}
                                        </Badge>
                                    )}
                                </div>
                                {baseLabel && (
                                    <p className="mt-1 text-xs text-muted">{`Pembanding harga lama: ${baseLabel}`}</p>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {draftStats.up > 0 && <Badge variant="danger">{`${draftStats.up} naik`}</Badge>}
                                {draftStats.down > 0 && <Badge variant="success">{`${draftStats.down} turun`}</Badge>}
                                {draftStats.missing > 0 && (
                                    <Badge variant="warning">{`${draftStats.missing} belum ada harga`}</Badge>
                                )}
                                {draftStats.zero > 0 && (
                                    <Badge variant="warning">{`${draftStats.zero} bernilai Rp0`}</Badge>
                                )}
                                <Button type="button" variant="outline" size="sm" onClick={() => setBase({})}>
                                    Tutup Form
                                </Button>
                            </div>
                        </div>

                        <RequiredFieldsLegend />
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label htmlFor="draft-customer" className="mb-1 block text-xs font-semibold text-ink">
                                    Sumber Harga (RS / Umum)
                                </label>
                                <select
                                    id="draft-customer"
                                    className={FORM_INPUT_CLASS}
                                    value={form.data.customer_id}
                                    onChange={(e) => form.setData('customer_id', e.target.value)}
                                >
                                    <option value="">Harga Umum (Semua RS)</option>
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.nota_code ? `Khusus RS · ${c.nota_code} — ${c.name}` : `Khusus RS · ${c.name}`}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="starts_on" className="mb-1 block text-xs font-semibold text-ink">
                                    Mulai Berlaku{' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
                                </label>
                                <DateInput
                                    id="starts_on"
                                    required
                                    value={form.data.starts_on}
                                    onChange={(iso) => form.setData('starts_on', iso)}
                                />
                            </div>
                            <div>
                                <label htmlFor="ends_on" className="mb-1 block text-xs font-semibold text-ink">
                                    Sampai Dengan{' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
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
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    className={FORM_INPUT_CLASS}
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>
                        </div>

                        {canViewPurchaseReference && (
                            <>
                                {/* Toolbar Acuan Beli Bulan Lalu + Filter Baris Draf */}
                                <div className="flex flex-col gap-3 rounded-xl border border-line bg-[#F8FAFC] p-3.5 lg:flex-row lg:items-center lg:justify-between">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-xs font-bold text-ink">Acuan Pembelian Bulan Sebelumnya</span>
                                            <Badge variant="warning">Khusus Pemilik · Baca-saja</Badge>
                                        </div>
                                        <p className="text-xs text-muted">
                                            {draftRefWindow
                                                ? `Menampilkan min, maks, rata-rata tertimbang dan tren ${draftRefWindow.label} (${formatCompactDate(draftRefWindow.start)} – ${formatCompactDate(draftRefWindow.end)}) di setiap baris. Klik nama bahan untuk melihat grafik harian.`
                                                : 'Isi tanggal Mulai Berlaku untuk memuat acuan pembelian bulan sebelumnya di baris tabel.'}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            loading={inlineRefLoading}
                                            loadingText="Memuat acuan..."
                                            disabled={!form.data.starts_on || filteredDraftCatalog.length === 0}
                                            onClick={() => void loadInlineReference(filteredDraftCatalog.map((item) => item.id))}
                                        >
                                            <Icon name="bar" className="h-3.5 w-3.5" />
                                            <span>{`Muat ulang (${filteredDraftCatalog.length} baris)`}</span>
                                        </Button>
                                    </div>
                                </div>

                                {inlineRefError && (
                                    <div
                                        role="alert"
                                        className="flex items-center gap-2 rounded-lg border border-danger-border bg-danger-bg px-3 py-2 text-xs text-danger-text"
                                    >
                                        <Icon name="alert" className="h-4 w-4 shrink-0" />
                                        <span>{inlineRefError}</span>
                                    </div>
                                )}
                            </>
                        )}

                        <div className="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                            <div
                                className="flex flex-wrap items-center gap-1.5"
                                role="group"
                                aria-label="Filter baris draf harga"
                            >
                                {(
                                    [
                                        ['all', `Semua (${catalog.length})`],
                                        ['missing', `Belum Ada Harga (${draftStats.missing})`],
                                        ['changed', `Berubah (${draftStats.changed})`],
                                        ['zero', `Harga Rp0 (${draftStats.zero})`],
                                    ] as Array<[DraftRowFilter, string]>
                                ).map(([key, label]) => {
                                    const active = draftFilter === key;
                                    return (
                                        <button
                                            key={key}
                                            type="button"
                                            aria-pressed={active}
                                            onClick={() => setDraftFilter(key)}
                                            className={`inline-flex min-h-8 items-center rounded-full px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                active
                                                    ? 'bg-primary text-white'
                                                    : 'border border-outline bg-white text-ink hover:bg-[#F5F7FA]'
                                            }`}
                                        >
                                            {label}
                                        </button>
                                    );
                                })}
                            </div>
                            <p className="text-xs text-muted">
                                Kolom kosong = barang dikecualikan dari periode. Nilai <strong>Rp0</strong> ikut tersimpan sebagai nol (tidak diganti diam-diam).
                            </p>
                        </div>

                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Form input harga draf periode"
                            className="max-h-[460px] overflow-auto rounded-xl border border-line focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <table className="w-full min-w-[780px] text-left text-sm tabular-nums">
                                <thead className="sticky top-0 z-10 border-b border-line bg-[#F7FAF8] text-xs font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5">
                                            Barang
                                        </th>
                                        {canViewPurchaseReference && (
                                            <th scope="col" className="px-3 py-2.5">
                                                Acuan Beli Bulan Lalu
                                            </th>
                                        )}
                                        <th scope="col" className="px-3 py-2.5 text-right">
                                            Periode Lalu
                                        </th>
                                        <th scope="col" className="px-3 py-2.5 text-right">
                                            Harga Baru (Rp)
                                        </th>
                                        <th scope="col" className="px-4 py-2.5 text-right">
                                            Selisih / Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {filteredDraftCatalog.length === 0 ? (
                                        <tr>
                                            <td colSpan={canViewPurchaseReference ? 5 : 4} className="px-4 py-8 text-center text-xs text-muted">
                                                Tidak ada barang yang cocok dengan filter draf ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredDraftCatalog.map((x) => {
                                            const value = form.data.prices[x.id] ?? '';
                                            const trimmed = value.trim();
                                            const isEmpty = trimmed === '';
                                            const curNum = !isEmpty ? Number(trimmed) : null;
                                            const isZero = curNum !== null && curNum === 0;
                                            const prevNum = base[x.id] ? Number(base[x.id]) : null;
                                            const refItem = canViewPurchaseReference ? inlineRefById[x.id] : undefined;
                                            const trend = refItem ? summarizeTrend(refItem) : null;

                                            return (
                                                <tr
                                                    className={`hover:bg-[#F7FAF8] ${
                                                        isZero ? 'bg-amber-50/50' : isEmpty ? 'bg-slate-50/40' : ''
                                                    }`}
                                                    key={x.id}
                                                >
                                                    <td className="px-4 py-2.5 align-top font-medium text-ink">
                                                        <div>
                                                            <span className="mr-1.5 text-xs text-muted">#{x.id}</span>
                                                            {canViewPurchaseReference && refItem && inlineRefMeta && refItem.transactions.length > 0 ? (
                                                                <Dialog>
                                                                    <DialogTrigger asChild>
                                                                        <button type="button" className="text-left font-semibold text-primary underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-primary">
                                                                            {`${x.name} (${x.unit})`}
                                                                            <span className="sr-only">, lihat tren harga dan transaksi</span>
                                                                        </button>
                                                                    </DialogTrigger>
                                                                    <DialogContent className="max-h-[90vh] max-w-5xl overflow-y-auto text-left">
                                                                        <ReferenceTransactionsDialog
                                                                            item={refItem}
                                                                            periodLabel={inlineRefMeta.label}
                                                                            referenceStart={inlineRefMeta.start}
                                                                            referenceEnd={inlineRefMeta.end}
                                                                        />
                                                                    </DialogContent>
                                                                </Dialog>
                                                            ) : `${x.name} (${x.unit})`}
                                                        </div>
                                                    </td>
                                                    {canViewPurchaseReference && (
                                                        <td className="min-w-[230px] px-3 py-2 align-top text-xs">
                                                            {refItem && inlineRefMeta ? (
                                                                <div className="space-y-1">
                                                                    {refItem.weighted_avg_buy_price !== null ? (
                                                                        <>
                                                                            <div className="font-semibold text-ink">
                                                                                {`Rata-rata ${formatRupiah(refItem.weighted_avg_buy_price)}/${x.unit}`}
                                                                            </div>
                                                                            <div className="text-[11px] text-muted">
                                                                                {`Terendah ${formatRupiah(refItem.min_buy_price)} · Tertinggi ${formatRupiah(refItem.max_buy_price)} (${refItem.period_transaction_count} trx)`}
                                                                            </div>
                                                                        </>
                                                                    ) : (
                                                                        <div className="text-[11px] text-muted">
                                                                            {refItem.incompatible_lines_count > 0
                                                                                ? `${refItem.incompatible_lines_count} transaksi satuan tak sebanding`
                                                                                : `Belum ada beli (${inlineRefMeta.label})`}
                                                                        </div>
                                                                    )}
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        {trend && (
                                                                            <Badge variant={trend.variant}>{trend.label}</Badge>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            ) : form.data.starts_on ? (
                                                                <button
                                                                    type="button"
                                                                    disabled={inlineRefLoading}
                                                                    onClick={() => void loadInlineReference([x.id])}
                                                                    className="inline-flex min-h-7 items-center gap-1 rounded-md border border-outline bg-white px-2 py-0.5 text-[11px] font-medium text-muted hover:border-primary hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50"
                                                                >
                                                                    <Icon name="bar" className="h-3 w-3" />
                                                                    <span>Cek acuan</span>
                                                                </button>
                                                            ) : (
                                                                <span className="text-[11px] text-muted">Isi Mulai Berlaku</span>
                                                            )}
                                                        </td>
                                                    )}
                                                    <td className="px-3 py-2.5 text-right align-top text-muted">
                                                        {prevNum !== null ? formatRupiah(prevNum) : '—'}
                                                    </td>
                                                    <td className="min-w-36 px-3 py-2 text-right align-top">
                                                        <input
                                                            aria-label={`Harga ${x.name} ${x.unit}`}
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            placeholder="Kosong"
                                                            className={`${FORM_INPUT_CLASS} h-8 w-32 px-2.5 py-1 text-right text-xs tabular-nums ${
                                                                isZero ? 'border-amber-500 bg-amber-50/70' : ''
                                                            }`}
                                                            value={value}
                                                            onChange={(e) =>
                                                                form.setData('prices', {
                                                                    ...form.data.prices,
                                                                    [x.id]: e.target.value,
                                                                })
                                                            }
                                                        />
                                                        {isZero && (
                                                            <p className="mt-1 text-[11px] text-amber-800">
                                                                Tersimpan Rp0 · kosongkan bila dikecualikan
                                                            </p>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right align-top">
                                                        <DiffCell current={curNum} prev={prevNum} isEmpty={isEmpty} />
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-[#F7FAF8] px-4 py-3 text-xs">
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-ink tabular-nums">
                                <span>
                                    <strong>{draftStats.priced}</strong>
                                    {` / ${catalog.length} barang terisi`}
                                </span>
                                <span className={draftStats.missing > 0 ? 'font-semibold text-amber-800' : 'text-muted'}>
                                    {`${draftStats.missing} belum ada harga`}
                                </span>
                                {draftStats.zero > 0 && (
                                    <span className="font-semibold text-amber-800">
                                        {`${draftStats.zero} bernilai Rp0`}
                                    </span>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" loading={form.processing} loadingText="Menyimpan...">
                                    Simpan Draf
                                </Button>
                                <Button type="button" variant="outline" onClick={() => setBase({})}>
                                    Batal
                                </Button>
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

                        {canViewPurchaseReference && (
                            <details className="rounded-xl border border-line bg-[#F8FAFC]/70 p-3">
                                <summary className="cursor-pointer text-xs font-bold text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                                    Bandingkan Grafik Multi-SKU Acuan Beli Bulan Sebelumnya (Khusus Pemilik)
                                </summary>
                                <div className="mt-3">
                                    <PurchaseReferencePanel
                                        key={`ref-${draftSessionKey}`}
                                        catalog={catalog}
                                        startsOn={form.data.starts_on}
                                        onReferenceLoaded={mergeReferenceResponse}
                                    />
                                </div>
                            </details>
                        )}
                    </form>
                )}

                {/* Filter Dropdown Ringkas: Rumah Sakit, Tahun, Status & Cari */}
                <div className="space-y-3 rounded-[20px] border border-line bg-white p-4">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label htmlFor="filter-rs" className="mb-1 block text-xs font-semibold text-muted">
                                Rumah Sakit
                            </label>
                            <select
                                id="filter-rs"
                                className={FORM_INPUT_CLASS}
                                value={selectedCustomerFilter}
                                onChange={(e) => setSelectedCustomerFilter(e.target.value)}
                            >
                                <option value="all">{`Semua Rumah Sakit (${periods.length} periode)`}</option>
                                <option value="global">{`Harga Umum (${globalPeriods.length})`}</option>
                                {customers.map((c) => {
                                    const count = periods.filter((p) => p.customer_id === c.id).length;
                                    return (
                                        <option key={c.id} value={String(c.id)}>
                                            {`${c.nota_code ? `${c.nota_code} · ` : ''}${c.name} (${count})`}
                                        </option>
                                    );
                                })}
                            </select>
                        </div>

                        <div>
                            <label htmlFor="filter-year" className="mb-1 block text-xs font-semibold text-muted">
                                Tahun Kontrak
                            </label>
                            <select
                                id="filter-year"
                                className={FORM_INPUT_CLASS}
                                value={selectedYearFilter}
                                onChange={(e) => setSelectedYearFilter(e.target.value)}
                            >
                                <option value="all">Semua Tahun</option>
                                {availableYears.map((yr) => (
                                    <option key={yr} value={yr}>
                                        {yr}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label htmlFor="filter-status" className="mb-1 block text-xs font-semibold text-muted">
                                Status Periode
                            </label>
                            <select
                                id="filter-status"
                                className={FORM_INPUT_CLASS}
                                value={selectedStatusFilter}
                                onChange={(e) => setSelectedStatusFilter(e.target.value as 'all' | 'published' | 'draft')}
                            >
                                <option value="all">Semua Status</option>
                                <option value="published">Sudah Terbit</option>
                                <option value="draft">Draf</option>
                            </select>
                        </div>

                        <div>
                            <label htmlFor="filter-search" className="mb-1 block text-xs font-semibold text-muted">
                                Cari RS / Bulan
                            </label>
                            <input
                                id="filter-search"
                                type="search"
                                placeholder="Nama RS atau YYYY-MM..."
                                className={FORM_INPUT_CLASS}
                                value={periodSearch}
                                onChange={(e) => setPeriodSearch(e.target.value)}
                            />
                        </div>
                    </div>

                    {selectedCustomerObj && (() => {
                        const selectedStatus = displayPublished
                            ? getPeriodLifecycleStatus(displayPublished, todayIso)
                            : null;
                        const globalStatus = displayPublishedGlobal
                            ? getPeriodLifecycleStatus(displayPublishedGlobal, todayIso)
                            : null;

                        return (
                            <div className="flex flex-wrap items-center gap-2 border-t border-line pt-2.5 text-xs">
                                <span className="font-semibold text-ink">Status kontrak:</span>
                                {displayPublished && selectedStatus ? (
                                    <Badge variant={selectedStatus.variant}>
                                        {`Kontrak Khusus RS · ${selectedStatus.label} (${formatCompactDate(displayPublished.starts_on)} — ${formatCompactDate(displayPublished.ends_on)})`}
                                    </Badge>
                                ) : displayPublishedGlobal && globalStatus ? (
                                    <Badge variant="warning">
                                        {`Belum ada kontrak khusus RS · Acuan Harga Umum (${globalStatus.label}: ${formatCompactDate(displayPublishedGlobal.starts_on)} — ${formatCompactDate(displayPublishedGlobal.ends_on)})`}
                                    </Badge>
                                ) : (
                                    <Badge variant="danger">Belum ada kontrak khusus RS maupun Harga Umum terbit</Badge>
                                )}
                            </div>
                        );
                    })()}
                </div>

                {groupedHospitalPeriods.length === 0 && (
                    <div className="rounded-[20px] border border-dashed border-line bg-white px-6 py-10 text-center text-sm text-muted">
                        Belum ada periode harga yang cocok dengan filter ini. Klik <strong>Buat Periode Harga</strong> untuk membuat draf baru.
                    </div>
                )}

                {/* Daftar Terkelompok: 1 Accordion per Rumah Sakit -> Rincian Bulanan */}
                <div className="space-y-3">
                    {groupedHospitalPeriods.map((group, groupIndex) => {
                        const shouldOpenDefault =
                            selectedCustomerFilter !== 'all' ||
                            groupedHospitalPeriods.length === 1 ||
                            (groupIndex === 0 && group.periods.length > 0);

                        return (
                            <details
                                key={group.key}
                                open={shouldOpenDefault}
                                className="group overflow-hidden rounded-[20px] border border-line bg-white transition-colors open:border-primary/30"
                            >
                                <summary className="flex cursor-pointer list-none flex-col gap-3 px-5 py-4 hover:bg-[#F8FAFC] sm:flex-row sm:items-center sm:justify-between [&::-webkit-details-marker]:hidden">
                                    <div className="flex min-w-0 items-start gap-3">
                                        <span className="mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-line bg-[#F1F3F8] text-muted transition-transform duration-150 group-open:rotate-90 group-open:border-primary/30 group-open:bg-primary/10 group-open:text-primary">
                                            <Icon name="chevron-right" className="h-4 w-4" />
                                        </span>
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h2 className="truncate text-sm font-bold text-ink">{group.title}</h2>
                                                {group.notaCode && <Badge variant="info">{group.notaCode}</Badge>}
                                                <Badge variant="neutral">{`${group.periods.length} periode`}</Badge>
                                            </div>
                                            <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted">
                                                {group.displayPublished ? (() => {
                                                    const groupStatus = getPeriodLifecycleStatus(group.displayPublished, todayIso);
                                                    return (
                                                        <span className={`font-medium ${groupStatus.textClass}`}>
                                                            {`${groupStatus.label}: ${formatCompactDate(group.displayPublished.starts_on)} — ${formatCompactDate(group.displayPublished.ends_on)}`}
                                                        </span>
                                                    );
                                                })() : group.customerId !== null && displayPublishedGlobal ? (
                                                    <span className="text-amber-700">Mengacu Harga Umum (belum ada kontrak khusus)</span>
                                                ) : (
                                                    <span>Belum ada periode terbit</span>
                                                )}
                                                {group.city && <span>{`· ${group.city}`}</span>}
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        className="flex shrink-0 flex-wrap items-center gap-2 pl-10 sm:pl-0"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                if (group.latestPublished) {
                                                    openDraft(group.latestPublished);
                                                } else {
                                                    const targetCustomerId =
                                                        group.customerId !== null ? String(group.customerId) : '';
                                                    setSelectedCustomerFilter(
                                                        group.customerId !== null ? String(group.customerId) : 'global',
                                                    );
                                                    openDraft(undefined, false, targetCustomerId);
                                                }
                                            }}
                                        >
                                            <Icon name="plus" className="h-3.5 w-3.5" />
                                            <span>{group.latestPublished ? 'Buat Bulan Baru' : 'Buat Periode'}</span>
                                        </Button>
                                    </div>
                                </summary>

                                <div className="divide-y divide-line border-t border-line bg-[#FAFBFC]">
                                    {group.periods.length === 0 ? (
                                        <p className="px-5 py-4 text-xs text-muted">
                                            Belum ada periode kontrak tercatat untuk rumah sakit ini pada filter yang dipilih.
                                        </p>
                                    ) : (
                                        group.periods.map((period) => {
                                            const periodStatus = getPeriodLifecycleStatus(period, todayIso);
                                            const prevPeriod = findPreviousPublished(period, periods);
                                            const diffSummary = summarizeDiff(period.prices, prevPeriod);
                                            const isViewing = viewing === period.id;
                                            const pricedCount = Object.keys(period.prices).length;
                                            const missingCount = Math.max(0, catalog.length - pricedCount);
                                            const zeroCount = Object.values(period.prices).filter(
                                                (entry) => Number(entry.price) === 0,
                                            ).length;

                                            const viewRows = isViewing
                                                ? Object.entries(period.prices)
                                                      .map(([idStr, item]) => {
                                                          const numId = Number(idStr);
                                                          const prevEntry = prevPeriod?.prices[numId];
                                                          const prevPrice =
                                                              prevEntry && prevEntry.unit === item.unit
                                                                  ? prevEntry.price
                                                                  : null;
                                                          const delta =
                                                              prevPrice !== null
                                                                  ? Number((item.price - prevPrice).toFixed(2))
                                                                  : null;
                                                          const isChanged =
                                                              prevPeriod !== null && (prevPrice === null || delta !== 0);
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

                                            return (
                                                <article key={period.id} className="bg-white">
                                                    <div className="flex flex-col gap-3 px-5 py-3.5 lg:flex-row lg:items-center lg:justify-between lg:gap-4">
                                                        <div className="min-w-0 flex-1">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <strong className="whitespace-nowrap text-sm font-bold text-ink">
                                                                    {`${formatCompactDate(period.starts_on)} — ${formatCompactDate(period.ends_on)}`}
                                                                </strong>
                                                                <Badge
                                                                    variant={periodStatus.variant}
                                                                    className="shrink-0"
                                                                >
                                                                    {periodStatus.label}
                                                                </Badge>
                                                                <Badge variant="neutral" className="shrink-0">
                                                                    {`${pricedCount} barang`}
                                                                </Badge>
                                                                {!period.published_at && missingCount > 0 && (
                                                                    <Badge variant="warning" className="shrink-0">
                                                                        {`${missingCount} tanpa harga`}
                                                                    </Badge>
                                                                )}
                                                                {zeroCount > 0 && (
                                                                    <Badge variant="warning" className="shrink-0">
                                                                        {`${zeroCount} bernilai Rp0`}
                                                                    </Badge>
                                                                )}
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
                                                                    <Badge variant="info" className="shrink-0">
                                                                        {`${diffSummary.added} baru`}
                                                                    </Badge>
                                                                )}
                                                                {prevPeriod && diffSummary.changed === 0 && (
                                                                    <Badge variant="neutral" className="shrink-0">
                                                                        Sama dgn periode lalu
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            {prevPeriod && (
                                                                <p className="mt-1 truncate text-[11px] text-muted">
                                                                    {`Pembanding: ${formatCompactDate(prevPeriod.starts_on)} — ${formatCompactDate(prevPeriod.ends_on)}`}
                                                                </p>
                                                            )}
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-1.5 lg:shrink-0 lg:justify-end">
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                className="shrink-0 whitespace-nowrap"
                                                                aria-expanded={isViewing}
                                                                aria-controls={isViewing ? `prices-${period.id}` : undefined}
                                                                onClick={() => {
                                                                    if (isViewing) {
                                                                        setViewing(null);
                                                                    } else {
                                                                        setViewing(period.id);
                                                                        setViewSearch('');
                                                                        setViewOnlyChanged(
                                                                            prevPeriod !== null && diffSummary.changed > 0,
                                                                        );
                                                                    }
                                                                }}
                                                            >
                                                                <Icon
                                                                    name={isViewing ? 'eye-off' : 'eye'}
                                                                    className="h-3.5 w-3.5"
                                                                />
                                                                <span>{isViewing ? 'Tutup' : 'Lihat Harga'}</span>
                                                            </Button>

                                                            <a
                                                                className="inline-flex min-h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-[20px] border border-outline bg-white px-3.5 py-1.5 text-xs font-medium text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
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
                                                                        className="inline-flex min-h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-[20px] border border-outline bg-white px-3.5 py-1.5 text-xs font-medium text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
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
                                                                    {canPublish && (
                                                                        <Button
                                                                            variant="primary"
                                                                            size="sm"
                                                                            className="shrink-0 whitespace-nowrap"
                                                                            onClick={() => setPublishTargetId(period.id)}
                                                                        >
                                                                            Terbitkan
                                                                        </Button>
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
                                                                <div className="relative min-w-[200px] max-w-sm flex-1">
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
                                                    className="rounded border-outline text-primary focus:ring-primary"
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
                                            <thead className="sticky top-0 border-b border-line bg-[#F7FAF8] text-xs font-semibold uppercase tracking-wider text-muted">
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
                                                        <tr key={id} className="hover:bg-[#F7FAF8]">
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
                                                })
                                            )}
                                        </div>
                                    </details>
                                );
                            })}
                        </div>
            </section>

            {/* Dialog Ringkasan Sebelum Terbit */}
            <Dialog
                open={publishSummary !== null}
                onOpenChange={(open) => {
                    if (!open && !publishing) {
                        setPublishTargetId(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
                    {publishSummary && (
                        <>
                            <DialogTitle>Ringkasan Sebelum Terbit</DialogTitle>
                            <DialogDescription className="mt-1">
                                Periksa cakupan, masa berlaku, perubahan harga, dan barang tanpa harga sebelum mengunci periode ini.
                            </DialogDescription>

                            <dl className="mt-4 grid gap-3 rounded-xl border border-line bg-[#F7FAF8] p-4 text-xs sm:grid-cols-2">
                                <div>
                                    <dt className="text-muted">Sumber Harga</dt>
                                    <dd className="mt-1">
                                        <Badge variant={publishSummary.period.customer_id ? 'info' : 'neutral'}>
                                            {publishSummary.period.customer_name
                                                ? publishSummary.period.customer_nota_code
                                                    ? `Kontrak Khusus RS · ${publishSummary.period.customer_nota_code} · ${publishSummary.period.customer_name}`
                                                    : `Kontrak Khusus RS · ${publishSummary.period.customer_name}`
                                                : 'Harga Umum (Semua RS)'}
                                        </Badge>
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted">Masa Berlaku</dt>
                                    <dd className="mt-1 font-semibold text-ink tabular-nums">
                                        {`${formatCompactDate(publishSummary.period.starts_on)} — ${formatCompactDate(publishSummary.period.ends_on)}`}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted">Jumlah Barang Terisi</dt>
                                    <dd className="mt-1 font-semibold text-ink tabular-nums">
                                        {`${publishSummary.pricedCount} dari ${catalog.length} barang aktif`}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted">Barang Tanpa Harga</dt>
                                    <dd className="mt-1 font-semibold tabular-nums text-amber-800">
                                        {publishSummary.missingItems.length > 0
                                            ? `${publishSummary.missingItems.length} barang dikecualikan`
                                            : '0 barang (lengkap)'}
                                    </dd>
                                </div>
                            </dl>

                            <div className="mt-3 rounded-xl border border-line bg-white p-3.5 text-xs">
                                <p className="font-semibold text-ink">Perubahan Dibanding Periode Sebelumnya</p>
                                {publishSummary.prev ? (
                                    <>
                                        <p className="mt-0.5 text-muted">
                                            {`Pembanding: ${formatCompactDate(publishSummary.prev.starts_on)} — ${formatCompactDate(publishSummary.prev.ends_on)}`}
                                        </p>
                                        <div className="mt-2 flex flex-wrap gap-1.5">
                                            <Badge variant={publishSummary.diff.up > 0 ? 'danger' : 'neutral'}>
                                                {`${publishSummary.diff.up} naik`}
                                            </Badge>
                                            <Badge variant={publishSummary.diff.down > 0 ? 'success' : 'neutral'}>
                                                {`${publishSummary.diff.down} turun`}
                                            </Badge>
                                            <Badge variant={publishSummary.diff.added > 0 ? 'info' : 'neutral'}>
                                                {`${publishSummary.diff.added} baru`}
                                            </Badge>
                                            <Badge variant="neutral">{`${publishSummary.diff.same} tetap`}</Badge>
                                        </div>
                                    </>
                                ) : (
                                    <p className="mt-1 text-muted">Periode terbit pertama untuk cakupan sumber harga ini.</p>
                                )}
                            </div>

                            {publishSummary.overlap && (
                                <div
                                    role="alert"
                                    className="mt-3 flex items-start gap-2 rounded-xl border border-danger-border bg-danger-bg p-3 text-xs text-danger-text"
                                >
                                    <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                                    <span>
                                        {`Periode ini bentrok dengan periode terbit ${formatCompactDate(publishSummary.overlap.starts_on)} — ${formatCompactDate(publishSummary.overlap.ends_on)} pada cakupan yang sama. Edit tanggal draf terlebih dahulu.`}
                                    </span>
                                </div>
                            )}

                            {publishSummary.zeroItems.length > 0 && (
                                <div className="mt-3 flex items-start gap-2 rounded-xl border border-warning-border bg-warning-bg p-3 text-xs text-warning-text">
                                    <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                                    <div>
                                        <p className="font-semibold">
                                            {`${publishSummary.zeroItems.length} barang bernilai Rp0`}
                                        </p>
                                        <p className="mt-0.5">
                                            {`Barang Rp0 akan ikut diterbitkan dan dikunci (${publishSummary.zeroItems.slice(0, 5).map((i) => i.name).join(', ')}${publishSummary.zeroItems.length > 5 ? ', ...' : ''}). Edit draf dan kosongkan kolom bila ingin mengecualikannya.`}
                                        </p>
                                    </div>
                                </div>
                            )}

                            {publishSummary.missingItems.length > 0 && (
                                <details className="mt-3 rounded-xl border border-line bg-white p-3 text-xs">
                                    <summary className="cursor-pointer font-semibold text-ink">
                                        {`Lihat daftar ${publishSummary.missingItems.length} barang tanpa harga (dikecualikan)`}
                                    </summary>
                                    <ul className="mt-2 max-h-36 space-y-1 overflow-y-auto text-muted">
                                        {publishSummary.missingItems.map((item) => (
                                            <li key={item.id}>{`#${item.id} ${item.name} (${item.unit})`}</li>
                                        ))}
                                    </ul>
                                </details>
                            )}

                            <p className="mt-3 text-xs text-muted">
                                Setelah diterbitkan, harga periode ini dikunci permanen dan langsung berlaku sebagai acuan PO pada rentang tanggal tersebut.
                            </p>

                            <div className="mt-5 flex flex-wrap justify-end gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="outline" autoFocus disabled={publishing}>
                                        Batal
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="button"
                                    variant="primary"
                                    loading={publishing}
                                    loadingText="Menerbitkan..."
                                    disabled={publishSummary.pricedCount === 0 || publishSummary.overlap !== null}
                                    onClick={confirmPublish}
                                >
                                    Ya, Terbitkan &amp; Kunci
                                </Button>
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
