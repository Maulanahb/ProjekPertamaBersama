import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import ItemNote from '@/Components/Forms/ItemNote';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getCsrfToken } from '@/lib/navigation';
import { useUnsavedChanges } from '@/lib/useFormDraft';
import { formatSourceType, getOrderIntakeStatus } from '@/lib/statuses';
import {
    formatCompactDate,
    formatCompactDateTime,
    formatRupiah,
    parseLocaleDecimal,
} from '@/lib/units';
import type { CatalogSkuOption, MatchedIntakeItem } from '@/types/ptmas';

interface CustomerIntakeDetail {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    customer_nota_categories?: string[] | null;
    nota_category?: string | null;
    source_type: string;
    parser_engine?: string | null;
    po_number: string;
    document_order_date?: string | null;
    input_date?: string | null;
    order_date: string;
    delivery_date: string;
    original_filename?: string | null;
    mime_type?: string | null;
    has_file: boolean;
    file_url?: string | null;
    is_duplicate: boolean;
    raw_text?: string | null;
    status: string;
    submitted_at?: string | null;
    supply_order_id?: number | null;
    split_orders?: {
        id: number;
        order_number: string;
        nota_number: string | null;
        nota_category: string | null;
        status: string;
    }[];
    warnings: string[];
    notes?: string | null;
}

interface Props {
    periodPricing: boolean;
    intake: CustomerIntakeDetail;
    matchedItems: MatchedIntakeItem[];
    catalog: CatalogSkuOption[];
}

interface EditableRow {
    readonly source_index?: number;
    readonly po_unit_price?: number | null;
    raw_name: string;
    ingredient_id: number | null;
    unit: string;
    quantity: string;
    unit_sell_price: number;
    nota_category: string;
    notes: string;
}

type AutosaveState = 'idle' | 'saving' | 'saved' | 'error';

const PARSER_LABEL: Record<string, string> = {
    gemini_flash: 'Pembaca Otomatis',
    local_spreadsheet: 'Parser Excel / CSV',
    rust_csv: 'Parser CSV (Rust)',
    local_text_parser: 'Parser Teks Lokal',
    local_pdf_fallback: 'Parser PDF Lokal',
    manual_review_fallback: 'Input Manual (Pratinjau Dokumen)',
};

