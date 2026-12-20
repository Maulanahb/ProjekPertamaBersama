import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { OrderIntakeRow, PtMasCustomerOption } from '@/types/ptmas';

interface Props {
    intakes: OrderIntakeRow[];
    customers: PtMasCustomerOption[];
    geminiEnabled: boolean;
    filters: { status: string };
    stats: {
        needs_review: number;
        approved: number;
        rejected: number;
    };
}

const SOURCE_LABELS: Record<string, string> = {
    pdf: 'PDF SIMRS',
    image: 'Foto / Gambar',
    text: 'Teks WA',
    excel: 'Excel (.xlsx)',
    csv: 'CSV',
    portal: 'Portal RS',
    api: 'API RS',
};

const STATUS_META: Record<string, { label: string; variant: BadgeVariant }> = {
    needs_review: { label: 'Perlu Review', variant: 'warning' },
    approved: { label: 'Masuk Order', variant: 'success' },
    rejected: { label: 'Ditolak', variant: 'danger' },
};

const DEMO_PRESETS = [
    {
        key: 'pdf_pasuruan',
        title: 'RSUD Bangil Pasuruan',
        badge: 'PDF',
        desc: 'PO SIMRS dengan selisih harga lama sawi & gurami',
    },
    {
        key: 'image_malang',
        title: 'RS Saiful Anwar Malang',
        badge: 'FOTO',
        desc: 'Foto catatan dapur + auto-alias selada keriting',
    },
    {
        key: 'text_kepanjen',
        title: 'RS Wava Husada Kepanjen',
        badge: 'TEKS WA',
        desc: 'Pesan grup WA desimal + item non-katalog',
    },
    {
        key: 'excel_bali',
        title: 'RS Kasih Ibu Denpasar',
        badge: 'EXCEL',
        desc: 'Rekap spreadsheet + harga kontrak khusus Bali',
    },
];

