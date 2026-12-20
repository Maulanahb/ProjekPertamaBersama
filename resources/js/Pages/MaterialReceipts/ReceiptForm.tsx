import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FORM_INPUT_CLASS, FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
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
    const title = receipt ? `Edit Draft ${receipt.receipt_number}` : 'Catat Penerimaan Bahan Baku';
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
    const form = useForm({
        purchase_order_id: String((receipt ? poId : selectedPo?.id) ?? ''),
        supplier_id: String((receipt ? receipt.supplier_id : selectedPo?.vendor_id) ?? ''),
        purchase_date: 'today' in props ? (selectedPo?.order_date ?? props.today) : (props.receipt.purchase_date ?? ''),
        receipt_date: 'today' in props ? props.today : (props.receipt.receipt_date ?? ''),
        notes: receipt?.notes ?? '',
        items: initialItems?.length ? initialItems : [blankRow()],
    });
    const { data, setData, errors, processing } = form;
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
        if (receipt) {
            form.put(route('material-receipts.update', receipt.id));
        } else {
            form.post(route('material-receipts.store'));
        }
    }

    return (
        <ErpLayout title={title}>
            <nav
                aria-label="Breadcrumb"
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
                    {receipt ? 'Edit Draft' : 'Catat Penerimaan Baru'}
                </span>
            </nav>
            <PageHeader
                title={title}
                subtitle={
                    receipt
                        ? 'Perbarui rincian bahan selama draft masih menunggu konfirmasi Gudang.'
                        : 'Catat penerimaan dari PO atau pembelian langsung untuk diperiksa oleh Gudang.'
                }
            />
            <form onSubmit={submit} className="space-y-5">
                <FlashAlert />
                <ErrorSummary errors={errors} />
                <div className="flex items-start gap-3 rounded-input border border-warning-text/20 bg-warning-bg p-4 text-small">
                    <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-warning-text" />
                    <p>
                        Draft akan berstatus <strong>Menunggu Konfirmasi Gudang</strong>. Hanya bahan dalam
                        kondisi baik yang menambah stok setelah Gudang mengonfirmasi penerimaan.
                    </p>
                </div>
                <Card>
                    <h2 className="mb-4 font-display text-h3 text-ink">Informasi Penerimaan</h2>
                    <div className="grid gap-5 lg:grid-cols-2">
                        <FormField
                            htmlFor="purchase_order_id"
                            label="Referensi Purchase Order (Opsional)"
                            error={errors.purchase_order_id}
                        >
                            <Combobox
                                id="purchase_order_id"
                                value={data.purchase_order_id}
                                onValueChange={selectOrder}
                                placeholder="Pilih Purchase Order"
                                searchPlaceholder="Cari nomor PO atau supplier..."
                                options={[
                                    { value: '', label: 'Penerimaan Langsung (Tanpa PO)' },
                                    ...purchaseOrders.map((po) => ({
                                        value: String(po.id),
                                        label: `${po.order_number} — ${po.vendor_name ?? 'Supplier'}`,
                                        description: po.status_label,
                                    })),
                                ]}
                            />
                        </FormField>
                        <FormField
                            htmlFor="supplier_id"
                            label="Supplier (Opsional untuk Langsung)"
                            error={errors.supplier_id}
                        >
                            <Combobox
                                id="supplier_id"
                                value={data.supplier_id}
                                onValueChange={(value) => setData('supplier_id', value)}
                                searchPlaceholder="Cari supplier..."
                                options={[
                                    { value: '', label: 'Tanpa Supplier / Pembelian Langsung' },
                                    ...suppliers.map((supplier) => ({
                                        value: String(supplier.id),
                                        label: supplier.name,
                                    })),
                                ]}
                            />
                            {data.purchase_order_id && (
                                <p className="mt-1 text-xs text-muted">
                                    Supplier diisi otomatis dari PO terpilih.
                                </p>
                            )}
                        </FormField>
                        <FormField
                            htmlFor="purchase_date"
                            label="Tanggal Pembelian (Opsional)"
                            error={errors.purchase_date}
                        >
                            <TextInput
                                id="purchase_date"
                                type="date"
                                value={data.purchase_date}
                                onChange={(event) => setData('purchase_date', event.target.value)}
                            />
                        </FormField>
                        <FormField
                            htmlFor="receipt_date"
                            label="Tanggal Penerimaan"
                            required
                            error={errors.receipt_date}
                        >
                            <TextInput
                                id="receipt_date"
                                type="date"
                                required
                                value={data.receipt_date}
                                onChange={(event) => setData('receipt_date', event.target.value)}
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
                                                                  unit_price: next?.standard_price ?? '',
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
                                            label="Harga Satuan (Rp) — Opsional"
                                            error={errors[`${prefix}.unit_price`]}
                                        >
                                            <TextInput
                                                id={`${prefix}.unit_price`}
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
                        <Button type="submit" loading={processing}>
                            {receipt ? 'Simpan Perubahan Draft' : 'Simpan & Ajukan Konfirmasi Gudang'}
                        </Button>
                    </div>
                </Card>
            </form>
        </ErpLayout>
    );
}
