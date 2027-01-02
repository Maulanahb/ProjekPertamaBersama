import { useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, FORM_INPUT_CLASS, FormField, RequiredFieldsLegend, TextareaInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { useFormDraft } from '@/lib/useFormDraft';
import { formatRupiah } from '@/lib/units';
import type {
    PurchaseOrderCreateProps,
    PurchaseOrderItemDraft,
} from '@/types/orders';

const DECIMAL_UNITS = new Set(['kg', 'g', 'gram', 'l', 'liter', 'ml']);

function stepForUnit(unit: string): number {
    return DECIMAL_UNITS.has(unit.trim().toLowerCase()) ? 0.1 : 1;
}

export default function Create({
    vendors,
    ingredients,
    selectedIngredientId,
    prefilledItems,
    suggestedOrderNumber,
    today,
}: PurchaseOrderCreateProps) {
    const initialItems: PurchaseOrderItemDraft[] =
        prefilledItems.length > 0
            ? prefilledItems
            : [{ ingredient_id: '', quantity: '', unit: '', price: '' }];

    const { data, setData, post, processing, errors, isDirty } = useForm<{
        vendor_id: string;
        order_date: string;
        expected_date: string;
        notes: string;
        items: PurchaseOrderItemDraft[];
    }>({
        vendor_id: '',
        order_date: today,
        expected_date: '',
        notes: '',
        items: initialItems,
    });

    const draftKey = selectedIngredientId
        ? `purchase-order:create:ingredient:${selectedIngredientId}`
        : 'purchase-order:create';

    const { clearDraft, notice } = useFormDraft({
        key: draftKey,
        data,
        dirty: isDirty,
        restore: (saved) => {
            setData({
                vendor_id: typeof saved.vendor_id === 'string' ? saved.vendor_id : '',
                order_date: typeof saved.order_date === 'string' ? saved.order_date : today,
                expected_date: typeof saved.expected_date === 'string' ? saved.expected_date : '',
                notes: typeof saved.notes === 'string' ? saved.notes : '',
                items:
                    Array.isArray(saved.items) && saved.items.length > 0
                        ? saved.items
                        : [{ ingredient_id: '', quantity: '', unit: '', price: '' }],
            });
        },
    });

    const vendorOptions = useMemo(
        () =>
            vendors.map((v) => ({
                value: String(v.id),
                label: v.name,
            })),
        [vendors],
    );

    const ingredientOptions = useMemo(
        () =>
            ingredients.map((ing) => ({
                value: String(ing.id),
                label: `${ing.name} (${ing.unit})`,
                description:
                    ing.standard_price > 0
                        ? `Est. ${formatRupiah(ing.standard_price)} / ${ing.unit}`
                        : `Stok: ${ing.current_stock} ${ing.unit}`,
            })),
        [ingredients],
    );

    const updateItem = (
        index: number,
        patch: Partial<PurchaseOrderItemDraft>,
    ) => {
        setData(
            'items',
            data.items.map((item, i) =>
                i === index ? { ...item, ...patch } : item,
            ),
        );
    };

    const handleIngredientChange = (index: number, ingredientId: string) => {
        const found = ingredients.find(
            (ing) => String(ing.id) === ingredientId,
        );
        const currentPrice = data.items[index]?.price ?? '';
        updateItem(index, {
            ingredient_id: ingredientId,
            unit: found?.unit ?? '',
            price:
                found && found.standard_price > 0 && !currentPrice
                    ? String(found.standard_price)
                    : currentPrice,
        });
    };

    const addItem = () => {
        setData('items', [
            ...data.items,
            { ingredient_id: '', quantity: '', unit: '', price: '' },
        ]);
    };

    const removeItem = (index: number) => {
        if (data.items.length <= 1) {
            return;
        }
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    };

    const rowSubtotal = (item: PurchaseOrderItemDraft): number => {
        const qty = parseFloat(item.quantity) || 0;
        const price = parseFloat(item.price) || 0;
        return qty * price;
    };

    const grandTotal = data.items.reduce(
        (sum, item) => sum + rowSubtotal(item),
        0,
    );
    const activeItemCount = data.items.filter((i) => i.ingredient_id).length;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('purchase-orders.store'), {
            preserveScroll: true,
            onSuccess: () => clearDraft(),
        });
    };

    return (
        <ErpLayout title="Buat Pesanan Pembelian (PO Vendor)">
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Navigasi lokasi"
                    >
                        <AppLink
                            href={route('purchase-orders.index')}
                            routeName="purchase-orders.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar PO Vendor
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">
                            Buat PO Vendor
                        </span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Buat Pesanan Pembelian (PO) Bahan Baku
                    </h1>
                    <p className="mt-1 text-small text-muted">
                        Buat pesanan pengadaan bahan baku ke vendor. Nomor PO
                        dibuat otomatis oleh sistem.
                    </p>
                </div>

                <AppLink
                    href={route('purchase-orders.index')}
                    routeName="purchase-orders.index"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Daftar
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errors} />
                {notice}

                <form onSubmit={handleSubmit} className="space-y-6">
                    <RequiredFieldsLegend />

                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi Pesanan Pembelian (PO)
                            </h2>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                            <div>
                                <span className="mb-1.5 block text-label uppercase text-muted">
                                    Nomor PO (Otomatis)
                                </span>
                                <div className="rounded-input border border-line bg-primary/5 px-3 py-2.5 text-body text-muted">
                                    {suggestedOrderNumber}
                                </div>
                                <p className="mt-1 text-small text-muted">
                                    Nomor PO dibuat otomatis saat disimpan.
                                </p>
                            </div>

                            <FormField
                                htmlFor="vendor_id"
                                label="Vendor"
                                required
                                error={errors.vendor_id}
                            >
                                <Combobox
                                    id="vendor_id"
                                    aria-required
                                    value={data.vendor_id}
                                    options={vendorOptions}
                                    onValueChange={(val) =>
                                        setData('vendor_id', val)
                                    }
                                    placeholder="-- Pilih Vendor --"
                                    searchPlaceholder="Cari nama vendor..."
                                    emptyText="Vendor tidak ditemukan."
                                />
                            </FormField>

                            <FormField
                                htmlFor="order_date"
                                label="Tanggal Pesan"
                                required
                                error={errors.order_date}
                            >
                                <DateInput
                                    id="order_date"
                                    value={data.order_date}
                                    onChange={(iso) => setData('order_date', iso)}
                                    required
                                />
                                <p className="mt-1 text-small text-muted">
                                    Tanggal PO dibuat dan dikirim ke vendor.
                                </p>
                            </FormField>

                            <FormField
                                htmlFor="expected_date"
                                label="Tanggal Pengiriman Diharapkan"
                                required
                                error={errors.expected_date}
                            >
                                <DateInput
                                    id="expected_date"
                                    value={data.expected_date}
                                    onChange={(iso) => setData('expected_date', iso)}
                                    required
                                />
                                <p className="mt-1 text-small text-muted">
                                    Tidak boleh sebelum tanggal pesan.
                                </p>
                            </FormField>

                            <div className="md:col-span-2">
                                <FormField
                                    htmlFor="notes"
                                    label="Catatan / Instruksi Khusus (Opsional)"
                                    error={errors.notes}
                                >
                                    <TextareaInput
                                        id="notes"
                                        rows={2}
                                        value={data.notes}
                                        onChange={(e) =>
                                            setData('notes', e.target.value)
                                        }
                                        placeholder="Contoh: Tolong kirim sebelum jam 08.00 pagi, hubungi Pak Budi saat tiba..."
                                    />
                                </FormField>
                            </div>
                        </div>
                    </Card>

                    <Card className="w-full sm:p-8">
                        <div className="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-ink">
                                    Daftar Bahan Baku yang Dipesan
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Pilih bahan baku, isi jumlah dan perkiraan
                                    harga beli. Subtotal dihitung otomatis.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={addItem}
                                className="inline-flex shrink-0 items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-primary transition hover:bg-primary/5"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Bahan
                            </button>
                        </div>

                        <div className="mt-6 space-y-4">
                            {data.items.map((item, index) => {
                                const step = stepForUnit(item.unit);
                                return (
                                    <div
                                        key={index}
                                        className="rounded-input border border-line bg-primary/5 p-4"
                                    >
                                        <div className="mb-3 flex items-center justify-between">
                                            <span className="text-label uppercase text-muted">
                                                Bahan #{index + 1}
                                            </span>
                                            {data.items.length > 1 && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        removeItem(index)
                                                    }
                                                    className="text-small font-medium text-danger-text transition hover:underline"
                                                >
                                                    Hapus
                                                </button>
                                            )}
                                        </div>

                                        <div className="grid grid-cols-1 items-end gap-4 md:grid-cols-12">
                                            <div className="md:col-span-4">
                                                <label
                                                    htmlFor={`po_ingredient_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Bahan Baku{' '}
                                                    <span aria-hidden="true" className="text-danger-text">
                                                        *
                                                    </span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </label>
                                                <Combobox
                                                    id={`po_ingredient_${index}`}
                                                    aria-required
                                                    value={item.ingredient_id}
                                                    options={ingredientOptions}
                                                    onValueChange={(val) =>
                                                        handleIngredientChange(
                                                            index,
                                                            val,
                                                        )
                                                    }
                                                    placeholder="-- Pilih Bahan Baku --"
                                                    searchPlaceholder="Cari bahan baku..."
                                                    emptyText="Bahan baku tidak ditemukan."
                                                />
                                            </div>

                                            <div className="md:col-span-2">
                                                <label
                                                    htmlFor={`po_unit_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Satuan
                                                </label>
                                                <input
                                                    id={`po_unit_${index}`}
                                                    type="text"
                                                    value={item.unit}
                                                    readOnly
                                                    placeholder="-"
                                                    className={`${FORM_INPUT_CLASS} cursor-not-allowed bg-gray-100 text-muted`}
                                                />
                                            </div>

                                            <div className="md:col-span-2">
                                                <label
                                                    htmlFor={`po_qty_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Jumlah{' '}
                                                    <span aria-hidden="true" className="text-danger-text">
                                                        *
                                                    </span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </label>
                                                <input
                                                    id={`po_qty_${index}`}
                                                    type="number"
                                                    min={step}
                                                    step={step}
                                                    required
                                                    value={item.quantity}
                                                    onChange={(e) =>
                                                        updateItem(index, {
                                                            quantity:
                                                                e.target.value.replace(
                                                                    ',',
                                                                    '.',
                                                                ),
                                                        })
                                                    }
                                                    className={FORM_INPUT_CLASS}
                                                />
                                            </div>

                                            <div className="md:col-span-2">
                                                <label
                                                    htmlFor={`po_price_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Harga / Satuan (Rp){' '}
                                                    <span aria-hidden="true" className="text-danger-text">
                                                        *
                                                    </span>
                                                    <span className="sr-only"> (wajib diisi)</span>
                                                </label>
                                                <input
                                                    id={`po_price_${index}`}
                                                    type="number"
                                                    min={0.01}
                                                    step={0.01}
                                                    required
                                                    value={item.price}
                                                    onChange={(e) =>
                                                        updateItem(index, {
                                                            price: e.target
                                                                .value,
                                                        })
                                                    }
                                                    placeholder="0"
                                                    className={FORM_INPUT_CLASS}
                                                />
                                            </div>

                                            <div className="md:col-span-2">
                                                <div className="mb-1.5 block text-label uppercase text-muted">
                                                    Subtotal
                                                </div>
                                                <div className="flex h-[2.625rem] items-center justify-end rounded-input border border-line bg-white px-3 text-body font-semibold tabular-nums text-primary">
                                                    {formatRupiah(
                                                        rowSubtotal(item),
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="mt-6 flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-line pt-6">
                            <div>
                                <div className="text-label uppercase text-muted">
                                    Total Jenis Bahan
                                </div>
                                <div className="mt-1 text-body font-medium text-ink">
                                    {activeItemCount} bahan
                                </div>
                            </div>
                            <div>
                                <div className="text-label uppercase text-muted">
                                    Grand Total Estimasi
                                </div>
                                <div className="mt-1 text-2xl font-semibold tabular-nums text-primary">
                                    {formatRupiah(grandTotal)}
                                </div>
                            </div>
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('purchase-orders.index')}
                            routeName="purchase-orders.index"
                        >
                            Batal
                        </Button>
                        <Button type="submit" loading={processing}>
                            Simpan PO Vendor
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
