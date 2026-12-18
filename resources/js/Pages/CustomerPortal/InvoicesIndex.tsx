import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { MonthlyInvoiceRow } from '@/types/ptmas';

interface Props {
    customerName: string;
    invoices: MonthlyInvoiceRow[];
}

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function CustomerPortalInvoicesIndex({ customerName, invoices }: Props) {
    return (
        <ErpLayout title="Invoice Bulanan">
            <PageHeader
                eyebrow={`Portal ${customerName}`}
                title="Arsip Invoice Rekap Bulanan"
                subtitle="Rekap otomatis seluruh Nota pengiriman per periode tanpa selisih dan siap untuk proses tukar faktur."
            />

            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <table className="w-full min-w-[660px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">No. Invoice</th>
                            <th className="px-4 py-3">Periode</th>
                            <th className="px-4 py-3">Jatuh Tempo</th>
                            <th className="px-4 py-3 text-right">Jumlah Nota</th>
                            <th className="px-4 py-3 text-right">Total Tagihan</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Unduh</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {invoices.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="px-4 py-8 text-center text-sm text-muted">
                                    Belum ada invoice bulanan yang diterbitkan.
                                </td>
                            </tr>
                        ) : (
                            invoices.map((inv) => (
                                <tr key={inv.id} className="hover:bg-slate-50/70">
                                    <td className="px-4 py-3 font-mono text-xs font-bold text-ink">{inv.invoice_number}</td>
                                    <td className="px-4 py-3 font-mono text-xs">{inv.billing_period}</td>
                                    <td className="px-4 py-3 text-xs tabular-nums">{inv.due_date}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{inv.nota_count} Nota</td>
                                    <td className="px-4 py-3 text-right font-mono font-semibold text-blue-700 tabular-nums">
                                        {formatRupiah(inv.total_amount)}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge variant={inv.status === 'paid' ? 'success' : 'warning'}>
                                            {inv.status === 'paid' ? 'Lunas' : 'Menunggu Pembayaran'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <a
                                            href={`/monthly-invoices/${inv.id}/pdf`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"
                                        >
                                            <Icon name="printer" className="h-3.5 w-3.5" />
                                            Invoice PDF
                                        </a>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </ErpLayout>
    );
}
