import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import ProcurementTabs from '@/Components/Navigation/ProcurementTabs';
import FilterBar from '@/Components/Tables/FilterBar';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate } from '@/lib/units';
import type { Supplier, SuppliersIndexProps } from '@/types/supplier';

export default function Index({ suppliers, filters }: SuppliersIndexProps) {
    const { auth, errors } = usePage().props;
    const canManage = auth.permissions['suppliers.manage'];

    const [toggleTarget, setToggleTarget] = useState<Supplier | null>(null);
    const [toggling, setToggling] = useState(false);

    const { search, status } = filters;
    const sort = filters.sort ?? 'name';
    const dir: SortDirection = filters.dir === 'desc' ? 'desc' : 'asc';
    const isCustomSort = sort !== 'name' || dir !== 'asc';

    const handleSort = (column: string, nextDir: SortDirection) => {
        router.get(
            route('suppliers.index'),
            {
                search: search || undefined,
                status: status || undefined,
                sort: column,
                dir: nextDir,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const tabs = Object.entries({ '': 'Semua', active: 'Aktif', inactive: 'Nonaktif' }).map(([value, label]) => ({
        label,
        href: route('suppliers.index', {
            search: search || undefined,
            status: value || undefined,
            sort: isCustomSort ? sort : undefined,
            dir: isCustomSort ? dir : undefined,
        }),
        routeName: 'suppliers.index',
        active: value === status,
        count: value === status ? suppliers.total : null,
    }));

    const handleConfirmToggle = () => {
        if (!toggleTarget || toggling) {
            return;
        }

        setToggling(true);
        router.patch(
            route('suppliers.toggle-status', toggleTarget.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setToggling(false);
                    setToggleTarget(null);
                },
            },
        );
    };

    const exportParams = (format: 'excel' | 'pdf') =>
        route('export.data', { module: 'suppliers', format, search: search || undefined });

    return (
        <ErpLayout title="Master Data Vendor">
            <PageHeader
                eyebrow="Master Data"
                title="Master Data Vendor"
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={exportParams('excel')}
                            target="_blank"
                            rel="noreferrer"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Ekspor format Excel / Spreadsheet"
                        >
                            <Icon
                                name="file"
                                className="h-4 w-4 text-success-text"
                            />
                            <span>Excel</span>
                        </a>
                        <a
                            href={exportParams('pdf')}
                            target="_blank"
                            rel="noreferrer"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Cetak Laporan / Simpan PDF"
                        >
                            <Icon
                                name="printer"
                                className="h-4 w-4 text-primary"
                            />
                            <span>PDF</span>
                        </a>
                        {canManage && (
                            <Button
                                href={route('suppliers.create')}
                                routeName="suppliers.create"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Vendor Baru
                            </Button>
                        )}
                    </div>
                }
            />

            <ProcurementTabs current="suppliers.index" />

            <div className="space-y-6">
                <FlashAlert />
                <ErrorSummary errors={errors} />

                <FilterBar
                    search={search}
                    placeholder="Cari nama vendor, nomor telepon, atau alamat..."
                    tabs={tabs}
                    onSearchSubmit={(value) => router.get(route('suppliers.index'), {
                        search: value.trim() || undefined,
                        status: status || undefined,
                        sort: isCustomSort ? sort : undefined,
                        dir: isCustomSort ? dir : undefined,
                    }, { preserveScroll: true })}
                >
                    <Button variant="outline" href={route('suppliers.index')} routeName="suppliers.index">
                        Atur Ulang
                    </Button>
                </FilterBar>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar data vendor"
                        className="table-region"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Nama Vendor"
                                        column="name"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-3 py-3"
                                    />
                                    <th
                                        scope="col"
                                        className="px-3 py-3 text-left text-label uppercase text-muted"
                                    >
                                        Kontak
                                    </th>
                                    <th
                                        scope="col"
                                        className="hidden px-3 py-3 text-left text-label uppercase text-muted xl:table-cell"
                                    >
                                        Alamat
                                    </th>
                                    <SortableHeader
                                        label="Status"
                                        column="is_active"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-3 py-3"
                                    />
                                    <SortableHeader
                                        label="Ditambahkan"
                                        column="created_at"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-3 py-3"
                                    />
                                    <th
                                        scope="col"
                                        className="px-3 py-3 text-right text-label uppercase text-muted"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {suppliers.data.length > 0 ? (
                                    suppliers.data.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="px-3 py-3">
                                                <div
                                                    className="min-w-48 whitespace-normal [overflow-wrap:anywhere] font-medium text-ink"
                                                    title={item.name}
                                                >
                                                    {item.name}
                                                </div>
                                                {item.notes && (
                                                    <div className="mt-0.5 max-w-[10.5rem] truncate text-xs text-muted" title={item.notes}>
                                                        {item.notes}
                                                    </div>
                                                )}
                                            </td>

                                            <td className="whitespace-nowrap px-3 py-3">
                                                <div className="text-xs font-medium text-ink">
                                                    {item.phone || '-'}
                                                </div>
                                                <div
                                                    className="max-w-[9.5rem] truncate text-xs text-muted"
                                                    title={item.email || '-'}
                                                >
                                                    {item.email || '-'}
                                                </div>
                                            </td>

                                            <td className="hidden px-3 py-3 xl:table-cell">
                                                <div
                                                    className="max-w-[10rem] truncate text-xs text-muted"
                                                    title={item.address || ''}
                                                >
                                                    {item.address || '-'}
                                                </div>
                                            </td>

                                            <td className="whitespace-nowrap px-3 py-3">
                                                {item.is_active ? (
                                                    <Badge variant="success">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-success-text" />
                                                        Aktif
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="neutral">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-muted" />
                                                        Nonaktif
                                                    </Badge>
                                                )}
                                            </td>

                                            <td
                                                className="whitespace-nowrap px-3 py-3 text-xs tabular-nums text-muted"
                                                title={
                                                    item.created_at_formatted ??
                                                    undefined
                                                }
                                            >
                                                {formatCompactDate(
                                                    item.created_at_formatted,
                                                )}
                                            </td>

                                            <td className="whitespace-nowrap px-3 py-3 text-right text-xs font-medium">
                                                <div className="flex items-center justify-end gap-1.5">
                                                    <RowActionButton
                                                        className="min-h-8 min-w-8"
                                                        icon="eye"
                                                        label={`Lihat Detail ${item.name}`}
                                                        tone="neutral"
                                                        href={route(
                                                            'suppliers.show',
                                                            item.id,
                                                        )}
                                                        routeName="suppliers.show"
                                                    />

                                                    {canManage && (
                                                        <>
                                                            <RowActionButton
                                                                className="min-h-8 min-w-8"
                                                                icon="pencil"
                                                                label={`Edit ${item.name}`}
                                                                tone="primary"
                                                                href={route(
                                                                    'suppliers.edit',
                                                                    item.id,
                                                                )}
                                                                routeName="suppliers.edit"
                                                            />

                                                            <RowActionButton
                                                                className="min-h-8 min-w-8"
                                                                icon={
                                                                    item.is_active
                                                                        ? 'power-off'
                                                                        : 'power'
                                                                }
                                                                label={
                                                                    item.is_active
                                                                        ? `Nonaktifkan ${item.name}`
                                                                        : `Aktifkan ${item.name}`
                                                                }
                                                                tone={
                                                                    item.is_active
                                                                        ? 'danger'
                                                                        : 'success'
                                                                }
                                                                onClick={() =>
                                                                    setToggleTarget(
                                                                        item,
                                                                    )
                                                                }
                                                            />
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            <div className="flex flex-col items-center justify-center">
                                                <Icon
                                                    name="truck"
                                                    className="mb-3 h-10 w-10 text-muted/50"
                                                />
                                                <p className="font-medium text-ink">
                                                    Tidak ada data vendor
                                                    yang ditemukan.
                                                </p>
                                                <p className="mt-1 text-small text-muted">
                                                    Coba sesuaikan kata kunci
                                                    pencarian Anda.
                                                </p>
                                            </div>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={suppliers} />
                </Card>
            </div>

            <ConfirmDialog
                open={toggleTarget !== null}
                loading={toggling}
                tone={toggleTarget?.is_active ? 'danger' : 'primary'}
                eyebrow="Ubah status vendor"
                title={
                    toggleTarget?.is_active
                        ? 'Nonaktifkan vendor ini?'
                        : 'Aktifkan vendor ini?'
                }
                subjectLabel="Vendor"
                subject={toggleTarget?.name ?? ''}
                message="Apakah Anda yakin ingin mengubah status vendor ini?"
                detail="Data dan riwayat vendor tidak dihapus."
                confirmLabel={
                    toggleTarget?.is_active
                        ? 'Ya, Nonaktifkan Vendor'
                        : 'Ya, Aktifkan Vendor'
                }
                onCancel={() => setToggleTarget(null)}
                onConfirm={handleConfirmToggle}
            />
        </ErpLayout>
    );
}
