import { router } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Pagination from '@/Components/Tables/Pagination';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Badge from '@/Components/Ui/Badge';
import Card from '@/Components/Ui/Card';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { MaterialReturnsIndexProps } from '@/types/kitchen';

const QTY_FORMAT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export default function Index({ returns, filters }: MaterialReturnsIndexProps) {
    const currentSort = filters.sort ?? 'updated_at';
    const currentDir: SortDirection = filters.dir === 'asc' ? 'asc' : 'desc';

    const handleSort = (column: string, nextDir: SortDirection) => {
        router.get(
            route('material-returns.index'),
            { sort: column, dir: nextDir },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    return (
        <ErpLayout title="Monitoring Sisa Bahan Produksi">
            <PageHeader
                eyebrow="Monitoring Gudang & Produksi"
                title="Monitoring Sisa Bahan Produksi"
                subtitle="Pantau catatan sisa bahan layak pakai yang dilaporkan oleh tim Produksi pada saat realisasi masak."
                actions={
                    <Badge variant="info">
                        {returns.total.toLocaleString('id-ID')} Catatan Tercatat
                    </Badge>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar monitoring sisa bahan produksi"
                        className="table-region overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Rencana &amp; MR
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Bahan Baku
                                    </th>
                                    <SortableHeader
                                        label="Sisa Layak"
                                        column="remaining_quantity"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        align="right"
                                        defaultDir="desc"
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Dicatat Oleh & Waktu"
                                        column="updated_at"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        defaultDir="desc"
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Catatan Produksi"
                                        column="notes"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {returns.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-6 py-10 text-center text-muted"
                                        >
                                            Belum ada catatan sisa bahan layak
                                            pakai dari Produksi.
                                        </td>
                                    </tr>
                                ) : (
                                    returns.data.map((usage) => (
                                        <tr
                                            key={usage.id}
                                            className="align-top transition hover:bg-primary/5"
                                        >
                                            <td className="whitespace-nowrap px-4 py-4">
                                                {usage.plan_number ? (
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.material-usages.show',
                                                            usage.plan_id,
                                                        )}
                                                        routeName="production-plans.material-usages.show"
                                                        className="font-semibold text-primary hover:underline"
                                                    >
                                                        {usage.plan_number}
                                                    </AppLink>
                                                ) : (
                                                    <span className="font-semibold text-ink">
                                                        Rencana #{usage.plan_id}
                                                    </span>
                                                )}
                                                <div className="mt-0.5 text-small text-muted">
                                                    Ref MR:{' '}
                                                    {usage.mr_code ?? '-'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="font-medium text-ink">
                                                    {usage.ingredient_name ??
                                                        '-'}
                                                </div>
                                                {usage.needs_review && (
                                                    <span className="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900">
                                                        Perlu Ditinjau
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-right font-mono font-semibold text-primary">
                                                {QTY_FORMAT.format(
                                                    usage.remaining_quantity,
                                                )}{' '}
                                                {usage.unit}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-small">
                                                <div className="font-medium text-ink">
                                                    {usage.recorder_name ?? '-'}
                                                </div>
                                                <div className="text-muted">
                                                    {usage.updated_at ?? '-'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-4 text-small text-muted">
                                                {usage.notes || '-'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={returns} />
                </Card>
            </div>
        </ErpLayout>
    );
}
