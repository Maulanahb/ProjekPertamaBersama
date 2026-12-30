import { Head, router, usePage } from '@inertiajs/react';
import * as PopoverPrimitive from '@radix-ui/react-popover';
import { useCallback, useEffect, useId, useMemo, useRef, useState, useSyncExternalStore } from 'react';
import type { ReactNode } from 'react';
import { Toaster, toast } from 'sonner';
import LogoutDialog from '@/Components/Feedback/LogoutDialog';
import AppLink from '@/Components/Navigation/AppLink';
import CommandPalette from '@/Components/Navigation/CommandPalette';
import Icon from '@/Components/Ui/Icon';
import {
    getNavigationState,
    normalizeComparableUrl,
    subscribeNavigationState,
} from '@/lib/navigation';
import type { NavigationGroup } from '@/types/inertia';

export interface ErpLayoutProps {
    title?: string;
    children: ReactNode;
}

function formatBadgeCount(count: number): string {
    return count > 99 ? '99+' : String(count);
}

function BentoPageSkeleton() {
    return (
        <div
            data-page-skeleton="true"
            className="skeleton-surface space-y-5"
            aria-busy="true"
            aria-hidden="true"
            inert
        >
            {/* Skeleton PageHeader */}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="space-y-2">
                    <div className="skeleton-shape h-7 w-52 rounded-lg" />
                    <div className="skeleton-shape h-4 w-80 max-w-full rounded-md" />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <div className="skeleton-shape h-10 w-44 rounded-full" />
                    <div className="skeleton-shape h-10 w-36 rounded-full" />
                    <div className="skeleton-shape h-10 w-24 rounded-full" />
                </div>
            </div>

            {/* Skeleton Zona 1 Hero Bento Cards */}
            <div className="grid gap-4 lg:grid-cols-2">
                {[0, 1].map((idx) => (
                    <div key={idx} className="bento-card flex flex-col gap-4 p-5">
                        <div className="flex items-start justify-between gap-3">
                            <div className="flex-1 space-y-2.5">
                                <div className="skeleton-shape h-3.5 w-32 rounded" />
                                <div className="skeleton-shape h-8 w-48 rounded-lg" />
                                <div className="skeleton-shape h-3.5 w-56 rounded" />
                            </div>
                            <div className="skeleton-shape h-6 w-16 rounded-full" />
                        </div>
                        <div className="surface-well space-y-2 px-3 py-2.5">
                            <div className="flex items-center justify-between gap-2">
                                <div className="skeleton-shape h-3.5 w-28 rounded" />
                                <div className="skeleton-shape h-3.5 w-20 rounded" />
                            </div>
                            <div className="skeleton-shape h-[72px] w-full rounded-lg" />
                            <div className="flex items-center justify-between pt-1">
                                <div className="skeleton-shape h-3 w-12 rounded" />
                                <div className="skeleton-shape h-3 w-12 rounded" />
                                <div className="skeleton-shape h-3 w-12 rounded" />
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            {/* Skeleton Flow Strip */}
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[0, 1, 2, 3].map((idx) => (
                    <div
                        key={idx}
                        className="flex items-center justify-between gap-3 rounded-card border border-ink/[0.06] bg-surface-bright px-4 py-3.5 shadow-card"
                    >
                        <div className="space-y-2">
                            <div className="skeleton-shape h-3.5 w-24 rounded" />
                            <div className="skeleton-shape h-7 w-12 rounded-md" />
                        </div>
                        <div className="skeleton-shape h-4 w-4 rounded-full" />
                    </div>
                ))}
            </div>

            {/* Skeleton Main Table / Section Card */}
            <div className="bento-card p-5">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div className="skeleton-shape h-5 w-48 rounded-md" />
                    <div className="flex gap-2">
                        <div className="skeleton-shape h-8 w-28 rounded-full" />
                        <div className="skeleton-shape h-8 w-32 rounded-full" />
                    </div>
                </div>
                <div className="space-y-3 rounded-xl border border-ink/[0.06] p-4">
                    <div className="skeleton-shape h-8 w-full rounded-md" />
                    <div className="skeleton-shape h-11 w-full rounded-md" />
                    <div className="skeleton-shape h-11 w-full rounded-md" />
                    <div className="skeleton-shape h-11 w-full rounded-md" />
                </div>
            </div>
        </div>
    );
}

function SidebarGroup({
    group,
    badges,
    pendingUrl,
    activeNavSignature,
    onNavigate,
}: {
    group: NavigationGroup;
    badges: Record<string, number>;
    pendingUrl: string | null;
    activeNavSignature: string;
    onNavigate: () => void;
}) {
    const [open, setOpen] = useState(() => Boolean(group.defaultOpen) || group.active);
    const listId = useId();

    useEffect(() => {
        setOpen(Boolean(group.defaultOpen) || group.active);
    }, [group.defaultOpen, group.active, activeNavSignature]);

    const groupBadgeTotal = group.items.reduce((sum, item) => {
        const badgeLookup = item.badgeKey === undefined ? item.routeName : item.badgeKey;

        return sum + (badgeLookup ? (badges[badgeLookup] ?? 0) : 0);
    }, 0);

    const renderItems = (hidden = false) => (
        <ul
            id={listId}
            hidden={hidden || undefined}
            className={group.isDropdown ? 'mt-1 space-y-0.5' : 'space-y-0.5'}
        >
            {group.items.map((item) => {
                const badgeLookup = item.badgeKey === undefined ? item.routeName : item.badgeKey;
                const badgeCount = badgeLookup
                    ? (badges[badgeLookup] ?? 0)
                    : 0;
                const isItemLoading =
                    Boolean(pendingUrl) &&
                    Boolean(item.href) &&
                    normalizeComparableUrl(item.href) === pendingUrl;

                return (
                    <li key={`${group.title}-${item.label}`}>
                        {item.routeName === 'admin.price-periods.index' && (
                            <hr className="mx-3 my-2 border-white/15" />
                        )}
                        {item.available && item.href ? (
                            <AppLink
                                href={item.href}
                                routeName={item.routeName}
                                onClick={onNavigate}
                                aria-current={item.active ? 'page' : undefined}
                                aria-busy={isItemLoading ? 'true' : undefined}
                                className={`flex min-h-[44px] items-center gap-3 rounded-btn px-3 py-2 text-sm transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:ring-offset-1 focus-visible:ring-offset-sidebar-surface lg:min-h-0 ${
                                    item.active
                                        ? 'bg-sidebar-active font-semibold text-white shadow-sm'
                                        : isItemLoading
                                          ? 'bg-sidebar-hover text-white'
                                          : 'text-sidebar-text/90 hover:bg-sidebar-hover hover:text-white'
                                }`}
                            >
                                <Icon
                                    name={item.icon}
                                    aria-hidden="true"
                                    className={`h-4 w-4 shrink-0 ${
                                        item.active || isItemLoading
                                            ? 'text-white'
                                            : 'text-sidebar-muted'
                                    }`}
                                />
                                <span className="min-w-0 flex-1 whitespace-normal leading-snug">
                                    {item.label}
                                </span>
                                {isItemLoading ? (
                                    <span
                                        aria-hidden="true"
                                        className="ml-auto inline-block h-3.5 w-3.5 shrink-0 animate-spin rounded-full border-2 border-white/30 border-t-white"
                                    />
                                ) : (
                                    badgeCount > 0 && (
                                        <>
                                            {' '}
                                            <span
                                                data-nav-badge={item.badgeKey ?? item.routeName ?? ''}
                                                className={`ml-auto inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] font-bold leading-none tabular-nums ${
                                                    item.active
                                                        ? 'bg-white text-primary-dark'
                                                        : 'bg-sidebar-hover text-sidebar-text'
                                                }`}
                                            >
                                                {badgeCount > 99 ? (
                                                    <>
                                                        <span aria-hidden="true">{formatBadgeCount(badgeCount)}</span>
                                                        <span className="sr-only">{`${badgeCount} menunggu tindakan`}</span>
                                                    </>
                                                ) : (
                                                    <>
                                                        {badgeCount}
                                                        <span className="sr-only"> menunggu tindakan</span>
                                                    </>
                                                )}
                                            </span>
                                        </>
                                    )
                                )}
                            </AppLink>
                        ) : (
                            <div
                                className="flex cursor-not-allowed items-center gap-3 rounded-lg border border-slate-800/60 bg-slate-900/60 px-3 py-2 text-sm text-slate-500"
                                title="Fitur ini belum tersedia"
                            >
                                <Icon
                                    name={item.icon}
                                    aria-hidden="true"
                                    className="h-4 w-4 shrink-0 text-slate-600"
                                />
                                <span className="min-w-0 flex-1 whitespace-normal leading-snug">
                                    {item.label}
                                </span>
                                <span className="ml-auto shrink-0 rounded bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold text-slate-400">
                                    Segera
                                </span>
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );

    if (group.isDropdown) {
        return (
            <div className="pt-3 first:pt-0.5" data-sidebar-group-wrapper={group.title}>
                <button
                    type="button"
                    onClick={() => setOpen((prev) => !prev)}
                    aria-expanded={open}
                    aria-controls={listId}
                    data-sidebar-toggle="true"
                    data-sidebar-group={group.title}
                    className={`flex min-h-[40px] w-full items-center justify-between gap-2 rounded-btn px-3 py-1.5 text-left text-[11px] font-semibold uppercase tracking-wider transition-colors hover:bg-sidebar-hover/80 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:ring-offset-1 focus-visible:ring-offset-sidebar-surface ${
                        group.active && !open
                            ? 'bg-white/10 text-white'
                            : group.active
                              ? 'text-sidebar-text'
                              : 'text-sidebar-muted'
                    }`}
                >
                    <span className="min-w-0 flex-1 whitespace-normal leading-snug">
                        {group.title}
                    </span>
                    <span className="flex shrink-0 items-center gap-1.5">
                        {!open && groupBadgeTotal > 0 && (
                            <>
                                {' '}
                                <span
                                    data-sidebar-group-badge={group.title}
                                    className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-sidebar-hover px-1.5 text-[11px] font-bold leading-none text-sidebar-text tabular-nums"
                                >
                                    {groupBadgeTotal > 99 ? (
                                        <>
                                            <span aria-hidden="true">{formatBadgeCount(groupBadgeTotal)}</span>
                                            <span className="sr-only">{`${groupBadgeTotal} item menunggu di ${group.title}`}</span>
                                        </>
                                    ) : (
                                        <>
                                            {groupBadgeTotal}
                                            <span className="sr-only">{` item menunggu di ${group.title}`}</span>
                                        </>
                                    )}
                                </span>
                            </>
                        )}
                        <span
                            aria-hidden="true"
                            className={`flex h-5 w-5 shrink-0 items-center justify-center rounded motion-safe:transition-transform ${
                                open ? 'rotate-180 text-blue-400' : 'text-slate-400'
                            }`}
                        >
                            <Icon name="chevron" className="h-3.5 w-3.5" />
                        </span>
                    </span>
                </button>
                {renderItems(!open)}
            </div>
        );
    }

    return (
        <div className="pt-3 first:pt-0.5">
            {group.title && (
                <div className="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    {group.title}
                </div>
            )}
            {renderItems()}
        </div>
    );
}

export default function ErpLayout({ title, children }: ErpLayoutProps) {
    const { auth, app, navigation, navBadges, notifications, flash } = usePage().props;
    const user = auth.user;
    const badges = navBadges ?? {};
    const notificationState = notifications ?? { unreadCount: 0, items: [] };
    const [notifOpen, setNotifOpen] = useState(false);

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [isMobileViewport, setIsMobileViewport] = useState(() =>
        typeof window !== 'undefined' && typeof window.matchMedia === 'function'
            ? window.matchMedia('(max-width: 1023px)').matches
            : false,
    );
    const [logoutOpen, setLogoutOpen] = useState(false);
    const [paletteOpen, setPaletteOpen] = useState(false);
    const mobileMenuButtonRef = useRef<HTMLButtonElement | null>(null);
    const closeSidebarButtonRef = useRef<HTMLButtonElement | null>(null);
    const searchButtonRef = useRef<HTMLButtonElement | null>(null);
    const paletteTriggerRef = useRef<HTMLElement | null>(null);

    const restorePaletteFocus = useCallback(() => {
        const target = paletteTriggerRef.current;
        if (target?.isConnected) {
            target.focus();
        } else if (searchButtonRef.current?.isConnected) {
            searchButtonRef.current.focus();
        }
        paletteTriggerRef.current = null;
    }, []);

    const navState = useSyncExternalStore(
        subscribeNavigationState,
        getNavigationState,
        getNavigationState,
    );
    const isRouteLoading = navState.isNavigating && navState.pendingUrl !== null;
    const [showSkeleton, setShowSkeleton] = useState(false);
    const [navStatusMessage, setNavStatusMessage] = useState('');
    const lastNavAnnouncementRef = useRef('');

    useEffect(() => {
        if (!isRouteLoading) {
            setShowSkeleton(false);
            setNavStatusMessage('');
            return;
        }

        const showTimer = window.setTimeout(() => {
            setShowSkeleton(true);
            const baseMsg = 'Memuat tampilan';
            const nextMsg =
                lastNavAnnouncementRef.current === baseMsg
                    ? `${baseMsg}\u00A0`
                    : baseMsg;
            lastNavAnnouncementRef.current = nextMsg;
            setNavStatusMessage(nextMsg);
        }, 80);

        const safetyTimer = window.setTimeout(() => {
            setShowSkeleton(false);
            setNavStatusMessage('');
        }, 15_000);

        return () => {
            window.clearTimeout(showTimer);
            window.clearTimeout(safetyTimer);
        };
    }, [isRouteLoading, navState.pendingUrl]);

    const activeNavSignature = useMemo(
        () =>
            navigation.groups
                .flatMap((group) =>
                    group.items
                        .filter((item) => item.active)
                        .map((item) => `${group.title}:${item.label}:${item.href ?? ''}`),
                )
                .join('|'),
        [navigation.groups],
    );

    const closeMobileSidebar = (restoreFocus = false) => {
        setSidebarOpen(false);
        if (restoreFocus && isMobileViewport) {
            window.requestAnimationFrame(() => {
                mobileMenuButtonRef.current?.focus();
            });
        }
    };

    useEffect(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
            return;
        }
        const mediaQuery = window.matchMedia('(max-width: 1023px)');
        const handleChange = () => {
            setIsMobileViewport(mediaQuery.matches);
            if (!mediaQuery.matches) {
                setSidebarOpen(false);
            }
        };

        handleChange();
        mediaQuery.addEventListener('change', handleChange);
        return () => mediaQuery.removeEventListener('change', handleChange);
    }, []);

    useEffect(() => {
        if (sidebarOpen && isMobileViewport) {
            window.requestAnimationFrame(() => {
                closeSidebarButtonRef.current?.focus();
            });
        }
    }, [sidebarOpen, isMobileViewport]);

    useEffect(() => {
        const successMessage = flash.success ?? flash.status;
        if (successMessage) {
            toast.success(successMessage, {
                id: `flash-success-${successMessage}`,
            });
        }
        if (flash.error) {
            toast.error(flash.error, { id: `flash-error-${flash.error}` });
        }
        if (flash.warning) {
            toast.warning(flash.warning, {
                id: `flash-warning-${flash.warning}`,
            });
        }
        if (flash.info) {
            toast.info(flash.info, { id: `flash-info-${flash.info}` });
        }
    }, [flash.success, flash.status, flash.error, flash.warning, flash.info]);

    useEffect(() => {
        document.body.classList.toggle('overflow-hidden', sidebarOpen);
        return () => {
            document.body.classList.remove('overflow-hidden');
        };
    }, [sidebarOpen]);

    useEffect(() => {
        const handleKeydown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                if (sidebarOpen) {
                    setSidebarOpen(false);
                    if (isMobileViewport) {
                        window.requestAnimationFrame(() => {
                            mobileMenuButtonRef.current?.focus();
                        });
                    }
                }
                return;
            }
            if (
                user &&
                !logoutOpen &&
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                if (!paletteOpen) {
                    const active = document.activeElement;
                    paletteTriggerRef.current =
                        active instanceof HTMLElement && active !== document.body
                            ? active
                            : searchButtonRef.current;
                    setPaletteOpen(true);
                } else {
                    setPaletteOpen(false);
                }
            }
        };

        window.addEventListener('keydown', handleKeydown);
        return () => window.removeEventListener('keydown', handleKeydown);
    }, [user, logoutOpen, paletteOpen, sidebarOpen, isMobileViewport]);

    return (
        <>
            {title && <Head title={title} />}

            <div className="flex min-h-screen">
                <a
                    href="#main-content"
                    inert={isMobileViewport && sidebarOpen}
                    onClick={(event) => {
                        event.preventDefault();
                        const main = document.getElementById('main-content');
                        main?.focus({ preventScroll: false });
                        main?.scrollIntoView({ block: 'start', behavior: 'auto' });
                    }}
                    className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:inline-flex focus:min-h-11 focus:items-center focus:rounded-lg focus:bg-primary-dark focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-primary-dark"
                >
                    Lewati ke konten utama
                </a>

                {/* Sidebar Gelap */}
                <aside
                    id="erp-sidebar"
                    role={isMobileViewport && sidebarOpen ? 'dialog' : undefined}
                    aria-modal={isMobileViewport && sidebarOpen ? true : undefined}
                    inert={isMobileViewport && !sidebarOpen}
                    className={`fixed inset-y-0 left-0 z-40 flex h-dvh max-h-dvh w-64 flex-col overflow-hidden border-r border-white/10 bg-sidebar-surface text-sidebar-text shadow-xl transition-transform duration-200 lg:sticky lg:top-0 lg:bottom-auto lg:h-dvh lg:max-h-dvh lg:shrink-0 lg:self-start lg:translate-x-0 ${
                        sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                    }`}
                    aria-label="Navigasi utama"
                >
                    {/* 1. Logo & Branding */}
                    <div className="flex shrink-0 items-center justify-between border-b border-white/10 bg-sidebar-surface px-5 py-4">
                        <AppLink
                            href={route('dashboard')}
                            routeName="dashboard"
                            className="group flex min-w-0 items-center gap-3 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
                        >
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-mas-red p-1 shadow-sm transition group-hover:bg-mas-red-dark">
                                {app.logoUrl ? (
                                    <img
                                        src={app.logoUrl}
                                        alt="Logo PT MAS Supply"
                                        className="h-full w-full rounded-full object-contain"
                                    />
                                ) : (
                                    <span className="flex h-full w-full items-center justify-center rounded-full font-sans font-bold text-white">
                                        M
                                    </span>
                                )}
                            </div>
                            <div className="min-w-0 leading-tight">
                                <div className="flex items-center gap-1.5 font-display text-base font-bold tracking-tight text-white">
                                    PT MAS Supply
                                </div>
                                <div className="text-xs text-sidebar-muted">
                                    Pemasok Pangan RS
                                </div>
                            </div>
                        </AppLink>

                        <button
                            ref={closeSidebarButtonRef}
                            type="button"
                            className="rounded-btn p-1.5 text-sidebar-muted hover:bg-sidebar-hover hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60 lg:hidden"
                            onClick={() => closeMobileSidebar(true)}
                            aria-label="Tutup menu"
                        >
                            <Icon name="close" className="h-5 w-5" />
                        </button>
                    </div>

                    {/* 2. Menu Navigasi */}
                    <nav aria-label="Menu modul" className="min-h-0 flex-1 space-y-1 overflow-x-hidden overflow-y-auto overscroll-contain px-3 py-3 pb-10 [scrollbar-color:rgba(255,255,255,0.2)_transparent] [scrollbar-width:thin]">
                        {navigation.groups.map((group) => (
                            <SidebarGroup
                                key={group.title}
                                group={group}
                                badges={badges}
                                pendingUrl={navState.pendingUrl}
                                activeNavSignature={activeNavSignature}
                                onNavigate={() => setSidebarOpen(false)}
                            />
                        ))}
                    </nav>

                    {/* 3. Kartu Profil Bawah */}
                    {user && (
                        <div className="shrink-0 border-t border-white/10 bg-sidebar-surface p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                            <div className="space-y-2.5 rounded-xl border border-white/10 bg-black/15 p-2.5">
                                <div className="flex items-start gap-2.5">
                                    <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-mas-red font-sans text-xs font-bold text-white">
                                        {user.initial}
                                    </div>
                                    <div className="min-w-0 flex-1 leading-snug">
                                        <div
                                            className="line-clamp-2 break-words text-xs font-semibold text-white"
                                            title={user.name}
                                        >
                                            {user.name}
                                        </div>
                                        <div className="mt-0.5 truncate text-[11px] text-sidebar-muted">
                                            {user.roleLabel}
                                        </div>
                                    </div>
                                </div>

                                <div
                                    className={`grid gap-2 border-t border-white/10 pt-2.5 ${
                                        auth.permissions['profile.edit']
                                            ? 'grid-cols-2'
                                            : 'grid-cols-1'
                                    }`}
                                >
                                    {auth.permissions['profile.edit'] && (
                                        <AppLink
                                            href={route('profile.edit')}
                                            routeName="profile.edit"
                                            aria-label="Pengaturan Akun & Profil"
                                            title="Pengaturan Akun & Profil"
                                            className="flex min-h-8 items-center justify-center gap-1.5 rounded-btn border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-medium text-sidebar-text transition-colors duration-150 hover:bg-white/20 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
                                        >
                                            <Icon
                                                name="settings"
                                                className="h-3.5 w-3.5 shrink-0"
                                            />
                                            <span>Profil</span>
                                        </AppLink>
                                    )}

                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSidebarOpen(false);
                                            setLogoutOpen(true);
                                        }}
                                        aria-label="Keluar Sistem"
                                        title="Keluar Sistem"
                                        className="flex min-h-8 items-center justify-center gap-1.5 rounded-btn border border-white/15 bg-mas-red/85 px-2.5 py-1.5 text-xs font-medium text-white transition-colors duration-150 hover:bg-mas-red focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
                                    >
                                        <Icon
                                            name="logout"
                                            className="h-3.5 w-3.5 shrink-0"
                                        />
                                        <span>Keluar</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}
                </aside>

                {/* Overlay Mobile */}
                {sidebarOpen && (
                    <div
                        aria-hidden="true"
                        onClick={() => closeMobileSidebar(true)}
                        className="fixed inset-0 z-30 bg-slate-950/60 backdrop-blur-sm lg:hidden"
                    />
                )}

                {/* Konten Utama */}
                <div
                    inert={isMobileViewport && sidebarOpen}
                    className="flex min-w-0 flex-1 flex-col"
                >
                    <header className="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-ink/[0.06] bg-white/85 px-4 py-3 shadow-[0_1px_2px_rgba(22,32,26,0.04)] backdrop-blur-md sm:gap-4 sm:px-6">
                        <div className="flex min-w-0 items-center gap-3">
                            <button
                                ref={mobileMenuButtonRef}
                                type="button"
                                className="rounded-lg p-2 text-ink hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary lg:hidden"
                                onClick={() => setSidebarOpen(true)}
                                aria-label="Buka menu"
                                aria-expanded={sidebarOpen}
                                aria-controls="erp-sidebar"
                            >
                                <Icon name="menu" className="h-5 w-5" />
                            </button>

                            <div className="hidden items-center gap-1.5 whitespace-nowrap text-xs font-medium text-slate-500 md:flex">
                                <Icon
                                    name="calendar"
                                    className="h-3.5 w-3.5 text-slate-400"
                                />
                                <span>{app.operationalDate}</span>
                            </div>

                            <div className="flex items-center gap-1.5 truncate text-xs font-medium text-slate-500 md:hidden">
                                <Icon
                                    name="calendar"
                                    className="h-3.5 w-3.5 shrink-0 text-slate-400"
                                />
                                <span className="truncate">
                                    {app.operationalDateShort}
                                </span>
                            </div>
                        </div>

                        {user && (
                            <div className="flex shrink-0 items-center gap-2 sm:gap-3">
                                <button
                                    ref={searchButtonRef}
                                    type="button"
                                    onClick={() => {
                                        paletteTriggerRef.current = searchButtonRef.current;
                                        setPaletteOpen(true);
                                    }}
                                    className="inline-flex h-9 items-center gap-2 rounded-full border border-outline bg-surface-low px-3 text-xs font-medium text-muted transition-colors duration-150 hover:bg-surface-dim hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:px-3.5"
                                >
                                    <Icon
                                        name="search"
                                        className="h-4 w-4 shrink-0 text-muted"
                                    />
                                    <span className="sr-only md:not-sr-only">
                                        Cari cepat...
                                    </span>{' '}
                                    <kbd className="hidden rounded-full border border-line bg-white px-2 py-0.5 font-sans text-[11px] font-medium text-muted sm:inline-block">
                                        Ctrl K
                                    </kbd>
                                </button>

                                <PopoverPrimitive.Root open={notifOpen} onOpenChange={setNotifOpen}>
                                    <PopoverPrimitive.Trigger asChild>
                                        <button
                                            type="button"
                                            aria-label={
                                                notificationState.unreadCount > 0
                                                    ? `Notifikasi (${notificationState.unreadCount} belum dibaca)`
                                                    : 'Notifikasi'
                                            }
                                            className="relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-outline bg-white text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        >
                                            <Icon name="bell" className="h-4 w-4" />
                                            {notificationState.unreadCount > 0 && (
                                                <span
                                                    data-notification-badge="true"
                                                    className="absolute -right-1 -top-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-danger-text px-1 text-[10px] font-bold leading-none text-white tabular-nums"
                                                >
                                                    {formatBadgeCount(notificationState.unreadCount)}
                                                </span>
                                            )}
                                        </button>
                                    </PopoverPrimitive.Trigger>
                                    <PopoverPrimitive.Portal>
                                        <PopoverPrimitive.Content
                                            align="end"
                                            sideOffset={8}
                                            className="z-50 w-[min(92vw,22rem)] rounded-2xl border border-line bg-white p-3 shadow-popover"
                                        >
                                            <div className="mb-2 flex items-center justify-between gap-2 border-b border-line pb-2">
                                                <span className="text-xs font-bold text-ink">
                                                    Notifikasi
                                                </span>
                                                {notificationState.unreadCount > 0 && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(
                                                                route('notifications.read-all'),
                                                                {},
                                                                { preserveScroll: true, preserveState: true },
                                                            )
                                                        }
                                                        className="text-[11px] font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                    >
                                                        Tandai semua dibaca
                                                    </button>
                                                )}
                                            </div>
                                            {notificationState.items.length === 0 ? (
                                                <p className="py-6 text-center text-xs text-muted">
                                                    Belum ada notifikasi.
                                                </p>
                                            ) : (
                                                <ul className="max-h-80 space-y-1 overflow-y-auto overscroll-contain">
                                                    {notificationState.items.map((item) => (
                                                        <li key={item.id}>
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setNotifOpen(false);
                                                                    router.post(
                                                                        route('notifications.read', item.id),
                                                                        {},
                                                                        { preserveScroll: false },
                                                                    );
                                                                }}
                                                                className={`w-full rounded-xl px-3 py-2 text-left transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                                    item.read ? 'bg-white' : 'bg-[#EDF7F0]'
                                                                }`}
                                                            >
                                                                <div className="flex items-start justify-between gap-2">
                                                                    <span className="text-xs font-semibold text-ink">
                                                                        {item.title}
                                                                    </span>
                                                                    <span className="shrink-0 text-[10px] text-muted tabular-nums">
                                                                        {item.createdAt}
                                                                    </span>
                                                                </div>
                                                                <p className="mt-0.5 text-xs leading-snug text-muted">
                                                                    {item.message}
                                                                </p>
                                                            </button>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </PopoverPrimitive.Content>
                                    </PopoverPrimitive.Portal>
                                </PopoverPrimitive.Root>

                                <AppLink
                                    href={route('profile.edit')}
                                    routeName="profile.edit"
                                    title="Buka Pengaturan Akun & Profil"
                                    className="group flex items-center gap-3 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    <div className="hidden text-right leading-tight sm:block">
                                        <div className="text-sm font-semibold text-ink transition-colors group-hover:text-primary">
                                            {user.name}
                                        </div>
                                        <div className="text-xs font-medium text-muted">
                                            {user.roleLabel}
                                        </div>
                                    </div>
                                    <div className="flex h-9 w-9 items-center justify-center rounded-full bg-[#B91C1C] font-sans text-sm font-bold text-white transition-colors duration-150 group-hover:bg-[#93000B]">
                                        {user.initial}
                                    </div>
                                </AppLink>
                            </div>
                        )}
                    </header>

                    <main
                        id="main-content"
                        tabIndex={-1}
                        className="min-w-0 flex-1 scroll-mt-20 p-4 sm:p-6"
                    >
                        <p className="sr-only" role="status">
                            {navStatusMessage}
                        </p>
                        {showSkeleton && <BentoPageSkeleton />}
                        <div className={showSkeleton ? 'hidden' : undefined}>
                            {children}
                        </div>
                    </main>
                </div>
            </div>

            {user && (
                <>
                    <CommandPalette
                        open={paletteOpen}
                        onOpenChange={setPaletteOpen}
                        onRestoreFocus={restorePaletteFocus}
                    />
                    <LogoutDialog
                        open={logoutOpen}
                        user={user}
                        onClose={() => setLogoutOpen(false)}
                    />
                </>
            )}

            <Toaster
                position="top-right"
                richColors
                closeButton
                toastOptions={{
                    className: 'font-sans',
                }}
            />
        </>
    );
}
