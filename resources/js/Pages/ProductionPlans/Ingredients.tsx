import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type {
    ProductionPlanIngredientsProps,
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
    safe: ['primary', 'Persediaan Aman'],
    restock_needed: ['warn', 'Restock Diperlukan'],
    deficit: ['danger', 'Defisit Stok'],
    unverified: ['gray', 'Belum Dapat Dihitung'],
};

const PRINT_STYLES = `
.print-header-block, .print-only { display: none; }

@media print {
    nav, header, aside, .no-print, button,
    a[href^="http"]:after, a[href]:after {
        display: none !important;
        content: "" !important;
    }

    .print-header-block, .print-only { display: block !important; }

    @page { size: A4 portrait; margin: 8mm 10mm 10mm 10mm; }

    html, body, .min-h-screen, main {
        background: #ffffff !important;
        color: #0f172a !important;
        font-size: 8pt !important;
        line-height: 1.25 !important;
        padding: 0 !important;
        margin: 0 !important;
        box-shadow: none !important;
        width: 100% !important;
    }

    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }

    .summary-cards-container {
        display: grid !important;
        grid-template-columns: repeat(3, 1fr) !important;
        gap: 6px !important;
        margin-bottom: 6px !important;
    }
    .summary-card {
        padding: 4px 6px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 4px !important;
        background-color: #ffffff !important;
    }
    .summary-card .card-label { font-size: 6.5pt !important; line-height: 1.1 !important; }
    .summary-card .card-value { font-size: 11pt !important; margin-top: 2px !important; }

    .table-container {
        overflow: visible !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 4px !important;
    }
    .overflow-x-auto { overflow: visible !important; }

    .ingredients-table {
        width: 100% !important;
        table-layout: fixed !important;
        border-collapse: collapse !important;
        font-size: 7.5pt !important;
    }
    .ingredients-table thead { display: table-header-group !important; }
    .ingredients-table tr { page-break-inside: avoid !important; break-inside: avoid !important; }
    .ingredients-table th,
    .ingredients-table td {
        border: 1px solid #cbd5e1 !important;
        padding: 3px 4px !important;
        word-wrap: break-word !important;
        overflow-wrap: break-word !important;
        white-space: normal !important;
    }
    .ingredients-table th {
        background-color: #f1f5f9 !important;
        color: #0f172a !important;
        font-weight: 700 !important;
        font-size: 7pt !important;
        line-height: 1.15 !important;
    }

    .col-no { width: 4% !important; }
    .col-name { width: 30% !important; }
    .col-req { width: 9.5% !important; }
    .col-stock { width: 9% !important; }
    .col-proj { width: 9.5% !important; }
    .col-short { width: 9.5% !important; }
    .col-min { width: 8.5% !important; }
    .col-status-req { width: 9.5% !important; }
    .col-status-end { width: 10.5% !important; }

    .signature-section {
        margin-top: 10px !important;
        padding-top: 6px !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }
    .signature-grid {
        display: flex !important;
        flex-direction: row !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 16px !important;
    }
    .sig-box { flex: 1 1 0% !important; text-align: center !important; }
    .sig-title { font-size: 7.5pt !important; margin-bottom: 38px !important; display: block !important; }
    .sig-line { width: 140px !important; margin: 0 auto 3px auto !important; border-bottom: 1px solid #475569 !important; }
    .sig-sub, .sig-name { font-size: 7pt !important; display: block !important; }
}
`;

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

