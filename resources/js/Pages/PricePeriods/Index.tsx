import { router, useForm, usePage } from '@inertiajs/react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import { DateInput, FORM_INPUT_CLASS, RequiredFieldsLegend, RupiahInput } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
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
import { formatCompactDate, formatDecimal, formatPercent, formatRupiah } from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';
import type {
    PreviousMonthPurchaseReferenceItem,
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
import {
    computeComparableStats,
    computeEstimatedMarginPct,
    fetchPurchaseReferenceBatched,
    formatRangeLabel,
    getTodayJakartaIso,
    groupMarketNotes,
    lastNDaysRange,
    monthRangeUpToToday,
    suggestPriceFromMargin,
    validateReferenceRange,
    validateTargetMarginInput,
} from './referenceUtils';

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
    reference_start?: string | null;
    reference_end?: string | null;
    published_at: string | null;
    prices: Record<number, PriceEntry>;
};
type Draft = {
    id: number | null;
    customer_id: string;
    starts_on: string;
    ends_on: string;
    reference_start: string;
    reference_end: string;
    prices: Record<number, string>;
};
type DraftRowFilter = 'all' | 'missing' | 'changed' | 'zero';

function formatSignedPercent(diff: number, prev: number): string {
    if (prev <= 0) {
        return '';
    }
    const pct = (diff / prev) * 100;
    const sign = pct > 0 ? '+' : '';
    return `${sign}${pct.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
}

type PeriodLifecycleStatus = {
    key: 'draft' | 'scheduled' | 'active' | 'ended';
    label: 'Draf' | 'Akan Berlaku' | 'Berlaku Sekarang' | 'Sudah Berakhir';
    variant: 'warning' | 'info' | 'success' | 'neutral';
    textClass: string;
};

function getPeriodLifecycleStatus(period: Period, todayIso: string): PeriodLifecycleStatus {
    if (!period.published_at) {
        return { key: 'draft', label: 'Draf', variant: 'warning', textClass: 'text-amber-700' };
    }
    if (period.starts_on > todayIso) {
        return { key: 'scheduled', label: 'Akan Berlaku', variant: 'info', textClass: 'text-info-text' };
    }
    if (period.ends_on < todayIso) {
        return { key: 'ended', label: 'Sudah Berakhir', variant: 'neutral', textClass: 'text-slate-600' };
    }
    return { key: 'active', label: 'Berlaku Sekarang', variant: 'success', textClass: 'text-emerald-700' };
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

const PERIOD_MONTH_OPTIONS: ComboboxOption[] = [
    { value: '01', label: 'Januari', keywords: '01 1 januari jan' },
    { value: '02', label: 'Februari', keywords: '02 2 februari feb' },
    { value: '03', label: 'Maret', keywords: '03 3 maret mar' },
    { value: '04', label: 'April', keywords: '04 4 april apr' },
    { value: '05', label: 'Mei', keywords: '05 5 mei' },
    { value: '06', label: 'Juni', keywords: '06 6 juni jun' },
    { value: '07', label: 'Juli', keywords: '07 7 juli jul' },
    { value: '08', label: 'Agustus', keywords: '08 8 agustus agu agt' },
    { value: '09', label: 'September', keywords: '09 9 september sep' },
    { value: '10', label: 'Oktober', keywords: '10 10 oktober okt' },
    { value: '11', label: 'November', keywords: '11 11 november nov' },
    { value: '12', label: 'Desember', keywords: '12 12 desember des' },
];

function resolveCustomerFilter(
    selectedCustomerId: number | string | null | undefined,
    customers: CustomerOption[],
): string {
    if (selectedCustomerId === null || selectedCustomerId === undefined || selectedCustomerId === '') {
        return '';
    }
    const normalized = String(selectedCustomerId);
    if (customers.length > 0 && !customers.some((c) => String(c.id) === normalized)) {
        return '';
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
    const [selectedMonthFilter, setSelectedMonthFilter] = useState<string>('');
    const [selectedYearFilter, setSelectedYearFilter] = useState<string>('');
    const prevSelectedCustomerIdRef = useRef(selectedCustomerId);
    const draftSectionRef = useRef<HTMLFormElement>(null);
    const draftHeadingRef = useRef<HTMLHeadingElement>(null);
    const draftRowInputRefs = useRef<Record<number, HTMLInputElement | null>>({});

    const [draftSessionKey, setDraftSessionKey] = useState(0);
    const [search, setSearch] = useState('');
    const [draftFilter, setDraftFilter] = useState<DraftRowFilter>('all');
    const [base, setBase] = useState<Record<number, string>>({});
    const [baseLabel, setBaseLabel] = useState<string | null>(null);
    const [createScope, setCreateScope] = useState<string>(() => {
        const initial = resolveCustomerFilter(selectedCustomerId, customers);
        return !initial || initial === 'global' ? 'all' : initial;
    });
    const [draftCustomerLocked, setDraftCustomerLocked] = useState(false);
    const [initialFormSnapshot, setInitialFormSnapshot] = useState('');
    const form = useForm<Draft>({
        id: null,
        customer_id: '',
        starts_on: '',
        ends_on: '',
        reference_start: '',
        reference_end: '',
        prices: {},
    });
    const { props: pageProps, url: pageUrl } = usePage();
    const { errors, auth, app } = pageProps;
    const canPublish = Boolean(auth.permissions['ptmas.prices.publish']);
    const canViewPurchaseReference =
        auth.user?.role === 'super_admin' && Boolean(auth.permissions['ptmas.margin.view']);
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
        fetchedAt: string | null;
    } | null>(null);
    const [inlineRefLoading, setInlineRefLoading] = useState(false);
    const [inlineRefError, setInlineRefError] = useState('');
    const [pendingRange, setPendingRange] = useState<{ start: string; end: string } | null>(null);
    const [refReload, setRefReload] = useState(0);
    const [refRangeError, setRefRangeError] = useState<{
        start: string | null;
        end: string | null;
        range: string | null;
    }>({ start: null, end: null, range: null });
    const [reloadedSavedRefNotice, setReloadedSavedRefNotice] = useState(false);
    const [scopePromptBanner, setScopePromptBanner] = useState<string | null>(null);
    const [pendingFocusIngredientId, setPendingFocusIngredientId] = useState<number | null>(null);

    // Simulasi margin per baris (fokus per bahan, target awal kosong)
    const [expandedSimId, setExpandedSimId] = useState<number | null>(null);
    const [targetMargins, setTargetMargins] = useState<Record<number, string>>({});
    const [undoStacks, setUndoStacks] = useState<Record<number, string[]>>({});
    const [queryRangeAlert, setQueryRangeAlert] = useState<string | null>(null);
    const [pendingIncomingRef, setPendingIncomingRef] = useState<{
        start: string;
        end: string;
        focusIngredientId?: number;
        focusIngredientName?: string;
    } | null>(null);

    const [publishTargetId, setPublishTargetId] = useState<number | null>(null);
    const [publishing, setPublishing] = useState(false);

    useEffect(() => {
        if (prevSelectedCustomerIdRef.current !== selectedCustomerId) {
            prevSelectedCustomerIdRef.current = selectedCustomerId;
            setSelectedCustomerFilter(resolveCustomerFilter(selectedCustomerId, customers));
        }
    }, [selectedCustomerId, customers]);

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

    const customerFilterOptions = useMemo<ComboboxOption[]>(
        () => [
            {
                value: 'global',
                label: 'Harga Umum (Semua RS)',
                description: `${globalPeriods.length} periode`,
                keywords: 'umum global semua rs',
            },
            ...customers.map((c) => {
                const count = periods.filter((p) => p.customer_id === c.id).length;
                return {
                    value: String(c.id),
                    label: c.nota_code ? `${c.nota_code} · ${c.name}` : c.name,
                    description: `${c.city ? `${c.city} · ` : ''}${count} periode`,
                    keywords: `${c.name} ${c.nota_code ?? ''} ${c.city ?? ''}`,
                };
            }),
        ],
        [customers, globalPeriods.length, periods],
    );

    const draftCustomerOptions = useMemo<ComboboxOption[]>(
        () => [
            { value: '', label: 'Harga Umum (Semua RS)', keywords: 'umum global semua rs' },
            ...customers.map((c) => ({
                value: String(c.id),
                label: c.nota_code ? `Khusus RS · ${c.nota_code} — ${c.name}` : `Khusus RS · ${c.name}`,
                description: c.city ?? undefined,
                keywords: `${c.name} ${c.nota_code ?? ''} ${c.city ?? ''}`,
            })),
        ],
        [customers],
    );

    const yearFilterOptions = useMemo<ComboboxOption[]>(
        () => availableYears.map((yr) => ({ value: yr, label: yr, keywords: yr })),
        [availableYears],
    );

    const visiblePeriods = useMemo(() => {
        return periods
            .filter((p) => {
                if (selectedCustomerFilter === 'global' && p.customer_id !== null) {
                    return false;
                }
                if (
                    selectedCustomerFilter !== '' &&
                    selectedCustomerFilter !== 'global' &&
                    p.customer_id !== Number(selectedCustomerFilter)
                ) {
                    return false;
                }
                if (
                    selectedMonthFilter !== '' &&
                    p.starts_on.slice(5, 7) !== selectedMonthFilter &&
                    p.ends_on.slice(5, 7) !== selectedMonthFilter
                ) {
                    return false;
                }
                if (
                    selectedYearFilter !== '' &&
                    !p.starts_on.startsWith(selectedYearFilter) &&
                    !p.ends_on.startsWith(selectedYearFilter)
                ) {
                    return false;
                }
                return true;
            })
            .sort((a, b) => b.starts_on.localeCompare(a.starts_on) || b.id - a.id);
    }, [periods, selectedCustomerFilter, selectedMonthFilter, selectedYearFilter]);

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
                : selectedCustomerFilter === ''
                  ? customers
                  : customers.filter((c) => String(c.id) === selectedCustomerFilter);

        const isSingleCustomerSelected =
            selectedCustomerFilter !== '' && selectedCustomerFilter !== 'global';

        for (const c of filteredCustomers) {
            const list = byCustomer.get(c.id) ?? [];
            if (
                !isSingleCustomerSelected &&
                list.length === 0 &&
                (selectedMonthFilter !== '' || selectedYearFilter !== '')
            ) {
                continue;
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

        if (selectedCustomerFilter === '' || selectedCustomerFilter === 'global') {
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
        selectedMonthFilter,
        selectedYearFilter,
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
        if (selectedCustomerFilter === '' || selectedCustomerFilter === 'global') {
            return null;
        }
        return customers.find((c) => String(c.id) === selectedCustomerFilter) ?? null;
    }, [customers, selectedCustomerFilter]);

    const isDraftOpen = Object.keys(base).length > 0;

    useEffect(() => {
        if (!isDraftOpen || draftSessionKey === 0) {
            return;
        }
        if (pendingFocusIngredientId !== null) {
            const targetId = pendingFocusIngredientId;
            setPendingFocusIngredientId(null);
            window.requestAnimationFrame(() => {
                const input = draftRowInputRefs.current[targetId];
                if (input) {
                    input.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    input.focus({ preventScroll: true });
                } else {
                    draftSectionRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    draftHeadingRef.current?.focus({ preventScroll: true });
                }
            });
            return;
        }
        draftSectionRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        draftHeadingRef.current?.focus({ preventScroll: true });
    }, [isDraftOpen, draftSessionKey, pendingFocusIngredientId]);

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

    function closeDraft() {
        setDraftCustomerLocked(false);
        setBase({});
    }

    function openDraft(
        period?: Period,
        edit = false,
        customerIdOverride?: string,
        refOverride?: { start: string; end: string; focusIngredientId?: number; promptScope?: string },
        lockCustomer = false,
    ) {
        const { prices, baseline, label } = buildDraftBaseline(period, edit);

        const defaultCustomerId =
            customerIdOverride !== undefined
                ? customerIdOverride
                : period?.customer_id != null
                  ? String(period.customer_id)
                  : selectedCustomerFilter !== '' && selectedCustomerFilter !== 'global'
                    ? selectedCustomerFilter
                    : '';

        const savedRefStart = canViewPurchaseReference && edit && period?.reference_start ? period.reference_start : '';
        const savedRefEnd = canViewPurchaseReference && edit && period?.reference_end ? period.reference_end : '';
        const hasManualOverride = Boolean(canViewPurchaseReference && refOverride);
        const hasSavedCustomRef = Boolean(savedRefStart && savedRefEnd);
        const nextStartsOn = edit && period ? period.starts_on : '';

        const nextRefStart = hasManualOverride
            ? (refOverride?.start ?? '')
            : hasSavedCustomRef
              ? savedRefStart
              : '';
        const nextRefEnd = hasManualOverride
            ? (refOverride?.end ?? '')
            : hasSavedCustomRef
              ? savedRefEnd
              : '';

        const nextDraft: Draft = {
            id: edit && period ? period.id : null,
            customer_id: defaultCustomerId,
            starts_on: nextStartsOn,
            ends_on: edit && period ? period.ends_on : '',
            reference_start: nextRefStart,
            reference_end: nextRefEnd,
            prices,
        };

        if (!(edit && period)) {
            setCreateScope(defaultCustomerId || 'all');
        }

        setDraftCustomerLocked(Boolean(lockCustomer && defaultCustomerId));
        setInlineRefById({});
        setInlineRefMeta(null);
        setInlineRefError('');
        setRefRangeError({ start: null, end: null, range: null });
        setPendingRange(null);
        setReloadedSavedRefNotice(hasSavedCustomRef);
        setScopePromptBanner(refOverride?.promptScope ?? null);
        setExpandedSimId(refOverride?.focusIngredientId ?? null);
        setPendingFocusIngredientId(refOverride?.focusIngredientId ?? null);
        setTargetMargins({});
        setUndoStacks({});
        setBase(baseline);
        setBaseLabel(label);
        setSearch('');
        setDraftFilter('all');
        setInitialFormSnapshot(JSON.stringify(nextDraft));
        setDraftSessionKey((k) => k + 1);
        form.setData(nextDraft);
    }

    const sanitizedDraftForStorage = useMemo<Draft>(
        () =>
            canViewPurchaseReference
                ? form.data
                : { ...form.data, reference_start: '', reference_end: '' },
        [form.data, canViewPurchaseReference],
    );

    const formSerialized = useMemo(() => JSON.stringify(form.data), [form.data]);
    const isFormDirty = isDraftOpen && initialFormSnapshot !== '' && formSerialized !== initialFormSnapshot;
    const restoredCreateRef = useRef(false);

    const createDraft = useFormDraft<Draft>({
        key: `price-period:create:${createScope}`,
        data: sanitizedDraftForStorage,
        dirty: isFormDirty && form.data.id === null,
        enabled: form.data.id === null,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            restoredCreateRef.current = true;
            const { prices: defaultPrices, baseline, label } = buildDraftBaseline(latestPublished ?? undefined);
            const restoredRefStart =
                canViewPurchaseReference && typeof saved.reference_start === 'string'
                    ? saved.reference_start
                    : '';
            const restoredRefEnd =
                canViewPurchaseReference && typeof saved.reference_end === 'string'
                    ? saved.reference_end
                    : '';
            const restoredDraft: Draft = {
                id: null,
                customer_id: typeof saved.customer_id === 'string' ? saved.customer_id : '',
                starts_on: typeof saved.starts_on === 'string' ? saved.starts_on : '',
                ends_on: typeof saved.ends_on === 'string' ? saved.ends_on : '',
                reference_start: restoredRefStart,
                reference_end: restoredRefEnd,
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
                reference_start: '',
                reference_end: '',
                prices: defaultPrices,
            };
            setPendingRange(null);
            setUndoStacks({});
            setDraftCustomerLocked(
                createScope !== 'all' &&
                    createScope !== 'global' &&
                    restoredDraft.customer_id === createScope,
            );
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
                reference_start: '',
                reference_end: '',
                prices: defaultPrices,
            };
            setPendingRange(null);
            setUndoStacks({});
            setBase(baseline);
            setBaseLabel(label);
            setInitialFormSnapshot(JSON.stringify(resetDraft));
            form.setData(resetDraft);
        },
    });

    const editDraft = useFormDraft<Draft>({
        key: `price-period:edit:${form.data.id ?? 0}`,
        data: sanitizedDraftForStorage,
        dirty: isFormDirty && form.data.id !== null,
        enabled: isDraftOpen && form.data.id !== null,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object' || form.data.id === null) {
                return;
            }
            const restoredRefStart =
                canViewPurchaseReference && typeof saved.reference_start === 'string'
                    ? saved.reference_start
                    : null;
            const restoredRefEnd =
                canViewPurchaseReference && typeof saved.reference_end === 'string'
                    ? saved.reference_end
                    : null;
            setPendingRange(null);
            setUndoStacks({});
            form.setData((prev) => ({
                ...prev,
                customer_id: typeof saved.customer_id === 'string' ? saved.customer_id : prev.customer_id,
                starts_on: typeof saved.starts_on === 'string' ? saved.starts_on : prev.starts_on,
                ends_on: typeof saved.ends_on === 'string' ? saved.ends_on : prev.ends_on,
                reference_start: restoredRefStart !== null ? restoredRefStart : prev.reference_start,
                reference_end: restoredRefEnd !== null ? restoredRefEnd : prev.reference_end,
                prices:
                    saved.prices && typeof saved.prices === 'object'
                        ? { ...prev.prices, ...saved.prices }
                        : prev.prices,
            }));
        },
        onDiscard: () => {
            const target = periods.find((p) => p.id === form.data.id);
            if (!target) {
                closeDraft();
                return;
            }
            openDraft(target, true, undefined, undefined, target.customer_id !== null);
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

        setUndoStacks({});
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
        () => previewPreviousCalendarMonth(form.data.starts_on, todayIso),
        [form.data.starts_on, todayIso],
    );
    const { starts_on: startsOn, reference_start: refStart, reference_end: refEnd } = form.data;
    const activeStart = refStart || draftRefWindow?.start || '';
    const activeEnd = refEnd || draftRefWindow?.end || '';
    const displayRefStart = pendingRange?.start ?? activeStart;
    const displayRefEnd = pendingRange?.end ?? activeEnd;
    const hasUnappliedRefRange = displayRefStart !== activeStart || displayRefEnd !== activeEnd;
    const requestDate = refEnd || (draftRefWindow ? startsOn : '');

    useEffect(() => {
        setInlineRefMeta(null);
        setInlineRefById({});
        setInlineRefError('');
        if (!canViewPurchaseReference || !isDraftOpen || !requestDate || !catalog.length) {
            setInlineRefLoading(false);
            return;
        }

        const controller = new AbortController();
        const { signal } = controller;
        setInlineRefLoading(true);
        const timer = window.setTimeout(async () => {
            try {
                const result = await fetchPurchaseReferenceBatched({
                    startsOn: requestDate,
                    ingredientIds: catalog.map((item) => item.id),
                    referenceStart: activeStart,
                    referenceEnd: activeEnd,
                    signal,
                });
                if (signal.aborted) {
                    return;
                }
                setInlineRefById(Object.fromEntries(result.items.map((item) => [item.ingredient_id, item])));
                setInlineRefMeta({
                    label: result.reference_period_label,
                    start: result.reference_start,
                    end: result.reference_end,
                    fetchedAt: new Intl.DateTimeFormat('id-ID', {
                        hour: '2-digit',
                        minute: '2-digit',
                        timeZone: 'Asia/Jakarta',
                    }).format(new Date()),
                });
            } catch (error) {
                if (!signal.aborted) {
                    setInlineRefError(error instanceof Error ? error.message : 'Gagal memuat acuan pembelian.');
                }
            } finally {
                if (!signal.aborted) {
                    setInlineRefLoading(false);
                }
            }
        }, 200);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [canViewPurchaseReference, isDraftOpen, catalog, requestDate, activeStart, activeEnd, draftSessionKey, refReload]);

    const applyManualReferenceRange = (start: string, end: string) => {
        if (!canViewPurchaseReference) {
            return;
        }
        const check = validateReferenceRange(start, end, todayIso);
        if (check.startError || check.endError || check.rangeError) {
            setRefRangeError({
                start: check.startError,
                end: check.endError,
                range: check.rangeError,
            });
            return;
        }
        setRefRangeError({ start: null, end: null, range: null });
        setPendingRange(null);
        setReloadedSavedRefNotice(false);
        form.setData((prev) => ({
            ...prev,
            reference_start: start,
            reference_end: end,
        }));
        if (start === refStart && end === refEnd) {
            setRefReload((n) => n + 1);
        }
    };

    const resetReferenceToPreviousMonth = () => {
        if (!canViewPurchaseReference) {
            return;
        }
        setRefRangeError({ start: null, end: null, range: null });
        setPendingRange(null);
        setReloadedSavedRefNotice(false);
        form.setData((prev) => ({
            ...prev,
            reference_start: '',
            reference_end: '',
        }));
    };

    const consumedQueryRef = useRef<string | null>(null);
    useEffect(() => {
        if (!canViewPurchaseReference) {
            return;
        }
        const queryStr = pageUrl.split('?')[1] ?? '';
        if (!queryStr || consumedQueryRef.current === queryStr) {
            return;
        }
        const params = new URLSearchParams(queryStr);
        const hasRefStart = params.has('ref_start');
        const hasRefEnd = params.has('ref_end');
        if (!hasRefStart && !hasRefEnd) {
            return;
        }

        consumedQueryRef.current = queryStr;
        const clearRefQuery = () => {
            if (typeof window === 'undefined') {
                return;
            }
            try {
                const cleanUrl = new URL(window.location.href);
                cleanUrl.searchParams.delete('ref_start');
                cleanUrl.searchParams.delete('ref_end');
                cleanUrl.searchParams.delete('focus_ingredient_id');
                window.history.replaceState(window.history.state, '', cleanUrl.toString());
            } catch {
                // Abaikan bila history API dibatasi
            }
        };

        const refStartParam = params.get('ref_start') ?? '';
        const refEndParam = params.get('ref_end') ?? '';
        const check = validateReferenceRange(refStartParam, refEndParam, todayIso);
        if (check.startError || check.endError || check.rangeError) {
            setQueryRangeAlert(
                check.rangeError ??
                    check.startError ??
                    check.endError ??
                    'Rentang tanggal acuan pada tautan tidak valid.',
            );
            clearRefQuery();
            return;
        }

        setQueryRangeAlert(null);
        const focusRaw = params.get('focus_ingredient_id');
        const focusId = focusRaw && /^\d+$/.test(focusRaw) ? Number(focusRaw) : undefined;
        const focusItem = focusId ? catalog.find((c) => c.id === focusId) : undefined;

        if ((isDraftOpen && isFormDirty) || restoredCreateRef.current) {
            restoredCreateRef.current = false;
            setPendingIncomingRef({
                start: refStartParam,
                end: refEndParam,
                focusIngredientId: focusItem?.id,
                focusIngredientName: focusItem?.name,
            });
            clearRefQuery();
            return;
        }

        openDraft(latestPublished ?? undefined, false, undefined, {
            start: refStartParam,
            end: refEndParam,
            focusIngredientId: focusItem?.id,
            promptScope: focusItem
                ? `Rentang acuan ${formatRangeLabel(refStartParam, refEndParam)} dan fokus ${focusItem.name} dibawa ke draf. Pilih rumah sakit dan masa berlaku kontrak sebelum menyimpan.`
                : `Rentang acuan ${formatRangeLabel(refStartParam, refEndParam)} dibawa ke draf. Pilih rumah sakit dan masa berlaku kontrak sebelum menyimpan.`,
        });
        clearRefQuery();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [canViewPurchaseReference, pageUrl, todayIso]);

    const applySuggestedPrice = (ingredientId: number, suggestedPrice: number) => {
        if (!canViewPurchaseReference || hasUnappliedRefRange || inlineRefLoading) {
            return;
        }
        const previousRaw = form.data.prices[ingredientId] ?? '';
        if (previousRaw.trim() === String(suggestedPrice)) {
            return;
        }
        setUndoStacks((prev) => ({
            ...prev,
            [ingredientId]: [...(prev[ingredientId] ?? []), previousRaw],
        }));
        form.setData('prices', {
            ...form.data.prices,
            [ingredientId]: String(suggestedPrice),
        });
    };

    const undoSuggestedPrice = (ingredientId: number) => {
        const stack = undoStacks[ingredientId];
        if (!stack || stack.length === 0) {
            return;
        }
        const prevValue = stack[stack.length - 1];
        setUndoStacks((prev) => {
            const current = prev[ingredientId] ?? [];
            const nextStack = current.slice(0, -1);
            if (nextStack.length === 0) {
                const next = { ...prev };
                delete next[ingredientId];
                return next;
            }
            return { ...prev, [ingredientId]: nextStack };
        });
        form.setData('prices', {
            ...form.data.prices,
            [ingredientId]: prevValue,
        });
    };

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
                        closeDraft();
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
        <ErpLayout title="Harga kontrak per rumah sakit">
            <section className="space-y-4 text-ink">
                <PageHeader
                    title="Harga Kontrak per Rumah Sakit"
                    subtitle="Kelola kontrak harga jual khusus per rumah sakit atau harga umum. Pembuatan periode harga baru dilakukan langsung dari kartu masing-masing rumah sakit di bawah; harga PO mengacu pada tanggal pesanan asli."
                />

                {queryRangeAlert && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-sm text-danger-text"
                    >
                        <div className="flex items-center gap-2">
                            <Icon name="alert" className="h-4 w-4 shrink-0" />
                            <span>{queryRangeAlert}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setQueryRangeAlert(null)}
                            className="text-xs font-semibold underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-danger-text"
                        >
                            Tutup
                        </button>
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

                {/* Formulir Draf Harga di Bagian Atas dalam Fokus */}
                {isDraftOpen && (
                    <form
                        ref={draftSectionRef}
                        aria-labelledby="draft-period-heading"
                        className="space-y-4 rounded-[20px] border-2 border-primary bg-white p-5 shadow-sm ring-2 ring-primary/10"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (canViewPurchaseReference && hasUnappliedRefRange) {
                                setRefRangeError({ start: null, end: null, range: 'Terapkan acuan baru atau kembalikan rentang sebelum menyimpan.' });
                                document.getElementById('ref_start')?.focus();
                                return;
                            }
                            if (canViewPurchaseReference && form.data.reference_start && form.data.reference_end) {
                                const check = validateReferenceRange(
                                    form.data.reference_start,
                                    form.data.reference_end,
                                    todayIso,
                                );
                                if (check.startError || check.endError || check.rangeError) {
                                    setRefRangeError({
                                        start: check.startError,
                                        end: check.endError,
                                        range: check.rangeError,
                                    });
                                    return;
                                }
                            } else if (
                                canViewPurchaseReference &&
                                (form.data.reference_start || form.data.reference_end)
                            ) {
                                setRefRangeError({
                                    start: !form.data.reference_start ? 'Isi tanggal awal acuan.' : null,
                                    end: !form.data.reference_end ? 'Isi tanggal akhir acuan.' : null,
                                    range: 'Isi kedua tanggal acuan pembelian atau kosongkan keduanya.',
                                });
                                return;
                            }
                            const editingPeriod = form.data.id !== null;
                            form.transform((data) => {
                                if (!canViewPurchaseReference) {
                                    const { reference_start: _rs, reference_end: _re, ...rest } = data;
                                    return rest as Draft;
                                }
                                return {
                                    ...data,
                                    reference_start: data.reference_start ? data.reference_start : null,
                                    reference_end: data.reference_end ? data.reference_end : null,
                                } as unknown as Draft;
                            });
                            form.post('/admin/price-periods', {
                                onSuccess: (page) => {
                                    const flash = (page.props as { flash?: { error?: string } }).flash;
                                    if (!flash?.error) {
                                        if (editingPeriod) {
                                            editDraft.clearDraft();
                                        } else {
                                            createDraft.clearDraft();
                                        }
                                        setUndoStacks({});
                                        closeDraft();
                                    }
                                },
                            });
                        }}
                    >
                        {activeDraftNotice}
                        {scopePromptBanner && (
                            <div
                                role="status"
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-info-border bg-info-bg px-4 py-2.5 text-xs text-info-text"
                            >
                                <span>{scopePromptBanner}</span>
                                <button
                                    type="button"
                                    onClick={() => setScopePromptBanner(null)}
                                    className="font-semibold underline underline-offset-2"
                                >
                                    Tutup
                                </button>
                            </div>
                        )}
                        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-3">
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2
                                        id="draft-period-heading"
                                        ref={draftHeadingRef}
                                        tabIndex={-1}
                                        className="text-base font-bold text-ink focus:outline-none"
                                    >
                                        {form.data.id ? 'Edit Draf Periode Kontrak' : 'Buat Draf Periode Kontrak Baru'}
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
                                <Button type="button" variant="outline" size="sm" onClick={closeDraft}>
                                    Tutup Form
                                </Button>
                            </div>
                        </div>

                        <RequiredFieldsLegend />

                        {/* Grup 1: Periode Kontrak & Masa Berlaku Harga */}
                        <fieldset className="space-y-2 rounded-xl border border-line bg-white p-3.5">
                            <legend className="px-1.5 text-xs font-bold text-ink">
                                Periode Kontrak &amp; Masa Berlaku Harga
                            </legend>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    {draftCustomerLocked && form.data.customer_id ? (
                                        <>
                                            <span className="mb-1 block text-xs font-semibold text-ink">
                                                Rumah Sakit Kontrak
                                            </span>
                                            <div
                                                id="draft-customer-locked"
                                                className="flex min-h-[38px] items-center gap-2 rounded-input border border-primary/30 bg-primary/5 px-3 py-2 text-xs text-ink"
                                            >
                                                <Icon name="lock" className="h-3.5 w-3.5 shrink-0 text-primary" />
                                                <span className="truncate font-semibold">{activeDraftCustomerLabel}</span>
                                            </div>
                                            <p className="mt-1 text-[11px] text-muted">
                                                Terkunci pada rumah sakit asal kartu.
                                            </p>
                                        </>
                                    ) : (
                                        <>
                                            <label htmlFor="draft-customer" className="mb-1 block text-xs font-semibold text-ink">
                                                Sumber Harga (RS / Umum)
                                            </label>
                                            <Combobox
                                                id="draft-customer"
                                                value={form.data.customer_id}
                                                options={draftCustomerOptions}
                                                clearable
                                                onValueChange={(val) => form.setData('customer_id', val)}
                                                placeholder="Harga Umum (Semua RS) atau cari RS..."
                                                emptyText="Rumah sakit tidak ditemukan."
                                                className="py-1.5 text-xs"
                                            />
                                        </>
                                    )}
                                </div>
                                <div>
                                    <label htmlFor="starts_on" className="mb-1 block text-xs font-semibold text-ink">
                                        Harga Berlaku Mulai{' '}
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
                                        Harga Berlaku Sampai{' '}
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
                        </fieldset>

                        {canViewPurchaseReference && (
                            <>
                                {/* Grup 2: Acuan Pembelian Fleksibel (khusus pemilik) */}
                                <fieldset
                                    className="space-y-3 rounded-xl border border-line bg-surface-low/60 p-3.5"
                                >
                                    <legend className="flex flex-wrap items-center gap-2 px-1.5 text-xs font-bold text-ink">
                                        <span>Rentang Referensi Harga Beli</span>
                                        <Badge variant="info">Khusus pemilik</Badge>
                                    </legend>

                                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-[180px_180px_auto] lg:items-end">
                                        <div>
                                            <label htmlFor="ref_start" className="mb-1 block text-xs font-semibold text-ink">
                                                Acuan dari
                                            </label>
                                            <DateInput
                                                id="ref_start"
                                                max={todayIso}
                                                value={displayRefStart}
                                                onChange={(iso) => {
                                                    setRefRangeError({ start: null, end: null, range: null });
                                                    setPendingRange({ start: iso, end: displayRefEnd });
                                                }}
                                            />
                                            {refRangeError.start && (
                                                <p className="mt-1 text-[11px] text-danger-text">{refRangeError.start}</p>
                                            )}
                                        </div>
                                        <div>
                                            <label htmlFor="ref_end" className="mb-1 block text-xs font-semibold text-ink">
                                                Acuan sampai
                                            </label>
                                            <DateInput
                                                id="ref_end"
                                                max={todayIso}
                                                value={displayRefEnd}
                                                onChange={(iso) => {
                                                    setRefRangeError({ start: null, end: null, range: null });
                                                    setPendingRange({ start: displayRefStart, end: iso });
                                                }}
                                            />
                                            {refRangeError.end && (
                                                <p className="mt-1 text-[11px] text-danger-text">{refRangeError.end}</p>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                loading={inlineRefLoading}
                                                loadingText="Memuat..."
                                            onClick={() => applyManualReferenceRange(displayRefStart, displayRefEnd)}
                                            >
                                                Terapkan acuan
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={!form.data.starts_on}
                                                onClick={resetReferenceToPreviousMonth}
                                            >
                                                Kembali ke bulan sebelumnya
                                            </Button>
                                        </div>
                                    </div>

                                    {refRangeError.range && (
                                        <p role="alert" className="text-xs text-danger-text">
                                            {refRangeError.range}
                                        </p>
                                    )}

                                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span>Pintasan:</span>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const r = lastNDaysRange(todayIso, 7);
                                                    applyManualReferenceRange(r.start, r.end);
                                                }}
                                                className="rounded-full border border-outline bg-white px-2.5 py-0.5 text-[11px] font-medium text-ink hover:bg-surface-low"
                                            >
                                                7 hari terakhir
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const r = monthRangeUpToToday(todayIso, todayIso);
                                                    applyManualReferenceRange(r.start, r.end);
                                                }}
                                                className="rounded-full border border-outline bg-white px-2.5 py-0.5 text-[11px] font-medium text-ink hover:bg-surface-low"
                                            >
                                                Bulan ini
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const r = previewPreviousCalendarMonth(todayIso, todayIso);
                                                    if (r) {
                                                        applyManualReferenceRange(r.start, r.end);
                                                    }
                                                }}
                                                className="rounded-full border border-outline bg-white px-2.5 py-0.5 text-[11px] font-medium text-ink hover:bg-surface-low"
                                            >
                                                Bulan lalu
                                            </button>
                                        </div>
                                        <div className="tabular-nums">
                                            {inlineRefMeta ? (
                                                <span>
                                                    {`Aktif: ${formatRangeLabel(inlineRefMeta.start, inlineRefMeta.end)}`}
                                                    {inlineRefMeta.fetchedAt
                                                        ? ` · Diperbarui pukul ${inlineRefMeta.fetchedAt}`
                                                        : ''}
                                                </span>
                                            ) : refStart && refEnd ? (
                                                <span>{formatRangeLabel(refStart, refEnd)}</span>
                                            ) : draftRefWindow ? (
                                                <span>{`Bawaan: ${draftRefWindow.label} (${formatRangeLabel(draftRefWindow.start, draftRefWindow.end)})`}</span>
                                            ) : startsOn ? (
                                                <span>Bulan acuan belum dimulai. Pilih tanggal pembelian yang sudah lewat.</span>
                                            ) : (
                                                <span>Isi Harga Berlaku Mulai atau rentang referensi.</span>
                                            )}
                                        </div>
                                    </div>

                                    <p className="text-[11px] text-muted">
                                        Mengubah rentang acuan tidak mengubah masa berlaku kontrak maupun harga jual yang sudah diketik. Estimasi margin dihitung terhadap harga beli nota terkonfirmasi (ongkir, susut, dan biaya lain belum diperhitungkan).
                                    </p>

                                    {reloadedSavedRefNotice && inlineRefMeta && (
                                        <p
                                            role="status"
                                            className="rounded-lg border border-info-border bg-info-bg px-3 py-2 text-xs text-info-text"
                                        >
                                            {`Acuan pembelian dimuat ulang (${formatRangeLabel(inlineRefMeta.start, inlineRefMeta.end)}). Tinjau ulang bila ada perubahan data pembelian; harga pilihan Anda tetap dipertahankan.`}
                                        </p>
                                    )}

                                    {hasUnappliedRefRange && (
                                        <div
                                            role="status"
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text"
                                        >
                                            <span>
                                                <strong>Rentang baru belum diterapkan.</strong>{' '}
                                                {inlineRefMeta
                                                    ? `Data tabel saat ini masih memakai ${formatRangeLabel(inlineRefMeta.start, inlineRefMeta.end)}. `
                                                    : ''}
                                                Pilih Terapkan acuan untuk memperbarui saran.
                                            </span>
                                            <Button type="button" size="sm" variant="outline" onClick={() => {
                                                setPendingRange(null);
                                                setRefRangeError({ start: null, end: null, range: null });
                                            }}>Batalkan perubahan tanggal</Button>
                                        </div>
                                    )}
                                </fieldset>

                                {inlineRefError && (
                                    <div
                                        role="alert"
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-danger-border bg-danger-bg px-3 py-2 text-xs text-danger-text"
                                    >
                                        <div className="flex items-center gap-2">
                                            <Icon name="alert" className="h-4 w-4 shrink-0" />
                                            <span>{inlineRefError}</span>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setRefReload((n) => n + 1)}
                                        >
                                            Coba lagi
                                        </Button>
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
                                                    : 'border border-outline bg-white text-ink hover:bg-surface-low'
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
                            className="table-region max-h-[520px] overflow-auto rounded-xl border border-line"
                        >
                            <table className="block w-full text-left text-sm tabular-nums md:table md:min-w-[820px]">
                                <thead className="sr-only border-b border-line bg-surface-low text-xs font-semibold text-muted md:not-sr-only md:sticky md:top-0 md:z-20">
                                    <tr>
                                        <th scope="col" className="sticky left-0 z-30 bg-surface-low px-4 py-2.5">
                                            Barang
                                        </th>
                                        {canViewPurchaseReference && (
                                            <th scope="col" className="px-3 py-2.5">
                                                Acuan beli
                                            </th>
                                        )}
                                        <th scope="col" className="px-3 py-2.5 text-right">
                                            Periode lalu
                                        </th>
                                        <th scope="col" className="px-3 py-2.5 text-right">
                                            Harga baru (Rp)
                                        </th>
                                        <th scope="col" className="px-4 py-2.5 text-right">
                                            {canViewPurchaseReference ? 'Est. margin' : 'Selisih / Status'}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="block divide-y divide-line md:table-row-group">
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
                                            const stats = refItem ? computeComparableStats(refItem) : null;
                                            const avgBuy = stats?.weightedAvg ?? null;
                                            const estMargin =
                                                canViewPurchaseReference && !isEmpty && !isZero && avgBuy !== null
                                                    ? computeEstimatedMarginPct(curNum, avgBuy)
                                                    : null;
                                            const isBelowRef =
                                                canViewPurchaseReference &&
                                                curNum !== null &&
                                                !isZero &&
                                                avgBuy !== null &&
                                                curNum < avgBuy;
                                            const isSimOpen = canViewPurchaseReference && expandedSimId === x.id;
                                            const targetRaw = targetMargins[x.id] ?? '';
                                            const targetCheck = validateTargetMarginInput(targetRaw);
                                            const suggestedPrice =
                                                avgBuy !== null && targetCheck.value !== null && !targetCheck.error
                                                    ? suggestPriceFromMargin(avgBuy, targetCheck.value)
                                                    : null;
                                            const latestManualNote =
                                                refItem ? groupMarketNotes(refItem.market_notes)[0] ?? null : null;
                                            const rowBg = isZero
                                                ? 'bg-amber-50/70'
                                                : isEmpty
                                                  ? 'bg-slate-50/60'
                                                  : 'bg-white';

                                            return (
                                                <Fragment key={x.id}>
                                                    <tr
                                                        className={`block md:table-row ${rowBg} hover:bg-surface-low/60`}
                                                    >
                                                        <td className={`block px-3 py-2.5 align-top font-medium text-ink md:sticky md:left-0 md:z-10 md:table-cell md:px-4 ${rowBg}`}>
                                                            <div>
                                                                <span className="mr-1.5 text-xs text-muted">#{x.id}</span>
                                                                {canViewPurchaseReference && refItem && inlineRefMeta && (refItem.transactions.length > 0 || (refItem.market_notes?.length ?? 0) > 0) ? (
                                                                    <Dialog>
                                                                        <DialogTrigger asChild>
                                                                            <button type="button" className="text-left font-semibold text-primary underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-secondary">
                                                                                {`${x.name} (${x.unit})`}
                                                                                <span className="sr-only">, lihat riwayat pembelian</span>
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
                                                                ) : (
                                                                    `${x.name} (${x.unit})`
                                                                )}
                                                            </div>
                                                            {canViewPurchaseReference && (
                                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px]">
                                                                    <button
                                                                        type="button"
                                                                        aria-expanded={isSimOpen}
                                                                        onClick={() =>
                                                                            setExpandedSimId((cur) =>
                                                                                cur === x.id ? null : x.id,
                                                                            )
                                                                        }
                                                                        className="font-semibold text-secondary underline underline-offset-2 hover:text-mas-green-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
                                                                    >
                                                                        {isSimOpen ? 'Tutup simulasi' : 'Simulasi margin'}
                                                                    </button>
                                                                {!isSimOpen && (undoStacks[x.id]?.length ?? 0) > 0 && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => undoSuggestedPrice(x.id)}
                                                                            className="font-semibold text-warning-text underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
                                                                        >
                                                                            Urungkan
                                                                        </button>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </td>
                                                        {canViewPurchaseReference && (
                                                            <td className="block px-3 py-2 align-top text-xs md:table-cell md:min-w-[235px]">
                                                                <span className="block text-muted md:hidden">Acuan beli</span>
                                                                {refItem && inlineRefMeta ? (
                                                                    <div className="space-y-1">
                                                                        {avgBuy !== null && stats ? (
                                                                            <>
                                                                                <div className="font-semibold text-ink">
                                                                                    {`${formatRupiah(avgBuy)}/${x.unit}`}
                                                                                </div>
                                                                                <div className="text-[11px] text-muted">
                                                                                    {`${stats.purchaseDays} hari beli · ${formatDecimal(stats.totalQty, 3)} ${x.unit} · ${formatRupiah(stats.minPrice)}–${formatRupiah(stats.maxPrice)}`}
                                                                                </div>
                                                                            </>
                                                                        ) : (
                                                                            <div className="space-y-1 text-[11px] text-muted">
                                                                                <p>Belum ada pembelian terkonfirmasi pada rentang ini.</p>
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => {
                                                                                        document.getElementById('ref_start')?.focus();
                                                                                    }}
                                                                                    className="font-semibold text-secondary underline underline-offset-2"
                                                                                >
                                                                                    Ubah rentang
                                                                                </button>
                                                                            </div>
                                                                        )}
                                                                        {stats && stats.excludedCount > 0 && (
                                                                            <p className="text-[11px] text-warning-text">
                                                                                {`${stats.excludedCount} baris satuan tak sebanding dikecualikan`}
                                                                            </p>
                                                                        )}
                                                                        {latestManualNote && (
                                                                            <p className="text-[11px] text-secondary">
                                                                                {`Catatan manual (${formatCompactDate(latestManualNote.date)}): ${formatRupiah(latestManualNote.active.price)}/${latestManualNote.unit}`}
                                                                            </p>
                                                                        )}
                                                                    </div>
                                                                ) : inlineRefLoading ? (
                                                                    <span className="text-[11px] text-muted">Memuat acuan...</span>
                                                                ) : requestDate ? (
                                                                    <button
                                                                        type="button"
                                                                        disabled={inlineRefLoading}
                                                                        onClick={() => setRefReload((n) => n + 1)}
                                                                        className="inline-flex min-h-7 items-center gap-1 rounded-md border border-outline bg-white px-2 py-0.5 text-[11px] font-medium text-muted hover:border-primary hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary disabled:opacity-50"
                                                                    >
                                                                        <Icon name="bar" className="h-3 w-3" />
                                                                        <span>Cek acuan</span>
                                                                    </button>
                                                                ) : (
                                                                    <span className="text-[11px] text-muted">Pilih rentang acuan</span>
                                                                )}
                                                            </td>
                                                        )}
                                                        <td className="block px-3 py-2 text-right align-top text-muted md:table-cell">
                                                            <span className="float-left text-xs md:hidden">Periode lalu</span>
                                                            {prevNum !== null ? formatRupiah(prevNum) : '—'}
                                                        </td>
                                                        <td className="block px-3 py-2 text-right align-top md:table-cell md:min-w-36">
                                                            <span className="float-left text-xs leading-8 md:hidden">Harga baru (Rp)</span>
                                                            <RupiahInput
                                                                ref={(el) => {
                                                                    draftRowInputRefs.current[x.id] = el;
                                                                }}
                                                                aria-label={`Harga ${x.name} ${x.unit}`}
                                                                allowDecimal
                                                                placeholder="Kosong"
                                                                className={`h-8 w-32 px-2.5 py-1 text-right text-xs tabular-nums ${
                                                                    isZero ? 'border-amber-500 bg-amber-50/70' : ''
                                                                }`}
                                                                value={value}
                                                                onValueChange={(nextValue) => {
                                                                    if ((undoStacks[x.id]?.length ?? 0) > 0) {
                                                                        setUndoStacks((prev) => {
                                                                            const next = { ...prev };
                                                                            delete next[x.id];
                                                                            return next;
                                                                        });
                                                                    }
                                                                    form.setData('prices', {
                                                                        ...form.data.prices,
                                                                        [x.id]: nextValue,
                                                                    });
                                                                }}
                                                            />
                                                            {isZero && (
                                                                <p className="mt-1 text-[11px] text-amber-800">
                                                                    Tersimpan Rp0 · kosongkan bila dikecualikan
                                                                </p>
                                                            )}
                                                        </td>
                                                        <td className="block px-3 py-2.5 text-right align-top md:table-cell md:min-w-[165px] md:px-4">
                                                            <span className="float-left text-xs text-muted md:hidden">{canViewPurchaseReference ? 'Est. margin' : 'Selisih / Status'}</span>
                                                            {canViewPurchaseReference ? (
                                                                isEmpty ? (
                                                                    <Badge variant="neutral">Kosong</Badge>
                                                                ) : isZero ? (
                                                                    <Badge variant="warning">Rp0 (nol)</Badge>
                                                                ) : estMargin !== null && avgBuy !== null && curNum !== null ? (
                                                                    <div className="space-y-0.5 text-right">
                                                                        <span
                                                                            className={`block text-xs font-bold tabular-nums ${
                                                                                isBelowRef ? 'text-danger-text' : 'text-ink'
                                                                            }`}
                                                                        >
                                                                            {formatPercent(estMargin, 2, 2)}
                                                                        </span>
                                                                        {isBelowRef ? (
                                                                            <span className="block text-[11px] font-medium text-danger-text">
                                                                                {`Di bawah harga beli acuan (${formatRupiah(curNum - avgBuy, { signed: true })}/${x.unit})`}
                                                                            </span>
                                                                        ) : (
                                                                            <span className="block text-[11px] text-muted">
                                                                                Est. vs harga beli
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                ) : (
                                                                    <span className="text-[11px] text-muted">
                                                                        Margin tak tersedia
                                                                    </span>
                                                                )
                                                            ) : (
                                                                <DiffCell current={curNum} prev={prevNum} isEmpty={isEmpty} />
                                                            )}
                                                        </td>
                                                    </tr>
                                                    {isSimOpen && (
                                                        <tr key={`sim-${x.id}`} className="block bg-surface-low/80 md:table-row">
                                                            <td colSpan={5} className="block p-3 text-xs md:table-cell">
                                                                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                                                                    <div className="space-y-1.5">
                                                                        <p className="font-bold text-ink">
                                                                            {`Simulasi margin · ${x.name} (${x.unit})`}
                                                                        </p>
                                                                        {avgBuy !== null && stats ? (
                                                                            <p className="text-muted tabular-nums">
                                                                                {`Dasar: ${formatRupiah(avgBuy)}/${x.unit} dari ${stats.receiptCount} nota (${formatDecimal(stats.totalQty, 3)} ${x.unit}, ${stats.purchaseDays} hari beli).`}
                                                                                {stats.excludedCount > 0
                                                                                    ? ` ${stats.excludedCount} baris satuan tak sebanding dikecualikan.`
                                                                                    : ''}
                                                                            </p>
                                                                        ) : (
                                                                            <p className="text-muted">
                                                                                Belum ada pembelian terkonfirmasi pada rentang ini. Saran harga dan margin belum tersedia.
                                                                            </p>
                                                                        )}
                                                                        <p className="text-[11px] text-muted">
                                                                            Target dihitung sebagai margin terhadap harga jual: (Harga Jual − Acuan Beli) ÷ Harga Jual. Ongkir, susut, dan biaya lain belum diperhitungkan.
                                                                            {latestManualNote
                                                                                ? ` Catatan pasar manual ${formatRupiah(latestManualNote.active.price)}/${latestManualNote.unit} tidak menambah bobot pembelian.`
                                                                                : ''}
                                                                        </p>
                                                                    </div>

                                                                    <div className="flex flex-wrap items-end gap-2.5">
                                                                        <div className="w-36">
                                                                            <label
                                                                                htmlFor={`target-margin-${x.id}`}
                                                                                className="mb-1 block text-[11px] font-semibold text-ink"
                                                                            >
                                                                                Target margin (%)
                                                                            </label>
                                                                            <input
                                                                                id={`target-margin-${x.id}`}
                                                                                type="text"
                                                                                inputMode="decimal"
                                                                                aria-invalid={Boolean(targetCheck.error)}
                                                                                placeholder="Contoh: 15"
                                                                                className={`${FORM_INPUT_CLASS} h-8 px-2.5 py-1 text-right text-xs tabular-nums`}
                                                                                value={targetRaw}
                                                                                onChange={(e) =>
                                                                                    setTargetMargins((prev) => ({
                                                                                        ...prev,
                                                                                        [x.id]: e.target.value,
                                                                                    }))
                                                                                }
                                                                            />
                                                                        </div>
                                                                        <div className="min-w-[140px] text-xs tabular-nums">
                                                                            <span className="block text-[11px] text-muted">Saran harga</span>
                                                                            <span className="font-bold text-ink">
                                                                                {suggestedPrice !== null
                                                                                    ? `${formatRupiah(suggestedPrice)}/${x.unit}`
                                                                                    : '—'}
                                                                            </span>
                                                                        </div>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="secondary"
                                                                            disabled={
                                                                                suggestedPrice === null ||
                                                                                hasUnappliedRefRange ||
                                                                                inlineRefLoading ||
                                                                                Boolean(targetCheck.error)
                                                                            }
                                                                            onClick={() => {
                                                                                if (suggestedPrice !== null) {
                                                                                    applySuggestedPrice(x.id, suggestedPrice);
                                                                                }
                                                                            }}
                                                                        >
                                                                            Pakai saran
                                                                        </Button>
                                                                        {(undoStacks[x.id]?.length ?? 0) > 0 && (
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="outline"
                                                                                onClick={() => undoSuggestedPrice(x.id)}
                                                                            >
                                                                                Urungkan
                                                                            </Button>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                                {targetCheck.error && (
                                                                    <p role="alert" className="mt-1.5 text-[11px] text-danger-text">
                                                                        {targetCheck.error}
                                                                    </p>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    )}
                                                </Fragment>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface-low/60 px-4 py-3 text-xs">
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
                                <Button type="button" variant="outline" onClick={closeDraft}>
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
                            <details className="rounded-xl border border-line bg-surface-low/50 p-3">
                                <summary className="cursor-pointer text-xs font-bold text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary">
                                    Bandingkan Grafik Multi-SKU Acuan Pembelian (Khusus Pemilik)
                                </summary>
                                <div className="mt-3">
                                    <PurchaseReferencePanel
                                        key={`ref-${draftSessionKey}`}
                                        catalog={catalog}
                                        itemsById={inlineRefById}
                                        refWindow={inlineRefMeta}
                                        hasUnappliedRange={hasUnappliedRefRange}
                                    />
                                </div>
                            </details>
                        )}
                    </form>
                )}

                {/* Filter Dropdown Ringkas: Rumah Sakit, Bulan Periode, Tahun Kontrak */}
                <div className="space-y-3 rounded-[20px] border border-line bg-white p-4">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label htmlFor="filter-rs" className="mb-1 block text-xs font-semibold text-muted">
                                Rumah Sakit
                            </label>
                            <Combobox
                                id="filter-rs"
                                value={selectedCustomerFilter}
                                options={customerFilterOptions}
                                clearable
                                onValueChange={setSelectedCustomerFilter}
                                placeholder="Cari rumah sakit..."
                                emptyText="Rumah sakit tidak ditemukan."
                                className="py-2 text-sm"
                            />
                        </div>

                        <div>
                            <label htmlFor="filter-month" className="mb-1 block text-xs font-semibold text-muted">
                                Bulan Periode
                            </label>
                            <Combobox
                                id="filter-month"
                                value={selectedMonthFilter}
                                options={PERIOD_MONTH_OPTIONS}
                                clearable
                                onValueChange={setSelectedMonthFilter}
                                placeholder="Cari bulan periode..."
                                emptyText="Bulan tidak ditemukan."
                                className="py-2 text-sm"
                            />
                        </div>

                        <div>
                            <label htmlFor="filter-year" className="mb-1 block text-xs font-semibold text-muted">
                                Tahun Kontrak
                            </label>
                            <Combobox
                                id="filter-year"
                                value={selectedYearFilter}
                                options={yearFilterOptions}
                                clearable
                                onValueChange={setSelectedYearFilter}
                                placeholder="Cari tahun..."
                                emptyText="Tahun tidak ditemukan."
                                className="py-2 text-sm"
                            />
                        </div>
                    </div>

                    {(selectedCustomerFilter !== '' || selectedMonthFilter !== '' || selectedYearFilter !== '') && (
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2.5 text-xs">
                            <span className="text-muted">
                                {`Menampilkan ${visiblePeriods.length} periode harga yang sesuai filter.`}
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    setSelectedCustomerFilter('');
                                    setSelectedMonthFilter('');
                                    setSelectedYearFilter('');
                                }}
                            >
                                Atur Ulang Filter
                            </Button>
                        </div>
                    )}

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
                        Belum ada periode kontrak yang cocok dengan filter ini. Atur ulang filter atau pilih rumah sakit lalu klik tombol buat periode pada kartu rumah sakit.
                    </div>
                )}

                {/* Daftar Terkelompok: 1 Accordion per Rumah Sakit -> Rincian Bulanan */}
                <div className="space-y-3">
                    {groupedHospitalPeriods.map((group, groupIndex) => {
                        const shouldOpenDefault =
                            selectedCustomerFilter !== '' ||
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
                                                <span className="truncate text-sm font-bold text-ink">{group.title}</span>
                                                {group.notaCode && <Badge variant="info">{group.notaCode}</Badge>}
                                                <Badge variant="neutral">{`${group.periods.length} periode`}</Badge>
                                            </div>
                                            <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted">
                                                {group.displayPublished ? (() => {
                                                    const groupStatus = getPeriodLifecycleStatus(group.displayPublished, todayIso);
                                                    return (
                                                        <span className={`font-medium ${groupStatus.textClass}`}>
                                                            {`${groupStatus.label}: ${formatCompactDate(group.displayPublished.starts_on)} – ${formatCompactDate(group.displayPublished.ends_on)}`}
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
                                                const isHospitalCard = group.customerId !== null;
                                                const targetCustomerId =
                                                    isHospitalCard ? String(group.customerId) : '';
                                                if (group.latestPublished) {
                                                    openDraft(
                                                        group.latestPublished,
                                                        false,
                                                        targetCustomerId,
                                                        undefined,
                                                        isHospitalCard,
                                                    );
                                                } else {
                                                    setSelectedCustomerFilter(
                                                        isHospitalCard ? targetCustomerId : 'global',
                                                    );
                                                    openDraft(
                                                        undefined,
                                                        false,
                                                        targetCustomerId,
                                                        undefined,
                                                        isHospitalCard,
                                                    );
                                                }
                                            }}
                                        >
                                            <Icon name="plus" className="h-3.5 w-3.5" />
                                            <span>{group.latestPublished ? 'Buat Periode Baru' : 'Buat Periode Kontrak'}</span>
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
                                                                    {`Masa berlaku harga: ${formatCompactDate(period.starts_on)} – ${formatCompactDate(period.ends_on)}`}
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
                                                                        onClick={() =>
                                                                            openDraft(
                                                                                period,
                                                                                true,
                                                                                undefined,
                                                                                undefined,
                                                                                period.customer_id !== null,
                                                                            )
                                                                        }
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

            {/* Dialog Konfirmasi Rentang Acuan Masuk Saat Draf Kotor */}
            <Dialog
                open={pendingIncomingRef !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingIncomingRef(null);
                    }
                }}
            >
                <DialogContent className="max-w-lg">
                    {pendingIncomingRef && (
                        <>
                            <DialogTitle>Draf Memiliki Perubahan Belum Disimpan</DialogTitle>
                            <DialogDescription className="mt-1">
                                {`Rentang acuan baru ${formatRangeLabel(pendingIncomingRef.start, pendingIncomingRef.end)}${pendingIncomingRef.focusIngredientName ? ` (fokus ${pendingIncomingRef.focusIngredientName})` : ''} dikirim dari Harga Beli, sementara draf aktif sudah diubah. Pilih cara menerapkannya.`}
                            </DialogDescription>
                            <div className="mt-5 flex flex-wrap justify-end gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="outline" autoFocus>
                                        Batal
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => {
                                        const incoming = pendingIncomingRef;
                                        setPendingIncomingRef(null);
                                        openDraft(latestPublished ?? undefined, false, undefined, {
                                            start: incoming.start,
                                            end: incoming.end,
                                            focusIngredientId: incoming.focusIngredientId,
                                            promptScope: incoming.focusIngredientName
                                                ? `Rentang acuan ${formatRangeLabel(incoming.start, incoming.end)} dan fokus ${incoming.focusIngredientName} dibawa ke draf baru. Pilih rumah sakit dan masa berlaku kontrak sebelum menyimpan.`
                                                : `Rentang acuan ${formatRangeLabel(incoming.start, incoming.end)} dibawa ke draf baru. Pilih rumah sakit dan masa berlaku kontrak sebelum menyimpan.`,
                                        });
                                    }}
                                >
                                    Buka draf baru
                                </Button>
                                <Button
                                    type="button"
                                    variant="primary"
                                    onClick={() => {
                                        const incoming = pendingIncomingRef;
                                        setPendingIncomingRef(null);
                                        applyManualReferenceRange(incoming.start, incoming.end);
                                        if (incoming.focusIngredientId) {
                                            setExpandedSimId(incoming.focusIngredientId);
                                            setPendingFocusIngredientId(incoming.focusIngredientId);
                                        }
                                        setScopePromptBanner(
                                            incoming.focusIngredientName
                                                ? `Rentang acuan diperbarui ke ${formatRangeLabel(incoming.start, incoming.end)} (fokus ${incoming.focusIngredientName}) tanpa mengubah harga di draf aktif.`
                                                : `Rentang acuan diperbarui ke ${formatRangeLabel(incoming.start, incoming.end)} tanpa mengubah harga di draf aktif.`,
                                        );
                                    }}
                                >
                                    Pakai di draf aktif
                                </Button>
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>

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
                                Periksa sumber kontrak, masa berlaku harga, perubahan harga, dan barang tanpa harga sebelum mengunci periode ini.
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
                                    <dt className="text-muted">Masa Berlaku Harga</dt>
                                    <dd className="mt-1 font-semibold text-ink tabular-nums">
                                        {`${formatCompactDate(publishSummary.period.starts_on)} – ${formatCompactDate(publishSummary.period.ends_on)}`}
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
                                        {`Periode ini bentrok dengan periode terbit ${formatCompactDate(publishSummary.overlap.starts_on)} – ${formatCompactDate(publishSummary.overlap.ends_on)} pada cakupan yang sama. Edit tanggal draf terlebih dahulu.`}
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
