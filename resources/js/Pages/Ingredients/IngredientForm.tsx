import { router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import {
    FORM_INPUT_CLASS,
    FormField,
    RupiahInput,
    TextareaInput,
    TextInput,
} from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import { useFormDraft } from '@/lib/useFormDraft';
import type { Ingredient } from '@/types/ingredient';

type UnitGroupKey = '' | 'berat' | 'volume' | 'satuan' | 'kemasan' | 'lainnya';

const UNIT_GROUP_OPTIONS: ComboboxOption[] = [
    { value: 'berat', label: 'Berat / Timbangan (kg, gram, ons)', keywords: 'berat timbangan kg gram ons' },
    { value: 'volume', label: 'Volume / Cairan (liter, ml)', keywords: 'volume cairan liter ml' },
    { value: 'satuan', label: 'Satuan Hitung (pcs, butir, lembar)', keywords: 'satuan hitung pcs butir lembar' },
    { value: 'kemasan', label: 'Kemasan & Wadah (bungkus, ikat, kaleng, botol, karung)', keywords: 'kemasan wadah bungkus ikat kaleng botol karung' },
    { value: 'lainnya', label: 'Lainnya (Ketik Manual Sendiri...)', keywords: 'lainnya manual' },
];

const UNITS_BY_GROUP: Record<
    Exclude<UnitGroupKey, '' | 'lainnya'>,
    Array<{ value: string; label: string }>
> = {
    berat: [
        { value: 'kg', label: 'kg (Kilogram)' },
        { value: 'gram', label: 'gram (Gram)' },
        { value: 'ons', label: 'ons (100 gram)' },
    ],
    volume: [
        { value: 'liter', label: 'liter (Liter)' },
        { value: 'ml', label: 'ml (Mililiter)' },
    ],
    satuan: [
        { value: 'pcs', label: 'pcs (Pieces / Biji)' },
        { value: 'butir', label: 'butir (Butir Telur/Buah)' },
        { value: 'lembar', label: 'lembar (Lembar Daun/Kulit)' },
    ],
    kemasan: [
        { value: 'bungkus', label: 'bungkus (Bungkus / Pack)' },
        { value: 'ikat', label: 'ikat (Ikat Sayur)' },
        { value: 'kaleng', label: 'kaleng (Kaleng)' },
        { value: 'botol', label: 'botol (Botol)' },
        { value: 'karung', label: 'karung (Sak / Karung)' },
    ],
};

function detectUnitGroup(unit: string): UnitGroupKey {
    if (!unit) {
        return '';
    }
    for (const [grp, list] of Object.entries(UNITS_BY_GROUP)) {
        if (list.some((item) => item.value === unit)) {
            return grp as Exclude<UnitGroupKey, '' | 'lainnya'>;
        }
    }
    return 'lainnya';
}

function formatTrimmedDecimal(value: number): string {
    return value
        .toLocaleString('id-ID', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        })
        .replace(/,00$/, '');
}

export interface IngredientFormProps {
    mode: 'create' | 'edit';
    ingredient?: Ingredient;
    commonCategories: string[];
}

