import { useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS, FORM_LABEL_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import type { ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type {
    AvailableOrderForPlan,
    ProductionPlanCreateProps,
} from '@/types/production';

const READONLY_CLASS =
    'block w-full rounded-input border border-line bg-slate-50 px-3 py-2.5 text-body text-slate-600 cursor-not-allowed';

interface PlanItemInput {
    product_id: number;
    product_name: string;
    recipe_items_count: number;
    planned_quantity: number;
    notes: string;
}

function buildItemsFromOrder(order: AvailableOrderForPlan | undefined): PlanItemInput[] {
    if (!order || !Array.isArray(order.items)) {
        return [];
    }

    return order.items.map((item) => ({
        product_id: item.product_id,
        product_name: item.product_name || 'Menu',
        recipe_items_count: item.recipe_items_count || 0,
        planned_quantity: item.planned_quantity,
        notes: item.notes || '',
    }));
}

export default function Create({
    availableOrders,
    selectedOrderId,
    defaultPlanDate,
    defaultProductionDate,
}: ProductionPlanCreateProps) {
    const initialOrder = availableOrders.find((o) => o.id === selectedOrderId);
    const initialProductionDate =
        initialOrder?.delivery_date || defaultProductionDate;
    const initialPlanDate =
        initialOrder?.delivery_date && defaultPlanDate > initialOrder.delivery_date
            ? initialOrder.delivery_date
            : defaultPlanDate;

    const { data, setData, post, processing, errors } = useForm<{
        catering_order_id: string;
        plan_date: string;
        production_date: string;
        notes: string;
        items: PlanItemInput[];
    }>({
        catering_order_id: initialOrder ? String(initialOrder.id) : '',
        plan_date: initialPlanDate,
        production_date: initialProductionDate,
        notes: '',
        items: buildItemsFromOrder(initialOrder),
    });

    const orderOptions = useMemo<ComboboxOption[]>(
        () =>
            availableOrders.map((ord) => ({
                value: String(ord.id),
                label: `${ord.order_number} — ${ord.customer_name}`,
                description: `Acara: ${ord.delivery_date_label} · ${ord.total_portions.toLocaleString('id-ID')} porsi`,
                keywords: `${ord.order_number} ${ord.customer_name} ${ord.delivery_date_label}`,
            })),
        [availableOrders],
    );

    const handleOrderChange = (orderId: string) => {
        const order = availableOrders.find((o) => String(o.id) === orderId);
        const nextProductionDate = order?.delivery_date || defaultProductionDate;
        const nextPlanDate =
            order?.delivery_date && data.plan_date > order.delivery_date
                ? order.delivery_date
                : data.plan_date;

        setData({
            ...data,
            catering_order_id: order ? String(order.id) : '',
            plan_date: nextPlanDate,
            production_date: nextProductionDate,
            items: buildItemsFromOrder(order),
        });
    };

    const handleItemNoteChange = (index: number, note: string) => {
        const nextItems = data.items.map((item, idx) =>
            idx === index ? { ...item, notes: note } : item,
        );
        setData('items', nextItems);
    };

    const totalPlannedQuantity = useMemo(
        () =>
            data.items.reduce(
                (sum, item) => sum + (Number(item.planned_quantity) || 0),
                0,
            ),
        [data.items],
    );

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('production-plans.store'));
    };

    return (
        <ErpLayout title="Buat Rencana Produksi">
            {/* Header */}
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('production-plans.index')}
                            routeName="production-plans.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Rencana Produksi
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Buat Rencana Baru</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Susun Rencana Produksi &amp; Jadwal Masak
                        </h1>
                    </div>
                    <p className="mt-1 text-small text-muted">
                        Pilih pesanan katering terkonfirmasi. Tanggal masak,
                        menu, dan target porsi terkunci otomatis mengikuti
                        pesanan.
                    </p>
                </div>

                <AppLink
                    href={route('production-plans.index')}
                    routeName="production-plans.index"
                    className="inline-flex items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5 sm:self-auto"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    <span>Kembali ke Daftar</span>
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errors} />

                {availableOrders.length === 0 && (
                    <div
                        className="rounded-input border border-amber-200 bg-amber-50 p-4 text-body text-amber-800"
                        role="alert"
                    >
                        <p className="font-semibold">
                            Belum ada pesanan katering terkonfirmasi yang
                            menunggu rencana produksi.
                        </p>
                        <p className="mt-1 text-small">
                            Pastikan Admin sudah mencatat dan mengonfirmasi
                            pesanan katering, atau periksa daftar rencana
                            produksi yang sudah ada.
                        </p>
                    </div>
                )}

                <form
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-6"
                >
                    {/* Bagian 1 */}
                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi Pesanan &amp; Jadwal Pelaksanaan
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Rencana produksi wajib terhubung ke pesanan
                                katering berstatus Dikonfirmasi yang belum
                                memiliki rencana aktif.
                            </p>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                            <div className="md:col-span-2">
                                <label
                                    htmlFor="catering_order_id"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Pesanan Catering{' '}
                                    <span className="text-danger-text">*</span>
                                </label>
                                <Combobox
                                    id="catering_order_id"
                                    value={data.catering_order_id}
                                    options={orderOptions}
                                    onValueChange={handleOrderChange}
                                    placeholder="-- Pilih Pesanan Catering Terkonfirmasi --"
                                    searchPlaceholder="Cari nomor pesanan atau nama pelanggan..."
                                    emptyText="Tidak ada pesanan terkonfirmasi yang cocok."
                                    disabled={availableOrders.length === 0}
                                />
                                <p className="mt-1 text-small text-muted">
                                    Hanya pesanan berstatus Dikonfirmasi dan
                                    belum memiliki rencana aktif yang dapat
                                    dipilih.
                                </p>
                                {errors.catering_order_id && (
                                    <p className="mt-1 text-small text-danger-text">
                                        {errors.catering_order_id}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="plan_date"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Tanggal Perencanaan{' '}
                                    <span className="text-danger-text">*</span>
                                </label>
                                <input
                                    type="date"
                                    name="plan_date"
                                    id="plan_date"
                                    value={data.plan_date}
                                    onChange={(event) =>
                                        setData('plan_date', event.target.value)
                                    }
                                    required
                                    className={FORM_INPUT_CLASS}
                                />
                                <p className="mt-1 text-small text-muted">
                                    Tanggal saat dokumen rencana ini dibuat.
                                </p>
                                {errors.plan_date && (
                                    <p className="mt-1 text-small text-danger-text">
                                        {errors.plan_date}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="production_date"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Tanggal Jadwal Masak / Produksi{' '}
                                    <span className="text-danger-text">*</span>
                                </label>
                                <input
                                    type="date"
                                    name="production_date"
                                    id="production_date"
                                    value={data.production_date}
                                    readOnly
                                    required
                                    className={READONLY_CLASS}
                                />
                                <p className="mt-1 text-small text-muted">
                                    Terkunci otomatis mengikuti tanggal pesanan
                                    katering yang dipilih.
                                </p>
                                {errors.production_date && (
                                    <p className="mt-1 text-small text-danger-text">
                                        {errors.production_date}
                                    </p>
                                )}
                            </div>

                            <div className="md:col-span-2">
                                <label
                                    htmlFor="notes"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Catatan Operasional / Instruksi Khusus
                                    (Opsional)
                                </label>
                                <textarea
                                    name="notes"
                                    id="notes"
                                    rows={2}
                                    value={data.notes}
                                    onChange={(event) =>
                                        setData('notes', event.target.value)
                                    }
                                    placeholder="Contoh: Shift pagi, pesanan katering kantor dinas, packing box ramah lingkungan..."
                                    className={FORM_INPUT_CLASS}
                                />
                                {errors.notes && (
                                    <p className="mt-1 text-small text-danger-text">
                                        {errors.notes}
                                    </p>
                                )}
                            </div>
                        </div>
                    </Card>

                    {/* Bagian 2 */}
                    <Card className="w-full sm:p-8">
                        <div className="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-ink">
                                    Daftar Menu Hidangan (Terkunci dari Pesanan)
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Menu dan jumlah porsi diambil langsung dari
                                    snapshot pesanan katering agar sinkron
                                    dengan BOM, Material Request, dan Realisasi.
                                </p>
                            </div>
                            <span className="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full border border-blue-200/70 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                                <Icon name="lock" className="h-3.5 w-3.5" />
                                <span>Menu &amp; Porsi Terkunci</span>
                            </span>
                        </div>

                        <div className="mt-6">
                            {data.items.length === 0 ? (
                                <div className="rounded-input border border-dashed border-line bg-slate-50 p-6 text-center text-small text-muted">
                                    Pilih <strong>Pesanan Catering</strong> di
                                    atas untuk memuat daftar menu dan jumlah
                                    porsi yang terkunci.
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {data.items.map((item, index) => (
                                        <div
                                            key={`${item.product_id}-${index}`}
                                            className="rounded-input border border-line bg-primary/5 p-4"
                                        >
                                            <div className="mb-3 flex items-center justify-between">
                                                <span className="text-label uppercase text-muted">
                                                    Menu #{index + 1}
                                                </span>
                                                <span className="text-xs font-medium text-blue-700">
                                                    Dari Pesanan
                                                </span>
                                            </div>

                                            <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
                                                <div className="md:col-span-6">
                                                    <div
                                                        className={
                                                            FORM_LABEL_CLASS
                                                        }
                                                    >
                                                        Menu Makanan
                                                    </div>
                                                    <div
                                                        className={`${READONLY_CLASS} font-medium text-ink`}
                                                    >
                                                        {item.product_name}
                                                    </div>
                                                    <div className="mt-1.5">
                                                        {item.recipe_items_count >
                                                        0 ? (
                                                            <span className="text-small font-medium text-primary">
                                                                Resep bahan siap
                                                                (
                                                                {
                                                                    item.recipe_items_count
                                                                }{' '}
                                                                bahan)
                                                            </span>
                                                        ) : (
                                                            <span className="text-small font-medium text-amber-700">
                                                                Resep belum
                                                                diracik,
                                                                kebutuhan bahan
                                                                belum dapat
                                                                dihitung
                                                                otomatis
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="md:col-span-3">
                                                    <div
                                                        className={
                                                            FORM_LABEL_CLASS
                                                        }
                                                    >
                                                        Target Porsi
                                                    </div>
                                                    <div
                                                        className={`${READONLY_CLASS} font-semibold text-ink`}
                                                    >
                                                        {item.planned_quantity.toLocaleString(
                                                            'id-ID',
                                                        )}{' '}
                                                        porsi
                                                    </div>
                                                </div>

                                                <div className="md:col-span-3">
                                                    <label
                                                        htmlFor={`plan_notes_${index}`}
                                                        className={
                                                            FORM_LABEL_CLASS
                                                        }
                                                    >
                                                        Catatan Khusus
                                                        (Opsional)
                                                    </label>
                                                    <input
                                                        id={`plan_notes_${index}`}
                                                        type="text"
                                                        aria-label="Catatan khusus rencana produksi"
                                                        value={item.notes}
                                                        onChange={(event) =>
                                                            handleItemNoteChange(
                                                                index,
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="Contoh: pisah kuah, rendah garam"
                                                        className={
                                                            FORM_INPUT_CLASS
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="mt-6 flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-line pt-6">
                            <div>
                                <div className="text-label uppercase text-muted">
                                    Total Ragam Menu
                                </div>
                                <div className="mt-1 text-body font-medium text-ink">
                                    {data.items.length} menu
                                </div>
                            </div>
                            <div>
                                <div className="text-label uppercase text-muted">
                                    Total Target Masak
                                </div>
                                <div className="mt-1 text-2xl font-semibold text-primary">
                                    {totalPlannedQuantity.toLocaleString(
                                        'id-ID',
                                    )}{' '}
                                    porsi
                                </div>
                            </div>
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('production-plans.index')}
                            routeName="production-plans.index"
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            loading={processing}
                            loadingText="Menyimpan..."
                            disabled={
                                !data.catering_order_id ||
                                data.items.length === 0
                            }
                        >
                            Simpan Rencana Produksi
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
