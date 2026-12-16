import { useForm } from '@inertiajs/react';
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
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type {
    CateringOrderEditProps,
    CateringOrderStatus,
} from '@/types/orders';

export default function Edit({
    order,
    customers,
    today,
}: CateringOrderEditProps) {
    const { data, setData, put, processing, errors } = useForm<{
        customer_id: string;
        delivery_date: string;
        status: CateringOrderStatus;
        backdate_reason: string;
        notes: string;
    }>({
        customer_id: String(order.customer_id),
        delivery_date: order.delivery_date ?? '',
        status: order.status,
        backdate_reason: order.backdate_reason ?? '',
        notes: order.notes ?? '',
    });

    const isBackdate = Boolean(
        data.delivery_date && today && data.delivery_date < today,
    );

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(route('catering-orders.update', order.id), {
            preserveScroll: true,
        });
    };

    return (
        <ErpLayout title={`Edit Pesanan ${order.order_number}`}>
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
                        <span className="text-primary">Edit Pesanan</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Edit Pesanan: {order.order_number}
                    </h1>
                    <p className="mt-1 text-small text-muted">
                        Perbarui pelanggan, tanggal pengiriman, status pesanan,
                        dan catatan khusus.
                    </p>
                </div>

                <AppLink
                    href={route('catering-orders.show', order.id)}
                    routeName="catering-orders.show"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Detail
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
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi &amp; Status Pesanan
                            </h2>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                            <div className="md:col-span-2">
                                <FormField
                                    htmlFor="customer_id"
                                    label="Pelanggan / Institusi Pemesan"
                                    required
                                    error={errors.customer_id}
                                >
                                    <select
                                        id="customer_id"
                                        value={data.customer_id}
                                        onChange={(e) =>
                                            setData(
                                                'customer_id',
                                                e.target.value,
                                            )
                                        }
                                        className={FORM_INPUT_CLASS}
                                    >
                                        {customers.map((customer) => (
                                            <option
                                                key={customer.id}
                                                value={String(customer.id)}
                                            >
                                                {customer.name} (
                                                {customer.phone ?? 'No HP: -'})
                                            </option>
                                        ))}
                                    </select>
                                </FormField>
                            </div>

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
                            </FormField>

                            <FormField
                                htmlFor="status"
                                label="Status Pesanan"
                                required
                                error={errors.status}
                            >
                                <select
                                    id="status"
                                    value={data.status}
                                    onChange={(e) =>
                                        setData(
                                            'status',
                                            e.target
                                                .value as CateringOrderStatus,
                                        )
                                    }
                                    className={FORM_INPUT_CLASS}
                                >
                                    <option value="pending">
                                        Pending (Menunggu Konfirmasi)
                                    </option>
                                    <option value="confirmed">
                                        Dikonfirmasi
                                    </option>
                                    <option value="processing">
                                        Diproses (Produksi)
                                    </option>
                                    <option value="delivered">
                                        Selesai (Terkirim)
                                    </option>
                                    <option value="cancelled">
                                        Dibatalkan
                                    </option>
                                </select>
                            </FormField>

                            {(isBackdate ||
                                Boolean(errors.backdate_reason) ||
                                data.backdate_reason.trim().length > 0) && (
                                <div className="rounded-input border border-amber-200 bg-amber-50/70 p-4 md:col-span-2">
                                    <label
                                        htmlFor="backdate_reason"
                                        className="mb-1.5 block text-label uppercase text-amber-900"
                                    >
                                        Alasan Pencatatan Mundur{' '}
                                        {isBackdate && (
                                            <span className="text-danger-text">
                                                *
                                            </span>
                                        )}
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
                                        placeholder="Jelaskan alasan pencatatan tanggal lampau minimal 5 karakter..."
                                    />
                                    <p className="mt-1 text-small text-amber-800">
                                        Wajib diisi minimal 5 karakter bila
                                        tanggal sudah lewat. Catatan pesanan
                                        tidak menggantikan alasan ini.
                                    </p>
                                    {errors.backdate_reason && (
                                        <p className="mt-1 text-small font-medium text-danger-text">
                                            {errors.backdate_reason}
                                        </p>
                                    )}
                                </div>
                            )}

                            <div className="md:col-span-2">
                                <FormField
                                    htmlFor="notes"
                                    label="Catatan Khusus / Instruksi Tambahan"
                                    error={errors.notes}
                                >
                                    <TextareaInput
                                        id="notes"
                                        rows={3}
                                        value={data.notes}
                                        onChange={(e) =>
                                            setData('notes', e.target.value)
                                        }
                                        placeholder="Contoh: Pengiriman sebelum jam 11 siang, kemasan ramah lingkungan, sambal dipisah..."
                                    />
                                </FormField>
                            </div>
                        </div>
                    </Card>

                    <Card padding={false} className="overflow-hidden">
                        <div className="border-b border-line px-6 py-5">
                            <h2 className="text-lg font-semibold text-ink">
                                Rincian Menu Hidangan Saat Ini
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Rincian menu tidak dapat diubah dari halaman
                                ini.
                            </p>
                        </div>

                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Rincian menu pesanan saat ini"
                            className="overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Menu
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Porsi
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Harga
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Subtotal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {order.details.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-6 py-4 font-medium text-ink">
                                                {item.product_name}
                                            </td>
                                            <td className="px-6 py-4 tabular-nums text-ink">
                                                {item.quantity}
                                            </td>
                                            <td className="px-6 py-4 text-right tabular-nums text-ink">
                                                {formatRupiah(item.unit_price)}
                                            </td>
                                            <td className="px-6 py-4 text-right font-medium tabular-nums text-ink">
                                                {formatRupiah(item.subtotal)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="border-t border-line bg-primary/5">
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-6 py-4 text-right text-label uppercase text-muted"
                                        >
                                            Total Pembayaran
                                        </td>
                                        <td className="px-6 py-4 text-right text-lg font-semibold tabular-nums text-primary">
                                            {order.formatted_total}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('catering-orders.show', order.id)}
                            routeName="catering-orders.show"
                        >
                            Batal
                        </Button>
                        <Button type="submit" loading={processing}>
                            Simpan Perubahan
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
