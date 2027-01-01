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
                <aside className="hidden min-h-screen flex-col justify-center gap-8 bg-gradient-to-br from-slate-900 via-blue-950 to-blue-900 px-16 text-white lg:flex">
                    <img className="w-64 rounded-xl bg-white p-4" src="/images/logo-ptmas.png" alt="PT MAS" />
                    <div className="max-w-lg">
                        <p className="text-3xl font-bold leading-tight">PT. Manggala Areta Solusindo</p>
                        <p className="mt-4 text-lg leading-relaxed text-blue-100">Portal pemesanan dan pengiriman bahan makanan untuk rumah sakit.</p>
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
                            <div className="mb-6 flex items-center gap-3 lg:hidden">
                                <img src="/images/logo-ptmas.png" className="w-28 shrink-0" alt="PT MAS" />
                                <span className="text-base font-bold text-ink">PT. Manggala Areta Solusindo</span>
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
