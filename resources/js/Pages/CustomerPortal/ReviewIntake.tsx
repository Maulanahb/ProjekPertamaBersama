import { DateInput } from '@/Components/Forms/FormInputs';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ItemNote from '@/Components/Forms/ItemNote';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getOrderIntakeStatus } from '@/lib/statuses';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { CatalogSkuOption, MatchedIntakeItem } from '@/types/ptmas';

interface CustomerIntakeDetail {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    source_type: string;
    parser_engine?: string | null;
    po_number: string;
    order_date: string;
    delivery_date: string;
    original_filename?: string | null;
    mime_type?: string | null;
    has_file: boolean;
    file_url?: string | null;
    is_duplicate: boolean;
    raw_text?: string | null;
    status: string;
    supply_order_id?: number | null;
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
    notes: string;
}

const PARSER_LABEL: Record<string, string> = {
    gemini_flash: 'Gemini Flash AI',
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
    const [notes, setNotes] = useState(intake.notes ?? '');
    const [submitting, setSubmitting] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const catalogById = useMemo(() => {
        const map = new Map<number, CatalogSkuOption>();
        for (const item of catalog) {
            map.set(item.id, item);
        }
        return map;
    }, [catalog]);

    const [rows, setRows] = useState<EditableRow[]>(() =>
        matchedItems.length > 0
            ? matchedItems.map((m, index) => ({
                  source_index: index,
                  po_unit_price: m.po_unit_price,
                  raw_name: m.raw_name,
                  ingredient_id: m.match_status === 'fuzzy' ? null : m.ingredient_id,
                  unit: m.unit,
                  quantity: m.quantity > 0 ? String(m.quantity) : '',
                  unit_sell_price: m.contract_price || 0,
                  notes: m.notes ?? '',
              }))
            : [
                  {
                      raw_name: '',
                      ingredient_id: null,
                      unit: '',
                      quantity: '',
                      unit_sell_price: 0,
                      notes: '',
                  },
              ],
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
                notes: '',
            },
        ]);
    };

    const removeRow = (index: number) => {
        setReviewRows(null);
        setRows((prev) => prev.filter((_, i) => i !== index));
    };

    type PriceMap = Record<number, { unit: string; price: number }>;
    const [quote, setQuote] = useState<{ date: string; prices: PriceMap; notice?: string; error?: string }>();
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
            const notice = source?.startsWith('period-') ? `Estimasi memakai harga periode ${response.headers.get('X-Price-Period')}. Menunggu konfirmasi Admin.` : undefined;
            if (!controller.signal.aborted) setQuote({ date: orderDate, prices, notice });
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
                description: price == null ? undefined : formatRupiah(price),
                keywords: `${sku.name}|${sku.category ?? ''}`,
            };
        }),
    ], [catalog, periodPricing, prices]);

    const linePrices = rows.map(row => {
        if (!row.ingredient_id) return null;
        if (!periodPricing) return row.unit_sell_price || null;
        const item = prices[row.ingredient_id];
        return item && item.unit.toLowerCase() === row.unit.trim().toLowerCase() ? item.price : null;
    });
    const totalEstimate = rows.reduce((sum, row, idx) =>
        sum + (parseFloat(row.quantity) || 0) * (linePrices[idx] ?? 0), 0);

    const [reviewRows, setReviewRows] = useState<Set<number> | null>(null);
    const missingUnits = rows.filter(row => !row.unit.trim()).length;
    const unmapped = rows.filter(row => !row.ingredient_id).length;

    const toggleReview = () => {
        if (!reviewRows) {
            requestAnimationFrame(() => {
                const row = document.querySelector<HTMLElement>('[data-review-issue="true"]');
                row?.scrollIntoView({ block: 'center' });
                row?.querySelector<HTMLElement>('input:not(:disabled)')?.focus({ preventScroll: true });
            });
        }
        setReviewRows(reviewRows ? null : new Set(rows.flatMap((row, idx) =>
            !row.unit.trim() || !row.ingredient_id || !row.raw_name.trim() || !(Number(row.quantity) > 0) ? [idx] : [],
        )));
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!isEditable || submitting || missingUnits) return;

        setSubmitting(true);
        router.post(
            route('portal.intakes.submit', intake.id),
            {
                delivery_date: deliveryDate,
                notes: notes || null,
                items: rows
                    .map((r) => ({
                        source_index: r.source_index ?? null,
                        po_unit_price: r.po_unit_price ?? null,
                        raw_name: r.raw_name.trim(),
                        ingredient_id: r.ingredient_id,
                        unit: r.unit.trim(),
                        quantity: parseFloat(r.quantity),
                        notes: r.notes.trim() || null,
                    })),
            },
            {
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleDeleteDraft = () => {
        if (!isEditable || deleting) return;
        setDeleting(true);
        router.delete(route('portal.intakes.destroy', intake.id), {
            onFinish: () => {
                setDeleting(false);
                setDeleteOpen(false);
            },
        });
    };

    const isImage = Boolean(intake.mime_type?.startsWith('image/'));
    const isPdf = intake.mime_type === 'application/pdf' || intake.source_type === 'pdf';

    return (
        <ErpLayout title={`Periksa rincian pesanan PO #${intake.id}`}>
            <PageHeader
                eyebrow={`Portal ${intake.customer_name} · Langkah 2 dari 2`}
                title="Cocokkan nama bahan, jumlah, dan satuan dengan PO Anda"
                subtitle="Periksa hasil pembacaan otomatis sebelum dikirim ke PT MAS. Anda bebas mengedit jumlah, memilih barang katalog, menambah baris yang terlewat, atau menghapus baris yang salah."
                actions={
                    <AppLink
                        href={route('portal.dashboard')}
                        routeName="portal.dashboard"
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                    >
                        <Icon name="arrow-left" className="h-3.5 w-3.5" />
                        Kembali ke Ringkasan
                    </AppLink>
                }
            />

            <div className="mb-4 space-y-3">
                <FlashAlert />
                <ErrorSummary errors={errors} />
            </div>

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 px-5 py-4 text-blue-900">
                <div><p className="text-xs font-semibold">Estimasi total harga kontrak</p>
                    <p className="text-2xl font-bold tabular-nums" aria-live="polite">{!rows.length || linePrices.includes(null) ? 'Harga belum lengkap' : formatRupiah(totalEstimate)}</p>
                </div>
                <span className="text-lg font-semibold">Tanggal pesanan · {formatCompactDate(orderDate)}</span>
            </div>
            {/* Stepper status */}
            <div className="mb-5 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-white px-4 py-3 text-xs">
                <span className="inline-flex items-center gap-1.5 font-semibold text-emerald-700">
                    <Icon name="check" className="h-4 w-4" />
                    1. Unggah / Tempel PO
                </span>
                <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                <span
                    className={`inline-flex items-center gap-1.5 font-bold ${
                        isEditable ? 'text-blue-700' : 'text-emerald-700'
                    }`}
                >
                    <Icon name={isEditable ? 'pencil' : 'check'} className="h-4 w-4" />
                    2. Periksa rincian pesanan
                </span>
                <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                <span className={`inline-flex items-center gap-1.5 font-semibold ${!isEditable ? 'text-blue-700' : 'text-muted'}`}>
                    <Icon name="send" className="h-4 w-4" />
                    3. Diverifikasi Admin PT MAS
                </span>
                <span className="ml-auto">
                    <Badge variant={statusBadge.variant}>{statusBadge.label}</Badge>
                </span>
            </div>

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
                <div className="mb-4 flex items-start gap-2.5 rounded-xl border border-blue-200 bg-blue-50 p-3.5 text-xs text-blue-950">
                    <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" />
                    <div className="space-y-1">
                        {intake.warnings.map((w, idx) => (
                            <p key={idx}>{w}</p>
                        ))}
                    </div>
                </div>
            )}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {/* Panel Kiri: Sumber Asli PO untuk pembanding visual */}
                <div className="min-w-0 space-y-4 lg:col-span-4">
                    <div className="rounded-xl border border-line bg-white p-4">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-ink">Dokumen / Pesan Asli</h2>
                            <Badge variant="neutral">
                                {PARSER_LABEL[intake.parser_engine ?? ''] ?? formatSourceType(intake.source_type)}
                            </Badge>
                        </div>

                        {intake.original_filename && (
                            <p className="mb-3 truncate rounded-lg bg-slate-50 px-2.5 py-1.5 font-mono text-[11px] text-muted">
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
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                            >
                                <Icon name="file" className="h-4 w-4" />
                                <span>{`Unduh / Buka Berkas ${intake.original_filename || intake.source_type.toUpperCase()}`}</span>
                            </a>
                        )}

                        {intake.raw_text && (
                            <div className="mt-3">
                                <p className="mb-1 text-[11px] font-semibold uppercase tracking-wider text-muted">
                                    Teks Asli yang Ditempel
                                </p>
                                <pre className="max-h-[380px] overflow-auto whitespace-pre-wrap rounded-lg border border-line bg-slate-50 p-3 font-mono text-xs text-ink">
                                    {intake.raw_text}
                                </pre>
                            </div>
                        )}
                    </div>
                </div>

                {/* Panel Kanan: Tabel Hasil Ekstraksi yang Dapat Direvisi */}
                <form onSubmit={handleSubmit} className="min-w-0 space-y-4 lg:col-span-8">
                    <div className="rounded-xl border border-line bg-white p-5">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <p className="mb-3 text-xs font-semibold">Nomor PO otomatis
                                    <span className="mt-1 block font-mono text-sm">{intake.po_number}</span>
                                </p>
                            </div>
                            <div>
                                <label htmlFor="delivery_date" className="mb-1 block text-base font-semibold text-ink">
                                    Tanggal Kirim <span className="text-red-600">*</span>
                                    {deliveryDate && <span className="ml-2 font-normal text-muted">{formatCompactDate(deliveryDate)}</span>}
                                </label>
                                <DateInput
                                    id="delivery_date"
                                    min={orderDate}
                                    value={deliveryDate}
                                    onChange={setDeliveryDate}
                                    disabled={!isEditable}
                                    required
                                    className="w-full rounded-lg border border-line px-3 py-2 text-xs disabled:bg-slate-50"
                                />
                            </div>
                            <div>
                                <label htmlFor="intake_notes" className="mb-1 block text-base font-semibold text-ink">
                                    Catatan Pengiriman
                                </label>
                                <input
                                    id="intake_notes"
                                    type="text"
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    disabled={!isEditable}
                                    placeholder="Jam terima / keterangan khusus"
                                    className="w-full rounded-lg border border-line px-3 py-2 text-xs disabled:bg-slate-50"
                                />
                            </div>
                        </div>
                    </div>

                    <div className="rounded-xl border border-line bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-bold text-ink">
                                    Tabel Item Hasil Baca ({rows.length} baris)
                                </h2>
                                {isEditable && (missingUnits > 0 || unmapped > 0 || reviewRows) && (
                                    <div className="mt-2 space-y-1 text-xs">
                                        <div role="status">
                                            {missingUnits > 0 && <p className="font-semibold text-amber-900">Lengkapi satuan untuk {formatDecimal(missingUnits)} barang sebelum mengirim.</p>}
                                            {unmapped > 0 && <p>{formatDecimal(unmapped)} barang belum terpetakan. Admin akan memeriksanya setelah pesanan dikirim.</p>}
                                        </div>
                                        <button type="button" onClick={toggleReview} className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 font-semibold text-blue-700 underline">
                                            {reviewRows ? 'Tampilkan semua' : 'Tampilkan yang perlu diperiksa'}
                                        </button>
                                    </div>
                                )}
                            </div>
                            {isEditable && (
                                <button
                                    type="button"
                                    onClick={addEmptyRow}
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    Tambah Baris
                                </button>
                            )}
                        </div>

                        <div role="region" aria-label="Tabel item PO" tabIndex={0} className="overflow-x-auto">
                            {quote?.date === orderDate && quote.notice && <p role="status" className="bg-amber-50 px-5 py-3 text-sm text-amber-900">{quote.notice}</p>}
                            {priceNotice && <p role="status" className="bg-amber-50 px-5 py-3 text-sm text-amber-900">{priceNotice}</p>}
                            <table className="w-full min-w-[840px] text-left text-xs">
                                <thead className="border-b border-line bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th className="px-3 py-2.5">Nama di PO</th>
                                        <th className="w-28 px-3 py-2.5 text-right">Harga Kontrak</th>
                                        <th className="px-3 py-2.5">SKU Katalog Kontrak RS</th>
                                        <th className="w-24 px-3 py-2.5 text-right">Jumlah</th>
                                        <th className="w-24 px-3 py-2.5">Satuan *</th>
                                        <th className="w-28 px-3 py-2.5 text-right">Subtotal</th>
                                        {isEditable && <th className="w-10 px-2 py-2.5" />}
                                    </tr>
                                </thead>
                                {rows.map((row, idx) => {
                                    const qtyNum = parseFloat(row.quantity) || 0;
                                    const price = linePrices[idx];
                                    const subtotal = qtyNum * (price ?? 0);
                                    if (reviewRows && !reviewRows.has(idx)) return null;
                                    const suggestedUnit = row.ingredient_id ? catalogById.get(row.ingredient_id)?.unit : null;
                                    return (
                                        <tbody key={idx} data-review-issue={!row.unit.trim() || !row.ingredient_id || !row.raw_name.trim() || !(Number(row.quantity) > 0)} className="border-b border-line last:border-0">
                                            <tr
                                                className={isEditable && (!row.unit.trim() || !row.ingredient_id) ? 'bg-amber-50' : ''}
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
                                                    <div className="mt-1">
                                                        <Badge variant={row.ingredient_id ? 'success' : 'warning'} className="!px-1.5 !py-0 text-[10px]">
                                                            {row.ingredient_id ? 'Terpetakan' : 'Belum terpetakan'}
                                                        </Badge>
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 text-right align-top font-mono tabular-nums font-semibold text-blue-800">
                                                    {price !== null ? formatRupiah(price) : !row.ingredient_id ? '—' : priceNotice ? '—' : prices[row.ingredient_id] ? 'Cek satuan' : 'Belum tersedia'}
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <Combobox
                                                        value={String(row.ingredient_id ?? '')}
                                                        options={skuOptions}
                                                        matchKeywordsOnly
                                                        onValueChange={value => handleSelectSku(idx, value)}
                                                        searchPlaceholder="Cari nama barang atau kategori..."
                                                        emptyText="Barang tidak ditemukan di katalog."
                                                        disabled={!isEditable}
                                                        className="min-w-[180px] max-w-[280px] px-2 py-1.5 text-xs"
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="number"
                                                        aria-label={`Jumlah ${row.raw_name || idx + 1}`}
                                                        step="0.001"
                                                        min="0.001"
                                                        value={row.quantity}
                                                        onChange={(e) => updateRow(idx, 'quantity', e.target.value)}
                                                        disabled={!isEditable}
                                                        required
                                                        className="w-full min-w-[6rem] rounded border border-line bg-white px-2 py-1.5 text-right font-mono text-xs disabled:bg-slate-50"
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
                                                        <button type="button" className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 mt-1 text-xs font-semibold text-blue-700 underline"
                                                            onClick={() => updateRow(idx, 'unit', suggestedUnit)}>
                                                            {`Gunakan ${suggestedUnit}`}
                                                        </button>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right align-top font-mono font-semibold tabular-nums text-ink">
                                                    {price !== null && qtyNum > 0 ? formatRupiah(subtotal) : '—'}
                                                </td>
                                                {isEditable && (
                                                    <td className="px-2 py-2 text-right align-top">
                                                        {rows.length > 1 && (
                                                            <button
                                                                type="button"
                                                                onClick={() => removeRow(idx)}
                                                                title="Hapus baris"
                                                                aria-label="Hapus baris"
                                                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center justify-center rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                                            >
                                                                <Icon name="trash" className="h-3.5 w-3.5" />
                                                            </button>
                                                        )}
                                                    </td>
                                                )}
                                            </tr>
                                            <tr>
                                                <td colSpan={isEditable ? 7 : 6} className="px-3 pb-3">
                                                    <ItemNote
                                                        name={row.raw_name || String(idx + 1)}
                                                        value={row.notes}
                                                        readOnly={!isEditable}
                                                        onChange={value => updateRow(idx, 'notes', value)}
                                                    />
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
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-50"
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
                            ) : (
                                intake.supply_order_id && (
                                    <AppLink
                                        href={route('portal.orders.show', intake.supply_order_id)}
                                        routeName="portal.orders.show"
                                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                                    >
                                        <Icon name="eye" className="h-3.5 w-3.5" />
                                        Lihat Detail Pesanan &amp; Nota
                                    </AppLink>
                                )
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
