import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type {
    ProductionPlanShowProps,
    ProductionPlanStatusValue,
} from '@/types/production';

type BadgeTone = 'primary' | 'warn' | 'danger' | 'gray';

const TONE_CLASSES: Record<BadgeTone, { wrap: string; dot: string }> = {
    primary: { wrap: 'bg-primary/10 text-primary', dot: 'bg-primary' },
    warn: { wrap: 'bg-amber-50 text-amber-800', dot: 'bg-amber-500' },
    danger: {
        wrap: 'bg-danger-bg text-danger-text',
        dot: 'bg-danger-text',
    },
    gray: { wrap: 'bg-gray-100 text-gray-600', dot: 'bg-gray-400' },
};

const STATUS_MAP: Record<ProductionPlanStatusValue, [BadgeTone, string]> = {
    scheduled: ['primary', 'Dijadwalkan'],
    in_progress: ['warn', 'Sedang Dimasak'],
    completed: ['gray', 'Selesai'],
    draft: ['gray', 'Draft'],
    cancelled: ['danger', 'Dibatalkan'],
};

const AVAIL_MAP: Record<string, [BadgeTone, string]> = {
    fulfilled: ['primary', 'Terpenuhi'],
    issued: ['primary', 'Sudah Dikeluarkan'],
    shortage: ['danger', 'Kurang'],
};

const END_MAP: Record<string, [BadgeTone, string]> = {
    safe: ['primary', 'Aman'],
    below_minimum: ['warn', 'Di Bawah Min'],
    at_minimum: ['warn', 'Tepat Min'],
    deficit: ['danger', 'Defisit'],
};

const READY_MAP: Record<string, [BadgeTone, string]> = {
    ready: ['primary', 'Siap Produksi'],
    completed: ['primary', 'Bahan Dikeluarkan'],
    missing_recipe: ['warn', 'Resep Belum Lengkap'],
    procurement_needed: ['danger', 'Perlu Pengadaan'],
};

const INV_MAP: Record<string, [BadgeTone, string]> = {
    safe: ['primary', 'Aman'],
    restock_needed: ['warn', 'Restock'],
    deficit: ['danger', 'Defisit'],
    unverified: ['gray', 'Belum Dapat Dihitung'],
};

