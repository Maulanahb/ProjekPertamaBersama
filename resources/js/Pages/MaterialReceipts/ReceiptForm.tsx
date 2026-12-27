import { useForm } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';
import { getCsrfToken } from '@/lib/navigation';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FORM_INPUT_CLASS, FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { convertUnitFactor } from '@/lib/units';
import type { ReceiptCreateProps, ReceiptEditProps, ReceiptItem } from '@/types/inventory';

export default function ReceiptForm(props: ReceiptCreateProps | ReceiptEditProps) {
    const { purchaseOrders, suppliers, activeIngredients, conditions } = props;
    const receipt = 'receipt' in props ? props.receipt : null;
    const poId = 'selectedPoId' in props ? props.selectedPoId : props.receipt.purchase_order_id;
    const selectedPo = purchaseOrders.find((po) => po.id === poId);
    const title = receipt ? `Ubah Draf ${receipt.receipt_number}` : 'Catat Pembelian';
    const blankRow = (): ReceiptItem => ({
        ingredient_id: '',
        good_quantity: 1,
        damaged_quantity: 0,
        damaged_condition: conditions[0]?.value ?? 'rusak',
        unit: '',
        unit_price: '',
        notes: '',
    });
    const shopping = 'shoppingItems' in props ? props.shoppingItems : [];
    const needs = new Map(shopping.map(item => [item.ingredient_id, item.bought]));
    const [simple, setSimple] = useState(shopping.length > 0);
    const initialItems = 'initialItems' in props ? props.initialItems : selectedPo?.items ??
        shopping.map((item) => ({ ...blankRow(), ...item, good_quantity: item.bought ?? '' }));
    const [submissionId] = useState(() => Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join(''));
    const form = useForm({
        submission_id: submissionId,
        separate_purchase: false,
        purchase_order_id: String((receipt ? poId : selectedPo?.id) ?? ''),
        supplier_id: String((receipt ? receipt.supplier_id : selectedPo?.vendor_id) ?? ''),
        shop: receipt?.shop ?? '',
        source: receipt?.purchase_review?.source ?? 'manual',
        checked_difference: false,
        evidence: null as File | null,
        invoice_total: String(receipt?.purchase_review?.total ?? ''),
        purchase_date: 'today' in props ? (selectedPo?.order_date ?? props.today) : (props.receipt.purchase_date ?? ''),
        receipt_date: 'today' in props ? props.today : (props.receipt.receipt_date ?? ''),
        notes: receipt?.notes ?? '',
        items: initialItems?.length ? initialItems : [blankRow()],
    });
    const { data, setData, errors, processing } = form;
    const [reading,setReading]=useState(false);
    const [notice,setNotice]=useState('');
    const subtotal=(row:ReceiptItem)=>Math.round(Number(row.bought || (Number(row.good_quantity)+Number(row.damaged_quantity))) * Number(row.unit_price)*100)/100;
    const calculated=data.items.reduce((sum,item)=>sum+subtotal(item),0);
    const discrepancy=data.items.some(item=>String(item.written??'')!=='' && Math.abs(Number(item.written)-subtotal(item))>=0.005)
        || (data.invoice_total!=='' && Math.abs(Number(data.invoice_total)-calculated)>=0.005);
    const pendingRead = useRef<AbortController | null>(null);
    const [suggestion, setSuggestion] = useState<Pick<typeof data, 'items' | 'shop' | 'invoice_total' | 'purchase_date'> | null>(null);
    const [detailOpen, setDetailOpen] = useState(Boolean(selectedPo));
    const detailNeedsAttention = Boolean(
        errors.purchase_order_id ||
            errors.supplier_id ||
            errors.purchase_date ||
            errors.receipt_date ||
            errors.notes ||
            errors.shop ||
            errors.invoice_total ||
            errors.separate_purchase ||
            errors.checked_difference ||
            discrepancy ||
            !data.receipt_date,
    );

    const purchaseDateField = (
        <FormField htmlFor="purchase_date" label="Tanggal pembelian" error={errors.purchase_date} required={simple}>
            <DateInput id="purchase_date" value={data.purchase_date} required={simple}
                onChange={(iso) => setData('purchase_date', iso)} />
        </FormField>
    );

    function keepManual() {
        pendingRead.current?.abort();
        setReading(false);
        setSuggestion(null);
        setNotice('Isian manual dipertahankan. Periksa lampiran sebelum menyimpan.');
    }

    async function readReceipt(file:File) {
        const body=new FormData();
        body.append('document',file);
        const controller = new AbortController();
        pendingRead.current = controller;
        setSuggestion(null);
        setData('evidence', file);
        setReading(true);
        setNotice('');
        try {
            const response=await fetch('/material-receipts/interpret',{signal:controller.signal,method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':getCsrfToken()},body});
            const result=await response.json();
            if (controller.signal.aborted) return;
            if(!response.ok || !result.items?.length) throw new Error();
            const items=result.items.map((r:{name:string;unit:string|null;bought:number|null;price:number|null;written:number|null})=>{
                const matches = activeIngredients.filter(i => i.name.trim().toLowerCase() === r.name.trim().toLowerCase() && i.unit.trim().toLowerCase() === r.unit?.trim().toLowerCase());
                return {...blankRow(),original:r.name+' · '+(r.unit??'satuan belum jelas'),ingredient_id:matches.length===1?String(matches[0].id):'',unit:r.unit??'',bought:r.bought??'',good_quantity:'',written:r.written??'',unit_price:String(r.price??'')};
            });
            setSuggestion({items,shop:result.shop??'',invoice_total:String(result.total??''),purchase_date:result.date ?? ''});
            setNotice('Hasil baca siap diperiksa. Isian Anda belum berubah.');
        } catch {
            if (controller.signal.aborted) return;
            setNotice('Nota tidak terbaca. Isi manual atau coba lagi dengan foto yang lebih jelas.');
        } finally { if (!controller.signal.aborted) setReading(false); }
    }
    const ingredientOptions = activeIngredients.map((ingredient) => ({
        value: String(ingredient.id),
        label: `${ingredient.name} (${ingredient.unit})`,
    }));

    function applyReceiptPrices() {
        if (!suggestion) return;
        let filled = 0;
        const items = data.items.map(item => {
            if (item.unit_price !== '' || !item.ingredient_id) return item;
            const matches = suggestion.items.filter(row => row.ingredient_id === item.ingredient_id &&
                row.unit.trim().toLowerCase() === item.unit.trim().toLowerCase());
            if (matches.length !== 1 || !(Number(matches[0].unit_price) > 0)) return item;
            filled++;
            return { ...item, unit_price: matches[0].unit_price };
        });
        if (filled) {
            setData({ ...data, items, source: 'document', checked_difference: false });
            setSuggestion(null);
        }
        setNotice(filled
            ? `${filled} harga terisi. Periksa harga dan jumlah. ${suggestion.purchase_date && suggestion.purchase_date !== data.purchase_date
                ? 'Tanggal nota berbeda. Periksa tanggal pembelian.'
                : 'Tanggal dan jumlah belanja tetap.'}`
            : 'Tidak ada harga kosong yang cocok persis. Periksa nama, satuan, atau baris ganda pada nota.');
    }

    function selectOrder(value: string) {
        if (value === data.purchase_order_id) {
            return;
        }
        pendingRead.current?.abort();
        setReading(false);
        setSuggestion(null);
        setSimple(false);
        const po = purchaseOrders.find((order) => String(order.id) === value);
        setData({
            ...data,
            purchase_order_id: value,
            supplier_id: String(po?.vendor_id ?? ''),
            purchase_date: po?.order_date ?? data.purchase_date,
            items: po?.items.length ? po.items : [blankRow()],
        });
        form.clearErrors();
    }

    function updateItem(index: number, changes: Partial<ReceiptItem>) {
        setData(
            'items',
            data.items.map((row, i) => (i === index ? { ...row, ...changes } : row)),
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (reading || processing || suggestion || !data.items.length) return;
        const fields = new FormData(event.currentTarget);
        form.transform(values=>({...values,checked_difference: fields.has('checked_difference'), separate_purchase: fields.has('separate_purchase')}));
        if (receipt) {
            form.put(route('material-receipts.update', receipt.id));
        } else {
            form.post(route('material-receipts.store'));
        }
    }

    return (
        <ErpLayout title={title}>
            <nav
                aria-label="Navigasi lokasi"
                className="mb-2 flex flex-wrap items-center gap-2 text-small text-muted"
            >
                <span>Pengadaan &amp; Stok</span>
                <Icon name="chevron-right" className="h-3 w-3" />
                <AppLink
                    routeName="material-receipts.index"
                    href={route('material-receipts.index')}
                    className="hover:text-primary"
                >
                    Pembelian &amp; Penerimaan
                </AppLink>
                {receipt && (
                    <>
                        <Icon name="chevron-right" className="h-3 w-3" />
                        <AppLink
                            routeName="material-receipts.show"
                            href={route('material-receipts.show', receipt.id)}
                            className="hover:text-primary"
                        >
                            {receipt.receipt_number}
                        </AppLink>
                    </>
                )}
                <Icon name="chevron-right" className="h-3 w-3" />
                <span className="font-medium text-ink">
                    {receipt ? 'Ubah Draf' : 'Catat Pembelian'}
                </span>
            </nav>
            <PageHeader
                title={title}
                subtitle={
                    receipt
                        ? 'Perbarui rincian pembelian selama draf masih menunggu konfirmasi Gudang.'
                        : shopping.length
                          ? 'Jumlah mengikuti sisa kebutuhan PO terpilih. Sesuaikan dengan belanja sebenarnya, lalu isi harga atau foto nota.'
                          : '1. Foto/unggah nota atau isi manual · 2. Periksa baris bahan · 3. Kirim ke Gudang.'
                }
            />
            <form onSubmit={submit} className="space-y-5">
                <FlashAlert />
                <ErrorSummary errors={errors} />
                {simple && <div className="max-w-xs">{purchaseDateField}</div>}

                {/* Langkah 1: Foto / Unggah Nota atau Isi Manual */}
                {!data.purchase_order_id && (
                    <Card className="space-y-3 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-display text-h3 text-ink">1. Foto / Unggah Nota atau Isi Manual</h2>
                                <p className="text-xs text-muted">
                                    Unggah foto atau PDF nota belanja untuk dibaca otomatis, atau langsung isi baris bahan di bawah.
                                </p>
                            </div>
                            <span className="text-xs font-semibold text-ink tabular-nums">
                                {`Total hitung: Rp ${calculated.toLocaleString('id-ID')}`}
                            </span>
                        </div>
                        {!receipt && (
                            <label className="block">
                                Baca harga dari foto atau PDF nota dengan AI (maks. 8 MB). Hasil baca hanya diterapkan setelah Anda menyetujuinya.
                                <input className="mt-2 block max-w-full" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" disabled={reading || processing} onChange={e => { const file = e.target.files?.[0]; if (file) void readReceipt(file); e.target.value = ''; }} />
                            </label>
                        )}
                        {!receipt && (
                            <label className="block text-xs text-muted">
                                Lampirkan bukti tanpa AI (opsional)
                                <input className="mt-1 block max-w-full" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" disabled={reading || !!suggestion || processing} onChange={e => setData('evidence', e.target.files?.[0] ?? null)} />
                            </label>
                        )}
                        {data.evidence && (
                            <p className="text-xs">
                                Bukti yang akan disimpan · {data.evidence.name}{' '}
                                <button type="button" className="font-semibold text-primary hover:underline" onClick={() => { keepManual(); setData('evidence', null); }}>
                                    Lepas
                                </button>
                            </p>
                        )}
                        {reading && <Button type="button" variant="outline" onClick={keepManual}>Hentikan AI dan lanjut manual</Button>}
                        {suggestion && (
                            <div className="space-y-2 rounded-lg border border-line p-3">
                                <p>{suggestion.items.length} baris dari nota. Tanggal {suggestion.purchase_date || 'belum terbaca'}. Pilih isi harga kosong untuk mempertahankan jumlah dan harga yang sudah Anda ketik. Ganti seluruh daftar hanya jika semua barang ada di nota.</p>
                                <ul className="max-h-40 overflow-auto">{suggestion.items.map((row, index) => <li key={index}>{row.original} → {row.bought} · Rp {row.unit_price}</li>)}</ul>
                                <div className="flex flex-wrap gap-2">
                                    {data.items.some(item => item.ingredient_id && item.unit_price === '') && (
                                        <Button type="button" onClick={applyReceiptPrices}>Isi harga kosong dari nota</Button>
                                    )}
                                    <Button type="button" variant="outline" onClick={keepManual}>Pertahankan isian manual</Button>
                                    <Button type="button" onClick={() => {
                                        setSimple(false);
                                        setData({ ...data, ...suggestion, purchase_date: suggestion.purchase_date || data.purchase_date, source: 'document', checked_difference: false });
                                        setSuggestion(null);
                                        setNotice('Periksa hasil baca dan isi jumlah fisik sebelum mengirim ke Gudang.');
                                    }}>Ganti seluruh daftar dari nota</Button>
                                </div>
                            </div>
                        )}
                        {(reading || notice) && <p role="status" className="text-xs text-muted">{reading ? 'Membaca nota…' : notice}</p>}
                    </Card>
                )}

                {/* Detail Tambahan (Dilipat, Buka Otomatis Jika Ada Isian Wajib/Error) */}
                <details
                    open={detailOpen || detailNeedsAttention}
                    onToggle={(e) => setDetailOpen(e.currentTarget.open)}
                    className="rounded-[20px] border border-line bg-white p-5"
                >
                    <summary className="cursor-pointer font-display text-h3 text-ink">
                        Detail tambahan (Referensi Pembelian Vendor, tanggal, toko &amp; catatan)
                    </summary>
                    <div className="mt-4 space-y-4 border-t border-line pt-4">
                        {!data.purchase_order_id && (
                            <div className="grid gap-3 text-sm sm:grid-cols-2">
                                {!data.supplier_id && (
                                    <label className="block text-xs font-semibold text-ink">
                                        Nama toko (opsional)
                                        <input className={`${FORM_INPUT_CLASS} mt-1`} value={data.shop} maxLength={150} onChange={e => setData('shop', e.target.value)} />
                                    </label>
                                )}
                                <label className="block text-xs font-semibold text-ink">
                                    Total tertulis di nota (opsional)
                                    <input type="number" min="0" step="0.01" className={`${FORM_INPUT_CLASS} mt-1`} value={data.invoice_total} onChange={e => setData('invoice_total', e.target.value)} />
                                </label>
                            </div>
                        )}
                        {errors.separate_purchase && (
                            <label className="block text-xs font-medium text-red-700">
                                <input type="checkbox" name="separate_purchase" className="mr-2" key={JSON.stringify([data.items, data.shop, data.supplier_id, data.purchase_date, data.receipt_date])} />
                                Saya sudah memeriksa nota dan ini pembelian berbeda.
                            </label>
                        )}
                        {discrepancy && (
                            <label className="block text-xs font-medium text-amber-900">
                                <input name="checked_difference" required type="checkbox" className="mr-2" key={calculated + ':' + data.invoice_total + ':' + data.items.map(i => i.written).join(',')} />
                                Saya sudah memeriksa selisih nota. Selisih tidak dibagikan ke harga barang.
                            </label>
                        )}
                        <div className="grid gap-5 lg:grid-cols-2">
                            <FormField
                                htmlFor="purchase_order_id"
                                label="Referensi Pembelian Vendor (Opsional)"
                                error={errors.purchase_order_id}
                            >
                                <Combobox
                                    id="purchase_order_id"
                                    value={data.purchase_order_id}
                                    onValueChange={selectOrder}
                                    placeholder="Pilih Pembelian Vendor"
                                    searchPlaceholder="Cari nomor Pembelian Vendor atau vendor..."
                                    options={[
                                        { value: '', label: 'Pembelian Langsung (Tanpa Pembelian Vendor)' },
                                        ...purchaseOrders.map((po) => ({
                                            value: String(po.id),
                                            label: `${po.order_number} — ${po.vendor_name ?? 'Vendor'}`,
                                            description: po.status_label,
                                        })),
                                    ]}
                                />
                            </FormField>
                            <FormField
                                htmlFor="supplier_id"
                                label="Vendor (Opsional untuk Langsung)"
                                error={errors.supplier_id}
                            >
                                <Combobox
                                    id="supplier_id"
                                    value={data.supplier_id}
                                    onValueChange={(value) => setData('supplier_id', value)}
                                    searchPlaceholder="Cari vendor..."
                                    options={[
                                        { value: '', label: 'Tanpa Vendor / Pembelian Langsung' },
                                        ...suppliers.map((supplier) => ({
                                            value: String(supplier.id),
                                            label: supplier.name,
                                        })),
                                    ]}
                                />
                                {data.purchase_order_id && (
                                    <p className="mt-1 text-xs text-muted">
                                        Vendor diisi otomatis dari Pembelian Vendor terpilih.
                                    </p>
                                )}
                            </FormField>
                            {!simple && purchaseDateField}
                            <FormField
                                htmlFor="receipt_date"
                                label="Tanggal Penerimaan"
                                required
                                error={errors.receipt_date}
                            >
                                <DateInput
                                    id="receipt_date"
                                    required
                                    value={data.receipt_date}
                                    onChange={(iso) => setData('receipt_date', iso)}
                                />
                            </FormField>
                            <div className="lg:col-span-2">
                                <FormField
                                    htmlFor="notes"
                                    label="Catatan Umum / Surat Jalan / Alasan Kelebihan Pembelian Vendor (Opsional)"
                                    error={errors.notes}
                                >
                                    <TextareaInput
                                        id="notes"
                                        rows={2}
                                        value={data.notes}
                                        maxLength={1000}
                                        onChange={(event) => setData('notes', event.target.value)}
                                    />
                                </FormField>
                            </div>
                        </div>
                    </div>
                </details>

                {/* Langkah 2: Periksa Baris Bahan */}
                <Card className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-display text-h3 text-ink">2. Periksa Baris Bahan</h2>
                            <p className="text-small text-muted">
                                Periksa barang, jumlah, satuan, dan harga beli sebelum dikirim ke Gudang.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            type="button" onClick={() => { setSimple(false); setData('items', [...data.items, blankRow()]); }}
                        >
                            <Icon name="plus" className="h-4 w-4" /> Tambah Baris Bahan
                        </Button>
                    </div>
                    {shopping.length > 0 && !data.purchase_order_id && simple && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span>Semua barang dianggap baik. Periksa jumlah sebelum menyimpan.</span>
                            <Button type="button" variant="outline" onClick={() => setSimple(false)}>
                                Ubah bahan atau catat kerusakan
                            </Button>
                        </div>
                    )}
                    {data.items.map((item, index) => {
                        const ingredient = activeIngredients.find(
                            (entry) => String(entry.id) === item.ingredient_id,
                        );
                        const prefix = `items.${index}` as const;
                        if (simple && ingredient && !data.purchase_order_id) {
                            return (
                                <fieldset key={index} className="grid grid-cols-2 items-end gap-3 border-b border-line pb-3 md:grid-cols-[2fr_1fr_1.3fr_1fr_auto]">
                                    <legend className="sr-only">{ingredient.name}</legend>
                                    <div className="col-span-2 self-center font-semibold text-ink md:col-span-1">
                                        {ingredient.name}
                                        <p className="text-xs font-normal text-muted">Kebutuhan {needs.get(item.ingredient_id)} {item.unit}</p>
                                    </div>
                                    <label className="text-xs font-semibold">Dibeli ({item.unit})
                                        <input required type="number" min="0.001" step="0.001" className={FORM_INPUT_CLASS}
                                            value={item.bought ?? ''} onChange={e => updateItem(index, { bought: e.target.value, good_quantity: e.target.value })} />
                                    </label>
                                    <label className="text-xs font-semibold">Harga beli (Rp/{item.unit})
                                        <input required type="number" min="0.01" step="0.01" className={FORM_INPUT_CLASS}
                                            value={item.unit_price} onChange={e => updateItem(index, { unit_price: e.target.value })} />
                                    </label>
                                    <span className="self-center text-right text-sm font-semibold tabular-nums">Rp {subtotal(item).toLocaleString('id-ID')}</span>
                                    <Button type="button" variant="outline" aria-label={`Hapus ${ingredient.name}`}
                                        onClick={() => setData('items', data.items.filter((_, i) => i !== index))}>Hapus</Button>
                                </fieldset>
                            );
                        }
                        const factor = convertUnitFactor(item.unit, ingredient?.unit ?? '');
                        return (
                            <fieldset
                                key={index}
                                className="min-w-0 rounded-input border border-line bg-slate-50/70 p-4"
                            >
                                <legend className="px-1 text-small font-semibold text-muted">
                                    Bahan {index + 1}
                                </legend>
                                {!data.purchase_order_id && <div className="mb-4 grid gap-3 text-sm sm:grid-cols-3">
                                    {item.original && <p className="sm:col-span-3">Teks nota · {item.original}</p>}
                                    <label>Jumlah dibeli<input className={FORM_INPUT_CLASS} required type="number" step="0.001" min="0.001" value={item.bought??''} onChange={e=>updateItem(index,{bought:e.target.value})}/></label>
                                    <label>Subtotal tertulis (opsional)<input type="number" min="0" step="0.01" className={FORM_INPUT_CLASS} value={item.written??''} onChange={e=>updateItem(index,{written:e.target.value})}/></label>
                                    <div>Kurang {Number((Number(item.bought||0)-Number(item.good_quantity)-Number(item.damaged_quantity)).toFixed(3))} {item.unit}
                                        <p>Hitung Rp {subtotal(item).toLocaleString('id-ID')}</p>
                                        {String(item.written??'')!=='' && Math.abs(Number(item.written)-subtotal(item))>=0.005 && <strong className="text-amber-800">Periksa selisih subtotal</strong>}
                                    </div>
                                </div>}
                                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
                                    <div className="sm:col-span-2">
                                        <FormField
                                            htmlFor={`${prefix}.ingredient_id`}
                                            label="Bahan Baku"
                                            required
                                            error={errors[`${prefix}.ingredient_id`]}
                                        >
                                            <Combobox
                                                id={`${prefix}.ingredient_id`}
                                                value={item.ingredient_id}
                                                options={ingredientOptions}
                                                placeholder="-- Pilih Bahan Baku --"
                                                searchPlaceholder="Cari bahan baku..."
                                                onValueChange={(id) => {
                                                    const next = activeIngredients.find(
                                                        (entry) => String(entry.id) === id,
                                                    );
                                                    const activePo = purchaseOrders.find(
                                                        (order) => String(order.id) === data.purchase_order_id,
                                                    );
                                                    const poItem = activePo?.items.find(
                                                        (entry) => entry.ingredient_id === id,
                                                    );
                                                    updateItem(
                                                        index,
                                                        data.purchase_order_id
                                                            ? {
                                                                  ingredient_id: id,
                                                                  unit: poItem?.unit || next?.unit || '',
                                                                  unit_price: poItem?.unit_price ?? '',
                                                              }
                                                            : {
                                                                  ingredient_id: id,
                                                                  unit: next?.unit ?? '',
                                                                  unit_price: item.original ? item.unit_price : '',
                                                              },
                                                    );
                                                }}
                                            />
                                        </FormField>
                                    </div>
                                    {(['good_quantity', 'damaged_quantity'] as const).map((field) => (
                                        <FormField
                                            key={field}
                                            htmlFor={`${prefix}.${field}`}
                                            label={field === 'good_quantity' ? 'Jumlah Baik' : 'Jumlah Rusak'}
                                            error={errors[`${prefix}.${field}`]}
                                        >
                                            <TextInput
                                                id={`${prefix}.${field}`}
                                                type="number"
                                                min="0"
                                                step="0.001"
                                                value={item[field]}
                                                onChange={(event) =>
                                                    updateItem(index, { [field]: event.target.value })
                                                }
                                            />
                                        </FormField>
                                    ))}
                                    <FormField
                                        htmlFor={`${prefix}.damaged_condition`}
                                        label="Jenis Kendala"
                                        error={errors[`${prefix}.damaged_condition`]}
                                    >
                                        <select
                                            id={`${prefix}.damaged_condition`}
                                            className={FORM_INPUT_CLASS}
                                            value={item.damaged_condition}
                                            onChange={(event) =>
                                                updateItem(index, { damaged_condition: event.target.value })
                                            }
                                        >
                                            {conditions.map((condition) => (
                                                <option key={condition.value} value={condition.value}>
                                                    {condition.label}
                                                </option>
                                            ))}
                                        </select>
                                    </FormField>
                                    <FormField
                                        htmlFor={`${prefix}.unit`}
                                        label="Satuan"
                                        error={errors[`${prefix}.unit`]}
                                    >
                                        <TextInput
                                            id={`${prefix}.unit`}
                                            value={item.unit}
                                            placeholder="kg / L / pcs"
                                            onChange={(event) => {
                                                const nextUnit = event.target.value;
                                                const unitChanged =
                                                    nextUnit.trim().toLowerCase() !== item.unit.trim().toLowerCase();
                                                updateItem(
                                                    index,
                                                    unitChanged
                                                        ? { unit: nextUnit, unit_price: '' }
                                                        : { unit: nextUnit },
                                                );
                                            }}
                                        />
                                        {factor !== 1 && (
                                            <p className="mt-1 text-xs text-warning-text">
                                                1 {item.unit} ={' '}
                                                {factor.toLocaleString('id-ID', { maximumFractionDigits: 6 })}{' '}
                                                {ingredient?.unit}. Jumlah tidak dikonversi otomatis.
                                            </p>
                                        )}
                                    </FormField>
                                    <div className="xl:col-span-2">
                                        <FormField
                                            htmlFor={`${prefix}.unit_price`}
                                            label={data.purchase_order_id ? 'Harga satuan PO (opsional)' : 'Harga beli aktual (Rp)'}
                                            error={errors[`${prefix}.unit_price`]}
                                        >
                                            <TextInput
                                                id={`${prefix}.unit_price`}
                                                required={!data.purchase_order_id}
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={item.unit_price}
                                                onChange={(event) =>
                                                    updateItem(index, { unit_price: event.target.value })
                                                }
                                            />
                                            {data.purchase_order_id && item.unit_price === '' && (
                                                <p className="mt-1 text-xs text-muted">
                                                    Kosongkan untuk memakai konversi otomatis harga PO sesuai satuan ini.
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                    <div className="xl:col-span-3">
                                        <FormField
                                            htmlFor={`${prefix}.notes`}
                                            label="Catatan Baris (Opsional)"
                                            error={errors[`${prefix}.notes`]}
                                        >
                                            <TextInput
                                                id={`${prefix}.notes`}
                                                value={item.notes}
                                                maxLength={500}
                                                onChange={(event) =>
                                                    updateItem(index, { notes: event.target.value })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                    {data.items.length > 1 && (
                                        <Button
                                            variant="danger"
                                            className="self-end justify-self-end"
                                            aria-label={`Hapus bahan ${index + 1}`}
                                            onClick={() =>
                                                setData(
                                                    'items',
                                                    data.items.filter((_, i) => i !== index),
                                                )
                                            }
                                        >
                                            <Icon name="trash" className="h-4 w-4" /> Hapus
                                        </Button>
                                    )}
                                </div>
                            </fieldset>
                        );
                    })}
                    <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                        {!data.purchase_order_id && <strong className="mr-auto tabular-nums">Total belanja Rp {calculated.toLocaleString('id-ID')}</strong>}
                        <Button
                            variant="outline"
                            routeName={receipt ? 'material-receipts.show' : 'material-receipts.index'}
                            href={
                                receipt
                                    ? route('material-receipts.show', receipt.id)
                                    : route('material-receipts.index')
                            }
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={!!suggestion || !data.items.length} loading={processing || reading}>
                            {receipt ? 'Simpan Perubahan Draf' : simple ? 'Simpan dan kirim ke Gudang' : '3. Kirim ke Gudang'}
                        </Button>
                    </div>
                </Card>
            </form>
        </ErpLayout>
    );
}
