import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { AdminDashboardProps } from '@/types/dashboard';

const DIVISI_TONE: Record<string, string> = {
    Admin: 'bg-info-bg text-info-text',
    Produksi: 'bg-warning-bg text-warning-text',
    Gudang: 'bg-success-bg text-success-text',
};

const SECONDARY_BTN =
    'inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-5 py-2.5 text-body font-medium text-primary transition hover:bg-primary/10';

function ProgressBar({ percent, label }: { percent: number; label: string }) {
    return (
        <div
            className="h-2 overflow-hidden rounded-full bg-canvas"
            role="progressbar"
            aria-label={label}
            aria-valuenow={percent}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div
                className="h-full rounded-full bg-primary"
                style={{ width: `${percent}%` }}
            />
        </div>
    );
}

export default function Admin({
    actionTotal,
    metrics,
    flow,
    divisions,
    actions,
    feed,
}: AdminDashboardProps) {
    const { auth } = usePage().props;
    const userName = auth.user?.name ?? 'Admin';

    return (
        <ErpLayout title="Dashboard Admin">
            <PageHeader
                eyebrow="Dashboard Admin"
                title={`Halo, ${userName}`}
                subtitle="Pantau alur kerja dari pesanan, produksi, sampai gudang dalam satu tampilan."
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        <AppLink
                            href={route('purchase-orders.create')}
                            routeName="purchase-orders.create"
                            className={SECONDARY_BTN}
                        >
                            Buat PO
                        </AppLink>
                        <Button
                            href={route('catering-orders.create')}
                            routeName="catering-orders.create"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Buat Pesanan Baru</span>
                        </Button>
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {/* Kartu metrik */}
                <section
                    className="grid grid-cols-2 gap-4 xl:grid-cols-4"
                    aria-label="Ringkasan operasional"
                >
                    {metrics.map((metric) => {
                        const isAnchor = metric.href.startsWith('#');
                        const cardClasses =
                            'rounded-card border border-line bg-white p-5 shadow-card transition hover:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/30';
                        const content = (
                            <>
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <div className="text-label uppercase text-muted">
                                            {metric.label}
                                        </div>
                                        <div className="mt-2 flex items-baseline gap-1.5">
                                            <span
                                                className={`font-display text-h1 ${metric.valueClass}`}
                                            >
                                                {metric.value}
                                            </span>
                                            {metric.unit && (
                                                <span className="text-small text-muted">
                                                    {metric.unit}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    <span
                                        className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-input ${
                                            metric.icon === 'warning' &&
                                            actionTotal > 0
                                                ? 'bg-danger-bg text-danger-text'
                                                : 'bg-info-bg text-primary'
                                        }`}
                                    >
                                        <Icon
                                            name={metric.icon}
                                            className="h-5 w-5"
                                        />
                                    </span>
                                </div>
                                <div className="mt-1 text-small text-muted">
                                    {metric.caption}
                                </div>
                            </>
                        );

                        return isAnchor ? (
                            <a
                                key={metric.label}
                                href={metric.href}
                                className={cardClasses}
                            >
                                {content}
                            </a>
                        ) : (
                            <AppLink
                                key={metric.label}
                                href={metric.href}
                                className={cardClasses}
                            >
                                {content}
                            </AppLink>
                        );
                    })}
                </section>

                {/* Alur kerja antar divisi */}
                <Card>
                    <h2 className="font-display text-h3 text-ink">
                        Alur kerja hari ini
                    </h2>
                    <p className="text-small text-muted">
                        Urutan kerja dari pesanan masuk sampai porsi matang.
                    </p>

                    <ol className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                        {flow.map((step, index) => {
                            const state = !step.has
                                ? 'idle'
                                : step.progress === 100
                                  ? 'done'
                                  : 'running';
                            const stateTone =
                                state === 'done'
                                    ? {
                                          classes:
                                              'bg-success-bg text-success-text',
                                          label: 'Selesai',
                                      }
                                    : state === 'running'
                                      ? {
                                            classes:
                                                'bg-warning-bg text-warning-text',
                                            label: 'Berjalan',
                                        }
                                      : {
                                            classes: 'bg-canvas text-muted',
                                            label: 'Belum ada',
                                        };

                            return (
                                <li key={step.title}>
                                    <AppLink
                                        href={step.href}
                                        className="flex h-full flex-col rounded-input border border-line bg-canvas p-4 transition hover:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/30"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="flex h-7 w-7 items-center justify-center rounded-full bg-primary font-display text-small font-semibold text-white">
                                                {index + 1}
                                            </span>
                                            <span
                                                className={`rounded-full px-2.5 py-1 text-label uppercase ${stateTone.classes}`}
                                            >
                                                {stateTone.label}
                                            </span>
                                        </div>
                                        <div className="mt-3 text-label uppercase text-muted">
                                            {step.role}
                                        </div>
                                        <div className="font-display text-body font-semibold text-ink">
                                            {step.title}
                                        </div>
                                        <div className="mt-2 flex items-baseline gap-1.5">
                                            <span className="font-display text-h2 text-ink">
                                                {step.value}
                                            </span>
                                            <span className="text-small text-muted">
                                                {step.unit}
                                            </span>
                                        </div>
                                        <div className="mt-1 text-small text-muted">
                                            {step.caption}
                                        </div>
                                        {step.progress !== null && step.has && (
                                            <div className="mt-3">
                                                <ProgressBar
                                                    percent={step.progress}
                                                    label={`Progres ${step.title}`}
                                                />
                                            </div>
                                        )}
                                    </AppLink>
                                </li>
                            );
                        })}
                    </ol>
                </Card>

                {/* Ringkasan per divisi */}
                <section
                    className="grid grid-cols-1 gap-6 lg:grid-cols-3"
                    aria-label="Ringkasan per divisi"
                >
                    {divisions.map((division) => (
                        <Card key={division.title}>
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="font-display text-h3 text-ink">
                                    {division.title}
                                </h2>
                                <AppLink
                                    href={division.href}
                                    className="text-small font-medium text-primary transition hover:text-primary-dark"
                                >
                                    Buka
                                </AppLink>
                            </div>

                            <div className="mt-4">
                                <div className="flex items-baseline justify-between gap-3">
                                    <span className="text-small text-muted">
                                        {division.bar.label}
                                    </span>
                                    <span className="font-display text-body font-semibold text-ink">
                                        {division.bar.text}
                                    </span>
                                </div>
                                <div className="mt-2">
                                    <ProgressBar
                                        percent={division.bar.pct}
                                        label={division.bar.label}
                                    />
                                </div>
                            </div>

                            <dl className="mt-4 divide-y divide-line">
                                {division.rows.map(([label, value]) => (
                                    <div
                                        key={label}
                                        className="flex items-center justify-between py-2.5"
                                    >
                                        <dt className="text-small text-muted">
                                            {label}
                                        </dt>
                                        <dd className="font-display text-body font-semibold text-ink">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </Card>
                    ))}
                </section>

                {/* Perlu tindakan + log aktivitas */}
                <section className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    <div id="perlu-tindakan">
                        <Card padding={false} className="overflow-hidden">
                            <div className="border-b border-line px-6 py-5">
                                <h2 className="font-display text-h3 text-ink">
                                    Perlu tindakan
                                </h2>
                                <p className="text-small text-muted">
                                    Hal yang menunggu keputusan atau pengecekan.
                                </p>
                            </div>

                            {actions.map((action) => (
                                <AppLink
                                    key={action.label}
                                    href={action.href}
                                    className="flex items-center justify-between gap-4 border-b border-line px-6 py-4 transition last:border-b-0 hover:bg-primary/5"
                                >
                                    <div className="min-w-0">
                                        <div className="font-medium text-ink">
                                            {action.label}
                                        </div>
                                        <div className="truncate text-small text-muted">
                                            {action.caption}
                                        </div>
                                    </div>
                                    <span
                                        className={`inline-flex min-w-8 shrink-0 items-center justify-center rounded-full px-2.5 py-1 font-display text-small font-semibold ${
                                            action.count === 0
                                                ? 'bg-canvas text-muted'
                                                : action.tone === 'danger'
                                                  ? 'bg-danger-bg text-danger-text'
                                                  : 'bg-warning-bg text-warning-text'
                                        }`}
                                    >
                                        {action.count}
                                    </span>
                                </AppLink>
                            ))}
                        </Card>
                    </div>

                    <Card
                        padding={false}
                        className="overflow-hidden xl:col-span-2"
                    >
                        <div className="border-b border-line px-6 py-5">
                            <h2 className="font-display text-h3 text-ink">
                                Aktivitas terbaru
                            </h2>
                            <p className="text-small text-muted">
                                Dokumen yang baru dibuat oleh semua divisi.
                            </p>
                        </div>

                        {feed.length === 0 ? (
                            <div className="px-6 py-12 text-center">
                                <p className="font-medium text-ink">
                                    Belum ada aktivitas.
                                </p>
                                <p className="mt-1 text-small text-muted">
                                    Pesanan, rencana, dan penerimaan baru akan
                                    muncul di sini.
                                </p>
                            </div>
                        ) : (
                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Log aktivitas terbaru semua divisi"
                                className="table-region overflow-x-auto"
                            >
                                <table className="min-w-full text-body">
                                    <thead className="bg-primary/5">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Waktu
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Divisi
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                            >
                                                Aktivitas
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
                                        {feed.map((item, idx) => (
                                            <tr
                                                key={`${item.href}-${idx}`}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {item.time}
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        {item.dateLabel}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <span
                                                        className={`inline-flex rounded-full px-2.5 py-1 text-label uppercase ${
                                                            DIVISI_TONE[
                                                                item.divisi
                                                            ] ??
                                                            'bg-canvas text-muted'
                                                        }`}
                                                    >
                                                        {item.divisi}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 font-medium text-ink">
                                                    {item.text}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                                                    <AppLink
                                                        href={item.href}
                                                        className="text-primary transition hover:text-primary-dark"
                                                    >
                                                        Detail
                                                    </AppLink>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Card>
                </section>
            </div>
        </ErpLayout>
    );
}
