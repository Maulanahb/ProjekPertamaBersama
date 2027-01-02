import { DateInput, RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useRef, useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getOrderIntakeStatus } from '@/lib/statuses';
import { formatCompactDate, formatCompactDateTime } from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';
import type { OrderIntakeRow, PtMasCustomerOption } from '@/types/ptmas';

interface Props {
    today: string;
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
    today, intakes,
    customers,
    geminiEnabled,
    demoPresetsEnabled = false,
    filters,
    stats,
}: Props) {
    const [loadingPreset, setLoadingPreset] = useState<string | null>(null);
    const [validationNotice, setValidationNotice] = useState<{
        field: 'customer_id' | 'file' | 'raw_text';
        message: string;
    } | null>(null);
    const rawTextRef = useRef<HTMLTextAreaElement | null>(null);

    const customerOptions = useMemo<ComboboxOption[]>(
        () =>
            customers.map((c) => ({
                value: String(c.id),
                label: c.city ? `${c.name} (${c.city})` : c.name,
                keywords: `${c.name} ${c.city ?? ''}`,
            })),
        [customers],
    );

    const form = useForm<{
        customer_id: string;
        source_type: string;
        delivery_date: string;
        external_po_number: string;
        nota_category: string;
        raw_text: string;
        file: File | null;
        notes: string;
    }>({
        customer_id: '',
        source_type: 'excel',
        delivery_date: '',
        external_po_number: '',
        nota_category: '',
        raw_text: '',
        file: null,
        notes: '',
    });

    const manualDraftData = useMemo(
        () => ({
            customer_id: form.data.customer_id,
            source_type: form.data.source_type,
            delivery_date: form.data.delivery_date,
            external_po_number: form.data.external_po_number,
            nota_category: form.data.nota_category,
            raw_text: form.data.raw_text,
            notes: form.data.notes,
        }),
        [
            form.data.customer_id,
            form.data.source_type,
            form.data.delivery_date,
            form.data.external_po_number,
            form.data.nota_category,
            form.data.raw_text,
            form.data.notes,
        ],
    );

    const manualDraftDirty =
        manualDraftData.customer_id !== '' ||
        manualDraftData.source_type !== 'excel' ||
        manualDraftData.delivery_date !== '' ||
        manualDraftData.external_po_number !== '' ||
        manualDraftData.nota_category !== '' ||
        manualDraftData.raw_text !== '' ||
        manualDraftData.notes !== '';

    const { clearDraft: clearManualDraft, notice: manualDraftNotice } =
        useFormDraft<typeof manualDraftData>({
            key: 'order-intake:manual-create',
            data: manualDraftData,
            dirty: manualDraftDirty,
            hasFiles: true,
            restore: (saved) => {
                if (!saved || typeof saved !== 'object') {
                    return;
                }
                form.setData((prev) => ({
                    ...prev,
                    customer_id:
                        typeof saved.customer_id === 'string'
                            ? saved.customer_id
                            : prev.customer_id,
                    source_type:
                        typeof saved.source_type === 'string'
                            ? saved.source_type
                            : prev.source_type,
                    delivery_date:
                        typeof saved.delivery_date === 'string'
                            ? saved.delivery_date
                            : prev.delivery_date,
                    external_po_number:
                        typeof saved.external_po_number === 'string'
                            ? saved.external_po_number
                            : prev.external_po_number,
                    nota_category:
                        typeof saved.nota_category === 'string'
                            ? saved.nota_category
                            : prev.nota_category,
                    raw_text:
                        typeof saved.raw_text === 'string'
                            ? saved.raw_text
                            : prev.raw_text,
                    notes:
                        typeof saved.notes === 'string'
                            ? saved.notes
                            : prev.notes,
                    file: prev.file,
                }));
            },
            onDiscard: () => {
                form.reset();
            },
        });


    const handleFileChange = (file: File | null) => {
        form.setData('file', file);
        if (file && validationNotice?.field === 'file') {
            setValidationNotice(null);
        }
        if (!file) return;
        const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
        if (ext === 'pdf') form.setData('source_type', 'pdf');
        else if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) form.setData('source_type', 'image');
        else if (ext === 'csv') form.setData('source_type', 'csv');
        else form.setData('source_type', 'excel');
    };

    const mode = form.data.source_type === 'text' ? 'text' : 'file';

    const requireCustomer = (): boolean => {
        if (!customers.length) {
            setValidationNotice({
                field: 'customer_id',
                message: 'Belum ada rumah sakit aktif. Tambahkan rumah sakit terlebih dahulu.',
            });
            return false;
        }
        if (!form.data.customer_id) {
            setValidationNotice({
                field: 'customer_id',
                message: 'Rumah sakit pengirim belum diisi. Pilih rumah sakit terlebih dahulu sebelum melanjutkan.',
            });
            const el = document.getElementById('po-customer');
            el?.focus();
            el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return false;
        }
        return true;
    };

    const handleManualSubmit = () => {
        if (form.processing) return;
        if (!requireCustomer()) return;
        setValidationNotice(null);
        router.post(
            '/order-intakes',
            {
                customer_id: form.data.customer_id,
                source_type: 'manual',
                delivery_date: form.data.delivery_date || null,
                external_po_number: form.data.external_po_number || null,
                nota_category: form.data.nota_category || null,
            },
            {
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } })
                        .flash;
                    if (!flash?.error) {
                        clearManualDraft();
                    }
                },
            },
        );
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (form.processing) return;
        if (!requireCustomer()) return;

        if (mode === 'file' && !form.data.file) {
            setValidationNotice({
                field: 'file',
                message: 'Berkas PO belum dipilih. Unggah file PDF, foto, Excel, atau CSV terlebih dahulu.',
            });
            return;
        }

        if (mode === 'text' && !form.data.raw_text.trim()) {
            setValidationNotice({
                field: 'raw_text',
                message: 'Pesan WhatsApp masih kosong. Tempel daftar pesanan terlebih dahulu.',
            });
            rawTextRef.current?.focus();
            return;
        }

        setValidationNotice(null);
        form.transform(data => ({ ...data, raw_text: mode === 'text' ? data.raw_text : '' }));
        form.post('/order-intakes', {
            forceFormData: true,
            onSuccess: (page) => {
                const flash = (page.props as { flash?: { error?: string } })
                    .flash;
                if (!flash?.error) {
                    clearManualDraft();
                }
            },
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
        <ErpLayout title="Pesanan (PO) Masuk">
            <PageHeader
                eyebrow="Smart Multi-Format PO · PT MAS"
                title="Pesanan (PO) Masuk"
                subtitle="Unggah PO dari rumah sakit atau tempel pesan WhatsApp, lalu periksa hasilnya sebelum membuat order."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" href="/admin/price-periods" routeName="admin.price-periods.index">
                            <Icon name="file" className="h-3.5 w-3.5" />
                            <span>Harga Jual per RS</span>
                        </Button>
                        <Badge variant={geminiEnabled ? 'success' : 'info'}>
                            <Icon name="activity" className="h-3.5 w-3.5" />
                            {geminiEnabled ? 'Gemini Vision Aktif' : 'Mode Parser Lokal'}
                        </Badge>
                    </div>
                }
            />

            {/* KPI Ringkas */}
            <div className="mb-6 grid gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Menunggu Ditinjau</p>
                    <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.needs_review}</p>
                    <p className="mt-0.5 text-xs text-muted">Draf siap diverifikasi &amp; dicocokkan</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Sudah Masuk Pesanan</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.approved}</p>
                    <p className="mt-0.5 text-xs text-muted">Pesanan dan nota sudah dibuat</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Ditolak / Duplikat</p>
                    <p className="mt-1 text-2xl font-bold text-slate-600 tabular-nums">{stats.rejected}</p>
                    <p className="mt-0.5 text-xs text-muted">Diarsipkan dengan bukti file asli</p>
                </div>
            </div>

            {/* Panel Aksi Cepat Demo 4 RS + Form Upload / Paste */}
            <div className="mb-6 grid gap-6 lg:grid-cols-12">
                {/* Form Upload / Paste WA — format disamakan dengan Input PO Portal RS */}
                <div className={`min-w-0 rounded-[20px] border border-line bg-white p-6 ${demoPresetsEnabled ? 'lg:col-span-7' : 'lg:col-span-12'}`}>
                    <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                            <span className="grid size-7 place-items-center rounded-full bg-primary text-sm font-bold text-white">1</span>
                            <span>Pilih cara masukkan PO</span>
                        </h2>
                        <div className="flex items-center gap-2.5 rounded-lg bg-blue-50 px-3 py-2 text-blue-950 ring-1 ring-inset ring-blue-200">
                            <Icon name="calendar" className="size-4 shrink-0 text-primary" />
                            <span className="text-xs text-blue-900">Tanggal pesanan</span>
                            <time dateTime={today} className="border-l border-blue-200 pl-2.5 text-xs font-bold tabular-nums sm:text-sm">
                                {formatCompactDate(today)}
                            </time>
                        </div>
                    </div>

                    <div className="mb-5 grid gap-3 sm:grid-cols-2">
                        {[
                            { key: 'file' as const, label: 'Unggah Berkas PO', sub: 'Excel · PDF · Foto · CSV', icon: 'inbox' },
                            { key: 'text' as const, label: 'Tempel Teks WA', sub: 'Salin & tempel daftar pesanan WhatsApp', icon: 'file' },
                        ].map((item) => {
                            const isSelected = mode === item.key;
                            return (
                                <button
                                    key={item.key}
                                    type="button"
                                    aria-pressed={isSelected}
                                    onClick={() => {
                                        if (item.key === 'text') {
                                            form.setData({ ...form.data, source_type: 'text', file: null });
                                        } else {
                                            form.setData({
                                                ...form.data,
                                                source_type: form.data.source_type === 'text' ? 'excel' : form.data.source_type,
                                            });
                                        }
                                    }}
                                    className={`min-h-14 cursor-pointer rounded-card border p-4 text-left shadow-card transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 ${
                                        isSelected
                                            ? 'border-primary/50 bg-primary-soft/45 ring-2 ring-primary/10'
                                            : 'border-line bg-white hover:border-outline'
                                    }`}
                                >
                                    <div className="flex items-center gap-2.5">
                                        <span
                                            className={`inline-flex h-8 w-8 items-center justify-center rounded-lg ${
                                                isSelected ? 'bg-primary text-white' : 'bg-surface-low text-muted'
                                            }`}
                                        >
                                            <Icon name={item.icon} className="h-4 w-4" />
                                        </span>
                                        <span className="text-sm font-semibold text-ink">{item.label}</span>
                                    </div>
                                    <p className="mt-1.5 pl-[42px] text-xs text-muted">{item.sub}</p>
                                </button>
                            );
                        })}
                    </div>

                    {manualDraftNotice}

                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm font-semibold text-ink">2. Isi Tujuan RS, Rencana Kirim &amp; Sumber PO</p>
                        <RequiredFieldsLegend />
                    </div>

                    <form onSubmit={handleSubmit} noValidate className="space-y-4">
                        {validationNotice && (
                            <div
                                role="alert"
                                className="flex items-start gap-2.5 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-xs font-medium text-danger-text"
                            >
                                <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                                <span className="flex-1">{validationNotice.message}</span>
                                <button
                                    type="button"
                                    aria-label="Tutup peringatan"
                                    onClick={() => setValidationNotice(null)}
                                    className="rounded p-0.5 text-danger-text/80 hover:bg-danger-border/40"
                                >
                                    <Icon name="close" className="h-3.5 w-3.5" />
                                </button>
                            </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="po-customer" className="mb-1.5 block text-xs font-semibold text-ink">
                                    Rumah Sakit Pengirim <span className="text-danger-text" aria-hidden="true">*</span>
                                </label>
                                <Combobox
                                    id="po-customer"
                                    value={form.data.customer_id}
                                    options={customerOptions}
                                    clearable
                                    required
                                    aria-invalid={Boolean(form.errors.customer_id || validationNotice?.field === 'customer_id')}
                                    aria-describedby={form.errors.customer_id || validationNotice?.field === 'customer_id' ? 'po-customer-error' : undefined}
                                    onValueChange={(nextId) => {
                                        form.setData({
                                            ...form.data,
                                            customer_id: nextId,
                                            nota_category: '',
                                        });
                                        if (nextId && validationNotice?.field === 'customer_id') {
                                            setValidationNotice(null);
                                        }
                                    }}
                                    placeholder="Cari & pilih rumah sakit..."
                                    emptyText="Rumah sakit tidak ditemukan."
                                    className={`py-2 text-sm ${
                                        form.errors.customer_id || validationNotice?.field === 'customer_id'
                                            ? 'border-danger-text ring-2 ring-danger-border'
                                            : ''
                                    }`}
                                />
                                {(form.errors.customer_id || validationNotice?.field === 'customer_id') && (
                                    <p id="po-customer-error" className="mt-1 text-xs font-medium text-danger-text">
                                        {form.errors.customer_id || validationNotice?.message}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="po-delivery" className="mb-1.5 block text-xs font-semibold text-ink">Rencana Kirim</label>
                                <DateInput
                                    id="po-delivery"
                                    value={form.data.delivery_date}
                                    onChange={(iso) => form.setData('delivery_date', iso)}
                                    className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                />
                            </div>
                        </div>

                        <label className="block text-xs font-semibold text-ink">
                            Peruntukan (opsional)
                            <input
                                maxLength={40}
                                className="mt-1 block w-full rounded-lg border border-line px-3 py-2 text-sm"
                                placeholder="Contoh: Pasien, Karyawan, Dapur lantai 2"
                                value={form.data.nota_category}
                                onChange={(e) => form.setData('nota_category', e.target.value)}
                            />
                        </label>

                        {mode === 'file' ? (
                            <div>
                                <span id="admin-po-file-label" className="mb-1.5 block text-xs font-semibold text-ink">
                                    Unggah Berkas PO (.pdf, .xlsx, .csv, .jpg, .png) <span className="text-danger-text" aria-hidden="true">*</span>
                                </span>
                                <div className="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-outline bg-slate-50 px-3 py-3 focus-within:ring-2 focus-within:ring-primary">
                                    <input
                                        id="po-file"
                                        type="file"
                                        className="peer sr-only"
                                        aria-labelledby="admin-po-file-label admin-po-file-trigger"
                                        aria-describedby="po-formats"
                                        accept=".pdf,.xlsx,.xls,.csv,.jpg,.jpeg,.png,.webp"
                                        onChange={(event) => handleFileChange(event.target.files?.[0] ?? null)}
                                    />
                                    <label
                                        id="admin-po-file-trigger"
                                        htmlFor="po-file"
                                        className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-100 peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                                    >
                                        <Icon name="inbox" className="h-3.5 w-3.5" />
                                        Pilih Berkas PO
                                    </label>
                                    <span role="status" className="min-w-0 break-all text-xs text-muted">
                                        {form.data.file?.name || 'Belum ada berkas dipilih'}
                                    </span>
                                </div>
                                <p id="po-formats" className="mt-1 text-xs text-muted">Format otomatis terdeteksi: PDF, Excel, CSV, JPG, PNG, atau WebP.</p>
                                {form.errors.file && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.file}</p>
                                )}
                            </div>
                        ) : (
                            <div>
                                <label htmlFor="po-message" className="mb-1.5 block text-xs font-semibold text-ink">
                                    Tempel Daftar Belanja / Pesan WA <span className="text-danger-text" aria-hidden="true">*</span>
                                </label>
                                <textarea
                                    ref={rawTextRef}
                                    id="po-message"
                                    rows={6}
                                    value={form.data.raw_text}
                                    aria-invalid={Boolean(form.errors.raw_text || validationNotice?.field === 'raw_text')}
                                    onChange={(e) => {
                                        form.setData('raw_text', e.target.value);
                                        if (e.target.value.trim() && validationNotice?.field === 'raw_text') {
                                            setValidationNotice(null);
                                        }
                                    }}
                                    placeholder={"PO/RSWH/2026/12/205\nKirim besok:\n- Ayam Dada 15 kg\n- Selada Keriting 5 ikat\n- Bawang Merah 3,5 kg\n- Sawi Hijau 4 kg @16500"}
                                    className="w-full rounded-lg border border-outline bg-white px-3 py-2 font-mono text-xs text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                />
                                {form.errors.raw_text && (
                                    <p className="mt-1 text-xs text-red-600">{form.errors.raw_text}</p>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            <p className="text-xs text-muted">
                                Nomor PO dibuat otomatis sesuai RS saat masuk layar tinjau.
                            </p>
                            <div className="flex flex-wrap justify-end gap-2.5">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={handleManualSubmit}
                                >
                                    Buat Manual Tanpa Berkas
                                </Button>
                                <Button type="submit" disabled={form.processing}>
                                    <Icon name="search" className="h-4 w-4" />
                                    {form.processing ? 'Membaca PO...' : 'Baca dan Periksa PO'}
                                </Button>
                            </div>
                        </div>
                    </form>
                </div>

                {demoPresetsEnabled && (
                    <div className="rounded-xl border border-blue-200 bg-blue-50/40 p-5 lg:col-span-5">
                        <div className="mb-3 flex items-center gap-2">
                            <Icon name="clipboard" className="h-4 w-4 text-blue-700" />
                            <h2 className="text-sm font-bold text-ink">Simulasi Cepat 4 Format RS (Siap Demo)</h2>
                        </div>
                        <p className="mb-4 text-xs text-muted">
                            Klik salah satu contoh PO nyata di bawah untuk langsung menguji pencocokan 294 SKU, kamus alias RS, dan deteksi selisih harga.
                        </p>
                        <div className="space-y-2.5">
                            {loadingPreset && <p id="preset-reason" role="status" className="text-sm text-muted">Tunggu hingga simulasi PO selesai diproses.</p>}
                            {DEMO_PRESETS.map((preset) => (
                                <button
                                    key={preset.key}
                                    type="button"
                                    disabled={loadingPreset !== null}
                                    aria-describedby={loadingPreset ? 'preset-reason' : undefined}
                                    onClick={() => runDemoPreset(preset.key)}
                                    className="flex min-h-8 w-full items-center justify-between gap-3 rounded-lg border border-line bg-white p-3 focus-visible:ring-2 focus-visible:ring-primary text-left transition hover:border-blue-400 hover:bg-blue-50/50 disabled:opacity-60"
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
                )}
            </div>

            {/* Daftar Inbox Staging */}
            <div className="rounded-[20px] border border-line bg-white overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4">
                    <h2 className="text-base font-bold text-ink">Antrean Pesanan (PO)</h2>
                    <div className="flex flex-wrap items-center gap-2">
                        {['', 'needs_review', 'approved', 'rejected'].map((status) => (
                            <button
                                key={status}
                                type="button" aria-pressed={filters.status === status}
                                onClick={() => router.get('/order-intakes', status ? { status } : {}, { preserveState: true })}
                                className={`min-h-8 focus-visible:ring-2 focus-visible:ring-primary rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 ${
                                    filters.status === status
                                        ? 'bg-[#E4EDF9] text-[#24457A]'
                                        : 'border border-line bg-white text-muted hover:bg-[#F5F7FA] hover:text-ink'
                                }`}
                            >
                                {status ? getOrderIntakeStatus(status).label : 'Semua'}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[780px] text-left text-sm">
                        <thead>
                            <tr>
                                <th className="px-4 py-3">Rumah Sakit</th>
                                <th className="px-4 py-3">Format &amp; Sumber</th>
                                <th className="px-4 py-3">Nomor PO</th>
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
                                                {row.po_number || row.external_po_number || '-'}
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
                                                        Tinjau PO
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
