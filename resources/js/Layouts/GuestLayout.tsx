import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';

export interface GuestLayoutProps {
    title?: string;
    back?: ReactNode;
    intro?: ReactNode;
    hideAccountRequestFooter?: boolean;
    children: ReactNode;
}

const HIGHLIGHTS = [
    {
        icon: 'cart',
        title: 'Pesanan & Komposisi Resep',
        desc: 'Kalkulasi otomatis kebutuhan bahan baku per porsi menu katering',
    },
    {
        icon: 'package',
        title: 'Stok Gudang & PO Supplier',
        desc: 'Peringatan stok minimum dan alur penerimaan barang dari vendor',
    },
    {
        icon: 'clock',
        title: 'Jadwal & Realisasi Masak',
        desc: 'Pencatatan hasil olahan dapur dan pemantauan distribusi tepat waktu',
    },
] as const;

export default function GuestLayout({
    title = 'Portal Akses Sistem Katering',
    back,
    intro,
    hideAccountRequestFooter = false,
    children,
}: GuestLayoutProps) {
    const { app } = usePage().props;
    const currentYear = new Date().getFullYear();

    return (
        <>
            <Head title={title} />

            <div className="min-h-screen lg:grid lg:grid-cols-2">
                {/* Panel kiri: branding katering operasional */}
                <aside className="relative hidden min-h-screen overflow-hidden bg-gradient-to-br from-slate-900 via-blue-950 to-blue-900 px-10 py-10 text-white shadow-2xl lg:flex lg:flex-col lg:justify-between lg:px-12 lg:py-10">
                    <div className="relative flex items-center gap-3">
                        <span className="flex h-11 w-14 items-center justify-center rounded-lg border border-white/40 bg-white/95 p-1.5 shadow-sm">
                            {app.logoUrl ? (
                                <img
                                    src={app.logoUrl}
                                    alt={app.name}
                                    className="h-full w-full object-contain"
                                />
                            ) : (
                                <span className="font-display text-sm font-bold text-primary">
                                    FF
                                </span>
                            )}
                        </span>
                        <div className="leading-tight">
                            <span className="flex items-center gap-2 font-display text-2xl font-bold tracking-tight text-white">
                                FoodFlow
                            </span>
                            <span className="text-xs text-blue-200/70">
                                Operasional &amp; Dapur Sentral
                            </span>
                        </div>
                    </div>

                    <div className="relative mb-auto mt-8 max-w-lg pb-6 pt-2">
                        <div className="mb-4 inline-flex items-center gap-2 rounded-md border border-blue-400/20 bg-blue-500/10 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-blue-300">
                            <span className="h-1.5 w-1.5 rounded-full bg-blue-400" />
                            Sistem Operasional Katering
                        </div>
                        <p className="font-display text-3xl font-bold leading-tight tracking-tight text-white sm:text-4xl">
                            Kelola pesanan dapur,{' '}
                            <span className="text-blue-300">
                                presisi di setiap porsi.
                            </span>
                        </p>
                        <p className="mt-4 text-sm leading-relaxed text-blue-100/75">
                            Platform terpadu untuk mengontrol pesanan katering,
                            kalkulasi komposisi resep, mutasi stok gudang,
                            hingga realisasi masak dapur harian.
                        </p>

                        <ul className="mt-8 space-y-3">
                            {HIGHLIGHTS.map((item) => (
                                <li
                                    key={item.title}
                                    className="flex items-center gap-4 rounded-xl border border-white/10 bg-white/5 p-3.5 backdrop-blur-sm"
                                >
                                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-blue-400/20 bg-blue-500/20 text-blue-200">
                                        <Icon
                                            name={item.icon}
                                            className="h-5 w-5"
                                        />
                                    </span>
                                    <div>
                                        <div className="text-sm font-semibold text-white">
                                            {item.title}
                                        </div>
                                        <div className="text-xs text-blue-100/70">
                                            {item.desc}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <div className="relative mt-auto flex items-center justify-between border-t border-white/10 pb-1 pt-4 text-xs text-blue-200/60">
                        <span>
                            Khusus staf operasional: Admin, Gudang, Dapur, &amp;
                            Manajemen
                        </span>
                        <span>Versi 0.1</span>
                    </div>
                </aside>

                {/* Panel kanan: form */}
                <main className="flex min-h-screen flex-col bg-canvas">
                    {back && (
                        <div className="flex h-12 shrink-0 items-center border-b border-line/80 bg-white/80 px-6 backdrop-blur-sm">
                            {back}
                        </div>
                    )}

                    <div className="flex flex-1 flex-col items-center justify-center px-6 py-8 sm:py-10">
                        <div className="w-full max-w-md">
                            {/* Logo untuk layar kecil */}
                            <div className="mb-6 flex items-center gap-3 lg:hidden">
                                {app.logoUrl ? (
                                    <img
                                        src={app.logoUrl}
                                        alt={app.name}
                                        className="h-10 w-14 object-contain"
                                    />
                                ) : (
                                    <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-primary font-display text-sm font-bold text-white">
                                        FF
                                    </span>
                                )}
                                <span className="font-display text-2xl font-bold text-ink">
                                    FoodFlow
                                </span>
                            </div>

                            {intro && <div className="mb-6">{intro}</div>}

                            <div className="rounded-2xl border border-line bg-white p-7 shadow-card sm:p-8">
                                {children}
                            </div>

                            <div className="mt-6 text-center text-xs text-muted">
                                {!hideAccountRequestFooter && (
                                    <p className="flex flex-wrap items-center justify-center gap-x-1.5">
                                        <span>
                                            Membutuhkan akun staf operasional?
                                        </span>
                                        <AppLink
                                            href={route(
                                                'account-request.create',
                                            )}
                                            routeName="account-request.create"
                                            className="inline-flex min-h-[44px] items-center font-semibold text-blue-700 hover:text-primary-dark hover:underline"
                                        >
                                            Ajukan Akun Staf
                                        </AppLink>
                                    </p>
                                )}
                                <p className="mt-0.5">
                                    &copy; {currentYear} FoodFlow Katering
                                </p>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
