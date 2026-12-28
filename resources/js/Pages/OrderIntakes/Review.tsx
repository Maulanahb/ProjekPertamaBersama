import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import ItemNote from '@/Components/Forms/ItemNote';
import AdminFlowTabs from '@/Components/Navigation/AdminFlowTabs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox from '@/Components/Ui/Combobox';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getOrderIntakeStatus } from '@/lib/statuses';
import {
    formatCompactDate,
    formatCompactDateTime,
    formatPeriodMonth,
    formatPurposeCode,
    formatRupiah,
    parseLocaleDecimal,
    parseRupiahInput,
} from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';
import type { CatalogSkuOption, MatchedIntakeItem } from '@/types/ptmas';

interface PricePeriodMeta {
    id: number;
    starts_on: string;
    ends_on: string;
    scope: 'customer' | 'global';
}

interface ReviewDraftMeta {
    external_po_number: string | null;
    nota_category: string | null;
    delivery_date: string | null;
    corrected_order_date: string | null;
    order_date_correction_reason: string | null;
    notes: string | null;
}

interface IntakeDetail {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    customer_nota_code?: string | null;
    customer_nota_categories?: string[];
    nota_category?: string | null;
    source_type: string;
    parser_engine?: string | null;
    po_number: string;
    external_po_number?: string | null;
    document_order_date?: string | null;
    input_date?: string | null;
    order_date: string;
    order_date_correction?: {
        corrected_from: string | null;
        reason: string | null;
        corrected_at: string;
    } | null;
    delivery_date: string;
    original_filename?: string | null;
    mime_type?: string | null;
    has_file: boolean;
    file_url?: string | null;
    is_duplicate: boolean;
    previous_url: string | null;
    raw_text?: string | null;
    status: string;
    review_version: number;
    has_review_draft: boolean;
    review_draft?: ReviewDraftMeta | null;
    uploader_name: string;
    uploaded_at?: string | null;
    reviewer_name?: string | null;
    reviewed_at?: string | null;
    approver_name?: string | null;
    approved_at?: string | null;
    supply_order_id?: number | null;
    order_number?: string | null;
    nota_number?: string | null;
    split_orders?: {
        id: number;
        order_number: string;
        nota_number: string | null;
        nota_category: string | null;
        status: string;
        total_sell_amount: number;
    }[];
    warnings: string[];
    notes?: string | null;
    approved_price_period?: PricePeriodMeta | null;
}

interface Props {
    geminiEnabled: boolean;
    periodPricing: boolean;
    backUrl?: string;
    intake: IntakeDetail;
    matchedItems: MatchedIntakeItem[];
    catalog: CatalogSkuOption[];
}

const ALLOWED_QUEUE_STATUSES = new Set(['all', 'needs_review', 'approved', 'rejected']);
const ALLOWED_QUEUE_SORTS = new Set(['latest', 'delivery_date', 'customer', 'status']);
const ALLOWED_QUEUE_DIRS = new Set(['asc', 'desc']);

function parseSafeQueueUrl(rawBackUrl?: string): {
    backHref: string;
    querySuffix: string;
    queryParams: Record<string, string>;
} {
    const fallback = { backHref: '/order-intakes', querySuffix: '', queryParams: {} };
    if (!rawBackUrl) {
        return fallback;
    }

    try {
        const origin = typeof window !== 'undefined' ? window.location.origin : 'http://localhost';
        const parsed = new URL(rawBackUrl, origin);
        if (parsed.origin !== origin || parsed.pathname !== '/order-intakes') {
            return fallback;
        }

        const clean = new URLSearchParams();
        const status = parsed.searchParams.get('status');
        if (status && ALLOWED_QUEUE_STATUSES.has(status)) {
            clean.set('status', status);
        }
        const overdue = parsed.searchParams.get('overdue');
        if (overdue === '1' || overdue === 'true') {
            clean.set('overdue', '1');
        }
        const search = parsed.searchParams.get('search')?.trim();
        if (search) {
            clean.set('search', search.slice(0, 120));
        }
        const customerId = parsed.searchParams.get('customer_id')?.trim();
        if (customerId && /^\d+$/.test(customerId) && Number(customerId) > 0) {
            clean.set('customer_id', customerId);
        }
        const rawSort = parsed.searchParams.get('sort');
        const sort = rawSort && ALLOWED_QUEUE_SORTS.has(rawSort) ? rawSort : null;
        const rawDir = parsed.searchParams.get('dir')?.toLowerCase() ?? null;
        const dir = rawDir && ALLOWED_QUEUE_DIRS.has(rawDir) ? rawDir : null;
        const defaultDir = (sort ?? 'latest') === 'customer' ? 'asc' : 'desc';
        if (sort && (sort !== 'latest' || (dir && dir !== 'desc'))) {
            clean.set('sort', sort);
        }
        if (dir && (dir !== defaultDir || clean.has('sort'))) {
            clean.set('dir', dir);
        }
        const page = parsed.searchParams.get('page')?.trim();
        if (page && /^\d+$/.test(page) && Number(page) > 1) {
            clean.set('page', String(Number(page)));
        }
        if (parsed.searchParams.get('view') === 'all') {
            clean.set('view', 'all');
        }

        const qs = clean.toString();
        return {
            backHref: qs ? `/order-intakes?${qs}` : '/order-intakes',
            querySuffix: qs ? `?${qs}` : '',
            queryParams: Object.fromEntries(clean),
        };
    } catch {
        return fallback;
    }
}

interface EditableRow {
    raw_name: string;
    matched_name?: string | null;
    ingredient_id: number | null;
    unit: string;
    quantity: string;
    po_unit_price: number | null;
    unit_sell_price: string;
    manual_price?: string;
    save_to_contract: boolean;
    price_discrepancy: boolean;
    nota_category: string;
    notes: string;
    candidates: MatchedIntakeItem['candidates'];
}

type IssueCode = 'unmapped' | 'clarification' | 'unit' | 'price' | 'qty' | 'discrepancy';
type IssueFilter = 'all' | 'issues' | IssueCode;

interface RowIssue {
    code: IssueCode;
    label: string;
}

const CLARIFICATION_TAG = '[Perlu klarifikasi RS]';

function hasClarificationMark(notes: string): boolean {
    return notes.toLowerCase().includes('perlu klarifikasi');
}

function toggleClarificationText(notes: string): string {
    if (hasClarificationMark(notes)) {
        return notes
            .replace(/\[Perlu klarifikasi RS\]\s*/gi, '')
            .replace(/perlu klarifikasi rs:?\s*/gi, '')
            .trim();
    }
    return notes.trim() ? `${CLARIFICATION_TAG} ${notes.trim()}` : CLARIFICATION_TAG;
}

function serializeEditableDraft(state: {
    poNumber: string;
    notaCategory: string;
    correctingDate: boolean;
    correctedOrderDate: string;
    correctionReason: string;
    deliveryDate: string;
    notes: string;
    rows: EditableRow[];
}): string {
    return JSON.stringify({
        poNumber: state.poNumber.trim(),
        notaCategory: state.notaCategory.trim(),
        correctingDate: state.correctingDate,
        correctedOrderDate: state.correctedOrderDate,
        correctionReason: state.correctionReason.trim(),
        deliveryDate: state.deliveryDate,
        notes: state.notes,
        rows: state.rows.map((row) => ({
            raw_name: row.raw_name,
            ingredient_id: row.ingredient_id,
            unit: row.unit,
            quantity: row.quantity,
            po_unit_price: row.po_unit_price,
            manual_price: row.manual_price || null,
            save_to_contract: row.save_to_contract,
            nota_category: row.nota_category,
            notes: row.notes,
        })),
    });
}

