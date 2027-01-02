import { Head, useForm } from '@inertiajs/react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import type { LoginPageProps } from '@/types/auth';

const ANIM_DURATION = 16;

function clamp(v: number): number {
    return Math.max(0, Math.min(1, v));
}

function smooth(v: number): number {
    return v * v * (3 - 2 * v);
}

function progress(t: number, a: number, b: number): number {
    return smooth(clamp((t - a) / (b - a)));
}

function OrderFlowAnimation() {
    const svgRef = useRef<SVGSVGElement>(null);
    const jalanRef = useRef<SVGPathElement>(null);
    const pesanRef = useRef<SVGGElement>(null);
    const cekRef = useRef<SVGGElement>(null);
    const paketRef = useRef<SVGGElement>(null);
    const trukRef = useRef<SVGGElement>(null);
    const asapRef = useRef<SVGGElement>(null);
    const senyumRef = useRef<SVGPathElement>(null);
    const runningRef = useRef(true);
    const [isPaused, setIsPaused] = useState(false);

    useEffect(() => {
        const jalan = jalanRef.current;
        if (!jalan) {
            return;
        }
        const totalLength = jalan.getTotalLength();

        const setEl = (
            el: SVGGElement | null,
            x: number,
            y: number,
            s: number,
            visible: boolean,
        ) => {
            if (!el) {
                return;
            }
            el.setAttribute('transform', `translate(${x} ${y}) scale(${s})`);
            el.style.display = visible ? '' : 'none';
        };

        let t = 0;
        let lastTime: number | null = null;
        let rafId = 0;

        const draw = (time: number) => {
            const k = progress(time, 1.5, 4);
            setEl(
                pesanRef.current,
                90 + 215 * k,
                45 - 35 * Math.sin(Math.PI * k),
                0.7 * progress(time, 0.2, 0.8),
                time > 0.2 && time < 6,
            );
            setEl(
                cekRef.current,
                378,
                40,
                0.75 *
                    progress(time, 4.6, 5.1) *
                    (1 + 0.3 * Math.sin(Math.PI * progress(time, 5, 5.6))),
                time > 4.6 && time < 7,
            );
            const m = progress(time, 6, 7);
            if (time < 9) {
                setEl(
                    paketRef.current,
                    320 - 62 * m,
                    45 + 34 * m,
                    progress(time, 6, 6.5),
                    time > 6 && time < 8,
                );
            } else {
                setEl(paketRef.current, 90, 90, 0.7, time > 13);
            }
            const pt = jalan.getPointAtLength(
                totalLength * progress(time, 9, 13),
            );
            setEl(
                trukRef.current,
                pt.x,
                pt.y + (time > 9 && time < 13 ? Math.sin(time * 22) : 0),
                progress(time, 8, 8.6),
                time > 8,
            );
            const a = clamp((time - 7.6) / 1.1);
            setEl(
                asapRef.current,
                258,
                75,
                0.2 + Math.sin(Math.PI * a),
                a > 0 && a < 1,
            );
            if (senyumRef.current) {
                senyumRef.current.setAttribute(
                    'd',
                    time > 13 ? 'M-7-11Q0-2 7-11' : 'M-5-10Q0-6 5-10',
                );
            }
        };

        const loop = (now: number) => {
            if (lastTime !== null && runningRef.current) {
                t = (t + Math.min(0.1, (now - lastTime) / 1000)) % ANIM_DURATION;
            }
            lastTime = now;
            draw(t);
            rafId = requestAnimationFrame(loop);
        };

        rafId = requestAnimationFrame(loop);
        return () => cancelAnimationFrame(rafId);
    }, []);

    const handleToggle = () => {
        runningRef.current = !runningRef.current;
        setIsPaused(!runningRef.current);
    };

    return (
        <svg
            ref={svgRef}
            viewBox="0 0 400 150"
            role="img"
            aria-label={
                isPaused
                    ? 'Animasi alur pesanan dijeda. Klik untuk melanjutkan.'
                    : 'Pesanan dari pembeli ke admin lalu diantar truk. Klik untuk jeda atau lanjut.'
            }
            onClick={handleToggle}
            className="h-auto w-full max-w-[448px] cursor-pointer select-none"
        >
            <path ref={jalanRef} d="M258 79H142" fill="none" />
            <path
                d="M100 100H300"
                stroke="#FFFFFF"
                strokeOpacity="0.55"
                strokeWidth="4"
                strokeLinecap="round"
                strokeDasharray="10 10"
            />

            {/* Customer */}
            <g transform="translate(50 75)" fill="#FFFFFF">
                <circle cy="-20" r="17" />
                <path d="M-32 34Q-32 2 0 2T32 34Z" />
                <path
                    ref={senyumRef}
                    d="M-5-10Q0-6 5-10"
                    fill="none"
                    stroke="#181C20"
                    strokeWidth="3"
                    strokeLinecap="round"
                />
                <path
                    d="M13 15V10Q21-1 29 10V15"
                    fill="none"
                    stroke="#FFFFFF"
                    strokeWidth="4"
                />
                <rect
                    x="7"
                    y="13"
                    width="29"
                    height="27"
                    rx="4"
                    stroke="#181C20"
                    strokeWidth="3"
                />
            </g>

            {/* Admin */}
            <g transform="translate(350 75)" fill="#FFFFFF">
                <circle cy="-20" r="16" />
                <path d="M-30 30Q-30 0 0 0T30 30Z" />
                <path
                    d="M-21-20Q-21-44 0-44T21-20M21-18Q19-3 6-5"
                    fill="none"
                    stroke="#FFFFFF"
                    strokeWidth="4"
                    strokeLinecap="round"
                />
                <rect x="-24" y="-26" width="8" height="14" rx="4" />
                <rect x="16" y="-26" width="8" height="14" rx="4" />
                <rect
                    x="-26"
                    y="7"
                    width="52"
                    height="30"
                    rx="4"
                    stroke="#181C20"
                    strokeWidth="3"
                />
                <circle cy="22" r="5" fill="#181C20" />
                <rect x="-37" y="37" width="74" height="6" rx="3" />
            </g>

            {/* Form Pesanan */}
            <g ref={pesanRef}>
                <rect
                    x="-27"
                    y="-20"
                    width="54"
                    height="40"
                    rx="6"
                    fill="#FFFFFF"
                    stroke="#181C20"
                    strokeWidth="2.5"
                />
                <path
                    d="M-17-8H17M-17 1H17M-17 10H5"
                    stroke="#181C20"
                    strokeWidth="3"
                    strokeLinecap="round"
                />
            </g>

            {/* Ikon Centang Verifikasi */}
            <g ref={cekRef}>
                <circle r="22" fill="#FFFFFF" stroke="#181C20" strokeWidth="2.5" />
                <path
                    d="M-11 0L-3 9L12-8"
                    fill="none"
                    stroke="#181C20"
                    strokeWidth="6"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            </g>

            {/* Paket */}
            <g ref={paketRef}>
                <rect
                    x="-24"
                    y="-20"
                    width="48"
                    height="40"
                    rx="4"
                    fill="#FFFFFF"
                    stroke="#181C20"
                    strokeWidth="2.5"
                />
                <rect x="-6" y="-20" width="12" height="40" fill="#181C20" />
            </g>

            {/* Truk Pengantar */}
            <g ref={trukRef}>
                <rect
                    x="-10"
                    y="-36"
                    width="54"
                    height="40"
                    rx="4"
                    fill="#FFFFFF"
                    stroke="#181C20"
                    strokeWidth="2"
                />
                <path
                    d="M-12 4V-22H-28L-40-7V4Z"
                    fill="#FFFFFF"
                    stroke="#181C20"
                    strokeWidth="2"
                />
                <path d="M-17-17H-26L-33-8H-17Z" fill="#181C20" />
                <rect x="-42" y="3" width="88" height="7" rx="3" fill="#FFFFFF" />
                <g fill="#FFFFFF" stroke="#181C20" strokeWidth="3">
                    <circle cx="-26" cy="12" r="9" />
                    <circle cx="28" cy="12" r="9" />
                </g>
            </g>

            {/* Asap Transisi */}
            <g ref={asapRef} fill="#FFFFFF" stroke="#181C20" strokeWidth="2">
                <circle cx="-30" cy="-10" r="16" />
                <circle cx="28" cy="-22" r="19" />
                <circle cx="22" cy="18" r="14" />
                <circle cx="-16" cy="20" r="12" />
                <circle cy="-30" r="13" />
            </g>
        </svg>
    );
}

