import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS, FORM_LABEL_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { ProductionCreateProps } from '@/types/kitchen';

const MATERIAL_QTY_FORMAT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 3,
});

interface RealizationItemInput {
    detail_id: number;
    actual_quantity: string;
    notes: string;
    confirm_over_target: boolean;
}

interface RealizationMaterialInput {
    ingredient_id: number;
    planned_quantity: number;
    unit: string;
    actual_quantity: string;
    remaining_quantity: string;
    notes: string;
}

function formatPlainNumber(value: number): string {
    if (!Number.isFinite(value)) {
        return '0';
    }
    return Number(value.toFixed(3)).toString();
}

export default function Create({
    today,
    plan,
    materialUsageItems,
}: ProductionCreateProps) {
    const { data, setData, post, processing, errors } = useForm<{
        production_date: string;
        notes: string;
        items: RealizationItemInput[];
        material_usages: RealizationMaterialInput[];
    }>({
        production_date: today,
        notes: '',
        items: plan.details.map((detail) => ({
            detail_id: detail.id,
            actual_quantity:
                detail.actual_quantity > 0
                    ? String(detail.actual_quantity)
                    : '',
            notes: detail.production_notes ?? '',
            confirm_over_target: false,
        })),
        material_usages: materialUsageItems.map((item) => ({
            ingredient_id: item.ingredient_id,
            planned_quantity: item.planned_quantity,
            unit: item.unit,
            actual_quantity: formatPlainNumber(item.actual_quantity),
            remaining_quantity: formatPlainNumber(item.remaining_quantity ?? 0),
            notes: item.notes ?? '',
        })),
    });

    const updateItem = <K extends keyof RealizationItemInput>(
        index: number,
        field: K,
        value: RealizationItemInput[K],
    ) => {
        setData(
            'items',
            data.items.map((row, idx) =>
                idx === index ? { ...row, [field]: value } : row,
            ),
        );
    };

    const updateMaterialUsage = (
        index: number,
        field: 'actual_quantity' | 'remaining_quantity' | 'notes',
        value: string,
    ) => {
        setData(
            'material_usages',
            data.material_usages.map((row, idx) =>
                idx === index ? { ...row, [field]: value } : row,
            ),
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('production-plans.realization.store', plan.id));
    };

    const errorBag = errors as Record<string, string | undefined>;

    return (
        <ErpLayout title="Catat Realisasi Masak">
            {/* Header */}
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('productions.index')}
                            routeName="productions.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Realisasi
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Catat Realisasi</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Pencatatan Realisasi Masak Dapur
                        </h1>
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-small font-medium text-amber-800">
                            <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                            {plan.status_label}
                        </span>
                    </div>
                    <p className="mt-1 text-small text-muted">
                        Input jumlah porsi yang berhasil dimasak untuk setiap
                        menu pada rencana{' '}
                        <span className="font-medium text-ink">
                            {plan.plan_number}
                        </span>
                        .
                    </p>
                </div>

                <AppLink
                    href={route('productions.index')}
                    routeName="productions.index"
                    className="inline-flex items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5 sm:self-auto"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    <span>Kembali ke Daftar</span>
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errorBag} />

                {/* Informasi rencana */}
                <Card className="w-full sm:p-8">
                    <div className="border-b border-line pb-4">
                        <h2 className="text-lg font-semibold text-ink">
                            Informasi Rencana Produksi
                        </h2>
                    </div>

                    <dl className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Nomor Rencana
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.plan_number}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Jadwal Tanggal Masak
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.production_date ?? '-'}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Dibuat Oleh
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.creator_name ?? '-'}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Total Menu / Target Porsi
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.details.length} menu /{' '}
                                {plan.total_planned} porsi
                            </dd>
                        </div>

                        {plan.notes && (
                            <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2 lg:col-span-4">
                                <dt className="text-label uppercase text-muted">
                                    Catatan Rencana
                                </dt>
                                <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-ink">
                                    {plan.notes}
                                </dd>
                            </div>
                        )}
                    </dl>
                </Card>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Parameter realisasi */}
                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Parameter Realisasi Hari Ini
                            </h2>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                            <div>
                                <label
                                    htmlFor="production_date"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Tanggal Pelaksanaan Masak{' '}
                                    <span className="text-danger-text">*</span>
                                </label>
                                <input
                                    type="date"
                                    name="production_date"
                                    id="production_date"
                                    value={data.production_date}
                                    onChange={(event) =>
                                        setData(
                                            'production_date',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className={FORM_INPUT_CLASS}
                                />
                                <p className="mt-1 text-small text-muted">
                                    Tanggal fisik masakan diselesaikan oleh tim
                                    dapur.
                                </p>
                            </div>

                            <div>
                                <label
                                    htmlFor="notes"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Catatan Umum Dapur (Opsional)
                                </label>
                                <input
                                    type="text"
                                    name="notes"
                                    id="notes"
                                    value={data.notes}
                                    onChange={(event) =>
                                        setData('notes', event.target.value)
                                    }
                                    placeholder="Contoh: Batch masak selesai tepat waktu, tidak ada kendala."
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>
                        </div>
                    </Card>

                    {/* Tabel perbandingan */}
                    <Card padding={false} className="overflow-hidden">
                        <div className="border-b border-line px-6 py-5">
                            <h2 className="text-lg font-semibold text-ink">
                                Perbandingan Porsi Rencana vs Porsi Aktual Masak
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Masukkan jumlah porsi matang riil untuk
                                masing-masing hidangan. Status Selesai otomatis
                                jika seluruh menu memenuhi target.
                            </p>
                        </div>

                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Perbandingan porsi rencana dan porsi aktual masak"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="w-12 px-6 py-3.5 text-center text-label uppercase text-muted"
                                        >
                                            No
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Menu Hidangan
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Porsi Rencana
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Status Riil
                                        </th>
                                        <th
                                            scope="col"
                                            className="w-48 px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Porsi Aktual Baru
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Catatan Menu
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {plan.details.map((detail, index) => {
                                        const currentActual =
                                            detail.actual_quantity ?? 0;
                                        const isMet =
                                            currentActual >=
                                            detail.planned_quantity;
                                        const row = data.items[index];

                                        return (
                                            <tr
                                                key={detail.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="px-6 py-4 text-center text-small text-muted">
                                                    {index + 1}
                                                </td>
                                                <td className="px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {detail.product_name}
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        Satuan:{' '}
                                                        {detail.unit || 'porsi'}
                                                        {detail.notes
                                                            ? ` · ${detail.notes}`
                                                            : ''}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 font-medium text-ink">
                                                    {detail.planned_quantity}{' '}
                                                    porsi
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    {currentActual === 0 ? (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-small font-medium text-gray-600">
                                                            <span className="h-1.5 w-1.5 rounded-full bg-gray-400" />
                                                            Belum dimasak
                                                        </span>
                                                    ) : isMet ? (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                                                            <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                                                            Tercapai (
                                                            {currentActual})
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-small font-medium text-amber-800">
                                                            <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                                                            Parsial (
                                                            {currentActual}/
                                                            {
                                                                detail.planned_quantity
                                                            }
                                                            )
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4">
                                                    <input
                                                        type="number"
                                                        aria-label={`Porsi aktual ${detail.product_name}`}
                                                        value={
                                                            row?.actual_quantity ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            updateItem(
                                                                index,
                                                                'actual_quantity',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        min={0}
                                                        step={1}
                                                        placeholder={String(
                                                            detail.planned_quantity,
                                                        )}
                                                        required
                                                        className={`${FORM_INPUT_CLASS} text-right ${
                                                            errorBag[
                                                                `items.${index}.actual_quantity`
                                                            ]
                                                                ? 'border-danger-text'
                                                                : ''
                                                        }`}
                                                    />
                                                    {errorBag[
                                                        `items.${index}.actual_quantity`
                                                    ] && (
                                                        <span className="mt-1 block text-small text-danger-text">
                                                            {
                                                                errorBag[
                                                                    `items.${index}.actual_quantity`
                                                                ]
                                                            }
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4">
                                                    <input
                                                        type="text"
                                                        aria-label={`Catatan produksi ${detail.product_name}`}
                                                        value={row?.notes ?? ''}
                                                        onChange={(event) =>
                                                            updateItem(
                                                                index,
                                                                'notes',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="Contoh: rasa dan kematangan sesuai SOP (wajib jika melebihi target)"
                                                        className={
                                                            FORM_INPUT_CLASS
                                                        }
                                                    />
                                                    {errorBag[
                                                        `items.${index}.notes`
                                                    ] && (
                                                        <span className="mt-1 block text-xs text-danger-text">
                                                            {
                                                                errorBag[
                                                                    `items.${index}.notes`
                                                                ]
                                                            }
                                                        </span>
                                                    )}
                                                    <label className="mt-1.5 inline-flex items-center gap-1.5 text-xs text-muted">
                                                        <input
                                                            type="checkbox"
                                                            checked={Boolean(
                                                                row?.confirm_over_target,
                                                            )}
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    index,
                                                                    'confirm_over_target',
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                            className="rounded border-line text-primary focus:ring-primary"
                                                        />
                                                        <span>
                                                            Konfirmasi jika
                                                            porsi melebihi
                                                            target
                                                        </span>
                                                    </label>
                                                    {errorBag[
                                                        `items.${index}.confirm_over_target`
                                                    ] && (
                                                        <span className="mt-1 block text-xs text-danger-text">
                                                            {
                                                                errorBag[
                                                                    `items.${index}.confirm_over_target`
                                                                ]
                                                            }
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    {/* Pemakaian Bahan Aktual */}
                    {materialUsageItems.length > 0 && (
                        <Card padding={false} className="overflow-hidden">
                            <div className="border-b border-line px-6 py-5">
                                <h2 className="text-lg font-semibold text-ink">
                                    Pemakaian Bahan Baku Aktual &amp; Sisa Layak
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Isi pemakaian riil dan sisa bahan layak
                                    pakai selama memasak. Realisasi tidak
                                    mengurangi stok gudang lagi (stok sudah
                                    dikeluarkan saat Material Request); sisa
                                    layak pakai akan menunggu konfirmasi
                                    pengembalian oleh Gudang.
                                </p>
                            </div>

                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Pemakaian bahan baku aktual dan sisa layak"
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
                                                Target Resep
                                            </th>
                                            <th
                                                scope="col"
                                                className="w-36 px-4 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Terpakai
                                            </th>
                                            <th
                                                scope="col"
                                                className="w-36 px-4 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Sisa Layak
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Catatan Pemakaian
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line bg-white">
                                        {materialUsageItems.map(
                                            (mItem, mIdx) => {
                                                const row =
                                                    data.material_usages[mIdx];

                                                return (
                                                    <tr
                                                        key={
                                                            mItem.ingredient_id
                                                        }
                                                        className="transition hover:bg-primary/5"
                                                    >
                                                        <td className="px-6 py-4">
                                                            <div className="font-medium text-ink">
                                                                {
                                                                    mItem.ingredient_name
                                                                }
                                                            </div>
                                                            <div className="text-small text-muted">
                                                                Satuan:{' '}
                                                                {mItem.unit}
                                                            </div>
                                                        </td>
                                                        <td className="whitespace-nowrap px-4 py-4 text-right font-medium text-ink">
                                                            {MATERIAL_QTY_FORMAT.format(
                                                                mItem.planned_quantity,
                                                            )}{' '}
                                                            {mItem.unit}
                                                        </td>
                                                        <td className="px-4 py-4">
                                                            <input
                                                                type="number"
                                                                step="0.001"
                                                                min="0"
                                                                aria-label={`Pemakaian aktual ${mItem.ingredient_name}`}
                                                                value={
                                                                    row?.actual_quantity ??
                                                                    ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateMaterialUsage(
                                                                        mIdx,
                                                                        'actual_quantity',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                className={`${FORM_INPUT_CLASS} text-right`}
                                                            />
                                                        </td>
                                                        <td className="px-4 py-4">
                                                            <input
                                                                type="number"
                                                                step="0.001"
                                                                min="0"
                                                                aria-label={`Sisa layak pakai ${mItem.ingredient_name}`}
                                                                value={
                                                                    row?.remaining_quantity ??
                                                                    '0'
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateMaterialUsage(
                                                                        mIdx,
                                                                        'remaining_quantity',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                className={`${FORM_INPUT_CLASS} text-right`}
                                                            />
                                                        </td>
                                                        <td className="px-4 py-4">
                                                            <input
                                                                type="text"
                                                                aria-label={`Catatan pemakaian ${mItem.ingredient_name}`}
                                                                value={
                                                                    row?.notes ??
                                                                    ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateMaterialUsage(
                                                                        mIdx,
                                                                        'notes',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="Contoh: sesuai takaran resep / sisa layak simpan"
                                                                className={
                                                                    FORM_INPUT_CLASS
                                                                }
                                                            />
                                                            {errorBag[
                                                                `material_usages.${mIdx}.notes`
                                                            ] && (
                                                                <span className="mt-1 block text-xs text-danger-text">
                                                                    {
                                                                        errorBag[
                                                                            `material_usages.${mIdx}.notes`
                                                                        ]
                                                                    }
                                                                </span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            },
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    )}

                    <Card padding={false} className="overflow-hidden">
                        <div className="flex flex-col gap-4 bg-primary/5 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-small text-muted">
                                <span className="font-medium text-ink">
                                    Catatan validasi:
                                </span>{' '}
                                nilai aktual tidak boleh negatif. Nilai lebih
                                tinggi dari target diperbolehkan jika dapur
                                menghasilkan porsi cadangan.
                            </p>

                            <div className="flex items-center gap-3">
                                <Button
                                    variant="outline"
                                    href={route('productions.index')}
                                    routeName="productions.index"
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    loading={processing}
                                    loadingText="Menyimpan..."
                                >
                                    Simpan Realisasi Produksi
                                </Button>
                            </div>
                        </div>
                    </Card>
                </form>
            </div>
        </ErpLayout>
    );
}
