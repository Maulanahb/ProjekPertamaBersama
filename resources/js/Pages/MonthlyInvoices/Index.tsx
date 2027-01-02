import { Form, router, usePage } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, FormField, MonthInput, RequiredFieldsLegend, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import NotaInvoiceTabs from '@/Components/Navigation/NotaInvoiceTabs';
import Badge, { type BadgeVariant } from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getMonthlyInvoiceStatus } from '@/lib/statuses';
import { formatCompactDate, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { BillingCandidateCategory, BillingCandidateOrder, MonthlyInvoiceBillingSummary, MonthlyInvoiceRow } from '@/types/ptmas';

interface Props {
    invoices: MonthlyInvoiceRow[];
    customers: Array<{
        id: number;
        name: string;
        city?: string | null;
        payment_term_days: number;
        unbilled_nota_count: number;
        unbilled_total: number;
        disputed_nota_count: number;
    }>;
    defaultPeriod: string;
    filters: {
        customer_id: string;
        billing_period: string;
        period_start?: string;
        period_end?: string;
        is_custom_period?: boolean;
        status: string;
    };
    billingSummary: MonthlyInvoiceBillingSummary;
    selection: {
        customer_id: number | null;
        customer_name: string | null;
        billing_period: string;
        period_start?: string;
        period_end?: string;
        period_label?: string;
        is_custom_period?: boolean;
        eligible_count: number;
        eligible_total: number;
        cancelled_count: number;
        already_billed_count: number;
        disputed_count: number;
        not_delivered_count: number;
        existing_draft: {
            id: number;
            invoice_number: string;
            nota_count: number;
            total_amount: number;
        } | null;
        orders: BillingCandidateOrder[];
    };
}

const categoryVariants: Record<BillingCandidateCategory, BadgeVariant> = {
    eligible: 'success',
    cancelled: 'danger',
    already_billed: 'info',
    disputed: 'warning',
    not_delivered: 'neutral',
};

const statuses = ['', 'draft', 'issued', 'sent', 'overdue', 'awaiting_verification', 'paid'];

function statusFilterLabel(status: string): string {
    if (!status) return 'Semua';
    if (status === 'overdue') return 'Lewat Jatuh Tempo';
    if (status === 'awaiting_verification') return 'Menunggu Verifikasi Bukti';
    return getMonthlyInvoiceStatus(status).label;
}

function getAdminInvoiceGuidance(inv: MonthlyInvoiceRow): { actionLabel: string; hint: string } {
    if (inv.status === 'draft') {
        return {
            actionLabel: 'Tinjau & Terbitkan',
            hint: 'Draf belum masuk piutang. Periksa nota lalu terbitkan.',
        };
    }
    if (inv.status === 'issued') {
        return {
            actionLabel: 'Tandai Terkirim',
            hint: inv.awaiting_payment_verification
                ? 'Bukti tersimpan. Tandai terkirim sebelum verifikasi pelunasan.'
                : 'Unduh PDF, kirim ke RS, lalu tandai Terkirim.',
        };
    }
    if (inv.status === 'sent') {
        if (inv.has_payment_mismatch) {
            return {
                actionLabel: 'Periksa Selisih',
                hint: 'Dana masuk sebelumnya berbeda dari tagihan. Periksa selisih atau catat koreksi.',
            };
        }
        if (inv.awaiting_payment_verification) {
            return {
                actionLabel: 'Verifikasi Bukti',
                hint: 'Bukti transfer tersimpan; belum lunas sampai dana diverifikasi.',
            };
        }
        return {
            actionLabel: 'Catat Pembayaran',
            hint: inv.is_overdue
                ? 'Tagihan melewati jatuh tempo. Tindak lanjuti pembayaran RS.'
                : 'Menunggu transfer & verifikasi dana masuk.',
        };
    }

    return {
        actionLabel: 'Lihat Detail',
        hint: inv.paid_date ? `Lunas terverifikasi ${formatCompactDate(inv.paid_date)}.` : 'Invoice lunas.',
    };
}

function DisputeForm({ order }: { order: BillingCandidateOrder }) {
    const disputed = Boolean(order.billing_dispute_reason);
    const instanceId = useId().replace(/:/g, '');
    const fieldId = `dispute-${order.id}-${instanceId}`;

    return (
        <details className="mt-2">
            <summary className="cursor-pointer whitespace-nowrap py-1 font-semibold text-primary">
                {disputed ? 'Hapus Selisih' : 'Tandai Selisih'}
            </summary>
            <Form
                method="patch"
                action={`/supply-orders/${order.id}/billing-dispute`}
                aria-label={`Selisih tagihan ${order.order_number}`}
                options={{ preserveScroll: true }}
                transform={(data) => ({ billing_dispute_reason: disputed ? null : data.billing_dispute_reason.trim() })}
                className="mt-2 w-full max-w-xs space-y-2"
            >
                {({ processing, errors }) => (
                    <>
                        {disputed ? (
                            <p>Pastikan selisih sudah selesai agar nota dapat ditagih kembali.</p>
                        ) : (
                            <>
                                <RequiredFieldsLegend />
                                <FormField htmlFor={fieldId} label="Alasan selisih" required error={errors.billing_dispute_reason}>
                                    <TextInput id={fieldId} name="billing_dispute_reason" required maxLength={255} pattern=".*\S.*" className="rounded-[20px]" />
                                </FormField>
                            </>
                        )}
                        <Button type="submit" size="sm" variant="outline" loading={processing}>
                            {disputed ? 'Konfirmasi Penghapusan' : 'Simpan Selisih'}
                        </Button>
                    </>
                )}
            </Form>
        </details>
    );
}

type PeriodMode = 'monthly' | 'custom';

function getMonthBounds(billingPeriod: string): { start: string; end: string } | null {
    const match = /^(\d{4})-(\d{2})$/.exec(billingPeriod.trim());
    if (!match) return null;
    const year = Number(match[1]);
    const month = Number(match[2]);
    if (month < 1 || month > 12) return null;
    const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();
    const ym = `${match[1]}-${match[2]}`;
    return {
        start: `${ym}-01`,
        end: `${ym}-${String(lastDay).padStart(2, '0')}`,
    };
}

function getInvoicePeriodLabel(inv: Pick<MonthlyInvoiceRow, 'billing_period' | 'period_label'>): string {
    return inv.period_label || formatPeriodMonth(inv.billing_period);
}

function buildInvoiceReturnQuery(filters: Props['filters']): string {
    const params = new URLSearchParams();
    if (filters.customer_id) params.set('customer_id', filters.customer_id);
    if (filters.billing_period) params.set('billing_period', filters.billing_period);
    if (filters.is_custom_period && filters.period_start && filters.period_end) {
        params.set('period_start', filters.period_start);
        params.set('period_end', filters.period_end);
    }
    if (filters.status) params.set('status', filters.status);
    return params.toString();
}

function buildSupplyOrderFromInvoiceListHref(
    orderUrl: string,
    filters: Props['filters'],
): string {
    const params = new URLSearchParams({ from: 'monthly-invoices' });
    if (filters.customer_id) params.set('mi_customer_id', filters.customer_id);
    if (filters.billing_period) params.set('mi_period', filters.billing_period);
    if (filters.is_custom_period && filters.period_start && filters.period_end) {
        params.set('mi_period_start', filters.period_start);
        params.set('mi_period_end', filters.period_end);
    }
    if (filters.status) params.set('mi_status', filters.status);
    const sep = orderUrl.includes('?') ? '&' : '?';
    return `${orderUrl}${sep}${params.toString()}`;
}

function NotaSelection({ customers, defaultPeriod, filters, selection }: Pick<Props, 'customers' | 'defaultPeriod' | 'filters' | 'selection'>) {
    const appliedIsCustom = Boolean(selection.is_custom_period ?? filters.is_custom_period);
    const appliedPeriodStart = selection.period_start || filters.period_start || '';
    const appliedPeriodEnd = selection.period_end || filters.period_end || '';
    const initialBounds = getMonthBounds(filters.billing_period || defaultPeriod);

    const [mode, setMode] = useState<PeriodMode>(appliedIsCustom ? 'custom' : 'monthly');
    const [customer, setCustomer] = useState(filters.customer_id);
    const [period, setPeriod] = useState(filters.billing_period || defaultPeriod);
    const [periodStart, setPeriodStart] = useState(appliedPeriodStart || initialBounds?.start || '');
    const [periodEnd, setPeriodEnd] = useState(appliedPeriodEnd || initialBounds?.end || '');
    const [rangeError, setRangeError] = useState('');
    const [searching, setSearching] = useState(false);

    const matchesCurrentSelection =
        mode === (appliedIsCustom ? 'custom' : 'monthly') &&
        (mode === 'monthly'
            ? period === selection.billing_period
            : periodStart === appliedPeriodStart && periodEnd === appliedPeriodEnd);
    const customerOptions = useMemo<ComboboxOption[]>(
        () =>
            customers.map((rs) => ({
                value: String(rs.id),
                label: `${rs.name}${rs.city ? ` (${rs.city})` : ''}`,
                description: matchesCurrentSelection
                    ? `${rs.unbilled_nota_count} siap ditagih, ${rs.disputed_nota_count} berselisih`
                    : undefined,
                keywords: `${rs.name} ${rs.city ?? ''}`,
            })),
        [customers, matchesCurrentSelection],
    );
    const changed = customer !== String(selection.customer_id ?? '') || !matchesCurrentSelection;
    const selectionPeriodLabel =
        selection.period_label ||
        (appliedIsCustom && appliedPeriodStart && appliedPeriodEnd
            ? `${formatCompactDate(appliedPeriodStart)} s.d. ${formatCompactDate(appliedPeriodEnd)}`
            : formatPeriodMonth(selection.billing_period));
    function handleModeChange(nextMode: PeriodMode) {
        setMode(nextMode);
        setRangeError('');
        if (nextMode === 'custom' && (!periodStart || !periodEnd)) {
            const bounds = getMonthBounds(period || defaultPeriod);
            if (bounds) {
                setPeriodStart((current) => current || bounds.start);
                setPeriodEnd((current) => current || bounds.end);
            }
        }
    }

    const draft = selection.existing_draft;
    const returnQs = buildInvoiceReturnQuery({
        ...filters,
        customer_id: selection.customer_id ? String(selection.customer_id) : filters.customer_id,
        billing_period: selection.billing_period,
        status: filters.status,
    });
    const draftShowHref = draft ? `/monthly-invoices/${draft.id}${returnQs ? `?${returnQs}` : ''}` : '';
    const generateAction = `/monthly-invoices/generate${returnQs ? `?${returnQs}` : ''}`;
    const exportQs = selection.customer_id
        ? new URLSearchParams({
              customer_id: String(selection.customer_id),
              billing_period: selection.billing_period,
          }).toString()
        : '';
    const exportDisabled = searching || changed || !selection.customer_id;
    const finalNotaCount = selection.eligible_count + selection.already_billed_count;
    const totalPoCount = selection.orders.length;
    const counts = [
        ['Siap Ditagih', selection.eligible_count],
        ['Nota Batal', selection.cancelled_count],
        ['Sudah Tertagih', selection.already_billed_count],
        ['Masih Berselisih', selection.disputed_count],
        ['Belum Terkirim', selection.not_delivered_count],
    ];

    return (
        <Card padding={false} className="overflow-hidden">
            <div className="space-y-4 p-5">
                <h2 id="selection-heading" className="text-h3 text-ink">Seleksi Nota per RS &amp; Periode Realisasi</h2>
                <search>
                    <form
                        method="GET"
                        action="/monthly-invoices"
                        aria-labelledby="selection-heading"
                        className="space-y-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (mode === 'custom') {
                                if (!periodStart || !periodEnd) {
                                    setRangeError('Lengkapi tanggal mulai dan tanggal akhir periode.');
                                    return;
                                }
                                if (periodStart > periodEnd) {
                                    setRangeError('Tanggal mulai tidak boleh melewati tanggal akhir.');
                                    return;
                                }
                            }
                            setRangeError('');
                            setSearching(true);
                            const query =
                                mode === 'custom'
                                    ? {
                                          customer_id: customer,
                                          billing_period: periodStart.slice(0, 7),
                                          period_start: periodStart,
                                          period_end: periodEnd,
                                          status: filters.status,
                                      }
                                    : {
                                          customer_id: customer,
                                          billing_period: period,
                                          status: filters.status,
                                      };
                            router.get('/monthly-invoices', query, {
                                preserveScroll: true,
                                onFinish: () => setSearching(false),
                            });
                        }}
                    >
                        <RequiredFieldsLegend />
                        <fieldset className="flex flex-wrap items-center gap-2">
                            <legend className="mb-1.5 w-full text-label uppercase text-muted">Mode periode</legend>
                            {(
                                [
                                    ['monthly', 'Bulanan'],
                                    ['custom', 'Rentang Tanggal'],
                                ] as const
                            ).map(([value, label]) => (
                                <label key={value} className="cursor-pointer">
                                    <input
                                        type="radio"
                                        name="period_mode"
                                        value={value}
                                        checked={mode === value}
                                        onChange={() => handleModeChange(value)}
                                        className="peer sr-only"
                                    />
                                    <span
                                        className={`inline-flex min-h-8 items-center rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 peer-focus-visible:outline-none peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2 ${
                                            mode === value
                                                ? 'border-primary bg-primary-soft text-primary-dark'
                                                : 'border-line bg-white text-ink hover:bg-[#F5F7FA]'
                                        }`}
                                    >
                                        {label}
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                        <div
                            className={`grid items-end gap-3 ${
                                mode === 'custom'
                                    ? 'md:grid-cols-[minmax(0,1fr)_10.5rem_10.5rem_auto]'
                                    : 'md:grid-cols-[minmax(0,1fr)_auto_auto]'
                            }`}
                        >
                            <FormField htmlFor="customer" label="Rumah sakit" required>
                                <Combobox
                                    id="customer"
                                    name="customer_id"
                                    value={customer}
                                    options={customerOptions}
                                    clearable
                                    required
                                    onValueChange={(nextId) => setCustomer(nextId)}
                                    placeholder={customers.length ? 'Cari & pilih rumah sakit...' : 'Belum ada rumah sakit aktif'}
                                    emptyText="Rumah sakit tidak ditemukan."
                                    className="min-h-[42px] py-2 text-body"
                                />
                            </FormField>
                            {mode === 'monthly' ? (
                                <FormField htmlFor="period" label="Bulan realisasi" required>
                                    <MonthInput
                                        id="period" name="billing_period" required value={period}
                                        contextLabel="Bulan realisasi"
                                        onChange={setPeriod}
                                    />
                                </FormField>
                            ) : (
                                <>
                                    <FormField htmlFor="period-start" label="Dari tanggal" required>
                                        <DateInput
                                            id="period-start"
                                            name="period_start"
                                            required
                                            value={periodStart}
                                            max={periodEnd || undefined}
                                            onChange={(iso) => {
                                                setPeriodStart(iso);
                                                setRangeError('');
                                            }}
                                            className="min-h-[42px] py-2 text-body"
                                        />
                                    </FormField>
                                    <FormField htmlFor="period-end" label="Sampai tanggal" required>
                                        <DateInput
                                            id="period-end"
                                            name="period_end"
                                            required
                                            value={periodEnd}
                                            min={periodStart || undefined}
                                            onChange={(iso) => {
                                                setPeriodEnd(iso);
                                                setRangeError('');
                                            }}
                                            className="min-h-[42px] py-2 text-body"
                                        />
                                    </FormField>
                                </>
                            )}
                            <Button type="submit" variant="outline" className="min-h-11" loading={searching} disabled={!customers.length}>Tampilkan Nota</Button>
                        </div>
                        {rangeError && (
                            <p role="alert" className="text-sm text-danger-text">{rangeError}</p>
                        )}
                    </form>
                </search>
                {changed && <p role="status" className="text-sm text-warning-text">Pilih Tampilkan Nota untuk menerapkan perubahan sebelum menyiapkan draf.</p>}
                <h3 id="candidate-heading" className="text-sm font-semibold text-ink">
                    {`${selection.customer_name ?? 'Belum ada RS terpilih'} / ${selectionPeriodLabel}`}
                </h3>
                <dl className="grid grid-cols-2 gap-3 rounded-lg bg-canvas p-4 sm:grid-cols-3 xl:grid-cols-5">
                    {counts.map(([label, count]) => (
                        <div key={label}>
                            <dt className="text-xs text-muted">{label}</dt>
                            <dd className="mt-1 text-lg font-semibold tabular-nums text-ink">{count}</dd>
                        </div>
                    ))}
                </dl>
                {draft && (
                    <p className="rounded-input border border-info-border bg-info-bg p-3 text-sm text-info-text">
                        {`Draf ${draft.invoice_number} sudah memuat ${draft.nota_count} nota senilai ${formatRupiah(draft.total_amount)}.`}
                        {' '}Nota baru yang siap ditagih akan ditambahkan ke draf ini.{' '}
                        <AppLink href={draftShowHref} routeName="monthly-invoices.show" className="inline-flex min-h-8 items-center font-semibold underline focus-visible:ring-2 focus-visible:ring-primary">
                            Buka Draf
                        </AppLink>
                    </p>
                )}
                <Form
                    method="post" action={generateAction} aria-label="Siapkan draf invoice"
                    transform={(data) => ({ customer_id: selection.customer_id, billing_period: selection.billing_period, ...(appliedIsCustom ? {period_start: appliedPeriodStart, period_end: appliedPeriodEnd} : {}), notes: data.notes })}
                    className="grid items-end gap-4 border-t border-line pt-4 lg:grid-cols-[auto_minmax(0,1fr)_auto]"
                >
                    {({ processing, errors }) => (
                        <>
                            <div>
                                <p className="text-xs text-muted">{`Siap ditagih dari ${selection.eligible_count} nota`}</p>
                                <p className="text-xl font-bold tabular-nums text-primary">{formatRupiah(selection.eligible_total)}</p>
                            </div>
                            <FormField htmlFor="draft-notes" label="Catatan internal draf — tidak tercetak di PDF (opsional)" error={errors.notes}>
                                <TextInput id="draft-notes" name="notes" maxLength={1000} className="rounded-[20px]" />
                            </FormField>
                            <Button type="submit" className="min-h-11" loading={processing}
                                disabled={searching || changed || !selection.customer_id || selection.eligible_count === 0}>
                                Siapkan Draf Invoice
                            </Button>
                            {selection.eligible_count === 0 && (
                                <p className="text-sm text-muted lg:col-span-full">Draf tidak dapat disiapkan karena tidak ada nota yang siap ditagih.</p>
                            )}
                        </>
                    )}
                </Form>

                {appliedIsCustom ? (
                    <p className="text-sm text-muted">Ekspor rekap per bulan tersedia dalam mode Bulanan. Untuk rentang ini, unduh invoice dari halaman detail.</p>
                ) : (
                    <div className="grid gap-3 border-t border-line pt-4 lg:grid-cols-2">
                        <div className="flex flex-col justify-between gap-3 rounded-xl border border-primary/25 bg-primary-soft/30 p-4">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h4 className="text-sm font-semibold text-ink">Ekspor Invoice Periode (Tagihan)</h4>
                                    <Badge variant="info">{`${finalNotaCount} nota final`}</Badge>
                                </div>
                                <p className="text-xs text-muted">
                                    Satu PDF dan satu XLSX per RS &amp; bulan berisi ringkasan, rekap PO, rincian barang per nota (qty aktual &times; harga kontrak tersimpan), dan koreksi. Hanya nota final yang masuk tagihan.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {exportDisabled ? (
                                    <>
                                        <Button type="button" size="sm" variant="outline" disabled>
                                            <Icon name="pencil" className="h-3.5 w-3.5" />
                                            <span>Tanda Tangan &amp; Cetak</span>
                                        </Button>
                                        <Button type="button" size="sm" variant="outline" disabled>
                                            <Icon name="printer" className="h-3.5 w-3.5" />
                                            <span>Unduh Invoice PDF</span>
                                        </Button>
                                        <Button type="button" size="sm" variant="outline" disabled>
                                            <Icon name="table" className="h-3.5 w-3.5" />
                                            <span>Unduh Invoice XLSX</span>
                                        </Button>
                                    </>
                                ) : (
                                    <>
                                        <a
                                            href={`/monthly-invoices/export/invoice/print?${exportQs}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/5 px-3.5 py-1.5 text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                        >
                                            <Icon name="pencil" className="h-3.5 w-3.5" />
                                            <span>Tanda Tangan &amp; Cetak</span>
                                        </a>
                                        <a
                                            href={`/monthly-invoices/export/invoice/pdf?${exportQs}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-primary bg-primary px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                        >
                                            <Icon name="printer" className="h-3.5 w-3.5" />
                                            <span>Unduh Invoice PDF</span>
                                        </a>
                                        <a
                                            href={`/monthly-invoices/export/invoice/xlsx?${exportQs}`}
                                            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-primary bg-white px-3.5 py-1.5 text-xs font-semibold text-primary hover:bg-primary-soft/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                        >
                                            <Icon name="table" className="h-3.5 w-3.5" />
                                            <span>Unduh Invoice XLSX</span>
                                        </a>
                                    </>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-col justify-between gap-3 rounded-xl border border-line bg-canvas/70 p-4">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h4 className="text-sm font-semibold text-ink">Ekspor Rekap Semua PO RS (Non-Tagihan)</h4>
                                    <Badge variant="neutral">{`${totalPoCount} PO periode`}</Badge>
                                </div>
                                <p className="text-xs text-muted">
                                    Terpisah dari dokumen tagihan. Memuat seluruh PO RS bulan terpilih termasuk yang belum selesai, berselisih, dan dibatalkan beserta status masing-masing.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {exportDisabled ? (
                                    <>
                                        <Button type="button" size="sm" variant="outline" disabled>
                                            <Icon name="file" className="h-3.5 w-3.5" />
                                            <span>Unduh Rekap PO PDF</span>
                                        </Button>
                                        <Button type="button" size="sm" variant="outline" disabled>
                                            <Icon name="table" className="h-3.5 w-3.5" />
                                            <span>Unduh Rekap PO XLSX</span>
                                        </Button>
                                    </>
                                ) : (
                                    <>
                                        <a
                                            href={`/monthly-invoices/export/po-recap/pdf?${exportQs}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                        >
                                            <Icon name="file" className="h-3.5 w-3.5" />
                                            <span>Unduh Rekap PO PDF</span>
                                        </a>
                                        <a
                                            href={`/monthly-invoices/export/po-recap/xlsx?${exportQs}`}
                                            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                        >
                                            <Icon name="table" className="h-3.5 w-3.5" />
                                            <span>Unduh Rekap PO XLSX</span>
                                        </a>
                                    </>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Mobile stacked candidate cards */}
            <div className="divide-y divide-line border-t border-line md:hidden">
                {!selection.orders.length ? (
                    <p className="px-4 py-6 text-center text-xs text-muted">Tidak ada pesanan untuk RS dan periode realisasi ini.</p>
                ) : (
                    selection.orders.map((order) => (
                        <div key={order.id} className="space-y-2 p-4 text-xs">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-mono font-bold text-ink">{order.nota_number || order.order_number}</p>
                                    {order.nota_number && <p className="font-mono text-[11px] text-muted">{order.order_number}</p>}
                                    {order.external_po_number && <p className="text-[11px] text-muted">{`PO ${order.external_po_number}`}</p>}
                                </div>
                                <p className="shrink-0 font-bold text-ink tabular-nums">{formatRupiah(order.total_sell_amount)}</p>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Badge variant={categoryVariants[order.category]}>{order.category_label}</Badge>
                                {order.nota_category && <Badge variant="info">{order.nota_category}</Badge>}
                                <span className="text-muted tabular-nums">
                                    {order.realization_date
                                        ? `Realisasi ${formatCompactDate(order.realization_date)}`
                                        : `Jadwal ${formatCompactDate(order.scheduled_delivery_date)}`}
                                </span>
                            </div>
                            <p className="text-muted">{order.reason}</p>
                            {order.has_review_flag && (
                                <p className="font-semibold text-warning-text">Tinjau selisih jumlah atau harga.</p>
                            )}
                            <div className="flex flex-wrap gap-3 pt-1 font-semibold text-primary">
                                <AppLink href={buildSupplyOrderFromInvoiceListHref(order.order_url, filters)} routeName="supply-orders.show" className="inline-flex min-h-8 items-center hover:underline">Lihat Pesanan</AppLink>
                                {order.intake_url && (
                                    <AppLink href={order.intake_url} routeName="order-intakes.review" className="inline-flex min-h-8 items-center hover:underline">Lihat Sumber PO</AppLink>
                                )}
                            </div>
                            {order.status === 'delivered' && (order.category === 'eligible' || order.category === 'disputed' || (order.category === 'already_billed' && order.invoice_status === 'draft')) && (
                                <DisputeForm key={order.billing_dispute_reason ? 'disputed' : 'clear'} order={order} />
                            )}
                        </div>
                    ))
                )}
            </div>

            {/* Desktop table */}
            <div className="table-region hidden max-h-[60vh] overflow-x-auto border-y border-line md:block" tabIndex={0} role="region" aria-labelledby="candidate-heading">
                <table className="w-full min-w-[1120px] text-left text-small text-ink">
                    <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted [&_th]:px-4 [&_th]:py-3">
                        <tr>
                            <th scope="col">No. Nota / Pesanan</th>
                            <th scope="col">Tgl Realisasi</th>
                            <th scope="col">Tgl PO</th>
                            <th scope="col">Ref. PO RS</th>
                            <th scope="col">Status Kelayakan</th>
                            <th scope="col">Alasan Pengecualian</th>
                            <th scope="col" className="text-right">Nominal</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line [&_td]:px-4 [&_td]:py-3">
                        {!selection.orders.length && (
                            <tr><td colSpan={8} className="text-center text-muted">Tidak ada pesanan untuk RS dan periode realisasi ini.</td></tr>
                        )}
                        {selection.orders.map((order) => (
                            <tr key={order.id} className="align-top hover:bg-canvas">
                                <th scope="row" className="px-4 py-3 font-mono text-xs">
                                    {order.nota_number || order.order_number}
                                    {order.nota_number && <p className="mt-1 font-normal text-muted">{order.order_number}</p>}
                                    {order.nota_category && (
                                        <div className="mt-1 font-sans">
                                            <Badge variant="info">{order.nota_category}</Badge>
                                        </div>
                                    )}
                                </th>
                                <td className="whitespace-nowrap tabular-nums">{order.realization_date ? formatCompactDate(order.realization_date) : (
                                    <span className="text-muted">{order.status === 'delivered' ? 'Acuan jadwal lama' : 'Jadwal'} {formatCompactDate(order.scheduled_delivery_date)}</span>
                                )}</td>
                                <td className="whitespace-nowrap tabular-nums">{formatCompactDate(order.order_date)}</td>
                                <td className="whitespace-nowrap">{order.external_po_number || '-'}</td>
                                <td><Badge variant={categoryVariants[order.category]}>{order.category_label}</Badge></td>
                                <td className="min-w-52 max-w-xs break-words">
                                    {order.reason}
                                    {order.has_review_flag && <p className="mt-1 font-semibold text-warning-text">Tinjau selisih jumlah atau harga.</p>}
                                </td>
                                <td className="whitespace-nowrap text-right font-semibold tabular-nums">{formatRupiah(order.total_sell_amount)}</td>
                                <td className="text-xs">
                                    <div className="flex gap-3 whitespace-nowrap font-semibold text-primary">
                                        <AppLink href={buildSupplyOrderFromInvoiceListHref(order.order_url, filters)} routeName="supply-orders.show" className="inline-flex min-h-8 items-center hover:underline focus-visible:ring-2 focus-visible:ring-primary">Lihat Pesanan</AppLink>
                                        {order.intake_url && <AppLink href={order.intake_url} routeName="order-intakes.review" className="inline-flex min-h-8 items-center hover:underline focus-visible:ring-2 focus-visible:ring-primary">Lihat Sumber PO</AppLink>}
                                    </div>
                                    {order.status === 'delivered' && (order.category === 'eligible' || order.category === 'disputed' || (order.category === 'already_billed' && order.invoice_status === 'draft')) && (
                                        <DisputeForm key={order.billing_dispute_reason ? 'disputed' : 'clear'} order={order} />
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}

export default function MonthlyInvoicesIndex({ invoices, customers, defaultPeriod, filters, billingSummary, selection }: Props) {
    const { errors } = usePage().props;
    const [invoiceSearch, setInvoiceSearch] = useState('');
    const listReturnQs = buildInvoiceReturnQuery(filters);
    const invoiceShowHref = (invoiceId: number) =>
        `/monthly-invoices/${invoiceId}${listReturnQs ? `?${listReturnQs}` : ''}`;
    const invoiceNeedle = invoiceSearch.trim().toLowerCase();
    const visibleInvoices = invoiceNeedle
        ? invoices.filter((inv) =>
              [inv.invoice_number, inv.customer_name, inv.billing_period, getInvoicePeriodLabel(inv)].some((v) =>
                  v?.toLowerCase().includes(invoiceNeedle),
              ),
          )
        : invoices;

    const awaitingCount = billingSummary.awaiting_verification_count ?? 0;
    const awaitingTotal = billingSummary.awaiting_verification_total ?? 0;
    const mismatchCount = billingSummary.payment_mismatch_count ?? 0;

    const metrics = [
        { label: 'Piutang Aktif', total: billingSummary.receivable_total, count: `${billingSummary.receivable_count} invoice`, color: 'text-primary' },
        { label: 'Lewat Jatuh Tempo', total: billingSummary.overdue_total, count: `${billingSummary.overdue_count} invoice`, color: 'text-danger-text' },
        {
            label: 'Menunggu Verifikasi Bukti',
            total: awaitingTotal,
            count: mismatchCount > 0 ? `${awaitingCount} bukti · ${mismatchCount} selisih bayar` : `${awaitingCount} invoice belum lunas`,
            color: 'text-warning-text',
        },
        { label: 'Draf', total: billingSummary.draft_total, count: `${billingSummary.draft_count} invoice`, color: 'text-ink' },
        { label: 'Lunas', total: billingSummary.paid_total, count: `${billingSummary.paid_count} invoice`, color: 'text-success-text' },
    ];

    return (
        <ErpLayout title="Invoice dan Pembayaran">
            <PageHeader
                title="Invoice dan Pembayaran"
                subtitle="Periksa kelayakan nota per RS dan bulan realisasi sebelum menyiapkan draf, lalu pantau piutang, verifikasi bukti transfer, dan pelunasan."
                actions={
                    <Button variant="outline" href={`/admin/dashboard?period=${encodeURIComponent(selection.billing_period)}`} routeName="admin.dashboard">
                        <span>Kembali ke Beranda</span>
                        <Icon name="arrow-right" className="h-4 w-4" />
                    </Button>
                }
            />
            {/* Header Rumah Sakit + Ringkasan Piutang */}
            <section
                aria-label="Filter Rumah Sakit dan ringkasan tagihan bulanan"
                className="mb-3 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 sm:flex-row sm:items-center sm:justify-between print:hidden"
            >
                <div className="min-w-0 flex-1">
                    <label htmlFor="invoice-top-hospital-filter" className="block text-xs font-medium text-muted">
                        Rumah sakit
                    </label>
                    <select
                        id="invoice-top-hospital-filter"
                        value={filters.customer_id}
                        onChange={(event) => {
                            router.get(
                                '/monthly-invoices',
                                {
                                    ...filters,
                                    customer_id: event.target.value,
                                    billing_period: filters.billing_period || defaultPeriod,
                                    status: filters.status,
                                },
                                { preserveScroll: true },
                            );
                        }}
                        className="mt-1 block w-full max-w-md rounded-xl border border-outline bg-canvas/60 px-3.5 py-2 text-sm font-bold text-ink focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/30"
                    >
                        <option value="">Semua Rumah Sakit</option>
                        {customers.map((rs) => (
                            <option key={rs.id} value={String(rs.id)}>
                                {rs.city ? `${rs.name} (${rs.city})` : rs.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="shrink-0 text-left sm:text-right">
                    <p className="text-xs font-medium text-muted">
                        {`Siap ditagih (${selection.period_label || formatPeriodMonth(selection.billing_period)}): ${selection.eligible_count} nota`}
                    </p>
                    <p className="mt-0.5 text-xl font-bold text-primary tabular-nums">
                        {formatRupiah(selection.eligible_total)}
                    </p>
                </div>
            </section>

            <NotaInvoiceTabs
                active="invoice"
                customerId={filters.customer_id}
                billingPeriod={filters.billing_period}
            />
            <div className="space-y-5">
                <ErrorSummary errors={errors} />
                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {metrics.map(({ label, total, count, color }) => (
                        <Card key={label} padding={false} className="p-4">
                            <dt className="text-xs font-semibold uppercase tracking-wider text-muted">{label}</dt>
                            <dd className={`mt-2 break-words text-lg font-bold tabular-nums ${color}`}>{formatRupiah(total)}</dd>
                            <dd className="mt-1 text-xs text-muted">{count}</dd>
                        </Card>
                    ))}
                </dl>

                <NotaSelection
                    key={`${selection.customer_id}-${selection.period_start}-${selection.period_end}`}
                    customers={customers} defaultPeriod={defaultPeriod} filters={filters} selection={selection}
                />

                <Card padding={false} className="overflow-hidden">
                    <div className="space-y-3 border-b border-line p-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 id="invoice-list" className="text-h3 text-ink">{`Daftar Invoice (${visibleInvoices.length})`}</h2>
                            <div className="w-full sm:w-72">
                                <TextInput
                                    type="search"
                                    aria-label="Cari nomor invoice, rumah sakit, atau periode"
                                    placeholder="Cari no. invoice, RS, atau periode"
                                    value={invoiceSearch}
                                    onChange={(event) => setInvoiceSearch(event.target.value)}
                                    className="h-9 rounded-[20px] px-3.5 py-0 text-xs leading-normal"
                                />
                            </div>
                        </div>
                        <nav aria-label="Filter status invoice" className="flex flex-wrap gap-2">
                            {statuses.map((status) => {
                                const tabParams = new URLSearchParams();
                                if (filters.customer_id) tabParams.set('customer_id', filters.customer_id);
                                if (filters.billing_period) tabParams.set('billing_period', filters.billing_period);
                                if (filters.is_custom_period && filters.period_start && filters.period_end) {
                                    tabParams.set('period_start', filters.period_start);
                                    tabParams.set('period_end', filters.period_end);
                                }
                                if (status) tabParams.set('status', status);
                                const tabQs = tabParams.toString();
                                return (
                                    <AppLink
                                        key={status}
                                        href={tabQs ? `/monthly-invoices?${tabQs}` : '/monthly-invoices'}
                                        routeName="monthly-invoices.index"
                                        preserveScroll
                                        aria-current={filters.status === status ? 'page' : undefined}
                                        className={`inline-flex min-h-8 items-center rounded-full border focus-visible:ring-2 focus-visible:ring-primary px-3.5 py-1.5 text-xs font-semibold transition-colors duration-150 ${filters.status === status
                                            ? 'border-primary bg-primary-soft text-primary-dark' : 'border-outline bg-white text-ink hover:bg-[#F5F7FA]'}`}
                                    >
                                        {statusFilterLabel(status)}
                                    </AppLink>
                                );
                            })}
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    setInvoiceSearch('');
                                    if (filters.status) {
                                        router.get('/monthly-invoices', {
                                            ...filters,
                                            status: '',
                                        }, { preserveScroll: true });
                                    }
                                }}
                            >
                                Atur Ulang
                            </Button>
                        </nav>
                    </div>

                    {/* Mobile stacked invoice cards */}
                    <div className="divide-y divide-line md:hidden">
                        {!visibleInvoices.length ? (
                            <p className="px-4 py-6 text-center text-xs text-muted">Tidak ada invoice yang sesuai filter.</p>
                        ) : (
                            visibleInvoices.map((inv) => {
                                const guidance = getAdminInvoiceGuidance(inv);
                                return (
                                    <div key={inv.id} className="space-y-2.5 p-4 text-xs">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="font-mono font-bold text-ink">{inv.invoice_number}</p>
                                                <p className="font-semibold text-ink">{inv.customer_name}</p>
                                                <p className="text-muted tabular-nums">
                                                    {`${getInvoicePeriodLabel(inv)} · ${inv.nota_count} nota · ${inv.status === 'draft' ? 'Est. jatuh tempo ' : 'Jatuh tempo '}${formatCompactDate(inv.due_date)}`}
                                                </p>
                                            </div>
                                            <p className="shrink-0 text-sm font-bold text-primary tabular-nums">{formatRupiah(inv.total_amount)}</p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Badge variant={getMonthlyInvoiceStatus(inv.status).variant}>{getMonthlyInvoiceStatus(inv.status).label}</Badge>
                                            {inv.is_overdue && <Badge variant="danger">{`Lewat ${inv.overdue_days} hari`}</Badge>}
                                            {inv.awaiting_payment_verification && <Badge variant="warning">Menunggu Verifikasi Bukti</Badge>}
                                            {inv.has_payment_mismatch && <Badge variant="danger">Selisih Pembayaran</Badge>}
                                        </div>
                                        {inv.has_payment_mismatch && inv.payment_check_note && (
                                            <p className="rounded-lg border border-warning-border bg-warning-bg px-2.5 py-1.5 text-[11px] text-warning-text">
                                                {inv.payment_check_note}
                                            </p>
                                        )}
                                        <p className="text-muted">{guidance.hint}</p>
                                        <div className="flex flex-wrap gap-2 pt-1">
                                            <Button size="sm" variant={inv.status === 'paid' ? 'outline' : 'primary'} href={invoiceShowHref(inv.id)} routeName="monthly-invoices.show">
                                                {guidance.actionLabel}
                                            </Button>
                                            <a
                                                href={`/monthly-invoices/${inv.id}/print`}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex min-h-8 items-center rounded-lg border border-primary/30 bg-primary/5 px-3 py-1.5 text-xs font-medium text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-primary"
                                            >
                                                Ttd &amp; Cetak
                                            </a>
                                            <a
                                                href={`/monthly-invoices/${inv.id}/pdf`}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex min-h-8 items-center rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary"
                                            >
                                                Unduh PDF
                                            </a>
                                            <a
                                                href={`/monthly-invoices/${inv.id}/xlsx`}
                                                className="inline-flex min-h-8 items-center rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary"
                                            >
                                                Unduh XLSX
                                            </a>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>

                    {/* Desktop table */}
                    <div className="table-region hidden max-h-[65vh] overflow-x-auto md:block" tabIndex={0} role="region" aria-labelledby="invoice-list">
                        <table className="w-full min-w-[1140px] text-left text-small text-ink">
                            <thead className="sticky top-0 z-10 bg-white text-xs text-muted [&_th]:px-4 [&_th]:py-3">
                                <tr>
                                    <th scope="col">No. Invoice</th>
                                    <th scope="col">Rumah Sakit</th>
                                    <th scope="col">Periode</th>
                                    <th scope="col">Termin / Jatuh Tempo</th>
                                    <th scope="col" className="text-right">Jumlah Nota</th>
                                    <th scope="col" className="text-right">Koreksi</th>
                                    <th scope="col" className="text-right">Total Tagihan</th>
                                    <th scope="col">Status &amp; Langkah Berikutnya</th>
                                    <th scope="col">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line [&_td]:px-4 [&_td]:py-3">
                                {!visibleInvoices.length && (
                                    <tr><td colSpan={9} className="text-center text-muted">Tidak ada invoice yang sesuai filter.</td></tr>
                                )}
                                {visibleInvoices.map((inv) => {
                                    const guidance = getAdminInvoiceGuidance(inv);
                                    return (
                                        <tr key={inv.id} className="align-top hover:bg-canvas">
                                            <th scope="row" className="px-4 py-3 font-mono text-xs">{inv.invoice_number}</th>
                                            <td className="font-semibold">{inv.customer_name}</td>
                                            <td className="tabular-nums">{getInvoicePeriodLabel(inv)}</td>
                                            <td className="space-y-1 whitespace-nowrap tabular-nums">
                                                <p className="text-xs text-muted">{`${inv.payment_term_days} hari sejak terbit`}</p>
                                                <p>{inv.status === 'draft' && 'Estimasi '}{formatCompactDate(inv.due_date)}</p>
                                                {inv.is_overdue && <Badge variant="danger">{`Lewat ${inv.overdue_days} hari`}</Badge>}
                                            </td>
                                            <td className="whitespace-nowrap text-right tabular-nums">{`${inv.nota_count} nota`}</td>
                                            <td className="whitespace-nowrap text-right tabular-nums">{inv.adjustment_amount !== 0 ? formatRupiah(inv.adjustment_amount) : '-'}</td>
                                            <td className="whitespace-nowrap text-right font-bold tabular-nums">{formatRupiah(inv.total_amount)}</td>
                                            <td className="min-w-56 max-w-xs space-y-1.5">
                                                <div className="flex flex-wrap gap-1">
                                                    <Badge variant={getMonthlyInvoiceStatus(inv.status).variant}>{getMonthlyInvoiceStatus(inv.status).label}</Badge>
                                                    {inv.awaiting_payment_verification && <Badge variant="warning">Menunggu Verifikasi Bukti</Badge>}
                                                    {inv.has_payment_mismatch && <Badge variant="danger">Selisih Pembayaran</Badge>}
                                                </div>
                                                <p className="text-xs text-muted">{guidance.hint}</p>
                                                {inv.has_payment_mismatch && inv.payment_check_note && (
                                                    <p className="text-xs font-medium text-warning-text">{inv.payment_check_note}</p>
                                                )}
                                            </td>
                                            <td>
                                                <div className="flex gap-2 whitespace-nowrap">
                                                    <Button variant={inv.status === 'paid' ? 'outline' : 'primary'} size="sm" href={invoiceShowHref(inv.id)} routeName="monthly-invoices.show">
                                                        {guidance.actionLabel}
                                                    </Button>
                                                    <a href={`/monthly-invoices/${inv.id}/print`} target="_blank" rel="noreferrer"
                                                        className="inline-flex min-h-8 items-center rounded-lg border border-primary/30 bg-primary/5 px-3.5 py-1.5 text-xs font-medium text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-primary">
                                                        Ttd &amp; Cetak
                                                    </a>
                                                    <a href={`/monthly-invoices/${inv.id}/pdf`} target="_blank" rel="noreferrer"
                                                        className="inline-flex min-h-8 items-center rounded-lg border border-outline bg-white px-3.5 py-1.5 text-xs font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary">
                                                        Unduh PDF
                                                    </a>
                                                    <a href={`/monthly-invoices/${inv.id}/xlsx`}
                                                        className="inline-flex min-h-8 items-center rounded-lg border border-outline bg-white px-3.5 py-1.5 text-xs font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary">
                                                        Unduh XLSX
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>
        </ErpLayout>
    );
}
