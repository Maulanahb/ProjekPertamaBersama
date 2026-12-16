import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import FilterBar from '@/Components/Tables/FilterBar';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import type { Product, ProductsIndexProps } from '@/types/product';

function fmtDecimal(value: number, digits = 1): string {
    return value.toLocaleString('id-ID', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });
}

export default function Index({ products, filters }: ProductsIndexProps) {
    const { auth, errors } = usePage().props;
    const canManage = Boolean(auth.permissions['products.manage']);

    const [confirmState, setConfirmState] = useState<{
        mode: 'toggle' | 'delete';
        product: Product;
    } | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const search = filters.search ?? '';
    const status = filters.status ?? '';
    const sort = filters.sort ?? 'name';
    const dir: SortDirection = filters.dir === 'desc' ? 'desc' : 'asc';
    const isCustomSort = sort !== 'name' || dir !== 'asc';

    const tabHref = (nextStatus: string) => {
        const params: Record<string, string> = {};
        if (search !== '') {
            params.search = search;
        }
        if (nextStatus !== '') {
            params.status = nextStatus;
        }
        if (isCustomSort) {
            params.sort = sort;
            params.dir = dir;
        }
        return route('products.index', params);
    };

    const exportHref = (format: 'excel' | 'pdf') => {
        const params: Record<string, string> = { module: 'products', format };
        if (search !== '') {
            params.search = search;
        }
        if (status !== '') {
            params.status = status;
        }
        return route('export.data', params);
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
        router.get(route('products.index'), params, {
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
        router.get(route('products.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleConfirm = () => {
        if (!confirmState || submitting) {
            return;
        }
        setSubmitting(true);

        if (confirmState.mode === 'toggle') {
            router.patch(
                route('products.toggle-status', confirmState.product.id),
                {},
                {
                    preserveScroll: true,
                    onFinish: () => {
                        setSubmitting(false);
                        setConfirmState(null);
                    },
                },
            );
            return;
        }

        router.delete(route('products.destroy', confirmState.product.id), {
            preserveScroll: true,
            onFinish: () => {
                setSubmitting(false);
                setConfirmState(null);
            },
        });
    };

    const tabs = [
        {
            label: 'Semua',
            href: tabHref(''),
            routeName: 'products.index',
            active: status === '',
            count: status === '' ? products.total : null,
        },
        {
            label: 'Aktif',
            href: tabHref('active'),
            routeName: 'products.index',
            active: status === 'active',
            count: status === 'active' ? products.total : null,
        },
        {
            label: 'Nonaktif',
            href: tabHref('inactive'),
            routeName: 'products.index',
            active: status === 'inactive',
            count: status === 'inactive' ? products.total : null,
        },
    ];

    return (
        <ErpLayout title="Master Menu Makanan & Rekap Gizi">
            <PageHeader
                eyebrow="Master Data"
                title="Master Menu Makanan & Rekap Gizi"
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={exportHref('excel')}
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
                            href={exportHref('pdf')}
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
                        {canManage && (
                            <Button
                                href={route('products.create')}
                                routeName="products.create"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Menu Baru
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
                    placeholder="Cari nama menu..."
                    tabs={tabs}
                    onSearchSubmit={handleSearchSubmit}
                >
                    {(search !== '' || status !== '' || isCustomSort) && (
                        <AppLink
                            href={route('products.index')}
                            routeName="products.index"
                            className="text-small font-medium text-primary hover:text-primary-dark"
                        >
                            Reset filter
                        </AppLink>
                    )}
                </FilterBar>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar menu dan nilai gizi"
                        className="table-region"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Menu Masakan"
                                        column="name"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Harga Satuan"
                                        column="selling_price"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Kandungan Gizi / Porsi"
                                        column="calories"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Status"
                                        column="is_active"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Ditambahkan"
                                        column="created_at"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {products.data.length > 0 ? (
                                    products.data.map((item) => {
                                        const hasNutrition =
                                            item.calories > 0 ||
                                            item.protein > 0 ||
                                            item.fat > 0 ||
                                            item.carbohydrates > 0;

                                        return (
                                            <tr
                                                key={item.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="px-6 py-4 font-medium text-ink">
                                                    {item.name}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 font-medium text-ink">
                                                    {formatRupiah(
                                                        item.selling_price,
                                                    )}
                                                </td>
                                                <td className="px-6 py-4">
                                                    {hasNutrition ? (
                                                        <>
                                                            <div className="font-medium text-ink">
                                                                {fmtDecimal(
                                                                    item.calories,
                                                                    0,
                                                                )}{' '}
                                                                kkal
                                                            </div>
                                                            <div className="mt-0.5 text-small text-muted">
                                                                Protein{' '}
                                                                {fmtDecimal(
                                                                    item.protein,
                                                                )}{' '}
                                                                g &middot; Lemak{' '}
                                                                {fmtDecimal(
                                                                    item.fat,
                                                                )}{' '}
                                                                g &middot; Karbo{' '}
                                                                {fmtDecimal(
                                                                    item.carbohydrates,
                                                                )}{' '}
                                                                g
                                                            </div>
                                                        </>
                                                    ) : (
                                                        <span className="text-muted">
                                                            -
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    {item.is_active ? (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                                                            <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                                                            Aktif
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-small font-medium text-gray-600">
                                                            <span className="h-1.5 w-1.5 rounded-full bg-gray-400" />
                                                            Nonaktif
                                                        </span>
                                                    )}
                                                </td>
                                                <td
                                                    className="whitespace-nowrap px-6 py-4 text-small tabular-nums text-muted"
                                                    title={
                                                        item.created_at_formatted ??
                                                        undefined
                                                    }
                                                >
                                                    {formatCompactDate(
                                                        item.created_at_formatted,
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <RowActionButton
                                                            icon="eye"
                                                            label={`Detail ${item.name}`}
                                                            tone="neutral"
                                                            href={route(
                                                                'products.show',
                                                                item.id,
                                                            )}
                                                            routeName="products.show"
                                                        />

                                                        {canManage && (
                                                            <>
                                                                <RowActionButton
                                                                    icon="chef-hat"
                                                                    label={`Resep ${item.name}`}
                                                                    tone="primary"
                                                                    href={route(
                                                                        'products.recipe.edit',
                                                                        item.id,
                                                                    )}
                                                                    routeName="products.recipe.edit"
                                                                />
                                                                <RowActionButton
                                                                    icon="pencil"
                                                                    label={`Edit ${item.name}`}
                                                                    tone="primary"
                                                                    href={route(
                                                                        'products.edit',
                                                                        item.id,
                                                                    )}
                                                                    routeName="products.edit"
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
                                                                        setConfirmState(
                                                                            {
                                                                                mode: 'toggle',
                                                                                product:
                                                                                    item,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                                <RowActionButton
                                                                    icon="trash"
                                                                    label={`Hapus ${item.name}`}
                                                                    tone="danger"
                                                                    onClick={() =>
                                                                        setConfirmState(
                                                                            {
                                                                                mode: 'delete',
                                                                                product:
                                                                                    item,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            </>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            <p className="font-medium text-ink">
                                                Tidak ada menu yang ditemukan.
                                            </p>
                                            <p className="mt-1 text-small text-muted">
                                                Coba sesuaikan kata kunci
                                                pencarian Anda.
                                            </p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={products} />
                </Card>
            </div>

            <ConfirmDialog
                open={confirmState !== null}
                loading={submitting}
                tone={
                    confirmState?.mode === 'delete' ||
                    confirmState?.product.is_active
                        ? 'danger'
                        : 'primary'
                }
                eyebrow={
                    confirmState?.mode === 'delete'
                        ? 'Hapus menu'
                        : 'Ubah status menu'
                }
                title={
                    confirmState?.mode === 'delete'
                        ? 'Hapus menu ini?'
                        : confirmState?.product.is_active
                          ? 'Nonaktifkan menu ini?'
                          : 'Aktifkan menu ini?'
                }
                subjectLabel="Menu"
                subject={confirmState?.product.name ?? ''}
                message={
                    confirmState?.mode === 'delete'
                        ? 'Apakah Anda yakin ingin menghapus menu ini?'
                        : 'Apakah Anda yakin ingin mengubah status menu ini?'
                }
                confirmLabel={
                    confirmState?.mode === 'delete'
                        ? 'Ya, Hapus Menu'
                        : confirmState?.product.is_active
                          ? 'Ya, Nonaktifkan Menu'
                          : 'Ya, Aktifkan Menu'
                }
                onCancel={() => setConfirmState(null)}
                onConfirm={handleConfirm}
            />
        </ErpLayout>
    );
}
