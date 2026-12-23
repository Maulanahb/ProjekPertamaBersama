import { DateInput } from '@/Components/Forms/FormInputs';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getOrderIntakeStatus } from '@/lib/statuses';
import { formatCompactDate, formatCompactDateTime } from '@/lib/units';
import type { OrderIntakeRow, PtMasCustomerOption } from '@/types/ptmas';

interface Props {
    intakes: OrderIntakeRow[];
    customers: PtMasCustomerOption[];
    geminiEnabled: boolean;
    demoPresetsEnabled?: boolean;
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
    demoPresetsEnabled = false,
    filters,
    stats,
}: Props) {
    const [loadingPreset, setLoadingPreset] = useState<string | null>(null);
    const [createOpen, setCreateOpen] = useState(false);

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

    const mode = form.data.source_type === 'text' ? 'text' : 'file';
    const manualReason = form.processing ? 'PO sedang diproses.'
        : !customers.length ? 'Belum ada rumah sakit aktif.'
        : !form.data.customer_id ? 'Pilih rumah sakit pengirim terlebih dahulu.' : '';
    const processReason = manualReason || (mode === 'file'
        ? !form.data.file && 'Pilih berkas PO untuk diproses.'
        : !form.data.raw_text.trim() && 'Tempel pesan WhatsApp untuk diproses.');

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (processReason) return;
        form.transform(data => ({ ...data, raw_text: mode === 'text' ? data.raw_text : '' }));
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
        <ErpLayout title="Antrean Pesanan Masuk">
            {/* Header + 3 Kartu Ringkas di Pojok Kanan Atas */}
            <div className="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div className="min-w-0">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-primary">
                        Pesanan Masuk Rumah Sakit · PT MAS
                    </p>
                    <h1 className="mt-1 text-2xl font-bold tracking-tight text-ink">
                        Antrean Pesanan Masuk
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Tinjau antrean pesanan dari rumah sakit sebelum diproses, atau tambahkan pesanan baru.
                    </p>
                </div>

                <div className="flex flex-wrap items-stretch gap-3 lg:shrink-0 lg:justify-end">
                    <div className="grid grid-cols-3 gap-2.5">
                        <div className="min-w-[104px] rounded-xl border border-line bg-white px-3.5 py-2.5">
                            <p className="text-[10px] font-bold uppercase tracking-wider text-muted">Ditinjau</p>
                            <div className="mt-0.5 flex items-baseline gap-1.5">
                                <span className="text-xl font-bold text-amber-600 tabular-nums">{stats.needs_review}</span>
                                <span className="text-[11px] text-muted">siap proses</span>
                            </div>
                        </div>
                        <div className="min-w-[104px] rounded-xl border border-line bg-white px-3.5 py-2.5">
                            <p className="text-[10px] font-bold uppercase tracking-wider text-muted">Pesanan</p>
                            <div className="mt-0.5 flex items-baseline gap-1.5">
                                <span className="text-xl font-bold text-emerald-600 tabular-nums">{stats.approved}</span>
                                <span className="text-[11px] text-muted">nota dibuat</span>
                            </div>
                        </div>
                        <div className="min-w-[104px] rounded-xl border border-line bg-white px-3.5 py-2.5">
                            <p className="text-[10px] font-bold uppercase tracking-wider text-muted">Ditolak</p>
                            <div className="mt-0.5 flex items-baseline gap-1.5">
                                <span className="text-xl font-bold text-slate-600 tabular-nums">{stats.rejected}</span>
                                <span className="text-[11px] text-muted">arsip duplikat</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Daftar Antrean Pesanan (Prioritas Utama) */}
            <div className="rounded-[20px] border border-line bg-white overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4">
                    <div className="flex flex-wrap items-center gap-2.5">
                        <h2 className="text-base font-bold text-ink">Antrean Pesanan</h2>
                        <Badge variant={geminiEnabled ? 'success' : 'info'}>
                            <Icon name="activity" className="h-3.5 w-3.5" />
                            {geminiEnabled ? 'Gemini Vision Aktif' : 'Mode Parser Lokal'}
                        </Badge>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {[
                            { value: 'all', label: 'Semua' },
                            { value: 'needs_review', label: 'Perlu Ditinjau' },
                            { value: 'approved', label: 'Masuk Pesanan' },
                            { value: 'rejected', label: 'Ditolak' },
                        ].map((item) => {
                            const active = filters.status === item.value;
                            return (
                                <button
                                    key={item.value}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() =>
                                        router.get('/order-intakes', { status: item.value }, { preserveState: true })
                                    }
                                    className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 ${
                                        active
                                            ? 'bg-[#E4EDF9] text-[#24457A]'
                                            : 'border border-line bg-white text-muted hover:bg-[#F5F7FA] hover:text-ink'
                                    }`}
                                >
                                    {item.label}
                                </button>
                            );
                        })}
                        <Button type="button" size="sm" onClick={() => setCreateOpen(true)}>
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>Tambah Pesanan</span>
                        </Button>
                        <AppLink
                            href="/shopping-list"
                            routeName="shopping-list.index"
                            className="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-1.5 text-xs font-semibold text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <span>Lanjut ke Belanja</span>
                            <Icon name="arrow-right" className="h-3.5 w-3.5" />
                        </AppLink>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[780px] text-left text-sm">
                        <thead>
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
                                        Belum ada PO di antrean ini. Unggah berkas PO atau tempel pesan WhatsApp.
                                    </td>
                                </tr>
                            ) : (
                                intakes.map((row) => {
                                    const meta = getOrderIntakeStatus(row.status);
                                    return (
                                        <tr key={row.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="font-semibold text-ink">{row.customer_name}</div>
                                                <div className="text-xs text-muted">{formatCompactDateTime(row.created_at)} · oleh {row.uploader_name}</div>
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
                                            <td className="px-4 py-3 text-xs text-ink tabular-nums">{formatCompactDate(row.delivery_date)}</td>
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
                                                        className="inline-flex min-h-8 items-center rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary"
                                                    >
                                                        Lihat Pesanan &amp; Nota
                                                    </AppLink>
                                                ) : (
                                                    <AppLink
                                                        href={`/order-intakes/${row.id}/review`}
                                                        routeName="order-intakes.review"
                                                        className="inline-flex min-h-8 items-center rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary"
                                                    >
                                                        Tinjau Pesanan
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

            <Dialog open={createOpen} onOpenChange={(open) => { if (!form.processing) setCreateOpen(open); }}>
                <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                    <DialogTitle>Tambah Pesanan Baru</DialogTitle>
                    <DialogDescription className="mt-1">
                        Unggah berkas pesanan dari rumah sakit atau tempel langsung isi pesan WhatsApp.
                    </DialogDescription>

                    <div className="mt-4 inline-flex flex-wrap rounded-full border border-line bg-[#F5F7FA] p-1">
                        <button
                            type="button" aria-pressed={mode === 'file'}
                            onClick={() => {
                                if (form.data.source_type === 'text') form.setData('source_type', 'excel');
                            }}
                            className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 ${
                                mode === 'file' ? 'bg-[#E4EDF9] text-[#24457A]' : 'text-muted hover:text-ink'
                            }`}
                        >
                            Unggah PDF / Foto / Excel
                        </button>
                        <button
                            type="button" aria-pressed={mode === 'text'}
                            onClick={() => {
                                form.setData({ ...form.data, source_type: 'text', file: null });
                            }}
                            className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 ${
                                mode === 'text' ? 'bg-[#E4EDF9] text-[#24457A]' : 'text-muted hover:text-ink'
                            }`}
                        >
                            Tempel Teks WA
                        </button>
                    </div>

                    <form onSubmit={handleSubmit} className="mt-4 space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="po-customer" className="mb-1.5 block text-xs font-semibold text-ink">Rumah Sakit Pengirim</label>
                                <select id="po-customer"
                                    value={form.data.customer_id}
                                    onChange={(e) => form.setData('customer_id', e.target.value)}
                                    className="w-full rounded-[20px] border border-line bg-white px-4 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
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
                                <label htmlFor="po-delivery" className="mb-1 block text-xs font-semibold text-ink">Tanggal Pengiriman</label>
                                <DateInput id="po-delivery"
                                    value={form.data.delivery_date}
                                    onChange={(iso) => form.setData('delivery_date', iso)}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="po-number" className="mb-1 block text-xs font-semibold text-ink">
                                    Nomor PO Eksternal RS <span className="font-normal text-muted">(opsional, auto-baca)</span>
                                </label>
                                <input id="po-number"
                                    type="text"
                                    value={form.data.external_po_number}
                                    onChange={(e) => form.setData('external_po_number', e.target.value)}
                                    placeholder="Contoh: PO/RSB/2026/12/088"
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                />
                            </div>
                            <div>
                                <label htmlFor="po-source" className="mb-1 block text-xs font-semibold text-ink">Jenis Format Sumber</label>
                                <select id="po-source"
                                    value={form.data.source_type}
                                    onChange={(e) => {
                                        const source = e.target.value;
                                        form.setData({ ...form.data, source_type: source, file: source === 'text' ? null : form.data.file });
                                    }}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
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
                                <div className="flex flex-wrap items-center gap-3 rounded-[16px] border border-dashed border-line bg-[#F5F7FA]/60 p-4 focus-within:ring-2 focus-within:ring-primary">
                                    <label htmlFor="po-file" className="inline-flex min-h-8 cursor-pointer items-center rounded-full border border-line bg-white px-4 py-1.5 text-xs font-semibold text-ink transition-colors duration-150 hover:bg-[#F0F4F9]">
                                        Pilih Berkas PO
                                    </label>
                                    <input id="po-file" type="file" className="sr-only" aria-describedby="po-formats"
                                        accept=".pdf,.xlsx,.xls,.csv,.jpg,.jpeg,.png,.webp"
                                        onChange={(event) => handleFileChange(event.target.files?.[0] ?? null)} />
                                    <span role="status" className="min-w-0 break-all text-sm text-muted">
                                        {form.data.file?.name || 'Belum ada berkas dipilih'}
                                    </span>
                                </div>
                                <p id="po-formats" className="mt-1 text-xs text-muted">PDF, Excel, CSV, JPG, PNG, atau WebP.</p>
                                {form.errors.file && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.file}</p>
                                )}
                            </div>
                        ) : (
                            <div>
                                <label htmlFor="po-message" className="mb-1 block text-xs font-semibold text-ink">
                                    Tempel Daftar Belanja / Pesan WA
                                </label>
                                <textarea id="po-message"
                                    rows={5}
                                    value={form.data.raw_text}
                                    onChange={(e) => form.setData('raw_text', e.target.value)}
                                    placeholder={"PO/RSWH/2026/12/205\nKirim besok:\n- Ayam Dada 15 kg\n- Selada Keriting 5 ikat\n- Bawang Merah 3,5 kg\n- Sawi Hijau 4 kg @16500"}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 font-mono text-xs text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                />
                                {form.errors.raw_text && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.raw_text}</p>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap justify-end gap-3 pt-2">
                            <Button type="button" variant="outline" disabled={form.processing} onClick={() => setCreateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="button" variant="outline" disabled={!!manualReason} aria-describedby={manualReason ? 'po-reason' : undefined}
                                onClick={(event) => event.currentTarget.form?.reportValidity() && router.post('/order-intakes', {
                                    customer_id: form.data.customer_id, source_type: 'manual',
                                    delivery_date: form.data.delivery_date || null,
                                    external_po_number: form.data.external_po_number || null,
                                })}
                            >
                                Input manual atau pesan WA
                            </Button>
                            <Button type="submit" disabled={!!processReason} aria-describedby={processReason ? 'po-reason' : undefined}>
                                <Icon name="send" className="h-4 w-4" />
                                {form.processing ? 'Mengekstrak PO...' : geminiEnabled && ['image', 'pdf', 'text'].includes(form.data.source_type) ? 'Baca dengan Gemini' : 'Proses & Buka Layar Tinjau'}
                            </Button>
                        </div>
                        {processReason && <p id="po-reason" role="status" className="text-sm text-muted sm:text-right">{processReason}</p>}
                    </form>

                    {demoPresetsEnabled && (
                        <div className="mt-5 rounded-xl border border-blue-200 bg-blue-50/40 p-4">
                            <div className="mb-2 flex items-center gap-2">
                                <Icon name="clipboard" className="h-4 w-4 text-blue-700" />
                                <h3 className="text-xs font-bold text-ink">Simulasi Cepat 4 Format RS (Siap Demo)</h3>
                            </div>
                            <div className="space-y-2">
                                {loadingPreset && <p id="preset-reason" role="status" className="text-xs text-muted">Tunggu hingga simulasi PO selesai diproses.</p>}
                                {DEMO_PRESETS.map((preset) => (
                                    <button
                                        key={preset.key}
                                        type="button"
                                        disabled={loadingPreset !== null}
                                        aria-describedby={loadingPreset ? 'preset-reason' : undefined}
                                        onClick={() => runDemoPreset(preset.key)}
                                        className="flex min-h-8 w-full items-center justify-between gap-3 rounded-lg border border-line bg-white p-2.5 focus-visible:ring-2 focus-visible:ring-primary text-left transition hover:border-blue-400 hover:bg-blue-50/50 disabled:opacity-60"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <span className="rounded bg-blue-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-blue-700">
                                                    {preset.badge}
                                                </span>
                                                <span className="truncate text-xs font-semibold text-ink">{preset.title}</span>
                                            </div>
                                            <p className="mt-0.5 text-[11px] text-muted">{preset.desc}</p>
                                        </div>
                                        <Icon name="arrow" className="h-4 w-4 shrink-0 text-blue-600" />
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
