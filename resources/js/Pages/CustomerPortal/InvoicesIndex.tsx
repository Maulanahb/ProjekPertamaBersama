import Badge from '@/Components/Ui/Badge';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { MonthlyInvoiceRow } from '@/types/ptmas';

interface Props {
    customerName: string;
    invoices: MonthlyInvoiceRow[];
}

const formatRupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2,
}).format;

export default function CustomerPortalInvoicesIndex({ customerName, invoices }: Props) {
    const published = invoices.filter((inv) => ['issued', 'sent', 'paid'].includes(inv.status));

    return (
        <ErpLayout title="Invoice Bulanan">
            <PageHeader
                eyebrow={`Portal ${customerName}`}
                title="Invoice Bulanan"
                subtitle="Silakan unduh invoice untuk mencocokkan tagihan dengan nota pengiriman rumah sakit Anda."
            />

            <Card padding={false} className="overflow-hidden">
                <h2 id="published-invoices" className="border-b border-line px-5 py-4 font-semibold text-ink">
                    Daftar Invoice ({published.length})
                </h2>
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
                                    <td colSpan={7} className="text-center text-muted">Belum ada invoice bulanan yang diterbitkan.</td>
                                </tr>
                            )}
                            {published.map((inv) => (
                                <tr key={inv.id} className="hover:bg-canvas">
                                    <th scope="row" className="px-4 py-4 font-mono text-xs">{inv.invoice_number}</th>
                                    <td className="tabular-nums">{inv.billing_period}</td>
                                    <td className="space-y-1 tabular-nums">
                                        <p className="text-xs text-muted">TOP {inv.payment_term_days} hari</p>
                                        <p>{inv.due_date}</p>
                                        {inv.is_overdue && <Badge variant="danger">Lewat {inv.overdue_days} hari</Badge>}
                                    </td>
                                    <td className="text-right tabular-nums">{inv.nota_count}</td>
                                    <td className="whitespace-nowrap text-right tabular-nums">
                                        <strong>{formatRupiah(inv.total_amount)}</strong>
                                        {inv.adjustment_amount !== 0 && (
                                            <p className="mt-1 text-xs text-muted">Termasuk koreksi {formatRupiah(inv.adjustment_amount)}</p>
                                        )}
                                    </td>
                                    <td>
                                        <Badge variant={inv.status === 'paid' ? 'success' : 'info'}>{inv.status_label}</Badge>
                                        {inv.status === 'paid' && inv.paid_date && (
                                            <p className="mt-1 text-xs tabular-nums text-muted">Dibayar {inv.paid_date}</p>
                                        )}
                                    </td>
                                    <td className="text-right">
                                        <a
                                            href={`/monthly-invoices/${inv.id}/pdf`}
                                            target="_blank"
                                            rel="noreferrer"
                                            aria-label={`Unduh PDF invoice ${inv.invoice_number}`}
                                            className="inline-flex items-center gap-2 whitespace-nowrap rounded-btn bg-primary px-3 py-2.5 text-xs font-semibold text-white hover:bg-primary-dark"
                                        >
                                            <Icon name="printer" className="h-4 w-4" />
                                            Unduh PDF
                                        </a>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
        </ErpLayout>
    );
}
