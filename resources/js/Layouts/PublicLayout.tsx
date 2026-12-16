import { Head, usePage } from '@inertiajs/react';
import {
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import type { PublicPageProps } from '@/types/public';

const standards = [
    'Sertifikat Laik Higiene Sanitasi Jasa Boga',
    'Standar Keamanan Pangan Olahan Siap Saji',
    'Formula Resep Terstandarisasi Chef',
    'Audit Mutasi Stok Realtime & Transparan',
    'Perlindungan Privasi Data Pelanggan',
];

const pages = [
    { key: 'home', name: 'welcome', label: 'Beranda' },
    { key: 'about', name: 'pages.about-foodflow', label: 'Tentang' },
    { key: 'features', name: 'pages.features-foodflow', label: 'Fitur' },
] as const;

type LayoutProps = Pick<PublicPageProps, 'active' | 'mitra'> & {
    strip?: ReactNode;
    children: ReactNode;
};

function PublicMetadata() {
    const { app, seo } = usePage<Pick<PublicPageProps, 'seo'>>().props;

    useLayoutEffect(() => {
        // Saat navigasi SPA, serahkan metadata awal dari Blade ke Head.
        const originalTags = document.head.querySelectorAll(
            'meta[name="description"], meta[name="keywords"], meta[property^="og:"], meta[name^="twitter:"], link[rel="canonical"], script[type="application/ld+json"]',
        );
        originalTags.forEach((tag) => {
            if (!tag.hasAttribute('data-inertia')) tag.remove();
        });
        const robots = document.head.querySelector<HTMLMetaElement>(
            'meta[name="robots"]',
        );
        if (robots) robots.content = seo.robots;
        document.body.className = seo.bodyClass;
        return () => {
            if (robots) robots.content = 'noindex, nofollow';
            document.body.className =
                'min-h-screen bg-canvas font-sans antialiased text-ink';
        };
    }, [seo]);

    return (
        <Head>
            <meta name="description" content={seo.description} />
            <meta name="keywords" content={seo.keywords} />
            <link rel="canonical" href={seo.canonical} />
            <meta property="og:type" content="website" />
            <meta property="og:locale" content="id_ID" />
            <meta property="og:site_name" content={app.name} />
            <meta property="og:title" content={seo.title} />
            <meta property="og:description" content={seo.description} />
            <meta property="og:url" content={seo.canonical} />
            <meta property="og:image" content={seo.ogImage} />
            <meta property="og:image:width" content="1200" />
            <meta property="og:image:height" content="630" />
            <meta property="og:image:alt" content={seo.ogImageAlt} />
            <meta name="twitter:card" content="summary_large_image" />
            <meta name="twitter:title" content={seo.title} />
            <meta name="twitter:description" content={seo.description} />
            <meta name="twitter:image" content={seo.ogImage} />
            <meta name="twitter:image:alt" content={seo.ogImageAlt} />
            <script type="application/ld+json">
                {JSON.stringify(seo.schema).replace(/</g, '\\u003c')}
            </script>
            {seo.includeDisplayFonts &&
                !document.head.querySelector(
                    'link[data-async-font][href*="Anton"]',
                ) && (
                    <link
                        rel="stylesheet"
                        href="https://fonts.googleapis.com/css2?family=Anton&family=Playfair+Display:wght@700&display=swap"
                    />
                )}
        </Head>
    );
}

function BrandLogo({ loading = 'eager' }: { loading?: 'eager' | 'lazy' }) {
    const { app } = usePage().props;
    return app.logoUrl ? (
        <img
            src={app.logoUrl}
            alt="Logo FoodFlow"
            width="240"
            height="115"
            loading={loading}
            decoding="async"
            className="h-full w-full object-contain"
        />
    ) : (
        <span className="flex h-full w-full items-center justify-center rounded-input bg-primary font-display font-bold text-white">
            F
        </span>
    );
}

export default function PublicLayout({
    active,
    mitra,
    strip,
    children,
}: LayoutProps) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const mobileMenu = useRef<HTMLDivElement>(null);
    const contactUrl =
        active === 'home' ? '#kontak' : route('welcome') + '#kontak';
    const portalRoute = auth.user ? 'dashboard' : 'login';
    const portalLabel = auth.user ? 'Dashboard' : 'Login Petugas';

    useEffect(() => {
        const updateScroll = () => setScrolled(window.scrollY > 20);
        updateScroll();
        window.addEventListener('scroll', updateScroll, { passive: true });
        return () => window.removeEventListener('scroll', updateScroll);
    }, []);

    useEffect(() => {
        if (!open) return;
        const closeOutside = (event: PointerEvent) => {
            if (
                event.target instanceof Node &&
                !mobileMenu.current?.contains(event.target) &&
                !menuButton.current?.contains(event.target)
            ) {
                setOpen(false);
            }
        };
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
                menuButton.current?.focus();
            }
        };
        window.addEventListener('pointerdown', closeOutside);
        window.addEventListener('keydown', closeOnEscape);
        return () => {
            window.removeEventListener('pointerdown', closeOutside);
            window.removeEventListener('keydown', closeOnEscape);
        };
    }, [open]);

    const links = (mobile: boolean) => {
        const base = mobile
            ? 'flex min-h-[44px] items-center rounded-full px-4 text-body font-medium transition'
            : 'inline-flex min-h-[44px] items-center whitespace-nowrap rounded-full px-3 py-2 text-small font-medium transition lg:px-4';
        const inactive =
            'text-slate-700 hover:bg-primary/10 hover:text-primary';
        return (
            <>
                {pages.map(({ key, name, label }) => (
                    <AppLink
                        key={key}
                        href={route(name)}
                        routeName={name}
                        onClick={() => setOpen(false)}
                        aria-current={active === key ? 'page' : undefined}
                        className={`${base} ${active === key ? 'bg-primary/10 font-semibold text-primary' : inactive}`}
                    >
                        {label}
                    </AppLink>
                ))}
                <a
                    href={contactUrl}
                    onClick={() => setOpen(false)}
                    className={`${base} ${inactive}`}
                >
                    Kontak
                </a>
            </>
        );
    };

    return (
        <>
            <PublicMetadata />
            {strip}
            <header className="sticky top-0 z-50 px-3 pt-3 print:hidden sm:px-6 sm:pt-4">
                <a
                    href="#konten-utama"
                    className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-full focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg"
                >
                    Loncat ke konten utama
                </a>

                <nav
                    aria-label="Navigasi Utama"
                    className={`relative mx-auto max-w-6xl rounded-full border border-line backdrop-blur-md transition-[background-color,box-shadow] duration-300 ${scrolled ? 'bg-white/95 shadow-[0_10px_30px_-10px_rgba(29,78,216,0.25)]' : 'bg-white/85 shadow-sm'}`}
                >
                    <div className="grid h-14 grid-cols-[1fr_auto] items-center gap-2 pl-3 pr-2 sm:h-16 sm:gap-3 sm:pl-4 sm:pr-3 md:grid-cols-[1fr_auto_1fr] lg:pl-5">
                        <AppLink
                            href={route('welcome')}
                            routeName="welcome"
                            className="flex min-h-[44px] min-w-0 items-center gap-2 justify-self-start sm:gap-2.5"
                            onClick={() => setOpen(false)}
                            aria-label="FoodFlow, ke beranda"
                        >
                            <span className="flex h-9 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-white p-1 sm:h-10 sm:w-12">
                                <BrandLogo />
                            </span>
                            <span className="min-w-0 leading-tight">
                                <span className="block truncate font-display text-body font-bold tracking-tight text-ink sm:text-lg">
                                    FoodFlow
                                </span>
                                <span className="hidden truncate text-xs text-muted lg:block">
                                    {mitra.name} &middot; {mitra.city}
                                </span>
                            </span>
                        </AppLink>
                        <div className="hidden items-center gap-0.5 md:flex lg:gap-1">
                            {links(false)}
                        </div>
                        <div className="flex items-center gap-2 justify-self-end">
                            <AppLink
                                href={route(portalRoute)}
                                routeName={portalRoute}
                                className="hidden min-h-[44px] items-center whitespace-nowrap rounded-full bg-primary px-4 text-small font-semibold text-white transition hover:bg-primary-container hover:shadow-glow md:inline-flex lg:px-5"
                            >
                                {portalLabel}
                            </AppLink>
                            <button
                                ref={menuButton}
                                type="button"
                                onClick={() => setOpen((value) => !value)}
                                aria-expanded={open}
                                aria-controls="public-mobile-nav"
                                aria-label={
                                    open
                                        ? 'Tutup menu navigasi'
                                        : 'Buka menu navigasi'
                                }
                                className="flex h-11 w-11 items-center justify-center rounded-full text-ink transition hover:bg-primary/10 hover:text-primary md:hidden"
                            >
                                <Icon
                                    name={open ? 'close' : 'menu'}
                                    className="h-6 w-6"
                                />
                            </button>
                        </div>
                    </div>
                    <div
                        id="public-mobile-nav"
                        ref={mobileMenu}
                        inert={!open}
                        aria-hidden={!open}
                        className={`absolute inset-x-0 top-full mt-2 rounded-3xl border border-line bg-white p-3 shadow-popover transition motion-reduce:transition-none md:hidden ${open ? 'translate-y-0 opacity-100 duration-150 ease-out' : 'pointer-events-none -translate-y-2 opacity-0 duration-100 ease-in'}`}
                    >
                        <div className="flex flex-col gap-1">
                            {links(true)}
                            <AppLink
                                href={route(portalRoute)}
                                routeName={portalRoute}
                                onClick={() => setOpen(false)}
                                className="mt-2 inline-flex min-h-[44px] items-center justify-center rounded-full bg-primary px-5 text-body font-semibold text-white transition hover:bg-primary-container"
                            >
                                {portalLabel}
                            </AppLink>
                        </div>
                    </div>
                </nav>
            </header>
            {children}
            <footer className="overflow-hidden bg-ink text-white/80">
                <div className="mx-auto w-full max-w-[120rem] px-6 pb-8 pt-14 sm:px-10 lg:px-16">
                    <div className="flex flex-col gap-10 lg:flex-row lg:justify-between lg:gap-12">
                        <div className="max-w-sm">
                            <div className="mb-4 flex items-center gap-3">
                                {mitra.logo && (
                                    <span className="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white p-2">
                                        <img
                                            src={mitra.logo}
                                            alt=""
                                            className="h-full w-full object-contain"
                                            loading="lazy"
                                        />
                                    </span>
                                )}
                                <div className="font-display text-h3 text-white">
                                    {mitra.name}
                                </div>
                            </div>
                            <p className="text-small leading-relaxed">
                                Katering nasi kotak, prasmanan, dan acara
                                instansi dari dapur di {mitra.city}.
                            </p>
                        </div>

                        <div>
                            <h3 className="mb-4 text-body font-semibold text-white">
                                Navigasi Halaman
                            </h3>
                            <ul className="space-y-1">
                                <li>
                                    <AppLink
                                        href={route('welcome')}
                                        routeName="welcome"
                                        className="inline-flex min-h-[44px] items-center text-body transition hover:text-white"
                                    >
                                        Beranda
                                    </AppLink>
                                </li>
                                <li>
                                    <AppLink
                                        href={route('pages.about-foodflow')}
                                        routeName="pages.about-foodflow"
                                        className="inline-flex min-h-[44px] items-center text-body transition hover:text-white"
                                    >
                                        Tentang FoodFlow
                                    </AppLink>
                                </li>
                                <li>
                                    <AppLink
                                        href={route('pages.features-foodflow')}
                                        routeName="pages.features-foodflow"
                                        className="inline-flex min-h-[44px] items-center text-body transition hover:text-white"
                                    >
                                        Fitur FoodFlow
                                    </AppLink>
                                </li>
                                <li>
                                    <a
                                        href={contactUrl}
                                        className="inline-flex min-h-[44px] items-center text-body transition hover:text-white"
                                    >
                                        Kontak
                                    </a>
                                </li>
                                <li>
                                    <AppLink
                                        href={route('login')}
                                        routeName="login"
                                        className="inline-flex min-h-[44px] items-center text-body transition hover:text-white"
                                    >
                                        Login Petugas
                                    </AppLink>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <h3 className="mb-4 text-body font-semibold text-white">
                                Kontak Dapur Sentral
                            </h3>
                            <ul className="space-y-1 text-small leading-relaxed">
                                <li className="max-w-[16rem] py-1.5">
                                    {mitra.address}
                                </li>
                                <li className="py-1 text-white/75">
                                    {mitra.hours}
                                </li>
                                <li>
                                    <a
                                        href={mitra.phoneHref}
                                        className="inline-flex min-h-[44px] items-center transition hover:text-white"
                                    >
                                        {mitra.phoneDisplay}
                                    </a>
                                </li>
                                {mitra.wa && (
                                    <li>
                                        <a
                                            href={mitra.wa}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex min-h-[44px] items-center text-sky-200 transition hover:text-white"
                                        >
                                            WhatsApp: {mitra.phoneDisplay}
                                        </a>
                                    </li>
                                )}
                                <li>
                                    <a
                                        href={`mailto:${mitra.email}`}
                                        className="inline-flex min-h-[44px] items-center transition hover:text-white"
                                    >
                                        {mitra.email}
                                    </a>
                                </li>
                            </ul>
                        </div>

                        <div className="max-w-xs">
                            <h3 className="mb-4 text-body font-semibold text-white">
                                Standar &amp; Mutu Usaha
                            </h3>
                            <ul className="space-y-2.5">
                                {standards.map((standard) => (
                                    <li
                                        key={standard}
                                        className="flex items-start gap-2 text-small"
                                    >
                                        <Icon
                                            name="check"
                                            className="mt-0.5 h-3.5 w-3.5 shrink-0 text-sky-300"
                                        />
                                        <span>{standard}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>

                    <div className="mt-8 flex flex-col items-center gap-3">
                        <span className="text-label uppercase text-slate-300">
                            Didukung oleh
                        </span>

                        <AppLink
                            href={route('pages.about-foodflow')}
                            routeName="pages.about-foodflow"
                            className="inline-flex items-center gap-2.5 rounded-xl border border-white/15 bg-white/10 px-4 py-2 text-white shadow-sm transition hover:bg-white/15"
                        >
                            <span className="flex h-8 w-10 items-center justify-center rounded-lg bg-white p-1 shadow-sm">
                                <BrandLogo loading="lazy" />
                            </span>
                            <span className="font-display text-h3 font-semibold text-white">
                                FoodFlow
                            </span>
                        </AppLink>
                    </div>
                </div>
            </footer>
        </>
    );
}