export default function IngredientForm({
    mode,
    ingredient,
    commonCategories,
}: IngredientFormProps) {
    const { auth } = usePage().props;
    const canViewStock = Boolean(auth.permissions['ingredients.stock.view']);
    const canViewBuyPrice = Boolean(auth.permissions['ingredients.buy_price.view']);
    const canManagePrices = Boolean(auth.permissions['ptmas.prices.manage']);
    const canAdjustStock = Boolean(auth.permissions['stock-adjustments.create']);
    const isEdit = mode === 'edit' && ingredient !== undefined;
    const initialUnit = ingredient?.unit ?? '';
    const initialGroup = detectUnitGroup(initialUnit);

    const [unitGroup, setUnitGroup] = useState<UnitGroupKey>(initialGroup);
    const [customUnit, setCustomUnit] = useState(
        initialGroup === 'lainnya' ? initialUnit : '',
    );
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const initialValues = {
        name: ingredient?.name ?? '',
        category: ingredient?.category ?? '',
        unit: initialUnit,
        minimum_stock: !canViewStock
            ? ''
            : isEdit
                ? String(ingredient.minimum_stock ?? '0.00')
                : '10.00',
        current_stock: !canViewStock
            ? ''
            : isEdit
                ? String(ingredient.current_stock ?? '0.00')
                : '0.00',
        standard_price:
            canViewBuyPrice && isEdit && (ingredient.standard_price ?? 0) > 0
                ? String(ingredient.standard_price)
                : '',
        notes: ingredient?.notes ?? '',
        is_active: isEdit ? ingredient.is_active : true,
    };

    const { data, setData, transform, post, put, processing, errors, isDirty } =
        useForm(initialValues);

    const draftData = useMemo(
        () => ({
            name: data.name,
            category: data.category,
            unit: data.unit,
            ...(canViewStock
                ? {
                      minimum_stock: data.minimum_stock,
                      ...(!isEdit ? { current_stock: data.current_stock } : {}),
                  }
                : {}),
            ...(canViewBuyPrice ? { standard_price: data.standard_price } : {}),
            notes: data.notes,
            is_active: data.is_active,
        }),
        [canViewStock, canViewBuyPrice, isEdit, data],
    );

    const { clearDraft, notice } = useFormDraft<Partial<typeof initialValues>>({
        key: isEdit ? `ingredient:edit:${ingredient.id}` : 'ingredient:create',
        data: draftData,
        dirty: isDirty,
        restore: (saved) => {
            const nextUnit =
                typeof saved.unit === 'string'
                    ? saved.unit
                    : initialValues.unit;
            const nextGroup = detectUnitGroup(nextUnit);
            setUnitGroup(nextGroup);
            setCustomUnit(nextGroup === 'lainnya' ? nextUnit : '');
            setData({
                name:
                    typeof saved.name === 'string'
                        ? saved.name
                        : initialValues.name,
                category:
                    typeof saved.category === 'string'
                        ? saved.category
                        : initialValues.category,
                unit: nextUnit,
                minimum_stock:
                    canViewStock && typeof saved.minimum_stock === 'string'
                        ? saved.minimum_stock
                        : initialValues.minimum_stock,
                current_stock:
                    canViewStock &&
                    !isEdit &&
                    typeof saved.current_stock === 'string'
                        ? saved.current_stock
                        : initialValues.current_stock,
                standard_price:
                    canViewBuyPrice && typeof saved.standard_price === 'string'
                        ? saved.standard_price
                        : initialValues.standard_price,
                notes:
                    typeof saved.notes === 'string'
                        ? saved.notes
                        : initialValues.notes,
                is_active:
                    typeof saved.is_active === 'boolean'
                        ? saved.is_active
                        : initialValues.is_active,
            });
        },
    });

    const handleGroupChange = (nextGroup: UnitGroupKey) => {
        setUnitGroup(nextGroup);
        if (nextGroup === 'lainnya') {
            setData('unit', customUnit);
        } else {
            setData('unit', '');
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        transform((formData) => {
            const payload: Record<string, unknown> = {
                name: formData.name,
                category: formData.category,
                unit: formData.unit,
                notes: formData.notes,
                is_active: formData.is_active,
            };
            if (canViewStock) {
                payload.minimum_stock = formData.minimum_stock;
                if (!isEdit) {
                    payload.current_stock = formData.current_stock;
                }
            }
            if (canViewBuyPrice) {
                payload.standard_price = formData.standard_price;
            }
            return payload;
        });
        if (isEdit) {
            put(route('ingredients.update', ingredient.id), {
                preserveScroll: true,
                onSuccess: () => clearDraft(),
            });
            return;
        }
        post(route('ingredients.store'), {
            preserveScroll: true,
            onSuccess: () => clearDraft(),
        });
    };

    const handleDelete = () => {
        if (!isEdit || deleting) {
            return;
        }
        setDeleting(true);
        router.delete(route('ingredients.destroy', ingredient.id), {
            onSuccess: () => clearDraft(),
            onFinish: () => {
                setDeleting(false);
                setDeleteOpen(false);
            },
        });
    };

    return (
        <>
            <Card className="w-full sm:p-8">
                <div className="mb-6">
                    <ErrorSummary errors={errors} />
                </div>
                {notice}

                <form onSubmit={handleSubmit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <div className="md:col-span-2">
                            <FormField
                                htmlFor="name"
                                label="Nama Bahan Baku"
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
                                    placeholder="Contoh: Dada Ayam Fillet Segar, Beras Merah, Telur Ayam"
                                />
                            </FormField>
                        </div>

                        <div>
                            <FormField
                                htmlFor="category"
                                label="Kategori Bahan"
                                error={errors.category}
                            >
                                <TextInput
                                    id="category"
                                    type="text"
                                    name="category"
                                    list="category-suggestions"
                                    value={data.category}
                                    onChange={(e) =>
                                        setData('category', e.target.value)
                                    }
                                    placeholder="Pilih atau ketik kategori..."
                                />
                                <datalist id="category-suggestions">
                                    {commonCategories.map((cat) => (
                                        <option key={cat} value={cat} />
                                    ))}
                                </datalist>
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 gap-4 md:col-span-2 md:grid-cols-2">
                            <div>
                                <FormField
                                    htmlFor="unit_group"
                                    label="Kelompok Takaran / Satuan"
                                    required
                                >
                                    <Combobox
                                        id="unit_group"
                                        value={unitGroup}
                                        options={UNIT_GROUP_OPTIONS}
                                        clearable
                                        required
                                        onValueChange={(nextVal) =>
                                            handleGroupChange(
                                                nextVal as UnitGroupKey,
                                            )
                                        }
                                        placeholder="Cari kelompok takaran..."
                                        emptyText="Kelompok takaran tidak ditemukan."
                                        className="py-2 text-body"
                                    />
                                    <p className="mt-1 text-small text-muted">
                                        Pilih kategori takaran bahan baku.
                                    </p>
                                </FormField>
                            </div>

                            <div>
                                <FormField
                                    htmlFor="unit_select"
                                    label="Satuan Ukuran"
                                    required
                                    error={errors.unit}
                                >
                                    {unitGroup !== 'lainnya' ? (
                                        <Combobox
                                            id="unit_select"
                                            value={data.unit}
                                            options={
                                                unitGroup
                                                    ? UNITS_BY_GROUP[unitGroup].map((item) => ({
                                                          value: item.value,
                                                          label: item.label,
                                                          keywords: `${item.value} ${item.label}`,
                                                      }))
                                                    : Object.values(UNITS_BY_GROUP)
                                                          .flat()
                                                          .map((item) => ({
                                                              value: item.value,
                                                              label: item.label,
                                                              keywords: `${item.value} ${item.label}`,
                                                          }))
                                            }
                                            clearable
                                            required
                                            onValueChange={(nextUnit) => {
                                                setData('unit', nextUnit);
                                                if (nextUnit && !unitGroup) {
                                                    setUnitGroup(detectUnitGroup(nextUnit));
                                                }
                                            }}
                                            aria-label="Satuan bahan baku"
                                            placeholder="Cari & pilih satuan..."
                                            emptyText="Satuan tidak ditemukan."
                                            className="py-2 text-body"
                                        />
                                    ) : (
                                        <TextInput
                                            id="unit_select"
                                            type="text"
                                            value={customUnit}
                                            onChange={(e) => {
                                                setCustomUnit(e.target.value);
                                                setData('unit', e.target.value);
                                            }}
                                            placeholder="Ketik satuan baru, misal: ruas, kotak, toples"
                                        />
                                    )}
                                    <p className="mt-1 text-small text-muted">
                                        Satuan ini yang digunakan pada pesanan
                                        RS, nota pengiriman &amp; kartu stok.
                                    </p>
                                </FormField>
                            </div>
                        </div>

                        {canViewStock && (
                            <>
                                <div>
                                    <FormField
                                        htmlFor="minimum_stock"
                                        label="Batas Stok Minimum"
                                        required
                                        error={errors.minimum_stock}
                                    >
                                        <TextInput
                                            id="minimum_stock"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            name="minimum_stock"
                                            value={data.minimum_stock}
                                            onChange={(e) =>
                                                setData('minimum_stock', e.target.value)
                                            }
                                            required
                                        />
                                        <p className="mt-1 text-small text-muted">
                                            Batas peringatan restock persediaan.
                                        </p>
                                    </FormField>
                                </div>

                                {isEdit ? (
                                    <div>
                                        <FormField
                                            htmlFor="current_stock_display"
                                            label="Saldo Stok Saat Ini (Read-Only)"
                                        >
                                            <input
                                                type="text"
                                                id="current_stock_display"
                                                value={`${formatTrimmedDecimal(ingredient.current_stock ?? 0)} ${ingredient.unit}`}
                                                readOnly
                                                disabled
                                                className="block w-full cursor-not-allowed rounded-input border border-line bg-slate-100 px-3 py-2.5 text-body font-semibold text-slate-600"
                                            />
                                            <p className="mt-1 text-small text-muted">
                                                Saldo stok tidak dapat diubah langsung
                                                di sini demi menjaga keutuhan jejak
                                                audit.{' '}
                                                {canAdjustStock ? (
                                                    <>
                                                        Gunakan{' '}
                                                        <AppLink
                                                            href={route(
                                                                'stock-adjustments.create',
                                                                {
                                                                    ingredient_id:
                                                                        ingredient.id,
                                                                },
                                                            )}
                                                            routeName="stock-adjustments.create"
                                                            className="font-medium text-primary hover:underline"
                                                        >
                                                            Penyesuaian Stok / Opname
                                                        </AppLink>{' '}
                                                        atau konfirmasi Penerimaan
                                                        Bahan.
                                                    </>
                                                ) : (
                                                    'Penyesuaian stok atau opname fisik dilakukan oleh petugas Gudang.'
                                                )}
                                            </p>
                                        </FormField>
                                    </div>
                                ) : (
                                    <div>
                                        <FormField
                                            htmlFor="current_stock"
                                            label="Saldo Stok Awal Saat Ini"
                                            error={errors.current_stock}
                                        >
                                            <TextInput
                                                id="current_stock"
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                name="current_stock"
                                                value={data.current_stock}
                                                onChange={(e) =>
                                                    setData(
                                                        'current_stock',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <p className="mt-1 text-small text-muted">
                                                Jumlah stok fisik riil yang ada saat ini
                                                di gudang.
                                            </p>
                                        </FormField>
                                    </div>
                                )}
                            </>
                        )}

                        {canViewBuyPrice && (
                            <div>
                                <FormField
                                    htmlFor="standard_price"
                                    label="Harga Beli Pasar / Modal (Rp)"
                                    error={errors.standard_price}
                                >
                                    <RupiahInput
                                        id="standard_price"
                                        name="standard_price"
                                        value={data.standard_price}
                                        onValueChange={(raw) =>
                                            setData('standard_price', raw)
                                        }
                                        placeholder="Contoh: 35.000"
                                        className="text-right"
                                    />
                                    <p className="mt-1 text-small text-muted">
                                        Harga beli internal PT MAS (terkunci dari Admin Operasional, Gudang &amp; Customer RS).
                                    </p>
                                </FormField>
                            </div>
                        )}
                        {canManagePrices && (
                            <p className="text-sm text-muted">Harga jual diatur per periode melalui menu Harga Jual.</p>
                        )}

                        <div className="md:col-span-2">
                            <FormField
                                htmlFor="notes"
                                label="Catatan / Deskripsi Tambahan"
                                error={errors.notes}
                            >
                                <TextareaInput
                                    id="notes"
                                    name="notes"
                                    rows={3}
                                    value={data.notes}
                                    onChange={(e) =>
                                        setData('notes', e.target.value)
                                    }
                                    placeholder="Keterangan spesifikasi bahan baku, standar mutu, atau penanganan penyimpanan..."
                                />
                            </FormField>
                        </div>

                        <div className="flex items-center pt-2 md:col-span-2">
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
                                        setData('is_active', e.target.checked)
                                    }
                                    className="h-4 w-4 rounded border-muted/50 text-primary focus:ring-primary/20"
                                />
                                <span className="ms-2 text-body font-medium text-ink">
                                    Bahan Baku Aktif Digunakan dalam Operasional
                                </span>
                            </label>
                        </div>
                    </div>

                    <div
                        className={`flex items-center border-t border-line pt-6 ${
                            isEdit ? 'justify-between' : 'justify-end'
                        }`}
                    >
                        {isEdit && (
                            <button
                                type="button"
                                onClick={() => setDeleteOpen(true)}
                                className="text-body font-medium text-danger-text transition hover:underline"
                            >
                                Hapus Bahan Baku
                            </button>
                        )}

                        <div className="flex items-center gap-3">
                            <Button
                                variant="outline"
                                href={
                                    isEdit
                                        ? route(
                                              'ingredients.show',
                                              ingredient.id,
                                          )
                                        : route('ingredients.index')
                                }
                                routeName={
                                    isEdit
                                        ? 'ingredients.show'
                                        : 'ingredients.index'
                                }
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                loading={processing}
                                loadingText="Menyimpan..."
                            >
                                {isEdit
                                    ? 'Simpan Perubahan'
                                    : 'Simpan Bahan Baku'}
                            </Button>
                        </div>
                    </div>
                </form>
            </Card>

            {isEdit && (
                <ConfirmDialog
                    open={deleteOpen}
                    loading={deleting}
                    tone="danger"
                    eyebrow="Hapus bahan baku"
                    title="Hapus bahan baku ini?"
                    subjectLabel="Bahan Baku"
                    subject={ingredient.name}
                    message="Apakah Anda yakin ingin menghapus bahan baku ini?"
                    confirmLabel="Ya, Hapus Bahan Baku"
                    onCancel={() => setDeleteOpen(false)}
                    onConfirm={handleDelete}
                />
            )}
        </>
    );
}
