import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { useFormDraft } from '@/lib/useFormDraft';
import type { AdjustmentProps } from '@/types/inventory';

const stockFormat = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export default function Adjustment({ ingredients, selectedIngredientId, today }: AdjustmentProps) {
    const { data, setData, post, processing, errors, isDirty } = useForm({
        ingredient_id: String(selectedIngredientId ?? ''),
        physical_count: '',
        adjustment_date: today,
        notes: '',
    });
    const draftKey = selectedIngredientId
        ? `stock-adjustment:create:ingredient:${selectedIngredientId}`
        : 'stock-adjustment:create';
    const { clearDraft, notice } = useFormDraft({
        key: draftKey,
        data,
        dirty: isDirty,
        restore: (saved) => {
            setData({
                ingredient_id:
                    typeof saved.ingredient_id === 'string'
                        ? saved.ingredient_id
                        : String(selectedIngredientId ?? ''),
                physical_count:
                    typeof saved.physical_count === 'string'
                        ? saved.physical_count
                        : '',
                adjustment_date:
                    typeof saved.adjustment_date === 'string'
                        ? saved.adjustment_date
                        : today,
                notes: typeof saved.notes === 'string' ? saved.notes : '',
            });
        },
    });
    const ingredient = ingredients.find((entry) => String(entry.id) === data.ingredient_id);
    const currentStock = ingredient?.current_stock ?? 0;
    const unit = ingredient?.unit ?? '';
    const difference =
        data.physical_count === '' ? 0 : Number((Number(data.physical_count) - currentStock).toFixed(3));
    const differenceColor =
        difference < 0 ? 'text-danger-text' : difference > 0 ? 'text-success-text' : 'text-ink';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(route('stock-adjustments.store'), {
            onSuccess: () => clearDraft(),
        });
    }

    return (
        <ErpLayout title="Penyesuaian Stok / Opname">
            <nav aria-label="Navigasi lokasi" className="mb-2 flex items-center gap-2 text-small text-muted">
                <AppLink
                    routeName="stock-cards.index"
                    href={route('stock-cards.index')}
                    className="hover:text-primary"
                >
                    Kartu Stok
                </AppLink>
                <Icon name="chevron-right" className="h-3 w-3" />
                <span className="font-medium text-ink">Penyesuaian Stok</span>
            </nav>
            <PageHeader
                title="Penyesuaian Stok Fisik"
                subtitle="Koreksi perbedaan antara saldo sistem dan hasil stok opname fisik di gudang."
                actions={
                    <Button variant="outline" routeName="stock-cards.index" href={route('stock-cards.index')}>
                        <Icon name="arrow-left" className="h-4 w-4" /> Kembali ke Kartu Stok
                    </Button>
                }
            />
            <div className="mx-auto max-w-4xl space-y-5">
                <FlashAlert />
                {notice}
                <ErrorSummary errors={errors} />
                <Card>
                    <div className="mb-6 flex items-start gap-3 rounded-input bg-info-bg p-4 text-small text-info-text">
                        <Icon name="info" className="h-5 w-5 shrink-0" />
                        <p>
                            Saat disimpan, hasil hitung fisik menjadi saldo baru. Sistem mencatat selisih dan
                            alasan penyesuaian di Kartu Stok.
                        </p>
                    </div>
                    <form onSubmit={submit} className="space-y-6">
                        <FormField
                            htmlFor="ingredient_id"
                            label="Pilih Bahan Baku"
                            required
                            error={errors.ingredient_id}
                        >
                            <Combobox
                                id="ingredient_id"
                                value={data.ingredient_id}
                                onValueChange={(value) => setData('ingredient_id', value)}
                                placeholder="Belum ada bahan baku aktif"
                                searchPlaceholder="Cari bahan baku..."
                                disabled={!ingredients.length}
                                options={ingredients.map((entry) => ({
                                    value: String(entry.id),
                                    label: `${entry.name} (Saldo sistem ${stockFormat.format(entry.current_stock)} ${entry.unit})`,
                                }))}
                            />
                        </FormField>
                        <div className="grid items-center gap-5 rounded-input border border-line bg-slate-50 p-5 md:grid-cols-3">
                            <div>
                                <p className="text-label uppercase text-muted">Saldo Tercatat di Sistem</p>
                                <p className="mt-2 text-xl font-semibold tabular-nums text-ink">
                                    {stockFormat.format(currentStock)} {unit}
                                </p>
                            </div>
                            <FormField
                                htmlFor="physical_count"
                                label="Hasil Hitung Fisik"
                                required
                                error={errors.physical_count}
                            >
                                <div className="relative">
                                    <TextInput
                                        id="physical_count"
                                        type="number"
                                        step="0.001"
                                        min="0"
                                        inputMode="decimal"
                                        className="pr-16 tabular-nums"
                                        required
                                        placeholder="0,00"
                                        value={data.physical_count}
                                        onChange={(event) => setData('physical_count', event.target.value)}
                                    />
                                    <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-small text-muted">
                                        {unit}
                                    </span>
                                </div>
                            </FormField>
                            <div className="md:text-right">
                                <p className="text-label uppercase text-muted">Selisih Penyesuaian</p>
                                <output
                                    htmlFor="physical_count ingredient_id"
                                    className={`mt-2 block text-xl font-semibold tabular-nums ${differenceColor}`}
                                >
                                    {difference > 0 ? '+' : ''}
                                    {stockFormat.format(difference)} {unit}
                                </output>
                            </div>
                        </div>
                        <div className="sm:max-w-xs">
                            <FormField
                                htmlFor="adjustment_date"
                                label="Tanggal Penyesuaian"
                                required
                                error={errors.adjustment_date}
                            >
                                <DateInput
                                    id="adjustment_date"
                                    value={data.adjustment_date}
                                    required
                                    onChange={(iso) => setData('adjustment_date', iso)}
                                />
                            </FormField>
                        </div>
                        <FormField
                            htmlFor="notes"
                            label="Alasan Penyesuaian Stok"
                            required
                            error={errors.notes}
                        >
                            <TextareaInput
                                id="notes"
                                required
                                rows={3}
                                value={data.notes}
                                minLength={5}
                                maxLength={500}
                                placeholder="Misalnya, susut berat sayuran segar atau perbedaan timbangan vendor"
                                onChange={(event) => setData('notes', event.target.value)}
                            />
                        </FormField>
                        <div className="flex flex-col-reverse gap-3 border-t border-line pt-5 sm:flex-row sm:justify-end">
                            <Button
                                variant="outline"
                                routeName="stock-cards.index"
                                href={route('stock-cards.index')}
                            >
                                Batal
                            </Button>
                            <Button type="submit" loading={processing} disabled={!ingredient}>
                                Simpan Penyesuaian Stok
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </ErpLayout>
    );
}
