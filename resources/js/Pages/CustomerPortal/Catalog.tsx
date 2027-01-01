import { MonthInput } from '@/Components/Forms/FormInputs';
import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Pagination from '@/Components/Tables/Pagination';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { Paginated } from '@/types/pagination';

interface CatalogRow {
    id: number;
    name: string;
    category: string;
    unit: string;
    contract_price: number;
}

interface Props {
    customerName: string;
    period: string;
    priceSource: { start: string; end: string; fallback: boolean; global: boolean } | null;
    items: Paginated<CatalogRow>;
    categories: string[];
    filters: { search: string; category: string };
}

export default function CustomerPortalCatalog({ customerName, period, priceSource, items, categories, filters }: Props) {
    const [month, setMonth] = useState(period);
    const [search, setSearch] = useState(filters.search);
    const [category, setCategory] = useState(filters.category);

    const applyFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get('/portal/catalog', { search, category, period: month });
    };

    return (
        <ErpLayout title="Daftar Harga Jual">
            <PageHeader
                eyebrow={`Periode pilihan ${formatPeriodMonth(period)}`}
                title={`Daftar Harga Jual — ${customerName}`}
                subtitle={`Menampilkan ${items.total} item bahan baku aktif PT MAS yang berlaku untuk rumah sakit Anda.`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/dashboard"
                            routeName="portal.dashboard"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            <span>Dashboard</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders/create"
                            routeName="portal.orders.create"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white shadow-card transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="cart" className="h-4 w-4" />
                            <span>Kirim Pesanan</span>
                        </AppLink>
                    </div>
                }
            />

            {priceSource && (priceSource.fallback || priceSource.global) && (
                <p role="status" className="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    {priceSource.fallback ? 'Harga periode ini belum tersedia. ' : ''}
                    {priceSource.global ? 'Harga umum PT MAS' : 'Harga kontrak terakhir RS'} berlaku dari {formatCompactDate(priceSource.start)} sampai {formatCompactDate(priceSource.end)}.
                    {priceSource.fallback && ' Harga ini menjadi acuan sementara sampai admin mengonfirmasi pesanan.'}
                </p>
            )}
            <form onSubmit={applyFilter} className="bento-card mb-5 flex flex-wrap items-center gap-3 p-4">
                <MonthInput aria-label="Periode harga" value={month} onChange={setMonth} required />
                <input
                    type="search"
                    aria-label="Cari nama bahan"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari nama bahan (mis. ayam, sawi, gurami)..."
                    className="min-w-[200px] flex-1 rounded-full border border-outline bg-white px-4 py-2 text-sm text-ink placeholder:text-[#7C8791] focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/15"
                />
                <select
                    aria-label="Filter kategori bahan"
                    value={category}
                    onChange={(e) => setCategory(e.target.value)}
                    className="rounded-full border border-outline bg-white px-4 py-2 text-sm text-ink focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/15"
                >
                    <option value="">Semua Kategori</option>
                    {categories.map((cat) => (
                        <option key={cat} value={cat}>{cat}</option>
                    ))}
                </select>
                <Button type="submit" className="rounded-full px-5">
                    <Icon name="search" className="h-4 w-4" />
                    Cari Bahan
                </Button>
                <Button variant="outline" href="/portal/catalog" routeName="portal.catalog" className="rounded-full px-4">
                    Atur Ulang
                </Button>
            </form>

            <div className="bento-card overflow-hidden">
                {/* Mobile cards */}
                <div className="divide-y divide-line md:hidden">
                    {items.data.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-muted">Tidak ada bahan baku sesuai filter.</p>
                    ) : (
                        items.data.map((item) => (
                            <div key={item.id} className="flex items-center justify-between gap-3 p-4 text-xs">
                                <div className="min-w-0">
                                    <p className="font-semibold text-ink">{item.name}</p>
                                    <p className="mt-0.5 text-muted">{`${item.category} · ${item.unit}`}</p>
                                </div>
                                <p className="shrink-0 text-sm font-semibold text-mas-green-dark tabular-nums">
                                    {formatRupiah(item.contract_price)}
                                </p>
                            </div>
                        ))
                    )}
                </div>

                {/* Desktop table */}
                <div className="hidden overflow-x-auto md:block">
                    <table className="w-full min-w-[600px] text-left text-sm">
                        <thead className="border-b border-line bg-surface-low/70 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th scope="col" className="px-4 py-3">Nama Bahan</th>
                                <th scope="col" className="px-4 py-3">Kategori</th>
                                <th scope="col" className="px-4 py-3">Satuan</th>
                                <th scope="col" className="px-4 py-3 text-right">Harga Jual Aktif</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {items.data.length === 0 ? (
                                <tr>
                                    <td colSpan={4} className="px-4 py-8 text-center text-sm text-muted">
                                        Tidak ada bahan baku sesuai filter.
                                    </td>
                                </tr>
                            ) : (
                                items.data.map((item) => (
                                    <tr key={item.id} className="hover:bg-surface-low/50">
                                        <td className="px-4 py-3 font-semibold text-ink">{item.name}</td>
                                        <td className="px-4 py-3 text-xs text-muted">{item.category}</td>
                                        <td className="px-4 py-3 text-xs text-ink">{item.unit}</td>
                                        <td className="px-4 py-3 text-right font-semibold text-mas-green-dark tabular-nums">
                                            {formatRupiah(item.contract_price)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <Pagination paginated={items} />
            </div>
        </ErpLayout>
    );
}
