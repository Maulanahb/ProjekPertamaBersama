import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';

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

            <div className="min-h-screen bg-white lg:grid lg:grid-cols-2 lg:p-6">
                {/* Panel Visual Kiri */}
                <aside className="relative hidden min-h-[calc(100vh-3rem)] flex-col justify-end overflow-hidden rounded-[24px] border border-border-subtle bg-mas-green-dark shadow-card lg:flex">
                    <img
                        src="/images/login-hero-trucks.jpg"
                        alt="Armada distribusi pangan PT. Manggala Areta Solusindo"
                        className="absolute inset-0 h-full w-full object-cover object-center"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 bg-gradient-to-t from-mas-green-dark via-mas-green-dark/75 to-mas-green-dark/15"
                    />

                    <div className="relative z-10 px-10 pb-14 pt-12 text-center text-white xl:px-14">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-white/90">
                            Satu Platform Pasokan Kebutuhan Pangan
                        </p>
                        <h2 className="mt-4 font-sans text-4xl font-normal leading-[1.2] tracking-tight text-white xl:text-[42px]">
                            Tepat Waktu,
                            <br />
                            Terukur, Terintegrasi
                        </h2>
                        <p className="mt-4 text-sm text-white/90">
                            <span className="font-semibold text-[#86EFAC]">
                                PT. Manggala Areta Solusindo
                            </span>{' '}
                            Mitra Distribusi Pangan
                        </p>

                        <div className="mt-7 flex justify-center">
                            <AppLink
                                href={route('workflow.index')}
                                routeName="workflow.index"
                                className="inline-flex items-center gap-2.5 rounded-full border border-white/20 bg-mas-red-dark/80 px-5 py-2.5 text-xs font-medium text-white backdrop-blur-sm transition duration-150 ease-out hover:bg-mas-red"
                            >
                                <span>Alur kerja operasional PT MAS</span>
                                <span className="underline underline-offset-4">
                                    Lihat Alur
                                </span>
                                <Icon name="arrow" className="h-3.5 w-3.5" />
                            </AppLink>
                        </div>
                    </div>
                </aside>

                {/* Panel Formulir Kanan */}
                <div className="relative flex min-h-screen flex-col justify-between bg-white px-6 py-8 sm:px-12">
                    <div className="flex justify-end">
                        {!hideAccountRequestFooter && (
                            <p className="text-xs text-muted">
                                Belum punya akun?{' '}
                                <AppLink
                                    href={route('account-request.create')}
                                    routeName="account-request.create"
                                    className="font-semibold text-mas-green hover:underline"
                                >
                                    Hubungi Admin
                                </AppLink>
                            </p>
                        )}
                    </div>

                    <main className="mx-auto flex w-full max-w-[380px] flex-1 flex-col justify-center py-8">
                        {back && <div className="mb-4">{back}</div>}

                        {intro && <div className="mb-6">{intro}</div>}

                        {children}
                    </main>

                    <footer className="text-center text-xs text-muted">
                        &copy; {currentYear} PT. Manggala Areta Solusindo
                    </footer>
                </div>
            </div>
        </>
    );
}