export default function Login({
    canResetPassword,
    status,
    googleAlert,
    googleError,
}: LoginPageProps) {
    const form = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const emailRef = useRef<HTMLInputElement>(null);
    const passwordRef = useRef<HTMLInputElement>(null);
    const [showPassword, setShowPassword] = useState(false);
    const [clientEmailError, setClientEmailError] = useState('');
    const [clientPasswordError, setClientPasswordError] = useState('');
    const [verifyingStatus, setVerifyingStatus] = useState('');
    const [googleModalOpen, setGoogleModalOpen] = useState(
        Boolean(googleAlert),
    );

    useEffect(() => {
        if (
            (googleAlert || googleError) &&
            window.location.search.includes('google_notice=')
        ) {
            window.history.replaceState(
                {},
                document.title,
                window.location.pathname,
            );
        }
    }, [googleAlert, googleError]);

    useEffect(() => {
        if (googleAlert) {
            setGoogleModalOpen(true);
        }
    }, [googleAlert]);

    const firstServerError =
        form.errors.email ??
        form.errors.password ??
        Object.values(form.errors)[0] ??
        null;
    const bannerErrorMessage = googleError || firstServerError;
    const showEmailFieldError = Boolean(
        form.errors.email && form.errors.email !== bannerErrorMessage,
    );
    const showPasswordFieldError = Boolean(
        form.errors.password && form.errors.password !== bannerErrorMessage,
    );
    const emailInlineError =
        clientEmailError ||
        (showEmailFieldError ? form.errors.email ?? '' : '');
    const passwordInlineError =
        clientPasswordError ||
        (showPasswordFieldError ? form.errors.password ?? '' : '');
    const emailInvalid = Boolean(clientEmailError || form.errors.email);
    const passwordInvalid = Boolean(
        clientPasswordError || form.errors.password,
    );
    const emailDescribedBy = emailInlineError
        ? 'email-error'
        : !googleAlert &&
            form.errors.email &&
            form.errors.email === bannerErrorMessage
          ? 'login-error-banner'
          : undefined;
    const passwordDescribedBy = passwordInlineError
        ? 'password-error'
        : !googleAlert &&
            form.errors.password &&
            form.errors.password === bannerErrorMessage
          ? 'login-error-banner'
          : undefined;

    const hasPendingGoogleRequest = Boolean(googleAlert?.has_pending_request);
    const requestAccountUrl = googleAlert?.email
        ? route('account-request.create', {
              email: googleAlert.email,
              ...(googleAlert.name ? { name: googleAlert.name } : {}),
          })
        : route('account-request.create');

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientEmailError('');
        setClientPasswordError('');
        setVerifyingStatus('');

        const trimmedEmail = form.data.email.trim();
        let nextEmailError = '';
        let nextPasswordError = '';

        if (!trimmedEmail) {
            nextEmailError = 'Masukkan email atau username Anda.';
        }

        if (!form.data.password) {
            nextPasswordError = 'Masukkan kata sandi untuk melanjutkan.';
        }

        if (nextEmailError || nextPasswordError) {
            form.clearErrors();
            setClientEmailError(nextEmailError);
            setClientPasswordError(nextPasswordError);
            if (nextEmailError) {
                emailRef.current?.focus();
            } else {
                passwordRef.current?.focus();
            }
            return;
        }

        setVerifyingStatus('Memverifikasi akun PT MAS Supply...');

        form.post(route('login'), {
            onError: (errors) => {
                setVerifyingStatus('');
                if (errors.email) {
                    emailRef.current?.focus();
                } else if (errors.password) {
                    passwordRef.current?.focus();
                }
            },
            onFinish: () => {
                form.reset('password');
            },
        });
    };

    return (
        <div
            className="relative h-dvh w-full overflow-hidden bg-black text-white"
            style={{ fontFamily: "'Instrument Sans', sans-serif" }}
        >
            <Head title="Masuk ke Sistem — PT Manggala Areta Solusindo">
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link
                    rel="preconnect"
                    href="https://fonts.gstatic.com"
                    crossOrigin=""
                />
                <link
                    href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600&family=Sora:wght@600;700&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap"
                    rel="stylesheet"
                />
            </Head>

            {/* Full-bleed background photo */}
            <img
                src="/images/login-bg-produce.jpg"
                alt=""
                fetchPriority="high"
                className="pointer-events-none fixed inset-0 h-full w-full object-cover object-center"
            />

            {/* Vertical black gradient overlay: 90% top -> 35% center -> 90% bottom */}
            <div
                aria-hidden="true"
                className="pointer-events-none fixed inset-0"
                style={{
                    background:
                        'linear-gradient(180deg, rgba(0,0,0,0.9) 0%, rgba(0,0,0,0.35) 50%, rgba(0,0,0,0.9) 100%)',
                }}
            />

            {/* 3-row layout */}
            <div className="relative z-10 mx-auto flex h-full w-full max-w-6xl flex-col justify-between px-8 py-4">
                {/* Header */}
                <header className="flex items-center justify-between gap-6">
                    <div className="flex items-center gap-4">
                        <img
                            src="/images/logo-ptmas-white.png"
                            alt="Logo PT Manggala Areta Solusindo"
                            className="h-12 w-auto shrink-0 object-contain"
                        />
                        <div>
                            <div
                                className="font-semibold text-white"
                                style={{
                                    fontFamily: "'Sora', sans-serif",
                                    fontSize: '22px',
                                    lineHeight: '28px',
                                    letterSpacing: '-0.15px',
                                }}
                            >
                                PT Manggala Areta Solusindo
                            </div>
                            <div
                                className="font-semibold text-white/90"
                                style={{
                                    fontFamily: "'Instrument Sans', sans-serif",
                                    fontSize: '14px',
                                    lineHeight: '20px',
                                }}
                            >
                                MAS Supply · Portal Pasokan Pangan
                            </div>
                        </div>
                    </div>

                    <div className="hidden items-center gap-6 md:flex">
                        <div className="flex items-center gap-2">
                            <span
                                className="material-symbols-outlined shrink-0"
                                aria-hidden="true"
                                style={{
                                    fontSize: '22px',
                                    color: '#FB923C',
                                }}
                            >
                                eco
                            </span>
                            <span
                                className="font-semibold text-white"
                                style={{
                                    fontSize: '12px',
                                    lineHeight: '16px',
                                }}
                            >
                                Bahan Pangan Segar
                            </span>
                        </div>
                        <div className="flex items-center gap-2">
                            <span
                                className="material-symbols-outlined shrink-0"
                                aria-hidden="true"
                                style={{
                                    fontSize: '22px',
                                    color: '#FB923C',
                                }}
                            >
                                event_available
                            </span>
                            <span
                                className="font-semibold text-white"
                                style={{
                                    fontSize: '12px',
                                    lineHeight: '16px',
                                }}
                            >
                                Jadwal Rencana Kirim
                            </span>
                        </div>
                    </div>
                </header>

                {/* Main 2-column content */}
                <main className="my-auto grid items-center gap-12 lg:grid-cols-2">
                    {/* Left column: Welcome text + SVG animation */}
                    <section className="max-w-xl">
                        <h1
                            className="font-bold text-white"
                            style={{
                                fontFamily: "'Sora', sans-serif",
                                fontSize: '36px',
                                lineHeight: '44px',
                                letterSpacing: '-0.5px',
                            }}
                        >
                            Selamat Datang di PT MAS Supply
                        </h1>
                        <p
                            className="mt-4 font-normal text-white/95"
                            style={{
                                fontFamily: "'Instrument Sans', sans-serif",
                                fontSize: '16px',
                                lineHeight: '24px',
                            }}
                        >
                            Pesan bahan pangan segar, pantau jadwal rencana
                            kirim, dan kelola kebutuhan pasokan Anda dalam satu
                            sistem yang praktis dan terintegrasi.
                        </p>

                        <div className="mt-8">
                            <OrderFlowAnimation />
                        </div>
                    </section>

                    {/* Right column: Floating white login card */}
                    <section className="w-full max-w-[512px] justify-self-center rounded-[12px] border border-[#E2E8F0] bg-white p-6 text-[#181C20] shadow-lg sm:p-8 lg:justify-self-end">
                        <h2
                            className="font-semibold text-[#181C20]"
                            style={{
                                fontFamily: "'Sora', sans-serif",
                                fontSize: '28px',
                                lineHeight: '36px',
                                letterSpacing: '-0.25px',
                            }}
                        >
                            Masuk ke Sistem
                        </h2>
                        <p
                            className="mt-2 font-normal text-[#3F4850]"
                            style={{
                                fontSize: '16px',
                                lineHeight: '24px',
                            }}
                        >
                            Masuk menggunakan email atau akun terdaftar Anda.
                        </p>

                        {status && (
                            <div
                                className="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs font-medium text-emerald-800"
                                role="status"
                            >
                                {status}
                            </div>
                        )}

                        {verifyingStatus && !bannerErrorMessage && (
                            <div
                                className="mt-4 rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs font-medium text-[#006194]"
                                role="status"
                            >
                                {verifyingStatus}
                            </div>
                        )}

                        {googleAlert ? (
                            <div className="mt-5">
                                <div
                                    className="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950"
                                    role="alert"
                                >
                                    <div className="flex gap-3">
                                        <Icon
                                            name="lock"
                                            className="mt-0.5 h-4 w-4 shrink-0 text-amber-700"
                                        />
                                        <div className="space-y-1.5">
                                            <div className="font-bold text-amber-900">
                                                Akses Google Ditolak — Akun
                                                Google Belum Dibuat
                                            </div>
                                            <p className="leading-relaxed text-amber-900/90">
                                                {googleAlert.message}
                                            </p>
                                            {googleAlert.email &&
                                                !hasPendingGoogleRequest && (
                                                    <div className="pt-0.5">
                                                        <AppLink
                                                            href={
                                                                requestAccountUrl
                                                            }
                                                            routeName="account-request.create"
                                                            className="inline-flex items-center gap-1 font-semibold text-[#006194] hover:underline"
                                                        >
                                                            <span>
                                                                Ajukan Akun Staf
                                                                untuk email ini
                                                            </span>
                                                            <span aria-hidden="true">
                                                                &rarr;
                                                            </span>
                                                        </AppLink>
                                                    </div>
                                                )}
                                        </div>
                                    </div>
                                </div>

                                <Dialog
                                    open={googleModalOpen}
                                    onOpenChange={setGoogleModalOpen}
                                >
                                    <DialogContent
                                        role="alertdialog"
                                        className="max-w-md border-amber-200 p-6"
                                    >
                                        <div className="flex items-start gap-3.5">
                                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                                                <Icon
                                                    name="alert"
                                                    className="h-5 w-5"
                                                />
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <DialogTitle className="font-display text-lg font-bold text-[#181C20]">
                                                    {hasPendingGoogleRequest
                                                        ? 'Pengajuan Akun Sedang Diproses'
                                                        : 'Akun Google Belum Dibuat'}
                                                </DialogTitle>
                                                {googleAlert.email && (
                                                    <div className="mt-1.5 inline-flex max-w-full items-center rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                                        <span className="truncate">
                                                            {googleAlert.email}
                                                        </span>
                                                    </div>
                                                )}
                                                <DialogDescription className="mt-2.5 text-sm leading-relaxed text-slate-600">
                                                    {googleAlert.message}
                                                </DialogDescription>
                                                {!hasPendingGoogleRequest && (
                                                    <p className="mt-2 text-sm font-medium text-[#181C20]">
                                                        Apakah Anda ingin
                                                        mengajukan pembuatan
                                                        akun staf ke Admin
                                                        menggunakan email Google
                                                        ini?
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <div className="mt-6 flex flex-col-reverse gap-2.5 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setGoogleModalOpen(false)
                                                }
                                                className="inline-flex h-10 items-center justify-center rounded-lg border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                                            >
                                                {hasPendingGoogleRequest
                                                    ? 'Mengerti, Tutup'
                                                    : 'Batal'}
                                            </button>
                                            {!hasPendingGoogleRequest && (
                                                <AppLink
                                                    href={requestAccountUrl}
                                                    routeName="account-request.create"
                                                    className="inline-flex h-10 items-center justify-center gap-1.5 rounded-lg bg-[#006194] px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-[#007BB9]"
                                                >
                                                    <span>
                                                        Ya, Ajukan Akun Sekarang
                                                    </span>
                                                    <span aria-hidden="true">
                                                        &rarr;
                                                    </span>
                                                </AppLink>
                                            )}
                                        </div>
                                    </DialogContent>
                                </Dialog>
                            </div>
                        ) : (
                            bannerErrorMessage && (
                                <div
                                    id="login-error-banner"
                                    className="mt-5 flex gap-3 rounded-lg border border-red-200 bg-red-50 p-3.5 text-xs text-[#BA1A1A]"
                                    role="alert"
                                >
                                    <Icon
                                        name="alert"
                                        className="mt-0.5 h-4 w-4 shrink-0"
                                    />
                                    <div>
                                        <div className="font-bold">
                                            Gagal masuk
                                        </div>
                                        <div>{bannerErrorMessage}</div>
                                    </div>
                                </div>
                            )
                        )}

                        <form
                            onSubmit={handleSubmit}
                            noValidate
                            className="mt-4 space-y-3.5"
                        >
                            {/* Field 1: Email atau Username */}
                            <div>
                                <label
                                    htmlFor="email"
                                    className="mb-1.5 block font-semibold text-[#181C20]"
                                    style={{ fontSize: '14px' }}
                                >
                                    Email atau Username
                                </label>
                                <div className="relative">
                                    <span
                                        className="material-symbols-outlined pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[#3F4850]"
                                        aria-hidden="true"
                                        style={{ fontSize: '20px' }}
                                    >
                                        person
                                    </span>
                                    <input
                                        ref={emailRef}
                                        id="email"
                                        type="text"
                                        name="email"
                                        value={form.data.email}
                                        onChange={(event) => {
                                            form.setData(
                                                'email',
                                                event.target.value,
                                            );
                                            form.clearErrors('email');
                                            setClientEmailError('');
                                        }}
                                        required
                                        autoFocus
                                        autoComplete="username"
                                        aria-invalid={
                                            emailInvalid ? true : undefined
                                        }
                                        aria-describedby={emailDescribedBy}
                                        placeholder="nama@perusahaan.co.id atau username"
                                        className={`min-h-[48px] w-full rounded-[8px] border bg-white pl-11 pr-4 font-normal text-[#181C20] placeholder:text-[#3F4850]/65 transition-colors focus:outline-none focus:ring-2 ${
                                            emailInvalid
                                                ? 'border-[#BA1A1A] focus:border-[#BA1A1A] focus:ring-[#BA1A1A]/20'
                                                : 'border-[#CBD5E1] focus:border-[#006194] focus:ring-[#006194]/20'
                                        }`}
                                        style={{ fontSize: '16px' }}
                                    />
                                </div>
                                {emailInlineError && (
                                    <p
                                        id="email-error"
                                        className="mt-1.5 font-medium text-[#BA1A1A]"
                                        style={{ fontSize: '12px' }}
                                        role="alert"
                                    >
                                        {emailInlineError}
                                    </p>
                                )}
                            </div>

                            {/* Field 2: Kata Sandi */}
                            <div>
                                <label
                                    htmlFor="password"
                                    className="mb-1.5 block font-semibold text-[#181C20]"
                                    style={{ fontSize: '14px' }}
                                >
                                    Kata Sandi
                                </label>
                                <div className="relative">
                                    <span
                                        className="material-symbols-outlined pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[#3F4850]"
                                        aria-hidden="true"
                                        style={{ fontSize: '20px' }}
                                    >
                                        lock
                                    </span>
                                    <input
                                        ref={passwordRef}
                                        id="password"
                                        name="password"
                                        type={
                                            showPassword ? 'text' : 'password'
                                        }
                                        value={form.data.password}
                                        onChange={(event) => {
                                            form.setData(
                                                'password',
                                                event.target.value,
                                            );
                                            form.clearErrors('password');
                                            setClientPasswordError('');
                                        }}
                                        required
                                        autoComplete="current-password"
                                        aria-invalid={
                                            passwordInvalid ? true : undefined
                                        }
                                        aria-describedby={passwordDescribedBy}
                                        placeholder="Masukkan kata sandi"
                                        className={`min-h-[48px] w-full rounded-[8px] border bg-white pl-11 pr-12 font-normal text-[#181C20] placeholder:text-[#3F4850]/65 transition-colors focus:outline-none focus:ring-2 ${
                                            passwordInvalid
                                                ? 'border-[#BA1A1A] focus:border-[#BA1A1A] focus:ring-[#BA1A1A]/20'
                                                : 'border-[#CBD5E1] focus:border-[#006194] focus:ring-[#006194]/20'
                                        }`}
                                        style={{ fontSize: '16px' }}
                                    />
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setShowPassword((prev) => !prev)
                                        }
                                        className="absolute right-0 top-1/2 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-r-[8px] text-[#3F4850] hover:text-[#181C20]"
                                        aria-label={
                                            showPassword
                                                ? 'Sembunyikan kata sandi'
                                                : 'Tampilkan kata sandi'
                                        }
                                    >
                                        <span
                                            className="material-symbols-outlined"
                                            aria-hidden="true"
                                            style={{ fontSize: '20px' }}
                                        >
                                            {showPassword
                                                ? 'visibility_off'
                                                : 'visibility'}
                                        </span>
                                    </button>
                                </div>
                                {passwordInlineError && (
                                    <p
                                        id="password-error"
                                        className="mt-1.5 font-medium text-[#BA1A1A]"
                                        style={{ fontSize: '12px' }}
                                        role="alert"
                                    >
                                        {passwordInlineError}
                                    </p>
                                )}
                            </div>

                            {/* Options row */}
                            <div className="flex items-center justify-between gap-4">
                                <label className="inline-flex cursor-pointer items-center gap-2 font-normal text-[#181C20]">
                                    <input
                                        type="checkbox"
                                        checked={form.data.remember}
                                        onChange={(event) =>
                                            form.setData(
                                                'remember',
                                                event.target.checked,
                                            )
                                        }
                                        className="h-4 w-4 rounded-[4px] border-[#CBD5E1] text-[#006194] focus:ring-[#006194]"
                                    />
                                    <span style={{ fontSize: '14px' }}>
                                        Ingat sesi saya
                                    </span>
                                </label>

                                {canResetPassword && (
                                    <AppLink
                                        href={route('password.request')}
                                        routeName="password.request"
                                        className="text-[12px] font-semibold text-[#006194] hover:underline"
                                    >
                                        Lupa kata sandi?
                                    </AppLink>
                                )}
                            </div>

                            {/* Primary button */}
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="flex min-h-[48px] w-full items-center justify-center rounded-full bg-[#006194] font-semibold text-white transition-colors hover:bg-[#007BB9] disabled:cursor-wait disabled:opacity-75"
                                style={{ fontSize: '14px' }}
                            >
                                Masuk ke Sistem
                            </button>

                            {/* Divider */}
                            <div className="relative flex items-center justify-center">
                                <div className="w-full border-t border-[#E2E8F0]" />
                                <span
                                    className="absolute bg-white px-3 font-normal text-[#3F4850]"
                                    style={{ fontSize: '12px' }}
                                >
                                    atau
                                </span>
                            </div>

                            {/* Google button */}
                            <a
                                href={route('auth.google')}
                                className="flex min-h-[48px] w-full items-center justify-center gap-2.5 rounded-full border border-[#CBD5E1] bg-white font-semibold text-[#181C20] transition-colors hover:bg-slate-50"
                                style={{ fontSize: '14px' }}
                            >
                                <svg
                                    aria-hidden="true"
                                    width="20"
                                    height="20"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        fill="#4285F4"
                                        d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
                                    />
                                    <path
                                        fill="#34A853"
                                        d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                                    />
                                    <path
                                        fill="#FBBC05"
                                        d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"
                                    />
                                    <path
                                        fill="#EA4335"
                                        d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"
                                    />
                                </svg>
                                <span>Masuk dengan Akun Google</span>
                            </a>
                            <p
                                className="text-center font-normal text-[#3F4850]"
                                style={{
                                    fontSize: '12px',
                                    lineHeight: '16px',
                                }}
                            >
                                Khusus akun Google yang sudah didaftarkan oleh
                                Admin PT MAS.
                            </p>
                        </form>

                        {/* Card footer */}
                        <div className="mt-4 border-t border-[#E2E8F0] pt-4 text-center">
                            <span
                                className="font-normal text-[#3F4850]"
                                style={{ fontSize: '14px' }}
                            >
                                Belum punya akun?{' '}
                            </span>
                            <AppLink
                                href={route('account-request.create')}
                                routeName="account-request.create"
                                className="text-[14px] font-semibold text-[#006194] hover:underline"
                            >
                                Ajukan Akun Staf
                            </AppLink>
                        </div>
                    </section>
                </main>

                {/* Bottom page footer */}
                <footer className="text-left">
                    <p
                        className="font-normal text-white"
                        style={{
                            fontSize: '12px',
                            lineHeight: '16px',
                        }}
                    >
                        &copy; 2027 PT Manggala Areta Solusindo
                    </p>
                </footer>
            </div>
        </div>
    );
}