export default function CustomerReviewIntake({ intake, matchedItems, catalog, periodPricing }: Props) {
    const { errors } = usePage().props;
    const isEditable = intake.status === 'customer_draft';
    const statusBadge = getOrderIntakeStatus(intake.status);
    const orderDate = intake.order_date;
    const [deliveryDate, setDeliveryDate] = useState(intake.delivery_date);
    const [notaCategory, setNotaCategory] = useState(intake.nota_category ?? '');
    const [notes, setNotes] = useState(intake.notes ?? '');
    const [submitting, setSubmitting] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [sourceOpen, setSourceOpen] = useState(true);
    const rowElementsRef = useRef<Array<HTMLTableSectionElement | null>>([]);

    const catalogById = useMemo(() => {
        const map = new Map<number, CatalogSkuOption>();
        for (const item of catalog) {
            map.set(item.id, item);
        }
        return map;
    }, [catalog]);

    const initialRows = useMemo<EditableRow[]>(
        () =>
            matchedItems.length > 0
                ? matchedItems.map((m, index) => ({
                      source_index: m.source_index === null ? undefined : (m.source_index ?? index),
                      po_unit_price: m.po_unit_price,
                      raw_name: m.raw_name,
                      ingredient_id: m.match_status === 'fuzzy' ? null : m.ingredient_id,
                      unit: m.unit,
                      quantity: m.quantity > 0 ? String(m.quantity) : '',
                      unit_sell_price: m.contract_price || 0,
                      nota_category: m.nota_category ?? '',
                      notes: m.notes ?? '',
                  }))
                : [
                      {
                          raw_name: '',
                          ingredient_id: null,
                          unit: '',
                          quantity: '',
                          unit_sell_price: 0,
                          nota_category: '',
                          notes: '',
                      },
                  ],
        [matchedItems],
    );

    const [rows, setRows] = useState<EditableRow[]>(() => initialRows);

    const buildDraftPayload = useCallback(
        () => ({
            delivery_date: deliveryDate.trim() || null,
            nota_category: notaCategory.trim() || null,
            notes: notes.trim() || null,
            items: rows.map((row) => {
                const parsedQty = parseLocaleDecimal(row.quantity);
                const quantity = row.quantity.trim() === '' || !Number.isFinite(parsedQty) ? null : Math.max(0, parsedQty);
                return {
                    source_index: row.source_index ?? null,
                    raw_name: row.raw_name.trim(),
                    ingredient_id: row.ingredient_id,
                    unit: row.unit.trim(),
                    quantity,
                    nota_category: row.nota_category.trim() || null,
                    notes: row.notes.trim() || null,
                };
            }),
        }),
        [deliveryDate, notaCategory, notes, rows],
    );

    const draftPayload = useMemo(() => buildDraftPayload(), [buildDraftPayload]);
    const draftSnapshot = useMemo(() => JSON.stringify(draftPayload), [draftPayload]);
    const lastSavedSnapshotRef = useRef(draftSnapshot);
    const latestSnapshotRef = useRef(draftSnapshot);
    latestSnapshotRef.current = draftSnapshot;
    const latestPayloadRef = useRef(draftPayload);
    latestPayloadRef.current = draftPayload;
    const saveTimerRef = useRef<number | null>(null);
    const saveAbortRef = useRef<AbortController | null>(null);
    const saveSeqRef = useRef(0);
    const skipAutosaveRef = useRef(false);

    const [saveState, setSaveState] = useState<AutosaveState>('idle');
    const [savedAtLabel, setSavedAtLabel] = useState<string>('');
    const [saveErrorText, setSaveErrorText] = useState<string>('');

    const isDraftDirty = isEditable && draftSnapshot !== lastSavedSnapshotRef.current;

    const cancelPendingAutosave = useCallback(() => {
        if (saveTimerRef.current !== null) {
            window.clearTimeout(saveTimerRef.current);
            saveTimerRef.current = null;
        }
        saveAbortRef.current?.abort();
        saveAbortRef.current = null;
    }, []);

    const persistDraft = useCallback(
        async (snapshotToSave: string, payloadToSave: ReturnType<typeof buildDraftPayload>, keepalive = false) => {
            if (!isEditable || skipAutosaveRef.current) return;
            const seq = ++saveSeqRef.current;
            saveAbortRef.current?.abort();
            const controller = new AbortController();
            saveAbortRef.current = controller;
            setSaveState('saving');
            setSaveErrorText('');

            try {
                const response = await fetch(route('portal.intakes.save-draft', intake.id), {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    keepalive,
                    signal: controller.signal,
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(payloadToSave),
                });

                if (response.status === 409) {
                    skipAutosaveRef.current = true;
                    lastSavedSnapshotRef.current = latestSnapshotRef.current;
                    setSaveState('idle');
                    return;
                }

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const result = (await response.json()) as { saved_at?: string | null };
                if (seq !== saveSeqRef.current || controller.signal.aborted) return;

                lastSavedSnapshotRef.current = snapshotToSave;
                const timeText = result.saved_at
                    ? new Date(result.saved_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
                    : new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                setSavedAtLabel(timeText);

                if (latestSnapshotRef.current === snapshotToSave) {
                    setSaveState('saved');
                }
            } catch (err) {
                if ((err instanceof DOMException && err.name === 'AbortError') || seq !== saveSeqRef.current) {
                    return;
                }
                setSaveState('error');
                setSaveErrorText('Koreksi belum tersimpan ke server.');
            }
        },
        [intake.id, isEditable],
    );

    useEffect(() => {
        if (!isEditable || skipAutosaveRef.current) return;
        if (draftSnapshot === lastSavedSnapshotRef.current) return;

        if (saveTimerRef.current !== null) {
            window.clearTimeout(saveTimerRef.current);
        }

        setSaveState('saving');
        saveTimerRef.current = window.setTimeout(() => {
            saveTimerRef.current = null;
            void persistDraft(latestSnapshotRef.current, latestPayloadRef.current);
        }, 700);

        return () => {
            if (saveTimerRef.current !== null) {
                window.clearTimeout(saveTimerRef.current);
                saveTimerRef.current = null;
            }
        };
    }, [draftSnapshot, isEditable, persistDraft]);

    useEffect(() => {
        if (!isEditable) return;

        const flushOnLeave = () => {
            if (skipAutosaveRef.current || latestSnapshotRef.current === lastSavedSnapshotRef.current) {
                return;
            }
            if (saveTimerRef.current !== null) {
                window.clearTimeout(saveTimerRef.current);
                saveTimerRef.current = null;
            }
            void fetch(route('portal.intakes.save-draft', intake.id), {
                method: 'PATCH',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(latestPayloadRef.current),
            }).catch(() => {});
        };

        window.addEventListener('pagehide', flushOnLeave);
        return () => {
            window.removeEventListener('pagehide', flushOnLeave);
            flushOnLeave();
        };
    }, [intake.id, isEditable]);

    useUnsavedChanges(
        isEditable && (isDraftDirty || saveState === 'saving' || saveState === 'error'),
        'Koreksi draf sedang disimpan ke server atau gagal tersimpan. Tunggu sebentar atau coba simpan ulang sebelum meninggalkan halaman.',
    );

    const handleSelectSku = (index: number, skuIdRaw: string) => {
        const skuId = skuIdRaw ? Number(skuIdRaw) : null;
        const sku = skuId ? catalogById.get(skuId) : undefined;

        setRows((prev) =>
            prev.map((row, i) => {
                if (i !== index) return row;
                return {
                    ...row,
                    ingredient_id: skuId,
                    raw_name: row.raw_name.trim() === '' && sku ? sku.name : row.raw_name,
                    unit_sell_price: sku ? sku.contract_price : 0,
                };
            }),
        );
    };

    const updateRow = <K extends keyof EditableRow>(index: number, key: K, value: EditableRow[K]) => {
        setRows((prev) => prev.map((row, i) => (i === index ? { ...row, [key]: value } : row)));
    };

    const addEmptyRow = () => {
        setReviewRows(null);
        setRows((prev) => [
            ...prev,
            {
                raw_name: '',
                ingredient_id: null,
                unit: '',
                quantity: '',
                unit_sell_price: 0,
                nota_category: '',
                notes: '',
            },
        ]);
    };

    const removeRow = (index: number) => {
        setReviewRows(null);
        setRows((prev) => prev.filter((_, i) => i !== index));
    };

    type PriceMap = Record<number, { unit: string; price: number }>;
    const [quote, setQuote] = useState<{
        date: string;
        prices: PriceMap;
        scope?: 'customer' | 'global';
        period?: string;
        notice?: string;
        error?: string;
    }>();
    useEffect(() => {
        if (!periodPricing || !orderDate) return;
        const controller = new AbortController();
        fetch('/portal/orders/intake-prices?date=' + encodeURIComponent(orderDate), {
            signal: controller.signal, headers: { Accept: 'application/json' },
        }).then(async response => {
            if (response.status === 422) {
                setQuote({ date: orderDate, prices: {}, error: 'Harga belum tersedia. Pesanan tetap bisa dikirim ke Admin.' });
                return;
            }
            if (!response.ok) throw new Error();
            const prices: PriceMap = await response.json();
            const source = response.headers.get('X-Price-Source');
            const periodHeader = response.headers.get('X-Price-Period') ?? undefined;
            const scopeHeader = response.headers.get('X-Price-Scope') === 'customer' ? 'customer' : 'global';
            const periodLabel = periodHeader?.split(' - ').map(date => formatCompactDate(date)).join(' sampai ');
            const notice = source?.startsWith('period-')
                ? `Kontrak untuk tanggal pesanan belum tersedia. Estimasi memakai harga terakhir yang terbit${periodLabel ? ' (' + periodLabel + ')' : ''}. Admin akan mengonfirmasi harga sebelum menyetujui PO.`
                : undefined;
            if (!controller.signal.aborted) {
                setQuote({ date: orderDate, prices, scope: scopeHeader, period: periodHeader, notice });
            }
        }).catch(() => {
            if (!controller.signal.aborted) setQuote({ date: orderDate, prices: {}, error: 'Harga gagal dimuat. Muat ulang halaman.' });
        });
        return () => controller.abort();
    }, [orderDate, periodPricing]);
    const prices = quote?.date === orderDate ? quote.prices : {};
    const priceNotice = !periodPricing ? ''
        : quote?.date !== orderDate ? 'Memuat harga…' : quote.error;
    const skuOptions = useMemo(() => [
        { value: '', label: 'Belum terpetakan' },
        ...catalog.map(sku => {
            const price = periodPricing ? prices[sku.id]?.price : sku.contract_price;
            return {
                value: String(sku.id),
                label: `${sku.name} (${sku.unit})`,
                description: price == null || price <= 0 ? 'Harga belum tersedia' : formatRupiah(price),
                hasPrice: price != null && price > 0,
                keywords: `${sku.name} ${sku.unit} ${sku.category ?? ''}`,
            };
        }).sort((a, b) => Number(b.hasPrice) - Number(a.hasPrice)),
    ], [catalog, periodPricing, prices]);

    const linePrices = rows.map(row => {
        if (!row.ingredient_id) return null;
        if (!periodPricing) return row.unit_sell_price || null;
        const item = prices[row.ingredient_id];
        return item && item.unit.toLowerCase() === row.unit.trim().toLowerCase() ? item.price : null;
    });
    const totalEstimate = rows.reduce((sum, row, idx) =>
        sum + parseLocaleDecimal(row.quantity) * (linePrices[idx] ?? 0), 0);

    const [reviewRows, setReviewRows] = useState<Set<number> | null>(null);
    const missingUnits = rows.filter(row => !row.unit.trim()).length;
    const unmapped = rows.filter(row => !row.ingredient_id).length;
    const invalidQty = rows.filter(row => !(parseLocaleDecimal(row.quantity) > 0)).length;
    const missingNames = rows.filter(row => !row.raw_name.trim()).length;
    const needsReview = (row: EditableRow, index: number) =>
        !row.unit.trim() || !row.ingredient_id || !row.raw_name.trim() || !(parseLocaleDecimal(row.quantity) > 0)
        || (!priceNotice && linePrices[index] === null);
    const issueCount = rows.filter(needsReview).length;
    const priceIssues = rows.filter((row, index) => row.ingredient_id && row.unit.trim() && !priceNotice && linePrices[index] === null).length;
    const firstIssueIdx = rows.findIndex(needsReview);

    const jumpToFirstPortalIssue = () => {
        if (firstIssueIdx === -1) return;
        if (reviewRows && !reviewRows.has(firstIssueIdx)) setReviewRows(null);
        setTimeout(() => {
            const tbody = rowElementsRef.current[firstIssueIdx];
            tbody?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'center' });
            const target = tbody?.querySelector<HTMLElement>('input[aria-invalid="true"]')
                ?? tbody?.querySelector<HTMLElement>('button[role="combobox"]')
                ?? tbody?.querySelector<HTMLElement>('input:not(:disabled)');
            target?.focus({ preventScroll: true });
        }, 0);
    };

    const toggleReview = () => {
        if (!reviewRows) jumpToFirstPortalIssue();
        setReviewRows(reviewRows ? null : new Set(rows.flatMap((row, idx) =>
            needsReview(row, idx) ? [idx] : [],
        )));
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!isEditable || submitting || missingUnits) return;

        skipAutosaveRef.current = true;
        cancelPendingAutosave();
        setSubmitting(true);
        router.post(
            route('portal.intakes.submit', intake.id),
            {
                delivery_date: deliveryDate,
                nota_category: notaCategory.trim() || null,
                notes: notes || null,
                items: rows
                    .map((r) => ({
                        source_index: r.source_index ?? null,
                        po_unit_price: r.po_unit_price ?? null,
                        raw_name: r.raw_name.trim(),
                        ingredient_id: r.ingredient_id,
                        unit: r.unit.trim(),
                        quantity: parseLocaleDecimal(r.quantity),
                        nota_category: r.nota_category.trim() || null,
                        notes: r.notes.trim() || null,
                    })),
            },
            {
                onError: () => {
                    skipAutosaveRef.current = false;
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleDeleteDraft = () => {
        if (!isEditable || deleting) return;
        skipAutosaveRef.current = true;
        cancelPendingAutosave();
        setDeleting(true);
        router.delete(route('portal.intakes.destroy', intake.id), {
            onError: () => {
                skipAutosaveRef.current = false;
            },
            onFinish: () => {
                setDeleting(false);
                setDeleteOpen(false);
            },
        });
    };

    const isImage = Boolean(intake.mime_type?.startsWith('image/'));
    const isPdf = intake.mime_type === 'application/pdf' || intake.source_type === 'pdf';
    const pageMeta = isEditable
        ? {
              headTitle: `Periksa rincian pesanan PO #${intake.id}`,
              eyebrow: `Portal ${intake.customer_name} · Langkah 2 dari 2`,
              title: 'Cocokkan nama bahan, jumlah, dan satuan dengan PO Anda',
              subtitle:
                  'Periksa hasil pembacaan otomatis sebelum dikirim ke PT MAS. Anda bebas mengedit jumlah, memilih barang katalog, menambah baris yang terlewat, atau menghapus baris yang salah.',
          }
        : intake.status === 'approved'
          ? {
                headTitle: `Status PO ${intake.po_number}`,
                eyebrow: `Portal ${intake.customer_name} · Pesanan Disetujui`,
                title: `Status PO ${intake.po_number}`,
                subtitle:
                    'Pesanan sudah disetujui Admin PT MAS dan masuk ke proses pengiriman. Pantau nota pengiriman dan invoice bulanan dari tautan berikut.',
            }
          : intake.status === 'rejected'
            ? {
                  headTitle: `Status PO ${intake.po_number}`,
                  eyebrow: `Portal ${intake.customer_name} · Pesanan Ditolak`,
                  title: `Status PO ${intake.po_number}`,
                  subtitle:
                      'PO ini tidak dapat diproses oleh Admin PT MAS. Periksa catatan atau kirim pesanan baru sesuai kebutuhan rumah sakit.',
              }
            : {
                  headTitle: `Status PO ${intake.po_number}`,
                  eyebrow: `Portal ${intake.customer_name} · Status Pesanan Terkirim`,
                  title: `Status PO ${intake.po_number}`,
                  subtitle:
                      'PO sudah diterima sistem PT MAS dan sedang menunggu peninjauan Admin. Anda dapat memantau riwayat pengiriman, nota, dan invoice bulanan kapan saja.',
              };

    return (
        <ErpLayout title={pageMeta.headTitle}>
            <PageHeader
                eyebrow={pageMeta.eyebrow}
                title={pageMeta.title}
                subtitle={pageMeta.subtitle}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            aria-expanded={sourceOpen}
                            aria-controls={sourceOpen ? 'portal-source-panel' : undefined}
                            onClick={() => setSourceOpen((prev) => !prev)}
                        >
                            <Icon name={sourceOpen ? 'eye-off' : 'eye'} className="h-3.5 w-3.5" />
                            <span>{sourceOpen ? 'Ciutkan Sumber Asli' : 'Tampilkan Sumber Asli'}</span>
                        </Button>
                        {!isEditable && (
                            <AppLink
                                href={route('portal.orders.index')}
                                routeName="portal.orders.index"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                            >
                                <Icon name="file" className="h-3.5 w-3.5" />
                                <span>Riwayat &amp; Nota</span>
                            </AppLink>
                        )}
                        <AppLink
                            href={route('portal.dashboard')}
                            routeName="portal.dashboard"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            <span>Dashboard</span>
                        </AppLink>
                    </div>
                }
            />

            <div className="mb-4 space-y-3">
                <ErrorSummary errors={errors} />
                {isEditable && saveState !== 'idle' && (
                    <div
                        role="status"
                        aria-live="polite"
                        className={`flex flex-wrap items-center justify-between gap-2 rounded-xl border px-4 py-2.5 text-xs ${
                            saveState === 'error'
                                ? 'border-amber-300 bg-amber-50 text-amber-950'
                                : saveState === 'saved'
                                  ? 'border-emerald-200 bg-emerald-50/50 text-emerald-950'
                                  : 'border-blue-200 bg-blue-50/60 text-blue-950'
                        }`}
                    >
                        <span className="inline-flex items-center gap-2 font-medium">
                            <Icon name={saveState === 'error' ? 'alert' : saveState === 'saved' ? 'check' : 'clock'} className="h-4 w-4 shrink-0" />
                            {saveState === 'saving'
                                ? 'Menyimpan perubahan draf ke server...'
                                : saveState === 'saved'
                                  ? `Draf tersimpan otomatis${savedAtLabel ? ` pukul ${savedAtLabel}` : ''}. Anda bisa lanjutkan kapan saja.`
                                  : saveErrorText || 'Gagal menyimpan draf otomatis.'}
                        </span>
                        {saveState === 'error' && (
                            <button
                                type="button"
                                onClick={() => void persistDraft(latestSnapshotRef.current, latestPayloadRef.current)}
                                className="min-h-8 rounded-lg border border-amber-300 bg-white px-3 py-1 text-xs font-semibold text-amber-950 hover:bg-amber-100"
                            >
                                Coba simpan lagi
                            </button>
                        )}
                    </div>
                )}
            </div>

            {isEditable && issueCount > 0 && (
                <section className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-l-4 border-yellow-400 bg-yellow-100 px-5 py-4 text-sm text-amber-950">
                    <div role="status" className="min-w-0 flex-1 basis-72 space-y-1">
                        <p className="font-semibold">{issueCount} dari {rows.length} baris perlu diperiksa</p>
                        {(missingNames > 0 || missingUnits > 0 || invalidQty > 0) && (
                            <p>Lengkapi sebelum mengirim: {[missingNames && `${missingNames} nama kosong`, missingUnits && `${missingUnits} satuan kosong`, invalidQty && `${invalidQty} jumlah tidak valid`].filter(Boolean).join(', ')}.</p>
                        )}
                        {unmapped > 0 && <p>{unmapped} bahan belum terpetakan. Pilih barang di kolom SKU katalog atau kirim agar admin mencocokkannya.</p>}
                        {priceIssues > 0 && <p>Periksa satuan dan harga untuk {priceIssues} bahan. Harga yang belum tersedia akan dikonfirmasi admin.</p>}
                    </div>
                    <button type="button" onClick={jumpToFirstPortalIssue} className="min-h-11 rounded-lg border border-amber-300 bg-white px-4 font-semibold hover:bg-amber-100">
                        Periksa baris {firstIssueIdx + 1}
                    </button>
                </section>
            )}

            <section aria-label="Ringkasan pesanan" className="mb-4 overflow-hidden rounded-xl border border-blue-100 bg-white">
                <div className="grid items-center gap-4 p-4 sm:p-5 xl:grid-cols-[minmax(14rem,1fr)_3fr]">
                    <div>
                        <p className="text-sm font-medium text-muted">Estimasi total kontrak</p>
                        <p className="mt-1 text-xl font-bold tabular-nums text-ink" aria-live="polite">
                            {!rows.length || priceNotice || invalidQty || linePrices.includes(null) ? 'Estimasi belum lengkap' : formatRupiah(totalEstimate)}
                        </p>
                    </div>
                    <dl className="grid grid-cols-2 items-center gap-3 md:grid-cols-4">
                        {[
                            ['Tanggal pesanan', intake.input_date || orderDate],
                            ['Dokumen RS', intake.document_order_date],
                            ['Acuan harga', orderDate],
                            ['Jadwal kirim', deliveryDate],
                        ].map(([label, date], index) => (
                            <div key={label} className={index === 0 ? 'rounded-lg bg-blue-50 px-3 py-2 text-blue-900' : 'px-2 py-2 text-ink'}>
                                <dt className="text-xs font-medium">{label}</dt>
                                <dd className="mt-1 text-sm font-semibold tabular-nums">{date ? formatCompactDate(date) : 'Tidak tercantum'}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
                {priceNotice && <p role="status" className="border-t border-blue-100 px-5 py-3 text-sm text-muted">{priceNotice}</p>}
                {quote?.date === orderDate && quote.scope && (
                    <p role="status" className="border-t border-blue-100 bg-blue-50/50 px-5 py-3 text-sm text-blue-950">
                        <strong>{quote.scope === 'customer' ? 'Kontrak khusus RS' : 'Harga umum PT MAS'}</strong>
                        {' '}{quote.notice || 'Harga mengikuti periode yang berlaku pada tanggal pesanan.'}
                    </p>
                )}
            </section>
            {/* Stepper status */}
            <div className="mb-5 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-white px-4 py-3 text-xs">
                <span className="inline-flex items-center gap-1.5 font-semibold text-emerald-700">
                    <Icon name="check" className="h-4 w-4" />
                    1. Unggah / Tempel PO
                </span>
                <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                <span
                    className={`inline-flex items-center gap-1.5 font-bold ${
                        isEditable ? 'text-mas-green' : 'text-emerald-700'
                    }`}
                >
                    <Icon name={isEditable ? 'pencil' : 'check'} className="h-4 w-4" />
                    2. Periksa rincian pesanan
                </span>
                <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                <span className={`inline-flex items-center gap-1.5 font-semibold ${!isEditable ? 'text-mas-green' : 'text-muted'}`}>
                    <Icon name="send" className="h-4 w-4" />
                    3. Diverifikasi Admin PT MAS
                </span>
                <span className="ml-auto">
                    <Badge variant={statusBadge.variant}>{statusBadge.label}</Badge>
                </span>
            </div>

            {!isEditable && (
                <section
                    aria-label="Status pesanan dan langkah berikutnya"
                    data-portal-intake-status={intake.status}
                    className={`mb-5 rounded-card border p-4 shadow-card ${
                        intake.status === 'approved'
                            ? 'border-emerald-200/90 bg-emerald-50/45'
                            : intake.status === 'rejected'
                              ? 'border-red-200/90 bg-red-50/45'
                              : 'border-amber-200/90 bg-amber-50/40'
                    }`}
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-mono text-sm font-bold text-ink">{intake.po_number}</span>
                                <Badge variant={statusBadge.variant}>{statusBadge.label}</Badge>
                                <span className="text-xs text-muted tabular-nums">
                                    {`${rows.length} item · Kirim ${deliveryDate ? formatCompactDate(deliveryDate) : '-'}`}
                                </span>
                            </div>
                            <p className="text-xs text-ink/90">
                                {intake.status === 'approved'
                                    ? 'Admin PT MAS sudah menyetujui PO ini dan menerbitkan pesanan suplai. Buka detail pesanan untuk mengunduh Draf/Nota PDF.'
                                    : intake.status === 'rejected'
                                      ? 'PO ini ditolak Admin PT MAS. Anda dapat membuat pesanan baru bila masih diperlukan.'
                                      : `Pesanan ini sudah terkirim ke Admin PT MAS${intake.submitted_at ? ` pada ${formatCompactDateTime(intake.submitted_at)}` : ''} dan sedang menunggu verifikasi sebelum masuk jadwal kirim.`}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {intake.split_orders && intake.split_orders.length > 1 ? (
                                intake.split_orders.map((so) => (
                                    <AppLink
                                        key={so.id}
                                        href={route('portal.orders.show', so.id)}
                                        routeName="portal.orders.show"
                                        className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark"
                                    >
                                        <Icon name="eye" className="h-3.5 w-3.5" />
                                        <span>{`${so.nota_number || so.order_number}`}</span>
                                    </AppLink>
                                ))
                            ) : (
                                intake.supply_order_id && (
                                    <AppLink
                                        href={route('portal.orders.show', intake.supply_order_id)}
                                        routeName="portal.orders.show"
                                        className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark"
                                    >
                                        <Icon name="eye" className="h-3.5 w-3.5" />
                                        <span>Lihat Detail Pesanan &amp; Nota</span>
                                    </AppLink>
                                )
                            )}
                            <AppLink
                                href={route('portal.orders.index')}
                                routeName="portal.orders.index"
                                className={`min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold ${
                                    intake.status === 'needs_review'
                                        ? 'bg-primary text-white hover:bg-primary-dark'
                                        : 'border border-line bg-white text-ink hover:bg-slate-50'
                                }`}
                            >
                                <Icon name="file" className="h-3.5 w-3.5" />
                                <span>Lihat Semua Pesanan</span>
                            </AppLink>
                            <AppLink
                                href={route('portal.invoices.index')}
                                routeName="portal.invoices.index"
                                className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                            >
                                <Icon name="clipboard" className="h-3.5 w-3.5" />
                                <span>Invoice Bulanan</span>
                            </AppLink>
                            <AppLink
                                href={route('portal.orders.create')}
                                routeName="portal.orders.create"
                                className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                            >
                                <Icon name="plus" className="h-3.5 w-3.5" />
                                <span>Kirim Pesanan Baru</span>
                            </AppLink>
                        </div>
                    </div>
                </section>
            )}

            {intake.is_duplicate && (
                <div className="mb-4 flex items-start gap-2.5 rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950">
                    <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                    <div>
                        <p className="font-bold">Indikasi PO Duplikat Terdeteksi</p>
                        <p className="mt-0.5">
                            Berkas atau nomor PO ini mirip dengan pesanan RS Anda sebelumnya. Pastikan tidak mengirim pesanan yang sama dua kali.
                        </p>
                    </div>
                </div>
            )}

            {intake.warnings.length > 0 && (
                <div className="mb-4 flex items-start gap-2.5 rounded-xl border border-emerald-200/80 bg-emerald-50/45 p-3.5 text-xs text-mas-green-dark">
                    <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-mas-green" />
                    <div className="space-y-1">
                        {intake.warnings.map((w, idx) => (
                            <p key={idx}>{w}</p>
                        ))}
                    </div>
                </div>
            )}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {/* Panel Kiri: Sumber Asli PO untuk pembanding visual */}
                {sourceOpen && (
                <aside id="portal-source-panel" aria-label="Dokumen dan pesan asli PO" className="min-w-0 space-y-4 lg:sticky lg:top-4 lg:col-span-4 lg:max-h-[calc(100vh-2rem)] lg:self-start lg:overflow-y-auto">
                    <div className="rounded-xl border border-line bg-white p-4">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-ink">Dokumen / Pesan Asli</h2>
                            <div className="flex items-center gap-1.5">
                                <Badge variant="neutral">
                                    {PARSER_LABEL[intake.parser_engine ?? ''] ?? formatSourceType(intake.source_type)}
                                </Badge>
                                <button
                                    type="button"
                                    onClick={() => setSourceOpen(false)}
                                    className="inline-flex min-h-8 items-center rounded-full border border-line px-2.5 py-0.5 text-xs font-medium text-muted hover:bg-surface-low hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                >
                                    Ciutkan
                                </button>
                            </div>
                        </div>

                        {intake.original_filename && (
                            <p className="mb-3 truncate rounded-lg bg-surface-low px-2.5 py-1.5 text-xs text-muted">
                                {intake.original_filename}
                            </p>
                        )}

                        {intake.has_file && intake.file_url && isImage && (
                            <div className="overflow-hidden rounded-lg border border-line bg-slate-50">
                                <img
                                    src={intake.file_url}
                                    alt="Lampiran PO RS"
                                    className="max-h-[460px] w-full object-contain"
                                />
                            </div>
                        )}

                        {intake.has_file && intake.file_url && isPdf && (
                            <iframe
                                src={intake.file_url}
                                title="Pratinjau PDF PO"
                                className="h-[460px] w-full rounded-lg border border-line"
                            />
                        )}

                        {intake.has_file && intake.file_url && !isImage && !isPdf && (
                            <a
                                href={intake.file_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-full border border-outline bg-white px-4 py-2.5 text-xs font-semibold text-ink shadow-card hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                            >
                                <Icon name="file" className="h-4 w-4" />
                                <span>{`Unduh / Buka Berkas ${intake.original_filename || intake.source_type.toUpperCase()}`}</span>
                            </a>
                        )}

                        {intake.raw_text && (
                            <div className="mt-3">
                                <p className="mb-1 text-xs font-semibold uppercase tracking-wider text-muted">
                                    Teks Asli yang Ditempel
                                </p>
                                <pre className="max-h-[380px] overflow-auto whitespace-pre-wrap rounded-lg border border-line bg-slate-50 p-3 font-mono text-xs text-ink">
                                    {intake.raw_text}
                                </pre>
                            </div>
                        )}
                    </div>
                </aside>
                )}

                {/* Panel Kanan: Tabel Hasil Ekstraksi yang Dapat Direvisi */}
                <form onSubmit={handleSubmit} className={`min-w-0 space-y-4 ${sourceOpen ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <div className="rounded-xl border border-line bg-white p-5">
                        {isEditable && (
                            <div className="mb-3">
                                <RequiredFieldsLegend />
                            </div>
                        )}
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <p className="text-sm font-semibold text-ink">Nomor PO otomatis
                                    <span className="mt-1 flex min-h-10 items-center font-mono text-base">{intake.po_number}</span>
                                </p>
                            </div>
                            <div>
                                <label htmlFor="delivery_date" className="mb-1 block text-sm font-semibold text-ink">
                                    Tanggal Kirim
                                    {isEditable && (
                                        <>
                                            {' '}
                                            <span aria-hidden="true" className="text-danger-text">*</span>
                                            <span className="sr-only"> (wajib diisi)</span>
                                        </>
                                    )}

                                </label>
                                <DateInput
                                    id="delivery_date"
                                    min={orderDate}
                                    value={deliveryDate}
                                    onChange={setDeliveryDate}
                                    disabled={!isEditable}
                                    required
                                    className="w-full rounded-lg border border-line px-3 py-2 text-sm disabled:bg-slate-50"
                                />
                            </div>
                            <div>
                                <label htmlFor="intake_notes" className="mb-1 block text-sm font-semibold text-ink">
                                    Catatan Pengiriman
                                </label>
                                <input
                                    id="intake_notes"
                                    type="text"
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    disabled={!isEditable}
                                    placeholder="Jam terima / keterangan khusus"
                                    className="w-full rounded-lg border border-line px-3 py-2 text-sm disabled:bg-slate-50"
                                />
                            </div>
                        </div>
                    </div>

                    <div className="rounded-xl border border-line bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-ink">
                                    Rincian bahan ({rows.length} baris)
                                </h2>
                                <p className="mt-1 text-sm text-muted">Cari SKU berdasarkan nama, satuan, atau kategori. Bahan dengan harga tersedia tampil lebih dulu.</p>
                                {isEditable && (issueCount > 0 || reviewRows) && (
                                    <button type="button" onClick={toggleReview} className="mt-1 min-h-10 text-sm font-semibold text-primary underline">
                                        {reviewRows ? 'Tampilkan semua bahan' : 'Tampilkan hanya yang perlu diperiksa'}
                                    </button>
                                )}
                            </div>
                            {isEditable && (
                                <button
                                    type="button"
                                    onClick={addEmptyRow}
                                    className="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink shadow-card hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    Tambah Baris
                                </button>
                            )}
                        </div>

                        <div role="region" aria-label="Tabel item PO" tabIndex={0} className="relative overflow-x-auto">
                            <table className="w-full min-w-[640px] text-left text-xs">
                                <thead className="border-b border-line bg-surface-low/70 text-xs font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th className="px-3 py-2.5">
                                            Nama di PO
                                            {isEditable && (
                                                <>
                                                    {' '}
                                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </>
                                            )}
                                        </th>
                                        <th className="px-3 py-2.5">SKU katalog</th>
                                        <th className="w-24 px-3 py-2.5 text-right">
                                            Jumlah
                                            {isEditable && (
                                                <>
                                                    {' '}
                                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </>
                                            )}
                                        </th>
                                        <th className="w-24 px-3 py-2.5">
                                            Satuan
                                            {isEditable && (
                                                <>
                                                    {' '}
                                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </>
                                            )}
                                        </th>
                                        <th className="w-28 px-3 py-2.5 text-right">Subtotal</th>
                                    </tr>
                                </thead>
                                {rows.map((row, idx) => {
                                    const qtyNum = parseLocaleDecimal(row.quantity);
                                    const price = linePrices[idx];
                                    const listedPrice = periodPricing && row.ingredient_id ? prices[row.ingredient_id] : undefined;
                                    const displayPrice = listedPrice?.price ?? price;
                                    const subtotal = qtyNum * (price ?? 0);
                                    if (reviewRows && !reviewRows.has(idx)) return null;
                                    const suggestedUnit = row.ingredient_id ? catalogById.get(row.ingredient_id)?.unit : null;
                                    return (
                                        <tbody
                                            key={idx}
                                            ref={(el) => {
                                                rowElementsRef.current[idx] = el;
                                            }}
                                            className="border-b border-line last:border-0"
                                        >
                                            <tr
                                                className={isEditable && needsReview(row, idx) ? 'bg-yellow-50' : ''}
                                            >
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="text"
                                                        value={row.raw_name}
                                                        onChange={(e) => updateRow(idx, 'raw_name', e.target.value)}
                                                        disabled={!isEditable}
                                                        required
                                                        placeholder="Nama barang..."
                                                        className="w-full min-w-[130px] rounded border border-line bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                                    />
                                                    <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                        {row.ingredient_id ? (
                                                            <span className="font-semibold tabular-nums text-blue-800">
                                                                <span className="sr-only">Harga kontrak </span>
                                                                {displayPrice != null
                                                                    ? `${formatRupiah(displayPrice)} / ${listedPrice?.unit ?? row.unit}`
                                                                    : priceNotice || 'Harga belum tersedia'}
                                                                {listedPrice && price === null && ' (cek satuan)'}
                                                            </span>
                                                        ) : (
                                                            <Badge variant="warning">Belum terpetakan</Badge>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <Combobox
                                                        value={String(row.ingredient_id ?? '')}
                                                        options={skuOptions}
                                                        matchKeywordsOnly
                                                        onValueChange={value => handleSelectSku(idx, value)}
                                                        searchPlaceholder="Cari bahan, satuan, kategori..."
                                                        emptyText="Barang tidak ditemukan di katalog."
                                                        disabled={!isEditable}
                                                        className="min-h-10 min-w-[215px] max-w-[300px] px-3 text-sm"
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="text"
                                                        inputMode="decimal"
                                                        aria-label={`Jumlah ${row.raw_name || idx + 1}`}
                                                        aria-invalid={isEditable && !(parseLocaleDecimal(row.quantity) > 0)}
                                                        value={row.quantity}
                                                        onChange={(e) => updateRow(idx, 'quantity', e.target.value)}
                                                        disabled={!isEditable}
                                                        required
                                                        className="w-full min-w-[6rem] aria-invalid:border-amber-500 rounded border border-line bg-white px-2 py-1.5 text-right font-mono text-xs tabular-nums disabled:bg-slate-50"
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="text"
                                                        aria-label={`Satuan ${row.raw_name || 'baris ' + (idx + 1)}`}
                                                        aria-invalid={!row.unit.trim()}
                                                        placeholder="Isi satuan"
                                                        value={row.unit}
                                                        onChange={(e) => updateRow(idx, 'unit', e.target.value)}
                                                        disabled={!isEditable}
                                                        required
                                                        className="w-full min-w-[6rem] aria-invalid:border-amber-500 rounded border border-line bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                                    />
                                                    {isEditable && suggestedUnit && !row.unit.trim() && (
                                                        <button type="button" className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 mt-1 text-xs font-semibold text-mas-green underline"
                                                            onClick={() => updateRow(idx, 'unit', suggestedUnit)}>
                                                            {`Gunakan ${suggestedUnit}`}
                                                        </button>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right align-top font-mono font-semibold tabular-nums text-ink">
                                                    {price !== null && qtyNum > 0 ? formatRupiah(subtotal) : '—'}
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colSpan={5} className="px-3 pb-3">
                                                    <div className="flex flex-wrap items-center gap-3">
                                                        <div className="min-w-[200px] flex-1">
                                                            <ItemNote
                                                                name={row.raw_name || String(idx + 1)}
                                                                value={row.notes}
                                                                readOnly={!isEditable}
                                                                onChange={value => updateRow(idx, 'notes', value)}
                                                            />
                                                        </div>
                                                        {isEditable && rows.length > 1 && (
                                                            <button
                                                                type="button"
                                                                onClick={() => removeRow(idx)}
                                                                title="Hapus baris"
                                                                aria-label={`Hapus baris ${idx + 1} ${row.raw_name}`}
                                                                className="inline-flex min-h-9 items-center justify-center gap-1 rounded-md px-2 text-xs font-semibold text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-primary"
                                                            >
                                                                <Icon name="trash" className="h-3.5 w-3.5" /> Hapus
                                                            </button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    );
                                })}
                            </table>
                        </div>


                        <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line bg-slate-50/70 px-5 py-4">

                            {isEditable ? (
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <button
                                        type="button"
                                        onClick={() => setDeleteOpen(true)}
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-danger-text bg-white px-3.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-50"
                                    >
                                        <Icon name="trash" className="h-3.5 w-3.5" />
                                        Batalkan Draf
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={submitting || missingUnits > 0 || rows.length === 0}
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-2 rounded-lg bg-primary px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-dark disabled:opacity-60"
                                    >
                                        <Icon name="send" className="h-4 w-4" />
                                        {submitting ? 'Mengirim...' : 'Konfirmasi & Kirim ke PT MAS'}
                                    </button>
                                </div>
                            ) : intake.split_orders && intake.split_orders.length > 1 ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-xs font-semibold text-ink">Nota terpisah:</span>
                                    {intake.split_orders.map((so) => (
                                        <AppLink
                                            key={so.id}
                                            href={route('portal.orders.show', so.id)}
                                            routeName="portal.orders.show"
                                            className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark"
                                        >
                                            <Icon name="eye" className="h-3.5 w-3.5" />
                                            {`${so.nota_number || so.order_number}`}
                                        </AppLink>
                                    ))}
                                </div>
                            ) : intake.supply_order_id ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <AppLink
                                        href={route('portal.orders.show', intake.supply_order_id)}
                                        routeName="portal.orders.show"
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                                    >
                                        <Icon name="eye" className="h-3.5 w-3.5" />
                                        Lihat Detail Pesanan &amp; Nota
                                    </AppLink>
                                    <AppLink
                                        href={route('portal.invoices.index')}
                                        routeName="portal.invoices.index"
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                                    >
                                        <Icon name="clipboard" className="h-3.5 w-3.5" />
                                        Invoice Bulanan
                                    </AppLink>
                                </div>
                            ) : (
                                <div className="flex flex-wrap items-center gap-2">
                                    <AppLink
                                        href={route('portal.orders.index')}
                                        routeName="portal.orders.index"
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                                    >
                                        <Icon name="file" className="h-3.5 w-3.5" />
                                        Lihat Semua Pesanan
                                    </AppLink>
                                    <AppLink
                                        href={route('portal.invoices.index')}
                                        routeName="portal.invoices.index"
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                                    >
                                        <Icon name="clipboard" className="h-3.5 w-3.5" />
                                        Invoice Bulanan
                                    </AppLink>
                                </div>
                            )}
                        </div>
                    </div>
                </form>
            </div>

            <ConfirmDialog
                open={deleteOpen}
                loading={deleting}
                tone="danger"
                eyebrow="Batalkan Draf PO"
                title="Hapus draf pesanan ini?"
                subjectLabel="Draf PO"
                subject={intake.po_number}
                message="Draf hasil ekstraksi dan berkas lampiran sementara akan dihapus sehingga Anda bisa mengunggah ulang dari awal."
                confirmLabel="Ya, Hapus Draf"
                onCancel={() => setDeleteOpen(false)}
                onConfirm={handleDeleteDraft}
            />
        </ErpLayout>
    );
}
