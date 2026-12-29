import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Pagination from '@/Components/Tables/Pagination';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatPeriodMonth, formatRupiah } from '@/lib/units';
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
    items: Paginated<CatalogRow>;
    categories: string[];
    filters: { search: string; category: string };
}

export default function CustomerPortalCatalog({ customerName, period, items, categories, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [category, setCategory] = useState(filters.category);

    const applyFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get('/portal/catalog', { search, category }, { preserveState: true });
    };

    return (
        <ErpLayout title="Daftar Harga Jual">
            <PageHeader
                eyebrow={`Katalog Aktif Periode ${formatPeriodMonth(period)}`}
                title={`Daftar Harga Jual — ${customerName}`}
                subtitle={`Menampilkan ${items.total} item bahan baku aktif PT MAS yang berlaku untuk rumah sakit Anda.`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href="/portal/dashboard"
                            routeName="portal.dashboard"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            <span>Ringkasan RS</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders/create"
                            routeName="portal.orders.create"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                        >
                            <Icon name="cart" className="h-4 w-4" />
                            <span>Kirim Pesanan</span>
                        </AppLink>
                    </div>
                }
            />

            <form onSubmit={applyFilter} className="mb-5 flex flex-wrap items-center gap-3 rounded-xl border border-line bg-white p-4">
                <input
                    type="search" aria-label="Cari nama bahan"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari nama bahan (mis. ayam, sawi, gurami)..."
                    className="flex-1 min-w-[220px] rounded-lg border border-outline px-3 py-2 text-sm"
                />
                <select
                    aria-label="Filter kategori bahan"
                    value={category}
                    onChange={(e) => setCategory(e.target.value)}
                    className="rounded-lg border border-outline bg-white px-3 py-2 text-sm"
                >
                    <option value="">Semua Kategori</option>
                    {categories.map((cat) => (
                        <option key={cat} value={cat}>{cat}</option>
                    ))}
                </select>
                <Button type="submit">
                    <Icon name="search" className="h-4 w-4" />
                    Cari Bahan
                </Button>
                <Button variant="outline" href="/portal/catalog" routeName="portal.catalog">
                    Atur Ulang
                </Button>
            </form>

            <div className="rounded-xl border border-line bg-white overflow-x-auto">
                <table className="w-full min-w-[600px] text-left text-sm">
                    <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th scope="col" className="px-4 py-3">Nama Bahan</th>
                            <th scope="col" className="px-4 py-3">Kategori</th>
                            <th scope="col" className="px-4 py-3">Satuan</th>
                            <th scope="col" className="px-4 py-3 text-right">Harga Jual Aktif</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {items.data.map((item) => (
                            <tr key={item.id} className="hover:bg-slate-50/70">
                                <td className="px-4 py-2.5 font-semibold text-ink">{item.name}</td>
                                <td className="px-4 py-2.5 text-xs text-muted">{item.category}</td>
                                <td className="px-4 py-2.5 font-mono text-xs">{item.unit}</td>
                                <td className="px-4 py-2.5 text-right font-mono font-semibold text-mas-green tabular-nums">
                                    {formatRupiah(item.contract_price)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <Pagination paginated={items} />
            </div>
        </ErpLayout>
    );
}
