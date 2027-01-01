import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';

export interface GuestLayoutProps {
    login?: boolean;
    title?: string;
    back?: ReactNode;
    intro?: ReactNode;
    hideAccountRequestFooter?: boolean;
    children: ReactNode;
}

export default function GuestLayout({
    title = 'Masuk — PT. Manggala Areta Solusindo',
    login = false,
    back,
    intro,
    hideAccountRequestFooter = false,
    children,
}: GuestLayoutProps) {
    const currentYear = new Date().getFullYear();

    if (login) {
        const workflow = (
            <details className="mx-auto max-w-sm text-sm">
                <summary className="inline-flex min-h-11 cursor-pointer items-center rounded-full border border-current px-5 font-semibold hover:underline">
                    Lihat Alur Kerja
                </summary>
                <p className="mt-3 leading-relaxed">
                    Unggah PO atau tempel pesan, periksa rincian draf, lalu kirim ke admin.
                    Pantau verifikasi dan pengiriman di Dashboard. Unduh nota di Riwayat dan cek tagihan di Invoice Bulanan.
                </p>
            </details>
        );

        return (
            <div data-portal="rs" className="grid min-h-dvh bg-white lg:grid-cols-2">
                <Head title={title} />
                <aside className="relative isolate hidden overflow-hidden bg-slate-950 text-center text-white lg:flex lg:items-end">
                    <img src="/images/login-hero-trucks.jpg" alt="" fetchPriority="high"
                        className="login-fleet absolute inset-0 -z-20 size-full object-cover object-center hue-rotate-[-145deg]" />
                    <div aria-hidden="true" className="absolute inset-0 -z-10 bg-[#5394dc] mix-blend-color opacity-60" />
                    <div aria-hidden="true" className="absolute inset-0 -z-10 bg-[linear-gradient(180deg,rgba(14,47,90,0.04),rgba(10,34,68,0.25)_38%,rgba(7,23,48,0.84)_74%,#07172f)]" />
                    <div className="login-brand mx-auto max-w-xl px-8 pb-[clamp(2rem,7vh,6rem)]">
                        <p className="text-xs font-semibold uppercase tracking-[0.14em] text-blue-100">Satu platform pasokan pangan rumah sakit</p>
                        <h2 className="mt-4 text-[clamp(2rem,2.95vw,3.25rem)] font-bold leading-[1.12] tracking-tight">
                            Tepat Waktu,<br />Terukur, Terintegrasi
                        </h2>
                        <p className="mt-4 text-base font-semibold">PT. Manggala Areta Solusindo</p>
                        <p className="mt-1 text-sm text-blue-100">Mitra Distribusi Pangan Rumah Sakit</p>
                        <div className="mt-7">{workflow}</div>
                    </div>
                </aside>
                <main className="flex min-h-dvh flex-col px-6 sm:px-10">
                    <div className="flex items-center justify-end gap-2 py-3 text-xs text-muted sm:py-5 sm:text-sm">
                        Belum punya akun?
                        <AppLink href={route('account-request.create')} routeName="account-request.create"
                            className="inline-flex min-h-11 items-center font-semibold text-blue-700 hover:underline">
                            Ajukan Akun Staf
                        </AppLink>
                    </div>
                    <div className="mx-auto my-auto w-full max-w-[400px] py-6">
                        <div className="login-brand mb-7 text-center">
                            <img src="/images/logo-ptmas-mark.png" alt="" width="363" height="108" className="mx-auto w-28" />
                            <p className="mt-2 text-sm font-semibold text-ink">PT. Manggala Areta Solusindo</p>
                            {intro}
                        </div>
                        {children}
                    </div>
                    <footer className="py-6 text-center text-xs text-muted">
                        <div className="mb-3 text-blue-700 lg:hidden">{workflow}</div>
                        &copy; {currentYear} PT. Manggala Areta Solusindo
                    </footer>
                </main>
            </div>
        );
    }

    return (
        <>
            <Head title={title} />

            <div data-portal="rs" className="min-h-screen lg:grid lg:grid-cols-2">
                <aside className="relative isolate hidden min-h-screen overflow-hidden bg-[#102650] text-white lg:grid lg:place-items-center">
                    <div aria-hidden="true" className="login-glow absolute -inset-1/4 -z-10 bg-[radial-gradient(ellipse_at_35%_35%,#285da8,transparent_55%),radial-gradient(ellipse_at_80%_85%,#18488e,transparent_50%)]" />
                    <svg aria-hidden="true" viewBox="0 0 1000 200" preserveAspectRatio="none"
                        className="absolute inset-x-0 bottom-0 -z-10 h-[22%] w-full text-blue-300">
                        <path className="login-wave" fill="currentColor" opacity=".14"
                            d="M0 85 Q125 5 250 85 T500 85 T750 85 T1000 85 T1250 85 T1500 85 V200 H0Z" />
                        <path className="login-wave login-wave-front" fill="currentColor" opacity=".2"
                            d="M0 120 Q125 65 250 120 T500 120 T750 120 T1000 120 T1250 120 T1500 120 V200 H0Z" />
                    </svg>
                    <div className="login-brand px-10 text-center">
                        <img src="/images/logo-ptmas-mark.png" alt="PT MAS" width="363" height="108"
                            className="mx-auto mb-8 w-36 brightness-0 invert xl:w-44" />
                        <p className="text-[clamp(2.25rem,3.65vw,4.25rem)] font-bold leading-[1.08] tracking-[-0.035em]">
                            PT. Manggala<br />Areta Solusindo
                        </p>
                        <p className="mx-auto mt-5 max-w-[36ch] text-base leading-relaxed text-blue-50 xl:text-lg">
                            Pesan bahan makanan untuk rumah sakit, pantau pengiriman, dan unduh nota.
                        </p>
                    </div>
                </aside>

                <main className="flex min-h-screen flex-col bg-canvas">
                    {back && (
                        <div className="flex h-12 shrink-0 items-center border-b border-line/80 bg-white/80 px-6 backdrop-blur-sm">
                            {back}
                        </div>
                    )}

                    <div className="flex flex-1 flex-col items-center justify-center px-6 py-8 sm:py-10">
                        <div className="w-full max-w-md">
                            <div className="login-brand mb-6 flex items-center gap-3 lg:hidden">
                                <img src="/images/logo-ptmas-mark.png" className="w-20 shrink-0 sm:w-24" alt="" />
                                <span className="text-base font-bold leading-tight text-ink">PT. Manggala Areta Solusindo</span>
                            </div>

                            {intro && <div className="mb-6">{intro}</div>}

                            <div className="rounded-2xl border border-line bg-white p-5 shadow-card sm:p-8">
                                {children}
                            </div>

                            <div className="mt-6 text-center text-xs text-muted">
                                {!hideAccountRequestFooter && (
                                    <p className="flex flex-wrap items-center justify-center gap-x-1.5">
                                        <span>
                                            Membutuhkan akun baru?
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
                                    {`© ${currentYear} PT. Manggala Areta Solusindo`}
                                </p>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