export default function OrderIntakesIndex({
    intakes,
    customers,
    geminiEnabled,
    filters,
    stats,
}: Props) {
    const [mode, setMode] = useState<'file' | 'text'>('file');
    const [loadingPreset, setLoadingPreset] = useState<string | null>(null);

    const form = useForm<{
        customer_id: string;
        source_type: string;
        delivery_date: string;
        external_po_number: string;
        raw_text: string;
        file: File | null;
        notes: string;
    }>({
        customer_id: '',
        source_type: 'excel',
        delivery_date: '',
        external_po_number: '',
        raw_text: '',
        file: null,
        notes: '',
    });

    const handleFileChange = (file: File | null) => {
        form.setData('file', file);
        if (!file) return;
        const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
        if (ext === 'pdf') form.setData('source_type', 'pdf');
        else if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) form.setData('source_type', 'image');
        else if (ext === 'csv') form.setData('source_type', 'csv');
        else form.setData('source_type', 'excel');
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/order-intakes', {
            forceFormData: true,
        });
    };

    const runDemoPreset = (presetKey: string) => {
        setLoadingPreset(presetKey);
        router.post(
            '/order-intakes/demo-preset',
            { preset: presetKey },
            { onFinish: () => setLoadingPreset(null) },
        );
    };

    return (
        <ErpLayout title="Intake PO Masuk">
            <PageHeader
                eyebrow="Smart Multi-Format Intake · PT MAS"
                title="Intake PO Masuk Rumah Sakit"
                subtitle="Terima PO dari PDF, foto nota, pesan WA, maupun Excel/CSV. Semua format dikonversi ke 1 struktur database order tanpa memaksa RS mengganti SOP mereka."
                actions={
                    <Badge variant={geminiEnabled ? 'success' : 'info'}>
                        <Icon name="activity" className="h-3.5 w-3.5" />
                        {geminiEnabled ? 'Gemini Vision Aktif' : 'Mode Parser Lokal + Preset'}
                    </Badge>
                }
            />

            {/* KPI Ringkas */}
            <div className="mb-6 grid gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Menunggu Review</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.needs_review}</p>
                    <p className="mt-0.5 text-xs text-muted">Draft siap diverifikasi &amp; dicocokkan</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Sudah Masuk Order</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.approved}</p>
                    <p className="mt-0.5 text-xs text-muted">Tersimpan di database seragam + Nota</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Ditolak / Duplikat</p>
                    <p className="mt-1 text-2xl font-bold text-slate-600 tabular-nums">{stats.rejected}</p>
                    <p className="mt-0.5 text-xs text-muted">Diarsipkan dengan bukti file asli</p>
                </div>
            </div>

            {/* Panel Aksi Cepat Demo 4 RS + Form Upload / Paste */}
            <div className="mb-6 grid gap-6 lg:grid-cols-12">
                {/* Form Upload / Paste WA */}
                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="text-base font-bold text-ink">Masukkan PO Baru ke Pipeline</h2>
                            <p className="text-xs text-muted">Unggah berkas dari RS atau tempel langsung isi chat WhatsApp.</p>
                        </div>
                        <div className="inline-flex rounded-lg border border-line bg-slate-50 p-1">
                            <button
                                type="button"
                                onClick={() => {
                                    setMode('file');
                                    if (form.data.source_type === 'text') form.setData('source_type', 'excel');
                                }}
                                className={`rounded-md px-3 py-1.5 text-xs font-semibold transition ${
                                    mode === 'file' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:text-ink'
                                }`}
                            >
                                Upload PDF / Foto / Excel
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    setMode('text');
                                    form.setData('source_type', 'text');
                                    form.setData('file', null);
                                }}
                                className={`rounded-md px-3 py-1.5 text-xs font-semibold transition ${
                                    mode === 'text' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:text-ink'
                                }`}
                            >
                                Tempel Teks WA
                            </button>
                        </div>
                    </div>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">Rumah Sakit Pengirim</label>
                                <select
                                    value={form.data.customer_id}
                                    onChange={(e) => form.setData('customer_id', e.target.value)}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                    required
                                >
                                    <option value="">Pilih rumah sakit</option>
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} {c.city ? `(${c.city})` : ''}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.customer_id && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.customer_id}</p>
                                )}
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">Tanggal Pengiriman</label>
                                <input
                                    type="date"
                                    value={form.data.delivery_date}
                                    onChange={(e) => form.setData('delivery_date', e.target.value)}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">
                                    Nomor PO Eksternal RS <span className="font-normal text-muted">(opsional, auto-baca)</span>
                                </label>
                                <input
                                    type="text"
                                    value={form.data.external_po_number}
                                    onChange={(e) => form.setData('external_po_number', e.target.value)}
                                    placeholder="Contoh: PO/RSB/2026/12/088"
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">Jenis Format Sumber</label>
                                <select
                                    value={form.data.source_type}
                                    onChange={(e) => form.setData('source_type', e.target.value)}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                >
                                    <option value="excel">Excel (.xlsx)</option>
                                    <option value="csv">CSV (.csv)</option>
                                    <option value="pdf">Dokumen PDF (SIMRS / Scan)</option>
                                    <option value="image">Foto Nota / Gambar (JPG/PNG)</option>
                                    <option value="text">Teks Pesan WhatsApp</option>
                                </select>
                            </div>
                        </div>

                        {mode === 'file' ? (
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">
                                    Berkas PO (.xlsx, .csv, .pdf, .jpg, .png)
                                </label>
                                <input
                                    type="file"
                                    accept=".pdf,.xlsx,.xls,.csv,.jpg,.jpeg,.png,.webp"
                                    onChange={(e) => handleFileChange(e.target.files?.[0] ?? null)}
                                    className="w-full rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-3 text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-blue-700"
                                />
                                {form.errors.file && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.file}</p>
                                )}
                            </div>
                        ) : (
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">
                                    Tempel Daftar Belanja / Chat WA
                                </label>
                                <textarea
                                    rows={5}
                                    value={form.data.raw_text}
                                    onChange={(e) => form.setData('raw_text', e.target.value)}
                                    placeholder={"PO-KPJ-205\nKirim besok:\n- Ayam Dada 15 kg\n- Selada Keriting 5 ikat\n- Bawang Merah 3,5 kg\n- Sawi Hijau 4 kg @16500"}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 font-mono text-xs text-ink focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                />
                                {form.errors.raw_text && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.raw_text}</p>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap justify-end gap-3">
                            <button type="button" disabled={!form.data.customer_id || form.processing}
                                onClick={() => router.post('/order-intakes', {
                                    customer_id: form.data.customer_id, source_type: 'manual',
                                    delivery_date: form.data.delivery_date || null,
                                    external_po_number: form.data.external_po_number || null,
                                })}
                                className="rounded-lg border border-line px-4 py-2 text-sm font-semibold disabled:opacity-50">
                                Input manual atau pesan WA
                            </button>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:opacity-50"
                            >
                                <Icon name="send" className="h-4 w-4" />
                                {form.processing ? 'Mengekstrak PO...' : geminiEnabled && ['image', 'pdf', 'text'].includes(form.data.source_type) ? 'Baca dengan Gemini' : 'Proses & Buka Layar Review'}
                            </button>
                        </div>
                    </form>
                </div>

                {/* 4 Preset Simulasi Demo Presentasi */}
                <div className="rounded-xl border border-blue-200 bg-blue-50/40 p-5 lg:col-span-5">
                    <div className="mb-3 flex items-center gap-2">
                        <Icon name="clipboard" className="h-4 w-4 text-blue-700" />
                        <h2 className="text-sm font-bold text-ink">Simulasi Cepat 4 Format RS (Siap Demo)</h2>
                    </div>
                    <p className="mb-4 text-xs text-muted">
                        Klik salah satu contoh PO nyata di bawah untuk langsung menguji pencocokan 294 SKU, kamus alias RS, dan deteksi selisih harga.
                    </p>
                    <div className="space-y-2.5">
                        {DEMO_PRESETS.map((preset) => (
                            <button
                                key={preset.key}
                                type="button"
                                disabled={loadingPreset !== null}
                                onClick={() => runDemoPreset(preset.key)}
                                className="flex w-full items-center justify-between gap-3 rounded-lg border border-line bg-white p-3 text-left transition hover:border-blue-400 hover:bg-blue-50/50 disabled:opacity-60"
                            >
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2">
                                        <span className="rounded bg-blue-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-blue-700">
                                            {preset.badge}
                                        </span>
                                        <span className="truncate text-sm font-semibold text-ink">{preset.title}</span>
                                    </div>
                                    <p className="mt-0.5 text-xs text-muted">{preset.desc}</p>
                                </div>
                                <Icon name="arrow" className="h-4 w-4 shrink-0 text-blue-600" />
                            </button>
                        ))}
                    </div>
                </div>
            </div>

            {/* Daftar Inbox Staging */}
            <div className="rounded-xl border border-line bg-white">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
                    <h2 className="text-base font-bold text-ink">Antrean Staging Intake (`order_intakes`)</h2>
                    <div className="flex flex-wrap items-center gap-2">
                        {[
                            { key: '', label: 'Semua' },
                            { key: 'needs_review', label: 'Perlu Review' },
                            { key: 'approved', label: 'Masuk Order' },
                            { key: 'rejected', label: 'Ditolak' },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => router.get('/order-intakes', tab.key ? { status: tab.key } : {}, { preserveState: true })}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                                    filters.status === tab.key
                                        ? 'bg-blue-600 text-white'
                                        : 'border border-line bg-white text-slate-600 hover:bg-slate-50'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[780px] text-left text-sm">
                        <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th className="px-4 py-3">Rumah Sakit</th>
                                <th className="px-4 py-3">Format &amp; Sumber</th>
                                <th className="px-4 py-3">No. PO RS</th>
                                <th className="px-4 py-3">Tgl Kirim</th>
                                <th className="px-4 py-3 text-right">Baris</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {intakes.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-4 py-8 text-center text-sm text-muted">
                                        Belum ada PO di kotak masuk staging. Unggah berkas atau klik simulasi 4 RS di atas.
                                    </td>
                                </tr>
                            ) : (
                                intakes.map((row) => {
                                    const meta = STATUS_META[row.status] ?? { label: row.status, variant: 'neutral' as BadgeVariant };
                                    return (
                                        <tr key={row.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="font-semibold text-ink">{row.customer_name}</div>
                                                <div className="text-xs text-muted">{row.created_at} · oleh {row.uploader_name}</div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="info">{SOURCE_LABELS[row.source_type] ?? row.source_type}</Badge>
                                                {row.original_filename && (
                                                    <div className="mt-1 max-w-[180px] truncate font-mono text-[11px] text-muted">
                                                        {row.original_filename}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-ink">
                                                {row.external_po_number || '-'}
                                                {row.is_duplicate && (
                                                    <div className="mt-1">
                                                        <Badge variant="danger">Indikasi Duplikat</Badge>
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-ink tabular-nums">{row.delivery_date || '-'}</td>
                                            <td className="px-4 py-3 text-right font-semibold tabular-nums">{row.items_count}</td>
                                            <td className="px-4 py-3">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                                {row.order_number && (
                                                    <div className="mt-1 font-mono text-[11px] text-blue-700">{row.order_number}</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {row.status === 'approved' && row.supply_order_id ? (
                                                    <AppLink
                                                        href={`/supply-orders/${row.supply_order_id}`}
                                                        routeName="supply-orders.show"
                                                        className="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                                                    >
                                                        Lihat Order &amp; Nota
                                                    </AppLink>
                                                ) : (
                                                    <AppLink
                                                        href={`/order-intakes/${row.id}/review`}
                                                        routeName="order-intakes.review"
                                                        className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"
                                                    >
                                                        Review &amp; Cocokkan
                                                    </AppLink>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}
