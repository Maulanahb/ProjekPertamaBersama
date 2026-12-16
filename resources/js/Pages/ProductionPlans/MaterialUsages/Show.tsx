import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type { MaterialUsageShowProps } from '@/types/kitchen';

const QTY_FORMAT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

function formatSignedRupiah(value: number): string {
    const rounded = Math.round(Number(value) || 0);
    if (rounded > 0) {
        return `+Rp ${rounded.toLocaleString('id-ID')}`;
    }
    if (rounded < 0) {
        return `-Rp ${Math.abs(rounded).toLocaleString('id-ID')}`;
    }
    return 'Rp 0';
}

export default function Show({
    plan,
    usages,
    totalPlannedCost,
    totalActualCost,
    costVariance,
}: MaterialUsageShowProps) {
    const { auth } = usePage().props;
    const canManage = Boolean(auth.permissions['material-usages.manage']);
    const isSaving = costVariance <= 0;

    return (
        <ErpLayout title={`Pemakaian Bahan ${plan.plan_number}`}>
            {/* Header */}
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('production-plans.show', plan.id)}
                            routeName="production-plans.show"
                            className="text-muted transition hover:text-primary"
                        >
                            Detail Rencana
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">
                            Pemakaian Bahan Riil
                        </span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Evaluasi Penggunaan Bahan Baku Riil Dapur
                        </h1>
                    </div>
                    <p className="mt-1 text-small text-muted">
                        Rencana produksi {plan.plan_number} &middot; Tanggal
                        masak {plan.production_date ?? '-'}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <AppLink
                        href={route('production-plans.show', plan.id)}
                        routeName="production-plans.show"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        <span>Kembali ke Rencana</span>
                    </AppLink>

                    {canManage && (
                        <AppLink
                            href={route(
                                'production-plans.material-usages.create',
                                plan.id,
                            )}
                            routeName="production-plans.material-usages.create"
                            className="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                        >
                            Ubah / Input Pemakaian
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                {/* Ringkasan Finansial & Varians Biaya */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div className="rounded-card border border-line bg-white p-5 shadow-card">
                        <div className="flex items-center justify-between">
                            <span className="text-label uppercase text-muted">
                                Estimasi Biaya Resep
                            </span>
                            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                <Icon name="file" className="h-4 w-4" />
                            </span>
                        </div>
                        <div className="mt-2 font-display text-2xl font-bold text-ink">
                            {formatRupiah(totalPlannedCost)}
                        </div>
                        <p className="mt-1 text-tiny text-muted">
                            Berdasarkan formula standar resep
                        </p>
                    </div>

                    <div className="rounded-card border border-line bg-white p-5 shadow-card">
                        <div className="flex items-center justify-between">
                            <span className="text-label uppercase text-muted">
                                Realisasi Biaya Aktual
                            </span>
                            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-500/10 text-blue-600">
                                <Icon name="cart" className="h-4 w-4" />
                            </span>
                        </div>
                        <div className="mt-2 font-display text-2xl font-bold text-ink">
                            {formatRupiah(totalActualCost)}
                        </div>
                        <p className="mt-1 text-tiny text-muted">
                            Total modal bahan terpakai di dapur
                        </p>
                    </div>

                    <div className="rounded-card border border-line bg-white p-5 shadow-card">
                        <div className="flex items-center justify-between">
                            <span className="text-label uppercase text-muted">
                                Varians Efisiensi Biaya
                            </span>
                            <span
                                className={`flex h-8 w-8 items-center justify-center rounded-lg ${
                                    isSaving
                                        ? 'bg-emerald-100 text-emerald-600'
                                        : 'bg-rose-100 text-rose-600'
                                }`}
                            >
                                <Icon name="bar" className="h-4 w-4" />
                            </span>
                        </div>
                        <div className="mt-2 flex items-baseline gap-2">
                            <span
                                className={`font-display text-2xl font-bold ${
                                    isSaving
                                        ? 'text-emerald-700'
                                        : 'text-rose-700'
                                }`}
                            >
                                {formatSignedRupiah(costVariance)}
                            </span>
                            <span
                                className={`rounded-full px-2 py-0.5 text-tiny font-bold uppercase ${
                                    isSaving
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : 'bg-rose-100 text-rose-800'
                                }`}
                            >
                                {isSaving ? 'Hemat' : 'Boros'}
                            </span>
                        </div>
                        <p className="mt-1 text-tiny text-muted">
                            {isSaving
                                ? 'Efisiensi laba katering optimal'
                                : 'Terjadi pembengkakan pemakaian bahan baku'}
                        </p>
                    </div>
                </div>

                {/* Tabel perbandingan */}
                <Card padding={false} className="overflow-hidden">
                    <div className="border-b border-line px-6 py-5">
                        <h2 className="text-lg font-semibold text-ink">
                            Perbandingan Takaran Fisik &amp; Analisis Biaya
                            Bahan Baku
                        </h2>
                        <p className="mt-0.5 text-small text-muted">
                            Biaya dihitung dari estimasi harga satuan bahan yang
                            dikunci saat pencatatan pemakaian (harga standar
                            bahan atau harga PO diterima terbaru).
                        </p>
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Perbandingan takaran fisik dan analisis biaya bahan baku"
                        className="table-region overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <th
                                        scope="col"
                                        className="w-10 px-4 py-3.5 text-center text-label uppercase text-muted"
                                    >
                                        #
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Bahan Baku
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Takaran Resep
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Pemakaian Riil
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Sisa Layak
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Selisih Fisik
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Harga Satuan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Est. Biaya
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Real. Biaya
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Varians (Rp)
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Monitoring Sisa
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {usages.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={11}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            <p className="font-medium text-ink">
                                                Belum ada pencatatan pemakaian
                                                bahan riil untuk jadwal masak
                                                ini.
                                            </p>
                                            {canManage && (
                                                <AppLink
                                                    href={route(
                                                        'production-plans.material-usages.create',
                                                        plan.id,
                                                    )}
                                                    routeName="production-plans.material-usages.create"
                                                    className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                >
                                                    Input pemakaian bahan riil
                                                    sekarang
                                                </AppLink>
                                            )}
                                        </td>
                                    </tr>
                                ) : (
                                    usages.map((usage, index) => (
                                        <tr
                                            key={usage.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="px-4 py-3.5 text-center text-small text-muted">
                                                {index + 1}
                                            </td>
                                            <td className="px-4 py-3.5 font-medium text-ink">
                                                <div>
                                                    {usage.ingredient_name ??
                                                        '-'}
                                                </div>
                                                {usage.notes && (
                                                    <div className="text-[11px] italic text-muted">
                                                        {usage.notes}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5 text-right font-mono text-small text-ink">
                                                {QTY_FORMAT.format(
                                                    usage.planned_quantity,
                                                )}{' '}
                                                {usage.unit}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5 text-right font-mono text-small font-semibold text-ink">
                                                {QTY_FORMAT.format(
                                                    usage.actual_quantity,
                                                )}{' '}
                                                {usage.unit}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5 text-right font-mono text-xs text-primary">
                                                {QTY_FORMAT.format(
                                                    usage.remaining_quantity,
                                                )}{' '}
                                                {usage.unit}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {usage.difference_quantity >
                                                    0 ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-danger-bg px-2 py-0.5 text-tiny font-medium text-danger-text">
                                                            +
                                                            {QTY_FORMAT.format(
                                                                usage.difference_quantity,
                                                            )}{' '}
                                                            (boros)
                                                        </span>
                                                    ) : usage.difference_quantity <
                                                      0 ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-tiny font-medium text-emerald-700">
                                                            {QTY_FORMAT.format(
                                                                usage.difference_quantity,
                                                            )}{' '}
                                                            (hemat)
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-tiny font-medium text-gray-600">
                                                            Sesuai
                                                        </span>
                                                    )}

                                                    {usage.needs_review && (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-tiny font-semibold text-amber-900">
                                                            Perlu Ditinjau
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5 text-right font-mono text-small text-muted">
                                                {usage.display_unit_cost !==
                                                null ? (
                                                    formatRupiah(
                                                        usage.display_unit_cost,
                                                    )
                                                ) : (
                                                    <span className="rounded-full bg-warning-bg px-2 py-0.5 font-sans text-[11px] font-medium text-warning-text">
                                                        Belum ada harga
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5 text-right font-mono text-small text-ink">
                                                {formatRupiah(
                                                    usage.planned_cost,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3.5 text-right font-mono text-small font-semibold text-ink">
                                                {formatRupiah(
                                                    usage.actual_cost,
                                                )}
                                            </td>
                                            <td
                                                className={`whitespace-nowrap px-4 py-3.5 text-right font-mono text-small font-semibold ${
                                                    usage.cost_difference > 0
                                                        ? 'text-rose-600'
                                                        : usage.cost_difference <
                                                            0
                                                          ? 'text-emerald-600'
                                                          : 'text-muted'
                                                }`}
                                            >
                                                {formatSignedRupiah(
                                                    usage.cost_difference,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-xs">
                                                {usage.remaining_quantity >
                                                0 ? (
                                                    <div className="font-medium text-ink">
                                                        Sisa Tercatat
                                                        (Monitoring)
                                                    </div>
                                                ) : (
                                                    <div className="text-muted">
                                                        Tidak ada sisa
                                                    </div>
                                                )}
                                                <div className="text-muted">
                                                    Dicatat:{' '}
                                                    {usage.recorder_name ?? '-'}
                                                </div>
                                                {usage.return_confirmer && (
                                                    <div className="text-[11px] text-emerald-700">
                                                        Riwayat lama:{' '}
                                                        {usage.return_confirmer}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            {usages.length > 0 && (
                                <tfoot className="border-t-2 border-line bg-slate-50 font-semibold text-ink">
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-3 text-right text-xs uppercase tracking-wider text-muted"
                                        >
                                            Total Biaya Bahan:
                                        </td>
                                        <td className="px-4 py-3 text-right font-mono text-small text-ink">
                                            {formatRupiah(totalPlannedCost)}
                                        </td>
                                        <td className="px-4 py-3 text-right font-mono text-small text-ink">
                                            {formatRupiah(totalActualCost)}
                                        </td>
                                        <td
                                            className={`px-4 py-3 text-right font-mono text-small ${
                                                costVariance > 0
                                                    ? 'text-rose-600'
                                                    : 'text-emerald-600'
                                            }`}
                                        >
                                            {formatSignedRupiah(costVariance)}
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </Card>
            </div>
        </ErpLayout>
    );
}
