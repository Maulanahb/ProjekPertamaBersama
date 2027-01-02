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
                subtitle="Silakan unduh invoice untuk mencocokkan tagihan dengan nota pengiriman rumah sakit Anda."
            />

            <Card className="mb-5">
                <h2 className="font-semibold text-ink">Panduan Pembayaran &amp; Konfirmasi</h2>
                <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm text-ink">
                    <li>Unduh PDF invoice dan cocokkan tagihannya dengan Nota Kirim rumah sakit Anda.</li>
                    <li>
                        {`Bayar sesuai termin (TOP) dan tanggal jatuh tempo di invoice. Gunakan rekening resmi ${company} yang tercantum pada invoice atau kontrak. Cantumkan nomor invoice pada berita transfer.`}
                    </li>
                    <li>
                        {`Kirim bukti transfer ke tim keuangan ${company}`}
                        {contact ? (
                            <> melalui <strong className="break-words">{contact}</strong>{paymentGuide?.hours_label ? ` (${paymentGuide.hours_label})` : ''}</>
                        ) : (
                            ' melalui kanal kontak resmi yang tercantum pada dokumen invoice/kontrak'
                        )}.
                        Setelah pembayaran diverifikasi, status invoice akan diperbarui menjadi Lunas.
                    </li>
                </ol>
            </Card>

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
                <div className="table-region max-h-[70vh] overflow-x-auto" tabIndex={0} role="region" aria-labelledby="published-invoices">
                    <table className="w-full min-w-[900px] text-left text-sm text-ink">
                        <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted [&_th]:px-4 [&_th]:py-3">
                            <tr>
                                <th scope="col">No. Invoice</th>
                                <th scope="col">Periode</th>
                                <th scope="col">Termin &amp; Jatuh Tempo</th>
                                <th scope="col" className="text-right">Jumlah Nota</th>
                                <th scope="col" className="text-right">Total Tagihan</th>
                                <th scope="col">Status</th>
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
                                    <tr key={inv.id} className="hover:bg-canvas">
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
                                        <td>
                                            <Badge variant={meta.variant}>{meta.label}</Badge>
                                            {inv.status === 'paid' && inv.paid_date && (
                                                <p className="mt-1 text-xs tabular-nums text-muted">{`Dibayar ${formatCompactDate(inv.paid_date)}`}</p>
                                            )}
                                        </td>
                                        <td className="text-right">
                                            <a
                                                href={`/monthly-invoices/${inv.id}/pdf`}
                                                target="_blank"
                                                rel="noreferrer"
                                                aria-label={`Unduh PDF invoice ${inv.invoice_number}`}
                                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-2 whitespace-nowrap rounded-btn border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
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
        </ErpLayout>
    );
}
