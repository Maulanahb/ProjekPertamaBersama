import { DateInput } from '@/Components/Forms/FormInputs';
import { useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate } from '@/lib/units';

interface Props {
    poNumber: string;
    today?: string;
    customer: {
        id: number;
        name: string;
        city?: string | null;
        nota_categories?: string[] | null;
        preferred_intake_channel: string;
    };
    apiEndpoint: string;
}

type OrderTab = 'file' | 'text' | 'api';

export default function CustomerCreateOrder({ poNumber, today, customer, apiEndpoint }: Props) {
    const { errors } = usePage().props;
    const todayIso = today || new Date().toISOString().slice(0, 10);
    const defaultTab: OrderTab =
        customer.preferred_intake_channel === 'text' ? 'text' : 'file';
    const [tab, setTab] = useState<OrderTab>(defaultTab);
    const defaultDeliveryDate = '';
    const [deliveryDate, setDeliveryDate] = useState(defaultDeliveryDate);
    const intakeForm = useForm<{
        source_type: string;
        delivery_date: string;
        nota_category: string;
        raw_text: string;
        file: File | null;
        notes: string;
    }>({
        source_type: defaultTab === 'text' ? 'text' : 'excel',
        delivery_date: defaultDeliveryDate,
        nota_category: '',
        raw_text: '',
        file: null,
        notes: '',
    });

    const categoryPresets = Array.from(new Set(['Pasien', 'Dokter', 'Karyawan', ...(customer.nota_categories ?? [])]));

    const renderPeruntukanField = (idPrefix: string) => (
        <div>
            <label htmlFor={`${idPrefix}-nota-category`} className="mb-1 block text-xs font-semibold text-ink">
                Peruntukan Nota (opsional)
            </label>
            <input
                id={`${idPrefix}-nota-category`}
                type="text"
                maxLength={40}
                value={intakeForm.data.nota_category}
                onChange={(e) => intakeForm.setData('nota_category', e.target.value)}
                placeholder="Contoh: Pasien, Dokter, Karyawan (atau isi per baris saat periksa ulang)"
                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
            />
            <div className="mt-2 flex flex-wrap gap-1.5">
                {categoryPresets.map((preset) => {
                    const active = intakeForm.data.nota_category.trim().toLowerCase() === preset.toLowerCase();
                    return (
                        <button
                            key={preset}
                            type="button"
                            aria-pressed={active}
                            onClick={() => intakeForm.setData('nota_category', active ? '' : preset)}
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
        </div>
    );

    const syncDeliveryDate = (iso: string) => {
        setDeliveryDate(iso);
        intakeForm.setData('delivery_date', iso);
    };

    const hasIntakeContent = tab === 'file' ? Boolean(intakeForm.data.file) : Boolean(intakeForm.data.raw_text.trim());
    const isIntakeDateValid = Boolean(intakeForm.data.delivery_date) && intakeForm.data.delivery_date >= todayIso;
    const isIntakeValid = hasIntakeContent && isIntakeDateValid;

    const handleSubmitIntake = (e: FormEvent) => {
        e.preventDefault();
        if (!isIntakeValid || intakeForm.processing) return;
        intakeForm.transform((data) => ({
            ...data,
        }));
        intakeForm.post('/portal/orders/intake', { forceFormData: true });
    };

    const intakeSubmit = (
        <div className="flex flex-wrap items-center justify-end gap-3">
            {!isIntakeValid && (
                <p id="intake-requirements" className="text-sm text-muted">
                    {!hasIntakeContent
                        ? tab === 'file'
                            ? 'Pilih berkas PO untuk melanjutkan.'
                            : 'Tempel teks pesanan untuk melanjutkan.'
                        : !intakeForm.data.delivery_date
                          ? 'Pilih tanggal kirim untuk melanjutkan.'
                          : `Tanggal kirim minimal hari ini (${formatCompactDate(todayIso)}).`}
                </p>
            )}
            <Button
                type="submit"
                disabled={!isIntakeValid || intakeForm.processing}
                aria-describedby={!isIntakeValid ? 'intake-requirements' : undefined}
            >
                <Icon name="search" className="h-4 w-4" />
                {intakeForm.processing ? 'Membaca PO...' : 'Baca dan Periksa PO'}
            </Button>
        </div>
    );

    return (
        <ErpLayout title="Kirim Pesanan Bahan">
            <PageHeader
                eyebrow={`Portal ${customer.name}`}
                title="Kirim Pesanan Bahan Makanan"
                subtitle="Pilih cara kirim yang paling nyaman untuk tim Anda — unggah dokumen PO, tempel daftar WA, atau integrasi API SIMRS."
            />

            {draftIntakes.length > 0 && (
                <div className="mb-4 rounded-xl border border-primary bg-mas-green-soft/60/70 p-4">
                    <div className="mb-2 flex items-center gap-2 text-xs font-bold text-blue-950">
                        <Icon name="pencil" className="h-4 w-4 text-mas-green" />
                        <span>{`Draf PO Menunggu Periksa Ulang (${draftIntakes.length})`}</span>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {draftIntakes.map((it) => (
                            <AppLink
                                key={it.id}
                                href={route('portal.intakes.review', it.id)}
                                routeName="portal.intakes.review"
                                className="min-h-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary flex items-center justify-between gap-2 rounded-lg border border-primary bg-white px-3 py-2 text-xs transition hover:border-primary-dark"
                            >
                                <div className="min-w-0">
                                    <span className="font-mono font-semibold text-ink">{it.external_po_number || `Draf #${it.id}`}</span>
                                    <span className="ml-2 text-muted">{`${it.original_filename || formatSourceType(it.source_type)} · ${it.items_count} item`}</span>
                                </div>
                                <span className="shrink-0 font-semibold text-mas-green">Periksa PO</span>
                            </AppLink>
                        ))}
                    </div>
                </div>
            )}

            <div className="mb-4 space-y-3">
                <ErrorSummary errors={{ ...errors, ...intakeForm.errors }} />
            </div>

            {/* 3 Mode Tabs */}
            <p className="mb-3 text-sm font-semibold">Tanggal input sistem · {formatCompactDate(todayIso)}</p>
            <div className="mb-5 grid gap-2 sm:grid-cols-3">
                {[
                    { key: 'file' as OrderTab, label: 'Unggah Berkas PO', sub: 'PDF · Foto · Excel · CSV', icon: 'inbox' },
                    { key: 'text' as OrderTab, label: 'Tempel Teks WA', sub: 'Tempel teks catatan belanja', icon: 'file' },
                    { key: 'api' as OrderTab, label: 'Integrasi SIMRS', sub: 'REST API + Bearer Token', icon: 'key' },
                ].map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        aria-pressed={tab === item.key}
                        onClick={() => {
                            setTab(item.key);
                            if (tab === 'file' && item.key !== 'file' && item.key !== 'text') {
                                intakeForm.setData('file', null);
                            }
                            if (item.key === 'text') {
                                intakeForm.setData({ ...intakeForm.data, source_type: 'text', file: null });
                            }
                            if (item.key === 'file') {
                                intakeForm.setData({
                                    ...intakeForm.data,
                                    source_type: intakeForm.data.source_type === 'text' ? 'excel' : intakeForm.data.source_type,
                                    raw_text: '',
                                });
                            }
                        }}
                        className={`min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 rounded-xl border p-3.5 text-left transition ${
                            tab === item.key
                                ? 'border-mas-green bg-mas-green-soft/60/70 ring-1 ring-mas-green'
                                : 'border-outline bg-white hover:bg-slate-50'
                        }`}
                    >
                        <div className="flex items-center gap-2">
                            <Icon name={item.icon} className={`h-4 w-4 ${tab === item.key ? 'text-mas-green' : 'text-slate-500'}`} />
                            <span className="text-sm font-bold text-ink">{item.label}</span>
                        </div>
                        <p className="mt-1 text-xs text-muted">{item.sub}</p>
                    </button>
                ))}
            </div>

            {tab === 'file' && (
                <form onSubmit={handleSubmitIntake} className="rounded-xl border border-line bg-white p-6 space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="file-po-number" className="mb-1 block text-xs font-semibold text-ink">Nomor PO otomatis</label>
                            <input id="file-po-number" readOnly value={poNumber} className="w-full rounded-lg border-line bg-slate-50 font-mono text-sm" />
                        </div>
                        <div>
                            <label htmlFor="file-date" className="mb-1 block text-xs font-semibold text-ink">
                                Tanggal Kirim *
                            </label>
                            <DateInput id="file-date" required min={todayIso}
                                value={deliveryDate}
                                onChange={syncDeliveryDate}
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    {renderPeruntukanField('file')}
                    <div>
                        <span className="mb-1 block text-xs font-semibold text-ink">Unggah Berkas PO (.pdf, .xlsx, .csv, .jpg, .png)</span>
                        <div className="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-3 focus-within:ring-2 focus-within:ring-primary">
                            <label
                                htmlFor="po-file"
                                className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-100"
                            >
                                <Icon name="inbox" className="h-3.5 w-3.5" />
                                Pilih Berkas PO
                            </label>
                            <input
                                id="po-file"
                                type="file"
                                className="sr-only"
                                accept=".pdf,.xlsx,.xls,.csv,.jpg,.jpeg,.png,.webp"
                                onChange={(e) => {
                                    const f = e.target.files?.[0] ?? null;
                                    intakeForm.setData((prev) => {
                                        if (!f) {
                                            return { ...prev, file: null };
                                        }
                                        const ext = f.name.split('.').pop()?.toLowerCase() ?? '';
                                        const nextSource =
                                            ext === 'pdf'
                                                ? 'pdf'
                                                : ['jpg', 'jpeg', 'png', 'webp'].includes(ext)
                                                  ? 'image'
                                                  : ext === 'csv'
                                                    ? 'csv'
                                                    : 'excel';
                                        return { ...prev, file: f, source_type: nextSource };
                                    });
                                }}
                            />
                            <span role="status" className="min-w-0 break-all text-xs text-muted">
                                {intakeForm.data.file?.name || 'Belum ada berkas dipilih'}
                            </span>
                        </div>
                    </div>
                    {intakeSubmit}
                </form>
            )}

            {tab === 'text' && (
                <form onSubmit={handleSubmitIntake} className="rounded-xl border border-line bg-white p-6 space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="text-po-number" className="mb-1 block text-xs font-semibold text-ink">Nomor PO otomatis</label>
                            <input id="text-po-number" readOnly value={poNumber} className="w-full rounded-lg border-line bg-slate-50 font-mono text-sm" />
                        </div>
                        <div>
                            <label htmlFor="text-date" className="mb-1 block text-xs font-semibold text-ink">
                                Tanggal Kirim *
                            </label>
                            <DateInput id="text-date" required min={todayIso}
                                value={deliveryDate}
                                onChange={syncDeliveryDate}
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    {renderPeruntukanField('text')}
                    <div>
                        <label htmlFor="po-text" className="mb-1 block text-xs font-semibold text-ink">Tempel Daftar Belanja / Pesan WA</label>
                        <textarea id="po-text"
                            rows={6}
                            value={intakeForm.data.raw_text}
                            onChange={(e) => intakeForm.setData('raw_text', e.target.value)}
                            placeholder={"Kirim besok pagi:\n- Ayam Dada 20 kg\n- Selada Keriting 10 ikat\n- Bawang Merah 4,5 kg"}
                            className="w-full rounded-lg border border-line p-3 font-mono text-xs"
                            required
                        />
                    </div>
                    {intakeSubmit}
                </form>
            )}

            {tab === 'api' && (
                <div className="rounded-xl border border-line bg-white p-6 space-y-4">
                    <h2 className="text-base font-bold text-ink">Integrasi Langsung SIMRS / ERP Rumah Sakit</h2>
                    <p className="text-sm text-muted">
                        Tim IT rumah sakit dapat menembakkan PO secara otomatis ke endpoint berikut menggunakan token Sanctum yang terikat ke profil rumah sakit Anda.
                    </p>
                    <div className="rounded-lg border border-line bg-slate-900 p-4 font-mono text-xs text-slate-100 overflow-x-auto">
                        <pre>{`POST ${apiEndpoint}
Authorization: Bearer <TOKEN_RS_ANDA>
Idempotency-Key: <KODE_UNIK_PO_ANDA>
Content-Type: application/json

{
  "external_po_number": "SIMRS-2026-12-001",
  "delivery_date": "${deliveryDate}",
  "items": [
    { "ingredient_id": 10, "quantity": 15.5, "notes": "potong sedang" }
  ]
}`}</pre>
                    </div>
                </div>
            )}
        </ErpLayout>
    );
}
