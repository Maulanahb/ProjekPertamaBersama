import { Head } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';

const FLOW_STEPS = [
    {
        step: '01',
        title: 'Pesanan RS (PO Masuk)',
        icon: 'inbox',
        desc: 'Rumah sakit mengirim PO melalui Portal RS, PDF, foto, Excel, atau pesan WhatsApp. Sistem mengekstrak daftar bahan secara otomatis untuk ditinjau dan disetujui Admin.',
    },
    {
        step: '02',
        title: 'Belanja & Packing',
        icon: 'shopping-cart',
        desc: 'Tim Gudang menyiapkan belanja bahan baku berdasarkan rekap PO, mencatat harga pasar aktual, mengunggah nota belanja, dan menyiapkan Surat Jalan pengiriman.',
    },
    {
        step: '03',
        title: 'Nota Harian & Pengiriman',
        icon: 'truck',
        desc: 'Setelah barang dikirim dan diterima dapur/gizi rumah sakit, Admin menerbitkan Nota Pengiriman harian per PO sebagai bukti serah terima resmi.',
    },
    {
        step: '04',
        title: 'Invoice Bulanan & Pembayaran',
        icon: 'file',
        desc: 'Seluruh Nota Harian direkap otomatis menjadi Invoice bulanan anti-duplikat, dikirim ke bagian keuangan RS, lalu diverifikasi pelunasannya oleh Pemilik.',
    },
] as const;

const ROLES = [
    {
        name: 'Pemilik (Super Admin)',
        desc: 'Akses penuh ERP, harga beli & kontrak, persetujuan akhir, verifikasi pelunasan invoice, koreksi nota, serta laporan laba dan margin.',
    },
    {
        name: 'Admin Operasional',
        desc: 'Mengelola PO masuk, revisi pesanan, pemantauan belanja, penerbitan Nota Harian, persiapan Invoice bulanan, dan katalog bahan.',
    },
    {
        name: 'Staf Gudang',
        desc: 'Menangani Belanja & Packing, input harga pasar & nota belanja, penerimaan fisik barang, stok bahan baku, kartu stok, dan Surat Jalan.',
    },
    {
        name: 'Portal Rumah Sakit',
        desc: 'Mengajukan PO langsung, meninjau hasil ekstraksi pesanan, memantau status pengiriman, dan melihat daftar invoice khusus rumah sakitnya.',
    },
] as const;

export default function Workflow() {
    const currentYear = new Date().getFullYear();

    return (
        <>
            <Head title="Alur Kerja Operasional — PT. Manggala Areta Solusindo" />

            <div className="min-h-screen bg-canvas text-ink">
                <header className="border-b border-border-subtle bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                        <AppLink
                            href={route('login')}
                            routeName="login"
                            className="flex items-center gap-3"
                        >
                            <img
                                src="/images/logo-ptmas.png"
                                alt="PT. Manggala Areta Solusindo"
                                className="h-9 w-auto object-contain"
                            />
                        </AppLink>

                        <AppLink
                            href={route('login')}
                            routeName="login"
                            className="inline-flex h-10 items-center gap-2 rounded-[10px] bg-mas-red px-4 text-xs font-semibold text-white transition-colors duration-150 hover:bg-mas-red-dark"
                        >
                            <span>Masuk Dasbor</span>
                            <Icon name="arrow" className="h-3.5 w-3.5" />
                        </AppLink>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl px-6 py-12">
                    <div className="max-w-2xl">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.16em] text-mas-green">
                            Alur Kerja Sistem
                        </p>
                        <h1 className="mt-2 font-sans text-3xl font-bold tracking-tight text-ink sm:text-4xl">
                            Satu platform dari PO rumah sakit hingga invoice bulanan.
                        </h1>
                        <p className="mt-3 text-sm leading-relaxed text-muted">
                            Alur operasional terintegrasi PT. Manggala Areta Solusindo memastikan setiap pesanan tercatat rapi, terkirim tepat waktu, dan tertagih akurat.
                        </p>
                    </div>

                    <section className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        {FLOW_STEPS.map((item) => (
                            <div
                                key={item.step}
                                className="flex flex-col rounded-[20px] border border-border-subtle bg-white p-6 shadow-card"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="inline-flex h-10 w-10 items-center justify-center rounded-[10px] bg-mas-green-soft text-mas-green-dark">
                                        <Icon
                                            name={item.icon}
                                            className="h-5 w-5"
                                        />
                                    </span>
                                    <span className="tabular text-xs font-bold text-mas-red">
                                        TAHAP {item.step}
                                    </span>
                                </div>
                                <h2 className="mt-5 font-sans text-base font-semibold text-ink">
                                    {item.title}
                                </h2>
                                <p className="mt-2 text-xs leading-relaxed text-muted">
                                    {item.desc}
                                </p>
                            </div>
                        ))}
                    </section>

                    <section className="mt-12 rounded-[20px] border border-border-subtle bg-white p-8 shadow-card">
                        <h2 className="font-sans text-xl font-bold text-ink">
                            Peran Pengguna dalam Sistem
                        </h2>
                        <p className="mt-1 text-xs text-muted">
                            Hak akses dan informasi dipisahkan secara ketat sesuai tugas masing-masing peran.
                        </p>

                        <div className="mt-6 grid gap-5 sm:grid-cols-2">
                            {ROLES.map((role) => (
                                <div
                                    key={role.name}
                                    className="rounded-[12px] border border-border-subtle bg-canvas p-4"
                                >
                                    <h3 className="text-sm font-semibold text-mas-green-dark">
                                        {role.name}
                                    </h3>
                                    <p className="mt-1.5 text-xs leading-relaxed text-muted">
                                        {role.desc}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </section>

                    <div className="mt-10 flex flex-col items-center justify-between gap-4 rounded-[20px] bg-mas-green-dark p-8 text-white sm:flex-row">
                        <div>
                            <h2 className="font-sans text-lg font-semibold">
                                Siap mengakses sistem operasional?
                            </h2>
                            <p className="mt-1 text-xs text-white/85">
                                Masuk menggunakan akun terdaftar atau ajukan akun staf baru ke Admin.
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <AppLink
                                href={route('account-request.create')}
                                routeName="account-request.create"
                                className="inline-flex h-10 items-center justify-center rounded-[10px] border border-white/25 bg-white/10 px-4 text-xs font-semibold text-white transition hover:bg-white/20"
                            >
                                Ajukan Akun Staf
                            </AppLink>
                            <AppLink
                                href={route('login')}
                                routeName="login"
                                className="inline-flex h-10 items-center justify-center gap-2 rounded-[10px] bg-mas-red px-4 text-xs font-semibold text-white transition hover:bg-mas-red-dark"
                            >
                                <span>Masuk Dasbor</span>
                                <Icon name="arrow" className="h-3.5 w-3.5" />
                            </AppLink>
                        </div>
                    </div>
                </main>

                <footer className="border-t border-border-subtle bg-white py-6 text-center text-xs text-muted">
                    &copy; {currentYear} PT. Manggala Areta Solusindo
                </footer>
            </div>
        </>
    );
}
