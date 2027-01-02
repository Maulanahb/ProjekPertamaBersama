import { useForm, usePage } from '@inertiajs/react';
import { useMemo, useRef, useState, type FormEvent } from 'react';
import { getCsrfToken } from '@/lib/navigation';
import { useFormDraft } from '@/lib/useFormDraft';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FORM_INPUT_CLASS, FormField, RupiahInput, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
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
    const { auth } = usePage().props;
    const canViewBuyPrice = Boolean(auth.permissions['ingredients.buy_price.view']);
    const { purchaseOrders, suppliers, activeIngredients, conditions } = props;
    const receipt = 'receipt' in props ? props.receipt : null;
    const poId = 'selectedPoId' in props ? props.selectedPoId : props.receipt.purchase_order_id;
    const selectedPo = purchaseOrders.find((po) => po.id === poId);
    const title = receipt ? `Ubah Draf ${receipt.receipt_number}` : 'Catat Penerimaan Bahan Baku';
    const blankRow = (): ReceiptItem => ({
        ingredient_id: '',
        good_quantity: 1,
        damaged_quantity: 0,
        damaged_condition: conditions[0]?.value ?? 'rusak',
        unit: '',
        unit_price: '',
        notes: '',
    });
    const initialItems =
        'initialItems' in props && props.initialItems.length ? props.initialItems : selectedPo?.items;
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
        invoice_total: canViewBuyPrice ? String(receipt?.purchase_review?.total ?? '') : '',
        purchase_date: 'today' in props ? (selectedPo?.order_date ?? props.today) : (props.receipt.purchase_date ?? ''),
        receipt_date: 'today' in props ? props.today : (props.receipt.receipt_date ?? ''),
        notes: receipt?.notes ?? '',
        items: initialItems?.length ? initialItems : [blankRow()],
    });
    const { data, setData, errors, processing } = form;
    const [reading,setReading]=useState(false);
    const [notice,setNotice]=useState('');
    const initialPoId = 'selectedPoId' in props ? props.selectedPoId : null;
    const draftKey = receipt
        ? `material-receipt:edit:${receipt.id}`
        : initialPoId
          ? `material-receipt:create:po:${initialPoId}`
          : 'material-receipt:create';

    const sanitizeDraftItem = (row: ReceiptItem): ReceiptItem => {
        if (canViewBuyPrice) {
            return row;
        }
        const copy = { ...row };
        delete copy.unit_price;
        delete copy.written;
        return copy;
    };

    const draftData = useMemo(
        () => ({
            purchase_order_id: data.purchase_order_id,
            supplier_id: data.supplier_id,
            shop: data.shop,
            source: data.source,
            ...(canViewBuyPrice ? { invoice_total: data.invoice_total } : {}),
            purchase_date: data.purchase_date,
            receipt_date: data.receipt_date,
            notes: data.notes,
            items: data.items.map(sanitizeDraftItem),
        }),
        [
            canViewBuyPrice,
            data.purchase_order_id,
            data.supplier_id,
            data.shop,
            data.source,
            data.invoice_total,
            data.purchase_date,
            data.receipt_date,
            data.notes,
            data.items,
        ],
    );

    const { clearDraft, notice: draftNotice } = useFormDraft({
        key: draftKey,
        data: draftData,
        dirty: Boolean(form.isDirty),
        hasFiles: !receipt,
        restore: (saved) => {
            const restoredItems =
                Array.isArray(saved.items) && saved.items.length > 0
                    ? saved.items
                          .filter((row): row is ReceiptItem => Boolean(row && typeof row === 'object'))
                          .map(sanitizeDraftItem)
                    : [];
            setData((prev) => ({
                ...prev,
                purchase_order_id:
                    typeof saved.purchase_order_id === 'string'
                        ? saved.purchase_order_id
                        : prev.purchase_order_id,
                supplier_id:
                    typeof saved.supplier_id === 'string'
                        ? saved.supplier_id
                        : prev.supplier_id,
                shop: typeof saved.shop === 'string' ? saved.shop : prev.shop,
                source: typeof saved.source === 'string' ? saved.source : prev.source,
                invoice_total:
                    canViewBuyPrice && typeof saved.invoice_total === 'string'
                        ? saved.invoice_total
                        : prev.invoice_total,
                purchase_date:
                    typeof saved.purchase_date === 'string'
                        ? saved.purchase_date
                        : prev.purchase_date,
                receipt_date:
                    typeof saved.receipt_date === 'string'
                        ? saved.receipt_date
                        : prev.receipt_date,
                notes: typeof saved.notes === 'string' ? saved.notes : prev.notes,
                items: restoredItems.length > 0 ? restoredItems : [blankRow()],
                evidence: null,
                checked_difference: false,
                separate_purchase: false,
                submission_id: prev.submission_id,
            }));
        },
    });
    const subtotal=(row:ReceiptItem)=>Math.round(Number(row.bought || (Number(row.good_quantity)+Number(row.damaged_quantity))) * Number(row.unit_price || 0)*100)/100;
    const calculated=canViewBuyPrice ? data.items.reduce((sum,item)=>sum+subtotal(item),0) : 0;
    const discrepancy=canViewBuyPrice && (data.items.some(item=>String(item.written??'')!=='' && Math.abs(Number(item.written)-subtotal(item))>=0.005)
        || (data.invoice_total!=='' && Math.abs(Number(data.invoice_total)-calculated)>=0.005));
    const pendingRead = useRef<AbortController | null>(null);
    const [suggestion, setSuggestion] = useState<Pick<typeof data, 'items' | 'shop' | 'invoice_total' | 'purchase_date'> | null>(null);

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
                const matches=activeIngredients.filter(i=>i.name.toLowerCase()===r.name.toLowerCase() && i.unit.toLowerCase()===r.unit?.toLowerCase());
                return {...blankRow(),original:r.name+' · '+(r.unit??'satuan belum jelas'),ingredient_id:matches.length===1?String(matches[0].id):'',unit:r.unit??'',bought:r.bought??'',good_quantity:'',written:r.written??'',unit_price:String(r.price??'')};
            });
            setSuggestion({items,shop:result.shop??'',invoice_total:String(result.total??''),purchase_date:result.date??''});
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

    function selectOrder(value: string) {
        if (value === data.purchase_order_id) {
            return;
        }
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
        if (reading || processing || suggestion) return;
        const fields = new FormData(event.currentTarget);
        form.transform(values=>({...values,checked_difference: fields.has('checked_difference'), separate_purchase: fields.has('separate_purchase')}));
        const options = {
            onSuccess: () => {
                clearDraft();
            },
        };
        if (receipt) {
            form.put(route('material-receipts.update', receipt.id), options);
        } else {
            form.post(route('material-receipts.store'), options);
        }
    }

    return (
        <ErpLayout title={title}>
            <nav
                aria-label="Navigasi lokasi"
                className="mb-2 flex flex-wrap items-center gap-2 text-small text-muted"
            >
                <span>Pengadaan &amp; Penerimaan</span>
                <Icon name="chevron-right" className="h-3 w-3" />
                <AppLink
                    routeName="material-receipts.index"
                    href={route('material-receipts.index')}
                    className="hover:text-primary"
                >
                    Penerimaan Bahan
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
                    {receipt ? 'Ubah Draf' : 'Catat Penerimaan Baru'}
                </span>
            </nav>
            <PageHeader
                title={title}
                subtitle={
                    receipt
                        ? 'Perbarui rincian bahan selama draf masih menunggu konfirmasi Gudang.'
                        : 'Catat penerimaan dari PO atau pembelian langsung untuk diperiksa oleh Gudang.'
                }
            />
            <form onSubmit={submit} className="space-y-5">
                {draftNotice}
                {!data.purchase_order_id && <Card className="space-y-3 text-sm">
                    <h2 className="font-semibold">Nota belanja pasar</h2>
                    {!receipt && <label className="block">Baca foto atau PDF dengan Gemini (maks. 8 MB). Hasil baca hanya diterapkan setelah Anda menyetujuinya.
                        <input className="mt-2 block max-w-full" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" disabled={reading || processing} onChange={e=>{const file=e.target.files?.[0];if(file) void readReceipt(file);e.target.value='';}}/>
                    </label>}
                    {!receipt && <label className="block">Lampirkan bukti tanpa AI (opsional)<input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" disabled={reading || !!suggestion || processing} onChange={e=>setData('evidence',e.target.files?.[0]??null)}/></label>}
                    {data.evidence && <p>Bukti yang akan disimpan · {data.evidence.name} <button type="button" onClick={()=>{keepManual();setData('evidence',null);}}>Lepas</button></p>}
                    {reading && <Button type="button" variant="outline" onClick={keepManual}>Hentikan AI dan lanjut manual</Button>}
                    {suggestion && <div className="space-y-2 rounded-lg border border-line p-3">
                        <p>{suggestion.items.length} baris dari nota. Jika diterapkan, daftar barang, toko, tanggal beli{canViewBuyPrice ? ' dan total' : ''} akan diganti.</p>
                        <ul className="max-h-40 overflow-auto">{suggestion.items.map((row, index) => <li key={index}>{row.original} · {row.bought}{canViewBuyPrice ? ` · Rp ${row.unit_price}` : ''}</li>)}</ul>
                        <Button type="button" variant="outline" onClick={keepManual}>Pertahankan isian manual</Button>
                        <Button type="button" onClick={() => {
                            setData({...data, ...suggestion, source: 'document', checked_difference: false});
                            setSuggestion(null);
                            setNotice('Periksa hasil baca dan isi jumlah fisik sebelum menyimpan.');
                        }}>Terapkan hasil AI</Button>
                    </div>}
                    {errors.separate_purchase && <label className="block"><input type="checkbox" name="separate_purchase" key={JSON.stringify([data.items, data.shop, data.supplier_id, data.purchase_date, data.receipt_date])} /> Saya sudah memeriksa nota dan ini pembelian berbeda.</label>}
                    <p role="status">{reading?'Membaca nota…':notice}</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {!data.supplier_id && <label>Nama toko (opsional)<input className={FORM_INPUT_CLASS} value={data.shop} maxLength={150} onChange={e=>setData('shop',e.target.value)}/></label>}
                        {canViewBuyPrice && <label>Total tertulis (opsional)<RupiahInput allowDecimal placeholder="Contoh: 250.000" className="text-right" value={data.invoice_total} onValueChange={raw=>setData('invoice_total',raw)}/></label>}
                    </div>
                    {canViewBuyPrice && <p>Hasil hitung Rp {calculated.toLocaleString('id-ID')}</p>}
                    {discrepancy && <label className="block text-amber-900"><input name="checked_difference" required type="checkbox" key={calculated+':'+data.invoice_total+':'+data.items.map(i=>i.written).join(',')}/> Saya sudah memeriksa selisih nota. Selisih tidak dibagikan ke harga barang.</label>}
                </Card>}
                <FlashAlert />
                <ErrorSummary errors={errors} />
                <div className="flex items-start gap-3 rounded-input border border-warning-text/20 bg-warning-bg p-4 text-small">
                    <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-warning-text" />
                    <p>
                        Draf akan berstatus <strong>Menunggu Konfirmasi Gudang</strong>. Hanya bahan dalam
                        kondisi baik yang menambah stok setelah Gudang mengonfirmasi penerimaan.
                    </p>
                </div>
                <Card>
                    <h2 className="mb-4 font-display text-h3 text-ink">Informasi Penerimaan</h2>
                    <div className="grid gap-5 lg:grid-cols-2">
                        <FormField
                            htmlFor="purchase_order_id"
                            label="Referensi PO Vendor (Opsional)"
                            error={errors.purchase_order_id}
                        >
                            <Combobox
                                id="purchase_order_id"
                                value={data.purchase_order_id}
                                onValueChange={selectOrder}
                                placeholder="Pilih PO Vendor"
                                searchPlaceholder="Cari nomor PO atau supplier..."
                                options={[
                                    { value: '', label: 'Penerimaan Langsung (Tanpa PO)' },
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
                                searchPlaceholder="Cari supplier..."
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
                                    Vendor diisi otomatis dari PO terpilih.
                                </p>
                            )}
                        </FormField>
                        <FormField
                            htmlFor="purchase_date"
                            label="Tanggal Pembelian (Opsional)"
                            error={errors.purchase_date}
                        >
                            <DateInput
                                id="purchase_date"
                                value={data.purchase_date}
                                onChange={(iso) => setData('purchase_date', iso)}
                            />
                        </FormField>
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
                                label="Catatan Umum / Surat Jalan / Alasan Kelebihan PO (Opsional)"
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
                </Card>
                <Card className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-display text-h3 text-ink">Rincian Bahan Diterima</h2>
                            <p className="text-small text-muted">
                                Pisahkan jumlah bahan baik dan bahan rusak atau ditolak.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            onClick={() => setData('items', [...data.items, blankRow()])}
                        >
                            <Icon name="plus" className="h-4 w-4" /> Tambah Baris Bahan
                        </Button>
                    </div>
                    {data.items.map((item, index) => {
                        const ingredient = activeIngredients.find(
                            (entry) => String(entry.id) === item.ingredient_id,
                        );
                        const prefix = `items.${index}` as const;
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
                                    {canViewBuyPrice && <label>Subtotal tertulis (opsional)<input type="number" min="0" step="0.01" className={FORM_INPUT_CLASS} value={item.written??''} onChange={e=>updateItem(index,{written:e.target.value})}/></label>}
                                    <div>Kurang {Number((Number(item.bought||0)-Number(item.good_quantity)-Number(item.damaged_quantity)).toFixed(3))} {item.unit}
                                        {canViewBuyPrice && <p>Hitung Rp {subtotal(item).toLocaleString('id-ID')}</p>}
                                        {canViewBuyPrice && String(item.written??'')!=='' && Math.abs(Number(item.written)-subtotal(item))>=0.005 && <strong className="text-amber-800">Periksa selisih subtotal</strong>}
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
                                                                  unit_price: item.original ? (item.unit_price ?? '') : '',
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
                                    {canViewBuyPrice && (
                                        <div className="xl:col-span-2">
                                            <FormField
                                                htmlFor={`${prefix}.unit_price`}
                                                label={data.purchase_order_id ? 'Harga satuan PO (opsional)' : 'Harga beli aktual (Rp)'}
                                                error={errors[`${prefix}.unit_price`]}
                                            >
                                                <RupiahInput
                                                    id={`${prefix}.unit_price`}
                                                    required={!data.purchase_order_id}
                                                    allowDecimal
                                                    placeholder="Contoh: 35.000"
                                                    className="text-right"
                                                    value={item.unit_price ?? ''}
                                                    onValueChange={(raw) =>
                                                        updateItem(index, { unit_price: raw })
                                                    }
                                                />
                                                {data.purchase_order_id && (item.unit_price ?? '') === '' && (
                                                    <p className="mt-1 text-xs text-muted">
                                                        Kosongkan untuk memakai konversi otomatis harga PO sesuai satuan ini.
                                                    </p>
                                                )}
                                            </FormField>
                                        </div>
                                    )}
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
                    <div className="flex flex-wrap justify-end gap-3 border-t border-line pt-4">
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
                        <Button type="submit" disabled={!!suggestion} loading={processing || reading}>
                            {receipt ? 'Simpan Perubahan Draf' : 'Simpan & Ajukan Konfirmasi Gudang'}
                        </Button>
                    </div>
                </Card>
            </form>
        </ErpLayout>
    );
}