function StatusBadge({ tone, label }: { tone: BadgeTone; label: string }) {
    const styles = TONE_CLASSES[tone];
    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-small font-medium ${styles.wrap}`}
        >
            <span className={`h-1.5 w-1.5 rounded-full ${styles.dot}`} />
            {label}
        </span>
    );
}

export default function Show({ plan, calculation }: ProductionPlanShowProps) {
    const { auth } = usePage().props;
    const canManage = Boolean(auth.permissions['production-plans.manage']);
    const canStartCooking = Boolean(
        auth.permissions['production-plans.start-cooking'],
    );
    const canManageRecipes = Boolean(auth.permissions['products.manage']);
    const canManageRealization = Boolean(
        auth.permissions['productions.manage'],
    );

    const [mrDialogOpen, setMrDialogOpen] = useState(false);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [submittingMr, setSubmittingMr] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [startingCooking, setStartingCooking] = useState(false);

    const summary = calculation.summary;
    const materialsAlreadyIssued = Boolean(summary.materials_already_issued);
    const hasMissingRecipes =
        plan.missing_recipes.length > 0 || calculation.items.length === 0;
    const isPlanDone = plan.status === 'completed';
    const isPlanCooking = plan.status === 'in_progress';

    const statusBadge = STATUS_MAP[plan.status] ?? ['gray', plan.status];
    const readinessBadge = READY_MAP[summary.production_readiness.status] ?? [
        'gray',
        'Perlu Verifikasi',
    ];
    const inventoryBadge = INV_MAP[summary.inventory_condition.status] ?? [
        'gray',
        'Perlu Verifikasi',
    ];

    const handleSubmitMr = () => {
        setSubmittingMr(true);
        router.post(
            route('production-plans.material-requests.store', plan.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setSubmittingMr(false);
                    setMrDialogOpen(false);
                },
            },
        );
    };

    const handleDeletePlan = () => {
        setDeleting(true);
        router.delete(route('production-plans.destroy', plan.id), {
            onFinish: () => {
                setDeleting(false);
                setDeleteDialogOpen(false);
            },
        });
    };

    const handleStartCooking = () => {
        setStartingCooking(true);
        router.post(
            route('production-plans.start-cooking', plan.id),
            {},
            {
                onFinish: () => setStartingCooking(false),
            },
        );
    };

    return (
        <ErpLayout title={`Detail Rencana Produksi ${plan.plan_number}`}>
            {/* Header */}
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('production-plans.index')}
                            routeName="production-plans.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Rencana Produksi
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Rencana</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {plan.plan_number}
                        </h1>
                        <StatusBadge
                            tone={statusBadge[0]}
                            label={statusBadge[1]}
                        />
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <AppLink
                        href={route('production-plans.index')}
                        routeName="production-plans.index"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        <span>Kembali ke Daftar</span>
                    </AppLink>

                    {canManage && plan.can_edit && (
                        <AppLink
                            href={route('production-plans.edit', plan.id)}
                            routeName="production-plans.edit"
                            className="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                        >
                            Edit Rencana
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                {/* Peringatan resep belum lengkap */}
                {plan.missing_recipes.length > 0 && (
                    <div
                        className="rounded-input border border-amber-200 bg-amber-50 p-4"
                        role="alert"
                    >
                        <p className="text-body font-semibold text-amber-900">
                            Komposisi resep belum lengkap
                        </p>
                        <p className="mt-0.5 text-small text-amber-800">
                            Terdapat {plan.missing_recipes.length} menu yang
                            belum memiliki resep bahan baku, sehingga kebutuhan
                            bahan belum dapat dihitung otomatis.
                        </p>
                        <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-small font-medium">
                            {plan.missing_recipes.map((missing) =>
                                canManageRecipes ? (
                                    <AppLink
                                        key={missing.product_id}
                                        href={route(
                                            'products.recipe.edit',
                                            missing.product_id,
                                        )}
                                        routeName="products.recipe.edit"
                                        className="text-amber-900 underline"
                                    >
                                        Racik resep: {missing.product_name}
                                    </AppLink>
                                ) : (
                                    <span
                                        key={missing.product_id}
                                        className="text-amber-900"
                                    >
                                        Resep belum diracik Produksi:{' '}
                                        {missing.product_name}
                                    </span>
                                ),
                            )}
                        </div>
                    </div>
                )}

                {/* Alur permintaan bahan */}
                <Card className="w-full">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-lg font-semibold text-ink">
                                    Alur Permintaan Bahan Baku Gudang
                                </h2>
                                {plan.pending_mr ? (
                                    <StatusBadge
                                        tone={
                                            plan.pending_mr.tone === 'info'
                                                ? 'primary'
                                                : 'warn'
                                        }
                                        label={`${plan.pending_mr.status_label} (${plan.pending_mr.code})`}
                                    />
                                ) : plan.approved_mr ? (
                                    <StatusBadge
                                        tone="primary"
                                        label={`Terpenuhi (${plan.approved_mr.code})`}
                                    />
                                ) : plan.rejected_mr ? (
                                    <StatusBadge
                                        tone="danger"
                                        label={`Permintaan terakhir ditolak (${plan.rejected_mr.code})`}
                                    />
                                ) : (
                                    <StatusBadge
                                        tone="gray"
                                        label="Belum diajukan ke gudang"
                                    />
                                )}
                            </div>
                            <p className="mt-1 text-small text-muted">
                                {plan.pending_mr ? (
                                    'Permintaan bahan telah terkirim. Petugas gudang sedang memeriksa ketersediaan stok fisik.'
                                ) : plan.approved_mr ? (
                                    'Bahan baku telah diserahkan oleh gudang dan transaksi stok keluar telah dicatat.'
                                ) : plan.rejected_mr ? (
                                    <>
                                        Permintaan {plan.rejected_mr.code}{' '}
                                        ditolak gudang:{' '}
                                        <strong>
                                            {plan.rejected_mr
                                                .rejection_reason ?? '-'}
                                        </strong>
                                        .{' '}
                                        <AppLink
                                            href={route(
                                                'material-requests.show',
                                                plan.rejected_mr.id,
                                            )}
                                            routeName="material-requests.show"
                                            className="ml-1 font-medium text-primary underline"
                                        >
                                            Lihat detail penolakan
                                        </AppLink>
                                    </>
                                ) : (
                                    'Dapur belum mengirim permintaan bahan resmi. Ajukan ke gudang berdasarkan racikan resep menu.'
                                )}
                            </p>
                        </div>

                        <div className="shrink-0 text-small font-medium">
                            {plan.pending_mr ? (
                                <AppLink
                                    href={route(
                                        'material-requests.show',
                                        plan.pending_mr.id,
                                    )}
                                    routeName="material-requests.show"
                                    className="text-primary transition hover:text-primary-dark"
                                >
                                    Pantau verifikasi gudang
                                </AppLink>
                            ) : plan.approved_mr ? (
                                <AppLink
                                    href={route(
                                        'material-requests.show',
                                        plan.approved_mr.id,
                                    )}
                                    routeName="material-requests.show"
                                    className="text-primary transition hover:text-primary-dark"
                                >
                                    Lihat bukti serah terima
                                </AppLink>
                            ) : canManage &&
                              plan.can_submit_mr &&
                              hasMissingRecipes ? (
                                <div className="flex flex-col items-start gap-1 sm:items-end">
                                    <button
                                        type="button"
                                        disabled
                                        className="inline-flex cursor-not-allowed items-center justify-center gap-2 rounded-lg bg-gray-200 px-4 py-2 text-sm font-medium text-gray-500"
                                    >
                                        Ajukan ke Gudang
                                    </button>
                                    <span className="text-xs text-amber-800">
                                        Lengkapi resep seluruh menu terlebih
                                        dahulu.
                                    </span>
                                </div>
                            ) : canManage && plan.can_submit_mr ? (
                                <Button
                                    type="button"
                                    onClick={() => setMrDialogOpen(true)}
                                >
                                    Ajukan ke Gudang
                                </Button>
                            ) : null}
                        </div>
                    </div>
                </Card>

                {/* Mulai masak */}
                {plan.status === 'scheduled' && canStartCooking && (
                    <Card className="w-full border-primary/20 bg-primary/5">
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-lg font-semibold text-ink">
                                        Siap Mulai Memasak
                                    </h2>
                                    <StatusBadge
                                        tone="primary"
                                        label="Dijadwalkan"
                                    />
                                </div>
                                <p className="mt-1 text-small text-muted">
                                    Bahan baku sudah diverifikasi dan status
                                    rencana berada di{' '}
                                    <strong>Dijadwalkan</strong>. Pindahkan ke
                                    tahap <strong>Sedang Dimasak</strong> untuk
                                    langsung mengisi Realisasi Masak.
                                </p>
                            </div>

                            <Button
                                type="button"
                                loading={startingCooking}
                                loadingText="Memproses..."
                                onClick={handleStartCooking}
                                className="shrink-0 font-semibold"
                            >
                                <span>
                                    Mulai Masak &amp; Pindahkan ke Realisasi
                                </span>
                                <Icon name="arrow" className="h-4 w-4" />
                            </Button>
                        </div>
                    </Card>
                )}

                {/* Realisasi masak */}
                {(isPlanCooking || isPlanDone) && (
                    <Card className="w-full">
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-lg font-semibold text-ink">
                                        Realisasi Masak Dapur
                                    </h2>
                                    {isPlanDone ? (
                                        <StatusBadge
                                            tone="primary"
                                            label={`Selesai (${plan.total_actual}/${plan.total_planned} porsi)`}
                                        />
                                    ) : plan.total_actual > 0 ? (
                                        <StatusBadge
                                            tone="warn"
                                            label={`Parsial (${plan.total_actual}/${plan.total_planned} porsi, ${plan.realize_percent}%)`}
                                        />
                                    ) : (
                                        <StatusBadge
                                            tone="gray"
                                            label="Belum dicatat"
                                        />
                                    )}
                                </div>
                                <p className="mt-1 text-small text-muted">
                                    {isPlanDone
                                        ? 'Seluruh menu telah selesai dimasak memenuhi target.'
                                        : plan.total_actual > 0
                                          ? 'Dapur telah mencatat sebagian hasil masakan. Masih ada menu yang belum memenuhi target.'
                                          : 'Petugas dapur dapat menginput porsi matang aktual per menu.'}
                                </p>
                            </div>

                            {isPlanCooking && canManageRealization && (
                                <AppLink
                                    href={route(
                                        'production-plans.realization.create',
                                        plan.id,
                                    )}
                                    routeName="production-plans.realization.create"
                                    className="shrink-0 text-small font-medium text-primary transition hover:text-primary-dark"
                                >
                                    {plan.total_actual > 0
                                        ? 'Perbarui realisasi dapur'
                                        : 'Input realisasi masak'}
                                </AppLink>
                            )}
                        </div>
                    </Card>
                )}

                {/* Informasi utama */}
                <Card className="w-full sm:p-8">
                    <div className="flex flex-col gap-3 border-b border-line pb-4 md:flex-row md:items-center md:justify-between">
                        <p className="text-small text-muted">
                            Dibuat{' '}
                            <span className="font-medium text-ink">
                                {plan.created_at_relative ?? '-'}
                            </span>
                        </p>

                        {canManage && plan.can_delete && (
                            <button
                                type="button"
                                onClick={() => setDeleteDialogOpen(true)}
                                className="self-start text-small font-medium text-danger-text transition hover:underline md:self-auto"
                            >
                                Hapus Rencana
                            </button>
                        )}
                    </div>

                    <dl className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Tanggal Perencanaan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.plan_date_formatted ?? '-'}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Jadwal Masak
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.production_date_formatted ?? '-'}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Total Target Produksi
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.total_planned.toLocaleString('id-ID')}{' '}
                                porsi{' '}
                                <span className="font-normal text-muted">
                                    ({plan.details.length} menu)
                                </span>
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Penanggung Jawab
                            </dt>
                            <dd className="mt-1.5 truncate text-body font-medium text-ink">
                                {plan.creator_name}
                            </dd>
                        </div>

                        {plan.catering_order && (
                            <div className="rounded-input border border-primary/20 bg-primary/5 p-4 md:col-span-2 lg:col-span-4">
                                <dt className="text-label uppercase text-muted">
                                    Referensi Pesanan Catering
                                </dt>
                                <dd className="mt-1.5 flex flex-wrap items-center gap-2 text-body font-medium text-ink">
                                    <AppLink
                                        href={route(
                                            'catering-orders.show',
                                            plan.catering_order.id,
                                        )}
                                        routeName="catering-orders.show"
                                        className="text-primary hover:underline"
                                    >
                                        {plan.catering_order.order_number}
                                    </AppLink>
                                    <span className="text-muted">&middot;</span>
                                    <span>
                                        {plan.catering_order.customer_name}
                                    </span>
                                    {plan.catering_order
                                        .delivery_date_formatted && (
                                        <span className="text-small text-muted">
                                            (Kirim{' '}
                                            {
                                                plan.catering_order
                                                    .delivery_date_formatted
                                            }
                                            )
                                        </span>
                                    )}
                                </dd>
                            </div>
                        )}

                        {plan.notes && (
                            <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2 lg:col-span-4">
                                <dt className="text-label uppercase text-muted">
                                    Catatan Operasional &amp; Instruksi Khusus
                                </dt>
                                <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-ink">
                                    {plan.notes}
                                </dd>
                            </div>
                        )}
                    </dl>
                </Card>

                {/* Rincian menu */}
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-2 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold text-ink">
                                Rincian Menu Hidangan &amp; Target Porsi
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Daftar hidangan yang harus diproduksi oleh tim
                                dapur.
                            </p>
                        </div>
                        <span className="text-small text-muted">
                            <span className="font-medium text-ink">
                                {plan.details.length}
                            </span>{' '}
                            menu terdaftar
                        </span>
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Rincian menu hidangan dan target porsi"
                        className="table-region overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <th
                                        scope="col"
                                        className="w-12 px-6 py-3.5 text-center text-label uppercase text-muted"
                                    >
                                        No.
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Menu Makanan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Status Resep
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Target Porsi
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Catatan Khusus
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {plan.details.map((detail, index) => (
                                    <tr
                                        key={detail.id}
                                        className="transition hover:bg-primary/5"
                                    >
                                        <td className="px-6 py-4 text-center text-small text-muted">
                                            {index + 1}
                                        </td>
                                        <td className="px-6 py-4">
                                            {detail.has_product ? (
                                                <>
                                                    <AppLink
                                                        href={route(
                                                            'products.show',
                                                            detail.product_id,
                                                        )}
                                                        routeName="products.show"
                                                        className="font-medium text-ink transition hover:text-primary"
                                                    >
                                                        {detail.product_name}
                                                    </AppLink>
                                                    <div className="text-small text-muted">
                                                        {formatRupiah(
                                                            detail.selling_price,
                                                        )}{' '}
                                                        / {detail.product_unit}
                                                    </div>
                                                </>
                                            ) : (
                                                <>
                                                    <span className="font-medium text-ink">
                                                        {detail.product_name}
                                                    </span>
                                                    <div className="text-small text-muted">
                                                        {formatRupiah(
                                                            detail.selling_price,
                                                        )}{' '}
                                                        / {detail.product_unit}
                                                    </div>
                                                </>
                                            )}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4">
                                            {detail.recipe_items_count > 0 ? (
                                                <StatusBadge
                                                    tone="primary"
                                                    label={`${detail.recipe_items_count} bahan terhubung`}
                                                />
                                            ) : (
                                                <StatusBadge
                                                    tone="warn"
                                                    label="Belum ada resep"
                                                />
                                            )}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-right font-medium text-ink">
                                            {detail.planned_quantity.toLocaleString(
                                                'id-ID',
                                            )}{' '}
                                            porsi
                                        </td>
                                        <td className="max-w-xs truncate px-6 py-4 text-small text-muted">
                                            {detail.notes || '-'}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                                            {detail.has_product &&
                                                canManageRecipes && (
                                                    <AppLink
                                                        href={route(
                                                            'products.recipe.edit',
                                                            detail.product_id,
                                                        )}
                                                        routeName="products.recipe.edit"
                                                        className="text-primary transition hover:text-primary-dark"
                                                    >
                                                        Kelola Resep
                                                    </AppLink>
                                                )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t border-line bg-primary/5">
                                <tr>
                                    <td
                                        colSpan={3}
                                        className="px-6 py-4 text-right text-label uppercase text-muted"
                                    >
                                        Total Porsi Keseluruhan
                                    </td>
                                    <td className="px-6 py-4 text-right text-lg font-semibold text-primary">
                                        {plan.total_planned.toLocaleString(
                                            'id-ID',
                                        )}{' '}
                                        porsi
                                    </td>
                                    <td colSpan={2} />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </Card>

                {/* Kalkulasi logistik */}
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-4 border-b border-line px-6 py-5 sm:flex-row sm:items-start sm:justify-between">
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-lg font-semibold text-ink">
                                    Kalkulasi Kebutuhan Bahan Baku &amp; Stok
                                    Gudang
                                </h2>
                                {hasMissingRecipes ? (
                                    <StatusBadge
                                        tone="warn"
                                        label="Belum siap: resep menu belum lengkap"
                                    />
                                ) : materialsAlreadyIssued ? (
                                    <StatusBadge
                                        tone="primary"
                                        label="Bahan sudah dikeluarkan — saldo akhir aktual"
                                    />
                                ) : summary.shortage_count > 0 ? (
                                    <StatusBadge
                                        tone="danger"
                                        label={`Perlu pengadaan: ${summary.shortage_count} bahan kurang`}
                                    />
                                ) : summary.below_minimum_count > 0 ? (
                                    <StatusBadge
                                        tone="warn"
                                        label={`Restock: ${summary.below_minimum_count} bahan di bawah minimum`}
                                    />
                                ) : (
                                    <StatusBadge
                                        tone="primary"
                                        label="Kebutuhan terpenuhi & stok aman"
                                    />
                                )}
                            </div>
                            <p className="mt-1 max-w-3xl text-small text-muted">
                                {materialsAlreadyIssued
                                    ? 'Bahan baku untuk rencana ini telah dikeluarkan oleh gudang; kolom proyeksi akhir menampilkan saldo stok aktual pasca-pengeluaran.'
                                    : 'Dihitung otomatis dari target porsi dikali takaran resep, diagregasikan antar-menu, lalu dibandingkan dengan stok gudang.'}
                            </p>
                        </div>

                        <AppLink
                            href={route(
                                'production-plans.ingredients',
                                plan.id,
                            )}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="shrink-0 whitespace-nowrap text-small font-medium text-primary transition hover:text-primary-dark"
                        >
                            Lihat &amp; cetak lembar kerja bahan
                        </AppLink>
                    </div>

                    <div className="border-b border-line bg-primary/5 p-6">
                        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                            <div className="rounded-input border border-line bg-white p-3.5">
                                <dt className="text-label uppercase text-muted">
                                    Total Bahan
                                </dt>
                                <dd className="mt-1 text-body font-semibold text-ink">
                                    {summary.total_ingredients} item
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-white p-3.5">
                                <dt className="text-label uppercase text-muted">
                                    Terpenuhi
                                </dt>
                                <dd className="mt-1 text-body font-semibold text-primary">
                                    {summary.fulfilled_count} item
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-white p-3.5">
                                <dt className="text-label uppercase text-muted">
                                    Kurang
                                </dt>
                                <dd
                                    className={`mt-1 text-body font-semibold ${
                                        summary.shortage_count > 0
                                            ? 'text-danger-text'
                                            : 'text-ink'
                                    }`}
                                >
                                    {summary.shortage_count} item
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-white p-3.5">
                                <dt className="text-label uppercase text-muted">
                                    &le; Min Stok
                                </dt>
                                <dd
                                    className={`mt-1 text-body font-semibold ${
                                        summary.below_minimum_count > 0
                                            ? 'text-amber-700'
                                            : 'text-ink'
                                    }`}
                                >
                                    {summary.below_minimum_count} item
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-white p-3.5">
                                <dt className="mb-1 text-label uppercase text-muted">
                                    Kesiapan
                                </dt>
                                <dd>
                                    <StatusBadge
                                        tone={readinessBadge[0]}
                                        label={readinessBadge[1]}
                                    />
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-white p-3.5">
                                <dt className="mb-1 text-label uppercase text-muted">
                                    Stok Akhir
                                </dt>
                                <dd>
                                    <StatusBadge
                                        tone={inventoryBadge[0]}
                                        label={inventoryBadge[1]}
                                    />
                                </dd>
                            </div>
                        </dl>
                    </div>

                    {summary.has_shortage && (
                        <div
                            className="mx-6 mt-5 rounded-input border border-danger-text/20 bg-danger-bg p-4 text-danger-text"
                            role="alert"
                        >
                            <p className="text-body font-semibold">
                                Kekurangan kebutuhan produksi (perlu pengadaan)
                            </p>
                            <p className="mt-0.5 text-small">
                                Terdapat {summary.shortage_count} jenis bahan
                                baku dengan stok gudang yang tidak mencukupi.
                                Koordinasikan pengadaan dengan tim gudang
                                sebelum jadwal produksi dimulai.
                            </p>
                        </div>
                    )}

                    {summary.has_restock_warning && !summary.has_shortage && (
                        <div
                            className="mx-6 mt-5 rounded-input border border-amber-200 bg-amber-50 p-4 text-amber-800"
                            role="alert"
                        >
                            <p className="text-body font-semibold">
                                Restock persediaan gudang (batas minimum
                                tercapai)
                            </p>
                            <p className="mt-0.5 text-small">
                                Kebutuhan produksi terpenuhi, namun proyeksi
                                stok akhir pada {summary.below_minimum_count}{' '}
                                jenis bahan berada pada atau di bawah batas
                                minimum. Segera jadwalkan pembelian ulang.
                            </p>
                        </div>
                    )}

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Kalkulasi kebutuhan bahan baku dan stok gudang"
                        className="table-region mt-5 overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <th
                                        scope="col"
                                        className="w-12 px-4 py-3.5 text-center text-label uppercase text-muted"
                                    >
                                        No.
                                    </th>
                                    <th
                                        scope="col"
                                        className="min-w-[200px] px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Bahan Baku &amp; Kategori
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Kebutuhan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Stok Aktual
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Proyeksi Akhir
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Kekurangan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Min Stok
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Saran Permintaan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Kebutuhan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Stok Akhir
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {calculation.items.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={10}
                                            className="px-6 py-10 text-center text-muted"
                                        >
                                            Belum ada kebutuhan bahan baku yang
                                            dapat dihitung. Pastikan setiap menu
                                            sudah memiliki komposisi resep bahan
                                            baku.
                                        </td>
                                    </tr>
                                ) : (
                                    calculation.items.map((item, index) => {
                                        const avail = AVAIL_MAP[
                                            item.availability_status
                                        ] ?? ['gray', 'Perlu Verifikasi'];
                                        const ending = END_MAP[
                                            item.ending_stock_status
                                        ] ?? ['gray', 'Perlu Verifikasi'];

                                        return (
                                            <tr
                                                key={`${item.ingredient_id}-${index}`}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="px-4 py-4 text-center text-small text-muted">
                                                    {index + 1}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <p className="font-medium text-ink">
                                                        {item.ingredient_name}
                                                    </p>
                                                    <p className="text-small text-muted">
                                                        {
                                                            item.ingredient_category
                                                        }{' '}
                                                        &middot; {item.unit}
                                                    </p>
                                                    {item.has_unit_mismatch && (
                                                        <p className="text-small text-amber-700">
                                                            Satuan resep
                                                            dikonversi ke satuan
                                                            stok
                                                        </p>
                                                    )}
                                                    <div className="mt-1 space-y-0.5 text-small text-muted">
                                                        {item.menu_breakdown.map(
                                                            (menu, mIdx) => (
                                                                <div
                                                                    key={`${item.ingredient_id}-mb-${mIdx}`}
                                                                >
                                                                    {
                                                                        menu.product_name
                                                                    }{' '}
                                                                    &mdash;{' '}
                                                                    {
                                                                        menu.planned_quantity
                                                                    }{' '}
                                                                    porsi &rarr;{' '}
                                                                    {
                                                                        menu.display_subtotal
                                                                    }
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4 text-right font-medium text-ink">
                                                    {item.formatted_required}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4 text-right text-ink">
                                                    {
                                                        item.formatted_current_stock
                                                    }
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4 text-right font-medium">
                                                    {item.projected_ending_stock !==
                                                    null ? (
                                                        <span
                                                            className={
                                                                item.projected_ending_stock >
                                                                item.minimum_stock
                                                                    ? 'text-ink'
                                                                    : item.projected_ending_stock >=
                                                                        0
                                                                      ? 'text-amber-700'
                                                                      : 'text-danger-text'
                                                            }
                                                        >
                                                            {
                                                                item.formatted_projected_ending_stock
                                                            }
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted">
                                                            -
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4 text-right font-medium">
                                                    {item.production_shortage !==
                                                        null &&
                                                    item.production_shortage >
                                                        0 ? (
                                                        <span className="text-danger-text">
                                                            {
                                                                item.formatted_production_shortage
                                                            }
                                                        </span>
                                                    ) : item.production_shortage !==
                                                      null ? (
                                                        <span className="text-muted">
                                                            0 {item.unit}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted">
                                                            -
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4 text-right text-muted">
                                                    {
                                                        item.formatted_minimum_stock
                                                    }
                                                </td>
                                                <td
                                                    className={`whitespace-nowrap px-3 py-4 text-right font-medium ${
                                                        (item.suggested_request_quantity ??
                                                            0) > 0
                                                            ? 'text-primary'
                                                            : 'text-muted'
                                                    }`}
                                                >
                                                    {item.formatted_suggested_request ??
                                                        `0 ${item.unit}`}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4">
                                                    <StatusBadge
                                                        tone={avail[0]}
                                                        label={avail[1]}
                                                    />
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-4">
                                                    <StatusBadge
                                                        tone={ending[0]}
                                                        label={ending[1]}
                                                    />
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>

            <ConfirmDialog
                open={mrDialogOpen}
                loading={submittingMr}
                tone="primary"
                eyebrow="Ajukan ke gudang"
                title="Ajukan permintaan bahan?"
                subjectLabel="Rencana"
                subject={plan.plan_number}
                message="Kirimkan daftar kebutuhan bahan rencana produksi ini ke bagian gudang?"
                confirmLabel="Ya, Ajukan"
                onCancel={() => setMrDialogOpen(false)}
                onConfirm={handleSubmitMr}
            />

            <ConfirmDialog
                open={deleteDialogOpen}
                loading={deleting}
                tone="danger"
                eyebrow="Hapus rencana produksi"
                title="Hapus rencana produksi ini?"
                subjectLabel="Rencana"
                subject={plan.plan_number}
                message="Apakah Anda yakin ingin menghapus rencana produksi ini?"
                detail="Aksi ini tidak dapat dibatalkan."
                confirmLabel="Ya, Hapus Rencana"
                onCancel={() => setDeleteDialogOpen(false)}
                onConfirm={handleDeletePlan}
            />
        </ErpLayout>
    );
}