function parseDraftQuantity(raw: string): number | null {
    const trimmed = raw.trim();
    if (trimmed === '') return null;
    const parsed = parseLocaleDecimal(trimmed);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

export default function OrderIntakeReview({
    intake,
    matchedItems,
    catalog: originalCatalog,
    periodPricing,
    geminiEnabled,
    backUrl,
}: Props) {
    const { backHref, querySuffix, queryParams } = useMemo(
        () => parseSafeQueueUrl(backUrl),
        [backUrl],
    );
    const baseOrderDate = intake.order_date;
    const originalOrderDate = intake.document_order_date || baseOrderDate;
    const initialDraft = intake.status === 'needs_review' ? intake.review_draft ?? null : null;
    const initialCorrectingDate = Boolean(
        initialDraft &&
            ((initialDraft.corrected_order_date && initialDraft.corrected_order_date !== baseOrderDate) ||
                initialDraft.order_date_correction_reason),
    );
    const [loadedVersion, setLoadedVersion] = useState<number>(intake.review_version ?? 1);
    const [conflictMessage, setConflictMessage] = useState<string | null>(null);
    const [savingDraft, setSavingDraft] = useState(false);
    const [draftSavedNotice, setDraftSavedNotice] = useState<string | null>(null);

    const [correctingDate, setCorrectingDate] = useState(initialCorrectingDate);
    const [correctedOrderDate, setCorrectedOrderDate] = useState(
        initialDraft?.corrected_order_date || baseOrderDate,
    );
    const [correctionReason, setCorrectionReason] = useState(
        initialDraft?.order_date_correction_reason ?? '',
    );
    const isDateCorrectionActive =
        intake.status === 'needs_review' &&
        correctingDate &&
        correctedOrderDate !== '' &&
        correctedOrderDate !== baseOrderDate;
    const orderDate = correctingDate && correctedOrderDate ? correctedOrderDate : baseOrderDate;

    const [sourceOpen, setSourceOpen] = useState(true);
    const [priceList, setPriceList] = useState<Record<number, { price: number; unit: string }>>({});
    const lastPriceDate = useRef(orderDate);
    const [priceLoading, setPriceLoading] = useState(false);
    const [pricePeriodMeta, setPricePeriodMeta] = useState<PricePeriodMeta | null>(
        intake.approved_price_period ?? null,
    );
    const [fallback, setFallback] = useState<{ source: string; label: string } | null>(null);
    const [priceError, setPriceError] = useState('');

    const catalog = useMemo(
        () =>
            periodPricing
                ? originalCatalog.map((item) => ({
                      ...item,
                      contract_price: priceList[item.id]?.price ?? 0,
                  }))
                : originalCatalog,
        [periodPricing, originalCatalog, priceList],
    );

    const { errors, app, auth } = usePage().props;
    const isLocked = intake.status !== 'needs_review';
    const canPublishPricePeriod = Boolean(auth.permissions['ptmas.prices.publish']);
    const canAccessWarehouse = Boolean(auth.permissions['warehouse.access']);
    const canSaveToCurrentMonthContract =
        canPublishPricePeriod &&
        !isLocked &&
        periodPricing &&
        !fallback &&
        pricePeriodMeta?.scope === 'customer' &&
        Boolean(orderDate) &&
        orderDate.slice(0, 7) === (app.operationalPeriod ?? '');
    const hasApprovedOrder = intake.status === 'approved' && !!intake.order_number;
    const status = getOrderIntakeStatus(intake.status);
    const [poNumber, setPoNumber] = useState(
        initialDraft
            ? initialDraft.external_po_number || intake.external_po_number || intake.po_number
            : intake.external_po_number || intake.po_number,
    );
    const [notaCategory, setNotaCategory] = useState(
        initialDraft ? initialDraft.nota_category ?? '' : intake.nota_category ?? '',
    );
    const [deliveryDate, setDeliveryDate] = useState(
        initialDraft ? initialDraft.delivery_date ?? '' : intake.delivery_date,
    );
    const [notes, setNotes] = useState(
        initialDraft ? initialDraft.notes ?? '' : intake.notes ?? '',
    );
    const [submitting, setSubmitting] = useState(false);

    const rowElementRefs = useRef<Array<HTMLTableSectionElement | null>>([]);
    const rowNameInputRefs = useRef<Array<HTMLInputElement | null>>([]);
    const manualTableHeadingRef = useRef<HTMLHeadingElement>(null);
    const conflictBannerRef = useRef<HTMLDivElement>(null);
    const clearDraftRef = useRef<() => void>(() => {});

    const skuOptions = useMemo(
        () => [
            { value: '', label: 'Pilih barang katalog' },
            ...catalog.map((sku) => {
                const price = periodPricing ? priceList[sku.id]?.price : sku.contract_price;
                return {
                    value: String(sku.id),
                    label: `${sku.name} (${sku.unit})`,
                    description: price == null ? undefined : formatRupiah(price),
                    keywords: `${sku.name}|${sku.category ?? ''}`,
                };
            }),
        ],
        [catalog, periodPricing, priceList],
    );

    const catalogById = useMemo(() => {
        const map = new Map<number, CatalogSkuOption>();
        for (const item of catalog) {
            map.set(item.id, item);
        }
        return map;
    }, [catalog]);

    const gemini = useForm({ raw_text: '' });
    const toRow = (m: MatchedIntakeItem): EditableRow => ({
        raw_name: m.raw_name,
        matched_name: m.matched_name,
        ingredient_id: m.match_status === 'fuzzy' ? null : m.ingredient_id,
        unit: m.unit,
        quantity: m.quantity > 0 ? String(m.quantity) : '',
        po_unit_price: m.po_unit_price,
        manual_price: String(m.manual_price ?? ''),
        save_to_contract: Boolean(m.save_to_contract),
        unit_sell_price: periodPricing ? String(m.manual_price ?? '') : String(m.contract_price || 0),
        price_discrepancy: m.price_discrepancy,
        nota_category: m.nota_category ?? '',
        notes: m.notes ?? '',
        candidates: m.candidates,
    });
    const [rows, setRows] = useState<EditableRow[]>(() => matchedItems.map(toRow));

    const serverVersionMismatch = (intake.review_version ?? 1) !== loadedVersion;
    const activeConflictMessage =
        conflictMessage ||
        errors.review_version ||
        (serverVersionMismatch
            ? `Draf tinjauan telah diperbarui di server ke v${intake.review_version}${intake.reviewer_name ? ` oleh ${intake.reviewer_name}` : ''}. Koreksi lokal Anda tetap dipertahankan; muat ulang data terbaru sebelum menyimpan atau menyetujui.`
            : null);
    const hasVersionConflict = Boolean(activeConflictMessage);

    useEffect(() => {
        if (activeConflictMessage) {
            conflictBannerRef.current?.focus();
        }
    }, [activeConflictMessage]);

    const missingCorrectionReason = isDateCorrectionActive && !correctionReason.trim();
    const busyReason = gemini.processing
        ? 'Gemini sedang membaca pesan.'
        : savingDraft
          ? 'Draf tinjauan sedang disimpan.'
          : submitting
            ? 'Pesanan sedang diproses.'
            : '';
    const conflictReason = hasVersionConflict
        ? 'Versi tinjauan berubah di server. Muat ulang data terbaru terlebih dahulu.'
        : '';
    const draftReason = busyReason || conflictReason;
    const messageReason =
        busyReason ||
        conflictReason ||
        (!geminiEnabled
            ? 'Gemini belum dikonfigurasi. Gunakan Tambah Baris.'
            : !gemini.data.raw_text.trim()
              ? 'Tempel pesan WhatsApp terlebih dahulu.'
              : '');
    const ingredientReason =
        busyReason ||
        (priceLoading
            ? 'Memuat harga periode baru...'
            : missingCorrectionReason
              ? 'Isi alasan koreksi tanggal acuan harga terlebih dahulu.'
              : !orderDate
                ? 'Isi tanggal acuan harga terlebih dahulu.'
                : priceError ||
                  (fallback
                      ? 'Terbitkan periode harga untuk tanggal acuan ini sebelum menambah bahan baku.'
                      : ''));
    const approvalReason =
        busyReason ||
        conflictReason ||
        (priceLoading
            ? 'Memuat harga periode sesuai tanggal acuan...'
            : missingCorrectionReason
              ? 'Isi alasan koreksi tanggal acuan harga.'
              : !rows.length
                ? 'Tambahkan minimal satu baris barang.'
                : !orderDate
                  ? 'Isi tanggal acuan harga terlebih dahulu.'
                  : rows.some((row) => !row.ingredient_id)
                    ? 'Cocokkan semua barang dengan katalog.'
                    : periodPricing && (priceError || !pricePeriodMeta || rows.some((row) => row.ingredient_id && !priceList[row.ingredient_id] && !(parseRupiahInput(row.manual_price) > 0)))
                      ? priceError || 'Isi harga jual yang kosong untuk PO ini.'
                      : '');

    const readMessage = (event: FormEvent) => {
        event.preventDefault();
        if (messageReason) return;
        gemini.transform((data) => ({
            ...data,
            review_version: loadedVersion,
        }));
        gemini.post(`/order-intakes/${intake.id}/gemini${querySuffix}`, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const result = props as unknown as Props;
                setLoadedVersion(result.intake.review_version ?? loadedVersion + 1);
                setConflictMessage(null);
                setRows((previous) => [...previous, ...result.matchedItems.map(toRow)]);
                setPoNumber((current) =>
                    !current || current === intake.po_number
                        ? result.intake.external_po_number || result.intake.po_number
                        : current,
                );
            },
            onError: (errs) => {
                if (errs.review_version) {
                    setConflictMessage(errs.review_version);
                }
            },
        });
    };

    const continueManualInput = () => {
        if (rows.length === 0) {
            addEmptyRow();
            setTimeout(() => {
                rowNameInputRefs.current[0]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                rowNameInputRefs.current[0]?.focus();
            }, 0);
            return;
        }
        manualTableHeadingRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        rowNameInputRefs.current[0]?.focus();
    };

    useEffect(() => {
        if (isLocked || !periodPricing) return;
        if (lastPriceDate.current !== orderDate) {
            lastPriceDate.current = orderDate;
            setRows(previous => previous.map(row => ({ ...row, manual_price: '', unit_sell_price: '' })));
        }
        if (!orderDate) {
            setPriceList({});
            setPricePeriodMeta(null);
            setFallback(null);
            setPriceLoading(false);
            return;
        }
        const controller = new AbortController();
        setPriceLoading(true);
        setPriceList({});
        setPricePeriodMeta(null);
        setFallback(null);
        setPriceError('');
        fetch(
            '/admin/price-periods/lookup?date=' +
                encodeURIComponent(orderDate) +
                '&customer_id=' +
                intake.customer_id,
            {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            },
        )
            .then(async (response) => {
                if (response.status === 422 && !controller.signal.aborted) {
                    setFallback(null);
                    setPriceList({});
                    setPricePeriodMeta(null);
                    setPriceError(
                        'Belum ada periode untuk tanggal ini. Terbitkan daftar di menu Harga Jual sebelum menyetujui PO.',
                    );
                    setRows((previous) =>
                        previous.map((row) => ({
                            ...row,
                            unit_sell_price: '',
                            price_discrepancy: false,
                        })),
                    );
                    return;
                }
                if (!response.ok) throw new Error();
                const { id, prices, fallback: source, startsOn, endsOn, scope } = await response.json();
                if (controller.signal.aborted) return;
                setPriceError('');
                setPricePeriodMeta(
                    startsOn && endsOn
                        ? {
                              id: Number(id ?? 0),
                              starts_on: String(startsOn),
                              ends_on: String(endsOn),
                              scope: scope === 'customer' ? 'customer' : 'global',
                          }
                        : null,
                );
                setFallback(
                    source
                        ? {
                              source,
                              label: `harga periode ${formatCompactDate(startsOn)} sampai ${formatCompactDate(endsOn)}`,
                          }
                        : null,
                );
                setPriceList(prices);
                setRows((previous) =>
                    previous.map((row) => {
                        const price = row.ingredient_id ? prices[row.ingredient_id]?.price : undefined;
                        return {
                            ...row,
                            manual_price: price === undefined ? row.manual_price : '',
                            unit_sell_price: String(price ?? row.manual_price ?? ''),
                            price_discrepancy:
                                price !== undefined &&
                                row.po_unit_price !== null &&
                                Math.abs(row.po_unit_price - price) > 1,
                        };
                    }),
                );
            })
            .catch(() => {
                if (!controller.signal.aborted)
                    setPriceError('Harga tidak dapat dimuat. Periksa periode terbit dan koneksi.');
            })
            .finally(() => {
                if (!controller.signal.aborted) setPriceLoading(false);
            });
        return () => controller.abort();
    }, [orderDate, periodPricing, isLocked, intake.customer_id, matchedItems.length]);

    const handleSelectSku = (index: number, skuIdRaw: string) => {
        const skuId = skuIdRaw ? Number(skuIdRaw) : null;
        const sku = skuId ? catalogById.get(skuId) : undefined;
        setRows((prev) =>
            prev.map((row, i) => {
                if (i !== index) return row;
                const newPrice = sku ? sku.contract_price : Number(row.unit_sell_price || 0);
                const discrepancy =
                    row.po_unit_price !== null && newPrice > 0 && Math.abs(row.po_unit_price - newPrice) > 1;
                return {
                    ...row,
                    ingredient_id: skuId,
                    manual_price: '',
                    save_to_contract: false,
                    unit: row.unit || sku?.unit || '',
                    unit_sell_price: periodPricing && (!sku || !priceList[sku.id]) ? '' : String(newPrice),
                    price_discrepancy: discrepancy,
                };
            }),
        );
    };

    const updateRow = <K extends keyof EditableRow>(index: number, key: K, value: EditableRow[K]) => {
        setRows((prev) =>
            prev.map((row, i) =>
                i === index
                    ? { ...row, [key]: value, candidates: key === 'raw_name' ? [] : row.candidates }
                    : row,
            ),
        );
    };

    const addEmptyRow = () => {
        setRows((prev) => [
            ...prev,
            {
                raw_name: '',
                ingredient_id: null,
                unit: '',
                quantity: '',
                po_unit_price: null,
                unit_sell_price: '0',
                manual_price: '',
                save_to_contract: false,
                price_discrepancy: false,
                nota_category: '',
                notes: '',
                candidates: [],
            },
        ]);
    };

    const removeRow = (index: number) => {
        setRows((prev) => prev.filter((_, i) => i !== index));
    };

    const totalEstimate = useMemo(
        () =>
            rows.reduce((sum, r) => {
                const qty = parseLocaleDecimal(r.quantity);
                const price = parseRupiahInput(r.unit_sell_price);
                return sum + Math.round(qty * price * 100) / 100;
            }, 0),
        [rows],
    );

    const discrepancyCount = useMemo(() => rows.filter((r) => r.price_discrepancy).length, [rows]);

    const categoryPresets = useMemo(
        () => Array.from(new Set(['Pasien', 'Dokter', 'Karyawan', ...(intake.customer_nota_categories ?? [])])),
        [intake.customer_nota_categories],
    );

    const splitPreviewGroups = useMemo(() => {
        const groups = new Map<
            string,
            { categoryLabel: string; itemsCount: number; total: number; incomplete: boolean }
        >();
        for (const row of rows) {
            const eff = row.nota_category.trim() || notaCategory.trim();
            const key = eff ? `category:${eff.toLowerCase()}` : 'null:';
            const existing = groups.get(key) ?? {
                categoryLabel: eff || 'Umum',
                itemsCount: 0,
                total: 0,
                incomplete: false,
            };
            const qty = parseLocaleDecimal(row.quantity);
            const price = parseRupiahInput(row.unit_sell_price);
            existing.itemsCount += 1;
            if (!row.ingredient_id || !Number.isFinite(price) || price <= 0 || qty <= 0) {
                existing.incomplete = true;
            } else {
                existing.total += Math.round(qty * price * 100) / 100;
            }
            groups.set(key, existing);
        }
        return Array.from(groups.values());
    }, [rows, notaCategory]);

    const handleReloadLatest = () => {
        clearDraftRef.current();
        router.get(
            `/order-intakes/${intake.id}/review`,
            queryParams,
            {
                preserveState: false,
                preserveScroll: false,
                replace: true,
            },
        );
    };

    const handleSaveDraft = () => {
        if (isLocked || draftReason) return;
        const snapshotAtSubmit = serializeEditableDraft({
            poNumber,
            notaCategory,
            correctingDate,
            correctedOrderDate,
            correctionReason,
            deliveryDate,
            notes,
            rows,
        });
        setSavingDraft(true);
        setDraftSavedNotice(null);
        router.post(
            `/order-intakes/${intake.id}/draft${querySuffix}`,
            {
                review_version: loadedVersion,
                external_po_number:
                    poNumber.trim() === intake.po_number &&
                    !intake.external_po_number &&
                    !intake.review_draft?.external_po_number
                        ? null
                        : poNumber.trim() || null,
                nota_category: notaCategory.trim() || null,
                delivery_date: deliveryDate || null,
                corrected_order_date: correctingDate && correctedOrderDate ? correctedOrderDate : null,
                order_date_correction_reason:
                    correctingDate && correctionReason.trim() ? correctionReason.trim() : null,
                notes: notes.trim() || null,
                items: rows.map((r) => ({
                    raw_name: r.raw_name.trim(),
                    ingredient_id: r.ingredient_id,
                    unit: r.unit.trim(),
                    quantity: parseDraftQuantity(r.quantity),
                    po_unit_price: r.po_unit_price,
                    manual_price: parseRupiahInput(r.manual_price) > 0 ? parseRupiahInput(r.manual_price) : null,
                    save_to_contract: Boolean(r.save_to_contract && canSaveToCurrentMonthContract),
                    nota_category: r.nota_category.trim() || null,
                    notes: r.notes.trim() || null,
                })),
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error) {
                        clearDraftRef.current();
                    }
                    const nextIntake = (page.props as unknown as Props).intake;
                    const nextVersion = nextIntake?.review_version ?? loadedVersion + 1;
                    setLoadedVersion(nextVersion);
                    setConflictMessage(null);
                    setSavedSnapshot(snapshotAtSubmit);
                    setDraftSavedNotice(
                        `Draf tinjauan tersimpan (v${nextVersion}). PO belum disetujui dan stok belum berubah.`,
                    );
                },
                onError: (errs) => {
                    if (errs.review_version) {
                        setConflictMessage(errs.review_version);
                    }
                },
                onFinish: () => setSavingDraft(false),
            },
        );
    };

    const handleApprove = (e: FormEvent) => {
        e.preventDefault();
        if (isLocked || approvalReason) return;
        setSubmitting(true);
        router.post(
            `/order-intakes/${intake.id}/approve`,
            {
                review_version: loadedVersion,
                external_po_number:
                    poNumber.trim() === intake.po_number &&
                    !intake.external_po_number &&
                    !intake.review_draft?.external_po_number
                        ? null
                        : poNumber.trim() || null,
                nota_category: notaCategory || null,
                order_date: baseOrderDate || null,
                corrected_order_date: isDateCorrectionActive ? correctedOrderDate : null,
                order_date_correction_reason: isDateCorrectionActive ? correctionReason.trim() : null,
                confirmed_price_source: fallback?.source ?? null,
                delivery_date: deliveryDate,
                notes: notes || null,
                items: rows.map((r) => ({
                    raw_name: r.raw_name.trim() || (r.ingredient_id && catalogById.get(r.ingredient_id)?.name) || '',
                    ingredient_id: r.ingredient_id,
                    unit: r.unit,
                    quantity: parseLocaleDecimal(r.quantity),
                    po_unit_price: r.po_unit_price,
                    manual_price: parseRupiahInput(r.manual_price) > 0 ? parseRupiahInput(r.manual_price) : null,
                    save_to_contract: Boolean(r.save_to_contract && canSaveToCurrentMonthContract),
                    unit_sell_price: parseRupiahInput(r.unit_sell_price),
                    nota_category: r.nota_category.trim() || null,
                    notes: r.notes || null,
                })),
                next_step: canAccessWarehouse ? 'shopping' : 'order',
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error) {
                        clearDraftRef.current();
                    }
                },
                onError: (errs) => {
                    if (errs.review_version) {
                        setConflictMessage(errs.review_version);
                    }
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleReject = () => {
        if (isLocked || busyReason || conflictReason) return;
        setSubmitting(true);
        router.post(
            `/order-intakes/${intake.id}/reject${querySuffix}`,
            {
                review_version: loadedVersion,
                notes: notes || 'Ditolak pada layar review split-screen',
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error) {
                        clearDraftRef.current();
                    }
                },
                onError: (errs) => {
                    if (errs.review_version) {
                        setConflictMessage(errs.review_version);
                    }
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const [editing, setEditing] = useState<number | null>(null);
    const [issueFilter, setIssueFilter] = useState<IssueFilter>('all');
    const ingredient = useForm({
        name: '',
        category: '',
        unit: '',
        selling_price: '',
        order_date: '',
        corrected_order_date: '',
    });

    const rowIssues = useMemo<Array<RowIssue[]>>(() => {
        return rows.map((row) => {
            const list: RowIssue[] = [];
            const needsClarification = hasClarificationMark(row.notes);
            if (needsClarification) {
                list.push({ code: 'clarification', label: 'Perlu klarifikasi RS' });
            }
            if (!row.ingredient_id) {
                list.push({
                    code: 'unmapped',
                    label: row.candidates.length > 1 ? 'Belum terpetakan (kandidat ganda)' : 'Belum terpetakan',
                });
            } else {
                const sku = catalogById.get(row.ingredient_id);
                if (!sku || !row.unit || sku.unit.toLowerCase() !== row.unit.trim().toLowerCase()) {
                    list.push({ code: 'unit', label: `Periksa satuan${sku ? ` (katalog: ${sku.unit})` : ''}` });
                }
                if (periodPricing ? !priceList[row.ingredient_id] && !(parseRupiahInput(row.manual_price) > 0) : !sku?.contract_price) {
                    list.push({ code: 'price', label: 'Harga belum tersedia' });
                }
            }
            if (!(parseLocaleDecimal(row.quantity) > 0)) {
                list.push({ code: 'qty', label: 'Periksa jumlah' });
            }
            if (row.price_discrepancy) {
                list.push({ code: 'discrepancy', label: 'Harga PO berbeda' });
            }
            return list;
        });
    }, [rows, catalogById, periodPricing, priceList]);

    const issueSummary = useMemo(() => {
        const counts: Record<IssueCode, number> = {
            unmapped: 0,
            clarification: 0,
            unit: 0,
            price: 0,
            qty: 0,
            discrepancy: 0,
        };
        let rowsWithIssues = 0;
        let firstIssueIndex = -1;

        rowIssues.forEach((list, idx) => {
            if (list.length > 0) {
                rowsWithIssues += 1;
                if (firstIssueIndex === -1) {
                    firstIssueIndex = idx;
                }
                for (const item of list) {
                    counts[item.code] += 1;
                }
            }
        });

        return { counts, rowsWithIssues, firstIssueIndex };
    }, [rowIssues]);

    const jumpToFirstIssue = (targetCode?: IssueCode) => {
        const targetIdx = rowIssues.findIndex((list) =>
            targetCode ? list.some((it) => it.code === targetCode) : list.length > 0,
        );
        if (targetIdx === -1) {
            return;
        }
        if (issueFilter !== 'all' && issueFilter !== 'issues' && issueFilter !== targetCode) {
            setIssueFilter('issues');
        }
        setTimeout(() => {
            const tbody = rowElementRefs.current[targetIdx];
            tbody?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const focusTarget =
                tbody?.querySelector<HTMLElement>('button[role="combobox"], input:not([readonly])') ??
                rowNameInputRefs.current[targetIdx];
            focusTarget?.focus();
        }, 0);
    };

    const openIngredient = (idx: number) => {
        const row = rows[idx];
        ingredient.clearErrors();
        ingredient.setData({
            name: row.raw_name,
            category: '',
            unit: row.unit,
            selling_price: row.po_unit_price ? String(row.po_unit_price) : '',
            order_date: orderDate,
            corrected_order_date: isDateCorrectionActive ? correctedOrderDate : '',
        });
        setEditing(idx);
    };

    const saveIngredient = (event: FormEvent) => {
        event.preventDefault();
        if (editing === null || ingredient.processing) return;
        ingredient.post(`/order-intakes/${intake.id}/ingredient${querySuffix}`, {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const sku = (props as unknown as Props).catalog.find(
                    (item) => item.name === ingredient.data.name.trim(),
                );
                if (!sku) return;
                const price = Number(ingredient.data.selling_price);
                if (periodPricing) setPriceList((prev) => ({ ...prev, [sku.id]: { price, unit: sku.unit } }));
                setRows((prev) =>
                    prev.map((row, idx) =>
                        idx !== editing
                            ? row
                            : {
                                  ...row,
                                  ingredient_id: sku.id,
                                  manual_price: '',
                                  raw_name: row.raw_name || sku.name,
                                  unit: sku.unit,
                                  unit_sell_price: String(price),
                                  price_discrepancy:
                                      row.po_unit_price !== null && Math.abs(row.po_unit_price - price) > 1,
                              },
                    ),
                );
                setEditing(null);
            },
        });
    };

    const currentEditableSnapshot = useMemo(
        () =>
            serializeEditableDraft({
                poNumber,
                notaCategory,
                correctingDate,
                correctedOrderDate,
                correctionReason,
                deliveryDate,
                notes,
                rows,
            }),
        [poNumber, notaCategory, correctingDate, correctedOrderDate, correctionReason, deliveryDate, notes, rows],
    );
    const [savedSnapshot, setSavedSnapshot] = useState<string>(() => currentEditableSnapshot);
    const isDirty = !isLocked && currentEditableSnapshot !== savedSnapshot;

    const reviewDraftData = useMemo(
        () => ({
            poNumber,
            notaCategory,
            correctingDate,
            correctedOrderDate,
            correctionReason,
            deliveryDate,
            notes,
            rows,
        }),
        [poNumber, notaCategory, correctingDate, correctedOrderDate, correctionReason, deliveryDate, notes, rows],
    );

    const { clearDraft, notice: draftNotice } = useFormDraft<typeof reviewDraftData>({
        key: `order-intake:review:${intake.id}`,
        data: reviewDraftData,
        dirty: isDirty,
        enabled: !isLocked,
        version: intake.review_version ?? 1,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            if (typeof saved.poNumber === 'string') setPoNumber(saved.poNumber);
            if (typeof saved.notaCategory === 'string') setNotaCategory(saved.notaCategory);
            if (typeof saved.correctingDate === 'boolean') setCorrectingDate(saved.correctingDate);
            if (typeof saved.correctedOrderDate === 'string') setCorrectedOrderDate(saved.correctedOrderDate);
            if (typeof saved.correctionReason === 'string') setCorrectionReason(saved.correctionReason);
            if (typeof saved.deliveryDate === 'string') setDeliveryDate(saved.deliveryDate);
            if (typeof saved.notes === 'string') setNotes(saved.notes);
            if (Array.isArray(saved.rows)) {
                setRows(
                    saved.rows.map((row) => ({
                        ...row,
                        manual_price: typeof row.manual_price === 'string' ? row.manual_price : '',
                        save_to_contract: Boolean(row.save_to_contract),
                    })),
                );
            }
        },
        onDiscard: () => {
            const draft = intake.status === 'needs_review' ? intake.review_draft ?? null : null;
            const nextCorrecting = Boolean(
                draft &&
                    ((draft.corrected_order_date && draft.corrected_order_date !== baseOrderDate) ||
                        draft.order_date_correction_reason),
            );
            const nextPo = draft
                ? draft.external_po_number || intake.external_po_number || intake.po_number
                : intake.external_po_number || intake.po_number;
            const nextCat = draft ? draft.nota_category ?? '' : intake.nota_category ?? '';
            const nextDelivery = draft ? draft.delivery_date ?? '' : intake.delivery_date;
            const nextCorrectedDate = draft?.corrected_order_date || baseOrderDate;
            const nextCorrectionReason = draft?.order_date_correction_reason ?? '';
            const nextNotes = draft ? draft.notes ?? '' : intake.notes ?? '';
            const nextRows = matchedItems.map(toRow);
            setPoNumber(nextPo);
            setNotaCategory(nextCat);
            setCorrectingDate(nextCorrecting);
            setCorrectedOrderDate(nextCorrectedDate);
            setCorrectionReason(nextCorrectionReason);
            setDeliveryDate(nextDelivery);
            setNotes(nextNotes);
            setRows(nextRows);
            setSavedSnapshot(
                serializeEditableDraft({
                    poNumber: nextPo,
                    notaCategory: nextCat,
                    correctingDate: nextCorrecting,
                    correctedOrderDate: nextCorrectedDate,
                    correctionReason: nextCorrectionReason,
                    deliveryDate: nextDelivery,
                    notes: nextNotes,
                    rows: nextRows,
                }),
            );
        },
    });
    clearDraftRef.current = clearDraft;

    const activeSourceMeta = pricePeriodMeta ?? intake.approved_price_period ?? null;

    return (
        <ErpLayout title={`Tinjau PO #${intake.id}`}>
            <PageHeader
                eyebrow={`${intake.po_number} · v${loadedVersion} · ${formatSourceType(intake.source_type)}`}
                title={`Tinjau PO — ${intake.customer_name}`}
                subtitle="Bandingkan dokumen sumber dengan tabel koreksi, simpan draf bila perlu estafet antar-Admin, lalu setujui penerbitan pesanan."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            aria-expanded={sourceOpen}
                            aria-controls={sourceOpen ? 'intake-source-panel' : undefined}
                            onClick={() => setSourceOpen((prev) => !prev)}
                        >
                            <Icon name={sourceOpen ? 'eye-off' : 'eye'} className="h-3.5 w-3.5" />
                            <span>{sourceOpen ? 'Ciutkan Sumber Asli' : 'Tampilkan Sumber Asli'}</span>
                        </Button>
                        <AppLink
                            href={backHref}
                            routeName="order-intakes.index"
                            className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            Kembali ke Antrean PO
                        </AppLink>
                        {canAccessWarehouse && (
                            <AppLink
                                href="/shopping-list"
                                routeName="shopping-list.index"
                                className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            >
                                <span>Lanjut ke Belanja</span>
                                <Icon name="arrow-right" className="h-3.5 w-3.5" />
                            </AppLink>
                        )}
                    </div>
                }
            />

            <AdminFlowTabs />

            {/* Ringkasan Atas: Nominal, Sumber Harga (Kontrak Khusus RS vs Umum), 4 Tanggal, Jejak Petugas & Status Masalah */}
            <div className="mb-4 space-y-3 rounded-xl border border-blue-200 bg-blue-50/70 px-5 py-4 text-blue-950">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p className="text-xs font-semibold text-blue-900">
                            {hasApprovedOrder ? 'Nilai pesanan' : 'Estimasi total kontrak'}
                        </p>
                        <p className="text-2xl font-bold tabular-nums" aria-live="polite">
                            {rows.length && rows.every((row) => parseRupiahInput(row.unit_sell_price) > 0 && parseLocaleDecimal(row.quantity) > 0)
                                ? formatRupiah(totalEstimate)
                                : 'Harga belum lengkap'}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant={status.variant}>{status.label}</Badge>
                        {!isLocked && hasVersionConflict ? (
                            <Badge variant="danger">{`Konflik versi (lokal v${loadedVersion}, server v${intake.review_version})`}</Badge>
                        ) : !isLocked && isDirty ? (
                            <Badge variant="warning">Koreksi belum disimpan</Badge>
                        ) : !isLocked && intake.has_review_draft ? (
                            <Badge variant="info">{`Draf tersimpan · v${loadedVersion}`}</Badge>
                        ) : null}
                        {activeSourceMeta ? (
                            <Badge variant={activeSourceMeta.scope === 'customer' ? 'info' : 'neutral'}>
                                {activeSourceMeta.scope === 'customer'
                                    ? `Kontrak Khusus RS (${formatCompactDate(activeSourceMeta.starts_on)} — ${formatCompactDate(activeSourceMeta.ends_on)})`
                                    : `Harga Umum (${formatCompactDate(activeSourceMeta.starts_on)} — ${formatCompactDate(activeSourceMeta.ends_on)})`}
                            </Badge>
                        ) : (
                            periodPricing &&
                            !priceLoading && (
                                <Badge variant="warning">Belum ada periode terbit</Badge>
                            )
                        )}
                        {!isLocked && (
                            <Badge variant={issueSummary.rowsWithIssues > 0 ? 'warning' : 'success'}>
                                {issueSummary.rowsWithIssues > 0
                                    ? `${issueSummary.rowsWithIssues} baris perlu ditinjau`
                                    : 'Semua baris siap'}
                            </Badge>
                        )}
                    </div>
                </div>

                <dl className="grid grid-cols-2 gap-x-6 gap-y-2 border-t border-blue-200/70 pt-3 text-xs sm:grid-cols-4">
                    <div>
                        <dt className="text-blue-900/75">Tanggal dokumen RS</dt>
                        <dd className="mt-0.5 font-semibold tabular-nums text-blue-950">
                            {intake.document_order_date
                                ? formatCompactDate(intake.document_order_date)
                                : 'Tidak tercantum'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-blue-900/75">Tanggal PO otomatis</dt>
                        <dd className="mt-0.5 font-semibold tabular-nums text-blue-950">
                            {intake.input_date ? formatCompactDate(intake.input_date) : '-'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-blue-900/75">Tanggal Acuan Kontrak</dt>
                        <dd className="mt-0.5 flex flex-wrap items-center gap-1.5 font-semibold tabular-nums text-blue-950">
                            <span>{formatCompactDate(orderDate)}</span>
                            {(isDateCorrectionActive || intake.order_date_correction) && (
                                <Badge variant="warning">Dikoreksi</Badge>
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-blue-900/75">Jadwal Kirim</dt>
                        <dd className="mt-0.5 font-semibold tabular-nums text-blue-950">
                            {deliveryDate ? formatCompactDate(deliveryDate) : 'Belum diisi'}
                        </dd>
                    </div>
                </dl>

                {/* Jejak Petugas (Khusus Admin: Pengunggah, Penyimpan Draf Terakhir, Pemberi Persetujuan) */}
                <dl className="grid grid-cols-1 gap-x-6 gap-y-2 border-t border-blue-200/70 pt-3 text-xs sm:grid-cols-3">
                    <div className="min-w-0">
                        <dt className="text-blue-900/75">Pengunggah PO</dt>
                        <dd className="mt-0.5 break-words font-semibold text-blue-950">
                            {intake.uploader_name}
                            {intake.uploaded_at && (
                                <span className="ml-1.5 font-normal text-blue-900/80 tabular-nums">
                                    · {formatCompactDateTime(intake.uploaded_at)}
                                </span>
                            )}
                        </dd>
                    </div>
                    <div className="min-w-0">
                        <dt className="text-blue-900/75">Penyimpan Draf Terakhir</dt>
                        <dd className="mt-0.5 break-words font-semibold text-blue-950">
                            {intake.reviewer_name ? (
                                <>
                                    {intake.reviewer_name}
                                    {intake.reviewed_at && (
                                        <span className="ml-1.5 font-normal text-blue-900/80 tabular-nums">
                                            · {formatCompactDateTime(intake.reviewed_at)}
                                        </span>
                                    )}
                                </>
                            ) : (
                                <span className="font-normal text-blue-900/75">Belum ada draf tinjauan tersimpan</span>
                            )}
                        </dd>
                    </div>
                    <div className="min-w-0">
                        <dt className="text-blue-900/75">Pemberi Persetujuan</dt>
                        <dd className="mt-0.5 break-words font-semibold text-blue-950">
                            {intake.status === 'approved' ? (
                                <>
                                    {intake.approver_name || '-'}
                                    {intake.approved_at && (
                                        <span className="ml-1.5 font-normal text-blue-900/80 tabular-nums">
                                            · {formatCompactDateTime(intake.approved_at)}
                                        </span>
                                    )}
                                </>
                            ) : intake.status === 'rejected' ? (
                                <span className="font-normal text-blue-900/75">PO ditolak saat tinjauan</span>
                            ) : (
                                <span className="font-normal text-blue-900/75">Menunggu persetujuan Admin</span>
                            )}
                        </dd>
                    </div>
                </dl>
            </div>

            {/* Banner Konflik Versi (Koreksi Lokal Dipertahankan + Tombol Muat Ulang Data Terbaru) */}
            {hasVersionConflict && activeConflictMessage && (
                <div
                    ref={conflictBannerRef}
                    tabIndex={-1}
                    role="alert"
                    className="mb-4 flex flex-col gap-3 rounded-xl border border-danger-border bg-danger-bg px-4 py-3.5 text-sm text-danger-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:flex-row sm:items-center sm:justify-between"
                >
                    <div className="flex min-w-0 items-start gap-2.5">
                        <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                        <div className="min-w-0 space-y-1">
                            <p className="font-semibold">Konflik Versi Draf Tinjauan</p>
                            <p className="text-xs">{activeConflictMessage}</p>
                            <p className="text-xs text-ink">
                                Koreksi lokal Anda di layar tetap dipertahankan. Catat perubahan yang diperlukan lalu muat ulang data terbaru sebelum melanjutkan.
                            </p>
                        </div>
                    </div>
                    <div className="shrink-0">
                        <Button type="button" variant="outline" size="sm" onClick={handleReloadLatest}>
                            <Icon name="rotate-ccw" className="h-3.5 w-3.5" />
                            <span>Muat Ulang Data Terbaru</span>
                        </Button>
                    </div>
                </div>
            )}

            {draftNotice}

            {draftSavedNotice && !hasVersionConflict && (
                <div
                    role="status"
                    className="mb-4 flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-900"
                >
                    <Icon name="check" className="h-4 w-4 shrink-0 text-emerald-700" />
                    <span>{draftSavedNotice}</span>
                </div>
            )}

            {/* Alert Peringatan Duplikat & Selisih Harga */}
            <div className="mb-5 space-y-2.5">
                <ErrorSummary errors={errors} />
                {(intake.is_duplicate || intake.previous_url) && (
                    <div className="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                        <div>
                            <p className="font-semibold">Terdeteksi Potensi Duplikasi PO</p>
                            {intake.previous_url && (
                                <a
                                    className="inline-flex min-h-8 items-center underline focus-visible:ring-2 focus-visible:ring-primary"
                                    href={intake.previous_url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    Periksa PO terdahulu
                                </a>
                            )}
                            <p className="text-xs">
                                Berkas dengan hash sama atau nomor PO eksternal yang identik pernah diunggah untuk RS ini.
                            </p>
                        </div>
                    </div>
                )}
                {discrepancyCount > 0 && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <Icon name="alert-circle" className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <div>
                            <p className="font-semibold">
                                Terdeteksi {discrepancyCount} Baris Selisih Harga PO RS vs Kontrak Aktif PT MAS
                            </p>
                            <p className="text-xs">
                                Sistem otomatis mengunci Harga Kontrak pada tanggal acuan agar PT MAS tidak mengalami selisih dari PO harga lama.
                            </p>
                        </div>
                    </div>
                )}
                {intake.warnings.map((w, idx) => (
                    <div
                        key={idx}
                        className="flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs text-blue-900"
                    >
                        <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" />
                        <span>{w}</span>
                    </div>
                ))}
            </div>

            {/* Split-Screen Grid (Aktif mulai laptop 1024px / lg, sumber sticky & bisa diciutkan) */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {sourceOpen && (
                    <aside
                        id="intake-source-panel"
                        aria-label="Dokumen dan sumber asli PO"
                        className="min-w-0 rounded-xl border border-line bg-white p-5 lg:sticky lg:top-4 lg:col-span-4 lg:max-h-[calc(100vh-2rem)] lg:self-start lg:overflow-y-auto"
                    >
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                            <div className="min-w-0 break-words">
                                <h2 className="text-sm font-bold text-ink">Dokumen / Sumber Asli</h2>
                                <p className="font-mono text-[11px] text-muted">
                                    {intake.original_filename || 'Teks Pesan Masuk'}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {intake.has_file && intake.file_url && (
                                    <a
                                        href={intake.file_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex min-h-8 items-center gap-1 rounded-md border border-outline px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50 focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        <Icon name="external" className="h-3.5 w-3.5" />
                                        Buka Asli
                                    </a>
                                )}
                                <button
                                    type="button"
                                    onClick={() => setSourceOpen(false)}
                                    className="inline-flex min-h-8 items-center gap-1 rounded-md border border-outline px-2.5 py-1 text-xs font-medium text-muted hover:bg-slate-50 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    Ciutkan
                                </button>
                            </div>
                        </div>

                        {intake.has_file && intake.file_url && intake.mime_type?.startsWith('image/') && (
                            <img
                                src={intake.file_url}
                                alt="Lampiran PO Rumah Sakit"
                                className="mb-4 max-h-[360px] w-full rounded-lg border border-line bg-slate-50 object-contain"
                            />
                        )}

                        {intake.has_file && intake.file_url && intake.mime_type === 'application/pdf' && (
                            <iframe
                                src={intake.file_url}
                                title="Pratinjau PDF PO"
                                className="mb-4 h-[360px] w-full rounded-lg border border-line"
                            />
                        )}

                        {!isLocked && intake.source_type === 'manual' && (
                            <form onSubmit={readMessage} className="mb-4 space-y-3 rounded-lg border border-line p-4">
                                <label htmlFor="gemini-message" className="block text-sm font-semibold">
                                    Tambah barang dari pesan WhatsApp{' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
                                </label>
                                <p className="text-xs text-muted">
                                    Pesan dibaca AI satu kali dan ditambahkan di bawah baris manual tanpa persetujuan otomatis. Bila gagal, Anda dapat mencoba lagi atau melanjutkan isi manual.
                                </p>
                                <textarea
                                    id="gemini-message"
                                    rows={5}
                                    required
                                    aria-required="true"
                                    maxLength={20000}
                                    placeholder={'Ayam fillet 8 kg\nBayam 12 ikat'}
                                    className="w-full rounded-lg border border-outline text-sm focus-visible:ring-2 focus-visible:ring-primary"
                                    aria-describedby={messageReason ? 'gemini-reason' : undefined}
                                    disabled={gemini.processing || !geminiEnabled}
                                    value={gemini.data.raw_text}
                                    onChange={(e) => gemini.setData('raw_text', e.target.value)}
                                />
                                {messageReason && (
                                    <p id="gemini-reason" role="status" className="text-xs text-muted">
                                        {messageReason}
                                    </p>
                                )}
                                {gemini.errors.raw_text && (
                                    <div
                                        role="alert"
                                        className="space-y-2 rounded-lg border border-danger-border bg-danger-bg p-3 text-xs text-danger-text"
                                    >
                                        <p className="font-semibold">{gemini.errors.raw_text}</p>
                                        <p className="text-ink">
                                            Koreksi dan baris manual yang sudah Anda isi tetap tersimpan di tabel sebelah kanan.
                                        </p>
                                        <div className="flex flex-wrap gap-2 pt-1">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="outline"
                                                disabled={!!messageReason}
                                            >
                                                Coba Baca Ulang
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="secondary"
                                                onClick={continueManualInput}
                                            >
                                                Lanjutkan Isi Manual
                                            </Button>
                                        </div>
                                    </div>
                                )}
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={!!messageReason}
                                        aria-describedby={messageReason ? 'gemini-reason' : undefined}
                                    >
                                        {gemini.processing ? 'Membaca pesan...' : 'Baca dengan Gemini'}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={continueManualInput}
                                    >
                                        Isi Manual di Tabel
                                    </Button>
                                </div>
                            </form>
                        )}

                        <div className="rounded-lg border border-line bg-slate-50 p-3.5">
                            <p className="mb-1.5 font-mono text-[10px] font-semibold uppercase tracking-wider text-muted">
                                Teks Mentah / Arsip Audit
                            </p>
                            <pre className="whitespace-pre-wrap break-words font-mono text-xs leading-relaxed text-slate-800">
                                {intake.raw_text ||
                                    (intake.has_file
                                        ? 'Berkas tersimpan di penyimpanan privat.'
                                        : 'Belum ada pesan sumber.')}
                            </pre>
                        </div>
                    </aside>
                )}

                {/* Sisi Kanan: Form Verifikasi & Mapping */}
                <form
                    onSubmit={handleApprove}
                    className={`min-w-0 rounded-xl border border-line bg-white p-5 ${
                        sourceOpen ? 'lg:col-span-8' : 'lg:col-span-12'
                    }`}
                >
                    {!isLocked && (
                        <div className="mb-3">
                            <RequiredFieldsLegend />
                        </div>
                    )}
                    <div className="mb-4 grid gap-4 border-b border-line pb-4 sm:grid-cols-3">
                        <div>
                            <label htmlFor="review-external" className="mb-1 block text-xs font-semibold text-ink">
                                Nomor PO Otomatis
                            </label>
                            <input
                                id="review-external"
                                readOnly
                                type="text"
                                value={poNumber}
                                className="w-full cursor-default rounded-lg border border-outline bg-slate-50 px-3 py-1.5 font-mono text-xs text-ink"
                            />
                        </div>
                        <div>
                            <p className="mb-1 text-xs font-semibold text-ink">Tanggal Dokumen / Acuan</p>
                            <p className="py-1.5 text-sm tabular-nums text-ink">
                                {formatCompactDate(originalOrderDate)}
                            </p>
                        </div>
                        <div>
                            <label htmlFor="review-delivery" className="mb-1 block text-xs font-semibold text-ink">
                                Tanggal Pengiriman
                                {!isLocked && (
                                    <>
                                        {' '}
                                        <span aria-hidden="true" className="text-danger-text">*</span>
                                        <span className="sr-only"> (wajib diisi)</span>
                                    </>
                                )}
                            </label>
                            <DateInput
                                id="review-delivery"
                                min={orderDate}
                                readOnly={isLocked}
                                value={deliveryDate}
                                onChange={setDeliveryDate}
                                required
                                className="w-full rounded-lg border border-outline px-3 py-1.5 text-xs text-ink focus-visible:ring-2 focus-visible:ring-primary"
                            />
                        </div>
                        <div className="sm:col-span-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <label htmlFor="review-nota-category" className="block text-xs font-semibold text-ink">
                                    Peruntukan Default PO
                                </label>
                                {notaCategory.trim() && (
                                    <Badge variant="info">
                                        {`Kode: ${formatPurposeCode(notaCategory)}`}
                                    </Badge>
                                )}
                            </div>
                            <input
                                id="review-nota-category"
                                readOnly={isLocked}
                                maxLength={40}
                                value={notaCategory}
                                onChange={(e) => setNotaCategory(e.target.value)}
                                placeholder="Pilih di bawah atau ketik peruntukan lain (isi per baris untuk PO campuran)"
                                className="mt-1 block w-full rounded-lg border border-outline px-3 py-2 text-sm"
                            />
                            {!isLocked && (
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {categoryPresets.map((preset) => {
                                        const active =
                                            notaCategory.trim().toLowerCase() === preset.toLowerCase();
                                        return (
                                            <button
                                                key={preset}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => setNotaCategory(active ? '' : preset)}
                                                className={`min-h-8 rounded-full border px-3 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                    active
                                                        ? 'border-primary bg-primary text-white'
                                                        : 'border-outline bg-white text-ink hover:bg-slate-50'
                                                }`}
                                            >
                                                {preset}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                            <datalist id="nota-category-presets">
                                {categoryPresets.map((preset) => (
                                    <option key={preset} value={preset} />
                                ))}
                            </datalist>
                            {hasApprovedOrder && intake.split_orders && intake.split_orders.length > 1 && (
                                <div className="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
                                    <span className="font-semibold">Nota terpisah hasil pecah PO:</span>
                                    {intake.split_orders.map((so) => (
                                        <AppLink
                                            key={so.id}
                                            href={`/supply-orders/${so.id}`}
                                            routeName="supply-orders.show"
                                            className="inline-flex items-center gap-1 rounded-full border border-emerald-300 bg-white px-2.5 py-0.5 font-mono text-[11px] font-semibold text-emerald-900 hover:bg-emerald-100"
                                        >
                                            {`${so.nota_number || so.order_number}${so.nota_category ? ` (${so.nota_category})` : ''}`}
                                        </AppLink>
                                    ))}
                                </div>
                            )}
                        </div>
                        {(!isLocked || notes) && (
                            <details open={Boolean(intake.notes || intake.review_draft?.notes)} className="sm:col-span-3">
                                <summary className="w-fit cursor-pointer rounded text-sm font-semibold text-primary focus-visible:ring-2 focus-visible:ring-primary">
                                    {notes ? 'Catatan pesanan' : 'Tambah catatan'}
                                </summary>
                                <textarea
                                    aria-label="Catatan pesanan"
                                    rows={2}
                                    maxLength={1000}
                                    readOnly={isLocked}
                                    value={notes}
                                    onChange={(event) => setNotes(event.target.value)}
                                    placeholder="Contoh: Kirim sebelum pukul 06.00"
                                    className="mt-2 w-full rounded-lg border border-outline px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-primary"
                                />
                            </details>
                        )}
                        <div className="space-y-2 text-xs sm:col-span-3">
                            {intake.order_date_correction && (
                                <p className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                    {`Koreksi acuan harga dari ${intake.order_date_correction.corrected_from ? formatCompactDate(intake.order_date_correction.corrected_from) : '-'} — alasan: ${intake.order_date_correction.reason || '-'}`}
                                </p>
                            )}
                            {!isLocked && (
                                <button
                                    type="button"
                                    aria-expanded={correctingDate}
                                    className="rounded py-1 font-semibold text-muted hover:text-primary focus-visible:ring-2 focus-visible:ring-primary"
                                    onClick={() => {
                                        setCorrectingDate(!correctingDate);
                                        setCorrectedOrderDate(baseOrderDate);
                                        setCorrectionReason('');
                                    }}
                                >
                                    {correctingDate ? 'Batalkan koreksi tanggal acuan' : 'Koreksi acuan harga'}
                                </button>
                            )}
                            {!isLocked && correctingDate && (
                                <div className="mt-2 grid gap-3 rounded-lg border border-line bg-slate-50 p-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            htmlFor="corrected-order-date"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Tanggal acuan baru
                                        </label>
                                        <DateInput
                                            id="corrected-order-date"
                                            max={deliveryDate || undefined}
                                            value={correctedOrderDate}
                                            onChange={setCorrectedOrderDate}
                                            className="w-full rounded-lg border border-outline bg-white px-3 py-1.5 text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor="order-date-correction-reason"
                                            className="mb-1 block text-xs font-semibold text-ink"
                                        >
                                            Alasan koreksi
                                            {isDateCorrectionActive && (
                                                <>
                                                    {' '}
                                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </>
                                            )}
                                        </label>
                                        <input
                                            id="order-date-correction-reason"
                                            type="text"
                                            maxLength={500}
                                            required={isDateCorrectionActive}
                                            aria-required={isDateCorrectionActive || undefined}
                                            value={correctionReason}
                                            onChange={(e) => setCorrectionReason(e.target.value)}
                                            placeholder="Contoh: Tanggal cetak dokumen berbeda dari email RS"
                                            className="w-full rounded-lg border border-outline bg-white px-3 py-1.5 text-xs text-ink focus-visible:ring-2 focus-visible:ring-primary"
                                        />
                                    </div>
                                </div>
                            )}
                            {fallback && (
                                <p role="status" className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                    {`Menggunakan ${fallback.label}. Menyetujui PO juga menyetujui sumber harga periode tersebut.`}
                                </p>
                            )}
                            {!isLocked &&
                                periodPricing &&
                                !fallback &&
                                (priceLoading ||
                                    priceError ||
                                    !orderDate ||
                                    rows.some((row) => !row.ingredient_id || (!priceList[row.ingredient_id] && !(Number(row.manual_price) > 0)))) && (
                                    <p role="status" className="text-muted">
                                        {priceLoading
                                            ? 'Memuat harga kontrak...'
                                            : priceError ||
                                              'Pilih bahan dan isi harga jual yang kosong.'}
                                    </p>
                                )}
                        </div>
                    </div>

                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 id="intake-lines" ref={manualTableHeadingRef} className="text-sm font-bold text-ink">
                            {hasApprovedOrder
                                ? 'Rincian pesanan saat ini'
                                : 'Hasil Ekstraksi & Pencocokan Katalog'}{' '}
                            ({rows.length} baris)
                        </h2>
                        <div className="flex flex-wrap items-center gap-2">
                            {!sourceOpen && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setSourceOpen(true)}
                                >
                                    <Icon name="eye" className="h-3.5 w-3.5" />
                                    Tampilkan Sumber Asli
                                </Button>
                            )}
                            {!isLocked && (
                                <Button type="button" variant="outline" size="sm" onClick={addEmptyRow}>
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    Tambah Baris
                                </Button>
                            )}
                        </div>
                    </div>

                    {/* Panel Pengelompokan Masalah PO + Lompat ke Baris Pertama Bermasalah */}
                    {!isLocked && (issueSummary.rowsWithIssues > 0 || issueFilter !== 'all') && (
                        <div className="mb-3 space-y-2.5 rounded-xl border border-amber-200 bg-amber-50/90 p-3.5 text-xs text-amber-950">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Icon name="alert" className="h-4 w-4 shrink-0 text-amber-700" />
                                    <span role="status" className="font-bold">
                                        {`${issueSummary.rowsWithIssues} baris perlu diperiksa sebelum persetujuan`}
                                    </span>
                                </div>
                                {issueSummary.firstIssueIndex !== -1 && (
                                    <button
                                        type="button"
                                        onClick={() => jumpToFirstIssue()}
                                        className="inline-flex min-h-8 items-center gap-1 rounded-lg border border-amber-700 bg-white px-3 py-1 text-xs font-semibold text-amber-950 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        <span>Ke baris bermasalah pertama</span>
                                        <Icon name="arrow-down" className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter kelompok masalah PO">
                                {(
                                    [
                                        ['all', `Semua (${rows.length})`, true],
                                        ['issues', `Semua Masalah (${issueSummary.rowsWithIssues})`, true],
                                        ['unmapped', `Belum terpetakan (${issueSummary.counts.unmapped})`, issueSummary.counts.unmapped > 0],
                                        ['clarification', `Perlu klarifikasi (${issueSummary.counts.clarification})`, issueSummary.counts.clarification > 0],
                                        ['unit', `Beda satuan (${issueSummary.counts.unit})`, issueSummary.counts.unit > 0],
                                        ['price', `Harga belum ada (${issueSummary.counts.price})`, issueSummary.counts.price > 0],
                                        ['qty', `Cek jumlah (${issueSummary.counts.qty})`, issueSummary.counts.qty > 0],
                                        ['discrepancy', `Selisih harga PO (${issueSummary.counts.discrepancy})`, issueSummary.counts.discrepancy > 0],
                                    ] as Array<[IssueFilter, string, boolean]>
                                )
                                    .filter(([key, , show]) => show || key === issueFilter)
                                    .map(([key, label]) => {
                                        const active = issueFilter === key;
                                        return (
                                            <button
                                                key={key}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => setIssueFilter(key)}
                                                className={`inline-flex min-h-7 items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                    active
                                                        ? 'bg-amber-800 text-white'
                                                        : 'border border-amber-700 bg-white text-amber-950 hover:bg-amber-100'
                                                }`}
                                            >
                                                {label}
                                            </button>
                                        );
                                    })}
                            </div>
                        </div>
                    )}

                    <div
                        role="region"
                        aria-labelledby="intake-lines"
                        tabIndex={0}
                        className="relative overflow-x-auto rounded-lg border border-line focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        <table aria-labelledby="intake-lines" className="w-full min-w-[700px] text-left text-xs">
                            <thead className="border-b border-line bg-slate-50 font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-2.5 py-2">
                                        Nama di PO RS
                                        {!isLocked && (
                                            <>
                                                {' '}
                                                <span aria-hidden="true" className="text-danger-text">*</span>
                                                <span className="sr-only"> (wajib diisi)</span>
                                            </>
                                        )}
                                    </th>
                                    <th scope="col" className="w-32 px-2.5 py-2">
                                        Harga Kontrak
                                    </th>
                                    <th scope="col" className="px-2.5 py-2">
                                        Barang katalog
                                        {!isLocked && (
                                            <>
                                                {' '}
                                                <span aria-hidden="true" className="text-danger-text">*</span>
                                                <span className="sr-only"> (wajib diisi)</span>
                                            </>
                                        )}
                                    </th>
                                    <th scope="col" className="w-24 px-2.5 py-2">
                                        Jumlah
                                        {!isLocked && (
                                            <>
                                                {' '}
                                                <span aria-hidden="true" className="text-danger-text">*</span>
                                                <span className="sr-only"> (wajib diisi)</span>
                                            </>
                                        )}
                                    </th>
                                    <th scope="col" className="w-20 px-2.5 py-2">
                                        Satuan
                                        {!isLocked && (
                                            <>
                                                {' '}
                                                <span aria-hidden="true" className="text-danger-text">*</span>
                                                <span className="sr-only"> (wajib diisi)</span>
                                            </>
                                        )}
                                    </th>
                                    <th scope="col" className="w-28 px-2.5 py-2 text-right">
                                        Subtotal
                                    </th>
                                    <th scope="col" className="w-24 px-2.5 py-2 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            {rows.map((row, idx) => {
                                const currentIssues = rowIssues[idx] ?? [];
                                if (issueFilter === 'issues' && currentIssues.length === 0) return null;
                                if (
                                    issueFilter !== 'all' &&
                                    issueFilter !== 'issues' &&
                                    !currentIssues.some((it) => it.code === issueFilter)
                                ) {
                                    return null;
                                }

                                const preferred =
                                    !row.ingredient_id && row.candidates.length
                                        ? new Set(row.candidates.slice(0, 3).map((candidate) => String(candidate.id)))
                                        : null;
                                const options = preferred
                                    ? [
                                          ...skuOptions.filter((option) => preferred.has(option.value)),
                                          ...skuOptions.filter(
                                              (option) => option.value && !preferred.has(option.value),
                                          ),
                                      ]
                                    : skuOptions;
                                const canFillPrice = !isLocked && periodPricing && !!pricePeriodMeta && !priceLoading &&
                                    !priceError && !!row.ingredient_id && !priceList[row.ingredient_id];
                                const markedClarification = hasClarificationMark(row.notes);
                                const rowHasBlockingIssue = currentIssues.some((it) => it.code !== 'discrepancy');

                                return (
                                    <tbody
                                        key={idx}
                                        ref={(el) => {
                                            rowElementRefs.current[idx] = el;
                                        }}
                                        className="border-b border-line last:border-0"
                                    >
                                        <tr
                                            className={
                                                markedClarification
                                                    ? 'bg-amber-50/80'
                                                    : rowHasBlockingIssue
                                                      ? 'bg-red-50/35'
                                                      : row.price_discrepancy
                                                        ? 'bg-amber-50/50'
                                                        : ''
                                            }
                                        >
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    ref={(el) => {
                                                        rowNameInputRefs.current[idx] = el;
                                                    }}
                                                    readOnly={isLocked}
                                                    aria-label={`Nama barang baris ${idx + 1}`}
                                                    type="text"
                                                    value={row.raw_name}
                                                    onChange={(e) => updateRow(idx, 'raw_name', e.target.value)}
                                                    className="w-full rounded border border-outline px-2 py-1 text-xs font-medium text-ink focus-visible:ring-2 focus-visible:ring-primary"
                                                    required
                                                    aria-required={!isLocked || undefined}
                                                />
                                                <div className="mt-1 flex flex-wrap items-center gap-1">
                                                    {row.price_discrepancy && row.po_unit_price !== null && (
                                                        <span className="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-800">
                                                            PO: {formatRupiah(row.po_unit_price)}
                                                        </span>
                                                    )}
                                                    {markedClarification && (
                                                        <Badge variant="warning">Perlu klarifikasi RS</Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    aria-label={`Harga jual baris ${idx + 1}`}
                                                    type="text"
                                                    inputMode="numeric"
                                                    value={row.unit_sell_price}
                                                    readOnly={!canFillPrice}
                                                    placeholder={canFillPrice ? 'Isi harga' : undefined}
                                                    onChange={event => {
                                                        const value = event.target.value;
                                                        const parsedPrice = parseRupiahInput(value);
                                                        setRows(previous => previous.map((entry, index) => index === idx
                                                            ? { ...entry, manual_price: value, unit_sell_price: value,
                                                                price_discrepancy: entry.po_unit_price !== null && parsedPrice > 0 && Math.abs(entry.po_unit_price - parsedPrice) > 1 }
                                                            : entry));
                                                    }}
                                                    title={canFillPrice ? 'Harga jual untuk barang belum tercantum di kontrak' : 'Harga mengikuti kontrak'}
                                                    className={`w-full rounded border px-2 py-1 text-right font-mono text-xs tabular-nums focus-visible:ring-2 focus-visible:ring-primary ${
                                                        !canFillPrice
                                                            ? 'cursor-not-allowed border-blue-200 bg-blue-50/70 font-semibold text-blue-800'
                                                            : 'border-amber-700 bg-white text-ink'
                                                    }`}
                                                    required={canFillPrice}
                                                    aria-required={canFillPrice || undefined}
                                                />
                                                {canFillPrice && (
                                                    <p className="mt-1 text-[11px] font-medium text-amber-800">
                                                        {row.save_to_contract && canSaveToCurrentMonthContract
                                                            ? 'Simpan ke kontrak'
                                                            : 'Khusus PO ini'}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                {isLocked ? (
                                                    row.ingredient_id
                                                        ? catalogById.get(row.ingredient_id)?.name ??
                                                          row.matched_name ??
                                                          row.raw_name
                                                        : 'Belum terpetakan'
                                                ) : (
                                                    <Combobox
                                                        aria-required
                                                        value={String(row.ingredient_id ?? '')}
                                                        options={options}
                                                        placeholder="Cari barang katalog"
                                                        matchKeywordsOnly
                                                        onValueChange={(value) => handleSelectSku(idx, value)}
                                                        searchPlaceholder="Cari nama barang atau kategori..."
                                                        emptyText="Barang tidak ditemukan di katalog."
                                                        className="min-w-[200px] max-w-[320px] px-2 py-1.5 text-xs"
                                                    />
                                                )}
                                                {!isLocked && !row.ingredient_id && row.candidates.length > 0 && (
                                                    <div className="mt-1.5 flex flex-wrap items-center gap-1">
                                                        <span className="text-[11px] text-muted">Saran:</span>
                                                        {row.candidates.slice(0, 3).map((candidate) => (
                                                            <button
                                                                key={candidate.id}
                                                                type="button"
                                                                onClick={() => handleSelectSku(idx, String(candidate.id))}
                                                                className="rounded-md border border-primary bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-800 hover:bg-blue-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                            >
                                                                {`${candidate.name} (${candidate.unit})`}
                                                            </button>
                                                        ))}
                                                    </div>
                                                )}
                                                {!isLocked && currentIssues.length > 0 && (
                                                    <div className="mt-1 space-y-0.5">
                                                        {currentIssues.map((iss, i) => (
                                                            <p key={i} className="font-semibold text-amber-800">
                                                                {iss.label}
                                                            </p>
                                                        ))}
                                                    </div>
                                                )}
                                                {!isLocked && !row.ingredient_id && (
                                                    <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={!!ingredientReason}
                                                            aria-describedby={
                                                                ingredientReason ? `ingredient-reason-${idx}` : undefined
                                                            }
                                                            onClick={() => openIngredient(idx)}
                                                        >
                                                            Tambah Bahan Baku
                                                        </Button>
                                                        {ingredientReason && (
                                                            <p id={`ingredient-reason-${idx}`} className="w-full text-muted">
                                                                {ingredientReason}
                                                            </p>
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    readOnly={isLocked}
                                                    aria-label={`Jumlah baris ${idx + 1}`}
                                                    type="text"
                                                    inputMode="decimal"
                                                    value={row.quantity}
                                                    onChange={(e) => updateRow(idx, 'quantity', e.target.value)}
                                                    className="w-full rounded border border-outline px-2 py-1 text-right font-mono text-xs tabular-nums focus-visible:ring-2 focus-visible:ring-primary"
                                                    required
                                                    aria-required={!isLocked || undefined}
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    readOnly={isLocked}
                                                    aria-label={`Satuan baris ${idx + 1}`}
                                                    type="text"
                                                    value={row.unit}
                                                    onChange={(e) => updateRow(idx, 'unit', e.target.value)}
                                                    className="w-full rounded border border-outline px-2 py-1 font-mono text-xs focus-visible:ring-2 focus-visible:ring-primary"
                                                    required
                                                    aria-required={!isLocked || undefined}
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 text-right align-top font-mono text-xs font-semibold tabular-nums text-ink">
                                                {(() => {
                                                    const sub =
                                                        Math.round(
                                                            parseLocaleDecimal(row.quantity) *
                                                                parseRupiahInput(row.unit_sell_price) *
                                                                100,
                                                        ) / 100;
                                                    return sub > 0 ? formatRupiah(sub) : '-';
                                                })()}
                                            </td>
                                            <td className="px-2.5 py-2.5 text-right align-top">
                                                {!isLocked && (
                                                    <button
                                                        type="button"
                                                        onClick={() => removeRow(idx)}
                                                        className="inline-flex min-h-9 items-center justify-center gap-1 rounded-md px-2 text-xs font-semibold text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-primary"
                                                        title="Hapus baris"
                                                        aria-label={`Hapus baris ${idx + 1} ${row.raw_name}`}
                                                    >
                                                        <Icon name="trash" className="h-4 w-4" /> Hapus
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                        {canFillPrice && (
                                            <tr className="bg-amber-50/70">
                                                <td colSpan={7} className="px-3 py-2.5 text-xs text-amber-950">
                                                    <p className="font-semibold">
                                                        {`${catalogById.get(row.ingredient_id ?? 0)?.name || row.raw_name} belum memiliki harga kontrak untuk ${intake.customer_name} bulan ini. Masukkan harga jual untuk melanjutkan.`}
                                                    </p>
                                                    <div className="mt-2 flex flex-wrap items-center gap-4">
                                                        <label className="inline-flex cursor-pointer items-center gap-1.5">
                                                            <input
                                                                type="radio"
                                                                name={`price-scope-${idx}`}
                                                                checked={!row.save_to_contract}
                                                                onChange={() => updateRow(idx, 'save_to_contract', false)}
                                                            />
                                                            <span>Gunakan untuk PO ini saja</span>
                                                        </label>
                                                        {canSaveToCurrentMonthContract ? (
                                                            <label className="inline-flex cursor-pointer items-center gap-1.5 font-medium text-primary-dark">
                                                                <input
                                                                    type="radio"
                                                                    name={`price-scope-${idx}`}
                                                                    checked={row.save_to_contract}
                                                                    onChange={() => updateRow(idx, 'save_to_contract', true)}
                                                                />
                                                                <span>
                                                                    {`Simpan juga ke kontrak ${intake.customer_name} (${formatPeriodMonth(orderDate.slice(0, 7))})`}
                                                                </span>
                                                            </label>
                                                        ) : (
                                                            <span className="text-[11px] text-muted">
                                                                Simpan ke kontrak otomatis hanya tersedia untuk kontrak khusus RS bulan berjalan.
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        )}
                                        <tr>
                                            <td colSpan={7} className="px-3 pb-3">
                                                <div className="flex flex-wrap items-center gap-3">
                                                    <div className="flex items-center gap-2">
                                                        <label
                                                            htmlFor={`row-category-${idx}`}
                                                            className="text-[11px] font-medium text-muted"
                                                        >
                                                            Peruntukan baris:
                                                        </label>
                                                        <input
                                                            id={`row-category-${idx}`}
                                                            type="text"
                                                            list="nota-category-presets"
                                                            maxLength={40}
                                                            readOnly={isLocked}
                                                            value={row.nota_category}
                                                            onChange={(e) => updateRow(idx, 'nota_category', e.target.value)}
                                                            placeholder={notaCategory || 'Ikut default PO'}
                                                            className="w-36 rounded border border-outline bg-white px-2 py-1 text-xs text-ink focus-visible:ring-2 focus-visible:ring-primary read-only:bg-slate-50"
                                                        />
                                                    </div>
                                                    {!isLocked && (
                                                        <button
                                                            type="button"
                                                            aria-pressed={markedClarification}
                                                            onClick={() =>
                                                                updateRow(idx, 'notes', toggleClarificationText(row.notes))
                                                            }
                                                            className={`inline-flex min-h-7 items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                                markedClarification
                                                                    ? 'border-amber-700 bg-amber-100 text-amber-950'
                                                                    : 'border-outline bg-white text-muted hover:border-amber-700 hover:text-amber-900'
                                                            }`}
                                                        >
                                                            <Icon name="alert-circle" className="h-3 w-3" />
                                                            <span>
                                                                {markedClarification
                                                                    ? 'Hapus Tanda Klarifikasi'
                                                                    : 'Tandai Klarifikasi'}
                                                            </span>
                                                        </button>
                                                    )}
                                                    <div className="min-w-[200px] flex-1">
                                                        <ItemNote
                                                            name={row.raw_name || String(idx + 1)}
                                                            value={row.notes}
                                                            readOnly={isLocked}
                                                            onChange={(value) => updateRow(idx, 'notes', value)}
                                                        />
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                );
                            })}
                        </table>
                    </div>

                    {/* Ringkasan Pemisahan Nota Dekat Tombol Setuju */}
                    {!isLocked && rows.length > 0 && (
                        <div className="mt-4 rounded-xl border border-line bg-[#F8FAFC] p-4 text-xs">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-bold text-ink">
                                    {splitPreviewGroups.length > 1
                                        ? `Ringkasan Pemisahan Nota (${splitPreviewGroups.length} nota terpisah)`
                                        : 'Ringkasan Penerbitan Nota'}
                                </p>
                                <span className="text-muted tabular-nums">
                                    {`Acuan ${formatCompactDate(orderDate)} · Kirim ${deliveryDate ? formatCompactDate(deliveryDate) : '-'}`}
                                </span>
                            </div>
                            <div className="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {splitPreviewGroups.map((group) => (
                                    <div
                                        key={group.categoryLabel}
                                        className="flex items-center justify-between gap-2 rounded-lg border border-line bg-white px-3 py-2"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-ink">{group.categoryLabel}</p>
                                            <p className="text-[11px] text-muted">{`${group.itemsCount} barang`}</p>
                                        </div>
                                        <span className="shrink-0 font-mono font-semibold text-ink tabular-nums">
                                            {group.incomplete ? 'Menunggu harga' : formatRupiah(group.total)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
                        <div className="flex flex-wrap items-center gap-2.5">
                            {isLocked ? (
                                <Badge variant={status.variant}>
                                    {intake.order_number ? `${status.label} (${intake.order_number})` : status.label}
                                </Badge>
                            ) : (
                                <>
                                    <Button
                                        type="button"
                                        variant="danger"
                                        disabled={!!(busyReason || conflictReason)}
                                        aria-describedby={busyReason || conflictReason ? 'approval-reason' : undefined}
                                        onClick={handleReject}
                                    >
                                        Tolak Draf
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={!!draftReason}
                                        aria-describedby={draftReason ? 'draft-reason' : 'draft-scope-note'}
                                        onClick={handleSaveDraft}
                                    >
                                        <Icon name="clipboard" className="h-4 w-4" />
                                        {savingDraft ? 'Menyimpan Draf...' : 'Simpan Draf Tinjauan'}
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={!!approvalReason}
                                        aria-describedby={approvalReason ? 'approval-reason' : undefined}
                                    >
                                        <Icon name="check" className="h-4 w-4" />
                                        {canAccessWarehouse
                                            ? splitPreviewGroups.length > 1
                                                ? `Setujui & Lanjut Belanja (${splitPreviewGroups.length} Nota)`
                                                : 'Setujui & Lanjut Belanja'
                                            : splitPreviewGroups.length > 1
                                              ? `Setujui Pesanan (${splitPreviewGroups.length} Nota)`
                                              : 'Setujui Pesanan'}
                                    </Button>
                                </>
                            )}
                        </div>
                        {!isLocked && (
                            <p id="draft-scope-note" className="text-xs text-muted">
                                Simpan Draf Tinjauan hanya menyimpan koreksi untuk Admin — belum menyetujui PO, membuat nota, atau mengubah stok.
                            </p>
                        )}
                    </div>
                    {!isLocked && draftReason && (
                        <p id="draft-reason" role="status" className="mt-2 text-xs text-muted sm:text-right">
                            {draftReason}
                        </p>
                    )}
                    {!isLocked && approvalReason && (
                        <p id="approval-reason" role="status" className="mt-2 text-sm text-muted sm:text-right">
                            {approvalReason}
                        </p>
                    )}
                </form>
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => {
                    if (!open && !ingredient.processing) setEditing(null);
                }}
            >
                <DialogContent>
                    <DialogTitle>Tambah bahan baku</DialogTitle>
                    <DialogDescription className="mt-2">
                        Harga akan ditambahkan ke periode tanggal PO {formatCompactDate(orderDate)} sesuai cakupan
                        periode. Periksa harga usulan dari PO. Barang tetap tersimpan meski PO ditolak.
                    </DialogDescription>
                    <form className="mt-4 space-y-3" onSubmit={saveIngredient}>
                        <RequiredFieldsLegend />
                        {(['name', 'category', 'unit', 'selling_price'] as const).map((field) => (
                            <label key={field} className="block text-sm font-medium">
                                {
                                    {
                                        name: 'Nama bahan baku',
                                        category: 'Kategori (opsional)',
                                        unit: 'Satuan',
                                        selling_price: 'Harga jual (Rp)',
                                    }[field]
                                }
                                {field !== 'category' && (
                                    <>
                                        {' '}
                                        <span aria-hidden="true" className="text-danger-text">*</span>
                                        <span className="sr-only"> (wajib diisi)</span>
                                    </>
                                )}
                                <input
                                    className="mt-1 block w-full rounded-lg border border-outline text-sm focus-visible:ring-2 focus-visible:ring-primary"
                                    required={field !== 'category'}
                                    aria-required={field !== 'category' || undefined}
                                    type={field === 'selling_price' ? 'number' : 'text'}
                                    min="0.01"
                                    step="0.01"
                                    value={ingredient.data[field]}
                                    disabled={ingredient.processing}
                                    onChange={(event) => ingredient.setData(field, event.target.value)}
                                />
                                {ingredient.errors[field] && (
                                    <span role="alert" className="text-red-700">
                                        {ingredient.errors[field]}
                                    </span>
                                )}
                            </label>
                        ))}
                        {ingredient.errors.order_date && (
                            <p role="alert" className="text-sm text-red-700">
                                {ingredient.errors.order_date}
                            </p>
                        )}
                        {ingredient.processing && (
                            <p id="ingredient-saving" role="status" className="text-sm text-muted">
                                Bahan baku sedang disimpan.
                            </p>
                        )}
                        <div className="flex flex-wrap justify-end gap-3 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={ingredient.processing}
                                aria-describedby={ingredient.processing ? 'ingredient-saving' : undefined}
                                onClick={() => setEditing(null)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={ingredient.processing}
                                aria-describedby={ingredient.processing ? 'ingredient-saving' : undefined}
                            >
                                Simpan dan Gunakan
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
