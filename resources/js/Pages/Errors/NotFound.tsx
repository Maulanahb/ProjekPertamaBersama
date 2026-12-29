import { Head } from '@inertiajs/react';
import Icon from '@/Components/Ui/Icon';
import type { ErrorPageProps } from '@/types/public';

export function ErrorPage({
    title,
    status,
    requestedPath,
    isAuthenticated,
    dashboardUrl,
    homeUrl,
    loginUrl,
    logoUrl,
    message,
}: ErrorPageProps & { title: string }) {
    const returnUrl = isAuthenticated ? dashboardUrl : homeUrl;
    const forbidden = status === 403;

    return (
        <>
            <Head title={`${title} (${status})`} />
            <div className="flex min-h-screen flex-col">
                <header className="flex h-14 shrink-0 items-center justify-between border-b border-line/80 bg-white/80 px-6 backdrop-blur-sm">
                    <a
                        href={returnUrl}
                        className="inline-flex min-h-[44px] items-center gap-2.5"
                    >
                        <img
                            src={logoUrl}
                            alt="Logo PT MAS Supply"
                            width="240"
                            height="115"
                            decoding="async"
                            className="h-8 w-11 object-contain"
                        />
                        <span className="font-display text-lg font-bold tracking-tight text-ink">
                            PT MAS Supply
                        </span>
                    </a>

                    <a
                        href={returnUrl}
                        className="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-semibold text-slate-600 transition-colors hover:text-primary"
                    >
                        <Icon name="arrow-left" className="h-3.5 w-3.5" />
                        <span>
                            {isAuthenticated
                                ? 'Ke Beranda'
                                : 'Ke Halaman Depan'}
                        </span>
                    </a>
                </header>

                <main className="flex flex-1 items-center justify-center px-6 py-12">
                    <div className="w-full max-w-lg rounded-2xl border border-line bg-white p-8 text-center shadow-card sm:p-10">
                        <div
                            className={`mx-auto mb-5 flex h-16 w-16 items-center justify-center rounded-2xl ${forbidden ? 'bg-rose-50 text-rose-600' : 'bg-primary/10 text-primary'}`}
                        >
                            <Icon
                                name={forbidden ? 'lock' : 'search'}
                                className="h-8 w-8"
                            />
                        </div>

                        <div
                            className={`inline-flex items-center gap-1.5 rounded-md border px-3 py-1 text-xs font-bold uppercase tracking-wider ${forbidden ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-border-subtle bg-mas-green-soft/60 text-mas-green'}`}
                        >
                            <span>{`Kode ${status}`}</span>
                        </div>

                        <h1 className="mt-4 font-display text-2xl font-bold tracking-tight text-ink sm:text-3xl">
                            {title}
                        </h1>

                        <p className="mt-2.5 text-sm leading-relaxed text-muted">
                            {message}
                        </p>

                        <div className="mt-4 inline-flex max-w-full items-center gap-2 rounded-lg border border-line bg-slate-50 px-3 py-1.5 text-xs text-slate-600">
                            <span className="font-semibold text-slate-500">
                                URL:
                            </span>
                            <code className="truncate font-mono text-ink">
                                {requestedPath}
                            </code>
                        </div>

                        <div className="mt-7 flex flex-col gap-3 sm:flex-row sm:justify-center">
                            {isAuthenticated ? (
                                <>
                                    <a
                                        href={dashboardUrl}
                                        className="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark"
                                    >
                                        <Icon name="grid" className="h-4 w-4" />
                                        <span>Kembali ke Beranda</span>
                                    </a>
                                    <button
                                        type="button"
                                        onClick={() => window.history.back()}
                                        className="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-line bg-white px-5 text-sm font-medium text-ink shadow-sm transition hover:bg-slate-50"
                                    >
                                        <Icon
                                            name="arrow-left"
                                            className="h-4 w-4"
                                        />
                                        <span>Halaman Sebelumnya</span>
                                    </button>
                                </>
                            ) : (
                                <>
                                    <a
                                        href={homeUrl}
                                        className="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark"
                                    >
                                        <Icon
                                            name="arrow-left"
                                            className="h-4 w-4"
                                        />
                                        <span>Kembali ke Halaman Depan</span>
                                    </a>
                                    <a
                                        href={loginUrl}
                                        className="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-line bg-white px-5 text-sm font-medium text-ink shadow-sm transition hover:bg-slate-50"
                                    >
                                        <Icon name="lock" className="h-4 w-4" />
                                        <span>Masuk ke Sistem</span>
                                    </a>
                                </>
                            )}
                        </div>
                    </div>
                </main>

                <footer className="py-5 text-center text-xs text-muted">
                    {`© ${new Date().getFullYear()} PT MAS Supply`}
                </footer>
            </div>
        </>
    );
}

export default function NotFound(props: ErrorPageProps) {
    return <ErrorPage {...props} title="Halaman Tidak Ditemukan" />;
}
