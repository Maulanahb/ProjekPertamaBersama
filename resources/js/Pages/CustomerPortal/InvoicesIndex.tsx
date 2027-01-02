import { useState } from 'react';
import { DateInput, MonthInput } from '@/Components/Forms/FormInputs';
import Button from '@/Components/Ui/Button';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getMonthlyInvoiceStatus } from '@/lib/statuses';
import { formatCompactDate, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { MonthlyInvoiceRow } from '@/types/ptmas';

interface Props {
    customerName: string;
    invoices: MonthlyInvoiceRow[];
    paymentGuide?: {
        company_name: string;
        phone_display: string | null;
        email: string | null;
        hours_label: string | null;
    };
}

function getPortalNextStep(inv: MonthlyInvoiceRow, company: string): string {
    if (inv.status === 'paid') {
        return inv.paid_date
            ? `Pembayaran telah diverifikasi lunas pada ${formatCompactDate(inv.paid_date)}.`
            : 'Pembayaran telah diverifikasi lunas.';
    }
    if (inv.has_payment_mismatch) {
        return `Terdapat selisih nominal pembayaran. Konfirmasi ulang dengan tim keuangan ${company}.`;
    }
    if (inv.awaiting_payment_verification) {
        return `Bukti transfer diterima dan sedang menunggu verifikasi dana oleh ${company} (belum lunas otomatis).`;
    }
    if (inv.is_overdue) {
        return `Tagihan melewati jatuh tempo. Segera selesaikan pembayaran dan kirim bukti transfer ke ${company}.`;
    }
    return `Unduh PDF, cocokkan dengan Nota Kirim, lalu transfer sesuai termin dan kirim bukti ke ${company}.`;
}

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

function getInvoiceRange(inv: MonthlyInvoiceRow): { start: string; end: string } | null {
    if (inv.period_start && inv.period_end) {
        return { start: inv.period_start, end: inv.period_end };
    }
    return getMonthBounds(inv.billing_period);
}

function matchesMonthFilter(inv: MonthlyInvoiceRow, month: string): boolean {
    if (!month) return true;
    if (inv.billing_period === month) return true;
    const monthBounds = getMonthBounds(month);
    if (!monthBounds || !inv.period_start || !inv.period_end) return false;
    return inv.period_start <= monthBounds.end && inv.period_end >= monthBounds.start;
}

function matchesDateRangeFilter(inv: MonthlyInvoiceRow, rangeStart: string, rangeEnd: string): boolean {
    if (!rangeStart && !rangeEnd) return true;
    const invoiceRange = getInvoiceRange(inv);
    if (!invoiceRange) return false;
    if (rangeStart && invoiceRange.end < rangeStart) return false;
    if (rangeEnd && invoiceRange.start > rangeEnd) return false;
    return true;
}

export default function CustomerPortalInvoicesIndex({ customerName, invoices, paymentGuide }: Props) {
    const [month, setMonth] = useState('');
    const [dateStart, setDateStart] = useState('');
    const [dateEnd, setDateEnd] = useState('');
    const hasFilter = Boolean(month || dateStart || dateEnd);
    const published = invoices.filter(
        (inv) =>
            ['issued', 'sent', 'paid'].includes(inv.status) &&
            matchesMonthFilter(inv, month) &&
            matchesDateRangeFilter(inv, dateStart, dateEnd),
    );
    const company = paymentGuide?.company_name || 'PT MAS Supply';
    const contact = [paymentGuide?.phone_display, paymentGuide?.email].filter(Boolean).join(' atau ');

    const unpaid = published.filter((inv) => inv.status !== 'paid');
    const unpaidTotal = unpaid.reduce((sum, inv) => sum + inv.total_amount, 0);
    const overdue = unpaid.filter((inv) => inv.is_overdue);
    const awaiting = unpaid.filter((inv) => inv.awaiting_payment_verification);
    const paid = published.filter((inv) => inv.status === 'paid');
    const paidTotal = paid.reduce((sum, inv) => sum + (inv.paid_amount ?? inv.total_amount), 0);

    function resetFilters() {
        setMonth('');
        setDateStart('');
        setDateEnd('');
    }

    return (
        <ErpLayout title="Invoice Bulanan">
            <PageHeader
                eyebrow={`Portal ${customerName}`}
                title="Invoice Bulanan"
                subtitle="Unduh invoice resmi, pantau status jatuh tempo maupun verifikasi bukti transfer, dan cocokkan tagihan dengan nota pengiriman rumah sakit Anda."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/orders"
                            routeName="portal.orders.index"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="file" className="h-3.5 w-3.5 text-muted" />
                            <span>Riwayat &amp; Nota</span>
                        </AppLink>
                    </div>
                }
            />

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <label htmlFor="billing-period">Bulan tagihan</label>
                <MonthInput id="billing-period" value={month} onChange={setMonth} />
                <Button variant="outline" onClick={() => setMonth('')}>Semua bulan</Button>
            </div>
            <dl className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Card padding={false} className="p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Belum Lunas</dt>
                    <dd className="mt-1.5 break-words text-lg font-bold text-primary tabular-nums">{formatRupiah(unpaidTotal)}</dd>
                    <dd className="mt-0.5 text-xs text-muted">{`${unpaid.length} invoice aktif`}</dd>
                </Card>
                <Card padding={false} className="p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Lewat Jatuh Tempo</dt>
                    <dd className="mt-1.5 text-lg font-bold text-danger-text tabular-nums">{overdue.length}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Perlu penyelesaian pembayaran</dd>
                </Card>
                <Card padding={false} className="p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Menunggu Verifikasi Bukti</dt>
                    <dd className="mt-1.5 text-lg font-bold text-warning-text tabular-nums">{awaiting.length}</dd>
                    <dd className="mt-0.5 text-xs text-muted">Belum lunas sebelum dana cocok</dd>
                </Card>
                <Card padding={false} className="p-4">
                    <dt className="text-xs font-semibold uppercase tracking-wider text-muted">Lunas</dt>
                    <dd className="mt-1.5 break-words text-lg font-bold text-success-text tabular-nums">{formatRupiah(paidTotal)}</dd>
                    <dd className="mt-0.5 text-xs text-muted">{`${paid.length} invoice selesai`}</dd>
                </Card>
            </dl>

            <Card padding={false} className="overflow-hidden">
                <h2 id="published-invoices" className="border-b border-line px-5 py-4 font-semibold text-ink">
                    {`Daftar Invoice (${published.length})`}
                </h2>
                <search>
                    <div className="flex flex-wrap items-end gap-3 border-b border-line px-5 py-3">
                        <div className="space-y-1">
                            <label htmlFor="billing-period" className="block text-xs font-medium text-muted">Bulan tagihan</label>
                            <MonthInput id="billing-period" value={month} onChange={setMonth} />
                        </div>
                        <div className="w-40 space-y-1">
                            <label htmlFor="period-start-filter" className="block text-xs font-medium text-muted">Dari tanggal</label>
                            <DateInput
                                id="period-start-filter"
                                value={dateStart}
                                max={dateEnd || undefined}
                                onChange={setDateStart}
                                className="min-h-[42px] py-2 text-body"
                            />
                        </div>
                        <div className="w-40 space-y-1">
                            <label htmlFor="period-end-filter" className="block text-xs font-medium text-muted">Sampai tanggal</label>
                            <DateInput
                                id="period-end-filter"
                                value={dateEnd}
                                min={dateStart || undefined}
                                onChange={setDateEnd}
                                className="min-h-[42px] py-2 text-body"
                            />
                        </div>
                        <Button variant="outline" className="min-h-[42px]" onClick={resetFilters}>Atur Ulang</Button>
                    </div>
                </search>

                {/* Mobile cards */}
                <div className="divide-y divide-line md:hidden">
                    {published.length === 0 ? (
                        <div className="px-4 py-8 text-center text-sm text-muted">
                            <p className="font-medium text-ink">Belum ada invoice bulanan yang diterbitkan.</p>
                            <p className="mt-1 text-xs text-muted">
                                Invoice diterbitkan oleh {company} setelah nota pengiriman terealisasi direkap pada akhir periode.{' '}
                                <AppLink href="/portal/orders" routeName="portal.orders.index" className="font-semibold text-primary underline">
                                    Lihat Semua Pesanan
                                </AppLink>
                            </p>
                        </div>
                    ) : (
                        published.map((inv) => {
                            const meta = getMonthlyInvoiceStatus(inv.status);
                            return (
                                <div key={inv.id} className="space-y-2.5 p-4 text-xs">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-mono font-bold text-ink">{inv.invoice_number}</p>
                                            <p className="text-muted tabular-nums">
                                                {`${formatPeriodMonth(inv.billing_period)} · ${inv.nota_count} nota · TOP ${inv.payment_term_days} hari`}
                                            </p>
                                            <p className="text-muted tabular-nums">{`Jatuh tempo ${formatCompactDate(inv.due_date)}`}</p>
                                        </div>
                                        <div className="shrink-0 text-right tabular-nums">
                                            <p className="text-sm font-bold text-ink">{formatRupiah(inv.total_amount)}</p>
                                            {inv.adjustment_amount !== 0 && (
                                                <p className="text-xs text-muted">{`Koreksi ${formatRupiah(inv.adjustment_amount)}`}</p>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        <Badge variant={meta.variant}>{meta.label}</Badge>
                                        {inv.is_overdue && <Badge variant="danger">{`Lewat ${inv.overdue_days} hari`}</Badge>}
                                        {inv.awaiting_payment_verification && <Badge variant="warning">Menunggu Verifikasi Bukti</Badge>}
                                        {inv.has_payment_mismatch && <Badge variant="danger">Selisih Pembayaran</Badge>}
                                    </div>
                                    {inv.has_payment_mismatch && inv.payment_check_note && (
                                        <p className="rounded-lg border border-amber-200 bg-amber-50/60 px-2.5 py-1.5 text-xs text-warning-text">
                                            {inv.payment_check_note}
                                        </p>
                                    )}
                                    <p className="text-muted">{getPortalNextStep(inv, company)}</p>
                                    <div className="pt-1">
                                        <a
                                            href={`/monthly-invoices/${inv.id}/pdf`}
                                            target="_blank"
                                            rel="noreferrer"
                                            aria-label={`Unduh PDF invoice ${inv.invoice_number}`}
                                            className="inline-flex min-h-9 items-center gap-2 whitespace-nowrap rounded-full border border-outline bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                                        >
                                            <Icon name="printer" className="h-4 w-4" />
                                            Unduh PDF
                                        </a>
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>

                {/* Desktop table */}
                <div className="table-region hidden max-h-[70vh] overflow-x-auto md:block" tabIndex={0} role="region" aria-labelledby="published-invoices">
                    <table className="w-full min-w-[980px] text-left text-sm text-ink">
                        <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted [&_th]:px-4 [&_th]:py-3">
                            <tr>
                                <th scope="col">No. Invoice</th>
                                <th scope="col">Periode</th>
                                <th scope="col">Termin &amp; Jatuh Tempo</th>
                                <th scope="col" className="text-right">Jumlah Nota</th>
                                <th scope="col" className="text-right">Total Tagihan</th>
                                <th scope="col">Status &amp; Langkah Berikutnya</th>
                                <th scope="col" className="text-right">Dokumen</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line [&_td]:px-4 [&_td]:py-4">
                            {published.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="py-8 text-center text-muted">
                                        <p className="font-medium text-ink">{hasFilter ? 'Tidak ada invoice untuk periode ini.' : 'Belum ada invoice bulanan yang diterbitkan.'}</p>
                                        <p className="mt-1 text-xs text-muted">
                                            Invoice diterbitkan oleh {company} setelah nota pengiriman terealisasi direkap pada akhir periode.{' '}
                                            <AppLink href="/portal/orders" routeName="portal.orders.index" className="font-semibold text-primary underline">
                                                Lihat Semua Pesanan
                                            </AppLink>
                                        </p>
                                    </td>
                                </tr>
                            )}
                            {published.map((inv) => {
                                const meta = getMonthlyInvoiceStatus(inv.status);
                                return (
                                    <tr key={inv.id} className="align-top hover:bg-canvas">
                                        <th scope="row" className="px-4 py-4 font-mono text-xs">{inv.invoice_number}</th>
                                        <td className="whitespace-nowrap tabular-nums">{inv.period_label || formatPeriodMonth(inv.billing_period)}</td>
                                        <td className="whitespace-nowrap space-y-1 tabular-nums">
                                            <p className="text-xs text-muted">{`TOP ${inv.payment_term_days} hari`}</p>
                                            <p>{formatCompactDate(inv.due_date)}</p>
                                            {inv.is_overdue && <Badge variant="danger">{`Lewat ${inv.overdue_days} hari`}</Badge>}
                                        </td>
                                        <td className="whitespace-nowrap text-right tabular-nums">{`${inv.nota_count} nota`}</td>
                                        <td className="whitespace-nowrap text-right tabular-nums">
                                            <strong>{formatRupiah(inv.total_amount)}</strong>
                                            {inv.adjustment_amount !== 0 && (
                                                <p className="mt-1 text-xs text-muted">{`Termasuk koreksi ${formatRupiah(inv.adjustment_amount)}`}</p>
                                            )}
                                        </td>
                                        <td className="min-w-60 max-w-sm space-y-1.5">
                                            <div className="flex flex-wrap gap-1">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                                {inv.awaiting_payment_verification && <Badge variant="warning">Menunggu Verifikasi Bukti</Badge>}
                                                {inv.has_payment_mismatch && <Badge variant="danger">Selisih Pembayaran</Badge>}
                                            </div>
                                            {inv.has_payment_mismatch && inv.payment_check_note && (
                                                <p className="text-xs font-medium text-warning-text">{inv.payment_check_note}</p>
                                            )}
                                            <p className="text-xs text-muted">{getPortalNextStep(inv, company)}</p>
                                        </td>
                                        <td className="text-right">
                                            <a
                                                href={`/monthly-invoices/${inv.id}/pdf`}
                                                target="_blank"
                                                rel="noreferrer"
                                                aria-label={`Unduh PDF invoice ${inv.invoice_number}`}
                                                className="inline-flex min-h-8 items-center gap-2 whitespace-nowrap rounded-full border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                                            >
                                                <Icon name="printer" className="h-4 w-4" />
                                                Unduh PDF
                                            </a>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </Card>
            <details className="mt-4 rounded-xl border border-line bg-white px-5 py-3 text-sm">
                <summary className="cursor-pointer font-semibold text-ink">Cara bayar dan konfirmasi</summary>
                <p className="mt-2 leading-relaxed text-muted">
                    Transfer ke rekening resmi {company} pada invoice. Cantumkan nomor invoice, lalu kirim bukti ke {contact || 'tim keuangan PT MAS'}.
                    Status berubah menjadi Lunas setelah verifikasi.
                </p>
            </details>
        </ErpLayout>
    );
}
