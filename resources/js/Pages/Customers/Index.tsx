import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AccountCustomerTabs from '@/Components/Navigation/AccountCustomerTabs';
import AppLink from '@/Components/Navigation/AppLink';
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
import type { Customer, CustomersIndexProps } from '@/types/customer';

export default function Index({ customers, filters }: CustomersIndexProps) {
    const { auth, errors } = usePage().props;
    const isAdmin = Boolean(auth.permissions['customers.update']);

    const [toggleTarget, setToggleTarget] = useState<Customer | null>(null);
    const [toggling, setToggling] = useState(false);

    const search = filters.search ?? '';
    const status = filters.status ?? '';
    const sort = filters.sort ?? 'name';
    const dir: SortDirection = filters.dir === 'desc' ? 'desc' : 'asc';
    const isCustomSort = sort !== 'name' || dir !== 'asc';

    const buildIndexUrl = (nextStatus: string, nextSearch = search) => {
        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            params.search = nextSearch.trim();
        }
        if (nextStatus !== '') {
            params.status = nextStatus;
        }
        if (isCustomSort) {
            params.sort = sort;
            params.dir = dir;
        }
        return route('customers.index', params);
    };

    const handleSearchSubmit = (value: string) => {
        const params: Record<string, string> = {};
        if (value.trim() !== '') {
            params.search = value.trim();
        }
        if (status !== '') {
            params.status = status;
        }
        if (isCustomSort) {
            params.sort = sort;
            params.dir = dir;
        }

        router.get(route('customers.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSort = (column: string, nextDir: SortDirection) => {
        const params: Record<string, string> = { sort: column, dir: nextDir };
        if (search !== '') {
            params.search = search;
        }
        if (status !== '') {
            params.status = status;
        }

        router.get(route('customers.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleConfirmToggle = () => {
        if (!toggleTarget || toggling) {
            return;
        }

        setToggling(true);
        router.patch(
            route('customers.toggle-status', toggleTarget.id),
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

    const exportParams = (format: 'excel' | 'pdf') => {
        const params: Record<string, string> = {
            module: 'customers',
            format,
        };
        if (search !== '') {
            params.search = search;
        }
        return route('export.data', params);
    };

    const tabs = [
        {
            label: 'Semua',
            href: buildIndexUrl(''),
            routeName: 'customers.index',
            active: status === '',
            count: status === '' ? customers.total : null,
        },
        {
            label: 'Aktif',
            href: buildIndexUrl('active'),
            routeName: 'customers.index',
            active: status === 'active',
            count: status === 'active' ? customers.total : null,
        },
        {
            label: 'Nonaktif',
            href: buildIndexUrl('inactive'),
            routeName: 'customers.index',
            active: status === 'inactive',
            count: status === 'inactive' ? customers.total : null,
        },
    ];

    return (
        <ErpLayout title="Rumah Sakit & Klien">
            <AccountCustomerTabs active="customers" />
            <PageHeader
                eyebrow={auth.permissions['admin.users.manage'] ? 'Akun & Rumah Sakit' : 'Master Data'}
                title="Rumah Sakit & Klien"
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={exportParams('excel')}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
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
                            className="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Cetak Laporan / Simpan PDF"
                        >
                            <Icon
                                name="printer"
                                className="h-4 w-4 text-primary"
                            />
                            <span>PDF</span>
                        </a>
                        {auth.permissions['customers.create'] && (
                            <Button
                                href={route('customers.create')}
                                routeName="customers.create"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Rumah Sakit Baru
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />
                <ErrorSummary errors={errors} />

                <FilterBar
                    search={search}
                    placeholder="Cari nama rumah sakit, kode nota, kota, email, atau telepon..."
                    tabs={tabs}
                    onSearchSubmit={handleSearchSubmit}
                >
                    {(search !== '' || status !== '' || isCustomSort) && (
                        <AppLink
                            href={route('customers.index')}
                            routeName="customers.index"
                            className="text-small font-medium text-primary hover:text-primary-dark"
                        >
                            Atur Ulang Filter
                        </AppLink>
                    )}
                </FilterBar>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar data pelanggan"
                        className="table-region"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Nama Rumah Sakit / Klien"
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
                                        Kota &amp; Alamat Pengiriman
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
                                {customers.data.length > 0 ? (
                                    customers.data.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="px-3 py-3">
                                                <div
                                                    className="max-w-[14rem] truncate font-medium text-ink"
                                                    title={item.name}
                                                >
                                                    {item.name}
                                                </div>
                                                {(item.nota_code ||
                                                    item.city) && (
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-muted">
                                                        {item.nota_code && (
                                                            <Badge
                                                                variant="info"
                                                                className="font-mono"
                                                            >
                                                                {item.nota_code}
                                                            </Badge>
                                                        )}
                                                        {item.city && (
                                                            <span>
                                                                {`${item.city} · TOP ${item.payment_term_days ?? 30} hari`}
                                                            </span>
                                                        )}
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
                                                        icon="eye"
                                                        label={`Detail ${item.name}`}
                                                        tone="neutral"
                                                        href={route(
                                                            'customers.show',
                                                            item.id,
                                                        )}
                                                        routeName="customers.show"
                                                    />

                                                    {isAdmin && (
                                                        <>
                                                            <RowActionButton
                                                                icon="pencil"
                                                                label={`Edit ${item.name}`}
                                                                tone="primary"
                                                                href={route(
                                                                    'customers.edit',
                                                                    item.id,
                                                                )}
                                                                routeName="customers.edit"
                                                            />

                                                            <RowActionButton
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
                                                    name="user"
                                                    className="mb-3 h-10 w-10 text-muted/50"
                                                />
                                                <p className="font-medium text-ink">
                                                    Tidak ada data rumah sakit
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

                    <Pagination paginated={customers} />
                </Card>
            </div>

            <ConfirmDialog
                open={toggleTarget !== null}
                loading={toggling}
                tone={toggleTarget?.is_active ? 'danger' : 'primary'}
                eyebrow="Ubah status rumah sakit"
                title={
                    toggleTarget?.is_active
                        ? 'Nonaktifkan rumah sakit ini?'
                        : 'Aktifkan rumah sakit ini?'
                }
                subjectLabel="Rumah Sakit"
                subject={toggleTarget?.name ?? ''}
                message="Apakah Anda yakin ingin mengubah status rumah sakit ini?"
                confirmLabel={
                    toggleTarget?.is_active
                        ? 'Ya, Nonaktifkan'
                        : 'Ya, Aktifkan'
                }
                onCancel={() => setToggleTarget(null)}
                onConfirm={handleConfirmToggle}
            />
        </ErpLayout>
    );
}
