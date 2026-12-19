import { router, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { CatalogSkuOption, MatchedIntakeItem } from '@/types/ptmas';

interface CustomerIntakeDetail {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_city?: string | null;
    source_type: string;
    parser_engine?: string | null;
    external_po_number?: string | null;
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
    match_status: MatchedIntakeItem['match_status'];
    notes: string;
}

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

const INTAKE_BADGE: Record<string, { label: string; variant: BadgeVariant }> = {
    customer_draft: { label: 'Draft — Belum Dikirim ke PT MAS', variant: 'warning' },
    needs_review: { label: 'Sudah Dikirim ke Admin PT MAS', variant: 'info' },
    approved: { label: 'Sudah Disetujui Menjadi Order', variant: 'success' },
    rejected: { label: 'Ditolak Admin PT MAS', variant: 'danger' },
};

const MATCH_BADGE: Record<MatchedIntakeItem['match_status'], { label: string; variant: BadgeVariant }> = {
    exact_alias: { label: 'Cocok Alias RS', variant: 'success' },
    exact_master: { label: 'Cocok Katalog', variant: 'success' },
    fuzzy: { label: 'Cek SKU', variant: 'warning' },
    unmatched: { label: 'Belum Terpetakan', variant: 'danger' },
};

const PARSER_LABEL: Record<string, string> = {
    gemini_flash: 'Gemini Flash AI',
    local_spreadsheet: 'Parser Excel / CSV',
    local_text_parser: 'Parser Teks Lokal',
    local_pdf_fallback: 'Parser PDF Lokal',
    manual_review_fallback: 'Input Manual (Preview Dokumen)',
};

export default function CustomerReviewIntake({ intake, matchedItems, catalog }: Props) {
    const { errors } = usePage().props;
    const isEditable = intake.status === 'customer_draft';
    const statusBadge = INTAKE_BADGE[intake.status] ?? INTAKE_BADGE.needs_review;
    const [externalPo, setExternalPo] = useState(intake.external_po_number ?? '');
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
                  ingredient_id: m.ingredient_id,
                  unit: m.matched_unit ?? m.unit,
                  quantity: String(m.quantity),
                  unit_sell_price: m.contract_price || 0,
                  match_status: m.match_status,
                  notes: m.notes ?? '',
              }))
            : [
                  {
                      raw_name: '',
                      ingredient_id: null,
                      unit: 'kg',
                      quantity: '1',
                      unit_sell_price: 0,
                      match_status: 'unmatched',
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
                    unit: sku ? sku.unit : row.unit,
                    unit_sell_price: sku ? sku.contract_price : 0,
                    match_status: sku ? 'exact_master' : 'unmatched',
                };
            }),
        );
    };

    const updateRow = <K extends keyof EditableRow>(index: number, key: K, value: EditableRow[K]) => {
        setRows((prev) => prev.map((row, i) => (i === index ? { ...row, [key]: value } : row)));
    };

    const addEmptyRow = () => {
        setRows((prev) => [
            ...prev,
            {
                raw_name: '',
                ingredient_id: null,
                unit: 'kg',
                quantity: '1',
                unit_sell_price: 0,
                match_status: 'unmatched',
                notes: '',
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
                return sum + qty * r.unit_sell_price;
            }, 0),
        [rows],
    );

    const needsAttentionCount = useMemo(
        () => rows.filter((r) => r.match_status === 'fuzzy' || r.match_status === 'unmatched').length,
        [rows],
    );

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!isEditable || submitting) return;

        setSubmitting(true);
        router.post(
            route('portal.intakes.submit', intake.id),
            {
                external_po_number: externalPo || null,
                delivery_date: deliveryDate,
                notes: notes || null,
                items: rows
                    .filter((r) => r.raw_name.trim() !== '' && (parseFloat(r.quantity) || 0) > 0)
                    .map((r) => ({
                        source_index: r.source_index ?? null,
                        po_unit_price: r.po_unit_price ?? null,
                        raw_name: r.raw_name.trim(),
                        ingredient_id: r.ingredient_id,
                        unit: r.unit.trim() || 'pcs',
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
        <ErpLayout title={`Crosscheck Tabel PO #${intake.id}`}>
            <PageHeader
                eyebrow={`Portal ${intake.customer_name} · Langkah 2 dari 2`}
                title="Crosscheck & Revisi Tabel Pesanan"
                subtitle="Periksa hasil pembacaan otomatis sebelum dikirim ke PT MAS. Anda bebas mengedit jumlah, mengganti SKU katalog, menambah baris yang terlewat, atau menghapus baris yang salah."
                actions={
                    <AppLink
                        href={route('portal.dashboard')}
                        routeName="portal.dashboard"
                        className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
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
                    2. Crosscheck &amp; Revisi Tabel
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

            <div className="grid gap-6 lg:grid-cols-12">
                {/* Panel Kiri: Sumber Asli PO untuk pembanding visual */}
                <div className="space-y-4 lg:col-span-4">
                    <div className="rounded-xl border border-line bg-white p-4">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-ink">Dokumen / Pesan Asli</h2>
                            <Badge variant="neutral">
                                {PARSER_LABEL[intake.parser_engine ?? ''] ?? intake.source_type.toUpperCase()}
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
                                title="Preview PDF PO"
                                className="h-[460px] w-full rounded-lg border border-line"
                            />
                        )}

                        {intake.has_file && intake.file_url && !isImage && !isPdf && (
                            <a
                                href={intake.file_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                            >
                                <Icon name="file" className="h-4 w-4" />
                                Unduh / Buka File {intake.original_filename || intake.source_type.toUpperCase()}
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
                <form onSubmit={handleSubmit} className="space-y-4 lg:col-span-8">
                    <div className="rounded-xl border border-line bg-white p-5">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <label htmlFor="external_po_number" className="mb-1 block text-xs font-semibold text-ink">
                                    Nomor PO Internal RS
                                </label>
                                <input
                                    id="external_po_number"
                                    type="text"
                                    value={externalPo}
                                    onChange={(e) => setExternalPo(e.target.value)}
                                    disabled={!isEditable}
                                    placeholder="Opsional, misal PO/RS/12-001"
                                    className="w-full rounded-lg border border-line px-3 py-2 font-mono text-xs disabled:bg-slate-50"
                                />
                            </div>
                            <div>
                                <label htmlFor="delivery_date" className="mb-1 block text-xs font-semibold text-ink">
                                    Tanggal Kirim <span className="text-red-600">*</span>
                                </label>
                                <input
                                    id="delivery_date"
                                    type="date"
                                    value={deliveryDate}
                                    onChange={(e) => setDeliveryDate(e.target.value)}
                                    disabled={!isEditable}
                                    required
                                    className="w-full rounded-lg border border-line px-3 py-2 text-xs disabled:bg-slate-50"
                                />
                            </div>
                            <div>
                                <label htmlFor="intake_notes" className="mb-1 block text-xs font-semibold text-ink">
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
                                <p className="text-xs text-muted">
                                    {needsAttentionCount > 0
                                        ? `${needsAttentionCount} baris disarankan untuk dicek/dipilih SKU katalognya.`
                                        : 'Semua baris sudah tercocokkan ke katalog kontrak RS Anda.'}
                                </p>
                            </div>
                            {isEditable && (
                                <button
                                    type="button"
                                    onClick={addEmptyRow}
                                    className="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    Tambah Baris
                                </button>
                            )}
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[780px] text-left text-xs">
                                <thead className="border-b border-line bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-muted">
                                    <tr>
                                        <th className="px-3 py-2.5">Nama di PO</th>
                                        <th className="px-3 py-2.5">SKU Katalog Kontrak RS</th>
                                        <th className="w-24 px-3 py-2.5 text-right">Qty</th>
                                        <th className="w-24 px-3 py-2.5">Satuan</th>
                                        <th className="w-28 px-3 py-2.5 text-right">Harga Kontrak</th>
                                        <th className="w-28 px-3 py-2.5 text-right">Subtotal</th>
                                        <th className="px-3 py-2.5">Catatan</th>
                                        {isEditable && <th className="w-10 px-2 py-2.5" />}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {rows.map((row, idx) => {
                                        const qtyNum = parseFloat(row.quantity) || 0;
                                        const subtotal = qtyNum * row.unit_sell_price;
                                        const badge = MATCH_BADGE[row.match_status];
                                        return (
                                            <tr
                                                key={idx}
                                                className={
                                                    row.match_status === 'unmatched'
                                                        ? 'bg-red-50/40'
                                                        : row.match_status === 'fuzzy'
                                                          ? 'bg-amber-50/40'
                                                          : ''
                                                }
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
                                                        <Badge variant={badge.variant} className="!px-1.5 !py-0 text-[10px]">
                                                            {badge.label}
                                                        </Badge>
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <select
                                                        value={row.ingredient_id ?? ''}
                                                        onChange={(e) => handleSelectSku(idx, e.target.value)}
                                                        disabled={!isEditable}
                                                        className="w-full min-w-[180px] rounded border border-line bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                                    >
                                                        <option value="">-- Item baru / serahkan ke Admin --</option>
                                                        {catalog.map((c) => (
                                                            <option key={c.id} value={c.id}>
                                                                {c.name} ({c.unit}) — {formatRupiah(c.contract_price)}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="number"
                                                        step="0.001"
                                                        min="0.001"
                                                        value={row.quantity}
                                                        onChange={(e) => updateRow(idx, 'quantity', e.target.value)}
                                                        disabled={!isEditable}
                                                        required
                                                        className="w-full rounded border border-line bg-white px-2 py-1.5 text-right font-mono text-xs disabled:bg-slate-50"
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="text"
                                                        value={row.unit}
                                                        onChange={(e) => updateRow(idx, 'unit', e.target.value)}
                                                        disabled={!isEditable || row.ingredient_id !== null}
                                                        required
                                                        className="w-full rounded border border-line bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                                    />
                                                </td>
                                                <td className="px-3 py-2 text-right align-top font-mono tabular-nums text-ink">
                                                    {row.unit_sell_price > 0 ? formatRupiah(row.unit_sell_price) : '-'}
                                                </td>
                                                <td className="px-3 py-2 text-right align-top font-mono font-semibold tabular-nums text-ink">
                                                    {subtotal > 0 ? formatRupiah(subtotal) : '-'}
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <input
                                                        type="text"
                                                        value={row.notes}
                                                        onChange={(e) => updateRow(idx, 'notes', e.target.value)}
                                                        disabled={!isEditable}
                                                        placeholder="Catatan"
                                                        className="w-full min-w-[100px] rounded border border-line bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                                    />
                                                </td>
                                                {isEditable && (
                                                    <td className="px-2 py-2 text-right align-top">
                                                        {rows.length > 1 && (
                                                            <button
                                                                type="button"
                                                                onClick={() => removeRow(idx)}
                                                                title="Hapus baris"
                                                                className="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                                            >
                                                                <Icon name="trash" className="h-3.5 w-3.5" />
                                                            </button>
                                                        )}
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line bg-slate-50/70 px-5 py-4">
                            <div>
                                <p className="text-xs text-muted">Estimasi Total Harga Kontrak</p>
                                <p className="text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(totalEstimate)}</p>
                            </div>

                            {isEditable ? (
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <button
                                        type="button"
                                        onClick={() => setDeleteOpen(true)}
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-50"
                                    >
                                        <Icon name="trash" className="h-3.5 w-3.5" />
                                        Batalkan Draft
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={submitting}
                                        className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700 disabled:opacity-60"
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
                                        className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                                    >
                                        <Icon name="eye" className="h-3.5 w-3.5" />
                                        Lihat Detail Order &amp; Nota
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
                eyebrow="Batalkan Draft PO"
                title="Hapus draft pesanan ini?"
                subjectLabel="Draft PO"
                subject={externalPo || intake.original_filename || `Draft #${intake.id}`}
                message="Draft hasil ekstraksi dan file lampiran sementara akan dihapus sehingga Anda bisa mengunggah ulang dari awal."
                confirmLabel="Ya, Hapus Draft"
                onCancel={() => setDeleteOpen(false)}
                onConfirm={handleDeleteDraft}
            />
        </ErpLayout>
    );
}
