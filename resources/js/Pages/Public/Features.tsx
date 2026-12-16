import { Head } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import PublicLayout from '@/Layouts/PublicLayout';
import type { FeaturesProps } from '@/types/public';

export default function Features({
    active,
    mitra,
    seoTitle,
    modules,
}: FeaturesProps) {
    return (
        <PublicLayout active={active} mitra={mitra}>
            <Head title={seoTitle} />
            <main
                id="konten-utama"
                className="mx-auto max-w-5xl space-y-8 px-4 py-8 sm:space-y-12 sm:px-6 sm:py-16"
            >
                <nav
                    aria-label="Breadcrumb"
                    className="flex flex-wrap items-center gap-2 text-small text-muted"
                >
                    <AppLink
                        href={route('welcome')}
                        routeName="welcome"
                        className="inline-flex min-h-[44px] items-center transition hover:text-primary"
                    >
                        Beranda
                    </AppLink>
                    <span>/</span>
                    <span className="font-medium text-ink">Fitur FoodFlow</span>
                </nav>

                <section className="rounded-3xl border border-line bg-white p-5 shadow-card sm:p-10 lg:p-12">
                    <span className="inline-flex items-center rounded-full bg-primary/10 px-3.5 py-1 text-label uppercase text-primary">
                        Arsitektur Modul FoodFlow
                    </span>
                    <h1 className="mt-4 break-words font-display text-2xl font-bold tracking-tight text-ink sm:text-4xl">
                        Fitur Lengkap FoodFlow ERP untuk Operasional Katering
                        Modern
                    </h1>
                    <p className="mt-4 text-body leading-relaxed text-muted">
                        Setiap modul di <strong>FoodFlow</strong> saling
                        terhubung secara kronologis sehingga pesanan pelanggan,
                        kebutuhan bahan baku, transaksi gudang, hingga laporan
                        produksi, persediaan, supplier, dan gizi selalu
                        konsisten tanpa input berulang.
                    </p>
                </section>

                <section className="grid grid-cols-1 gap-4 sm:gap-6 md:grid-cols-2">
                    {modules.map((mod, index) => (
                        <article
                            key={mod.title}
                            className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6"
                        >
                            <span className="text-label uppercase text-primary">
                                Modul {String(index + 1).padStart(2, '0')}
                            </span>
                            <h2 className="mt-1.5 font-display text-lg font-bold text-ink sm:text-xl">
                                {mod.title}
                            </h2>
                            <p className="mt-2 text-body leading-relaxed text-muted">
                                {mod.desc}
                            </p>
                        </article>
                    ))}
                </section>

                <section className="rounded-3xl bg-ink p-5 text-white sm:p-10">
                    <h2 className="font-display text-xl font-bold sm:text-2xl">
                        Siap Menggunakan FoodFlow?
                    </h2>
                    <p className="mt-2 max-w-2xl text-body text-white/80">
                        Hubungi Dapur Tiara untuk pemesanan katering atau masuk
                        ke portal staf operasional. Informasi lengkap mengenai
                        arsitektur sistem juga tersedia di halaman Tentang
                        FoodFlow.
                    </p>
                    <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        {mitra.wa && (
                            <a
                                href={mitra.wa}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-[44px] items-center justify-center rounded-full bg-primary px-5 py-2.5 text-small font-semibold text-white transition hover:bg-primary-dark"
                            >
                                Hubungi via WhatsApp ({mitra.phoneDisplay})
                            </a>
                        )}
                        <AppLink
                            href={route('pages.about-foodflow')}
                            routeName="pages.about-foodflow"
                            className="inline-flex min-h-[44px] items-center justify-center rounded-full border border-white/25 bg-white/10 px-5 py-2.5 text-small font-semibold text-white transition hover:bg-white/20"
                        >
                            Baca Tentang FoodFlow
                        </AppLink>
                        <AppLink
                            href={route('welcome')}
                            routeName="welcome"
                            className="inline-flex min-h-[44px] items-center justify-center rounded-full border border-white/25 bg-transparent px-5 py-2.5 text-small font-semibold text-white transition hover:bg-white/10"
                        >
                            Kembali ke Beranda
                        </AppLink>
                    </div>
                </section>
            </main>
        </PublicLayout>
    );
}
