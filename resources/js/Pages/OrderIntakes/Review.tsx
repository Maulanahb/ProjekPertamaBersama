import { DateInput } from '@/Components/Forms/FormInputs';
import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import ItemNote from '@/Components/Forms/ItemNote';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getOrderIntakeStatus } from '@/lib/statuses';
import { formatSourceType } from '@/lib/statuses';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import type { CatalogSkuOption, MatchedIntakeItem } from '@/types/ptmas';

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
}

interface Props {
    geminiEnabled: boolean;
    periodPricing: boolean;
    intake: IntakeDetail;
    matchedItems: MatchedIntakeItem[];
    catalog: CatalogSkuOption[];
}

interface EditableRow {
    raw_name: string;
    matched_name?: string | null;
    ingredient_id: number | null;
    unit: string;
    quantity: string;
    po_unit_price: number | null;
    unit_sell_price: string;
    price_discrepancy: boolean;
    nota_category: string;
    notes: string;
    candidates: MatchedIntakeItem['candidates'];
}

export default function OrderIntakeReview({ intake, matchedItems, catalog: originalCatalog, periodPricing, geminiEnabled }: Props) {
    const baseOrderDate = intake.order_date;
    const originalOrderDate = intake.document_order_date || baseOrderDate;
    const [correctingDate, setCorrectingDate] = useState(false);
    const [correctedOrderDate, setCorrectedOrderDate] = useState(baseOrderDate);
    const [correctionReason, setCorrectionReason] = useState('');
    const isDateCorrectionActive = intake.status === 'needs_review' && correctingDate && correctedOrderDate !== '' && correctedOrderDate !== baseOrderDate;
    const orderDate = correctingDate && correctedOrderDate ? correctedOrderDate : baseOrderDate;
    const showPriceDate = orderDate !== originalOrderDate || (intake.input_date && orderDate.slice(0, 7) !== intake.input_date.slice(0, 7));
    const [priceList, setPriceList] = useState<Record<number, {price:number;unit:string}>>({});
    const [priceLoading, setPriceLoading] = useState(false);

    const [fallback, setFallback] = useState<{source:string; label:string} | null>(null);

    const [priceError, setPriceError] = useState('');
    const catalog = useMemo(() => periodPricing ? originalCatalog.map(item => ({
        ...item, contract_price: priceList[item.id]?.price ?? 0,
    })) : originalCatalog, [periodPricing, originalCatalog, priceList]);
    const { errors } = usePage().props;
    const isLocked = intake.status !== 'needs_review';
    const hasApprovedOrder = intake.status === 'approved' && !!intake.order_number;
    const status = getOrderIntakeStatus(intake.status);
    const [poNumber, setPoNumber] = useState(intake.external_po_number || intake.po_number);
    const [notaCategory, setNotaCategory] = useState(
        intake.nota_category ?? '',
    );
    const [deliveryDate, setDeliveryDate] = useState(intake.delivery_date);
    const [notes, setNotes] = useState(intake.notes ?? '');
    const [submitting, setSubmitting] = useState(false);

    const skuOptions = useMemo(() => [
        { value: '', label: 'Pilih barang katalog' },
        ...catalog.map(sku => {
            const price = periodPricing ? priceList[sku.id]?.price : sku.contract_price;
            return {
                value: String(sku.id),
                label: `${sku.name} (${sku.unit})`,
                description: price == null ? undefined : formatRupiah(price),
                keywords: `${sku.name}|${sku.category ?? ''}`,
            };
        }),
    ], [catalog, periodPricing, priceList]);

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
            unit_sell_price: periodPricing ? '' : String(m.contract_price || 0),
            price_discrepancy: m.price_discrepancy,
            nota_category: m.nota_category ?? '',
            notes: m.notes ?? '',
            candidates: m.candidates,
    });
    const [rows, setRows] = useState<EditableRow[]>(() => matchedItems.map(toRow));

    const missingCorrectionReason = isDateCorrectionActive && !correctionReason.trim();
    const busyReason = gemini.processing ? 'Gemini sedang membaca pesan.' : submitting ? 'Pesanan sedang diproses.' : '';
    const messageReason = busyReason || (!geminiEnabled
        ? 'Gemini belum dikonfigurasi. Gunakan Tambah Baris.'
        : !gemini.data.raw_text.trim() ? 'Tempel pesan WhatsApp terlebih dahulu.' : '');
    const ingredientReason = busyReason || (priceLoading ? 'Memuat harga periode baru...'
        : missingCorrectionReason ? 'Isi alasan koreksi tanggal acuan harga terlebih dahulu.'
        : !orderDate ? 'Isi tanggal acuan harga terlebih dahulu.'
        : priceError || (fallback ? 'Terbitkan periode harga untuk tanggal acuan ini sebelum menambah bahan baku.' : ''));
    const approvalReason = busyReason || (priceLoading ? 'Memuat harga periode sesuai tanggal acuan...'
        : missingCorrectionReason ? 'Isi alasan koreksi tanggal acuan harga.'
        : !rows.length ? 'Tambahkan minimal satu baris barang.'
        : !orderDate ? 'Isi tanggal acuan harga terlebih dahulu.'
        : rows.some(row => !row.ingredient_id) ? 'Cocokkan semua barang dengan katalog.'
        : periodPricing && rows.some(row => row.ingredient_id && !priceList[row.ingredient_id])
            ? priceError || 'Pastikan setiap barang memiliki harga terbit untuk tanggal acuan ini.' : '');

    const readMessage = (event: FormEvent) => {
        event.preventDefault();
        if (messageReason) return;
        gemini.post(`/order-intakes/${intake.id}/gemini`, {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const result = props as unknown as Props;
                setRows(previous => [...previous, ...result.matchedItems.map(toRow)]);
                setPoNumber(current => !current || current === intake.po_number
                    ? result.intake.external_po_number || result.intake.po_number
                    : current);
            },
        });
    };

    useEffect(() => {
        if (isLocked || !periodPricing) return;
        if (!orderDate) {
            setPriceList({});
            setFallback(null);
            setPriceLoading(false);
            return;
        }
        const controller = new AbortController();
        setPriceLoading(true);
        setPriceList({});
        setFallback(null);
        setPriceError('');
        fetch('/admin/price-periods/lookup?date=' + encodeURIComponent(orderDate) + '&customer_id=' + intake.customer_id, {
            headers: {Accept: 'application/json'}, signal: controller.signal,
        }).then(async response => {
            if (response.status === 422 && !controller.signal.aborted) {
                setFallback(null);
                setPriceList({});
                setPriceError('Belum ada periode untuk tanggal ini. Terbitkan daftar di menu Harga Jual sebelum menyetujui PO.');
                setRows(previous => previous.map(row => ({
                    ...row, unit_sell_price: '', price_discrepancy: false,
                })));
                return;
            }
            if (!response.ok) throw new Error();
            const {prices, fallback: source, startsOn, endsOn} = await response.json();
            if (controller.signal.aborted) return;
            setPriceError('');
            setFallback(source ? {source, label: `harga periode ${formatCompactDate(startsOn)} sampai ${formatCompactDate(endsOn)}`} : null);
            setPriceList(prices);
            setRows(previous => previous.map(row => {
                const price = row.ingredient_id ? prices[row.ingredient_id]?.price : undefined;
                return {...row, unit_sell_price: String(price ?? ''),
                    price_discrepancy: price !== undefined && row.po_unit_price !== null && Math.abs(row.po_unit_price-price)>1};
            }));
        }).catch(() => {
            if (!controller.signal.aborted) setPriceError('Harga tidak dapat dimuat. Periksa periode terbit dan koneksi.');
        }).finally(() => {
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
                    unit: row.unit || sku?.unit || '',
                    unit_sell_price: periodPricing && (!sku || !priceList[sku.id]) ? '' : String(newPrice),
                    price_discrepancy: discrepancy,
                };
            }),
        );
    };

    const updateRow = <K extends keyof EditableRow>(index: number, key: K, value: EditableRow[K]) => {
        setRows((prev) => prev.map((row, i) => (i === index ? { ...row, [key]: value, candidates: key === 'raw_name' ? [] : row.candidates } : row)));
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
                const qty = parseFloat(r.quantity) || 0;
                const price = parseFloat(r.unit_sell_price) || 0;
                return sum + qty * price;
            }, 0),
        [rows],
    );

    const discrepancyCount = useMemo(() => rows.filter((r) => r.price_discrepancy).length, [rows]);

    const categoryPresets = useMemo(
        () => Array.from(new Set(['Pasien', 'Dokter', 'Karyawan', ...(intake.customer_nota_categories ?? [])])),
        [intake.customer_nota_categories],
    );

    const distinctSplitCategories = useMemo(() => {
        const seen = new Map<string, string>();
        for (const row of rows) {
            const eff = row.nota_category.trim() || notaCategory.trim();
            const key = eff ? `category:${eff.toLowerCase()}` : 'null:';
            if (!seen.has(key)) {
                seen.set(key, eff || 'Umum');
            }
        }
        return Array.from(seen.values());
    }, [rows, notaCategory]);

    const handleApprove = (e: FormEvent) => {
        e.preventDefault();
        if (isLocked || approvalReason) return;
        setSubmitting(true);
        router.post(
            `/order-intakes/${intake.id}/approve`,
            {
                external_po_number: poNumber.trim() === intake.po_number && !intake.external_po_number ? null : poNumber.trim() || null,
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
                    quantity: parseFloat(r.quantity) || 0,
                    po_unit_price: r.po_unit_price,
                    unit_sell_price: parseFloat(r.unit_sell_price) || 0,
                    nota_category: r.nota_category.trim() || null,
                    notes: r.notes || null,
                })),
            },
            { onFinish: () => setSubmitting(false) },
        );
    };

    const handleReject = () => {
        if (isLocked || busyReason) return;
        setSubmitting(true);
        router.post(`/order-intakes/${intake.id}/reject`, {
            notes: notes || 'Ditolak pada layar review split-screen',
        }, { onFinish: () => setSubmitting(false) });
    };

    const [editing, setEditing] = useState<number | null>(null);
    const [onlyIssues, setOnlyIssues] = useState(false);
    const ingredient = useForm({ name: '', category: '', unit: '', selling_price: '', order_date: '', corrected_order_date: '' });
    const issues = rows.map(row => {
        if (!row.ingredient_id) return 'Belum terpetakan';
        const sku = catalogById.get(row.ingredient_id);
        if (!sku || !row.unit || sku.unit.toLowerCase() !== row.unit.trim().toLowerCase()) return 'Periksa satuan';
        if (periodPricing ? !priceList[row.ingredient_id] : !sku.contract_price) return 'Harga belum tersedia';
        if (!(Number(row.quantity) > 0)) return 'Periksa jumlah';
        return row.price_discrepancy ? 'Harga PO berbeda' : '';
    });
    const issueCount = issues.filter(Boolean).length;

    const openIngredient = (idx: number) => {
        const row = rows[idx];
        ingredient.clearErrors();
        ingredient.setData({ name: row.raw_name, category: '', unit: row.unit,
            selling_price: row.po_unit_price ? String(row.po_unit_price) : '',
            order_date: orderDate,
            corrected_order_date: isDateCorrectionActive ? correctedOrderDate : '' });
        setEditing(idx);
    };

    const saveIngredient = (event: FormEvent) => {
        event.preventDefault();
        if (editing === null || ingredient.processing) return;
        ingredient.post(`/order-intakes/${intake.id}/ingredient`, {
            preserveScroll: true,
            onSuccess: ({props}) => {
                const sku = (props as unknown as Props).catalog.find(item => item.name === ingredient.data.name.trim());
                if (!sku) return;
                const price = Number(ingredient.data.selling_price);
                if (periodPricing) setPriceList(prev => ({...prev, [sku.id]: {price, unit: sku.unit}}));
                setRows(prev => prev.map((row, idx) => idx !== editing ? row : {
                    ...row, ingredient_id: sku.id, raw_name: row.raw_name || sku.name, unit: sku.unit,
                    unit_sell_price: String(price),
                    price_discrepancy: row.po_unit_price !== null && Math.abs(row.po_unit_price - price) > 1,
                }));
                setEditing(null);
            },
        });
    };

    const initialSnapshot = useRef(
        JSON.stringify({ poNumber, orderDate, deliveryDate, notes, rows }),
    );
    const isDirty =
        !isLocked &&
        JSON.stringify({ poNumber, orderDate, deliveryDate, notes, rows }) !==
            initialSnapshot.current;

    return (
        <ErpLayout title={`Tinjau PO #${intake.id}`}>
            <PageHeader
                eyebrow={`${intake.po_number} · ${formatSourceType(intake.source_type)}`}
                title={`Tinjau PO — ${intake.customer_name}`}
                subtitle="Periksa barang, jumlah, satuan, dan harga. Untuk barang yang belum terpetakan, cari di katalog atau tambahkan bahan baku baru."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/order-intakes"
                            routeName="order-intakes.index"
                            className="min-h-8 focus-visible:ring-2 focus-visible:ring-primary inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            Kembali ke Antrean PO
                        </AppLink>
                        <AppLink
                            href="/shopping-list"
                            routeName="shopping-list.index"
                            onClick={(e) => {
                                if (
                                    isDirty &&
                                    !window.confirm(
                                        'Perubahan pada tinjauan PO belum disimpan. Tetap lanjut ke Belanja?',
                                    )
                                ) {
                                    e.preventDefault();
                                }
                            }}
                            className="min-h-8 focus-visible:ring-2 focus-visible:ring-primary inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <span>Lanjut ke Belanja</span>
                            <Icon name="arrow-right" className="h-3.5 w-3.5" />
                        </AppLink>
                    </div>
                }
            />

            <div className="mb-4 rounded-xl border border-blue-200 bg-blue-50 px-5 py-4 text-blue-900">
                <div><p className="text-xs font-semibold">{hasApprovedOrder ? 'Nilai pesanan' : 'Estimasi total kontrak'}</p>
                    <p className="text-2xl font-bold tabular-nums" aria-live="polite">{rows.length && rows.every(row => Number(row.unit_sell_price) > 0) ? formatRupiah(totalEstimate) : 'Harga belum lengkap'}</p>
                </div>
            </div>
            {/* Alert Peringatan Duplikat & Selisih Harga */}
            <div className="mb-5 space-y-2.5">
                <ErrorSummary errors={errors} />
                {(intake.is_duplicate || intake.previous_url) && (
                    <div className="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                        <div>
                            <p className="font-semibold">Terdeteksi Potensi Duplikasi PO</p>
                            {intake.previous_url && <a className="min-h-8 focus-visible:ring-2 focus-visible:ring-primary inline-flex items-center underline" href={intake.previous_url} target="_blank" rel="noreferrer">Periksa PO terdahulu</a>}
                            <p className="text-xs">Berkas dengan hash sama atau nomor PO eksternal yang identik pernah diunggah untuk RS ini.</p>
                        </div>
                    </div>
                )}
                {discrepancyCount > 0 && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <Icon name="alert-circle" className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <div>
                            <p className="font-semibold">Terdeteksi {discrepancyCount} Baris Selisih Harga PO RS vs Kontrak Aktif PT MAS</p>
                            <p className="text-xs">Sistem otomatis mengunci Harga Kontrak pada tanggal pesanan agar PT MAS tidak mengalami selisih rugi dari PO harga lama.</p>
                        </div>
                    </div>
                )}
                {intake.warnings.map((w, idx) => (
                    <div key={idx} className="flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs text-blue-900">
                        <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" />
                        <span>{w}</span>
                    </div>
                ))}
            </div>

            {/* Split-Screen Grid */}
            <div className="grid grid-cols-1 gap-6 xl:grid-cols-12">
                {/* Sisi Kiri: Dokumen / Pesan Asli */}
                <div className="min-w-0 rounded-xl border border-line bg-white p-5 xl:col-span-4">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                        <div className="min-w-0 break-words">
                            <h2 className="text-sm font-bold text-ink">Dokumen / Sumber Asli</h2>
                            <p className="font-mono text-[11px] text-muted">{intake.original_filename || 'Teks Pesan Masuk'}</p>
                        </div>
                        {intake.has_file && intake.file_url && (
                            <a
                                href={intake.file_url}
                                target="_blank"
                                rel="noreferrer"
                                className="min-h-8 focus-visible:ring-2 focus-visible:ring-primary inline-flex items-center gap-1 rounded-md border border-line px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50"
                            >
                                <Icon name="external" className="h-3.5 w-3.5" />
                                Buka Dokumen Asli
                            </a>
                        )}
                    </div>

                    {intake.has_file && intake.file_url && intake.mime_type?.startsWith('image/') && (
                        <img
                            src={intake.file_url}
                            alt="Lampiran PO Rumah Sakit"
                            className="mb-4 max-h-[360px] w-full rounded-lg border border-line object-contain bg-slate-50"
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
                            <label htmlFor="gemini-message" className="block text-sm font-semibold">Tambah barang dari pesan WhatsApp</label>
                            <p className="text-xs text-muted">Pesan dikirim ke Gemini untuk dibaca. Hasilnya ditambahkan satu kali di bawah baris manual. Periksa kembali jumlah dan satuan.</p>
                            <textarea id="gemini-message" rows={6} required maxLength={20000}
                                placeholder={'Ayam fillet 8 kg\nBayam 12 ikat'}
                                className="w-full rounded-lg border-line text-sm focus-visible:ring-2 focus-visible:ring-primary"
                                aria-describedby={messageReason ? 'gemini-reason' : undefined} disabled={gemini.processing || !geminiEnabled}
                                value={gemini.data.raw_text} onChange={e => gemini.setData('raw_text', e.target.value)} />
                            {messageReason && <p id="gemini-reason" role="status" className="text-sm text-muted">{messageReason}</p>}
                            {gemini.errors.raw_text && <p role="alert" className="text-sm text-red-700">{gemini.errors.raw_text}</p>}
                            <Button type="submit" disabled={!!messageReason} aria-describedby={messageReason ? 'gemini-reason' : undefined}>
                                {gemini.processing ? 'Membaca pesan…' : 'Baca dengan Gemini'}
                            </Button>
                        </form>
                    )}
                    <div className="rounded-lg border border-line bg-slate-50 p-3.5">
                        <p className="mb-1.5 font-mono text-[10px] font-semibold uppercase tracking-wider text-muted">
                            Teks Mentah / Arsip Audit
                        </p>
                        <pre className="whitespace-pre-wrap break-words font-mono text-xs leading-relaxed text-slate-800">
                            {intake.raw_text || (intake.has_file ? 'Berkas tersimpan di penyimpanan privat.' : 'Belum ada pesan sumber.')}
                        </pre>
                    </div>
                </div>

                {/* Sisi Kanan: Form Verifikasi & Mapping */}
                <form onSubmit={handleApprove} className="min-w-0 rounded-xl border border-line bg-white p-5 xl:col-span-8">
                    <div className="mb-4 grid gap-4 border-b border-line pb-4 sm:grid-cols-3">
                        <div>
                            <label htmlFor="review-external" className="mb-1 block text-xs font-semibold text-ink">Nomor PO</label>
                            <input id="review-external" readOnly={isLocked}
                                type="text"
                                maxLength={120}
                                value={poNumber}
                                onChange={(e) => setPoNumber(e.target.value)}
                                onBlur={() => setPoNumber(poNumber.trim() || intake.external_po_number || intake.po_number)}
                                className="w-full focus-visible:ring-2 focus-visible:ring-primary rounded-lg border border-line px-3 py-1.5 font-mono text-xs text-ink"
                            />
                        </div>
                        <div>
                            <p className="mb-1 text-xs font-semibold text-ink">Tanggal Pesanan</p>
                            <p className="py-1.5 text-sm tabular-nums text-ink">{formatCompactDate(originalOrderDate)}</p>
                        </div>
                        <div>
                            <label htmlFor="review-delivery" className="mb-1 block text-xs font-semibold text-ink">Tanggal Pengiriman</label>
                            <DateInput id="review-delivery" min={orderDate} readOnly={isLocked}
                                value={deliveryDate}
                                onChange={setDeliveryDate}
                                required
                                className="w-full focus-visible:ring-2 focus-visible:ring-primary rounded-lg border border-line px-3 py-1.5 text-xs text-ink"
                            />
                        </div>
                        <div className="sm:col-span-3">
                            <label htmlFor="review-nota-category" className="block text-xs font-semibold text-ink">
                                Peruntukan
                            </label>
                            <input
                                id="review-nota-category"
                                readOnly={isLocked}
                                maxLength={40}
                                value={notaCategory}
                                onChange={(e) => setNotaCategory(e.target.value)}
                                placeholder="Pilih di bawah atau ketik peruntukan lain"
                                className="mt-1 block w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                            {!isLocked && (
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {categoryPresets.map((preset) => {
                                        const active = notaCategory.trim().toLowerCase() === preset.toLowerCase();
                                        return (
                                            <button
                                                key={preset}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => setNotaCategory(active ? '' : preset)}
                                                className={`min-h-8 rounded-full border px-3 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                    active
                                                        ? 'border-primary bg-primary text-white'
                                                        : 'border-line bg-white text-ink hover:bg-slate-50'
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
                            {!isLocked && distinctSplitCategories.length > 1 && (
                                <p role="status" className="mt-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-medium text-blue-900">
                                    {`PO campuran terdeteksi (${distinctSplitCategories.join(', ')}) — saat disetujui akan otomatis dipecah menjadi ${distinctSplitCategories.length} nota terpisah per peruntukan.`}
                                </p>
                            )}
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
                            <details open={Boolean(intake.notes)} className="sm:col-span-3">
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
                                    className="mt-2 w-full rounded-lg border border-line px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-primary"
                                />
                            </details>
                        )}
                        <div className="space-y-2 text-xs sm:col-span-3">
                            {showPriceDate && periodPricing && !fallback && (
                                <p role="status" className="text-amber-800">
                                    Acuan harga kontrak {formatCompactDate(orderDate)}. PO masuk {formatCompactDate(intake.input_date || baseOrderDate)}.
                                </p>
                            )}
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
                                    {correctingDate ? 'Batalkan koreksi' : 'Koreksi acuan harga'}
                                </button>
                            )}
                            {!isLocked && correctingDate && (
                                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="corrected-order-date" className="mb-1 block text-xs font-semibold text-ink">
                                            Tanggal acuan baru
                                        </label>
                                        <DateInput
                                            id="corrected-order-date"
                                            max={deliveryDate || undefined}
                                            value={correctedOrderDate}
                                            onChange={setCorrectedOrderDate}
                                            className="w-full rounded-lg border border-line bg-white px-3 py-1.5 text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label htmlFor="order-date-correction-reason" className="mb-1 block text-xs font-semibold text-ink">
                                            Alasan koreksi <span className="text-danger-text">*</span>
                                        </label>
                                        <input
                                            id="order-date-correction-reason"
                                            type="text"
                                            maxLength={500}
                                            required={isDateCorrectionActive}
                                            value={correctionReason}
                                            onChange={(e) => setCorrectionReason(e.target.value)}
                                            placeholder="Contoh: Tanggal cetak dokumen berbeda dari email RS"
                                            className="w-full rounded-lg border border-line bg-white px-3 py-1.5 text-xs text-ink focus-visible:ring-2 focus-visible:ring-primary"
                                        />
                                    </div>
                                </div>
                            )}
                            {fallback && (
                                <p role="status" className="mt-2 text-xs text-amber-800">
                                    {`Menggunakan ${fallback.label}. Menyetujui PO juga menyetujui harga tersebut.`}
                                </p>
                            )}
                            {!isLocked && periodPricing && !fallback && (priceLoading || priceError || !orderDate || rows.some(row => !row.ingredient_id || !priceList[row.ingredient_id])) && (
                                <p role="status" className="text-muted">
                                    {priceLoading ? 'Memuat harga kontrak...' : priceError || 'Pilih barang dengan harga kontrak yang berlaku sebelum menyetujui PO.'}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="mb-3 flex items-center justify-between">
                        <h2 id="intake-lines" className="text-sm font-bold text-ink">
                            {hasApprovedOrder ? 'Rincian pesanan saat ini' : 'Hasil Ekstraksi & Pencocokan Katalog'} ({rows.length} baris)
                        </h2>
                        {!isLocked && (
                            <Button variant="outline" size="sm" onClick={addEmptyRow}>
                                <Icon name="plus" className="h-3.5 w-3.5" />
                                Tambah Baris
                            </Button>
                        )}
                    </div>

                    {!isLocked && (issueCount > 0 || onlyIssues) && (
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                            <span role="status">{issueCount} baris perlu diperiksa</span>
                            <button type="button" className="min-h-8 focus-visible:ring-2 focus-visible:ring-primary font-semibold underline" onClick={() => setOnlyIssues(!onlyIssues)}>
                                {onlyIssues ? 'Tampilkan semua' : 'Tampilkan yang bermasalah'}
                            </button>
                        </div>
                    )}
                    <div role="region" aria-labelledby="intake-lines" tabIndex={0} className="overflow-x-auto focus-visible:ring-2 focus-visible:ring-primary">
                        <table aria-labelledby="intake-lines" className="w-full min-w-[700px] text-left text-xs">
                            <thead className="border-b border-line bg-slate-50 font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-2.5 py-2">Nama di PO RS</th>
                                    <th scope="col" className="px-2.5 py-2 w-32">Harga Kontrak</th>
                                    <th scope="col" className="px-2.5 py-2">Barang katalog</th>
                                    <th scope="col" className="px-2.5 py-2 w-24">Jumlah</th>
                                    <th scope="col" className="px-2.5 py-2 w-20">Satuan</th>
                                    <th scope="col" className="relative px-2.5 py-2 w-8"><span className="sr-only">Aksi</span></th>
                                </tr>
                            </thead>
                            {rows.map((row, idx) => {
                                if (onlyIssues && !issues[idx]) return null;
                                const preferred = !row.ingredient_id && row.candidates.length
                                    ? new Set(row.candidates.slice(0, 2).map(candidate => String(candidate.id)))
                                    : null;
                                const options = preferred ? [
                                    ...skuOptions.filter(option => preferred.has(option.value)),
                                    ...skuOptions.filter(option => option.value && !preferred.has(option.value)),
                                ] : skuOptions;
                                return (
                                    <tbody key={idx} className="border-b border-line last:border-0">
                                        <tr className={row.price_discrepancy ? 'bg-amber-50/50' : ''}>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input readOnly={isLocked} aria-label={`Nama barang baris ${idx + 1}`}
                                                    type="text"
                                                    value={row.raw_name}
                                                    onChange={(e) => updateRow(idx, 'raw_name', e.target.value)}
                                                    className="w-full focus-visible:ring-2 focus-visible:ring-primary rounded border border-line px-2 py-1 text-xs font-medium text-ink"
                                                    required
                                                />
                                                <div className="mt-1 flex flex-wrap items-center gap-1">
                                                    {row.price_discrepancy && row.po_unit_price !== null && (
                                                        <span className="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-800">
                                                            PO: {formatRupiah(row.po_unit_price)}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input aria-label={`Harga jual baris ${idx + 1}`}
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    value={row.unit_sell_price}
                                                    readOnly
                                                    title="Harga jual mengikuti barang dan periode PO"
                                                    className={`w-full focus-visible:ring-2 focus-visible:ring-primary rounded border px-2 py-1 text-right font-mono text-xs tabular-nums ${
                                                        row.ingredient_id !== null
                                                            ? 'border-blue-200 bg-blue-50/70 font-semibold text-blue-800 cursor-not-allowed'
                                                            : 'border-line bg-white text-ink'
                                                    }`}
                                                    required
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                {isLocked ? (
                                                    row.ingredient_id ? catalogById.get(row.ingredient_id)?.name ?? row.matched_name ?? row.raw_name : 'Belum terpetakan'
                                                ) : (
                                                    <Combobox
                                                        value={String(row.ingredient_id ?? '')}
                                                        options={options}
                                                        placeholder="Cari barang katalog"
                                                        matchKeywordsOnly
                                                        onValueChange={value => handleSelectSku(idx, value)}
                                                        searchPlaceholder="Cari nama barang atau kategori..."
                                                        emptyText="Barang tidak ditemukan di katalog."
                                                        className="min-w-[200px] max-w-[320px] px-2 py-1.5 text-xs"
                                                    />
                                                )}
                                                {!isLocked && issues[idx] && <p className="mt-1 font-semibold text-amber-800">{issues[idx]}</p>}
                                                {!isLocked && !row.ingredient_id && (
                                                    <div className="mt-1.5">
                                                        <Button variant="outline" size="sm" disabled={!!ingredientReason}
                                                            aria-describedby={ingredientReason ? `ingredient-reason-${idx}` : undefined}
                                                            onClick={() => openIngredient(idx)}>
                                                            Tambah Bahan Baku
                                                        </Button>
                                                        {ingredientReason && <p id={`ingredient-reason-${idx}`} className="mt-1 text-muted">{ingredientReason}</p>}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input readOnly={isLocked} aria-label={`Jumlah baris ${idx + 1}`}
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={row.quantity}
                                                    onChange={(e) => updateRow(idx, 'quantity', e.target.value)}
                                                    className="w-full focus-visible:ring-2 focus-visible:ring-primary rounded border border-line px-2 py-1 text-right font-mono text-xs tabular-nums"
                                                    required
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input readOnly={isLocked} aria-label={`Satuan baris ${idx + 1}`}
                                                    type="text"
                                                    value={row.unit}
                                                    onChange={(e) => updateRow(idx, 'unit', e.target.value)}
                                                    className="w-full focus-visible:ring-2 focus-visible:ring-primary rounded border border-line px-2 py-1 font-mono text-xs"
                                                    required
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                {!isLocked && (
                                                    <button type="button" onClick={() => removeRow(idx)}
                                                        className="inline-flex min-h-8 min-w-8 items-center justify-center rounded text-muted hover:bg-danger-bg hover:text-danger-text focus-visible:ring-2 focus-visible:ring-primary"
                                                        title="Hapus baris" aria-label={`Hapus baris ${idx + 1} ${row.raw_name}`}>
                                                        <Icon name="trash" className="h-4 w-4" />
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td colSpan={6} className="px-3 pb-3">
                                                <div className="flex flex-wrap items-center gap-3">
                                                    <div className="flex items-center gap-2">
                                                        <label htmlFor={`row-category-${idx}`} className="text-[11px] font-medium text-muted">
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
                                                            className="w-36 rounded border border-line bg-white px-2 py-1 text-xs text-ink focus-visible:ring-2 focus-visible:ring-primary read-only:bg-slate-50"
                                                        />
                                                    </div>
                                                    <div className="min-w-[200px] flex-1">
                                                        <ItemNote
                                                            name={row.raw_name || String(idx + 1)}
                                                            value={row.notes}
                                                            readOnly={isLocked}
                                                            onChange={value => updateRow(idx, 'notes', value)}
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

                    <div className="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
                        <div className="flex flex-wrap items-center gap-2.5">
                            {isLocked ? (
                                <Badge variant={status.variant}>
                                    {intake.order_number ? `${status.label} (${intake.order_number})` : status.label}
                                </Badge>
                            ) : (
                                <>
                                    <Button variant="danger" disabled={!!busyReason}
                                        aria-describedby={busyReason ? 'approval-reason' : undefined} onClick={handleReject}>
                                        Tolak Draf
                                    </Button>
                                    <Button type="submit" disabled={!!approvalReason}
                                        aria-describedby={approvalReason ? 'approval-reason' : undefined}>
                                        <Icon name="check" className="h-4 w-4" />
                                        Setujui &amp; Buat Pesanan
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>
                    {!isLocked && approvalReason && (
                        <p id="approval-reason" role="status" className="mt-2 text-sm text-muted sm:text-right">{approvalReason}</p>
                    )}
                </form>
            </div>
            <Dialog open={editing !== null} onOpenChange={open => { if (!open && !ingredient.processing) setEditing(null); }}>
                <DialogContent>
                    <DialogTitle>Tambah bahan baku</DialogTitle>
                    <DialogDescription className="mt-2">
                        Harga akan ditambahkan ke periode tanggal PO {formatCompactDate(orderDate)} sesuai cakupan periode.
                        {' '}Periksa harga usulan dari PO. Barang tetap tersimpan meski PO ditolak.
                    </DialogDescription>
                    <form className="mt-4 space-y-3" onSubmit={saveIngredient}>
                        {(['name','category','unit','selling_price'] as const).map(field => (
                            <label key={field} className="block text-sm font-medium">
                                {{name:'Nama bahan baku', category:'Kategori (opsional)', unit:'Satuan', selling_price:'Harga jual (Rp)'}[field]}
                                <input className="mt-1 block w-full rounded-lg border-line text-sm focus-visible:ring-2 focus-visible:ring-primary" required={field !== 'category'}
                                    type={field === 'selling_price' ? 'number' : 'text'} min="0.01" step="0.01"
                                    value={ingredient.data[field]} disabled={ingredient.processing}
                                    onChange={event => ingredient.setData(field, event.target.value)} />
                                {ingredient.errors[field] && <span role="alert" className="text-red-700">{ingredient.errors[field]}</span>}
                            </label>
                        ))}
                        {ingredient.errors.order_date && <p role="alert" className="text-sm text-red-700">{ingredient.errors.order_date}</p>}
                        {ingredient.processing && <p id="ingredient-saving" role="status" className="text-sm text-muted">Bahan baku sedang disimpan.</p>}
                        <div className="flex flex-wrap justify-end gap-3 pt-2">
                            <Button variant="outline" disabled={ingredient.processing}
                                aria-describedby={ingredient.processing ? 'ingredient-saving' : undefined} onClick={() => setEditing(null)}>Batal</Button>
                            <Button type="submit" disabled={ingredient.processing}
                                aria-describedby={ingredient.processing ? 'ingredient-saving' : undefined}>Simpan dan Gunakan</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
