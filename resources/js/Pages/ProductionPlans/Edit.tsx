import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS, FORM_LABEL_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type {
    ProductionPlanEditProps,
    ProductionPlanStatusValue,
} from '@/types/production';

const READONLY_CLASS =
    'block w-full rounded-input border border-line bg-slate-50 px-3 py-2.5 text-body text-slate-600 cursor-not-allowed';

interface EditItemInput {
    product_id: number;
    planned_quantity: number;
    notes: string;
}

export default function Edit({ plan, statuses }: ProductionPlanEditProps) {
    const isOrderLocked = plan.catering_order_id !== null;

    const { data, setData, put, processing, errors } = useForm<{
        catering_order_id: number | null;
        plan_date: string;
        production_date: string;
        status: ProductionPlanStatusValue;
        notes: string;
        items: EditItemInput[];
    }>({
        catering_order_id: plan.catering_order_id,
        plan_date: plan.plan_date,
        production_date: plan.production_date,
        status: plan.status,
        notes: plan.notes ?? '',
        items: plan.details.map((detail) => ({
            product_id: detail.product_id,
            planned_quantity: detail.planned_quantity,
            notes: detail.notes ?? '',
        })),
    });

    const handleItemNoteChange = (index: number, note: string) => {
        const nextItems = data.items.map((item, idx) =>
            idx === index ? { ...item, notes: note } : item,
        );
        setData('items', nextItems);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(route('production-plans.update', plan.id));
    };

    return (
        <ErpLayout title={`Edit Rencana ${plan.plan_number}`}>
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
                        <AppLink
                            href={route('production-plans.show', plan.id)}
                            routeName="production-plans.show"
                            className="text-muted transition hover:text-primary"
                        >
                            Detail Rencana
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Edit Rencana</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Edit Rencana Produksi: {plan.plan_number}
                        </h1>
                    </div>
                    <p className="mt-1 text-small text-muted">
                        Perbarui tanggal perencanaan, status operasional, atau
                        catatan dapur. Menu dan porsi terkunci mengikuti
                        pesanan.
                    </p>
                </div>

                <AppLink
                    href={route('production-plans.show', plan.id)}
                    routeName="production-plans.show"
                    className="inline-flex items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5 sm:self-auto"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    <span>Kembali ke Detail</span>
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errors} />

                <form
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-6"
                >
                    {/* Bagian 1 */}
                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Jadwal &amp; Status Rencana Produksi
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Atur tanggal perencanaan, status operasional,
                                dan catatan dapur.
                            </p>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-3">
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
                                    required
                                    value={data.plan_date}
                                    onChange={(event) =>
                                        setData('plan_date', event.target.value)
                                    }
                                    className={FORM_INPUT_CLASS}
                                />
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
                                    Tanggal Jadwal Masak{' '}
                                    <span className="text-danger-text">*</span>
                                </label>
                                <input
                                    type="date"
                                    name="production_date"
                                    id="production_date"
                                    required
                                    readOnly={isOrderLocked}
                                    value={data.production_date}
                                    onChange={(event) => {
                                        if (!isOrderLocked) {
                                            setData(
                                                'production_date',
                                                event.target.value,
                                            );
                                        }
                                    }}
                                    className={
                                        isOrderLocked
                                            ? READONLY_CLASS
                                            : FORM_INPUT_CLASS
                                    }
                                />
                                {errors.production_date && (
                                    <p className="mt-1 text-small text-danger-text">
                                        {errors.production_date}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="status"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Status Rencana{' '}
                                    <span className="text-danger-text">*</span>
                                </label>
                                <select
                                    name="status"
                                    id="status"
                                    required
                                    value={data.status}
                                    onChange={(event) =>
                                        setData(
                                            'status',
                                            event.target
                                                .value as ProductionPlanStatusValue,
                                        )
                                    }
                                    className={FORM_INPUT_CLASS}
                                >
                                    {statuses.map((st) => (
                                        <option key={st.value} value={st.value}>
                                            {st.label}
                                        </option>
                                    ))}
                                </select>
                                {errors.status && (
                                    <p className="mt-1 text-small text-danger-text">
                                        {errors.status}
                                    </p>
                                )}
                            </div>

                            <div className="md:col-span-3">
                                <div className={FORM_LABEL_CLASS}>
                                    Pesanan Catering Terkait
                                </div>
                                {plan.catering_order ? (
                                    <div
                                        className={`${READONLY_CLASS} font-medium text-ink`}
                                    >
                                        {plan.catering_order.order_number} —{' '}
                                        {plan.catering_order.customer_name}
                                    </div>
                                ) : (
                                    <div className={READONLY_CLASS}>
                                        Rencana lama (tanpa referensi pesanan)
                                    </div>
                                )}
                            </div>

                            <div className="md:col-span-3">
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
                                    Daftar Menu Hidangan (Terkunci)
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Menu dan jumlah porsi terkunci mengikuti
                                    snapshot rencana produksi.
                                </p>
                            </div>
                            <span className="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full border border-blue-200/70 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                                <Icon name="lock" className="h-3.5 w-3.5" />
                                <span>Terkunci</span>
                            </span>
                        </div>

                        <div className="mt-6 space-y-4">
                            {plan.details.map((detail, index) => (
                                <div
                                    key={detail.id}
                                    className="rounded-input border border-line bg-primary/5 p-4"
                                >
                                    <div className="mb-3 flex items-center justify-between">
                                        <span className="text-label uppercase text-muted">
                                            Menu #{index + 1}
                                        </span>
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
                                        <div className="md:col-span-6">
                                            <div className={FORM_LABEL_CLASS}>
                                                Menu Makanan
                                            </div>
                                            <div
                                                className={`${READONLY_CLASS} font-medium text-ink`}
                                            >
                                                {detail.product_name}
                                            </div>
                                        </div>

                                        <div className="md:col-span-3">
                                            <div className={FORM_LABEL_CLASS}>
                                                Target Porsi
                                            </div>
                                            <div
                                                className={`${READONLY_CLASS} font-semibold text-ink`}
                                            >
                                                {detail.planned_quantity.toLocaleString(
                                                    'id-ID',
                                                )}{' '}
                                                porsi
                                            </div>
                                        </div>

                                        <div className="md:col-span-3">
                                            <label
                                                htmlFor={`plan_notes_${index}`}
                                                className={FORM_LABEL_CLASS}
                                            >
                                                Catatan Khusus (Opsional)
                                            </label>
                                            <input
                                                id={`plan_notes_${index}`}
                                                type="text"
                                                value={
                                                    data.items[index]?.notes ??
                                                    ''
                                                }
                                                onChange={(event) =>
                                                    handleItemNoteChange(
                                                        index,
                                                        event.target.value,
                                                    )
                                                }
                                                className={FORM_INPUT_CLASS}
                                            />
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="mt-6 flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-line pt-6">
                            <div>
                                <div className="text-label uppercase text-muted">
                                    Total Ragam Menu
                                </div>
                                <div className="mt-1 text-body font-medium text-ink">
                                    {plan.details.length} menu
                                </div>
                            </div>
                            <div>
                                <div className="text-label uppercase text-muted">
                                    Total Target Masak
                                </div>
                                <div className="mt-1 text-2xl font-semibold text-primary">
                                    {plan.total_planned.toLocaleString('id-ID')}{' '}
                                    porsi
                                </div>
                            </div>
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('production-plans.show', plan.id)}
                            routeName="production-plans.show"
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            loading={processing}
                            loadingText="Menyimpan..."
                        >
                            Simpan Perubahan Rencana
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
