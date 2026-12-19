import { router, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { CatalogSkuOption, MatchedIntakeItem } from '@/types/ptmas';

interface IntakeDetail {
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
    order_number?: string | null;
    nota_number?: string | null;
    warnings: string[];
    notes?: string | null;
}

interface Props {
    intake: IntakeDetail;
    matchedItems: MatchedIntakeItem[];
    catalog: CatalogSkuOption[];
}

interface EditableRow {
    raw_name: string;
    ingredient_id: number | null;
    unit: string;
    quantity: string;
    po_unit_price: number | null;
    unit_sell_price: string;
    match_status: MatchedIntakeItem['match_status'];
    price_discrepancy: boolean;
    save_alias: boolean;
    notes: string;
    candidates: MatchedIntakeItem['candidates'];
}

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

const MATCH_BADGE: Record<MatchedIntakeItem['match_status'], { label: string; variant: BadgeVariant }> = {
    exact_alias: { label: 'Alias RS 100%', variant: 'success' },
    exact_master: { label: 'Cocok Katalog', variant: 'success' },
    fuzzy: { label: 'Perlu Pilih', variant: 'warning' },
    unmatched: { label: 'Item Baru', variant: 'danger' },
};

export default function OrderIntakeReview({ intake, matchedItems, catalog }: Props) {
    const { errors } = usePage().props;
    const isLocked = intake.status !== 'needs_review';
    const [externalPo, setExternalPo] = useState(intake.external_po_number ?? '');
    const [deliveryDate, setDeliveryDate] = useState(intake.delivery_date);
    const [notes, setNotes] = useState(intake.notes ?? '');
    const [submitting, setSubmitting] = useState(false);

    const catalogById = useMemo(() => {
        const map = new Map<number, CatalogSkuOption>();
        for (const item of catalog) {
            map.set(item.id, item);
        }
        return map;
    }, [catalog]);

    const [rows, setRows] = useState<EditableRow[]>(() =>
        matchedItems.map((m) => ({
            raw_name: m.raw_name,
            ingredient_id: m.ingredient_id,
            unit: m.matched_unit ?? m.unit,
            quantity: String(m.quantity),
            po_unit_price: m.po_unit_price,
            unit_sell_price: String(m.contract_price || 0),
            match_status: m.match_status,
            price_discrepancy: m.price_discrepancy,
            save_alias: m.match_status === 'fuzzy' || m.match_status === 'unmatched',
            notes: m.notes ?? '',
            candidates: m.candidates,
        })),
    );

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
                    unit: sku ? sku.unit : row.unit,
                    unit_sell_price: String(newPrice),
                    price_discrepancy: discrepancy,
                    match_status: sku ? 'exact_master' : 'unmatched',
                    save_alias: sku !== undefined,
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
                po_unit_price: null,
                unit_sell_price: '0',
                match_status: 'unmatched',
                price_discrepancy: false,
                save_alias: false,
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

    const handleApprove = (e: FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        router.post(
            `/order-intakes/${intake.id}/approve`,
            {
                external_po_number: externalPo || null,
                delivery_date: deliveryDate,
                notes: notes || null,
                items: rows.map((r) => ({
                    raw_name: r.raw_name || (r.ingredient_id ? catalogById.get(r.ingredient_id)?.name ?? 'Item' : 'Item'),
                    ingredient_id: r.ingredient_id,
                    unit: r.unit,
                    quantity: parseFloat(r.quantity) || 0,
                    po_unit_price: r.po_unit_price,
                    unit_sell_price: parseFloat(r.unit_sell_price) || 0,
                    save_alias: r.save_alias,
                    notes: r.notes || null,
                })),
            },
            { onFinish: () => setSubmitting(false) },
        );
    };

    const handleReject = () => {
        router.post(`/order-intakes/${intake.id}/reject`, {
            notes: notes || 'Ditolak pada layar review split-screen',
        });
    };

    return (
        <ErpLayout title={`Review Intake #${intake.id}`}>
            <PageHeader
                eyebrow={`Split-Screen Verifikasi · ${intake.source_type.toUpperCase()} (${intake.parser_engine ?? 'parser'})`}
                title={`Review PO — ${intake.customer_name}`}
                subtitle="Bandingkan dokumen asli di sisi kiri dengan hasil pencocokan 294 SKU PT MAS di sisi kanan. Koreksi alias otomatis dipelajari untuk order berikutnya."
                actions={
                    <AppLink
                        href="/order-intakes"
                        routeName="order-intakes.index"
                        className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                    >
                        <Icon name="arrow-left" className="h-3.5 w-3.5" />
                        Kembali ke Inbox
                    </AppLink>
                }
            />

            {/* Alert Peringatan Duplikat & Selisih Harga */}
            <div className="mb-5 space-y-2.5">
                <ErrorSummary errors={errors} />
                {intake.is_duplicate && (
                    <div className="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                        <div>
                            <p className="font-semibold">Terdeteksi Potensi Duplikasi PO</p>
                            <p className="text-xs">Berkas dengan hash sama atau nomor PO eksternal yang identik pernah diunggah untuk RS ini.</p>
                        </div>
                    </div>
                )}
                {discrepancyCount > 0 && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <Icon name="alert-circle" className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <div>
                            <p className="font-semibold">Terdeteksi {discrepancyCount} Baris Selisih Harga PO RS vs Kontrak Aktif PT MAS</p>
                            <p className="text-xs">Sistem otomatis mengunci Harga Kontrak aktif bulan ini agar PT MAS tidak mengalami selisih rugi dari PO harga lama.</p>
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
            <div className="grid gap-6 xl:grid-cols-12">
                {/* Sisi Kiri: Dokumen / Pesan Asli */}
                <div className="rounded-xl border border-line bg-white p-5 xl:col-span-4">
                    <div className="mb-3 flex items-center justify-between border-b border-line pb-3">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Dokumen / Sumber Asli</h2>
                            <p className="font-mono text-[11px] text-muted">{intake.original_filename || 'Teks Pesan Masuk'}</p>
                        </div>
                        {intake.has_file && intake.file_url && (
                            <a
                                href={intake.file_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 rounded-md border border-line px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50"
                            >
                                <Icon name="external" className="h-3.5 w-3.5" />
                                Buka Asli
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
                            title="Preview PDF PO"
                            className="mb-4 h-[360px] w-full rounded-lg border border-line"
                        />
                    )}

                    <div className="rounded-lg border border-line bg-slate-50 p-3.5">
                        <p className="mb-1.5 font-mono text-[10px] font-semibold uppercase tracking-wider text-muted">
                            Teks Mentah / Arsip Audit
                        </p>
                        <pre className="whitespace-pre-wrap break-words font-mono text-xs leading-relaxed text-slate-800">
                            {intake.raw_text || 'Berkas biner tersimpan aman di private storage.'}
                        </pre>
                    </div>
                </div>

                {/* Sisi Kanan: Form Verifikasi & Mapping */}
                <form onSubmit={handleApprove} className="rounded-xl border border-line bg-white p-5 xl:col-span-8">
                    <div className="mb-4 grid gap-4 border-b border-line pb-4 sm:grid-cols-3">
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Nomor PO Eksternal RS</label>
                            <input
                                type="text"
                                value={externalPo}
                                onChange={(e) => setExternalPo(e.target.value)}
                                className="w-full rounded-lg border border-line px-3 py-1.5 font-mono text-xs text-ink"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Tanggal Pengiriman</label>
                            <input
                                type="date"
                                value={deliveryDate}
                                onChange={(e) => setDeliveryDate(e.target.value)}
                                required
                                className="w-full rounded-lg border border-line px-3 py-1.5 text-xs text-ink"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Catatan Order</label>
                            <input
                                type="text"
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                placeholder="Catatan kirim / armada"
                                className="w-full rounded-lg border border-line px-3 py-1.5 text-xs text-ink"
                            />
                        </div>
                    </div>

                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-sm font-bold text-ink">Hasil Ekstraksi &amp; Pencocokan Katalog ({rows.length} baris)</h2>
                        <button
                            type="button"
                            onClick={addEmptyRow}
                            className="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                        >
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            Tambah Baris
                        </button>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[700px] text-left text-xs">
                            <thead className="border-b border-line bg-slate-50 font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th className="px-2.5 py-2">Nama di PO RS</th>
                                    <th className="px-2.5 py-2">SKU Katalog PT MAS</th>
                                    <th className="px-2.5 py-2 w-24">Qty</th>
                                    <th className="px-2.5 py-2 w-20">Satuan</th>
                                    <th className="px-2.5 py-2 w-32">Harga Kontrak</th>
                                    <th className="px-2.5 py-2 text-center">Alias RS</th>
                                    <th className="px-2.5 py-2 w-8"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {rows.map((row, idx) => {
                                    const badge = MATCH_BADGE[row.match_status];
                                    return (
                                        <tr key={idx} className={row.price_discrepancy ? 'bg-amber-50/50' : ''}>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    type="text"
                                                    value={row.raw_name}
                                                    onChange={(e) => updateRow(idx, 'raw_name', e.target.value)}
                                                    className="w-full rounded border border-line px-2 py-1 text-xs font-medium text-ink"
                                                    required
                                                />
                                                <div className="mt-1 flex flex-wrap items-center gap-1">
                                                    <Badge variant={badge.variant}>{badge.label}</Badge>
                                                    {row.price_discrepancy && row.po_unit_price !== null && (
                                                        <span className="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-800">
                                                            PO: {formatRupiah(row.po_unit_price)}
                                                        </span>
                                                    )}
                                                </div>
                                                <input
                                                    type="text"
                                                    value={row.notes}
                                                    onChange={(e) => updateRow(idx, 'notes', e.target.value)}
                                                    placeholder="Catatan item / potongan (opsional)"
                                                    className="mt-1.5 w-full rounded border border-line bg-slate-50/70 px-2 py-1 text-[11px] text-ink placeholder:text-muted"
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <select
                                                    value={row.ingredient_id ?? ''}
                                                    onChange={(e) => handleSelectSku(idx, e.target.value)}
                                                    className="w-full rounded border border-line bg-white px-2 py-1 text-xs text-ink"
                                                >
                                                    <option value="">-- Item Non-Katalog (Manual) --</option>
                                                    {catalog.map((sku) => (
                                                        <option key={sku.id} value={sku.id}>
                                                            {sku.name} ({sku.unit}) — {formatRupiah(sku.contract_price)}
                                                        </option>
                                                    ))}
                                                </select>
                                                {row.candidates.length > 0 && row.match_status !== 'exact_alias' && (
                                                    <div className="mt-1 flex flex-wrap gap-1">
                                                        {row.candidates.slice(0, 2).map((cand) => (
                                                            <button
                                                                key={cand.id}
                                                                type="button"
                                                                onClick={() => handleSelectSku(idx, String(cand.id))}
                                                                className="rounded border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-medium text-blue-700 hover:bg-blue-100"
                                                            >
                                                                Saran: {cand.name} ({cand.unit})
                                                            </button>
                                                        ))}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={row.quantity}
                                                    onChange={(e) => updateRow(idx, 'quantity', e.target.value)}
                                                    className="w-full rounded border border-line px-2 py-1 text-right font-mono text-xs tabular-nums"
                                                    required
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    type="text"
                                                    value={row.unit}
                                                    onChange={(e) => updateRow(idx, 'unit', e.target.value)}
                                                    className="w-full rounded border border-line px-2 py-1 font-mono text-xs"
                                                    required
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <input
                                                    type="number"
                                                    step="100"
                                                    min="0"
                                                    value={row.unit_sell_price}
                                                    readOnly={row.ingredient_id !== null}
                                                    onChange={(e) => {
                                                        if (row.ingredient_id !== null) return;
                                                        updateRow(idx, 'unit_sell_price', e.target.value);
                                                    }}
                                                    title={row.ingredient_id !== null ? 'Terkunci sesuai Harga Kontrak aktif PT MAS' : 'Isi harga manual untuk item non-katalog'}
                                                    className={`w-full rounded border px-2 py-1 text-right font-mono text-xs tabular-nums ${
                                                        row.ingredient_id !== null
                                                            ? 'border-blue-200 bg-blue-50/70 font-semibold text-blue-800 cursor-not-allowed'
                                                            : 'border-line bg-white text-ink'
                                                    }`}
                                                    required
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 text-center align-top">
                                                <input
                                                    type="checkbox"
                                                    checked={row.save_alias}
                                                    disabled={!row.ingredient_id}
                                                    onChange={(e) => updateRow(idx, 'save_alias', e.target.checked)}
                                                    title="Simpan padanan nama ini ke kamus alias RS"
                                                    className="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                                />
                                            </td>
                                            <td className="px-2.5 py-2.5 align-top">
                                                <button
                                                    type="button"
                                                    onClick={() => removeRow(idx)}
                                                    className="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                                    title="Hapus baris"
                                                >
                                                    <Icon name="trash" className="h-3.5 w-3.5" />
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <div className="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
                        <div>
                            <p className="text-xs font-medium text-muted">Estimasi Total Nota (Harga Kontrak PT MAS)</p>
                            <p className="text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(totalEstimate)}</p>
                        </div>
                        <div className="flex items-center gap-2.5">
                            {isLocked ? (
                                <Badge variant={intake.status === 'approved' ? 'success' : 'danger'}>
                                    {intake.status === 'approved' ? `Sudah Masuk Order (${intake.order_number ?? ''})` : 'Sudah Ditolak'}
                                </Badge>
                            ) : (
                                <>
                                    <button
                                        type="button"
                                        onClick={handleReject}
                                        className="rounded-lg border border-red-200 bg-white px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-50"
                                    >
                                        Tolak Draft
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={submitting || rows.length === 0}
                                        className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:opacity-50"
                                    >
                                        <Icon name="check" className="h-4 w-4" />
                                        {submitting ? 'Menyimpan...' : 'Setujui -> Masuk Order & Nota'}
                                    </button>
                                </>
                            )}
                        </div>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
