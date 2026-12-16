import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { convertUnitFactor, formatRupiah } from '@/lib/units';
import type {
    AvailableRecipeIngredient,
    ProductRecipeEditProps,
    RecipeFormItem,
} from '@/types/product';

export default function Recipe({
    product,
    availableIngredients,
    initialItems,
}: ProductRecipeEditProps) {
    const unitLabel = product.unit || 'porsi';
    const sellingPrice = Number(product.selling_price || 0);

    const { data, setData, put, processing, errors } = useForm<{
        items: RecipeFormItem[];
    }>({
        items: initialItems,
    });

    const findIngredient = (id: string): AvailableRecipeIngredient | null =>
        availableIngredients.find((ing) => String(ing.id) === String(id)) ??
        null;

    const rowCost = (item: RecipeFormItem): number => {
        const ing = findIngredient(item.ingredient_id);
        const unitCost = Number(ing?.unit_cost ?? 0);
        const qty = parseFloat(item.quantity_per_unit || '0');
        if (!ing || unitCost <= 0 || qty <= 0) {
            return 0;
        }
        const factor = convertUnitFactor(item.unit || ing.unit, ing.unit);
        return Math.round(qty * factor * unitCost);
    };

    const totalHpp = data.items.reduce((sum, item) => sum + rowCost(item), 0);
    const marginAmount = sellingPrice - totalHpp;
    const marginPercent =
        sellingPrice > 0
            ? ((marginAmount / sellingPrice) * 100)
                  .toFixed(1)
                  .replace('.', ',')
            : '0,0';

    const updateItem = (index: number, patch: Partial<RecipeFormItem>) => {
        setData(
            'items',
            data.items.map((item, i) =>
                i === index ? { ...item, ...patch } : item,
            ),
        );
    };

    const handleIngredientChange = (index: number, ingredientId: string) => {
        const found = findIngredient(ingredientId);
        const currentUnit = data.items[index].unit;
        const nextUnit =
            found && (!currentUnit || currentUnit === 'gram')
                ? found.unit || 'gram'
                : currentUnit;

        updateItem(index, {
            ingredient_id: ingredientId,
            unit: nextUnit,
        });
    };

    const addItem = () => {
        setData('items', [
            ...data.items,
            { ingredient_id: '', quantity_per_unit: '', unit: 'gram' },
        ]);
    };

    const removeItem = (index: number) => {
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(route('products.recipe.update', product.id), {
            preserveScroll: true,
        });
    };

    return (
        <ErpLayout title={`Peracik Resep: ${product.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex flex-wrap items-center gap-2 text-small font-medium"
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
                        <AppLink
                            href={route('products.show', product.id)}
                            routeName="products.show"
                            className="text-muted transition hover:text-primary"
                        >
                            Detail Menu
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Peracik Resep</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Peracik Komposisi Resep
                    </h1>
                    <p className="mt-1 text-small text-muted">
                        Tentukan takaran bahan baku mentah untuk 1 {unitLabel}{' '}
                        menu{' '}
                        <span className="font-medium text-ink">
                            {product.name}
                        </span>
                        .
                    </p>
                </div>

                <AppLink
                    href={route('products.show', product.id)}
                    routeName="products.show"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Detail
                </AppLink>
            </div>

            <div className="space-y-6">
                <ErrorSummary errors={errors} />

                <Card className="w-full">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Menu Catering
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {product.name}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Energi
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {Math.round(product.calories).toLocaleString(
                                    'en-US',
                                )}{' '}
                                kkal
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Harga Jual
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {product.formatted_price} / {unitLabel}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Estimasi HPP Bahan / {unitLabel}
                            </dt>
                            <dd className="mt-1.5 text-body font-semibold text-primary">
                                {formatRupiah(totalHpp)}
                            </dd>
                            <dd
                                className={`mt-0.5 text-small ${
                                    sellingPrice <= 0
                                        ? 'text-muted'
                                        : marginAmount >= 0
                                          ? 'text-success-text'
                                          : 'text-danger-text'
                                }`}
                            >
                                {sellingPrice <= 0
                                    ? 'Estimasi Margin Kotor Bahan: Harga jual belum diatur'
                                    : `Estimasi Margin Kotor Bahan: ${formatRupiah(marginAmount)} (${marginPercent}%)`}
                            </dd>
                            <p className="mt-0.5 text-[11px] text-muted">
                                HPP bahan baku saja — belum termasuk tenaga
                                kerja &amp; overhead.
                            </p>
                        </div>
                    </dl>

                    {sellingPrice > 0 && totalHpp > sellingPrice && (
                        <div
                            className="mt-4 flex items-start gap-2.5 rounded-input border border-danger-text/25 bg-danger-bg px-4 py-3 text-small font-medium text-danger-text"
                            role="alert"
                        >
                            <Icon
                                name="alert"
                                className="mt-0.5 h-4 w-4 shrink-0"
                            />
                            <span>
                                Peringatan: Estimasi HPP bahan (
                                <strong>{formatRupiah(totalHpp)}</strong>)
                                melebihi harga jual (
                                <strong>{formatRupiah(sellingPrice)}</strong>),
                                potensi rugi{' '}
                                <strong>
                                    {formatRupiah(Math.abs(marginAmount))}
                                </strong>{' '}
                                per {unitLabel}.
                            </span>
                        </div>
                    )}
                </Card>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card className="w-full sm:p-8">
                        <div className="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-ink">
                                    Komposisi Bahan Baku Mentah
                                </h2>
                                <p className="mt-0.5 text-small text-muted">
                                    Tambahkan bahan baku beserta takaran presisi
                                    untuk menghasilkan satu porsi hidangan.
                                </p>
                            </div>
                            <div className="self-start rounded-full bg-primary/10 px-3 py-1 text-small font-medium text-primary sm:self-center">
                                Total: {data.items.length} jenis bahan
                            </div>
                        </div>

                        {data.items.length === 0 ? (
                            <div className="mt-6 rounded-input border border-dashed border-line px-6 py-12 text-center">
                                <p className="font-medium text-ink">
                                    Belum ada bahan baku dalam resep ini
                                </p>
                                <p className="mt-1 text-small text-muted">
                                    Klik tombol &quot;Tambah Bahan Baku&quot; di
                                    bawah untuk mulai menyusun resep.
                                </p>
                            </div>
                        ) : (
                            <div className="mt-6 overflow-x-auto rounded-input border border-line">
                                <table className="min-w-full text-body">
                                    <thead className="bg-primary/5">
                                        <tr>
                                            <th className="w-12 px-4 py-3.5 text-center text-label uppercase text-muted">
                                                #
                                            </th>
                                            <th className="px-4 py-3.5 text-left text-label uppercase text-muted">
                                                Bahan Baku Mentah
                                            </th>
                                            <th className="w-40 px-4 py-3.5 text-left text-label uppercase text-muted">
                                                Takaran / 1 {unitLabel}
                                            </th>
                                            <th className="w-36 px-4 py-3.5 text-left text-label uppercase text-muted">
                                                Satuan
                                            </th>
                                            <th className="w-44 px-4 py-3.5 text-right text-label uppercase text-muted">
                                                Estimasi Biaya
                                            </th>
                                            <th className="w-20 px-4 py-3.5 text-right text-label uppercase text-muted">
                                                Aksi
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
                                                <tr
                                                    key={index}
                                                    className="transition hover:bg-primary/5"
                                                >
                                                    <td className="px-4 py-3 text-center text-small text-muted">
                                                        {index + 1}
                                                    </td>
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
                                                            className={
                                                                FORM_INPUT_CLASS
                                                            }
                                                            required
                                                        >
                                                            <option value="">
                                                                -- Pilih Bahan
                                                                Baku Mentah --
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
                                                                        {`${opt.name} (Satuan gudang: ${opt.unit})`}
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
                                                            placeholder="Misal: 150"
                                                            className={
                                                                FORM_INPUT_CLASS
                                                            }
                                                            required
                                                        />
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <input
                                                            type="text"
                                                            value={item.unit}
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
                                                            placeholder="gram, kg, ml..."
                                                            className={
                                                                FORM_INPUT_CLASS
                                                            }
                                                            required
                                                        />
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3 text-right text-small">
                                                        {unitCost > 0 && ing ? (
                                                            <div>
                                                                <div className="font-medium text-ink">
                                                                    {formatRupiah(
                                                                        rowCost(
                                                                            item,
                                                                        ),
                                                                    )}
                                                                </div>
                                                                <div className="text-xs text-muted">
                                                                    {`${formatRupiah(unitCost)} / ${ing.unit}`}
                                                                </div>
                                                            </div>
                                                        ) : (
                                                            <span className="italic text-muted">
                                                                Harga belum
                                                                diatur
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-right text-small font-medium">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                removeItem(
                                                                    index,
                                                                )
                                                            }
                                                            className="text-danger-text transition hover:underline"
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
                        )}

                        <div className="mt-6 flex flex-col gap-3 border-t border-line pt-6 sm:flex-row sm:items-center sm:justify-between">
                            <button
                                type="button"
                                onClick={addItem}
                                className="inline-flex items-center gap-2 self-start rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-primary transition hover:bg-primary/5"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Bahan Baku
                            </button>
                            <span className="text-small text-muted">
                                Estimasi HPP Saat Ini:{' '}
                                <strong className="text-primary">
                                    {formatRupiah(totalHpp)}
                                </strong>{' '}
                                (Margin:{' '}
                                <strong>{formatRupiah(marginAmount)}</strong>).
                            </span>
                        </div>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            variant="outline"
                            href={route('products.show', product.id)}
                            routeName="products.show"
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            loading={processing}
                            loadingText="Menyimpan..."
                        >
                            Simpan Komposisi Resep
                        </Button>
                    </div>
                </form>
            </div>
        </ErpLayout>
    );
}
