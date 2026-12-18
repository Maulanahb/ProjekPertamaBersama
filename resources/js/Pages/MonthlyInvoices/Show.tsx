import { router } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';

interface Props {
    invoice: {
        id: number;
        invoice_number: string;
        customer_name: string;
        customer_city?: string | null;
        customer_address?: string | null;
        billing_period: string;
        issue_date: string;
        due_date: string;
        status: string;
        total_amount: number;
        nota_count: number;
        paid_at?: string | null;
        notes?: string | null;
        pdf_url: string;
        orders: Array<{
            id: number;
            order_number: string;
            nota_number: string | null;
            external_po_number: string | null;
            delivery_date: string;
            items_count: number;
            total_sell_amount: number;
        }>;
    };
}

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function MonthlyInvoiceShow({ invoice }: Props) {
    return (
        <ErpLayout title={`Invoice ${invoice.invoice_number}`}>
            <PageHeader
                eyebrow={`Invoice Rekap Bulanan · Periode ${invoice.billing_period}`}
                title={invoice.invoice_number}
                subtitle={`${invoice.customer_name} · Terbit ${invoice.issue_date} · Jatuh Tempo ${invoice.due_date}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {invoice.status !== 'paid' && (
                            <button
                                type="button"
                                onClick={() => router.post(`/monthly-invoices/${invoice.id}/mark-paid`)}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                            >
                                <Icon name="check" className="h-4 w-4" />
                                Tandai Lunas
                            </button>
                        )}
                        <a
                            href={invoice.pdf_url}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                        >
                            <Icon name="printer" className="h-4 w-4" />
                            Cetak Invoice PDF
                        </a>
                        <AppLink
                            href="/monthly-invoices"
                            routeName="monthly-invoices.index"
                            className="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            Kembali
                        </AppLink>
                    </div>
                }
            />

            <div className="mb-6 grid gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs text-muted">Status Penagihan</p>
                    <div className="mt-1.5">
                        <Badge variant={invoice.status === 'paid' ? 'success' : 'warning'}>
                            {invoice.status === 'paid' ? `Lunas (${invoice.paid_at})` : 'Menunggu Pembayaran'}
                        </Badge>
                    </div>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs text-muted">Jumlah Nota Terekap</p>
                    <p className="mt-1 text-xl font-bold text-ink tabular-nums">{invoice.nota_count} Nota</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs text-muted">Total Invoice</p>
                    <p className="mt-1 text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(invoice.total_amount)}</p>
                </div>
            </div>

            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <div className="border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">Rincian Nota Pengiriman Terekap</h2>
                </div>
                <table className="w-full min-w-[660px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">Tgl Kirim</th>
                            <th className="px-4 py-3">No. Nota PT MAS</th>
                            <th className="px-4 py-3">Ref. PO RS</th>
                            <th className="px-4 py-3 text-right">Baris Item</th>
                            <th className="px-4 py-3 text-right">Nominal Nota</th>
                            <th className="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {invoice.orders.map((o) => (
                            <tr key={o.id} className="hover:bg-slate-50/70">
                                <td className="px-4 py-3 text-xs tabular-nums">{o.delivery_date}</td>
                                <td className="px-4 py-3 font-mono text-xs font-bold text-ink">{o.nota_number || o.order_number}</td>
                                <td className="px-4 py-3 font-mono text-xs text-muted">{o.external_po_number || '-'}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{o.items_count}</td>
                                <td className="px-4 py-3 text-right font-mono text-xs font-semibold tabular-nums">
                                    {formatRupiah(o.total_sell_amount)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <AppLink
                                        href={`/supply-orders/${o.id}`}
                                        routeName="supply-orders.show"
                                        className="text-xs font-semibold text-blue-700 hover:underline"
                                    >
                                        Lihat Order
                                    </AppLink>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </ErpLayout>
    );
}
