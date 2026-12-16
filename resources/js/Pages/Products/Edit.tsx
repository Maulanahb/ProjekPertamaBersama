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
import type { ProductEditProps } from '@/types/product';

const NUTRIENT_FIELDS = [
    {
        name: 'calories',
        label: 'Energi Kalori',
        hint: 'Total energi per porsi',
        unit: 'kkal',
        required: true,
    },
    {
        name: 'protein',
        label: 'Protein',
        hint: 'Kandungan protein',
        unit: 'g',
        required: true,
    },
    {
        name: 'fat',
        label: 'Lemak Total',
        hint: 'Lemak sehat & jenuh',
        unit: 'g',
        required: true,
    },
    {
        name: 'carbohydrates',
        label: 'Karbohidrat',
        hint: 'Karbohidrat gizi',
        unit: 'g',
        required: true,
    },
    {
        name: 'dietary_fiber',
        label: 'Serat Pangan',
        hint: 'Serat sayur & buah',
        unit: 'g',
        required: false,
    },
] as const;

export default function Edit({ product, hppBreakdown }: ProductEditProps) {
    const unitLabel = product.unit || 'porsi';
    const hasRecipe = (product.recipe_items?.length ?? 0) > 0;
    const estimatedHpp = Number(hppBreakdown.hpp ?? 0);

    const { data, setData, put, processing, errors } = useForm({
        name: product.name,
        unit: unitLabel,
        selling_price: String(product.selling_price),
        description: product.description ?? '',
        is_active: product.is_active,
        calories: String(product.calories),
        protein: String(product.protein),
        fat: String(product.fat),
        carbohydrates: String(product.carbohydrates),
        dietary_fiber: String(product.dietary_fiber),
    });

    const sellingPrice = Number(data.selling_price || 0);
    const isBelowHpp =
        hasRecipe && estimatedHpp > 0 && sellingPrice > 0 && sellingPrice < estimatedHpp;

    const totalMacros = (
        (parseFloat(data.protein || '0') || 0) +
        (parseFloat(data.fat || '0') || 0) +
        (parseFloat(data.carbohydrates || '0') || 0)
    ).toFixed(1);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(route('products.update', product.id), { preserveScroll: true });
    };

    return (
        <ErpLayout title={`Edit Menu: ${product.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('products.index')}
                            routeName="products.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Menu
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Edit Menu</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Edit Menu: {product.name}
                    </h1>
                </div>

                <AppLink
                    href={route('products.index')}
                    routeName="products.index"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Daftar
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errors} />

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi Menu Masakan
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Perbarui identitas hidangan, harga satuan porsi,
                                dan deskripsi menu.
                            </p>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                            <div className="md:col-span-2">
                                <FormField
                                    htmlFor="name"
                                    label="Nama Menu Masakan"
                                    required
                                    error={errors.name}
                                >
                                    <TextInput
                                        id="name"
                                        type="text"
                                        name="name"
                                        value={data.name}
                                        onChange={(e) =>
                                            setData('name', e.target.value)
                                        }
                                        required
                                    />
                                </FormField>
                            </div>

                            <FormField
                                htmlFor="unit"
                                label="Satuan Porsi"
                                required
                                error={errors.unit}
                            >
                                <TextInput
                                    id="unit"
                                    type="text"
                                    name="unit"
                                    value={data.unit}
                                    onChange={(e) =>
                                        setData('unit', e.target.value)
                                    }
                                    required
                                    placeholder="Contoh: porsi, box, paket"
                                />
                            </FormField>

                            <FormField
                                htmlFor="selling_price"
                                label="Harga Jual per Porsi"
                                required
                                error={errors.selling_price}
                            >
                                <div className="relative">
                                    <span className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-small font-medium text-muted">
                                        Rp
                                    </span>
                                    <TextInput
                                        id="selling_price"
                                        type="number"
                                        step="100"
                                        min="0"
                                        name="selling_price"
                                        value={data.selling_price}
                                        onChange={(e) =>
                                            setData(
                                                'selling_price',
                                                e.target.value,
                                            )
                                        }
                                        className="pl-10"
                                        required
                                    />
                                </div>
                                {hasRecipe && (
                                    <>
                                        <p className="mt-1.5 text-xs text-muted">
                                            Estimasi HPP bahan saat ini:{' '}
                                            <strong className="text-ink">
                                                {formatRupiah(estimatedHpp)}
                                            </strong>{' '}
                                            / {unitLabel}
                                        </p>
                                        {isBelowHpp && (
                                            <div
                                                className="mt-2 flex items-start gap-2 rounded-lg border border-danger-text/25 bg-danger-bg px-3 py-2 text-xs font-medium text-danger-text"
                                                role="alert"
                                            >
                                                <Icon
                                                    name="alert"
                                                    className="mt-0.5 h-3.5 w-3.5 shrink-0"
                                                />
                                                <span>
                                                    Peringatan: Harga jual (
                                                    <strong>
                                                        {formatRupiah(
                                                            sellingPrice,
                                                        )}
                                                    </strong>
                                                    ) lebih rendah dari estimasi
                                                    HPP bahan (
                                                    <strong>
                                                        {formatRupiah(
                                                            estimatedHpp,
                                                        )}
                                                    </strong>
                                                    ), potensi rugi{' '}
                                                    <strong>
                                                        {formatRupiah(
                                                            estimatedHpp -
                                                                sellingPrice,
                                                        )}
                                                    </strong>{' '}
                                                    per {unitLabel}.
                                                </span>
                                            </div>
                                        )}
                                    </>
                                )}
                            </FormField>

                            <div className="md:col-span-2">
                                <FormField
                                    htmlFor="description"
                                    label="Deskripsi Menu & Saran Penyajian"
                                    error={errors.description}
                                >
                                    <TextareaInput
                                        id="description"
                                        name="description"
                                        rows={3}
                                        value={data.description}
                                        onChange={(e) =>
                                            setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Tuliskan catatan rasa, bahan utama, atau saran penyajian..."
                                    />
                                </FormField>
                            </div>

                            <div className="md:col-span-2">
                                <label
                                    htmlFor="is_active"
                                    className="inline-flex cursor-pointer items-center"
                                >
                                    <input
                                        id="is_active"
                                        type="checkbox"
                                        name="is_active"
                                        checked={data.is_active}
                                        onChange={(e) =>
                                            setData(
                                                'is_active',
                                                e.target.checked,
                                            )
                                        }
                                        className="h-4 w-4 rounded border-muted/50 text-primary focus:ring-primary/20"
                                    />
                                    <span className="ms-2 text-body font-medium text-ink">
                                        Menu Aktif Ditawarkan
                                    </span>
                                </label>
                                <p className="mt-1 text-small text-muted">
                                    Menu yang aktif dapat dipilih saat pembuatan
                                    pesanan katering dan jadwal masak.
                                </p>
                            </div>
                        </div>
                    </Card>

                    <Card className="w-full sm:p-8">
                        <div className="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-ink">
                                    Kandungan Gizi per Porsi
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Informasi takaran gizi untuk 1 satuan porsi
                                    hidangan (dikelola oleh Staff Produksi /
                                    Ahli Gizi).
                                </p>
                            </div>
                            <div className="self-start rounded-full bg-primary/10 px-3 py-1 text-small font-medium text-primary sm:self-center">
                                Total Makronutrisi: {totalMacros} g
                            </div>
                        </div>

                        <div className="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {NUTRIENT_FIELDS.map((field) => (
                                <div
                                    key={field.name}
                                    className="min-w-0 rounded-input border border-line bg-primary/5 p-4"
                                >
                                    <label
                                        htmlFor={field.name}
                                        className="block text-label uppercase text-muted"
                                    >
                                        {field.label}{' '}
                                        {field.required && (
                                            <span className="text-danger-text">
                                                *
                                            </span>
                                        )}
                                    </label>
                                    <p className="mt-0.5 text-small text-muted">
                                        {field.hint}
                                    </p>
                                    <div className="mt-3 flex items-center gap-2">
                                        <input
                                            id={field.name}
                                            type="number"
                                            step="0.1"
                                            min="0"
                                            name={field.name}
                                            value={data[field.name]}
                                            onChange={(e) =>
                                                setData(
                                                    field.name,
                                                    e.target.value,
                                                )
                                            }
                                            required={field.required}
                                            className={`${FORM_INPUT_CLASS} min-w-0 text-right font-medium tabular-nums`}
                                        />
                                        <span className="shrink-0 text-small font-medium text-muted">
                                            {field.unit}
                                        </span>
                                    </div>
                                    {errors[field.name] && (
                                        <p className="mt-1 text-small text-danger-text">
                                            {errors[field.name]}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('products.index')}
                            routeName="products.index"
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            loading={processing}
                            loadingText="Menyimpan..."
                        >
                            Perbarui Menu
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
