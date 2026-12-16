import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { MaterialUsageCreateProps } from '@/types/kitchen';

const QTY_FORMAT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 3,
    maximumFractionDigits: 3,
});

interface UsageRowInput {
    ingredient_id: number;
    ingredient_name: string;
    planned_quantity: number;
    actual_quantity: string;
    remaining_quantity: string;
    unit: string;
    notes: string;
}

export default function Create({ plan, items }: MaterialUsageCreateProps) {
    const { data, setData, post, processing, errors } = useForm<{
        items: UsageRowInput[];
    }>({
        items: items.map((item) => ({
            ingredient_id: item.ingredient_id,
            ingredient_name: item.ingredient_name,
            planned_quantity: item.planned_quantity,
            actual_quantity: String(item.actual_quantity),
            remaining_quantity: String(item.remaining_quantity ?? 0),
            unit: item.unit,
            notes: item.notes ?? '',
        })),
    });

    const updateItem = (
        index: number,
        field: 'actual_quantity' | 'remaining_quantity' | 'notes',
        value: string,
    ) => {
        setData(
            'items',
            data.items.map((row, idx) =>
                idx === index ? { ...row, [field]: value } : row,
            ),
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('production-plans.material-usages.store', plan.id));
    };

    const errorBag = errors as Record<string, string | undefined>;

    return (
        <ErpLayout title={`Catat Pemakaian Bahan ${plan.plan_number}`}>
            {/* Header */}
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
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
                        <span className="text-primary">
                            Catat Pemakaian Bahan
                        </span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Catat Pemakaian Bahan Riil Dapur
                        </h1>
                    </div>
                    <p className="mt-1 text-small text-muted">
                        Rencana produksi {plan.plan_number} &middot; Tanggal
                        masak {plan.production_date ?? '-'}
                    </p>
                </div>

                <AppLink
                    href={route('production-plans.show', plan.id)}
                    routeName="production-plans.show"
                    className="inline-flex items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5 sm:self-auto"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    <span>Kembali ke Rencana</span>
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errorBag} />

                <Card padding={false} className="overflow-hidden">
                    <div className="border-b border-line px-6 py-5">
                        <h2 className="text-lg font-semibold text-ink">
                            Pemakaian Bahan Baku Riil
                        </h2>
                        <p className="mt-0.5 text-small text-muted">
                            Bandingkan takaran standar resep dengan jumlah bahan
                            yang benar-benar habis dipakai saat memasak. Isi
                            catatan jika ada bahan tumpah, susut, atau sisa
                            layak simpan.
                        </p>
                    </div>

                    <form onSubmit={handleSubmit}>
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Form pencatatan pemakaian bahan riil"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Bahan Baku
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Kebutuhan Rencana
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Pemakaian Riil{' '}
                                            <span className="text-danger-text">
                                                *
                                            </span>
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Sisa Layak
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Satuan
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Catatan Dapur
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {data.items.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-6 py-10 text-center text-muted"
                                            >
                                                Tidak ada komposisi resep bahan
                                                baku yang terdaftar pada menu
                                                rencana produksi ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        data.items.map((item, index) => (
                                            <tr
                                                key={item.ingredient_id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="px-6 py-4 font-medium text-ink">
                                                    {item.ingredient_name}
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-4 text-right text-ink">
                                                    {QTY_FORMAT.format(
                                                        item.planned_quantity,
                                                    )}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <input
                                                        type="number"
                                                        step="0.001"
                                                        min="0"
                                                        required
                                                        aria-label={`Pemakaian riil ${item.ingredient_name}`}
                                                        value={
                                                            item.actual_quantity
                                                        }
                                                        onChange={(event) =>
                                                            updateItem(
                                                                index,
                                                                'actual_quantity',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className={`${FORM_INPUT_CLASS} w-32 text-right`}
                                                    />
                                                    {errorBag[
                                                        `items.${index}.actual_quantity`
                                                    ] && (
                                                        <p className="mt-1 text-xs text-danger-text">
                                                            {
                                                                errorBag[
                                                                    `items.${index}.actual_quantity`
                                                                ]
                                                            }
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <input
                                                        type="number"
                                                        step="0.001"
                                                        min="0"
                                                        aria-label={`Sisa layak ${item.ingredient_name}`}
                                                        value={
                                                            item.remaining_quantity
                                                        }
                                                        onChange={(event) =>
                                                            updateItem(
                                                                index,
                                                                'remaining_quantity',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className={`${FORM_INPUT_CLASS} w-28 text-right`}
                                                    />
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-4 text-muted">
                                                    {item.unit}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <input
                                                        type="text"
                                                        aria-label={`Catatan dapur ${item.ingredient_name}`}
                                                        value={item.notes}
                                                        onChange={(event) =>
                                                            updateItem(
                                                                index,
                                                                'notes',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="Misal: sesuai resep atau sisa layak simpan..."
                                                        className={
                                                            FORM_INPUT_CLASS
                                                        }
                                                    />
                                                    {errorBag[
                                                        `items.${index}.notes`
                                                    ] && (
                                                        <p className="mt-1 text-xs text-danger-text">
                                                            {
                                                                errorBag[
                                                                    `items.${index}.notes`
                                                                ]
                                                            }
                                                        </p>
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {data.items.length > 0 && (
                            <div className="flex items-center justify-end gap-3 border-t border-line px-6 py-4">
                                <Button
                                    variant="outline"
                                    href={route(
                                        'production-plans.show',
                                        plan.id,
                                    )}
                                    routeName="production-plans.show"
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    loading={processing}
                                    loadingText="Menyimpan..."
                                >
                                    Simpan Realisasi Pemakaian
                                </Button>
                            </div>
                        )}
                    </form>
                </Card>
            </div>
        </ErpLayout>
    );
}
