import { router, useForm, usePage } from '@inertiajs/react';
import type { ChartConfiguration } from 'chart.js';
import { useMemo, type FormEvent } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';

interface Props {
    period: string;
    summary: {
        total_revenue: number;
        total_cogs: number;
        gross_profit: number;
        gross_margin_pct: number;
        total_expenses: number;
        net_profit: number;
        net_margin_pct: number;
        order_count: number;
        pending_intakes: number;
        unbilled_notas: number;
    };
    revenueByHospital: Array<{
        customer_id: number;
        customer_name: string;
        city: string;
        orders_count: number;
        revenue: number;
        cogs: number;
        margin: number;
        margin_pct: number;
    }>;
    priceComparisonChart: {
        labels: string[];
        sellPrices: number[];
        buyPrices: number[];
    };
    recentPriceLogs: Array<{
        id: number;
        ingredient_name: string;
        unit: string;
        price_type: string;
        old_price: number;
        new_price: number;
        delta: number;
        changed_by: string;
        reason: string;
        recorded_at: string;
    }>;
    expenses: Array<{
        id: number;
        expense_date: string;
        category: string;
        description: string;
        amount: number;
    }>;
    volatileOptions: Array<{
        id: number;
        name: string;
        unit: string;
        standard_price: number;
        selling_price: number;
    }>;
}

const EXPENSE_LABELS: Record<string, string> = {
    manpower: 'Manpower / Tenaga',
    waste: 'Waste / Susut',
    transport: 'Armada / Cold-Chain',
    other: 'Lainnya',
};

