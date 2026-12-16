import { Head, usePage } from '@inertiajs/react';
import {
    Fragment,
    useEffect,
    useRef,
    useState,
    type CSSProperties,
} from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import PublicLayout from '@/Layouts/PublicLayout';
import type { Mitra, WelcomeProps } from '@/types/public';

const primaryButton =
    'inline-flex items-center justify-center gap-2 rounded-full bg-primary px-6 py-3 text-body font-semibold text-white transition hover:bg-primary-container hover:shadow-glow active:scale-[0.98]';
const secondaryButton =
    'inline-flex items-center justify-center gap-2 rounded-full border border-primary/30 bg-white/80 px-6 py-3 text-body font-semibold text-primary transition hover:bg-white';

export default function Welcome({
    active,
    mitra,
    seoTitle,
    hero,
    stats,
    menu,
    menuBackground,
    teamImage,
    roles,
}: WelcomeProps) {
    const { auth } = usePage().props;
    useEffect(() => {
        const targets = document.querySelectorAll('.reveal, .reveal-group');
        if (window.location.hash) {
            document
                .getElementById(window.location.hash.slice(1))
                ?.scrollIntoView();
        }
        if (
            !('IntersectionObserver' in window) ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            targets.forEach((element) => element.classList.add('visible'));
            return;
        }
        const observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                        observer.unobserve(entry.target);
                    }
                }
            },
            { threshold: 0.02, rootMargin: '120px 0px' },
        );
        targets.forEach((element) => observer.observe(element));
        return () => observer.disconnect();
    }, []);

    return (
        <PublicLayout
            active={active}
            mitra={mitra}
            strip={
                <div className="bg-ink px-4 py-1 text-center text-small text-white/90 print:hidden">
                    Sistem dapur ini dibuat oleh tim{' '}
                    <strong className="font-semibold text-white">
                        FoodFlow
                    </strong>
                    , ERP untuk katering dan dapur sentral.
                    <AppLink
                        href={route('pages.features-foodflow')}
                        routeName="pages.features-foodflow"
                        className="ml-1 inline-flex min-h-[44px] items-center font-semibold text-sky-200 underline underline-offset-4 hover:text-white"
                    >
                        Lihat fitur lengkapnya
                    </AppLink>
                </div>
            }
        >
            <Head title={seoTitle} />
            <style>{landingStyles}</style>
            <main id="konten-utama">
                <Hero hero={hero} mitra={mitra} stats={stats} />
                <Menu
                    menu={menu}
                    menuBackground={menuBackground}
                    mitra={mitra}
                />
                <Advantages roles={roles} teamImage={teamImage} />
                <Workflow mitra={mitra} />
                <section
                    id="kontak"
                    className="relative scroll-mt-24 overflow-hidden bg-gradient-to-br from-wash-from via-wash-via to-wash-to py-20"
                >
                    <div
                        className="pointer-events-none absolute inset-0 overflow-hidden"
                        aria-hidden="true"
                    >
                        <div className="absolute -right-40 top-24 h-[520px] w-[520px] rounded-full bg-primary-container/20 blur-3xl"></div>
                        <div className="absolute -bottom-24 -left-28 h-96 w-96 rounded-full bg-cyan-ops/20 blur-3xl"></div>
                    </div>

                    <div
                        className="pointer-events-none absolute inset-x-0 top-0 h-48 bg-gradient-to-b from-canvas to-transparent"
                        aria-hidden="true"
                    ></div>

                    <div className="relative z-10 mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8">
                        <div className="text-center lg:text-left">
                            <h2 className="reveal mb-4 font-display text-3xl font-bold text-ink sm:text-4xl">
                                Siap Memesan Katering
                                <br className="hidden sm:block" /> untuk Acara
                                Anda?
                            </h2>
                            <p className="reveal mx-auto mb-8 max-w-lg text-body text-slate-700 lg:mx-0">
                                Hubungi kami untuk konsultasi menu, jumlah
                                porsi, dan jadwal kirim. Pesanan dicatat
                                langsung di sistem sehingga tidak ada yang
                                terlewat.
                            </p>
                            <div className="reveal mb-8 flex flex-wrap justify-center gap-3 lg:justify-start">
                                {mitra.wa && (
                                    <a
                                        href={mitra.wa}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className={primaryButton}
                                    >
                                        <Icon
                                            name="arrow"
                                            className="h-5 w-5"
                                        />{' '}
                                        Pesan via WhatsApp
                                    </a>
                                )}
                                <a
                                    href={mitra.phoneHref}
                                    className={
                                        mitra.wa
                                            ? secondaryButton
                                            : primaryButton
                                    }
                                >
                                    {mitra.phoneDisplay}
                                </a>
                                <a
                                    href={`mailto:${mitra.email}`}
                                    className={secondaryButton}
                                >
                                    {mitra.email}
                                </a>
                            </div>
                            <ul className="reveal space-y-1.5 text-small text-slate-700">
                                <li>{mitra.address}</li>
                                <li className="flex items-center justify-center gap-2 lg:justify-start">
                                    <Icon
                                        name="clock"
                                        className="h-4 w-4 text-primary"
                                    />{' '}
                                    {mitra.hours}
                                </li>
                            </ul>
                        </div>

                        <div className="reveal w-full max-w-md justify-self-center rounded-card border border-line bg-white p-6 text-left shadow-popover sm:p-8 lg:justify-self-end">
                            <div className="mb-1 flex items-center gap-2 text-label uppercase text-primary">
                                <Icon name="lock" className="h-3.5 w-3.5" />{' '}
                                Portal Petugas Dapur
                            </div>
                            <p className="mb-5 text-small text-muted">
                                Khusus staf yang akunnya sudah didaftarkan
                                Admin: Admin, Gudang, Produksi, dan Owner.
                            </p>
                            {auth.user ? (
                                <AppLink
                                    href={route('dashboard')}
                                    routeName="dashboard"
                                    className={`${primaryButton} w-full`}
                                >
                                    <Icon name="grid" className="h-5 w-5" />{' '}
                                    Buka Dashboard Saya
                                </AppLink>
                            ) : (
                                <>
                                    <AppLink
                                        href={route('login')}
                                        routeName="login"
                                        className={`${primaryButton} w-full`}
                                    >
                                        <Icon
                                            name="arrow"
                                            className="h-5 w-5"
                                        />{' '}
                                        Login Petugas
                                    </AppLink>

                                    {route().has('auth.google') && (
                                        <a
                                            href={route('auth.google')}
                                            className="mt-3 inline-flex w-full items-center justify-center gap-2.5 rounded-full border border-line bg-white px-6 py-3 text-body font-medium text-ink transition hover:bg-canvas"
                                        >
                                            <Icon
                                                name="key"
                                                className="h-4 w-4"
                                            />{' '}
                                            Masuk dengan Google SSO
                                        </a>
                                    )}
                                </>
                            )}
                        </div>
                    </div>
                </section>
            </main>
        </PublicLayout>
    );
}

