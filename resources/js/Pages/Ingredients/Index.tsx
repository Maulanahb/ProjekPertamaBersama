import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import AppLink from '@/Components/Navigation/AppLink';
import InventoryTabs from '@/Components/Navigation/InventoryTabs';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatDecimal } from '@/lib/units';
import ImportModal from '@/Pages/Ingredients/ImportModal';
import type { Ingredient, IngredientsIndexProps } from '@/types/ingredient';

export default function Index({
    ingredients,
    categories,
    criticalCount = 0,
    filters,
}: IngredientsIndexProps) {
    const { auth, errors } = usePage().props;
    const canManage = Boolean(auth.permissions['ingredients.manage']);
    const canViewStock = Boolean(auth.permissions['warehouse.access']);

    const [searchInput, setSearchInput] = useState(filters.search ?? '');
    const [importOpen, setImportOpen] = useState(
        canManage && Boolean(errors.csv),
    );
    const categoryOptions = useMemo<ComboboxOption[]>(
        () =>
            categories.map((cat) => ({
                value: cat,
                label: cat,
                keywords: cat,
            })),
        [categories],
    );
    const stockStatusOptions = useMemo<ComboboxOption[]>(
        () => [
            { value: 'low_stock', label: 'Kritis / Menipis', keywords: 'kritis menipis low stock' },
            { value: 'out_of_stock', label: 'Stok Habis (0)', keywords: 'habis kosong nol out of stock' },
            { value: 'sufficient', label: 'Stok Aman', keywords: 'aman cukup sufficient' },
        ],
        [],
    );
    const [toggleTarget, setToggleTarget] = useState<Ingredient | null>(null);
    const [toggling, setToggling] = useState(false);

    useEffect(() => {
        setSearchInput(filters.search ?? '');
    }, [filters.search]);

    useEffect(() => {
        if (canManage && errors.csv) {
            setImportOpen(true);
        }
    }, [canManage, errors.csv]);

    const search = filters.search ?? '';
    const category = filters.category ?? '';
    const status = filters.status ?? '';
    const stockStatus = canViewStock ? (filters.stock_status ?? '') : '';
    const sort =
        !canViewStock && filters.sort === 'current_stock'
            ? 'name'
            : (filters.sort ?? 'name');
    const dir: SortDirection = filters.dir === 'desc' ? 'desc' : 'asc';
    const isCustomSort = sort !== 'name' || dir !== 'asc';
    const hasFilter =
        search !== '' ||
        category !== '' ||
        status !== '' ||
        stockStatus !== '' ||
        isCustomSort;

    const visitWithFilters = (
        overrides: Partial<{
            search: string;
            category: string;
            status: string;
            stock_status: string;
            sort: string;
            dir: SortDirection;
        }>,
    ) => {
        const next = {
            search: overrides.search ?? searchInput,
            category: overrides.category ?? category,
            status: overrides.status ?? status,
            stock_status: overrides.stock_status ?? stockStatus,
            sort: overrides.sort ?? sort,
            dir: overrides.dir ?? dir,
        };
        const params: Record<string, string> = {};
        if (next.search.trim() !== '') {
            params.search = next.search.trim();
        }
        if (next.category !== '') {
            params.category = next.category;
        }
        if (next.status !== '') {
            params.status = next.status;
        }
        if (canViewStock && next.stock_status !== '') {
            params.stock_status = next.stock_status;
        }
        if (next.sort !== 'name' || next.dir !== 'asc') {
            params.sort = next.sort;
            params.dir = next.dir;
        }

        router.get(route('ingredients.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSort = (column: string, nextDir: SortDirection) => {
        visitWithFilters({ sort: column, dir: nextDir });
    };

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        visitWithFilters({ search: searchInput });
    };

    const tabUrl = (nextStatus: string) => {
        const params: Record<string, string> = {};
        if (search !== '') {
            params.search = search;
        }
        if (category !== '') {
            params.category = category;
        }
        if (canViewStock && stockStatus !== '') {
            params.stock_status = stockStatus;
        }
        if (nextStatus !== '') {
            params.status = nextStatus;
        }
        if (isCustomSort) {
            params.sort = sort;
            params.dir = dir;
        }
        return route('ingredients.index', params);
    };

    const exportUrl = (format: 'excel' | 'pdf') => {
        const params: Record<string, string> = {
            module: 'ingredients',
            format,
        };
        if (search !== '') {
            params.search = search;
        }
        return route('export.data', params);
    };

    const handleConfirmToggle = () => {
        if (!toggleTarget || toggling) {
            return;
        }

        setToggling(true);
        router.patch(
            route('ingredients.toggle-status', toggleTarget.id),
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

    const tabs = [
        { label: 'Semua', value: '', active: status === '' },
        { label: 'Aktif', value: 'active', active: status === 'active' },
        { label: 'Nonaktif', value: 'inactive', active: status === 'inactive' },
    ];

    return (
        <ErpLayout title="Master Data Bahan Baku">
            <PageHeader
                eyebrow="Master Data"
                title="Master Data Bahan Baku"
                subtitle={
                    canViewStock
                        ? 'Kelola data bahan makanan mentah, satuan unit, dan batas minimum stok persediaan.'
                        : 'Kelola katalog bahan baku (SKU), kategori, satuan unit, dan status aktif untuk pesanan rumah sakit.'
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={exportUrl('excel')}
                            target="_blank"
                            rel="noreferrer"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full border border-outline bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Ekspor format Excel / Spreadsheet"
                        >
                            <Icon
                                name="file"
                                className="h-4 w-4 text-success-text"
                            />
                            <span>Excel</span>
                        </a>
                        <a
                            href={exportUrl('pdf')}
                            target="_blank"
                            rel="noreferrer"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full border border-outline bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Cetak Laporan / Simpan PDF"
                        >
                            <Icon
                                name="printer"
                                className="h-4 w-4 text-primary"
                            />
                            <span>PDF</span>
                        </a>
                        {canManage && (
                            <button
                                type="button"
                                onClick={() => setImportOpen(true)}
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-full border border-outline bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                                title="Impor bahan baku dari berkas CSV"
                            >
                                <Icon
                                    name="inbox"
                                    className="h-4 w-4 text-primary"
                                />
                                <span>Impor CSV</span>
                            </button>
                        )}
                        {canManage && (
                            <Button
                                href={route('ingredients.create')}
                                routeName="ingredients.create"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Tambah Bahan Baku Baru
                            </Button>
                        )}
                    </div>
                }
            />

            <InventoryTabs current="ingredients.index" />

            <div className="space-y-6">
                <ErrorSummary errors={errors} />

                {canViewStock && criticalCount > 0 && (
                    <div
                        className="flex flex-col gap-3 rounded-input border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between"
                        role="alert"
                    >
                        <div>
                            <p className="text-body font-semibold text-amber-900">
                                Peringatan batas minimum stok
                            </p>
                            <p className="mt-0.5 text-small text-amber-800">
                                Terdapat{' '}
                                <span className="font-semibold">
                                    {criticalCount}
                                </span>{' '}
                                bahan baku yang berada pada batas kritis atau di
                                bawah stok minimum.
                            </p>
                        </div>
                        {stockStatus === 'low_stock' ? (
                            <AppLink
                                href={route('ingredients.index')}
                                routeName="ingredients.index"
                                className="inline-flex min-h-8 items-center text-small font-medium text-amber-900 transition hover:underline"
                            >
                                Tampilkan semua bahan
                            </AppLink>
                        ) : (
                            <AppLink
                                href={route('ingredients.index', {
                                    stock_status: 'low_stock',
                                })}
                                routeName="ingredients.index"
                                className="inline-flex min-h-8 items-center text-small font-medium text-amber-900 transition hover:underline"
                            >
                                {`Lihat ${criticalCount} bahan kritis`}
                            </AppLink>
                        )}
                    </div>
                )}

                <Card>
                    <div className="flex flex-col gap-3 xl:flex-row xl:items-center">
                        <form
                            onSubmit={handleSearchSubmit}
                            className="flex flex-1 flex-col gap-3 md:flex-row md:items-center"
                        >
                            <div className="relative min-w-0 flex-1">
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-primary"
                                />
                                <input
                                    type="text"
                                    name="search"
                                    value={searchInput}
                                    onChange={(e) =>
                                        setSearchInput(e.target.value)
                                    }
                                    placeholder="Cari nama bahan atau catatan..."
                                    aria-label="Cari nama bahan atau catatan"
                                    className="block w-full rounded-full border border-outline bg-white py-3 pl-12 pr-4 text-body text-ink placeholder:text-muted focus:outline-none focus:ring-2 focus:ring-primary/30"
                                />
                            </div>

                            <div className="md:w-52">
                                <Combobox
                                    name="category"
                                    value={category}
                                    options={categoryOptions}
                                    clearable
                                    onValueChange={(nextCategory) =>
                                        visitWithFilters({
                                            category: nextCategory,
                                        })
                                    }
                                    aria-label="Kategori"
                                    placeholder="Cari kategori..."
                                    emptyText="Kategori tidak ditemukan."
                                    className="rounded-full py-2.5 text-body"
                                />
                            </div>

                            {canViewStock && (
                                <div className="md:w-56">
                                    <Combobox
                                        name="stock_status"
                                        value={stockStatus}
                                        options={stockStatusOptions}
                                        clearable
                                        onValueChange={(nextStockStatus) =>
                                            visitWithFilters({
                                                stock_status: nextStockStatus,
                                            })
                                        }
                                        aria-label="Kondisi stok"
                                        placeholder="Cari kondisi stok..."
                                        emptyText="Kondisi stok tidak ditemukan."
                                        className="rounded-full py-2.5 text-body"
                                    />
                                </div>
                            )}

                            <button type="submit" tabIndex={-1} className="sr-only">
                                Cari
                            </button>
                        </form>

                        <div className="flex flex-wrap items-center gap-3">
                            <nav
                                className="inline-flex items-center gap-1 rounded-full bg-primary/5 p-1"
                                aria-label="Filter status bahan baku"
                            >
                                {tabs.map((tab) => (
                                    <AppLink
                                        key={tab.label}
                                        href={tabUrl(tab.value)}
                                        routeName="ingredients.index"
                                        preserveState
                                        preserveScroll
                                        aria-current={
                                            tab.active ? 'page' : undefined
                                        }
                                        className={`rounded-full px-5 py-2 text-small font-semibold transition ${
                                            tab.active
                                                ? 'bg-primary text-white shadow-sm'
                                                : 'text-ink hover:text-primary'
                                        }`}
                                    >
                                        {tab.active ? `${tab.label} (${ingredients.total})` : tab.label}
                                    </AppLink>
                                ))}
                            </nav>

                            {hasFilter && (
                                <AppLink
                                    href={route('ingredients.index')}
                                    routeName="ingredients.index"
                                    className="inline-flex min-h-8 items-center text-small font-medium text-primary hover:text-primary-dark"
                                >
                                    Atur Ulang
                                </AppLink>
                            )}
                        </div>
                    </div>
                </Card>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar data bahan baku"
                        className="table-region"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Nama Bahan Baku"
                                        column="name"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Kategori"
                                        column="category"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Satuan
                                    </th>
                                    {canViewStock && (
                                        <>
                                            <SortableHeader
                                                label="Stok Saat Ini"
                                                column="current_stock"
                                                currentSort={sort}
                                                currentDir={dir}
                                                onSort={handleSort}
                                                align="right"
                                                className="px-6 py-3.5"
                                            />
                                            <th
                                                scope="col"
                                                className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                            >
                                                Batas Min
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Kondisi Stok
                                            </th>
                                        </>
                                    )}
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
                                        className="hidden 2xl:table-cell px-6 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="sticky right-0 z-20 bg-canvas shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.08)] px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {ingredients.data.length > 0 ? (
                                    ingredients.data.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="px-6 py-4 font-medium text-ink">
                                                {item.name}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-muted">
                                                {item.category_label}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-ink">
                                                {item.unit}
                                            </td>
                                            {canViewStock && (
                                                <>
                                                    <td className="whitespace-nowrap px-6 py-4 text-right">
                                                        <span
                                                            className={`font-medium ${
                                                                item.is_out_of_stock
                                                                    ? 'text-danger-text'
                                                                    : item.is_low_stock
                                                                      ? 'text-amber-700'
                                                                      : 'text-ink'
                                                            }`}
                                                        >
                                                            {formatDecimal(item.is_out_of_stock ? 0 : (item.current_stock ?? 0), 2, 2)}
                                                        </span>{' '}
                                                        <span className="text-small text-muted">
                                                            {item.unit}
                                                        </span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4 text-right">
                                                        <span className="font-medium text-ink">
                                                            {formatDecimal(item.minimum_stock ?? 0, 2, 2)}
                                                        </span>{' '}
                                                        <span className="text-small text-muted">
                                                            {item.unit}
                                                        </span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4">
                                                        {item.is_out_of_stock ? (
                                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-danger-text/20 bg-danger-bg px-2.5 py-1 text-small font-medium text-danger-text">
                                                                <span className="h-1.5 w-1.5 rounded-full bg-danger-text" />
                                                                Stok Habis
                                                            </span>
                                                        ) : item.is_low_stock ? (
                                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-small font-medium text-amber-800">
                                                                <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                                                                Stok Menipis
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-success-text/20 bg-success-bg px-2.5 py-1 text-small font-medium text-success-text">
                                                                <span className="h-1.5 w-1.5 rounded-full bg-success-text" />
                                                                Stok Aman
                                                            </span>
                                                        )}
                                                    </td>
                                                </>
                                            )}
                                            <td className="whitespace-nowrap px-6 py-4">
                                                {item.is_active ? (
                                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-success-text/20 bg-success-bg px-2.5 py-1 text-small font-medium text-success-text">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-success-text" />
                                                        Aktif
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-line bg-gray-100 px-2.5 py-1 text-small font-medium text-gray-600">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-gray-400" />
                                                        Nonaktif
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                className="hidden 2xl:table-cell whitespace-nowrap px-6 py-4 text-small tabular-nums text-muted"
                                                title={
                                                    item.created_at_formatted ??
                                                    undefined
                                                }
                                            >
                                                {formatCompactDate(
                                                    item.created_at_formatted,
                                                )}
                                            </td>
                                            <td className="sticky right-0 z-10 bg-white shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.08)] whitespace-nowrap px-3 py-4 text-right text-small font-medium">
                                                <div className="flex flex-col items-end justify-end gap-1.5 md:flex-row md:items-center">
                                                    <RowActionButton
                                                        text="Detail"
                                                        icon="eye"
                                                        label={`Lihat Detail ${item.name}`}
                                                        tone="neutral"
                                                        href={route(
                                                            'ingredients.show',
                                                            item.id,
                                                        )}
                                                        routeName="ingredients.show"
                                                    />

                                                    {canManage && (
                                                        <>
                                                            <RowActionButton
                                                                text="Ubah"
                                                                icon="pencil"
                                                                label={`Ubah ${item.name}`}
                                                                tone="primary"
                                                                href={route(
                                                                    'ingredients.edit',
                                                                    item.id,
                                                                )}
                                                                routeName="ingredients.edit"
                                                            />

                                                            <RowActionButton
                                                                text={item.is_active ? 'Nonaktifkan' : 'Aktifkan'}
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
                                            colSpan={canViewStock ? 9 : 6}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            <p className="font-medium text-ink">
                                                Tidak ada data bahan baku yang
                                                ditemukan.
                                            </p>
                                            <p className="mt-1 text-small text-muted">
                                                Coba sesuaikan kata kunci
                                                pencarian atau filter Anda.
                                            </p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={ingredients} />
                </Card>
            </div>

            {canManage && (
                <ImportModal
                    open={importOpen}
                    onClose={() => setImportOpen(false)}
                />
            )}

            <ConfirmDialog
                open={canManage && toggleTarget !== null}
                loading={toggling}
                tone={toggleTarget?.is_active ? 'danger' : 'primary'}
                eyebrow="Ubah status bahan baku"
                title={
                    toggleTarget?.is_active
                        ? 'Nonaktifkan bahan baku ini?'
                        : 'Aktifkan bahan baku ini?'
                }
                subjectLabel="Bahan Baku"
                subject={toggleTarget?.name ?? ''}
                message="Apakah Anda yakin ingin mengubah status bahan baku ini?"
                confirmLabel={
                    toggleTarget?.is_active
                        ? 'Ya, Nonaktifkan Bahan Baku'
                        : 'Ya, Aktifkan Bahan Baku'
                }
                onCancel={() => setToggleTarget(null)}
                onConfirm={handleConfirmToggle}
            />
        </ErpLayout>
    );
}
