import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import ProcurementTabs from '@/Components/Navigation/ProcurementTabs';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate } from '@/lib/units';
import type { PurchaseOrdersIndexProps } from '@/types/orders';

export default function Index({
    orders,
    statuses,
    filters,
}: PurchaseOrdersIndexProps) {
    const { auth } = usePage().props;
    const canManagePo = Boolean(auth.permissions['purchase-orders.manage']);

    const [searchInput, setSearchInput] = useState(filters.search ?? '');
    const [orderDateInput, setOrderDateInput] = useState(
        filters.order_date ?? '',
    );

    const status = filters.status ?? '';
    const sort = filters.sort ?? 'order_date';
    const dir: SortDirection = filters.dir === 'asc' ? 'asc' : 'desc';
    const isCustomSort = sort !== 'order_date' || dir !== 'desc';
    const hasFilter =
        (filters.search ?? '') !== '' ||
        status !== '' ||
        (filters.order_date ?? '') !== '' ||
        isCustomSort;

    const buildParams = (overrides: {
        search?: string;
        status?: string;
        order_date?: string;
        sort?: string;
        dir?: SortDirection;
    } = {}) => {
        const nextSearch = overrides.search ?? searchInput;
        const nextStatus = overrides.status ?? status;
        const nextDate = overrides.order_date ?? orderDateInput;
        const nextSort = overrides.sort ?? sort;
        const nextDir = overrides.dir ?? dir;

        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            params.search = nextSearch.trim();
        }
        if (nextStatus !== '') {
            params.status = nextStatus;
        }
        if (nextDate !== '') {
            params.order_date = nextDate;
        }
        if (nextSort !== 'order_date' || nextDir !== 'desc') {
            params.sort = nextSort;
            params.dir = nextDir;
        }
        return params;
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('purchase-orders.index'), buildParams(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSort = (column: string, nextDir: SortDirection) => {
        router.get(
            route('purchase-orders.index'),
            buildParams({
                search: filters.search ?? '',
                order_date: filters.order_date ?? '',
                sort: column,
                dir: nextDir,
            }),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const tabs = [{ label: 'Semua', value: '' }, ...statuses];
    const showHref = (orderId: number) => {
        const params: Record<string, string | number> = {
            ...buildParams({
                search: filters.search ?? '',
                order_date: filters.order_date ?? '',
                status,
            }),
        };
        if (orders.current_page > 1) {
            params.page = orders.current_page;
        }
        return route('purchase-orders.show', {
            purchaseOrder: orderId,
            ...params,
        });
    };

    return (
        <ErpLayout title="Daftar Pesanan Pembelian (PO Vendor)">
            <PageHeader
                eyebrow="Pengadaan"
                title="Daftar Pesanan Pembelian (PO Vendor)"
                subtitle="Kelola seluruh pesanan pembelian (PO) bahan baku ke vendor."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            href={route('material-receipts.index')}
                            routeName="material-receipts.index"
                        >
                            Pembelian &amp; Penerimaan
                        </Button>
                        {canManagePo && (
                            <Button
                                href={route('purchase-orders.create')}
                                routeName="purchase-orders.create"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Buat PO Baru
                            </Button>
                        )}
                    </div>
                }
            />

            <ProcurementTabs current="purchase-orders.index" />

            <div className="space-y-6">
                <FlashAlert />

                <Card>
                    <div className="space-y-4">
                        <form
                            onSubmit={handleSubmit}
                            className="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-[1fr_12rem_auto]"
                        >
                            <div>
                                <label
                                    htmlFor="search"
                                    className="mb-1.5 block text-label uppercase text-muted"
                                >
                                    Cari Nomor PO / Vendor
                                </label>
                                <input
                                    id="search"
                                    type="text"
                                    value={searchInput}
                                    onChange={(e) =>
                                        setSearchInput(e.target.value)
                                    }
                                    placeholder="Cari nomor PO atau nama vendor..."
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>

                            <div>
                                <label
                                    htmlFor="order_date"
                                    className="mb-1.5 block text-label uppercase text-muted"
                                >
                                    Tanggal Pesan
                                </label>
                                <DateInput
                                    id="order_date"
                                    value={orderDateInput}
                                    onChange={setOrderDateInput}
                                />
                            </div>

                            <div className="flex items-center gap-3 xl:h-[2.625rem]">
                                <button
                                    type="submit"
                                    className="inline-flex items-center rounded-input bg-primary px-4 py-2 text-small font-medium text-white shadow-sm transition hover:bg-primary-dark"
                                >
                                    Terapkan
                                </button>
                                {hasFilter && (
                                    <AppLink
                                        href={route('purchase-orders.index')}
                                        routeName="purchase-orders.index"
                                        className="text-small font-medium text-primary hover:text-primary-dark"
                                    >
                                        Atur Ulang
                                    </AppLink>
                                )}
                            </div>
                        </form>

                        <nav
                            className="flex w-full items-center gap-1 overflow-x-auto rounded-full bg-primary/5 p-1"
                            aria-label="Filter status PO Vendor"
                        >
                            {tabs.map((tab) => {
                                const active = status === tab.value;
                                return (
                                    <AppLink
                                        key={tab.value || 'all'}
                                        href={route(
                                            'purchase-orders.index',
                                            buildParams({
                                                search: filters.search ?? '',
                                                order_date:
                                                    filters.order_date ?? '',
                                                status: tab.value,
                                            }),
                                        )}
                                        routeName="purchase-orders.index"
                                        preserveState
                                        preserveScroll
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={`flex-1 whitespace-nowrap rounded-full px-5 py-2 text-center text-small font-semibold transition ${
                                            active
                                                ? 'bg-primary text-white shadow-sm'
                                                : 'text-ink hover:text-primary'
                                        }`}
                                    >
                                        {active ? `${tab.label} (${orders.total})` : tab.label}
                                    </AppLink>
                                );
                            })}
                        </nav>
                    </div>
                </Card>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar PO Vendor"
                        className="table-region"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Nomor PO"
                                        column="order_number"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5 xl:px-6"
                                    />
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6"
                                    >
                                        Vendor
                                    </th>
                                    <SortableHeader
                                        label="Tgl Pesan"
                                        column="order_date"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        defaultDir="desc"
                                        className="px-4 py-3.5 xl:px-6"
                                    />
                                    <SortableHeader
                                        label="Tgl Kirim"
                                        column="expected_date"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="hidden px-4 py-3.5 xl:table-cell xl:px-6"
                                    />
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6"
                                    >
                                        Jml Item
                                    </th>
                                    <SortableHeader
                                        label="Status"
                                        column="status"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5 xl:px-6"
                                    />
                                    <SortableHeader
                                        label="Ditambahkan"
                                        column="created_at"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="hidden px-4 py-3.5 lg:table-cell xl:px-6"
                                    />
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted xl:px-6"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {orders.data.length > 0 ? (
                                    orders.data.map((order) => (
                                        <tr
                                            key={order.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="whitespace-nowrap px-4 py-4 xl:px-6">
                                                <AppLink
                                                    href={showHref(order.id)}
                                                    routeName="purchase-orders.show"
                                                    className="font-medium text-primary transition hover:text-primary-dark"
                                                >
                                                    {order.order_number}
                                                </AppLink>
                                            </td>
                                            <td className="px-4 py-4 font-medium text-ink xl:px-6">
                                                {order.vendor_name}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 tabular-nums text-ink xl:px-6">
                                                {order.order_date_formatted ??
                                                    '-'}
                                            </td>
                                            <td className="hidden whitespace-nowrap px-4 py-4 tabular-nums text-ink xl:table-cell xl:px-6">
                                                {order.expected_date_formatted ??
                                                    '-'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 tabular-nums text-ink xl:px-6">
                                                {order.details_count} item
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 xl:px-6">
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                                                    {order.status_label}
                                                </span>
                                            </td>
                                            <td
                                                className="hidden whitespace-nowrap px-4 py-4 text-xs tabular-nums text-muted lg:table-cell xl:px-6"
                                                title={
                                                    order.created_at_formatted ??
                                                    undefined
                                                }
                                            >
                                                {formatCompactDate(
                                                    order.created_at_formatted,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-right text-small font-medium xl:px-6">
                                                <div className="flex items-center justify-end gap-1.5">
                                                    <RowActionButton
                                                        icon="eye"
                                                        label={`Detail ${order.order_number}`}
                                                        tone="neutral"
                                                        href={showHref(order.id)}
                                                        routeName="purchase-orders.show"
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            <p className="font-medium text-ink">
                                                Belum ada PO Vendor yang
                                                ditemukan.
                                            </p>
                                            {hasFilter ? (
                                                <AppLink
                                                    href={route(
                                                        'purchase-orders.index',
                                                    )}
                                                    routeName="purchase-orders.index"
                                                    className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                >
                                                    Atur Ulang Filter
                                                </AppLink>
                                            ) : canManagePo ? (
                                                <AppLink
                                                    href={route(
                                                        'purchase-orders.create',
                                                    )}
                                                    routeName="purchase-orders.create"
                                                    className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                >
                                                    Buat PO pertama Anda
                                                </AppLink>
                                            ) : null}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={orders} />
                </Card>
            </div>
        </ErpLayout>
    );
}
