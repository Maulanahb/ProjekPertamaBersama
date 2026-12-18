import { router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { CatalogSkuOption } from '@/types/ptmas';

interface Props {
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

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function CustomerCreateOrder({ customer, catalog, repeatItems, apiEndpoint }: Props) {
    const { errors } = usePage().props;
    const defaultTab: OrderTab =
        customer.preferred_intake_channel === 'text' ? 'text' : 'file';
    const [tab, setTab] = useState<OrderTab>(defaultTab);
    const [deliveryDate, setDeliveryDate] = useState(
        new Date(Date.now() + 86400000).toISOString().slice(0, 10),
    );
    const [externalPo, setExternalPo] = useState('');
    const [notes, setNotes] = useState('');
    const [catalogRows, setCatalogRows] = useState<Array<{ ingredient_id: string; quantity: string; notes: string }>>([
        { ingredient_id: catalog[0] ? String(catalog[0].id) : '', quantity: '1', notes: '' },
    ]);
    const [submittingCatalog, setSubmittingCatalog] = useState(false);

    const intakeForm = useForm<{
        source_type: string;
        delivery_date: string;
        external_po_number: string;
        raw_text: string;
        file: File | null;
        notes: string;
    }>({
        source_type: defaultTab === 'text' ? 'text' : 'excel',
        delivery_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
        external_po_number: '',
        raw_text: '',
        file: null,
        notes: '',
    });

    const catalogMap = useMemo(() => {
        const m = new Map<number, CatalogSkuOption>();
        for (const c of catalog) m.set(c.id, c);
        return m;
    }, [catalog]);

    const catalogTotal = useMemo(
        () =>
            catalogRows.reduce((sum, r) => {
                const sku = catalogMap.get(Number(r.ingredient_id));
                const qty = parseFloat(r.quantity) || 0;
                return sum + (sku ? sku.contract_price * qty : 0);
            }, 0),
        [catalogRows, catalogMap],
    );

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
        setSubmittingCatalog(true);
        router.post(
            '/portal/orders/catalog',
            {
                delivery_date: deliveryDate,
                external_po_number: externalPo || null,
                notes: notes || null,
                items: catalogRows
                    .filter((r) => r.ingredient_id && parseFloat(r.quantity) > 0)
                    .map((r) => ({
                        ingredient_id: Number(r.ingredient_id),
                        quantity: parseFloat(r.quantity),
                        notes: r.notes || null,
                    })),
            },
            { onFinish: () => setSubmittingCatalog(false) },
        );
    };

    const handleSubmitIntake = (e: FormEvent) => {
        e.preventDefault();
        intakeForm.post('/portal/orders/intake', { forceFormData: true });
    };

    return (
        <ErpLayout title="Kirim Pesanan Bahan">
            <PageHeader
                eyebrow={`Portal ${customer.name}`}
                title="Kirim Pesanan Bahan Makanan"
                subtitle="Pilih cara kirim yang paling nyaman untuk tim Anda — upload dokumen PO, tempel daftar WA, pilih dari katalog harga kontrak, atau integrasi API SIMRS."
            />

            <div className="mb-4">
                <ErrorSummary errors={{ ...errors, ...intakeForm.errors }} />
            </div>

            {/* 4 Mode Tabs */}
            <div className="mb-5 grid gap-2 sm:grid-cols-4">
                {[
                    { key: 'file' as OrderTab, label: 'Upload File PO', sub: 'PDF · Foto · Excel · CSV', icon: 'inbox' },
                    { key: 'text' as OrderTab, label: 'Tempel Teks WA', sub: 'Copy-paste catatan belanja', icon: 'file' },
                    { key: 'catalog' as OrderTab, label: 'Katalog & Repeat', sub: 'Pilih SKU + harga kontrak', icon: 'cart' },
                    { key: 'api' as OrderTab, label: 'Integrasi SIMRS', sub: 'REST API + Bearer Token', icon: 'key' },
                ].map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        onClick={() => {
                            setTab(item.key);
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
                        className={`rounded-xl border p-3.5 text-left transition ${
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
                            <label className="mb-1 block text-xs font-semibold text-ink">Tanggal Kirim</label>
                            <input
                                type="date"
                                value={intakeForm.data.delivery_date}
                                onChange={(e) => intakeForm.setData('delivery_date', e.target.value)}
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Nomor PO Internal RS (Opsional)</label>
                            <input
                                type="text"
                                value={intakeForm.data.external_po_number}
                                onChange={(e) => intakeForm.setData('external_po_number', e.target.value)}
                                placeholder="Contoh: PO/RS/2026/12/088"
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold text-ink">Unggah File PO (.pdf, .xlsx, .csv, .jpg, .png)</label>
                        <input
                            type="file"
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
                            className="w-full rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-4 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white"
                            required
                        />
                    </div>
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={intakeForm.processing}
                            className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                        >
                            <Icon name="search" className="h-4 w-4" />
                            Ekstrak &amp; Crosscheck Tabel PO
                        </button>
                    </div>
                </form>
            )}

            {tab === 'text' && (
                <form onSubmit={handleSubmitIntake} className="rounded-xl border border-line bg-white p-6 space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Tanggal Kirim</label>
                            <input
                                type="date"
                                value={intakeForm.data.delivery_date}
                                onChange={(e) => intakeForm.setData('delivery_date', e.target.value)}
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Nomor PO (Opsional)</label>
                            <input
                                type="text"
                                value={intakeForm.data.external_po_number}
                                onChange={(e) => intakeForm.setData('external_po_number', e.target.value)}
                                placeholder="Contoh: WA-RS-001"
                                className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold text-ink">Tempel Daftar Belanja / Chat WA</label>
                        <textarea
                            rows={6}
                            value={intakeForm.data.raw_text}
                            onChange={(e) => intakeForm.setData('raw_text', e.target.value)}
                            placeholder={"Kirim besok pagi:\n- Ayam Dada 20 kg\n- Selada Keriting 10 ikat\n- Bawang Merah 4,5 kg"}
                            className="w-full rounded-lg border border-line p-3 font-mono text-xs"
                            required
                        />
                    </div>
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={intakeForm.processing}
                            className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                        >
                            <Icon name="search" className="h-4 w-4" />
                            Ekstrak &amp; Crosscheck Tabel Pesanan
                        </button>
                    </div>
                </form>
            )}

            {tab === 'catalog' && (
                <form onSubmit={handleSubmitCatalog} className="rounded-xl border border-line bg-white p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
                        <div className="grid flex-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">Tanggal Kirim</label>
                                <input
                                    type="date"
                                    value={deliveryDate}
                                    onChange={(e) => setDeliveryDate(e.target.value)}
                                    required
                                    className="w-full rounded-lg border border-line px-3 py-1.5 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">No. PO RS</label>
                                <input
                                    type="text"
                                    value={externalPo}
                                    onChange={(e) => setExternalPo(e.target.value)}
                                    placeholder="Opsional"
                                    className="w-full rounded-lg border border-line px-3 py-1.5 text-sm"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink">Catatan</label>
                                <input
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
                                className="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                            >
                                <Icon name="rotate-ccw" className="h-3.5 w-3.5" />
                                Salin Order Sebelumnya ({repeatItems.length} item)
                            </button>
                        )}
                    </div>

                    <div className="space-y-2.5">
                        {catalogRows.map((row, idx) => {
                            const sku = catalogMap.get(Number(row.ingredient_id));
                            const sub = sku ? sku.contract_price * (parseFloat(row.quantity) || 0) : 0;
                            return (
                                <div key={idx} className="grid items-center gap-2 sm:grid-cols-12">
                                    <select
                                        value={row.ingredient_id}
                                        onChange={(e) => setCatalogRows((prev) => prev.map((r, i) => (i === idx ? { ...r, ingredient_id: e.target.value } : r)))}
                                        className="rounded-lg border border-line bg-white px-2.5 py-2 text-xs sm:col-span-5"
                                        required
                                    >
                                        {catalog.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name} ({c.unit}) — {formatRupiah(c.contract_price)}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="number"
                                        step="0.001"
                                        min="0.001"
                                        value={row.quantity}
                                        onChange={(e) => setCatalogRows((prev) => prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)))}
                                        className="rounded-lg border border-line px-2.5 py-2 text-right font-mono text-xs sm:col-span-2"
                                        required
                                    />
                                    <input
                                        type="text"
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
                                                onClick={() => setCatalogRows((prev) => prev.filter((_, i) => i !== idx))}
                                                className="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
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
                        onClick={() => setCatalogRows((prev) => [...prev, { ingredient_id: catalog[0] ? String(catalog[0].id) : '', quantity: '1', notes: '' }])}
                        className="inline-flex items-center gap-1 rounded-lg border border-line px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                    >
                        <Icon name="plus" className="h-3.5 w-3.5" />
                        Tambah Barang
                    </button>

                    <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
                        <div>
                            <p className="text-xs text-muted">Estimasi Total Harga Kontrak</p>
                            <p className="text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(catalogTotal)}</p>
                        </div>
                        <button
                            type="submit"
                            disabled={submittingCatalog}
                            className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                        >
                            <Icon name="check" className="h-4 w-4" />
                            Kirim Pesanan Katalog
                        </button>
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