function formatRupiah(value: number): string {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function PtMasAdminDashboard({
    period,
    summary,
    revenueByHospital,
    priceComparisonChart,
    recentPriceLogs,
    expenses,
    volatileOptions,
}: Props) {
    const { errors } = usePage().props;
    const priceForm = useForm({
        ingredient_id: volatileOptions[0] ? String(volatileOptions[0].id) : '',
        new_buy_price: volatileOptions[0] ? String(volatileOptions[0].standard_price) : '',
        reason: '',
    });

    const expenseForm = useForm({
        expense_date: new Date().toISOString().slice(0, 10),
        category: 'manpower',
        description: '',
        amount: '',
    });

    const chartConfig = useMemo<ChartConfiguration<'bar'>>(
        () => ({
            type: 'bar',
            data: {
                labels: priceComparisonChart.labels,
                datasets: [
                    {
                        label: 'Harga Kontrak Jual (RS)',
                        data: priceComparisonChart.sellPrices,
                        backgroundColor: 'rgba(29, 78, 216, 0.85)',
                        borderRadius: 6,
                    },
                    {
                        label: 'Harga Beli Pasar (Internal)',
                        data: priceComparisonChart.buyPrices,
                        backgroundColor: 'rgba(14, 165, 233, 0.55)',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                },
                scales: {
                    y: { beginAtZero: true },
                },
            },
        }),
        [priceComparisonChart],
    );

    const submitMarketPrice = (e: FormEvent) => {
        e.preventDefault();
        priceForm.post('/admin/market-prices', {
            preserveScroll: true,
            onSuccess: () => priceForm.setData('reason', ''),
        });
    };

    const submitExpense = (e: FormEvent) => {
        e.preventDefault();
        expenseForm.post('/admin/expenses', {
            preserveScroll: true,
            onSuccess: () => {
                expenseForm.setData('description', '');
                expenseForm.setData('amount', '');
            },
        });
    };

    return (
        <ErpLayout title="Margin & Profit Owner PT MAS">
            <PageHeader
                eyebrow={`Dual-Pricing & Audit Owner · Periode ${period}`}
                title="Dashboard Margin & Laba Bersih PT MAS"
                subtitle="Pantau perbandingan Harga Kontrak RS (terkunci) vs Harga Beli Pasar Harian (fluktuatif), beban operasional (manpower/waste), dan audit perubahan harga."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="month"
                            value={period}
                            onChange={(e) => router.get('/admin/margin', { period: e.target.value })}
                            className="rounded-lg border border-line bg-white px-3 py-1.5 font-mono text-xs text-ink"
                        />
                        <AppLink
                            href="/order-intakes"
                            routeName="order-intakes.index"
                            className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                        >
                            <Icon name="inbox" className="h-4 w-4" />
                            Intake PO ({summary.pending_intakes})
                        </AppLink>
                        <AppLink
                            href="/monthly-invoices"
                            routeName="monthly-invoices.index"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                        >
                            <Icon name="file" className="h-4 w-4" />
                            Rekap Invoice ({summary.unbilled_notas})
                        </AppLink>
                    </div>
                }
            />

            {/* KPI 4 Lapis Finansial */}
            <div className="mb-4">
                <ErrorSummary errors={{ ...errors, ...priceForm.errors, ...expenseForm.errors }} />
            </div>
            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Omzet Kontrak RS</p>
                    <p className="mt-1 text-xl font-bold text-blue-700 tabular-nums">{formatRupiah(summary.total_revenue)}</p>
                    <p className="mt-0.5 text-xs text-muted">{summary.order_count} transaksi pengiriman periode ini</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Modal Beli Pasar (COGS)</p>
                    <p className="mt-1 text-xl font-bold text-ink tabular-nums">{formatRupiah(summary.total_cogs)}</p>
                    <p className="mt-0.5 text-xs text-muted">Gross Margin: {summary.gross_margin_pct}%</p>
                </div>
                <div className="rounded-xl border border-line bg-white p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Manpower, Waste &amp; Kirim</p>
                    <p className="mt-1 text-xl font-bold text-amber-700 tabular-nums">{formatRupiah(summary.total_expenses)}</p>
                    <p className="mt-0.5 text-xs text-muted">{expenses.length} pos beban operasional</p>
                </div>
                <div className="rounded-xl border border-emerald-200 bg-emerald-50/50 p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-emerald-800">Estimasi Laba Bersih</p>
                    <p className="mt-1 text-xl font-bold text-emerald-700 tabular-nums">{formatRupiah(summary.net_profit)}</p>
                    <p className="mt-0.5 text-xs text-emerald-800">Net Margin: {summary.net_margin_pct}%</p>
                </div>
            </div>

            {/* Chart Perbandingan Kontrak vs Pasar + Breakdown per RS */}
            <div className="mb-6 grid gap-6 lg:grid-cols-12">
                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-7">
                    <div className="mb-3 flex items-center justify-between">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Perbandingan Harga Kontrak RS vs Harga Beli Pasar</h2>
                            <p className="text-xs text-muted">Komoditas fluktuatif utama — selisih batang adalah margin per satuan.</p>
                        </div>
                        <Badge variant="info">Dual Pricing</Badge>
                    </div>
                    <div className="h-[260px]">
                        <ChartCanvas config={chartConfig} ariaLabel="Grafik harga kontrak jual dibanding harga beli pasar" />
                    </div>
                </div>

                <div className="rounded-xl border border-line bg-white p-5 lg:col-span-5">
                    <h2 className="mb-3 text-sm font-bold text-ink">Kontribusi Margin per Rumah Sakit</h2>
                    <div className="space-y-2.5">
                        {revenueByHospital.length === 0 ? (
                            <p className="py-8 text-center text-xs text-muted">Belum ada transaksi pada periode {period}.</p>
                        ) : (
                            revenueByHospital.map((rs) => (
                                <div key={rs.customer_id} className="rounded-lg border border-line bg-slate-50/70 p-3">
                                    <div className="flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-bold text-ink">{rs.customer_name}</p>
                                            <p className="text-xs text-muted">{rs.city} · {rs.orders_count} pengiriman</p>
                                        </div>
                                        <Badge variant="success">{rs.margin_pct}%</Badge>
                                    </div>
                                    <div className="mt-2 flex items-center justify-between font-mono text-xs">
                                        <span className="text-muted">Omzet: {formatRupiah(rs.revenue)}</span>
                                        <span className="font-bold text-emerald-700">Margin: {formatRupiah(rs.margin)}</span>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </div>
            </div>

            {/* Panel Aksi Admin/Owner: Update Harga Beli Pasar & Catat Beban Operasional */}
            <div className="mb-6 grid gap-6 lg:grid-cols-2">
                <form onSubmit={submitMarketPrice} className="rounded-xl border border-line bg-white p-5 space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="text-sm font-bold text-ink">Update Harga Beli Pasar Harian (Khusus Admin/Owner)</h2>
                        <Badge variant="warning">Terkunci dari Gudang</Badge>
                    </div>
                    <p className="text-xs text-muted">
                        Setiap perubahan harga beli pasar langsung tercatat pada Audit Log dan tidak mengubah harga kontrak Nota yang sudah terbit.
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Komoditas / Bahan</label>
                            <select
                                value={priceForm.data.ingredient_id}
                                onChange={(e) => {
                                    const id = e.target.value;
                                    const found = volatileOptions.find((v) => String(v.id) === id);
                                    priceForm.setData('ingredient_id', id);
                                    if (found) priceForm.setData('new_buy_price', String(found.standard_price));
                                }}
                                className="w-full rounded-lg border border-line bg-white px-3 py-2 text-xs"
                                required
                            >
                                {volatileOptions.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.unit}) — Beli: {formatRupiah(item.standard_price)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Harga Beli Pasar Baru (Rp)</label>
                            <input
                                type="number"
                                min="0"
                                step="100"
                                value={priceForm.data.new_buy_price}
                                onChange={(e) => priceForm.setData('new_buy_price', e.target.value)}
                                className="w-full rounded-lg border border-line px-3 py-2 font-mono text-xs"
                                required
                            />
                        </div>
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-semibold text-ink">Alasan / Sumber Pasar</label>
                        <input
                            type="text"
                            value={priceForm.data.reason}
                            onChange={(e) => priceForm.setData('reason', e.target.value)}
                            placeholder="Contoh: Harga ayam Pasar Gadang naik pagi ini"
                            className="w-full rounded-lg border border-line px-3 py-2 text-xs"
                        />
                    </div>
                    <button
                        type="submit"
                        disabled={priceForm.processing}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                    >
                        <Icon name="lock" className="h-3.5 w-3.5" />
                        Simpan Harga Beli &amp; Catat Audit
                    </button>
                </form>

                <form onSubmit={submitExpense} className="rounded-xl border border-line bg-white p-5 space-y-3">
                    <h2 className="text-sm font-bold text-ink">Catat Beban Operasional (Manpower / Waste / Armada)</h2>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Tanggal</label>
                            <input
                                type="date"
                                value={expenseForm.data.expense_date}
                                onChange={(e) => expenseForm.setData('expense_date', e.target.value)}
                                className="w-full rounded-lg border border-line px-3 py-2 text-xs"
                                required
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Kategori Beban</label>
                            <select
                                value={expenseForm.data.category}
                                onChange={(e) => expenseForm.setData('category', e.target.value)}
                                className="w-full rounded-lg border border-line bg-white px-3 py-2 text-xs"
                            >
                                <option value="manpower">Manpower / Tenaga Sortir</option>
                                <option value="waste">Waste / Susut Bahan</option>
                                <option value="transport">Armada / Cold-Chain</option>
                                <option value="other">Operasional Lainnya</option>
                            </select>
                        </div>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <label className="mb-1 block text-xs font-semibold text-ink">Keterangan</label>
                            <input
                                type="text"
                                value={expenseForm.data.description}
                                onChange={(e) => expenseForm.setData('description', e.target.value)}
                                placeholder="Mis. Upah packing harian / BBM kirim Bali"
                                className="w-full rounded-lg border border-line px-3 py-2 text-xs"
                                required
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-semibold text-ink">Nominal (Rp)</label>
                            <input
                                type="number"
                                min="1"
                                step="1000"
                                value={expenseForm.data.amount}
                                onChange={(e) => expenseForm.setData('amount', e.target.value)}
                                className="w-full rounded-lg border border-line px-3 py-2 font-mono text-xs"
                                required
                            />
                        </div>
                    </div>
                    <button
                        type="submit"
                        disabled={expenseForm.processing}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                    >
                        <Icon name="plus" className="h-3.5 w-3.5" />
                        Tambah Beban ke Laba Bersih
                    </button>
                </form>
            </div>

            {/* Tabel Audit Log Perubahan Harga & Daftar Beban */}
            <div className="grid gap-6 lg:grid-cols-12">
                <div className="rounded-xl border border-line bg-white overflow-x-auto lg:col-span-7">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 className="text-sm font-bold text-ink">Audit Log Mutasi Harga Beli &amp; Kontrak</h2>
                    </div>
                    <table className="w-full min-w-[540px] text-left text-xs">
                        <thead className="border-b border-line bg-slate-50 font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th className="px-4 py-2.5">Waktu</th>
                                <th className="px-4 py-2.5">Barang</th>
                                <th className="px-4 py-2.5 text-right">Lama -&gt; Baru</th>
                                <th className="px-4 py-2.5">Pelaku &amp; Alasan</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {recentPriceLogs.map((log) => (
                                <tr key={log.id}>
                                    <td className="px-4 py-2.5 text-muted whitespace-nowrap">{log.recorded_at}</td>
                                    <td className="px-4 py-2.5 font-semibold text-ink">
                                        {log.ingredient_name} <span className="font-mono text-[10px] text-muted">({log.unit})</span>
                                    </td>
                                    <td className="px-4 py-2.5 text-right font-mono whitespace-nowrap">
                                        {formatRupiah(log.old_price)} -&gt;{' '}
                                        <span className={log.delta > 0 ? 'font-bold text-red-600' : 'font-bold text-emerald-700'}>
                                            {formatRupiah(log.new_price)}
                                        </span>
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <div className="font-medium text-ink">{log.changed_by}</div>
                                        <div className="text-[11px] text-muted">{log.reason}</div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="rounded-xl border border-line bg-white overflow-x-auto lg:col-span-5">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 className="text-sm font-bold text-ink">Rincian Beban Operasional Periode {period}</h2>
                    </div>
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-line bg-slate-50 font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th className="px-4 py-2.5">Tgl &amp; Kategori</th>
                                <th className="px-4 py-2.5">Keterangan</th>
                                <th className="px-4 py-2.5 text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {expenses.map((exp) => (
                                <tr key={exp.id}>
                                    <td className="px-4 py-2.5">
                                        <div className="font-mono text-[11px] text-muted">{exp.expense_date}</div>
                                        <Badge variant="neutral">{EXPENSE_LABELS[exp.category] ?? exp.category}</Badge>
                                    </td>
                                    <td className="px-4 py-2.5 text-ink">{exp.description}</td>
                                    <td className="px-4 py-2.5 text-right font-mono font-semibold text-amber-800 whitespace-nowrap">
                                        {formatRupiah(exp.amount)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}
