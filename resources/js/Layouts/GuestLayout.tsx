import { Head, usePage } from '@inertiajs/react';
import { type MouseEvent, type ReactNode, useState } from 'react';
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
        icon: 'inbox',
        title: 'Penerimaan PO Multi-Format',
        desc: 'Terima PO rumah sakit dari PDF, foto, pesan WA, Excel, maupun Portal RS ke satu basis data',
    },
    {
        icon: 'file',
        title: 'Nota Harian & Invoice Bulanan',
        desc: 'Terbitkan Nota Pengiriman per PO dan rekap Invoice bulanan anti-duplikat otomatis',
    },
    {
        icon: 'activity',
        title: 'Kontrol Harga Pasar & Margin Pemilik',
        desc: 'Pantau fluktuasi harga beli pasar vs harga kontrak RS dengan proteksi akses per peran',
    },
] as const;

export default function GuestLayout({
    title = 'Masuk — PT MAS Supply',
    back,
    intro,
    hideAccountRequestFooter = false,
    children,
}: GuestLayoutProps) {
    const { app } = usePage().props;
    const currentYear = new Date().getFullYear();
    const [offset, setOffset] = useState({ x: 0, y: 0 });

    const handleMouseMove = (event: MouseEvent<HTMLDivElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();
        const nx = (event.clientX - rect.left) / rect.width - 0.5;
        const ny = (event.clientY - rect.top) / rect.height - 0.5;
        setOffset({ x: -nx * 70, y: -ny * 70 });
    };

    const handleMouseLeave = () => {
        setOffset({ x: 0, y: 0 });
    };

    return (
        <>
            <Head title={title} />

            <div className="min-h-screen lg:grid lg:grid-cols-2">
                <main className="flex min-h-screen flex-col items-center justify-center bg-white px-6 py-10 sm:px-10">
                    <div className="w-full max-w-[400px]">
                        {back && <div className="mb-4">{back}</div>}

                        {intro && <div className="mb-6">{intro}</div>}

                        {children}

                        {!hideAccountRequestFooter && (
                            <div className="mt-6 border-t border-line pt-4 text-center text-xs text-muted">
                                Belum punya akun?{' '}
                                <AppLink
                                    href={route('account-request.create')}
                                    routeName="account-request.create"
                                    className="font-semibold text-[#3E68A8] hover:underline"
                                >
                                    Ajukan akun staf
                                </AppLink>
                            </div>
                        )}
                    </div>
                </main>

                <aside
                    onMouseMove={handleMouseMove}
                    onMouseLeave={handleMouseLeave}
                    className="relative hidden min-h-screen flex-col justify-between overflow-hidden bg-gradient-to-br from-[#BAE6FD] via-[#93C5FD] to-[#60A5FA] px-10 py-10 text-white lg:flex lg:px-12"
                >
                    <div
                        className="pointer-events-none absolute -bottom-24 -left-20 h-[440px] w-[440px] rounded-full bg-[#0F2557]/75 blur-3xl transition-transform duration-300 ease-out motion-reduce:transform-none"
                        style={{ transform: `translate3d(${offset.x}px, ${offset.y}px, 0)` }}
                    />
                    <div
                        className="pointer-events-none absolute -right-16 -top-16 h-[400px] w-[400px] rounded-full bg-[#1E3A8A]/70 blur-3xl transition-transform duration-300 ease-out motion-reduce:transform-none"
                        style={{ transform: `translate3d(${offset.x * 1.25}px, ${offset.y * 1.25}px, 0)` }}
                    />
                    <div
                        className="pointer-events-none absolute bottom-10 right-1/4 h-80 w-80 rounded-full bg-[#172554]/65 blur-3xl transition-transform duration-300 ease-out motion-reduce:transform-none"
                        style={{ transform: `translate3d(${offset.x * 0.8}px, ${offset.y * 0.8}px, 0)` }}
                    />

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
                                    MAS
                                </span>
                            )}
                        </span>
                        <div className="leading-tight">
                            <span className="flex items-center gap-2 font-sans text-2xl font-bold tracking-tight text-white">
                                PT MAS Supply
                            </span>
                            <span className="text-xs text-white/80">
                                Pemasok Pangan Rumah Sakit
                            </span>
                        </div>
                    </div>

                    <div className="relative my-auto max-w-lg py-6">
                        <div className="mb-4 inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-white backdrop-blur-sm">
                            <span className="h-1.5 w-1.5 rounded-full bg-white" />
                            Sistem Pasokan &amp; Penagihan RS
                        </div>
                        <p className="font-sans text-3xl font-bold leading-tight tracking-tight text-white sm:text-4xl">
                            Kelola suplai bahan baku RS,{' '}
                            <span className="text-[#EFF6FF]">
                                rapi dari PO hingga invoice.
                            </span>
                        </p>
                        <p className="mt-4 text-sm leading-relaxed text-white/90">
                            Sistem terintegrasi untuk admin, tim gudang, dan
                            rumah sakit mitra — mulai dari penerimaan PO
                            multi-format, kontrol stok, hingga rekap invoice
                            bulanan.
                        </p>

                        <div className="mt-7 space-y-3.5">
                            {HIGHLIGHTS.map((item) => (
                                <div
                                    key={item.title}
                                    className="flex items-start gap-3 rounded-[20px] border border-white/20 bg-[#0F2557]/35 p-3.5 backdrop-blur-md"
                                >
                                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/15 text-white">
                                        <Icon
                                            name={item.icon}
                                            className="h-4 w-4"
                                        />
                                    </div>
                                    <div>
                                        <div className="text-sm font-semibold text-white">
                                            {item.title}
                                        </div>
                                        <div className="mt-0.5 text-xs leading-relaxed text-white/85">
                                            {item.desc}
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="relative flex items-center justify-between border-t border-white/20 pt-5 text-xs text-white/85">
                        <span>&copy; {currentYear} PT MAS Supply</span>
                        <span>Keamanan Terenkripsi &amp; Audit Aktif</span>
                    </div>
                </aside>
            </div>
        </>
    );
}
