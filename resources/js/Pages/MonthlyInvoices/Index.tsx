import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { MonthlyInvoiceRow } from '@/types/ptmas';

interface CustomerBillingSummary {
    id: number;
    name: string;
    city?: string | null;
    payment_term_days: number;
    unbilled_nota_count: number;
    unbilled_total: number;
}

interface Props {
    invoices: MonthlyInvoiceRow[];
    customers: CustomerBillingSummary[];
    defaultPeriod: string;
}

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function MonthlyInvoicesIndex({ invoices, customers, defaultPeriod }: Props) {
    const { errors } = usePage().props;
    const firstWithUnbilled = customers.find((c) => c.unbilled_nota_count > 0) ?? customers[0];

    const form = useForm({
        customer_id: firstWithUnbilled ? String(firstWithUnbilled.id) : '',
        billing_period: defaultPeriod,
        notes: '',
    });

    const handleGenerate = (e: FormEvent) => {
        e.preventDefault();
        form.post('/monthly-invoices/generate');
    };

    return (
        <ErpLayout title="Invoice Bulanan RS">
            <PageHeader
                eyebrow="Otomatisasi Rekonsiliasi Akhir Bulan · PT MAS"
                title="Invoice Rekap Bulanan Rumah Sakit"
                subtitle="Gabungkan seluruh Nota pengiriman harian per RS dalam 1 klik. Setiap Nota terkunci otomatis pada satu Invoice sehingga nol selisih dan nol duplikasi."
            />

            <div className="mb-4">
                <ErrorSummary errors={{ ...errors, ...form.errors }} />
            </div>

            {/* Generator Form + Ringkasan Nota Siap Tagih */}
            <div className="mb-6 grid gap-6 lg:grid-cols-12">
                <form onSubmit={handleGenerate} className="rounded-xl border border-line bg-white p-5 lg:col-span-5 space-y-4">
                    <h2 className="text-sm font-bold text-ink">Terbitkan Invoice Rekap Baru</h2>
                    <div>
                        <label className="mb-1 block text-xs font-semibold text-ink">Rumah Sakit</label>
                        <select
                            value={form.data.customer_id}
                            onChange={(e) => form.setData('customer_id', e.target.value)}
                            className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm"
                            required
                        >
                            {customers.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name} — {c.unbilled_nota_count} Nota siap tagih ({formatRupiah(c.unbilled_total)})
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold text-ink">Periode Bulan (YYYY-MM)</label>
                        <input
                            type="month"
                            value={form.data.billing_period}
                            onChange={(e) => form.setData('billing_period', e.target.value)}
                            className="w-full rounded-lg border border-line px-3 py-2 font-mono text-sm"
                            required
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold text-ink">Catatan Tukar Faktur (Opsional)</label>
                        <input
                            type="text"
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Mis. Lampirkan faktur pajak & surat jalan asli"
                            className="w-full rounded-lg border border-line px-3 py-2 text-sm"
                        />
                    </div>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
                    >
                        <Icon name="file" className="h-4 w-4" />
                        {form.processing ? 'Menggabungkan Nota...' : 'Generate Invoice Rekap (Anti-Duplikat)'}
                    </button>
                </form>

                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-7">
                    <h2 className="mb-3 text-sm font-bold text-ink">Nota Belum Masuk Invoice per Rumah Sakit</h2>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {customers.map((c) => (
                            <div key={c.id} className="rounded-lg border border-line bg-slate-50/70 p-3.5">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="text-sm font-bold text-ink">{c.name}</p>
                                        <p className="text-xs text-muted">{c.city || '-'} · TOP {c.payment_term_days} hari</p>
                                    </div>
                                    <Badge variant={c.unbilled_nota_count > 0 ? 'warning' : 'success'}>
                                        {c.unbilled_nota_count} Nota
                                    </Badge>
                                </div>
                                <p className="mt-2 font-mono text-sm font-bold text-blue-700 tabular-nums">
                                    {formatRupiah(c.unbilled_total)}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* Daftar Invoice */}
            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <div className="border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">Daftar Invoice Bulanan Terbit ({invoices.length})</h2>
                </div>
                <table className="w-full min-w-[740px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th className="px-4 py-3">No. Invoice</th>
                            <th className="px-4 py-3">Rumah Sakit</th>
                            <th className="px-4 py-3">Periode</th>
                            <th className="px-4 py-3">Jatuh Tempo</th>
                            <th className="px-4 py-3 text-right">Nota</th>
                            <th className="px-4 py-3 text-right">Total Tagihan</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {invoices.map((inv) => (
                            <tr key={inv.id} className="hover:bg-slate-50/70">
                                <td className="px-4 py-3 font-mono text-xs font-bold text-ink">{inv.invoice_number}</td>
                                <td className="px-4 py-3 font-semibold text-ink">{inv.customer_name}</td>
                                <td className="px-4 py-3 font-mono text-xs">{inv.billing_period}</td>
                                <td className="px-4 py-3 text-xs tabular-nums">{inv.due_date}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{inv.nota_count}</td>
                                <td className="px-4 py-3 text-right font-mono text-xs font-bold text-blue-700 tabular-nums">
                                    {formatRupiah(inv.total_amount)}
                                </td>
                                <td className="px-4 py-3">
                                    <Badge variant={inv.status === 'paid' ? 'success' : 'warning'}>
                                        {inv.status === 'paid' ? 'Lunas' : 'Terbit'}
                                    </Badge>
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <div className="flex items-center justify-end gap-1.5">
                                        <AppLink
                                            href={`/monthly-invoices/${inv.id}`}
                                            routeName="monthly-invoices.show"
                                            className="rounded-lg border border-line bg-white px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                                        >
                                            Detail
                                        </AppLink>
                                        <a
                                            href={`/monthly-invoices/${inv.id}/pdf`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"
                                        >
                                            <Icon name="printer" className="h-3.5 w-3.5" />
                                            PDF
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </ErpLayout>
    );
}
