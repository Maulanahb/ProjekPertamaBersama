import { Head } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import PublicLayout from '@/Layouts/PublicLayout';
import type { AboutProps } from '@/types/public';

export default function About({ active, mitra, seoTitle, faqs }: AboutProps) {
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
                    <span className="font-medium text-ink">
                        Tentang FoodFlow
                    </span>
                </nav>

                <section className="rounded-3xl border border-line bg-white p-5 shadow-card sm:p-10 lg:p-12">
                    <span className="inline-flex items-center rounded-full bg-primary/10 px-3.5 py-1 text-label uppercase text-primary">
                        FoodFlow ERP Katering Indonesia
                    </span>
                    <h1 className="mt-4 break-words font-display text-2xl font-bold tracking-tight text-ink sm:text-4xl">
                        Tentang FoodFlow: Platform ERP Manajemen Katering &amp;
                        Dapur Produksi
                    </h1>
                    <p className="mt-4 text-body leading-relaxed text-muted">
                        <strong>FoodFlow</strong> adalah aplikasi sistem
                        informasi dan ERP katering berbasis web yang membantu
                        dapur sentral mengelola seluruh rantai operasional
                        secara terpadu — mulai dari penerimaan pesanan katering,
                        perhitungan otomatis kebutuhan bahan baku berdasarkan
                        resep standar, pengadaan ke supplier, kontrol kartu stok
                        gudang, realisasi masak harian, hingga pemantauan
                        performa oleh pemilik usaha.
                    </p>
                    <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        {mitra.wa && (
                            <a
                                href={mitra.wa}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-full bg-primary px-5 py-2.5 text-small font-semibold text-white transition hover:bg-primary-dark"
                            >
                                Hubungi via WhatsApp ({mitra.phoneDisplay})
                            </a>
                        )}
                        <AppLink
                            href={route('pages.features-foodflow')}
                            routeName="pages.features-foodflow"
                            className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-full border border-primary/30 bg-primary/5 px-5 py-2.5 text-small font-semibold text-primary transition hover:bg-primary/10"
                        >
                            Lihat Fitur FoodFlow
                        </AppLink>
                        <AppLink
                            href={route('welcome')}
                            routeName="welcome"
                            className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-full border border-line bg-white px-5 py-2.5 text-small font-semibold text-ink transition hover:bg-slate-50"
                        >
                            Kembali ke Beranda
                        </AppLink>
                    </div>
                </section>

                <section className="grid grid-cols-1 gap-4 sm:gap-6 md:grid-cols-2">
                    <article className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                        <h2 className="font-display text-lg font-bold text-ink sm:text-xl">
                            1. Admin &amp; Operasional Pesanan
                        </h2>
                        <p className="mt-2 text-body leading-relaxed text-muted">
                            Mengelola master data supplier, pelanggan, bahan
                            baku, menu hidangan, pesanan katering, serta
                            manajemen akses akun staf termasuk dukungan Google
                            SSO.
                        </p>
                    </article>
                    <article className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                        <h2 className="font-display text-lg font-bold text-ink sm:text-xl">
                            2. Gudang &amp; Pengadaan Bahan
                        </h2>
                        <p className="mt-2 text-body leading-relaxed text-muted">
                            Memantau peringatan stok minimum, menerbitkan
                            Purchase Order, memeriksa kondisi fisik saat
                            Penerimaan Bahan, memverifikasi permintaan dapur,
                            dan mencatat Kartu Stok.
                        </p>
                    </article>
                    <article className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                        <h2 className="font-display text-lg font-bold text-ink sm:text-xl">
                            3. Tim Produksi &amp; Ahli Gizi
                        </h2>
                        <p className="mt-2 text-body leading-relaxed text-muted">
                            Menyusun Rencana Produksi dari pesanan
                            terkonfirmasi, mengatur komposisi resep dan
                            informasi gizi per porsi, mengajukan bahan ke
                            gudang, serta mencatat realisasi porsi dan pemakaian
                            bahan aktual.
                        </p>
                    </article>
                    <article className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                        <h2 className="font-display text-lg font-bold text-ink sm:text-xl">
                            4. Owner &amp; Laporan Eksekutif
                        </h2>
                        <p className="mt-2 text-body leading-relaxed text-muted">
                            Memantau capaian produksi dan efisiensi pemakaian
                            bahan secara realtime, mengevaluasi kelengkapan gizi
                            menu, serta mencetak laporan resmi Produksi,
                            Persediaan, dan Supplier.
                        </p>
                    </article>
                </section>

                <section className="rounded-3xl border border-line bg-white p-5 shadow-card sm:p-10">
                    <h2 className="font-display text-xl font-bold text-ink sm:text-2xl">
                        Pertanyaan yang Sering Diajukan (FAQ) tentang FoodFlow
                    </h2>
                    <div className="mt-6 divide-y divide-line">
                        {faqs.map((faq) => (
                            <div
                                key={faq.q}
                                className="py-5 first:pt-0 last:pb-0"
                            >
                                <h3 className="font-display text-base font-semibold text-ink sm:text-lg">
                                    {faq.q}
                                </h3>
                                <p className="mt-2 text-body leading-relaxed text-muted">
                                    {faq.a}
                                </p>
                            </div>
                        ))}
                    </div>
                </section>
            </main>
        </PublicLayout>
    );
}