export default function Ingredients({
    plan,
    calculation,
    printedAt,
    defaultSignatures,
}: ProductionPlanIngredientsProps) {
    const { auth } = usePage().props;
    const canManage = Boolean(auth.permissions['production-plans.manage']);

    const [staffGudang, setStaffGudang] = useState(
        defaultSignatures.staffGudang ?? '',
    );
    const [timDapur, setTimDapur] = useState(defaultSignatures.timDapur ?? '');
    const [kepalaProduksi, setKepalaProduksi] = useState(
        defaultSignatures.kepalaProduksi ?? '',
    );
    const [mrDialogOpen, setMrDialogOpen] = useState(false);
    const [submittingMr, setSubmittingMr] = useState(false);

    const summary = calculation.summary;
    const unverifiedCount = calculation.items.filter(
        (item) =>
            item.availability_status === 'unverified' ||
            item.current_stock === null,
    ).length;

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

    return (
        <ErpLayout title={`Lembar Kerja Bahan ${plan.plan_number}`}>
            <style>{PRINT_STYLES}</style>

            {/* Header (disembunyikan saat cetak) */}
            <div className="mb-6 flex flex-col gap-4 print:hidden sm:flex-row sm:items-center sm:justify-between">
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
                        <span className="text-primary">Lembar Kerja Bahan</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Lembar Kerja Bahan Baku
                        </h1>
                        <StatusBadge
                            tone={statusBadge[0]}
                            label={statusBadge[1]}
                        />
                    </div>
                    <p className="mt-1 text-small text-muted">
                        No. rencana {plan.plan_number}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <AppLink
                        href={route('production-plans.show', plan.id)}
                        routeName="production-plans.show"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        Kembali ke Detail
                    </AppLink>

                    {canManage &&
                        (plan.pending_mr ? (
                            <AppLink
                                href={route(
                                    'material-requests.show',
                                    plan.pending_mr.id,
                                )}
                                routeName="material-requests.show"
                                className="text-small font-medium text-amber-700 transition hover:underline"
                            >
                                Menunggu Gudang ({plan.pending_mr.code})
                            </AppLink>
                        ) : plan.approved_mr ? (
                            <AppLink
                                href={route(
                                    'material-requests.show',
                                    plan.approved_mr.id,
                                )}
                                routeName="material-requests.show"
                                className="text-small font-medium text-primary transition hover:text-primary-dark"
                            >
                                Stok Dikeluarkan ({plan.approved_mr.code})
                            </AppLink>
                        ) : (
                            <button
                                type="button"
                                onClick={() => setMrDialogOpen(true)}
                                className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-primary transition hover:bg-primary/5"
                            >
                                Ajukan ke Gudang
                            </button>
                        ))}

                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex cursor-pointer items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                    >
                        <Icon name="printer" className="h-4 w-4" />
                        <span>Cetak / Simpan PDF</span>
                    </button>
                </div>
            </div>

            <div className="space-y-6 print:space-y-3">
                <div className="print:hidden">
                    <FlashAlert />
                </div>

                {/* Kop formal (hanya saat cetak) */}
                <div className="print-header-block mb-3 border-b-2 border-gray-900 pb-3">
                    <div className="flex items-start justify-between">
                        <div>
                            <div className="text-xl font-black uppercase leading-tight tracking-tight text-gray-900">
                                FOODFLOW CATERING
                            </div>
                            <p className="mt-0.5 text-[11px] font-bold uppercase tracking-wide text-gray-700">
                                LEMBAR KERJA BAHAN BAKU PRODUKSI &amp; LOGISTIK
                                GUDANG (MRP)
                            </p>
                        </div>
                        <div className="text-right">
                            <div className="text-sm font-bold text-gray-900">
                                No. {plan.plan_number}
                            </div>
                            <div className="text-[10px] text-gray-500">
                                Tanggal Cetak: {printedAt}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Informasi rencana */}
                <Card className="plan-info-card w-full sm:p-8">
                    <dl className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                No. Rencana
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.plan_number}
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
                                Total Target Porsi
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.total_planned.toLocaleString('id-ID')}{' '}
                                porsi
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Penanggung Jawab
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {plan.creator_name}
                            </dd>
                        </div>
                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2 lg:col-span-4">
                            <dt className="text-label uppercase text-muted">
                                Catatan &amp; Instruksi Khusus
                            </dt>
                            <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-ink">
                                {plan.notes ||
                                    'Tidak ada catatan atau instruksi khusus.'}
                            </dd>
                        </div>
                    </dl>
                </Card>

                {/* 6 kartu ringkasan */}
                <div className="summary-cards-container grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div className="summary-card rounded-input border border-line bg-white p-4">
                        <span className="card-label block text-label uppercase text-muted">
                            Total Bahan
                        </span>
                        <div className="card-value mt-2 text-xl font-semibold text-ink">
                            {summary.total_ingredients}{' '}
                            <span className="text-small font-normal text-muted">
                                item
                            </span>
                        </div>
                    </div>
                    <div className="summary-card rounded-input border border-line bg-white p-4">
                        <span className="card-label block text-label uppercase text-muted">
                            Terpenuhi
                        </span>
                        <div className="card-value mt-2 text-xl font-semibold text-primary">
                            {summary.fulfilled_count}{' '}
                            <span className="text-small font-normal text-muted">
                                item
                            </span>
                        </div>
                    </div>
                    <div className="summary-card rounded-input border border-line bg-white p-4">
                        <span className="card-label block text-label uppercase text-muted">
                            Kurang
                        </span>
                        <div
                            className={`card-value mt-2 text-xl font-semibold ${
                                summary.shortage_count > 0
                                    ? 'text-danger-text'
                                    : 'text-ink'
                            }`}
                        >
                            {summary.shortage_count}{' '}
                            <span className="text-small font-normal text-muted">
                                item
                            </span>
                        </div>
                    </div>
                    <div className="summary-card rounded-input border border-line bg-white p-4">
                        <span className="card-label block text-label uppercase text-muted">
                            &le; Min Stok
                        </span>
                        <div
                            className={`card-value mt-2 text-xl font-semibold ${
                                summary.below_minimum_count > 0
                                    ? 'text-amber-700'
                                    : 'text-ink'
                            }`}
                        >
                            {summary.below_minimum_count}{' '}
                            <span className="text-small font-normal text-muted">
                                item
                            </span>
                        </div>
                    </div>
                    <div className="summary-card rounded-input border border-line bg-white p-4">
                        <span className="card-label block text-label uppercase text-muted">
                            Kesiapan
                        </span>
                        <div className="mt-2">
                            <StatusBadge
                                tone={readinessBadge[0]}
                                label={readinessBadge[1]}
                            />
                        </div>
                    </div>
                    <div className="summary-card rounded-input border border-line bg-white p-4">
                        <span className="card-label block text-label uppercase text-muted">
                            Stok Akhir
                        </span>
                        <div className="mt-2">
                            <StatusBadge
                                tone={inventoryBadge[0]}
                                label={inventoryBadge[1]}
                            />
                        </div>
                    </div>
                </div>

                {/* Peringatan */}
                {summary.has_shortage && (
                    <div
                        className="print-alert rounded-input border border-danger-text/20 bg-danger-bg p-4 text-danger-text"
                        role="alert"
                    >
                        <p className="text-body font-semibold">
                            Kekurangan kebutuhan produksi (perlu pengadaan)
                        </p>
                        <p className="mt-0.5 text-small">
                            Terdapat {summary.shortage_count} jenis bahan baku
                            yang stok aktualnya kurang dari kebutuhan. Tim
                            gudang harus segera melakukan pengadaan sebelum
                            jadwal masak dimulai.
                        </p>
                    </div>
                )}

                {summary.has_restock_warning && !summary.has_shortage && (
                    <div
                        className="print-alert rounded-input border border-amber-200 bg-amber-50 p-4 text-amber-800"
                        role="alert"
                    >
                        <p className="text-body font-semibold">
                            Restock persediaan gudang (batas minimum tercapai)
                        </p>
                        <p className="mt-0.5 text-small">
                            Kebutuhan produksi terpenuhi, namun proyeksi stok
                            akhir pada {summary.below_minimum_count} jenis bahan
                            akan mencapai atau berada di bawah batas minimum.
                            Segera jadwalkan pembelian ulang.
                        </p>
                    </div>
                )}

                {unverifiedCount > 0 && (
                    <div
                        className="print-alert rounded-input border border-line bg-primary/5 p-4 text-muted"
                        role="alert"
                    >
                        <p className="text-body font-semibold text-ink">
                            Verifikasi data stok gudang diperlukan
                        </p>
                        <p className="mt-0.5 text-small">
                            Terdapat {unverifiedCount} jenis bahan baku dengan
                            data persediaan yang belum tercatat atau perlu
                            diverifikasi fisik di gudang sebelum serah terima.
                        </p>
                    </div>
                )}

                {/* Tabel kebutuhan bahan */}
                <Card
                    padding={false}
                    className="table-container overflow-hidden"
                >
                    <div className="flex items-center justify-between border-b border-line px-6 py-5">
                        <div>
                            <h2 className="text-lg font-semibold text-ink">
                                Daftar Kebutuhan Bahan Baku Produksi &amp;
                                Status Stok
                            </h2>
                            <p className="mt-0.5 text-small text-muted print:hidden">
                                Dihitung otomatis berdasarkan resep dan porsi
                                terencana, dibandingkan dengan persediaan
                                gudang.
                            </p>
                        </div>
                        <span className="text-small text-muted">
                            <span className="font-medium text-ink">
                                {summary.total_ingredients}
                            </span>{' '}
                            bahan terdaftar
                        </span>
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar kebutuhan bahan baku produksi dan status stok"
                        className="table-region overflow-x-auto"
                    >
                        <table className="ingredients-table min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <th
                                        scope="col"
                                        className="col-no px-3 py-3.5 text-center text-label uppercase text-muted"
                                    >
                                        No.
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-name px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Bahan Baku &amp; Kategori
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-req px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Kebutuhan Total
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-stock px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Stok Aktual
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-proj px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Proyeksi Akhir
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-short px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Kekurangan
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-min px-3 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Min Stok
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-status-req px-3 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Status Kebutuhan
                                    </th>
                                    <th
                                        scope="col"
                                        className="col-status-end px-3 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Status Stok Akhir
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {calculation.items.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="px-4 py-8 text-center text-muted"
                                        >
                                            Tidak ada bahan baku yang terdaftar
                                            pada menu rencana produksi ini.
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
                                                className="align-top transition hover:bg-primary/5"
                                            >
                                                <td className="px-3 py-3 text-center text-small text-muted">
                                                    {index + 1}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-medium text-ink">
                                                        {item.ingredient_name}
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        Kategori:{' '}
                                                        {
                                                            item.ingredient_category
                                                        }{' '}
                                                        &middot; Satuan:{' '}
                                                        {item.unit}
                                                    </div>
                                                    {item.has_unit_mismatch && (
                                                        <div className="text-small text-amber-700">
                                                            Satuan resep
                                                            dikonversi ke satuan
                                                            stok ({item.unit})
                                                        </div>
                                                    )}
                                                    <div className="mt-1 space-y-0.5 text-small text-muted print:hidden">
                                                        {item.menu_breakdown.map(
                                                            (mb, mIdx) => (
                                                                <div
                                                                    key={`${item.ingredient_id}-mb-${mIdx}`}
                                                                    className="truncate"
                                                                >
                                                                    {
                                                                        mb.product_name
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        mb.planned_quantity
                                                                    }{' '}
                                                                    porsi &rarr;{' '}
                                                                    {
                                                                        mb.display_subtotal
                                                                    }
                                                                    )
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right font-medium text-ink">
                                                    {item.formatted_required}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right text-ink">
                                                    {
                                                        item.formatted_current_stock
                                                    }
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right font-medium">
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
                                                <td className="whitespace-nowrap px-3 py-3 text-right font-medium">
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
                                                <td className="whitespace-nowrap px-3 py-3 text-right text-muted">
                                                    {
                                                        item.formatted_minimum_stock
                                                    }
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3">
                                                    <StatusBadge
                                                        tone={avail[0]}
                                                        label={avail[1]}
                                                    />
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3">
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

                {/* Tanda tangan serah terima */}
                <div className="signature-section mt-6 rounded-card border border-line bg-white p-5 shadow-card print:border-none print:p-0 print:shadow-none">
                    <div className="no-print mb-4 flex items-center justify-between border-b border-line pb-3">
                        <div className="flex items-center gap-2 text-small text-muted">
                            <Icon
                                name="user"
                                className="h-4 w-4 text-primary"
                            />
                            <span>
                                Nama penandatangan terisi otomatis dan dapat
                                diubah secara manual sebelum mencetak lembar
                                kerja.
                            </span>
                        </div>
                    </div>

                    <div className="no-print mb-4 flex items-center justify-between rounded-lg border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs text-ink">
                        <span className="flex items-center gap-2">
                            <Icon
                                name="info"
                                className="h-4 w-4 shrink-0 text-primary"
                            />
                            <span>
                                <strong>Mode Cetak Fleksibel:</strong> Nama
                                penandatangan di bawah dapat diedit langsung,
                                atau dibiarkan kosong untuk ditandatangani dan
                                diisi secara manual dengan pulpen setelah
                                dicetak.
                            </span>
                        </span>
                    </div>

                    <div className="signature-grid grid grid-cols-1 gap-6 text-center text-small text-ink sm:grid-cols-3">
                        {/* 1. Staff Gudang */}
                        <div className="sig-box flex flex-col items-center">
                            <span className="sig-title mb-10 font-semibold sm:mb-12">
                                Disiapkan Oleh (Staff Gudang):
                            </span>
                            <div className="sig-line mb-1.5 w-52 max-w-full border-b border-gray-400" />
                            <div className="no-print w-52 max-w-full">
                                <input
                                    type="text"
                                    value={staffGudang}
                                    onChange={(event) =>
                                        setStaffGudang(event.target.value)
                                    }
                                    placeholder="Nama Staff Gudang"
                                    aria-label="Nama penandatangan Staff Gudang"
                                    className="w-full rounded-md border border-line bg-canvas/50 px-2.5 py-1 text-center text-small font-medium text-ink placeholder:text-muted/60 focus:border-primary focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary"
                                />
                            </div>
                            <div className="print-only hidden">
                                <span className="sig-name font-semibold text-ink">
                                    {staffGudang ||
                                        '( ............................................ )'}
                                </span>
                            </div>
                        </div>

                        {/* 2. Tim Dapur */}
                        <div className="sig-box flex flex-col items-center">
                            <span className="sig-title mb-10 font-semibold sm:mb-12">
                                Diterima Oleh (Tim Dapur):
                            </span>
                            <div className="sig-line mb-1.5 w-52 max-w-full border-b border-gray-400" />
                            <div className="no-print w-52 max-w-full">
                                <input
                                    type="text"
                                    value={timDapur}
                                    onChange={(event) =>
                                        setTimDapur(event.target.value)
                                    }
                                    placeholder="Nama Tim Dapur"
                                    aria-label="Nama penandatangan Tim Dapur"
                                    className="w-full rounded-md border border-line bg-canvas/50 px-2.5 py-1 text-center text-small font-medium text-ink placeholder:text-muted/60 focus:border-primary focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary"
                                />
                            </div>
                            <div className="print-only hidden">
                                <span className="sig-name font-semibold text-ink">
                                    {timDapur ||
                                        '( ............................................ )'}
                                </span>
                            </div>
                        </div>

                        {/* 3. Kepala Produksi */}
                        <div className="sig-box flex flex-col items-center">
                            <span className="sig-title mb-10 font-semibold sm:mb-12">
                                Disetujui (Kepala Produksi / Ahli Gizi):
                            </span>
                            <div className="sig-line mb-1.5 w-52 max-w-full border-b border-gray-400" />
                            <div className="no-print w-52 max-w-full">
                                <input
                                    type="text"
                                    value={kepalaProduksi}
                                    onChange={(event) =>
                                        setKepalaProduksi(event.target.value)
                                    }
                                    placeholder="Nama Kepala Produksi"
                                    aria-label="Nama penandatangan Kepala Produksi"
                                    className="w-full rounded-md border border-line bg-canvas/50 px-2.5 py-1 text-center text-small font-medium text-ink placeholder:text-muted/60 focus:border-primary focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary"
                                />
                            </div>
                            <div className="print-only hidden">
                                <span className="sig-name font-semibold text-ink">
                                    {kepalaProduksi ||
                                        '( ............................................ )'}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <ConfirmDialog
                open={mrDialogOpen}
                loading={submittingMr}
                tone="primary"
                eyebrow="Ajukan ke gudang"
                title="Ajukan permintaan bahan?"
                subjectLabel="Rencana"
                subject={plan.plan_number}
                message="Kirimkan seluruh daftar kebutuhan bahan ini ke gudang untuk diverifikasi dan dikeluarkan?"
                confirmLabel="Ya, Ajukan"
                onCancel={() => setMrDialogOpen(false)}
                onConfirm={handleSubmitMr}
            />
        </ErpLayout>
    );
}