function Hero({
    hero,
    stats,
    mitra,
}: Pick<WelcomeProps, 'hero' | 'stats' | 'mitra'>) {
    return (
        <section
            id="beranda"
            aria-labelledby="hero-judul"
            className="kh scroll-mt-24 relative flex min-h-[100svh] overflow-hidden bg-gradient-to-br from-sidebar-start to-sidebar-end text-white"
        >
            {hero.image && (
                <img
                    src={hero.image}
                    srcSet={
                        hero.mobile
                            ? `${hero.mobile} 768w, ${hero.image} 1220w`
                            : undefined
                    }
                    sizes={hero.mobile ? '100vw' : undefined}
                    alt={`Hidangan katering ${mitra.name}`}
                    width="1220"
                    height="650"
                    className="absolute inset-0 h-full w-full object-cover"
                    fetchPriority="high"
                    decoding="async"
                />
            )}

            <div
                className="absolute inset-0 bg-gradient-to-b from-sidebar-start/70 via-primary/10 to-sidebar-end/50"
                aria-hidden="true"
            ></div>

            <div
                className="absolute inset-x-0 bottom-0 h-32 bg-gradient-to-b from-transparent to-[#cfe2fc]"
                aria-hidden="true"
            ></div>

            <div className="relative z-10 mx-auto flex w-full max-w-[100rem] flex-col px-4 pb-32 pt-28 sm:px-8 sm:pt-32">
                <div className="flex flex-1 items-center justify-between gap-6 py-8">
                    <a
                        href="#menu-pilihan"
                        className="relative hidden h-28 w-28 shrink-0 sm:block"
                        aria-label="Lihat menu pilihan"
                    >
                        <svg
                            viewBox="0 0 120 120"
                            className="kh-spin h-full w-full"
                            aria-hidden="true"
                        >
                            <defs>
                                <path
                                    id="kh-c"
                                    d="M60 60m-46 0a46 46 0 1 1 92 0a46 46 0 1 1 -92 0"
                                />
                            </defs>
                            <text fill="#fff" fontSize="10.5" fontWeight="700">
                                <textPath
                                    href="#kh-c"
                                    textLength="283"
                                    lengthAdjust="spacing"
                                >
                                    PESAN SEKARANG • LIHAT MENU •
                                </textPath>
                            </text>
                        </svg>
                        <span className="absolute left-1/2 top-1/2 flex h-12 w-12 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white text-ink">
                            <svg
                                className="h-5 w-5"
                                viewBox="0 0 20 20"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M6 14 14 6M7 6h7v7" />
                            </svg>
                        </span>
                    </a>

                    <div className="max-w-sm">
                        <p className="mb-2 text-small font-bold uppercase tracking-wider text-sky-100 [text-shadow:0_1px_8px_rgba(0,0,0,.5)]">
                            {mitra.name} &middot; {mitra.city}
                        </p>
                        <p className="text-small font-semibold uppercase leading-relaxed tracking-wide [text-shadow:0_1px_8px_rgba(0,0,0,.5)] sm:text-body">
                            {hero.tagline}
                        </p>
                    </div>

                    <div className="hidden items-center gap-2 md:flex">
                        <span className="flex h-10 w-10 items-center justify-center rounded-full bg-white text-ink">
                            <Icon name="cart" className="h-5 w-5" />
                        </span>
                        <span className="rounded-full border border-white/70 px-4 py-2 text-small font-bold uppercase backdrop-blur-sm">
                            Sudah lapar?
                        </span>
                    </div>
                </div>

                <div className="grid items-end gap-8 lg:grid-cols-[minmax(0,1fr)_19.5rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="relative min-w-0">
                        <span className="absolute right-[8%] top-[6%] z-10 hidden -rotate-6 rounded-full bg-primary px-5 py-2 font-display text-body font-extrabold uppercase text-white shadow-lg md:block">
                            Ayo pesan!
                        </span>
                        <h1 id="hero-judul">
                            <span className="kh-title block text-[clamp(3.75rem,13.5vw,15rem)] xl:text-[clamp(5.5rem,16vw,18rem)] leading-[.84] [text-shadow:0_4px_30px_rgba(0,0,0,.35)]">
                                {hero.title}
                            </span>
                            <span className="sr-only">
                                FoodFlow ERP Katering — {mitra.name}, katering{' '}
                                {mitra.city}
                            </span>
                        </h1>
                    </div>

                    <div className="relative w-full rounded-[1.75rem] bg-gradient-to-br from-primary to-primary-container p-5 text-white shadow-popover lg:mb-2">
                        {hero.thumbnail && (
                            <a
                                href="#menu-pilihan"
                                aria-label="Lihat menu pilihan"
                                className="absolute -top-9 right-4 hidden h-24 w-36 overflow-hidden rounded-2xl border-4 border-white bg-white shadow-lg sm:block"
                            >
                                <img
                                    src={hero.thumbnail}
                                    alt=""
                                    width="144"
                                    height="96"
                                    className="h-full w-full object-cover"
                                    loading="lazy"
                                    decoding="async"
                                />
                                <span className="absolute inset-0 flex items-center justify-center">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-full bg-white text-ink shadow">
                                        <svg
                                            className="h-4 w-4"
                                            viewBox="0 0 20 20"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2.2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            aria-hidden="true"
                                        >
                                            <path d="M6 14 14 6M7 6h7v7" />
                                        </svg>
                                    </span>
                                </span>
                            </a>
                        )}
                        <div className="font-display text-[2.25rem] font-extrabold leading-none">
                            {stats[0][1]}
                        </div>
                        <div className="text-small font-bold uppercase">
                            porsi / hari
                        </div>
                        <div className="mt-10 flex items-end justify-between gap-3">
                            <div className="text-small font-bold uppercase leading-tight">
                                Lihat menu
                                <br />
                                pilihan kami
                            </div>
                            <a
                                href="#menu-pilihan"
                                className="inline-flex min-h-[44px] items-center gap-2 rounded-full bg-white px-5 text-small font-bold uppercase text-primary transition hover:bg-sky-50"
                            >
                                Jelajahi
                                <svg
                                    className="h-4 w-4"
                                    viewBox="0 0 20 20"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M6 14 14 6M7 6h7v7" />
                                </svg>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

function useCarousel(count: number, delay: number, start = 0) {
    const [index, setIndex] = useState(start);
    const [paused, setPaused] = useState(
        () => window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    );
    const [hovering, setHovering] = useState(false);
    const [focused, setFocused] = useState(false);

    useEffect(() => {
        if (paused || hovering || focused) return;
        const timer = window.setInterval(
            () => setIndex((current) => (current + 1) % count),
            delay,
        );
        return () => window.clearInterval(timer);
    }, [count, delay, paused, hovering, focused]);

    const half = Math.floor(count / 2);
    return {
        index,
        paused,
        toggle: () => setPaused((value) => !value),
        go: (next: number) => setIndex((next + count) % count),
        distance: (i: number) => ((i - index + count + half) % count) - half,
        events: {
            onMouseEnter: () => setHovering(true),
            onMouseLeave: () => setHovering(false),
            onFocus: () => setFocused(true),
            onBlur: () => setFocused(false),
        },
    };
}

const cardPositions = [
    { x: 0, rotation: 0, scale: 1, opacity: 1, zIndex: 4 },
    { x: 1.05, rotation: 9, scale: 0.6, opacity: 0.95, zIndex: 3 },
    { x: 1.9, rotation: 16, scale: 0.42, opacity: 0.6, zIndex: 2 },
];

function menuPosition(distance: number): CSSProperties {
    const { x, rotation, scale, opacity, zIndex } =
        cardPositions[Math.abs(distance)];
    const direction = Math.sign(distance);
    return {
        width: 'var(--u)',
        height: 'calc(var(--u)*1.25)',
        transform: `translate(-50%,-50%) translateX(calc(var(--u)*${direction * x})) rotate(${direction * rotation}deg) scale(${scale})`,
        opacity,
        zIndex,
    };
}

function Menu({
    menu,
    menuBackground,
    mitra,
}: Pick<WelcomeProps, 'menu' | 'menuBackground' | 'mitra'>) {
    const { index, paused, toggle, go, distance, events } = useCarousel(
        menu.length,
        4500,
    );
    const swipeStart = useRef<number | null>(null);
    const swiped = useRef(false);

    return (
        <section
            id="menu-pilihan"
            aria-label="Menu pilihan"
            {...events}
            onKeyDown={(event) => {
                if (event.key === 'ArrowLeft') go(index - 1);
                if (event.key === 'ArrowRight') go(index + 1);
            }}
            className="mh relative flex min-h-[100svh] scroll-mt-24 flex-col items-center overflow-hidden pb-14 pt-16 text-ink sm:pt-20"
        >
            <h2 className="sr-only">Menu pilihan {mitra.name}</h2>

            <div className="mh-bg" aria-hidden="true">
                {menuBackground && (
                    <img
                        src={menuBackground}
                        alt=""
                        className="mh-photo"
                        loading="lazy"
                        decoding="async"
                    />
                )}
                <div className="mh-spin">
                    <i
                        className="mh-blob"
                        style={
                            {
                                '--x': '-32vmax',
                                '--y': '-26vmax',
                                '--c': '#ffffff',
                            } as CSSProperties
                        }
                    ></i>
                    <i
                        className="mh-blob"
                        style={
                            {
                                '--x': '34vmax',
                                '--y': '-18vmax',
                                '--c': '#8fbcf9',
                            } as CSSProperties
                        }
                    ></i>
                    <i
                        className="mh-blob"
                        style={
                            {
                                '--x': '-30vmax',
                                '--y': '30vmax',
                                '--c': '#9fcaff',
                            } as CSSProperties
                        }
                    ></i>
                    <i
                        className="mh-blob"
                        style={
                            {
                                '--x': '34vmax',
                                '--y': '28vmax',
                                '--c': '#ffffff',
                            } as CSSProperties
                        }
                    ></i>
                </div>
                <div className="mh-core"></div>
                <svg className="mh-grain" width="100%" height="100%">
                    <filter id="mh-noise">
                        <feTurbulence
                            type="fractalNoise"
                            baseFrequency=".8"
                            numOctaves="2"
                            stitchTiles="stitch"
                        />
                        <feColorMatrix
                            type="matrix"
                            values=".33 .33 .33 0 0 .33 .33 .33 0 0 .33 .33 .33 0 0 0 0 0 0 1"
                        />
                    </filter>
                    <rect width="100%" height="100%" filter="url(#mh-noise)" />
                </svg>
            </div>

            <div
                className="pointer-events-none absolute inset-x-0 top-0 h-40 bg-gradient-to-b from-[#cfe2fc] to-transparent"
                aria-hidden="true"
            ></div>

            <div
                className="pointer-events-none absolute inset-x-0 bottom-0 h-56 bg-gradient-to-b from-transparent to-white"
                aria-hidden="true"
            ></div>

            <div
                className="relative z-30 w-full max-w-3xl px-4 text-center"
                aria-live="polite"
            >
                <div className="grid w-full">
                    {menu.map((item, i) => (
                        <div
                            key={item.name}
                            className={`col-start-1 row-start-1 transition duration-500 motion-reduce:transition-none ${index === i ? 'translate-y-0 opacity-100' : 'pointer-events-none translate-y-3 opacity-0'}`}
                            aria-hidden={index !== i}
                        >
                            <div
                                style={{
                                    fontFamily:
                                        "'Playfair Display', Georgia, serif",
                                }}
                                className="text-[clamp(2.5rem,7vw,5.25rem)] font-extrabold italic leading-[1.02] tracking-normal"
                            >
                                {item.name}
                            </div>
                            <p className="mx-auto mt-3 max-w-md text-body font-medium text-slate-800">
                                {item.note}
                            </p>
                        </div>
                    ))}
                </div>
            </div>

            <div
                className="relative isolate w-full flex-1 touch-pan-y"
                style={
                    {
                        '--u': 'clamp(12rem,min(36vw,34svh),20rem)',
                        minHeight: 'calc(var(--u)*2.3)',
                    } as CSSProperties
                }
                onPointerDown={(event) => {
                    swiped.current = false;
                    swipeStart.current = event.clientX;
                }}
                onPointerCancel={() => {
                    swipeStart.current = null;
                }}
                onPointerUp={(event) => {
                    if (swipeStart.current === null) return;
                    const delta = event.clientX - swipeStart.current;
                    swipeStart.current = null;
                    if (Math.abs(delta) > 50) {
                        swiped.current = true;
                        go(index + (delta < 0 ? 1 : -1));
                    }
                }}
            >
                {menu.map((item, i) => {
                    const selected = index === i;
                    const show = selected ? 'opacity-100' : 'opacity-0';
                    return (
                        <button
                            key={item.name}
                            type="button"
                            onClick={(event) => {
                                if (!swiped.current || event.detail === 0)
                                    go(i);
                            }}
                            aria-pressed={selected}
                            aria-label={`Tampilkan ${item.name}`}
                            className={`mh-card absolute left-1/2 top-[56%] rounded-[2rem] shadow-popover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary ${selected ? 'mh-bare z-10' : ''}`}
                            style={menuPosition(distance(i))}
                        >
                            <span
                                className={`mh-floor pointer-events-none absolute left-1/2 transition-opacity duration-700 ${show}`}
                                aria-hidden="true"
                                style={{
                                    top: `calc(var(--u)*${(0.645 + 0.75 * item.r).toFixed(3)})`,
                                }}
                            />
                            <svg
                                className={`mh-steam pointer-events-none absolute left-1/2 transition-opacity duration-700 ${show}`}
                                viewBox="0 0 120 100"
                                fill="none"
                                aria-hidden="true"
                                style={{
                                    top: `calc(var(--u)*${(0.725 - 0.75 * item.r).toFixed(3)})`,
                                    width: 'calc(var(--u)*.5)',
                                    height: 'calc(var(--u)*.4)',
                                    transform: 'translate(-50%,-100%)',
                                }}
                            >
                                <path d="M30 100q-12-16 0-32t0-32t0-32" />
                                <path d="M60 100q-12-16 0-32t0-32t0-32" />
                                <path d="M90 100q-12-16 0-32t0-32t0-32" />
                            </svg>
                            <span
                                className={`relative block h-full w-full p-4 transition-all duration-700 motion-reduce:transition-none ${selected ? 'scale-[1.5] !p-0' : ''}`}
                            >
                                <img
                                    src={item.img}
                                    alt=""
                                    width="240"
                                    height="115"
                                    draggable={false}
                                    className={`mh-pic h-full w-full object-contain ${selected ? 'mh-bob mh-pic-on' : ''}`}
                                    loading="lazy"
                                    decoding="async"
                                />
                            </span>

                            <span
                                className={`absolute inset-x-3 bottom-3 rounded-full bg-ink/70 py-1.5 text-center text-[1.2rem] font-semibold text-white backdrop-blur transition-opacity duration-500 ${selected ? 'opacity-0' : 'opacity-100'}`}
                            >
                                {item.name}
                            </span>
                        </button>
                    );
                })}
            </div>

            <div className="relative z-20 flex w-full max-w-3xl flex-col items-center px-4 text-center">
                <div className="mb-4 flex items-center gap-3 rounded-[40px] border border-line bg-white py-2 pl-5 pr-2 text-ink shadow-card">
                    <span className="tabular text-small font-semibold">
                        Menjawab Segala Kebutuhanmu
                    </span>
                    <span className="inline-flex min-h-[40px] items-center gap-1.5 rounded-[40px] bg-primary px-4 text-small font-semibold text-white">
                        {menu[index].price}
                    </span>
                </div>
                <div className="mt-2 flex items-center gap-1.5">
                    <div className="flex gap-0.5">
                        {menu.map((item, i) => (
                            <button
                                key={item.name}
                                type="button"
                                onClick={() => go(i)}
                                aria-label={`Menu ${item.name}`}
                                aria-pressed={index === i}
                                className="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-full"
                            >
                                <span
                                    className={`block h-2 rounded-full bg-primary transition-all duration-300 ${index === i ? 'w-8' : 'w-2 opacity-60'}`}
                                />
                            </button>
                        ))}
                    </div>
                    <button
                        type="button"
                        onClick={toggle}
                        aria-label={
                            paused ? 'Putar otomatis' : 'Jeda putar otomatis'
                        }
                        className="flex h-11 w-11 items-center justify-center rounded-full border border-primary/40 bg-white/80 text-primary transition hover:bg-white"
                    >
                        <svg
                            className="h-3 w-3"
                            viewBox="0 0 12 12"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            {paused ? (
                                <path d="M2.5 1.2 10.5 6l-8 4.8z" />
                            ) : (
                                <>
                                    <rect
                                        x="1.5"
                                        y="1"
                                        width="3"
                                        height="10"
                                        rx="1"
                                    />
                                    <rect
                                        x="7.5"
                                        y="1"
                                        width="3"
                                        height="10"
                                        rx="1"
                                    />
                                </>
                            )}
                        </svg>
                    </button>
                </div>
            </div>
        </section>
    );
}

const advantages = [
    {
        title: (
            <>
                Database
                <br />
                Terintegrasi
            </>
        ),
        label: 'Database Terintegrasi',
        desc: 'Pesanan, gudang, dapur, dan laporan memakai satu database yang sama, tanpa input ulang.',
    },
    {
        title: <>4 Role</>,
        label: '4 Role',
        desc: 'Admin, Gudang, Produksi, dan Owner bekerja di satu sistem dengan hak akses masing-masing.',
    },
    {
        title: (
            <>
                Stok
                <br />
                Realtime
            </>
        ),
        label: 'Stok Realtime',
        desc: 'Stok terpotong otomatis setiap bahan keluar, dan peringatan muncul sebelum bahan habis.',
    },
    {
        title: (
            <>
                Laporan
                <br />
                PDF A4
            </>
        ),
        label: 'Laporan PDF A4',
        desc: 'Rekap produksi dan mutasi persediaan siap cetak kapan saja.',
    },
];

function Advantages({
    roles,
    teamImage,
}: Pick<WelcomeProps, 'roles' | 'teamImage'>) {
    const { index, distance, go, events } = useCarousel(
        advantages.length,
        3200,
        1,
    );

    return (
        <section
            id="keunggulan"
            className="scroll-mt-24 bg-white py-20"
            {...events}
        >
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="grid items-center gap-10 lg:grid-cols-[1fr_auto_1fr]">
                    <h2 className="text-center font-display text-[clamp(2.25rem,4.5vw,3.75rem)] font-extrabold uppercase leading-[.95] tracking-tight text-ink lg:text-left">
                        Kelebihan
                        <br />
                        Sistem
                    </h2>

                    <div className="relative mx-auto h-[30rem] w-[min(29rem,90vw)]">
                        {advantages.map(({ title, label }, i) => {
                            const offset = distance(i);
                            const adjacent = Math.abs(offset) === 1;
                            return (
                                <button
                                    key={label}
                                    type="button"
                                    onClick={() => go(i)}
                                    aria-label={label}
                                    aria-hidden={!adjacent}
                                    tabIndex={adjacent ? 0 : -1}
                                    className="kl-ghost absolute left-1/2 top-1/2 flex h-[16rem] w-full items-center justify-center text-center font-display text-[clamp(2.75rem,6vw,4.75rem)] font-extrabold leading-none text-slate-200"
                                    style={{
                                        transform: `translate(-50%, ${-50 + offset * (adjacent ? 62 : 110)}%)`,
                                        opacity: adjacent ? 1 : 0,
                                        pointerEvents: adjacent
                                            ? 'auto'
                                            : 'none',
                                        zIndex: 0,
                                    }}
                                >
                                    {title}
                                </button>
                            );
                        })}

                        <div
                            className="kl-card absolute left-1/2 top-1/2 h-[16rem] w-full overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-primary to-sidebar-end shadow-popover"
                            style={{
                                transform: `translate(-50%,-50%) rotate(${index % 2 ? -4 : 3}deg)`,
                                zIndex: 10,
                            }}
                        >
                            {teamImage && (
                                <img
                                    src={teamImage}
                                    alt="Tim Admin, Gudang, Produksi, dan Owner"
                                    className="absolute inset-0 h-full w-full object-cover"
                                />
                            )}
                            <div className="absolute inset-0 bg-gradient-to-t from-primary/90 via-primary/50 to-primary/30"></div>

                            {advantages.map(({ title, label }, i) => (
                                <div
                                    className="kl-text absolute inset-0 flex items-center justify-center px-4 pb-10 text-center font-display text-[clamp(2.75rem,6vw,4.5rem)] font-extrabold leading-[.95] text-white"
                                    key={label}
                                    aria-hidden={i !== index}
                                    style={{
                                        transform: `translateY(${distance(i) * 100}%)`,
                                        opacity: index === i ? 1 : 0,
                                    }}
                                >
                                    {title}
                                </div>
                            ))}

                            <ul className="absolute inset-x-3 bottom-3 flex justify-between text-white/95">
                                {roles.map(({ label, icon }) => (
                                    <li
                                        key={label}
                                        className="flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-semibold backdrop-blur"
                                    >
                                        <Icon name={icon} className="h-3 w-3" />
                                        {label}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>

                    <div className="flex items-center justify-center lg:justify-end">
                        <div className="flex -space-x-4">
                            {roles.map(({ label, photo }) => (
                                <span
                                    className="kl-duo relative h-16 w-16 overflow-hidden rounded-full bg-sky-300 ring-4 ring-white"
                                    key={label}
                                    title={label}
                                >
                                    {photo ? (
                                        <img
                                            src={photo}
                                            alt=""
                                            width="64"
                                            height="64"
                                            loading="lazy"
                                            decoding="async"
                                            className="h-full w-full object-cover"
                                        />
                                    ) : (
                                        <svg
                                            viewBox="0 0 48 48"
                                            className="h-full w-full"
                                            aria-hidden="true"
                                        >
                                            <circle
                                                cx="24"
                                                cy="18"
                                                r="8"
                                                fill="#1d4ed8"
                                                opacity=".8"
                                            />
                                            <path
                                                d="M8 46c0-10 7-16 16-16s16 6 16 16z"
                                                fill="#1d4ed8"
                                                opacity=".8"
                                            />
                                        </svg>
                                    )}
                                </span>
                            ))}
                        </div>
                        <a
                            href="#alur"
                            aria-label="Lihat alur kerja"
                            className="ml-3 flex h-16 w-16 items-center justify-center rounded-full bg-primary text-white transition hover:bg-primary-container"
                        >
                            <Icon name="plus" className="h-6 w-6" />
                        </a>
                    </div>
                </div>

                <p
                    className="mx-auto mt-6 min-h-[3rem] max-w-md text-center text-body text-muted"
                    aria-live="polite"
                >
                    {advantages[index].desc}
                </p>
            </div>
        </section>
    );
}

const stages = [
    [
        'Pengadaan',
        'Bahan masuk dari supplier',
        'truck',
        [
            'Purchase Order ke supplier',
            'Terima dan cek kesegaran bahan',
            'Stok gudang bertambah otomatis',
        ],
        'saldo stok',
    ],
    [
        'Perencanaan Produksi',
        'Pesanan jadi rencana masak',
        'book',
        [
            'Pesanan katering masuk',
            'Kalkulator resep hitung kebutuhan bahan',
            'Jadwal masak untuk tim dapur',
        ],
        'kebutuhan bahan',
    ],
    [
        'Produksi',
        'Dapur memasak sesuai rencana',
        'clock',
        [
            'Gudang keluarkan bahan sesuai resep',
            'Chef catat porsi matang dan suhu',
            'Pemakaian bahan tercatat per batch',
        ],
        'porsi matang',
    ],
] as const;
const production = [
    ['04', 60],
    ['05', 110],
    ['06', 150],
    ['07', 190],
    ['08', 170],
    ['09', 90],
    ['10', 50],
    ['11', 27],
] as const;
const peak = Math.max(...production.map(([, value]) => value));
const points = production
    .map(([, value], i) => {
        const x = ((i + 0.5) / production.length) * 100;
        const y = 100 - (value / peak) * 100;
        return `${x.toFixed(2)},${y.toFixed(2)}`;
    })
    .join(' ');

function Workflow({ mitra }: { mitra: Mitra }) {
    const flow = useRef<HTMLDivElement>(null);
    const connectors = useRef<SVGSVGElement>(null);

    useEffect(() => {
        const element = flow.current;
        if (!element) return;
        const svg = connectors.current;
        const start = () => {
            element.classList.add('on');
            svg?.setCurrentTime?.(0);
            svg?.unpauseAnimations?.();
        };
        if (
            !('IntersectionObserver' in window) ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            start();
            return;
        }
        svg?.pauseAnimations?.();
        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    start();
                    observer.disconnect();
                }
            },
            { threshold: 0.3 },
        );
        observer.observe(element);
        return () => observer.disconnect();
    }, []);

    return (
        <section id="alur" className="relative scroll-mt-24 bg-canvas py-20">
            <div
                className="pointer-events-none absolute inset-x-0 top-0 h-32 bg-gradient-to-b from-white to-transparent"
                aria-hidden="true"
            ></div>
            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="reveal mb-12 text-center">
                    <div className="mb-4 inline-flex items-center rounded-full border border-info-border bg-info-bg px-4 py-1.5 text-label uppercase text-info-text">
                        Cara Kerja Dapur Kami
                    </div>
                    <h2 className="mb-3 font-display text-3xl font-bold text-ink sm:text-4xl">
                        Dari bahan masuk sampai makanan terkirim,
                        <br className="hidden sm:block" /> semuanya terhubung
                    </h2>
                    <p className="mx-auto max-w-xl text-body text-muted">
                        {mitra.name} memakai{' '}
                        <strong className="font-semibold text-ink">
                            FoodFlow ERP
                        </strong>
                        . Data pengadaan menjadi dasar rencana masak, dan hasil
                        produksi langsung tampil di dashboard.
                    </p>
                </div>

                <div ref={flow} className="fl" id="flow">
                    <div className="grid gap-0 lg:grid-cols-[1fr_3rem_1fr_3rem_1fr]">
                        {stages.map(([title, sub, icon, steps, send], i) => (
                            <Fragment key={title}>
                                <div
                                    className="fl-lit flex flex-col rounded-card border border-line bg-white p-5 shadow-card"
                                    style={{ animationDelay: `${i * 1.5}s` }}
                                >
                                    <div className="mb-4 flex items-center gap-3">
                                        <span className="flex h-11 w-11 items-center justify-center rounded-input bg-primary text-white">
                                            <Icon
                                                name={icon}
                                                className="h-5 w-5"
                                            />
                                        </span>
                                        <div>
                                            <div className="text-small text-muted">
                                                Tahap {i + 1}
                                            </div>
                                            <h3 className="font-display text-h3 text-ink">
                                                {title}
                                            </h3>
                                        </div>
                                    </div>
                                    <p className="mb-3 text-small font-medium text-ink">
                                        {sub}
                                    </p>
                                    <ul className="mb-4 flex-1 space-y-2">
                                        {steps.map((step) => (
                                            <li
                                                key={step}
                                                className="flex items-start gap-2 text-small text-muted"
                                            >
                                                <Icon
                                                    name="check"
                                                    className="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary"
                                                />
                                                <span>{step}</span>
                                            </li>
                                        ))}
                                    </ul>
                                    <div className="border-t border-line pt-3 text-small text-muted">
                                        Dikirim ke dashboard:{' '}
                                        <span className="font-semibold text-primary">
                                            {send}
                                        </span>
                                    </div>
                                </div>
                                {i < stages.length - 1 && (
                                    <div
                                        className="relative mx-auto h-8 w-px bg-sky-200 lg:h-px lg:w-full lg:self-center"
                                        aria-hidden="true"
                                    >
                                        <span
                                            className="fl-hop absolute top-1/2 hidden h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary lg:block"
                                            style={{
                                                animationDelay: `${0.9 + i * 1.5}s`,
                                            }}
                                        ></span>
                                    </div>
                                )}
                            </Fragment>
                        ))}
                    </div>

                    <svg
                        ref={connectors}
                        viewBox="0 0 1216 110"
                        className="hidden h-auto w-full lg:block"
                        fill="none"
                        aria-hidden="true"
                    >
                        {[
                            'M187 0C187 80 608 30 608 110',
                            'M608 0V110',
                            'M1029 0C1029 80 608 30 608 110',
                        ].map((path, i) => (
                            <Fragment key={path}>
                                <path
                                    id={`fl-p${i}`}
                                    d={path}
                                    stroke="#bae6fd"
                                    strokeWidth="2"
                                    strokeDasharray="4 6"
                                />
                                <circle r="6" fill="#2563eb" opacity="0">
                                    <animateMotion
                                        dur="9s"
                                        repeatCount="indefinite"
                                        calcMode="linear"
                                        keyPoints="0;0;1;1"
                                        keyTimes="0;.4;.6;1"
                                    >
                                        <mpath href={`#fl-p${i}`} />
                                    </animateMotion>
                                    <animate
                                        attributeName="opacity"
                                        dur="9s"
                                        repeatCount="indefinite"
                                        values="0;0;1;1;0;0"
                                        keyTimes="0;.4;.42;.58;.6;1"
                                    />
                                </circle>
                            </Fragment>
                        ))}
                    </svg>
                    <div
                        className="mx-auto h-8 w-px bg-sky-200 lg:hidden"
                        aria-hidden="true"
                    ></div>

                    <div
                        className="fl-lit mx-auto max-w-2xl overflow-hidden rounded-card border border-primary-container/40 bg-white shadow-popover"
                        style={{ animationDelay: '5s' }}
                    >
                        <div className="bg-gradient-to-r from-sidebar-start to-sidebar-end px-5 py-3">
                            <span className="font-display text-h3 text-white">
                                Monitoring Dashboard
                            </span>
                        </div>
                        <div className="grid grid-cols-1 gap-3 border-b border-line p-4 sm:grid-cols-3">
                            {[
                                ['Stok kritis', '3'],
                                ['PO berjalan', '2'],
                                ['Pesanan hari ini', '1.250'],
                            ].map(([label, value]) => (
                                <div
                                    key={label}
                                    className="rounded-input bg-canvas p-3"
                                >
                                    <div className="text-small text-muted">
                                        {label}
                                    </div>
                                    <div className="tabular font-display text-h2 text-ink">
                                        {value}
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="p-5">
                            <div className="mb-4 flex items-end justify-between gap-3">
                                <div>
                                    <div className="text-small text-muted">
                                        Porsi matang per jam
                                    </div>
                                    <div className="tabular font-display text-h2 text-ink">
                                        847{' '}
                                        <span className="text-small font-normal text-muted">
                                            dari 1.250 porsi
                                        </span>
                                    </div>
                                </div>
                                <span className="rounded-full bg-success-bg px-2.5 py-1 text-small font-semibold text-success-text">
                                    68%
                                </span>
                            </div>
                            <div
                                className="relative h-44 border-b border-l border-line"
                                role="img"
                                aria-label={`Grafik porsi matang per jam, puncak ${peak} porsi pada pukul 07.00`}
                            >
                                <div
                                    className="absolute inset-0 flex flex-col justify-between"
                                    aria-hidden="true"
                                >
                                    <i className="block border-t border-dashed border-line"></i>
                                    <i className="block border-t border-dashed border-line"></i>
                                    <i className="block"></i>
                                </div>
                                <div className="relative flex h-full items-end gap-2 px-2 sm:gap-3">
                                    {production.map(([hour, value], i) => (
                                        <div
                                            key={hour}
                                            className={`fl-bar flex-1 rounded-t-md ${value === peak ? 'bg-gradient-to-t from-sidebar-start to-primary' : 'bg-gradient-to-t from-primary to-primary-container/70'}`}
                                            style={{
                                                height: `${Math.round((value / peak) * 100)}%`,
                                                animationDelay: `${5.1 + i * 0.12}s`,
                                            }}
                                            title={`Pukul ${hour}.00: ${value} porsi`}
                                        />
                                    ))}
                                </div>
                                <svg
                                    className="pointer-events-none absolute inset-0 h-full w-full"
                                    viewBox="0 0 100 100"
                                    preserveAspectRatio="none"
                                    fill="none"
                                    aria-hidden="true"
                                >
                                    <polyline
                                        className="fl-line"
                                        points={points}
                                        pathLength="1"
                                        stroke="#0f172a"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        vectorEffect="non-scaling-stroke"
                                    />
                                </svg>
                            </div>
                            <div className="flex gap-2 px-2 pt-1.5 text-center text-small text-muted sm:gap-3">
                                {production.map(([hour]) => (
                                    <span key={hour} className="flex-1">
                                        {hour}
                                    </span>
                                ))}
                            </div>
                            <div className="mt-1 text-center text-small text-muted">
                                Jam (WIB)
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

const landingStyles = `

    .kh-title { font-family: 'Anton', Impact, 'Arial Narrow', sans-serif; text-transform: uppercase; letter-spacing: .01em; font-weight: 400; }
    .kh-spin { animation: kh-spin 18s linear infinite; }
    @keyframes kh-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .kh-spin { animation: none; } }


    .mh { background: #cfe2fc; }
    .mh-bg { position: absolute; inset: 0; overflow: hidden; pointer-events: none; }
    /* Foto latar: dibuat abu-abu lalu di-multiply ke biru muda, jadi foto tampak kebiruan */
    .mh-photo { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: .4; filter: grayscale(1) contrast(1.1); mix-blend-mode: multiply; }
    .mh-spin { position: absolute; left: 50%; top: 50%; width: 0; height: 0; will-change: transform; animation: mh-spin 50s linear infinite; }
    .mh-blob {
        backface-visibility: hidden;
        position: absolute; width: 72vmax; height: 72vmax; margin: -36vmax 0 0 -36vmax; border-radius: 50%;
        transform: translate(var(--x), var(--y));
        background: radial-gradient(circle closest-side, var(--c) 0%, transparent 100%);
    }
    .mh-core {
        position: absolute; left: 50%; top: 50%; width: 80vmax; height: 66vmax; margin: -33vmax 0 0 -40vmax; border-radius: 50%;
        background: radial-gradient(closest-side, #1573e6 0%, rgba(54, 134, 242, .8) 34%, rgba(130, 186, 251, .45) 64%, transparent 100%);
        animation: mh-pulse 9s ease-in-out infinite;
    }
    .mh-grain { position: absolute; inset: 0; opacity: .5; mix-blend-mode: soft-light; }
    @keyframes mh-spin { to { transform: rotate(360deg); } }
    @keyframes mh-pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.07); } }

    .mh-card { background: #fff; transform-origin: center; will-change: transform; transition: transform .9s cubic-bezier(.2, .8, .2, 1), opacity .9s, background-color .5s, box-shadow .5s; }
    .mh-card.mh-bare { background: transparent; box-shadow: none; }
    .mh-pic { filter: drop-shadow(0 6px 8px rgba(0, 0, 0, .25)); transition: filter .7s; }
    .mh-pic-on { filter: drop-shadow(0 22px 22px rgba(0, 0, 0, .45)); }
    .mh-bob { animation: mh-bob 5s ease-in-out infinite; }
    @keyframes mh-bob { 0%, 100% { transform: translateY(0) rotate(-1deg); } 50% { transform: translateY(-12px) rotate(1deg); } }

    /* Bayangan di lantai, ritmenya sama dengan bob: piring naik, bayangan mengecil */
    .mh-floor { width: calc(var(--u) * 1.3); height: calc(var(--u) * .16); translate: -50% 0; border-radius: 50%; background: radial-gradient(ellipse at center, rgba(0, 0, 0, .55), transparent 70%); filter: blur(6px); animation: mh-floor 5s ease-in-out infinite; }
    @keyframes mh-floor { 0%, 100% { scale: 1; } 50% { scale: .82; } }

    .mh-steam path { stroke: #fff; stroke-width: 5; stroke-linecap: round; opacity: 0; filter: blur(1.2px) drop-shadow(0 0 6px rgba(29, 78, 216, .35)); animation: mh-steam 3.2s ease-in-out infinite; }
    .mh-steam path:nth-child(2) { animation-delay: .8s; }
    .mh-steam path:nth-child(3) { animation-delay: 1.6s; }
    @keyframes mh-steam { 0% { opacity: 0; transform: translateY(10px); } 40% { opacity: .5; } 100% { opacity: 0; transform: translateY(-14px); } }

    @media (prefers-reduced-motion: reduce) {
        .mh-bob, .mh-floor, .mh-steam path, .mh-spin, .mh-core { animation: none; }
        .mh-card, .mh-pic { transition: none; }
    }


    .kl-duo img { filter: grayscale(1) contrast(1.1); mix-blend-mode: multiply; }
    .kl-duo { isolation: isolate; }
    .kl-ghost { transition: transform .8s cubic-bezier(.2,.8,.2,1), opacity .8s; }
    .kl-card { transition: transform .8s cubic-bezier(.2,.8,.2,1); will-change: transform; }
    .kl-text { transition: transform .8s cubic-bezier(.2,.8,.2,1), opacity .6s; }
    @media (prefers-reduced-motion: reduce) { .kl-ghost, .kl-card, .kl-text { transition: none; } }


    .fl:not(.on) * { animation-play-state: paused !important; }
    .fl-lit { animation: fl-lit 9s ease-in-out infinite both; }
    @keyframes fl-lit { 0% { opacity: .4; transform: scale(.98); } 8%, 78% { opacity: 1; transform: none; } 90%, 100% { opacity: .4; transform: scale(.98); } }
    .fl-hop { animation: fl-hop 9s linear infinite both; }
    @keyframes fl-hop { 0% { left: 0; opacity: 0; } 2% { opacity: 1; } 12% { left: 100%; opacity: 1; } 14%, 100% { left: 100%; opacity: 0; } }
    .fl-bar { transform-origin: bottom; animation: fl-bar 9s cubic-bezier(.2,.8,.2,1) infinite both; }
    @keyframes fl-bar { 0% { transform: scaleY(0); } 10%, 80% { transform: scaleY(1); } 92%, 100% { transform: scaleY(0); } }
    .fl-line { stroke-dasharray: 1; animation: fl-line 9s ease-out infinite both; animation-delay: 5.9s; }
    @keyframes fl-line { 0% { stroke-dashoffset: 1; } 14%, 80% { stroke-dashoffset: 0; } 92%, 100% { stroke-dashoffset: 1; } }
    @media (prefers-reduced-motion: reduce) {
        .fl-lit { animation: none; opacity: 1; transform: none; }
        .fl-bar { animation: none; transform: none; }
        .fl-line { animation: none; stroke-dashoffset: 0; }
        .fl-hop, .fl svg circle { display: none; }
    }

`;
