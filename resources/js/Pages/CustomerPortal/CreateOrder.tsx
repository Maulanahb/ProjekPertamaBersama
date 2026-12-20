import { DateInput } from '@/Components/Forms/FormInputs';
import { router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import Button from '@/Components/Ui/Button';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import type { CatalogSkuOption } from '@/types/ptmas';

interface Props {
    poNumber: string;
    today?: string;
    customer: {
        id: number;
        name: string;
        city?: string | null;
        preferred_intake_channel: string;
    };
    catalog: CatalogSkuOption[];
    repeatItems: Array<{ ingredient_id: number; quantity: number; notes: string }>;
    apiEndpoint: string;
}

type OrderTab = 'file' | 'text' | 'catalog' | 'api';

export default function CustomerCreateOrder({ poNumber, today, customer, catalog, repeatItems, apiEndpoint }: Props) {
    const { errors } = usePage().props;
    const todayIso = today || new Date().toISOString().slice(0, 10);
    const defaultTab: OrderTab =
        customer.preferred_intake_channel === 'text' ? 'text' : 'file';
    const [tab, setTab] = useState<OrderTab>(defaultTab);
    const [deliveryDate, setDeliveryDate] = useState(() => {
        const base = new Date(`${todayIso}T00:00:00Z`);
        base.setUTCDate(base.getUTCDate() + 1);
        return base.toISOString().slice(0, 10);
    });
    const [notes, setNotes] = useState('');
    const [catalogRows, setCatalogRows] = useState<Array<{ ingredient_id: string; quantity: string; notes: string }>>([
        { ingredient_id: '', quantity: '1', notes: '' },
    ]);
    const [submittingCatalog, setSubmittingCatalog] = useState(false);

    const intakeForm = useForm<{
        source_type: string;
        delivery_date: string;
        raw_text: string;
        file: File | null;
        notes: string;
    }>({
        source_type: defaultTab === 'text' ? 'text' : 'excel',
        delivery_date: '',
        raw_text: '',
        file: null,
        notes: '',
    });

    const skuOptions = useMemo(() => [
        ...catalog.map(sku => {
            const price = sku.contract_price;
            return {
                value: String(sku.id),
                label: `${sku.name} (${sku.unit})`,
                description: price == null ? undefined : formatRupiah(price),
                keywords: `${sku.name}|${sku.category ?? ''}`,
            };
        }),
    ], [catalog]);

    const catalogMap = useMemo(() => {
        const m = new Map<number, CatalogSkuOption>();
        for (const c of catalog) m.set(c.id, c);
        return m;
    }, [catalog]);

    const catalogItems = catalogRows.filter((row) => row.ingredient_id && parseFloat(row.quantity) > 0);
    const allSelectedPriced =
        catalogItems.length > 0 &&
        catalogItems.every((row) => {
            const sku = catalogMap.get(Number(row.ingredient_id));
            return sku !== undefined && Number.isFinite(sku.contract_price) && sku.contract_price >= 0;
        });
    const catalogTotal = catalogItems.reduce((sum, row) => {
        const sku = catalogMap.get(Number(row.ingredient_id));
        return sum + (sku?.contract_price ?? 0) * parseFloat(row.quantity);
    }, 0);
    const isCatalogDateValid = Boolean(deliveryDate) && deliveryDate >= todayIso;
    const isCatalogValid = allSelectedPriced && isCatalogDateValid;
    const hasIntakeContent = tab === 'file' ? Boolean(intakeForm.data.file) : Boolean(intakeForm.data.raw_text.trim());
    const isIntakeDateValid = Boolean(intakeForm.data.delivery_date) && intakeForm.data.delivery_date >= todayIso;
    const isIntakeValid = hasIntakeContent && isIntakeDateValid;

    const handleRepeatLast = () => {
        if (repeatItems.length === 0) return;
        setCatalogRows(
            repeatItems.map((it) => ({
                ingredient_id: String(it.ingredient_id),
                quantity: String(it.quantity),
                notes: it.notes,
            })),
        );
    };

    const handleSubmitCatalog = (e: FormEvent) => {
        e.preventDefault();
        if (!isCatalogValid || submittingCatalog) return;
        setSubmittingCatalog(true);
        router.post(
            '/portal/orders/catalog',
            {
                delivery_date: deliveryDate,
                notes: notes || null,
                items: catalogItems.map((row) => ({
                    ingredient_id: Number(row.ingredient_id),
                    quantity: parseFloat(row.quantity),
                    notes: row.notes || null,
                })),
            },
            { onFinish: () => setSubmittingCatalog(false) },
        );
    };

    const handleSubmitIntake = (e: FormEvent) => {
        e.preventDefault();
        if (!isIntakeValid || intakeForm.processing) return;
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
                subtitle="Pilih cara kirim yang paling nyaman untuk tim Anda — unggah dokumen PO, tempel daftar WA, pilih dari katalog harga kontrak, atau integrasi API SIMRS."
            />

            <div className="mb-4">
                <ErrorSummary errors={{ ...errors, ...intakeForm.errors }} />
            </div>

            {/* 4 Mode Tabs */}
            <div className="mb-5 grid gap-2 sm:grid-cols-4">
                {[
                    { key: 'file' as OrderTab, label: 'Unggah Berkas PO', sub: 'PDF · Foto · Excel · CSV', icon: 'inbox' },
                    { key: 'text' as OrderTab, label: 'Tempel Teks WA', sub: 'Tempel teks catatan belanja', icon: 'file' },
                    { key: 'catalog' as OrderTab, label: 'Katalog & Ulangi Pesanan', sub: 'Pilih SKU + harga kontrak', icon: 'cart' },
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
                                ? 'border-blue-600 bg-blue-50/70 ring-1 ring-blue-600'
                                : 'border-line bg-white hover:bg-slate-50'
                        }`}
                    >
                        <div className="flex items-center gap-2">
                            <Icon name={item.icon} className={`h-4 w-4 ${tab === item.key ? 'text-blue-700' : 'text-slate-500'}`} />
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
                                {intakeForm.data.delivery_date && (
                                    <span className="ml-2 font-normal text-muted">{` (${formatCompactDate(intakeForm.data.delivery_date)})`}</span>
                                )}
                            </label>
                            <DateInput id="file-date" required min={todayIso}
                                value={intakeForm.data.delivery_date}
                                onChange={(iso) => intakeForm.setData('delivery_date', iso)}
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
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
                                {intakeForm.data.delivery_date && (
                                    <span className="ml-2 font-normal text-muted">{` (${formatCompactDate(intakeForm.data.delivery_date)})`}</span>
                                )}
                            </label>
                            <DateInput id="text-date" required min={todayIso}
                                value={intakeForm.data.delivery_date}
                                onChange={(iso) => intakeForm.setData('delivery_date', iso)}
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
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

            {tab === 'catalog' && (
                <form onSubmit={handleSubmitCatalog} className="rounded-xl border border-line bg-white p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
                        <div className="grid flex-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label htmlFor="catalog-date" className="mb-1 block text-xs font-semibold text-ink">
                                    Tanggal Kirim
                                    {deliveryDate && (
                                        <span className="ml-2 font-normal text-muted">{` (${formatCompactDate(deliveryDate)})`}</span>
                                    )}
                                </label>
                                <DateInput id="catalog-date" min={todayIso}
                                    value={deliveryDate}
                                    onChange={setDeliveryDate}
                                    required
                                    className="w-full rounded-lg border border-line px-3 py-1.5 text-sm"
                                />
                            </div>
                            <div>
                                <label htmlFor="catalog-notes" className="mb-1 block text-xs font-semibold text-ink">Catatan</label>
                                <input id="catalog-notes"
                                    type="text"
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder="Jam terima / permintaan"
                                    className="w-full rounded-lg border border-line px-3 py-1.5 text-sm"
                                />
                            </div>
                        </div>
                        {repeatItems.length > 0 && (
                            <button
                                type="button"
                                onClick={handleRepeatLast}
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                            >
                                <Icon name="rotate-ccw" className="h-3.5 w-3.5" />
                                <span>{`Ulangi Pesanan Terakhir (${repeatItems.length} item)`}</span>
                            </button>
                        )}
                    </div>

                    <div className="space-y-2.5">
                        {catalogRows.map((row, idx) => {
                            const sku = catalogMap.get(Number(row.ingredient_id));
                            const sub = sku ? sku.contract_price * (parseFloat(row.quantity) || 0) : 0;
                            return (
                                <div key={idx} className="grid items-center gap-2 sm:grid-cols-12">
                                    <Combobox
                                        value={String(row.ingredient_id ?? '')}
                                        options={skuOptions}
                                        matchKeywordsOnly
                                        onValueChange={value => setCatalogRows(prev => prev.map((r, index) => index === idx ? { ...r, ingredient_id: value } : r))}
                                        searchPlaceholder="Cari nama barang atau kategori..."
                                        emptyText="Barang tidak ditemukan di katalog."
                                        className="sm:col-span-5 px-2 py-1.5 text-xs"
                                    />
                                    <input
                                        type="number"
                                        aria-label={`Jumlah barang baris ${idx + 1}`}
                                        step="0.001"
                                        min="0.001"
                                        value={row.quantity}
                                        onChange={(e) => setCatalogRows((prev) => prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)))}
                                        className="rounded-lg border border-line px-2.5 py-2 text-right font-mono text-xs sm:col-span-2"
                                        required
                                    />
                                    <input
                                        type="text"
                                        aria-label={`Catatan barang baris ${idx + 1}`}
                                        value={row.notes}
                                        onChange={(e) => setCatalogRows((prev) => prev.map((r, i) => (i === idx ? { ...r, notes: e.target.value } : r)))}
                                        placeholder="Catatan item"
                                        className="rounded-lg border border-line px-2.5 py-2 text-xs sm:col-span-3"
                                    />
                                    <div className="text-right font-mono text-xs font-semibold text-ink sm:col-span-1">
                                        {formatRupiah(sub)}
                                    </div>
                                    <div className="text-right sm:col-span-1">
                                        {catalogRows.length > 1 && (
                                            <button
                                                type="button"
                                                title="Hapus baris"
                                                aria-label="Hapus baris"
                                                onClick={() => setCatalogRows((prev) => prev.filter((_, i) => i !== idx))}
                                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center justify-center rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                            >
                                                <Icon name="trash" className="h-3.5 w-3.5" />
                                            </button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <button
                        type="button"
                        onClick={() => setCatalogRows((prev) => [...prev, { ingredient_id: '', quantity: '1', notes: '' }])}
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-line px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                    >
                        <Icon name="plus" className="h-3.5 w-3.5" />
                        Tambah Barang
                    </button>

                    <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
                        <div>
                            <p className="text-xs text-muted">Estimasi Total Harga Kontrak</p>
                            <p className="text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(catalogTotal)}</p>
                        </div>
                        <div className="flex flex-wrap items-center justify-end gap-3">
                            {!isCatalogValid && (
                                <p id="catalog-requirements" className="max-w-md text-sm text-muted">
                                    {!deliveryDate
                                        ? 'Pilih tanggal kirim sebelum mengirim pesanan.'
                                        : deliveryDate < todayIso
                                          ? `Tanggal kirim minimal hari ini (${formatCompactDate(todayIso)}).`
                                          : 'Pilih minimal 1 item katalog dengan jumlah lebih dari 0 dan harga aktif sebelum mengirim pesanan.'}
                                </p>
                            )}
                            <Button
                                type="submit"
                                disabled={!isCatalogValid || submittingCatalog}
                                aria-describedby={!isCatalogValid ? 'catalog-requirements' : undefined}
                            >
                                <Icon name="check" className="h-4 w-4" />
                                {submittingCatalog ? 'Mengirim...' : 'Kirim Pesanan Katalog'}
                            </Button>
                        </div>
                    </div>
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
