import { router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import { DateInput, parseDate, RupiahInput } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import {
    formatCompactDate,
    formatCompactDateTime,
    formatPeriodMonth,
    formatRupiah,
} from '@/lib/units';
import {
    formatLocalCalendarDate,
    type ExpenseRow,
    type PriceLogRow,
    type VolatileOption,
} from '@/Components/Dashboard/types';

const EXPENSE_LABELS: Record<string, string> = {
    salary: 'Gaji Karyawan',
    tax: 'Pajak',
    manpower: 'Tenaga Kerja / Sortir',
    shipping: 'Ongkir / Pengiriman',
    transport: 'Armada / Pendingin',
    waste: 'Susut / Bahan Rusak',
    other: 'Operasional Lainnya',
};

const EXPENSE_CATEGORY_OPTIONS: ComboboxOption[] = [
    { value: 'salary', label: 'Gaji Karyawan', keywords: 'gaji karyawan upah staf salary' },
    { value: 'tax', label: 'Pajak', keywords: 'pajak pph ppn tax' },
    { value: 'manpower', label: 'Tenaga Kerja / Sortir', keywords: 'tenaga kerja sortir packing manpower' },
    { value: 'shipping', label: 'Ongkir / Pengiriman', keywords: 'ongkir pengiriman ekspedisi shipping' },
    { value: 'transport', label: 'Armada / Pendingin', keywords: 'armada bbm solar pendingin transport' },
    { value: 'waste', label: 'Susut / Bahan Rusak', keywords: 'susut rusak busuk waste' },
    { value: 'other', label: 'Operasional Lainnya', keywords: 'lainnya listrik sewa operasional other' },
];

interface OperationsExpenseSectionProps {
    period: string;
    today?: string;
    volatileOptions: VolatileOption[];
    recentPriceLogs: PriceLogRow[];
    expenses: ExpenseRow[];
    serverErrors: Record<string, string | undefined>;
}

function omitErrorKey(prev: Record<string, string>, key: string): Record<string, string> {
    if (!(key in prev)) {
        return prev;
    }
    const next = { ...prev };
    delete next[key];
    return next;
}

export default function OperationsExpenseSection({
    period,
    today,
    volatileOptions,
    recentPriceLogs,
    expenses,
    serverErrors,
}: OperationsExpenseSectionProps) {
    const priceForm = useForm({
        ingredient_id: volatileOptions[0] ? String(volatileOptions[0].id) : '',
        new_buy_price: volatileOptions[0] ? String(volatileOptions[0].standard_price) : '',
        reason: '',
    });

    const expenseForm = useForm({
        expense_date: today ?? formatLocalCalendarDate(new Date()),
        category: '',
        description: '',
        amount: '',
    });

    const [clientPriceErrors, setClientPriceErrors] = useState<Record<string, string>>({});
    const [clientExpenseErrors, setClientExpenseErrors] = useState<Record<string, string>>({});
    const [dismissedServerErrors, setDismissedServerErrors] = useState<Set<string>>(() => new Set());
    const [confirmTarget, setConfirmTarget] = useState<'price' | 'expense' | null>(null);
    const [deletingExpenseId, setDeletingExpenseId] = useState<number | null>(null);

    useEffect(() => {
        setDismissedServerErrors(new Set());
    }, [serverErrors]);

    const dismissServerError = (key: string) => {
        setDismissedServerErrors((prev) => {
            if (prev.has(key)) {
                return prev;
            }
            const next = new Set(prev);
            next.add(key);
            return next;
        });
    };

    useEffect(() => {
        if (volatileOptions.length === 0) {
            if (priceForm.data.ingredient_id !== '') {
                priceForm.setData({ ingredient_id: '', new_buy_price: '', reason: priceForm.data.reason });
            }
            return;
        }
        const exists = volatileOptions.some((v) => String(v.id) === priceForm.data.ingredient_id);
        if (!exists) {
            const first = volatileOptions[0];
            priceForm.setData({
                ingredient_id: String(first.id),
                new_buy_price: String(first.standard_price),
                reason: priceForm.data.reason,
            });
        }
    }, [volatileOptions]);

    const readServerError = (key: string) =>
        dismissedServerErrors.has(key) ? undefined : serverErrors[key];
    const priceErr = (key: 'ingredient_id' | 'new_buy_price' | 'reason') =>
        clientPriceErrors[key] ?? priceForm.errors[key] ?? readServerError(key);
    const expenseErr = (key: 'expense_date' | 'category' | 'description' | 'amount') =>
        clientExpenseErrors[key] ?? expenseForm.errors[key] ?? readServerError(key);

    const selectedVolatile = volatileOptions.find(
        (v) => String(v.id) === priceForm.data.ingredient_id,
    );

    const volatileComboboxOptions = useMemo(
        () =>
            volatileOptions.map((item) => ({
                value: String(item.id),
                label: `${item.name} (${item.unit})`,
                description: `Beli: ${formatRupiah(item.standard_price)}`,
                keywords: `${item.name} ${item.unit}`,
            })),
        [volatileOptions],
    );

    const handlePriceSubmit = (e: FormEvent) => {
        e.preventDefault();
        const nextErrors: Record<string, string> = {};
        if (!priceForm.data.ingredient_id) {
            nextErrors.ingredient_id = 'Pilih komoditas terlebih dahulu.';
        }
        const parsedPrice = Number(priceForm.data.new_buy_price);
        if (
            priceForm.data.new_buy_price === '' ||
            !Number.isFinite(parsedPrice) ||
            parsedPrice < 0
        ) {
            nextErrors.new_buy_price = 'Masukkan harga beli valid (0 atau lebih).';
        }
        setClientPriceErrors(nextErrors);
        if (Object.keys(nextErrors).length > 0) {
            return;
        }
        setConfirmTarget('price');
    };

    const handleExpenseSubmit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const nextErrors: Record<string, string> = {};
        const dateInputEl = e.currentTarget.querySelector<HTMLInputElement>('#admin-expense_date');
        const rawDateText = dateInputEl?.value.trim() ?? '';
        const parsedDate = parseDate(rawDateText);
        if (!rawDateText) {
            nextErrors.expense_date = 'Tanggal pengeluaran wajib diisi.';
        } else if (parsedDate.error || !parsedDate.iso) {
            nextErrors.expense_date = parsedDate.error || 'Lengkapi tanggal dengan format hh/bb/tttt.';
        } else if (parsedDate.iso !== expenseForm.data.expense_date) {
            expenseForm.setData('expense_date', parsedDate.iso);
        }

        if (!expenseForm.data.category) {
            nextErrors.category = 'Pilih kategori biaya terlebih dahulu.';
        }
        if (!expenseForm.data.description.trim()) {
            nextErrors.description = 'Keterangan pengeluaran wajib diisi.';
        }
        const parsedAmount = Number(expenseForm.data.amount);
        if (
            expenseForm.data.amount === '' ||
            !Number.isFinite(parsedAmount) ||
            parsedAmount <= 0
        ) {
            nextErrors.amount = 'Masukkan nominal lebih besar dari Rp 0.';
        }
        setClientExpenseErrors(nextErrors);
        if (Object.keys(nextErrors).length > 0) {
            return;
        }
        setConfirmTarget('expense');
    };

    const executeConfirmedSubmit = () => {
        if (confirmTarget === 'price') {
            priceForm.post('/admin/market-prices', {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    priceForm.setData('reason', '');
                    setClientPriceErrors({});
                },
                onError: () => setDismissedServerErrors(new Set()),
                onFinish: () => setConfirmTarget(null),
            });
        } else if (confirmTarget === 'expense') {
            expenseForm.post('/admin/expenses', {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    expenseForm.setData((prev) => ({ ...prev, category: '', description: '', amount: '' }));
                    setClientExpenseErrors({});
                },
                onError: () => setDismissedServerErrors(new Set()),
                onFinish: () => setConfirmTarget(null),
            });
        }
    };

    const handleDeleteExpense = (expenseId: number) => {
        setDeletingExpenseId(expenseId);
        router.delete(route('admin.expenses.destroy', expenseId), {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => setDeletingExpenseId(null),
        });
    };

    return (
        <div className="space-y-6">
            <div className="grid min-w-0 gap-5 lg:grid-cols-2">
                {/* Form Catat Harga Pasar */}
                <section className="bento-card min-w-0 p-5">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex min-w-0 items-center gap-2">
                            <Icon name="lock" className="h-4 w-4 shrink-0 text-primary" />
                            <h2 className="text-sm font-semibold text-ink">
                                Catat Harga Pasar (Opsional)
                            </h2>
                        </div>
                        <Badge variant="warning">Terkunci dari Gudang</Badge>
                    </div>
                    <p className="mb-4 text-xs text-muted">
                        Catatan pasar bersifat opsional dan tersimpan permanen di log audit. Harga kontrak RS tidak berubah.
                    </p>
                    <form
                        aria-label="Catat Harga Pasar (Opsional)"
                        method="post"
                        action="/admin/market-prices"
                        noValidate
                        onSubmit={handlePriceSubmit}
                        className="space-y-3.5"
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    htmlFor="admin-ingredient_id"
                                    className="mb-1 block text-xs font-medium text-ink"
                                >
                                    Komoditas / Bahan
                                </label>
                                <Combobox
                                    id="admin-ingredient_id"
                                    value={priceForm.data.ingredient_id}
                                    options={volatileComboboxOptions}
                                    disabled={volatileOptions.length === 0}
                                    placeholder={
                                        volatileOptions.length === 0
                                            ? 'Belum ada komoditas aktif'
                                            : 'Ketik nama komoditas...'
                                    }
                                    emptyText="Komoditas tidak ditemukan."
                                    aria-invalid={Boolean(priceErr('ingredient_id')) || undefined}
                                    aria-describedby={priceErr('ingredient_id') ? 'err-ingredient_id' : undefined}
                                    onValueChange={(id) => {
                                        const found = volatileOptions.find((v) => String(v.id) === id);
                                        priceForm.setData((prev) => ({
                                            ...prev,
                                            ingredient_id: id,
                                            new_buy_price: found ? String(found.standard_price) : prev.new_buy_price,
                                        }));
                                        priceForm.clearErrors('ingredient_id');
                                        setClientPriceErrors((prev) => omitErrorKey(prev, 'ingredient_id'));
                                        dismissServerError('ingredient_id');
                                    }}
                                    className="rounded-lg px-3 py-2 text-xs"
                                />
                                <input
                                    type="hidden"
                                    name="ingredient_id"
                                    value={priceForm.data.ingredient_id}
                                />
                                {priceErr('ingredient_id') && (
                                    <p id="err-ingredient_id" role="alert" className="mt-1 text-xs text-danger-text">
                                        {priceErr('ingredient_id')}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label
                                    htmlFor="admin-new_buy_price"
                                    className="mb-1 block text-xs font-medium text-ink"
                                >
                                    Harga Beli Pasar Baru (Rp)
                                </label>
                                <RupiahInput
                                    id="admin-new_buy_price"
                                    name="new_buy_price"
                                    placeholder="0"
                                    value={priceForm.data.new_buy_price}
                                    aria-invalid={Boolean(priceErr('new_buy_price')) || undefined}
                                    aria-describedby={priceErr('new_buy_price') ? 'err-new_buy_price' : undefined}
                                    onValueChange={(nextRaw) => {
                                        priceForm.setData('new_buy_price', nextRaw);
                                        priceForm.clearErrors('new_buy_price');
                                        setClientPriceErrors((prev) => omitErrorKey(prev, 'new_buy_price'));
                                        dismissServerError('new_buy_price');
                                    }}
                                    className={`rounded-lg px-3 py-2 text-xs tabular-nums ${
                                        priceErr('new_buy_price')
                                            ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                            : 'border-line focus:border-sage-teal focus:ring-sage-teal/20'
                                    }`}
                                />
                                {priceErr('new_buy_price') && (
                                    <p id="err-new_buy_price" role="alert" className="mt-1 text-xs text-danger-text">
                                        {priceErr('new_buy_price')}
                                    </p>
                                )}
                            </div>
                        </div>
                        <div>
                            <label htmlFor="admin-reason" className="mb-1 block text-xs font-medium text-ink">
                                Alasan / Sumber Pasar
                            </label>
                            <input
                                id="admin-reason"
                                name="reason"
                                type="text"
                                value={priceForm.data.reason}
                                aria-invalid={Boolean(priceErr('reason')) || undefined}
                                aria-describedby={priceErr('reason') ? 'err-reason' : undefined}
                                onChange={(e) => {
                                    priceForm.setData('reason', e.target.value);
                                    priceForm.clearErrors('reason');
                                    setClientPriceErrors((prev) => omitErrorKey(prev, 'reason'));
                                    dismissServerError('reason');
                                }}
                                placeholder="Contoh: Harga ayam Pasar Gadang naik pagi ini"
                                className={`w-full rounded-lg border bg-white px-3 py-2 text-xs text-ink focus:outline-none focus:ring-2 ${
                                    priceErr('reason')
                                        ? 'border-danger-text focus:ring-danger-text/20'
                                        : 'border-outline focus:border-secondary focus:ring-secondary/20'
                                }`}
                            />
                            {priceErr('reason') && (
                                <p id="err-reason" role="alert" className="mt-1 text-xs text-danger-text">
                                    {priceErr('reason')}
                                </p>
                            )}
                        </div>
                        <Button type="submit" disabled={priceForm.processing} loading={priceForm.processing}>
                            <Icon name="lock" className="h-3.5 w-3.5" />
                            <span>Simpan Harga Beli &amp; Catat Audit</span>
                        </Button>
                    </form>
                </section>

                {/* Form Catat Biaya Lain */}
                <section className="bento-card min-w-0 p-5">
                    <div className="mb-3 flex items-center gap-2">
                        <Icon name="plus" className="h-4 w-4 shrink-0 text-primary" />
                        <h2 className="text-sm font-semibold text-ink">Catat Biaya Lain</h2>
                    </div>
                    <p className="mb-4 text-xs text-muted">
                        Ongkir, armada, tenaga kerja, dan pengeluaran tambahan dicatat di tingkat usaha tanpa dibagi ke tiap RS.
                    </p>
                    <form
                        aria-label="Catat Biaya Lain"
                        method="post"
                        action="/admin/expenses"
                        noValidate
                        onSubmit={handleExpenseSubmit}
                        className="space-y-3.5"
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    htmlFor="admin-expense_date"
                                    className="mb-1 block text-xs font-medium text-ink"
                                >
                                    Tanggal
                                </label>
                                <DateInput
                                    id="admin-expense_date"
                                    name="expense_date"
                                    value={expenseForm.data.expense_date}
                                    aria-invalid={Boolean(expenseErr('expense_date')) || undefined}
                                    aria-describedby={expenseErr('expense_date') ? 'err-expense_date' : undefined}
                                    onChange={(iso) => {
                                        expenseForm.setData('expense_date', iso);
                                        expenseForm.clearErrors('expense_date');
                                        setClientExpenseErrors((prev) => omitErrorKey(prev, 'expense_date'));
                                        dismissServerError('expense_date');
                                    }}
                                    className="px-3 py-2 text-xs"
                                    required
                                />
                                {expenseErr('expense_date') && (
                                    <p id="err-expense_date" role="alert" className="mt-1 text-xs text-danger-text">
                                        {expenseErr('expense_date')}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="admin-category" className="mb-1 block text-xs font-medium text-ink">
                                    Kategori Biaya
                                </label>
                                <Combobox
                                    id="admin-category"
                                    name="category"
                                    value={expenseForm.data.category}
                                    options={EXPENSE_CATEGORY_OPTIONS}
                                    clearable
                                    required
                                    aria-invalid={Boolean(expenseErr('category')) || undefined}
                                    aria-describedby={expenseErr('category') ? 'err-category' : undefined}
                                    onValueChange={(nextCategory) => {
                                        expenseForm.setData('category', nextCategory);
                                        expenseForm.clearErrors('category');
                                        setClientExpenseErrors((prev) => omitErrorKey(prev, 'category'));
                                        dismissServerError('category');
                                    }}
                                    placeholder="Cari & pilih kategori biaya..."
                                    emptyText="Kategori tidak ditemukan."
                                    className={`rounded-lg py-1.5 text-xs ${
                                        expenseErr('category') ? 'border-danger-text ring-1 ring-danger-text/20' : ''
                                    }`}
                                />
                                {expenseErr('category') && (
                                    <p id="err-category" role="alert" className="mt-1 text-xs text-danger-text">
                                        {expenseErr('category')}
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <label
                                    htmlFor="admin-description"
                                    className="mb-1 block text-xs font-medium text-ink"
                                >
                                    Keterangan
                                </label>
                                <input
                                    id="admin-description"
                                    name="description"
                                    type="text"
                                    value={expenseForm.data.description}
                                    aria-invalid={Boolean(expenseErr('description')) || undefined}
                                    aria-describedby={expenseErr('description') ? 'err-description' : undefined}
                                    onChange={(e) => {
                                        expenseForm.setData('description', e.target.value);
                                        expenseForm.clearErrors('description');
                                        setClientExpenseErrors((prev) => omitErrorKey(prev, 'description'));
                                        dismissServerError('description');
                                    }}
                                    placeholder="Mis. Upah packing harian / BBM kirim Bali"
                                    className={`w-full rounded-lg border bg-white px-3 py-2 text-xs text-ink focus:outline-none focus:ring-2 ${
                                        expenseErr('description')
                                            ? 'border-danger-text focus:ring-danger-text/20'
                                            : 'border-outline focus:border-secondary focus:ring-secondary/20'
                                    }`}
                                />
                                {expenseErr('description') && (
                                    <p id="err-description" role="alert" className="mt-1 text-xs text-danger-text">
                                        {expenseErr('description')}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="admin-amount" className="mb-1 block text-xs font-medium text-ink">
                                    Nominal (Rp)
                                </label>
                                <RupiahInput
                                    id="admin-amount"
                                    name="amount"
                                    placeholder="0"
                                    value={expenseForm.data.amount}
                                    aria-invalid={Boolean(expenseErr('amount')) || undefined}
                                    aria-describedby={expenseErr('amount') ? 'err-amount' : undefined}
                                    onValueChange={(nextRaw) => {
                                        expenseForm.setData('amount', nextRaw);
                                        expenseForm.clearErrors('amount');
                                        setClientExpenseErrors((prev) => omitErrorKey(prev, 'amount'));
                                        dismissServerError('amount');
                                    }}
                                    className={`rounded-lg px-3 py-2 text-xs tabular-nums ${
                                        expenseErr('amount')
                                            ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                            : 'border-line focus:border-sage-teal focus:ring-sage-teal/20'
                                    }`}
                                />
                                {expenseErr('amount') && (
                                    <p id="err-amount" role="alert" className="mt-1 text-xs text-danger-text">
                                        {expenseErr('amount')}
                                    </p>
                                )}
                            </div>
                        </div>
                        <Button type="submit" disabled={expenseForm.processing} loading={expenseForm.processing}>
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>Simpan Biaya Lain</span>
                        </Button>
                    </form>
                </section>
            </div>

            {/* Tabel Riwayat Audit & Rincian Beban (>=12px everywhere) */}
            <div className="grid gap-6 lg:grid-cols-12">
                <div className="bento-card min-w-0 overflow-hidden lg:col-span-7">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 id="audit-title" className="text-sm font-semibold text-ink">
                            Riwayat Audit Mutasi Harga Beli &amp; Kontrak
                        </h2>
                    </div>
                    <div
                        role="region"
                        tabIndex={0}
                        aria-labelledby="audit-title"
                        className="max-h-96 overflow-x-auto"
                    >
                        <table className="w-full min-w-[540px] text-left text-xs tabular-nums">
                            <thead className="sticky top-0 z-10 border-b border-line bg-surface-low font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-4 py-2.5">Waktu</th>
                                    <th scope="col" className="px-4 py-2.5">Barang</th>
                                    <th scope="col" className="px-4 py-2.5 text-right">Lama -&gt; Baru</th>
                                    <th scope="col" className="px-4 py-2.5">Pelaku &amp; Alasan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {recentPriceLogs.length === 0 ? (
                                    <tr>
                                        <td colSpan={4} className="px-4 py-8 text-center text-muted">
                                            Belum ada riwayat mutasi harga.
                                        </td>
                                    </tr>
                                ) : (
                                    recentPriceLogs.map((log) => (
                                        <tr key={log.id} className="hover:bg-surface-low/50">
                                            <td className="whitespace-nowrap px-4 py-2.5 text-muted">
                                                {formatCompactDateTime(log.recorded_at)}
                                            </td>
                                            <td className="px-4 py-2.5 font-semibold text-ink">
                                                {log.ingredient_name}{' '}
                                                <span className="text-xs font-normal text-muted">
                                                    ({log.unit})
                                                </span>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-2.5 text-right">
                                                {formatRupiah(log.old_price)} -&gt;{' '}
                                                <span
                                                    className={
                                                        log.delta > 0
                                                            ? 'font-bold text-danger-text'
                                                            : 'font-bold text-mas-green-dark'
                                                    }
                                                >
                                                    {formatRupiah(log.new_price)}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium text-ink">{log.changed_by}</div>
                                                <div className="text-xs text-muted">{log.reason}</div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="bento-card min-w-0 overflow-hidden lg:col-span-5">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 id="expense-detail-title" className="text-sm font-semibold text-ink">
                            {`Rincian Beban Operasional Periode ${formatPeriodMonth(period)}`}
                        </h2>
                    </div>
                    <div
                        role="region"
                        tabIndex={0}
                        aria-labelledby="expense-detail-title"
                        className="max-h-96 overflow-x-auto"
                    >
                        <table className="w-full min-w-[440px] text-left text-xs tabular-nums">
                            <thead className="sticky top-0 z-10 border-b border-line bg-surface-low font-semibold uppercase tracking-wider text-muted">
                                <tr>
                                    <th scope="col" className="px-4 py-2.5">Tgl &amp; Kategori</th>
                                    <th scope="col" className="px-4 py-2.5">Keterangan</th>
                                    <th scope="col" className="px-4 py-2.5 text-right">Nominal</th>
                                    <th scope="col" className="px-3 py-2.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {expenses.length === 0 ? (
                                    <tr>
                                        <td colSpan={4} className="px-4 py-8 text-center text-muted">
                                            Belum ada beban operasional pada periode ini.
                                        </td>
                                    </tr>
                                ) : (
                                    expenses.map((exp) => (
                                        <tr key={exp.id} className="hover:bg-surface-low/50">
                                            <td className="px-4 py-2.5">
                                                <div className="mb-1 text-xs text-muted">
                                                    {formatCompactDate(exp.expense_date)}
                                                </div>
                                                <Badge variant="neutral">
                                                    {EXPENSE_LABELS[exp.category] ?? exp.category}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-2.5 text-ink">
                                                {exp.description}
                                                {exp.created_by_name && (
                                                    <p className="mt-0.5 text-xs text-muted">
                                                        {`Dicatat oleh ${exp.created_by_name}`}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-2.5 text-right font-semibold text-amber-800">
                                                {formatRupiah(exp.amount)}
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-2.5 text-right">
                                                <button
                                                    type="button"
                                                    disabled={deletingExpenseId === exp.id}
                                                    onClick={() => handleDeleteExpense(exp.id)}
                                                    className="inline-flex min-h-8 items-center rounded-lg px-2 py-1 text-xs font-semibold text-danger-text transition-colors hover:bg-danger-bg disabled:opacity-50"
                                                >
                                                    {deletingExpenseId === exp.id ? 'Menghapus...' : 'Hapus'}
                                                </button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <ConfirmDialog
                open={confirmTarget !== null}
                loading={priceForm.processing || expenseForm.processing}
                eyebrow={confirmTarget === 'price' ? 'Log Audit Permanen' : 'Pengeluaran Usaha'}
                title={
                    confirmTarget === 'price'
                        ? 'Simpan perubahan harga beli pasar?'
                        : 'Catat biaya operasional baru?'
                }
                subjectLabel={confirmTarget === 'price' ? 'Komoditas & harga baru' : 'Tanggal, keterangan & nominal'}
                subject={
                    confirmTarget === 'price'
                        ? `${selectedVolatile?.name ?? 'Bahan'} · ${formatRupiah(Number(priceForm.data.new_buy_price || 0))}`
                        : `${formatCompactDate(expenseForm.data.expense_date)} · ${expenseForm.data.description.trim()} · ${formatRupiah(Number(expenseForm.data.amount || 0))}`
                }
                message={
                    confirmTarget === 'price'
                        ? 'Perubahan harga beli akan tercatat di riwayat audit dan tidak mengubah harga kontrak RS yang berjalan.'
                        : 'Pengeluaran ini akan masuk ke estimasi hasil bersih usaha pada periode tanggal terpilih.'
                }
                confirmLabel={confirmTarget === 'price' ? 'Ya, Simpan Harga' : 'Ya, Simpan Biaya'}
                onCancel={() => setConfirmTarget(null)}
                onConfirm={executeConfirmedSubmit}
            />
        </div>
    );
}
