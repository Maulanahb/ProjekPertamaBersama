import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';

export interface GuestLayoutProps {
    title?: string;
    back?: ReactNode;
    intro?: ReactNode;
    hideAccountRequestFooter?: boolean;
    children: ReactNode;
}

export default function GuestLayout({
    title = 'Masuk — PT. Manggala Areta Solusindo',
    back,
    intro,
    hideAccountRequestFooter = false,
    children,
}: GuestLayoutProps) {
    const currentYear = new Date().getFullYear();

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
