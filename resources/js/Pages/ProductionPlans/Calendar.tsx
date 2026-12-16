import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type {
    ProductionPlanCalendarProps,
    ProductionPlanStatusValue,
} from '@/types/production';

const STATUS_TONE: Record<
    ProductionPlanStatusValue,
    { card: string; dot: string; label: string }
> = {
    scheduled: {
        card: 'bg-blue-50 border-blue-200 text-blue-800',
        dot: 'bg-blue-500',
        label: 'Dijadwalkan',
    },
    in_progress: {
        card: 'bg-amber-50 border-amber-200 text-amber-800',
        dot: 'bg-amber-500',
        label: 'Sedang Dimasak',
    },
    completed: {
        card: 'bg-emerald-50 border-emerald-200 text-emerald-800',
        dot: 'bg-emerald-500',
        label: 'Selesai',
    },
    draft: {
        card: 'bg-slate-50 border-slate-200 text-slate-600',
        dot: 'bg-slate-400',
        label: 'Draft',
    },
    cancelled: {
        card: 'bg-rose-50 border-rose-200 text-rose-700',
        dot: 'bg-rose-500',
        label: 'Dibatalkan',
    },
};

export default function Calendar({
    monthName,
    calendarDays,
    monthOrders,
    unplannedOrdersCount,
    currentMonth,
    currentYear,
    prevMonth,
    prevYear,
    nextMonth,
    nextYear,
    totalPlans,
    totalPortions,
    completedBatches,
}: ProductionPlanCalendarProps) {
    const { auth } = usePage().props;
    const canManage = Boolean(auth.permissions['production-plans.manage']);

    return (
        <ErpLayout title="Kalender Jadwal Masak Dapur">
            <PageHeader
                eyebrow="Operasional Dapur Katering"
                title="Kalender Jadwal Masak Dapur"
                subtitle="Pantau distribusi jadwal memasak harian, alokasi porsi pesanan katering, dan kesiapan operasional dapur."
                actions={
                    <div className="flex flex-wrap items-center gap-2.5">
                        <AppLink
                            href={route('production-plans.index')}
                            routeName="production-plans.index"
                            className="inline-flex items-center gap-2 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 hover:text-primary"
                        >
                            <Icon name="table" className="h-4 w-4 text-muted" />
                            <span>Tampilan Tabel</span>
                        </AppLink>

                        {canManage && (
                            <Button
                                href={route('production-plans.create')}
                                routeName="production-plans.create"
                                id="btn-create-production-plan"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                <span>Buat Rencana Baru</span>
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {/* Navigasi Bulan & KPI Bulanan */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div className="inline-flex items-center gap-2 self-start rounded-card border border-line bg-white p-1.5 shadow-card">
                        <AppLink
                            href={route('production-plans.calendar', {
                                month: prevMonth,
                                year: prevYear,
                            })}
                            routeName="production-plans.calendar"
                            className="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-line text-slate-600 transition hover:bg-slate-50 hover:text-primary"
                            title="Bulan sebelumnya"
                            aria-label="Bulan sebelumnya"
                        >
                            <Icon name="chevron-left" className="h-4 w-4" />
                        </AppLink>

                        <div className="min-w-[170px] text-center font-display text-base font-bold capitalize text-ink">
                            {monthName}
                        </div>

                        <AppLink
                            href={route('production-plans.calendar', {
                                month: nextMonth,
                                year: nextYear,
                            })}
                            routeName="production-plans.calendar"
                            className="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-line text-slate-600 transition hover:bg-slate-50 hover:text-primary"
                            title="Bulan berikutnya"
                            aria-label="Bulan berikutnya"
                        >
                            <Icon name="chevron-right" className="h-4 w-4" />
                        </AppLink>

                        <div className="mx-1 h-5 w-px bg-line" />

                        <AppLink
                            href={route('production-plans.calendar', {
                                month: currentMonth,
                                year: currentYear,
                            })}
                            routeName="production-plans.calendar"
                            className="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-primary/10 hover:text-primary"
                        >
                            Bulan Ini
                        </AppLink>
                    </div>

                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:gap-4">
                        <div className="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                            <div className="text-[11px] font-bold uppercase tracking-wider text-muted">
                                Total Batch
                            </div>
                            <div className="mt-0.5 font-display text-lg font-bold text-ink">
                                {totalPlans}{' '}
                                <span className="text-xs font-normal text-muted">
                                    Jadwal
                                </span>
                            </div>
                        </div>
                        <div className="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                            <div className="text-[11px] font-bold uppercase tracking-wider text-muted">
                                Target Masak
                            </div>
                            <div className="mt-0.5 font-display text-lg font-bold text-primary">
                                {totalPortions.toLocaleString('id-ID')}{' '}
                                <span className="text-xs font-normal text-muted">
                                    Porsi
                                </span>
                            </div>
                        </div>
                        <div className="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                            <div className="text-[11px] font-bold uppercase tracking-wider text-amber-700">
                                Pesanan Belum Direncanakan
                            </div>
                            <div
                                className={`mt-0.5 font-display text-lg font-bold ${
                                    unplannedOrdersCount > 0
                                        ? 'text-rose-600'
                                        : 'text-amber-600'
                                }`}
                            >
                                {unplannedOrdersCount}{' '}
                                <span className="text-xs font-normal text-muted">
                                    Pesanan
                                </span>
                            </div>
                        </div>
                        <div className="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                            <div className="text-[11px] font-bold uppercase tracking-wider text-emerald-700">
                                Selesai
                            </div>
                            <div className="mt-0.5 font-display text-lg font-bold text-emerald-600">
                                {completedBatches}{' '}
                                <span className="text-xs font-normal text-muted">
                                    Batch
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Daftar Pesanan Terkonfirmasi Bulan Ini */}
                {monthOrders.length > 0 && (
                    <div className="rounded-card border border-line bg-white p-4 shadow-card">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="text-sm font-semibold text-ink">
                                    Pesanan Katering Terkonfirmasi ({monthName})
                                </h2>
                                <p className="text-xs text-muted">
                                    Klik buat rencana untuk menyusun jadwal
                                    masak dengan ID pesanan dan tanggal kirim
                                    terisi otomatis.
                                </p>
                            </div>
                            <span className="text-xs font-medium text-muted">
                                {monthOrders.length} pesanan
                            </span>
                        </div>
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Daftar pesanan katering terkonfirmasi bulan ini"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-xs">
                                <thead className="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                    <tr>
                                        <th scope="col" className="px-3 py-2">
                                            Tgl Kirim
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Pesanan &amp; Pelanggan
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Menu &amp; Porsi
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Status Rencana
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Status Bahan (MR)
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Kesiapan Stok
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2 text-right"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {monthOrders.map((ord) => (
                                        <tr
                                            key={ord.id}
                                            className="hover:bg-slate-50/70"
                                        >
                                            <td className="whitespace-nowrap px-3 py-2.5 font-medium text-ink">
                                                {ord.delivery_date_formatted}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <div className="font-semibold text-ink">
                                                    {ord.order_number}
                                                </div>
                                                <div className="text-muted">
                                                    {ord.customer_name}
                                                </div>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <div className="font-medium text-ink">
                                                    {ord.total_portions.toLocaleString(
                                                        'id-ID',
                                                    )}{' '}
                                                    porsi
                                                </div>
                                                <div className="max-w-[220px] truncate text-muted">
                                                    {ord.menu_summary || '-'}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-2.5">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ${
                                                        ord.has_plan
                                                            ? 'bg-blue-50 text-blue-800'
                                                            : 'bg-amber-50 text-amber-800'
                                                    }`}
                                                >
                                                    {ord.plan_status_label}
                                                </span>
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-2.5 text-slate-700">
                                                {ord.mr_status_label}
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-2.5">
                                                {ord.has_shortage ? (
                                                    <span className="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700">
                                                        Stok Kurang (
                                                        {ord.shortage_count}{' '}
                                                        bahan)
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                                        Stok Cukup
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-2.5 text-right">
                                                {ord.active_plan_id ? (
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.show',
                                                            ord.active_plan_id,
                                                        )}
                                                        routeName="production-plans.show"
                                                        className="font-semibold text-primary hover:underline"
                                                    >
                                                        Lihat Rencana
                                                    </AppLink>
                                                ) : canManage ? (
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.create',
                                                            {
                                                                catering_order_id:
                                                                    ord.id,
                                                            },
                                                        )}
                                                        routeName="production-plans.create"
                                                        className="inline-flex items-center gap-1 rounded-md bg-primary px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-primary-dark"
                                                    >
                                                        Buat Rencana
                                                    </AppLink>
                                                ) : null}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* Grid Kalender Bulanan */}
                <div className="overflow-hidden rounded-card border border-line bg-white shadow-card">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label={`Kalender jadwal masak ${monthName}`}
                        className="overflow-x-auto"
                    >
                        <div className="min-w-[680px]">
                            <div className="grid grid-cols-7 border-b border-line bg-slate-50/80 text-center text-xs font-bold uppercase tracking-wider text-slate-600">
                                <div className="py-3">Senin</div>
                                <div className="py-3">Selasa</div>
                                <div className="py-3">Rabu</div>
                                <div className="py-3">Kamis</div>
                                <div className="py-3">Jumat</div>
                                <div className="py-3 text-blue-700">Sabtu</div>
                                <div className="py-3 text-rose-700">Minggu</div>
                            </div>

                            <div className="grid grid-cols-7 gap-px bg-slate-200">
                                {calendarDays.map((day) => (
                                    <div
                                        key={day.date_string}
                                        className={`flex min-h-[135px] flex-col justify-between p-2.5 transition hover:bg-slate-50/50 ${
                                            day.is_current_month
                                                ? 'bg-white'
                                                : 'bg-slate-50/70 text-slate-400'
                                        }`}
                                    >
                                        <div className="mb-1.5 flex items-center justify-between">
                                            <span className="text-[11px] font-bold text-muted">
                                                {day.month_short ?? ''}
                                            </span>

                                            {day.is_today ? (
                                                <span className="inline-flex h-6 w-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-white shadow-xs">
                                                    {day.day_number}
                                                </span>
                                            ) : (
                                                <span
                                                    className={`text-xs font-semibold ${
                                                        day.is_current_month
                                                            ? 'text-slate-800'
                                                            : 'text-slate-400'
                                                    }`}
                                                >
                                                    {day.day_number}
                                                </span>
                                            )}
                                        </div>

                                        <div className="max-h-[150px] flex-1 space-y-1.5 overflow-y-auto pr-0.5">
                                            {day.unplanned_orders.map(
                                                (uOrder) => {
                                                    const uHref = canManage
                                                        ? route(
                                                              'production-plans.create',
                                                              {
                                                                  catering_order_id:
                                                                      uOrder.id,
                                                              },
                                                          )
                                                        : route(
                                                              'catering-orders.show',
                                                              uOrder.id,
                                                          );
                                                    const uRoute = canManage
                                                        ? 'production-plans.create'
                                                        : 'catering-orders.show';

                                                    return (
                                                        <AppLink
                                                            key={`unplanned-${uOrder.id}`}
                                                            href={uHref}
                                                            routeName={uRoute}
                                                            className="group block rounded-md border border-dashed border-amber-300 bg-amber-50/70 p-1.5 text-[11px] text-amber-900 transition hover:border-primary hover:bg-primary/5"
                                                            title={`Pesanan terkonfirmasi belum ada rencana: ${uOrder.order_number} (${uOrder.customer_name}) — ${uOrder.total_portions} porsi`}
                                                        >
                                                            <div className="flex items-center justify-between gap-1 leading-tight">
                                                                <span className="truncate font-bold">
                                                                    {
                                                                        uOrder.order_number
                                                                    }
                                                                </span>
                                                                <span className="rounded bg-amber-200/80 px-1 text-[9px] font-bold">
                                                                    Baru
                                                                </span>
                                                            </div>
                                                            <div className="mt-0.5 truncate text-[10px] font-medium">
                                                                {
                                                                    uOrder.customer_name
                                                                }
                                                            </div>
                                                            <div className="mt-0.5 flex items-center justify-between text-[10px]">
                                                                <span>
                                                                    {uOrder.total_portions.toLocaleString(
                                                                        'id-ID',
                                                                    )}{' '}
                                                                    porsi
                                                                </span>
                                                                {uOrder.has_shortage ? (
                                                                    <span className="font-semibold text-rose-700">
                                                                        Stok
                                                                        Kurang
                                                                    </span>
                                                                ) : (
                                                                    <span className="font-semibold text-primary">
                                                                        +
                                                                        Rencana
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </AppLink>
                                                    );
                                                },
                                            )}

                                            {day.plans.map((plan) => {
                                                const tone =
                                                    STATUS_TONE[plan.status] ??
                                                    {
                                                        card: 'bg-slate-50 border-slate-200 text-slate-700',
                                                        dot: 'bg-slate-400',
                                                        label: plan.status,
                                                    };

                                                return (
                                                    <AppLink
                                                        key={plan.id}
                                                        href={route(
                                                            'production-plans.show',
                                                            plan.id,
                                                        )}
                                                        routeName="production-plans.show"
                                                        className={`group block rounded-md border p-1.5 text-[11px] shadow-2xs transition hover:shadow-xs ${tone.card}`}
                                                        title={`Rencana #${plan.plan_number}\nPesanan: ${plan.order_number} (${plan.customer_name})\nTarget: ${plan.total_portions} Porsi\nMR: ${plan.mr_status_label}\nMenu: ${plan.menu_list}`}
                                                    >
                                                        <div className="flex items-center justify-between gap-1 leading-tight">
                                                            <span className="truncate font-bold">
                                                                {
                                                                    plan.plan_number
                                                                }
                                                            </span>
                                                            <span
                                                                className={`inline-flex h-1.5 w-1.5 rounded-full ${tone.dot}`}
                                                            />
                                                        </div>
                                                        <div className="mt-0.5 truncate text-[10px] font-medium opacity-90">
                                                            {plan.customer_name}
                                                        </div>
                                                        <div className="mt-0.5 flex items-center justify-between text-[10px] opacity-80">
                                                            <span>
                                                                {plan.total_portions.toLocaleString(
                                                                    'id-ID',
                                                                )}{' '}
                                                                porsi
                                                            </span>
                                                            <span className="font-semibold">
                                                                {tone.label}
                                                            </span>
                                                        </div>
                                                        <div className="mt-0.5 flex items-center justify-between gap-1 text-[9px] opacity-80">
                                                            <span className="truncate">
                                                                MR:{' '}
                                                                {
                                                                    plan.mr_status_label
                                                                }
                                                            </span>
                                                            {plan.has_shortage && (
                                                                <span className="shrink-0 font-bold text-rose-700">
                                                                    Kurang
                                                                </span>
                                                            )}
                                                        </div>
                                                    </AppLink>
                                                );
                                            })}
                                        </div>

                                        {day.plans.length === 0 &&
                                            canManage &&
                                            day.is_current_month && (
                                                <div className="mt-1 pt-1 text-right opacity-0 transition hover:opacity-100 focus-within:opacity-100">
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.create',
                                                            {
                                                                production_date:
                                                                    day.date_string,
                                                            },
                                                        )}
                                                        routeName="production-plans.create"
                                                        className="inline-flex items-center gap-1 text-[10px] font-semibold text-primary hover:text-primary-dark"
                                                        title="Buat rencana masak untuk tanggal ini"
                                                    >
                                                        <Icon
                                                            name="plus"
                                                            className="h-3 w-3"
                                                        />
                                                        <span>Jadwal</span>
                                                    </AppLink>
                                                </div>
                                            )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Legenda Status */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-white p-4 text-xs shadow-card">
                    <span className="font-semibold text-slate-700">
                        Legenda Status Dapur:
                    </span>
                    <div className="flex flex-wrap items-center gap-4">
                        <span className="flex items-center gap-1.5">
                            <span className="h-2 w-2 rounded-full bg-blue-500" />
                            <span className="text-slate-600">Dijadwalkan</span>
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="h-2 w-2 rounded-full bg-amber-500" />
                            <span className="text-slate-600">
                                Sedang Dimasak
                            </span>
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="h-2 w-2 rounded-full bg-emerald-500" />
                            <span className="text-slate-600">Selesai</span>
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="h-2 w-2 rounded-full bg-slate-400" />
                            <span className="text-slate-600">Draft</span>
                        </span>
                    </div>
                </div>
            </div>
        </ErpLayout>
    );
}
