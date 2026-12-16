import { useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import {
    FORM_INPUT_CLASS,
    FormField,
    TextareaInput,
    TextInput,
} from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type { CateringOrderCreateProps } from '@/types/orders';

interface OrderItemDraft {
    product_id: string;
    quantity: string;
    unit_price: string;
    notes: string;
}

export default function Create({
    customers,
    products,
    suggestedOrderNumber,
    today,
}: CateringOrderCreateProps) {
    const { data, setData, post, processing, errors } = useForm<{
        customer_id: string;
        order_date: string;
        delivery_date: string;
        backdate_reason: string;
        notes: string;
        items: OrderItemDraft[];
    }>({
        customer_id: '',
        order_date: today,
        delivery_date: today,
        backdate_reason: '',
        notes: '',
        items: [{ product_id: '', quantity: '1', unit_price: '', notes: '' }],
    });

    const customerOptions = useMemo(
        () =>
            customers.map((c) => ({
                value: String(c.id),
                label: c.name,
                description: c.phone ?? undefined,
                keywords: `${c.email ?? ''} ${c.address ?? ''}`,
            })),
        [customers],
    );

    const productOptions = useMemo(
        () =>
            products.map((p) => ({
                value: String(p.id),
                label: `${p.name} (${formatRupiah(p.selling_price)} / ${p.unit})`,
                description: p.calories > 0 ? `${p.calories} kkal` : undefined,
            })),
        [products],
    );

    const selectedCustomer = customers.find(
        (c) => String(c.id) === data.customer_id,
    );

    const isBackdate = Boolean(
        data.delivery_date && today && data.delivery_date < today,
    );

    const updateItem = (index: number, patch: Partial<OrderItemDraft>) => {
        setData(
            'items',
            data.items.map((item, i) =>
                i === index ? { ...item, ...patch } : item,
            ),
        );
    };

    const handleProductChange = (index: number, productId: string) => {
        const product = products.find((p) => String(p.id) === productId);
        updateItem(index, {
            product_id: productId,
            unit_price: product ? String(product.selling_price) : '',
        });
    };

    const addItem = () => {
        setData('items', [
            ...data.items,
            { product_id: '', quantity: '1', unit_price: '', notes: '' },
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

    const calculateSubtotal = (item: OrderItemDraft): number => {
        const qty = parseInt(item.quantity, 10) || 0;
        const price = parseFloat(item.unit_price) || 0;
        return qty * price;
    };

    const grandTotal = data.items.reduce(
        (sum, item) => sum + calculateSubtotal(item),
        0,
    );
    const totalPortions = data.items.reduce(
        (sum, item) =>
            sum + (item.product_id ? parseInt(item.quantity, 10) || 0 : 0),
        0,
    );
    const totalMenuItems = data.items.filter((item) => item.product_id).length;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('catering-orders.store'), { preserveScroll: true });
    };

    return (
        <ErpLayout title="Buat Pesanan Katering">
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('catering-orders.index')}
                            routeName="catering-orders.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Pesanan
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Buat Pesanan</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Buat Pesanan Katering Baru
                    </h1>
                    <p className="mt-1 text-small text-muted">
                        Input pelanggan, jadwal acara / pengiriman, dan pilih
                        ragam menu makanan sehat.
                    </p>
                </div>

                <AppLink
                    href={route('catering-orders.index')}
                    routeName="catering-orders.index"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Daftar
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errors} />

                <form
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-6"
                >
                    <Card className="w-full sm:p-8">
                        <div className="flex flex-col gap-2 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi Pelanggan &amp; Jadwal Pesanan
                            </h2>
                            <span className="text-small text-muted">
                                Estimasi No. Pesanan:{' '}
                                <span className="font-medium text-ink">
                                    {suggestedOrderNumber}
                                </span>
                            </span>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-3">
                            <FormField
                                htmlFor="customer_id"
                                label="Pilih Pelanggan"
                                required
                                error={errors.customer_id}
                            >
                                <Combobox
                                    id="customer_id"
                                    value={data.customer_id}
                                    options={customerOptions}
                                    onValueChange={(val) =>
                                        setData('customer_id', val)
                                    }
                                    placeholder="-- Pilih Pelanggan --"
                                    searchPlaceholder="Cari nama atau telepon pelanggan..."
                                    emptyText="Pelanggan tidak ditemukan."
                                />
                                <p className="mt-1 text-small text-muted">
                                    Data master pelanggan aktif.
                                </p>
                            </FormField>

                            <FormField
                                htmlFor="order_date"
                                label="Tanggal Pemesanan"
                                required
                                error={errors.order_date}
                            >
                                <TextInput
                                    id="order_date"
                                    type="date"
                                    value={data.order_date}
                                    onChange={(e) =>
                                        setData('order_date', e.target.value)
                                    }
                                    required
                                />
                                <p className="mt-1 text-small text-muted">
                                    Tanggal pesanan dibuat oleh pelanggan.
                                </p>
                            </FormField>

                            <FormField
                                htmlFor="delivery_date"
                                label="Tanggal Diterima / Acara"
                                required
                                error={errors.delivery_date}
                            >
                                <TextInput
                                    id="delivery_date"
                                    type="date"
                                    value={data.delivery_date}
                                    onChange={(e) =>
                                        setData('delivery_date', e.target.value)
                                    }
                                    required
                                />
                                <p className="mt-1 text-small text-muted">
                                    Tanggal makanan diterima atau disajikan.
                                </p>
                            </FormField>

                            {(isBackdate || Boolean(errors.backdate_reason)) && (
                                <div className="rounded-input border border-amber-200 bg-amber-50/70 p-4 md:col-span-3">
                                    <label
                                        htmlFor="backdate_reason"
                                        className="mb-1.5 block text-label uppercase text-amber-900"
                                    >
                                        Alasan Pencatatan Mundur{' '}
                                        <span className="text-danger-text">
                                            *
                                        </span>
                                    </label>
                                    <TextareaInput
                                        id="backdate_reason"
                                        rows={2}
                                        value={data.backdate_reason}
                                        onChange={(e) =>
                                            setData(
                                                'backdate_reason',
                                                e.target.value,
                                            )
                                        }
                                        required={isBackdate}
                                        placeholder="Jelaskan alasan pencatatan tanggal lampau minimal 5 karakter (contoh: Pencatatan ulang pesanan WA yang sudah terlaksana)"
                                    />
                                    <p className="mt-1 text-small text-amber-800">
                                        Wajib diisi minimal 5 karakter karena
                                        tanggal sudah lewat. Catatan pesanan di
                                        bawah tidak menggantikan alasan ini.
                                    </p>
                                    {isBackdate &&
                                        data.backdate_reason.trim().length >
                                            0 &&
                                        data.backdate_reason.trim().length <
                                            5 && (
                                            <p className="mt-1 text-small font-medium text-danger-text">
                                                Alasan pencatatan mundur minimal
                                                5 karakter.
                                            </p>
                                        )}
                                    {errors.backdate_reason && (
                                        <p className="mt-1 text-small font-medium text-danger-text">
                                            {errors.backdate_reason}
                                        </p>
                                    )}
                                </div>
                            )}

                            {selectedCustomer && (
                                <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-3">
                                    <div className="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                        <span className="text-body font-medium text-ink">
                                            {selectedCustomer.name}
                                        </span>
                                        <span className="text-small text-muted">
                                            {selectedCustomer.phone ||
                                                'Tidak ada no telepon'}
                                        </span>
                                    </div>
                                    <p className="mt-1 text-small text-muted">
                                        Alamat:{' '}
                                        {selectedCustomer.address ||
                                            'Belum ada alamat terdaftar'}
                                    </p>
                                </div>
                            )}

                            <div className="md:col-span-3">
                                <FormField
                                    htmlFor="notes"
                                    label="Catatan Pesanan / Instruksi Khusus Acara (Opsional)"
                                    error={errors.notes}
                                >
                                    <TextareaInput
                                        id="notes"
                                        rows={2}
                                        value={data.notes}
                                        onChange={(e) =>
                                            setData('notes', e.target.value)
                                        }
                                        placeholder="Contoh: Pengiriman pukul 10.30 WIB ke Gedung Serbaguna, include sendok & tisu, pisahkan menu vegetarian..."
                                    />
                                </FormField>
                            </div>
                        </div>
                    </Card>

                    <Card className="w-full sm:p-8">
                        <div className="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-ink">
                                    Rincian Menu Makanan &amp; Porsi Katering
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Pilih hidangan dan jumlah porsi. Harga
                                    satuan dan subtotal terisi otomatis.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={addItem}
                                className="inline-flex shrink-0 items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-primary transition hover:bg-primary/5"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Menu Lain
                            </button>
                        </div>

                        <div className="mt-6 space-y-4">
                            {data.items.map((item, index) => {
                                const selectedProduct = products.find(
                                    (p) => String(p.id) === item.product_id,
                                );
                                return (
                                    <div
                                        key={index}
                                        className="rounded-input border border-line bg-primary/5 p-4"
                                    >
                                        <div className="mb-3 flex items-center justify-between">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-label uppercase text-muted">
                                                    Baris Menu #{index + 1}
                                                </span>
                                                {selectedProduct && (
                                                    <span className="text-small text-muted">
                                                        {selectedProduct.unit}
                                                        {selectedProduct.calories >
                                                        0
                                                            ? ` | ${selectedProduct.calories} kkal`
                                                            : ''}
                                                    </span>
                                                )}
                                            </div>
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
                                            <div className="md:col-span-5">
                                                <label
                                                    htmlFor={`item_product_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Menu Makanan{' '}
                                                    <span className="text-danger-text">
                                                        *
                                                    </span>
                                                </label>
                                                <Combobox
                                                    id={`item_product_${index}`}
                                                    value={item.product_id}
                                                    options={productOptions}
                                                    onValueChange={(val) =>
                                                        handleProductChange(
                                                            index,
                                                            val,
                                                        )
                                                    }
                                                    placeholder="-- Pilih Hidangan Makanan --"
                                                    searchPlaceholder="Cari nama menu..."
                                                    emptyText="Menu tidak ditemukan."
                                                />
                                            </div>

                                            <div className="md:col-span-2">
                                                <label
                                                    htmlFor={`item_quantity_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Jumlah Porsi{' '}
                                                    <span className="text-danger-text">
                                                        *
                                                    </span>
                                                </label>
                                                <input
                                                    id={`item_quantity_${index}`}
                                                    type="number"
                                                    min={1}
                                                    step={1}
                                                    required
                                                    value={item.quantity}
                                                    onChange={(e) =>
                                                        updateItem(index, {
                                                            quantity:
                                                                e.target.value,
                                                        })
                                                    }
                                                    placeholder="1"
                                                    className={FORM_INPUT_CLASS}
                                                />
                                            </div>

                                            <div className="md:col-span-2">
                                                <label
                                                    htmlFor={`item_unit_price_${index}`}
                                                    className="mb-1.5 block text-label uppercase text-muted"
                                                >
                                                    Harga Satuan (Rp)
                                                </label>
                                                <input
                                                    id={`item_unit_price_${index}`}
                                                    type="number"
                                                    min={0}
                                                    step={500}
                                                    value={item.unit_price}
                                                    onChange={(e) =>
                                                        updateItem(index, {
                                                            unit_price:
                                                                e.target.value,
                                                        })
                                                    }
                                                    placeholder="0"
                                                    className={FORM_INPUT_CLASS}
                                                />
                                            </div>

                                            <div className="md:col-span-3">
                                                <div className="mb-1.5 block text-label uppercase text-muted">
                                                    Subtotal Baris
                                                </div>
                                                <div className="flex h-[2.625rem] items-center justify-end rounded-input border border-line bg-white px-3 text-body font-semibold tabular-nums text-primary">
                                                    {formatRupiah(
                                                        calculateSubtotal(item),
                                                    )}
                                                </div>
                                            </div>

                                            <div className="md:col-span-12">
                                                <input
                                                    type="text"
                                                    aria-label="Catatan khusus menu"
                                                    value={item.notes}
                                                    onChange={(e) =>
                                                        updateItem(index, {
                                                            notes: e.target
                                                                .value,
                                                        })
                                                    }
                                                    placeholder="Catatan khusus menu ini (contoh: kemasan box terpisah, pedas sedang, tanpa MSG)..."
                                                    className={FORM_INPUT_CLASS}
                                                />
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="mt-6 flex flex-col gap-4 border-t border-line pt-6 md:flex-row md:items-center md:justify-between">
                            <dl className="flex flex-wrap items-center gap-x-8 gap-y-3">
                                <div>
                                    <dt className="text-label uppercase text-muted">
                                        Ragam Menu
                                    </dt>
                                    <dd className="mt-1 text-body font-medium text-ink">
                                        {totalMenuItems} variasi
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-label uppercase text-muted">
                                        Total Porsi
                                    </dt>
                                    <dd className="mt-1 text-body font-medium tabular-nums text-ink">
                                        {totalPortions} porsi
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-label uppercase text-muted">
                                        Grand Total Tagihan
                                    </dt>
                                    <dd className="mt-1 text-2xl font-semibold tabular-nums text-primary">
                                        {formatRupiah(grandTotal)}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('catering-orders.index')}
                            routeName="catering-orders.index"
                        >
                            Batal
                        </Button>
                        <Button type="submit" loading={processing}>
                            Simpan &amp; Buat Pesanan
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
