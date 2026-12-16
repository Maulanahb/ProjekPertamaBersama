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
import { convertUnitFactor, formatRupiah } from '@/lib/units';
import type {
    AvailableRecipeIngredient,
    ProductCreateProps,
    RecipeFormItem,
} from '@/types/product';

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

export default function Create({ availableIngredients }: ProductCreateProps) {
    const hasIngredients = availableIngredients.length > 0;

    const { data, setData, post, processing, errors } = useForm({
        name: '',
        unit: 'porsi',
        selling_price: '0',
        description: '',
        is_active: true,
        calories: '0',
        protein: '0',
        fat: '0',
        carbohydrates: '0',
        dietary_fiber: '0',
        items: hasIngredients
            ? [{ ingredient_id: '', quantity_per_unit: '', unit: '' }]
            : ([] as RecipeFormItem[]),
    });

    const findIngredient = (id: string): AvailableRecipeIngredient | null =>
        availableIngredients.find((ing) => String(ing.id) === String(id)) ??
        null;

    const rowCost = (item: RecipeFormItem): number => {
        const ing = findIngredient(item.ingredient_id);
        const qty = parseFloat(item.quantity_per_unit || '0');
        if (!ing || qty <= 0) {
            return 0;
        }
        const factor = convertUnitFactor(item.unit || ing.unit, ing.unit);
        return qty * factor * Number(ing.unit_cost ?? 0);
    };

    const totalHpp = data.items.reduce((sum, item) => sum + rowCost(item), 0);
    const sellingPrice = Number(data.selling_price || 0);
    const marginAmount = sellingPrice - totalHpp;
    const marginPercent =
        sellingPrice > 0 ? ((marginAmount / sellingPrice) * 100).toFixed(1) : '0.0';

    const validItemCount = data.items.filter(
        (i) => i.ingredient_id && parseFloat(i.quantity_per_unit || '0') > 0,
    ).length;

    const recipeNutrition = data.items.reduce(
        (acc, item) => {
            const ing = findIngredient(item.ingredient_id);
            const qty = parseFloat(item.quantity_per_unit || '0');
            if (!ing || qty <= 0) {
                return acc;
            }
            const factor = qty * convertUnitFactor(item.unit || ing.unit, ing.unit);
            return {
                calories: acc.calories + factor * Number(ing.calories ?? 0),
                protein: acc.protein + factor * Number(ing.protein ?? 0),
                fat: acc.fat + factor * Number(ing.fat ?? 0),
                carbs: acc.carbs + factor * Number(ing.carbohydrates ?? 0),
            };
        },
        { calories: 0, protein: 0, fat: 0, carbs: 0 },
    );

    const totalMacros = (
        (parseFloat(data.protein || '0') || 0) +
        (parseFloat(data.fat || '0') || 0) +
        (parseFloat(data.carbohydrates || '0') || 0)
    ).toFixed(1);

    const updateItem = (
        index: number,
        patch: Partial<RecipeFormItem>,
    ): void => {
        setData(
            'items',
            data.items.map((item, i) => (i === index ? { ...item, ...patch } : item)),
        );
    };

    const handleIngredientChange = (index: number, ingredientId: string) => {
        const ing = findIngredient(ingredientId);
        updateItem(index, {
            ingredient_id: ingredientId,
            unit: ing?.unit ?? data.items[index].unit,
        });
    };

    const addItem = () => {
        setData('items', [
            ...data.items,
            { ingredient_id: '', quantity_per_unit: '', unit: '' },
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

    const applyNutritionFromRecipe = () => {
        setData((prev) => ({
            ...prev,
            calories: recipeNutrition.calories.toFixed(1),
            protein: recipeNutrition.protein.toFixed(1),
            fat: recipeNutrition.fat.toFixed(1),
            carbohydrates: recipeNutrition.carbs.toFixed(1),
        }));
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('products.store'), { preserveScroll: true });
    };

    return (
        <ErpLayout title="Tambah Menu & Gizi">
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
                        <span className="text-primary">Tambah Menu Baru</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Tambah Menu Katering Baru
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
                {!hasIngredients && (
                    <div
                        className="rounded-input border border-amber-300 bg-amber-50 p-4 text-body text-amber-900"
                        role="alert"
                    >
                        <p className="font-semibold">
                            Belum Ada Bahan Baku Aktif
                        </p>
                        <p className="mt-1 text-small">
                            Menu baru tidak dapat dibuat karena belum ada bahan
                            baku aktif yang terdaftar di sistem. Silakan minta
                            petugas Gudang atau Admin untuk menambahkan Master
                            Bahan Baku terlebih dahulu sebelum membuat menu.
                        </p>
                    </div>
                )}

                <ErrorSummary errors={errors} />

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi Menu Masakan
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Identitas hidangan sehat yang akan ditawarkan
                                kepada pelanggan katering.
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
                                        placeholder="Contoh: Nasi Merah Dada Ayam Panggang Rosemary"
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
                                    Komposisi Bahan Baku per Porsi{' '}
                                    <span className="text-danger-text">*</span>
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Wajib minimal 1 bahan baku. Estimasi HPP
                                    bahan dan profil gizi otomatis dihitung dari
                                    komposisi ini.
                                </p>
                            </div>
                            <div className="self-start rounded-full bg-primary/10 px-3 py-1 text-small font-medium text-primary sm:self-center">
                                Total: {validItemCount} bahan terisi
                            </div>
                        </div>

                        {hasIngredients ? (
                            <>
                                <dl className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div className="rounded-input border border-line bg-primary/5 p-4">
                                        <dt className="text-label uppercase text-muted">
                                            Estimasi HPP Bahan / Porsi
                                        </dt>
                                        <dd className="mt-1 text-lg font-bold text-primary">
                                            {formatRupiah(totalHpp)}
                                        </dd>
                                        <dd className="mt-0.5 text-xs text-muted">
                                            Otomatis dari takaran &times; harga
                                            satuan bahan
                                        </dd>
                                    </div>
                                    <div className="rounded-input border border-line bg-primary/5 p-4">
                                        <dt className="text-label uppercase text-muted">
                                            Estimasi Margin Kotor
                                        </dt>
                                        <dd
                                            className={`mt-1 text-lg font-bold ${
                                                sellingPrice <= 0
                                                    ? 'text-muted'
                                                    : marginAmount >= 0
                                                      ? 'text-emerald-700'
                                                      : 'text-danger-text'
                                            }`}
                                        >
                                            {sellingPrice <= 0
                                                ? 'Isi harga jual dulu'
                                                : `${formatRupiah(marginAmount)} (${marginPercent}%)`}
                                        </dd>
                                        <dd className="mt-0.5 text-xs text-muted">
                                            Harga jual dikurangi HPP bahan
                                        </dd>
                                    </div>
                                    <div className="rounded-input border border-line bg-primary/5 p-4">
                                        <dt className="text-label uppercase text-muted">
                                            Kalkulasi Gizi dari Bahan
                                        </dt>
                                        <dd className="mt-1 text-small font-semibold text-ink">
                                            {recipeNutrition.calories.toFixed(1)}{' '}
                                            kkal &middot; P{' '}
                                            {recipeNutrition.protein.toFixed(1)}g
                                            &middot; L{' '}
                                            {recipeNutrition.fat.toFixed(1)}g
                                            &middot; K{' '}
                                            {recipeNutrition.carbs.toFixed(1)}g
                                        </dd>
                                        <button
                                            type="button"
                                            onClick={applyNutritionFromRecipe}
                                            className="mt-1.5 inline-flex items-center text-xs font-semibold text-primary hover:underline"
                                        >
                                            Terapkan ke Kolom Nilai Gizi &darr;
                                        </button>
                                    </div>
                                </dl>

                                {sellingPrice > 0 && totalHpp > sellingPrice && (
                                    <div
                                        className="mt-4 rounded-input border border-danger-text/25 bg-danger-bg px-4 py-3 text-small font-medium text-danger-text"
                                        role="alert"
                                    >
                                        Peringatan: Estimasi HPP bahan (
                                        <strong>{formatRupiah(totalHpp)}</strong>
                                        ) melebihi harga jual (
                                        <strong>
                                            {formatRupiah(sellingPrice)}
                                        </strong>
                                        ).
                                    </div>
                                )}

                                <div className="mt-5 overflow-x-auto rounded-input border border-line">
                                    <table className="min-w-full text-body">
                                        <thead className="bg-primary/5">
                                            <tr>
                                                <th className="px-4 py-3 text-left text-label uppercase text-muted">
                                                    Bahan Baku
                                                </th>
                                                <th className="w-36 px-4 py-3 text-left text-label uppercase text-muted">
                                                    Takaran / Porsi
                                                </th>
                                                <th className="w-32 px-4 py-3 text-left text-label uppercase text-muted">
                                                    Satuan
                                                </th>
                                                <th className="w-40 px-4 py-3 text-right text-label uppercase text-muted">
                                                    Estimasi Biaya
                                                </th>
                                                <th className="w-16 px-4 py-3 text-right text-label uppercase text-muted">
                                                    Hapus
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line bg-white">
                                            {data.items.map((item, index) => {
                                                const ing = findIngredient(
                                                    item.ingredient_id,
                                                );
                                                const unitCost = Number(
                                                    ing?.unit_cost ?? 0,
                                                );
                                                return (
                                                    <tr key={index}>
                                                        <td className="px-4 py-3">
                                                            <select
                                                                value={
                                                                    item.ingredient_id
                                                                }
                                                                onChange={(e) =>
                                                                    handleIngredientChange(
                                                                        index,
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                required
                                                                className={
                                                                    FORM_INPUT_CLASS
                                                                }
                                                            >
                                                                <option value="">
                                                                    -- Pilih
                                                                    Bahan Baku --
                                                                </option>
                                                                {availableIngredients.map(
                                                                    (opt) => (
                                                                        <option
                                                                            key={
                                                                                opt.id
                                                                            }
                                                                            value={String(
                                                                                opt.id,
                                                                            )}
                                                                        >
                                                                            {`${opt.name} (${opt.unit})`}
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <input
                                                                type="number"
                                                                step="0.001"
                                                                min="0.001"
                                                                value={
                                                                    item.quantity_per_unit
                                                                }
                                                                onChange={(e) =>
                                                                    updateItem(
                                                                        index,
                                                                        {
                                                                            quantity_per_unit:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                                required
                                                                placeholder="0.15"
                                                                className={`${FORM_INPUT_CLASS} text-right tabular-nums`}
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <input
                                                                type="text"
                                                                value={
                                                                    item.unit
                                                                }
                                                                onChange={(e) =>
                                                                    updateItem(
                                                                        index,
                                                                        {
                                                                            unit: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                required
                                                                placeholder="kg / g / ml"
                                                                className={
                                                                    FORM_INPUT_CLASS
                                                                }
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono text-small">
                                                            <div className="font-medium text-ink">
                                                                {formatRupiah(
                                                                    rowCost(
                                                                        item,
                                                                    ),
                                                                )}
                                                            </div>
                                                            {unitCost > 0 &&
                                                                ing && (
                                                                    <div className="text-xs text-muted">
                                                                        {`${formatRupiah(unitCost)} / ${ing.unit}`}
                                                                    </div>
                                                                )}
                                                        </td>
                                                        <td className="px-4 py-3 text-right">
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    removeItem(
                                                                        index,
                                                                    )
                                                                }
                                                                disabled={
                                                                    data.items
                                                                        .length <=
                                                                    1
                                                                }
                                                                className="rounded-md px-2 py-1 text-small font-medium text-danger-text transition hover:bg-danger-bg disabled:cursor-not-allowed disabled:opacity-40"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                                    <button
                                        type="button"
                                        onClick={addItem}
                                        className="inline-flex items-center gap-1.5 rounded-input border border-primary/30 bg-primary/5 px-4 py-2 text-small font-semibold text-primary transition hover:bg-primary/10"
                                    >
                                        + Tambah Bahan Baku
                                    </button>
                                    <p className="text-xs text-muted">
                                        Tips: Satuan takaran mendukung konversi
                                        otomatis (mis. stok <code>kg</code> bisa
                                        ditakar dalam <code>g</code>,{' '}
                                        <code>liter</code> dalam <code>ml</code>
                                        ).
                                    </p>
                                </div>
                                {errors.items && (
                                    <p className="mt-2 text-small text-danger-text">
                                        {errors.items}
                                    </p>
                                )}
                            </>
                        ) : (
                            <div className="mt-5 rounded-input border border-dashed border-amber-300 bg-amber-50/60 px-6 py-8 text-center text-small text-amber-900">
                                Tidak ada bahan baku aktif yang bisa dipilih.
                                Tambahkan Master Bahan Baku terlebih dahulu di
                                modul Gudang.
                            </div>
                        )}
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
                        {hasIngredients ? (
                            <Button
                                type="submit"
                                loading={processing}
                                loadingText="Menyimpan..."
                            >
                                Simpan Menu Baru
                            </Button>
                        ) : (
                            <button
                                type="button"
                                disabled
                                className="inline-flex cursor-not-allowed items-center rounded-input bg-slate-200 px-5 py-2.5 text-small font-semibold text-slate-500"
                            >
                                Simpan Menu Baru (Bahan Baku Belum Tersedia)
                            </button>
                        )}
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
