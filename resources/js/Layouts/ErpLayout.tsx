import { Head, usePage } from '@inertiajs/react';
import { useEffect, useState, useSyncExternalStore } from 'react';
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

function SidebarGroup({
    group,
    badges,
    pendingUrl,
    onNavigate,
}: {
    group: NavigationGroup;
    badges: Record<string, number>;
    pendingUrl: string | null;
    onNavigate: () => void;
}) {
    const [open, setOpen] = useState(group.active);

    useEffect(() => {
        if (group.active) {
            setOpen(true);
        }
    }, [group.active]);

    const groupBadgeTotal = group.items.reduce(
        (sum, item) =>
            sum + (item.routeName ? (badges[item.routeName] ?? 0) : 0),
        0,
    );

    const renderItems = () => (
        <ul className={group.isDropdown ? 'mt-1 space-y-0.5' : 'space-y-0.5'}>
            {group.items.map((item) => {
                const badgeCount = item.routeName
                    ? (badges[item.routeName] ?? 0)
                    : 0;
                const isItemLoading =
                    Boolean(pendingUrl) &&
                    Boolean(item.href) &&
                    normalizeComparableUrl(item.href) === pendingUrl;

                return (
                    <li key={`${group.title}-${item.label}`}>
                        {item.available && item.href ? (
                            <AppLink
                                href={item.href}
                                routeName={item.routeName}
                                onClick={onNavigate}
                                aria-current={item.active ? 'page' : undefined}
                                aria-busy={isItemLoading ? 'true' : undefined}
                                className={`flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400 lg:min-h-0 ${
                                    item.active
                                        ? 'bg-blue-600 font-semibold text-white shadow-md shadow-blue-950/60 ring-1 ring-blue-400/30'
                                        : isItemLoading
                                          ? 'bg-slate-800 text-white'
                                          : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'
                                }`}
                            >
                                <Icon
                                    name={item.icon}
                                    className={`h-4 w-4 shrink-0 ${
                                        item.active || isItemLoading
                                            ? 'text-white'
                                            : 'text-slate-400'
                                    }`}
                                />
                                <span className="min-w-0 flex-1 whitespace-normal leading-snug">
                                    {item.label}
                                </span>
                                {isItemLoading ? (
                                    <span
                                        aria-hidden="true"
                                        className="ml-auto inline-block h-3.5 w-3.5 shrink-0 animate-spin rounded-full border-2 border-slate-500 border-t-sky-300"
                                    />
                                ) : (
                                    badgeCount > 0 && (
                                        <span
                                            data-nav-badge={item.routeName ?? ''}
                                            aria-label={`${badgeCount} menunggu tindakan`}
                                            className={`ml-auto shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none tabular-nums ${
                                                item.active
                                                    ? 'bg-white/20 text-white'
                                                    : 'bg-amber-500/20 text-amber-300 ring-1 ring-amber-400/30'
                                            }`}
                                        >
                                            {formatBadgeCount(badgeCount)}
                                        </span>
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
            <div className="pt-3 first:pt-0.5">
                <button
                    type="button"
                    onClick={() => setOpen((prev) => !prev)}
                    aria-expanded={open}
                    data-sidebar-toggle="true"
                    className="flex min-h-[40px] w-full items-center justify-between gap-2 rounded-lg px-3 py-1.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 transition hover:bg-slate-800/60 hover:text-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                >
                    <span className="min-w-0 flex-1 whitespace-normal leading-snug">
                        {group.title}
                    </span>
                    <span className="flex shrink-0 items-center gap-1.5">
                        {!open && groupBadgeTotal > 0 && (
                            <span
                                aria-label={`${groupBadgeTotal} item menunggu di ${group.title}`}
                                className="rounded-full bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-bold leading-none text-amber-300 ring-1 ring-amber-400/30 tabular-nums"
                            >
                                {formatBadgeCount(groupBadgeTotal)}
                            </span>
                        )}
                        <span
                            className={`flex h-5 w-5 shrink-0 items-center justify-center rounded text-slate-500 transition-transform ${
                                open ? 'rotate-180 text-blue-400' : ''
                            }`}
                        >
                            <Icon name="chevron" className="h-3.5 w-3.5" />
                        </span>
                    </span>
                </button>
                {open && renderItems()}
            </div>
        );
    }

    return (
        <div className="pt-3 first:pt-0.5">
            <div className="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                {group.title}
            </div>
            {renderItems()}
        </div>
    );
}

export default function ErpLayout({ title, children }: ErpLayoutProps) {
    const { auth, app, navigation, navBadges, flash } = usePage().props;
    const user = auth.user;
    const badges = navBadges ?? {};

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [logoutOpen, setLogoutOpen] = useState(false);
    const [paletteOpen, setPaletteOpen] = useState(false);
    const navState = useSyncExternalStore(
        subscribeNavigationState,
        getNavigationState,
        getNavigationState,
    );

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
                setSidebarOpen(false);
                return;
            }
            if (
                user &&
                !logoutOpen &&
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setPaletteOpen((prev) => !prev);
            }
        };

        window.addEventListener('keydown', handleKeydown);
        return () => window.removeEventListener('keydown', handleKeydown);
    }, [user, logoutOpen]);

    return (
        <>
            {title && <Head title={title} />}

            <div className="flex min-h-screen">
                {/* Sidebar Gelap */}
                <aside
                    className={`fixed inset-y-0 left-0 z-40 flex h-dvh max-h-dvh w-64 flex-col overflow-hidden border-r border-slate-800 bg-[#0F172A] text-slate-200 shadow-2xl transition-transform duration-200 lg:sticky lg:top-0 lg:bottom-auto lg:h-dvh lg:max-h-dvh lg:shrink-0 lg:self-start lg:translate-x-0 ${
                        sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                    }`}
                    aria-label="Navigasi utama"
                >
                    {/* 1. Logo & Branding */}
                    <div className="flex shrink-0 items-center justify-between border-b border-slate-800/80 bg-[#0B132B]/50 px-5 py-4">
                        <AppLink
                            href={route('dashboard')}
                            routeName="dashboard"
                            className="group flex min-w-0 items-center gap-3 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                        >
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-white/30 bg-white/95 p-1 shadow-sm transition group-hover:bg-white">
                                {app.logoUrl ? (
                                    <img
                                        src={app.logoUrl}
                                        alt="Logo PT MAS Supply"
                                        className="h-full w-full object-contain"
                                    />
                                ) : (
                                    <span className="flex h-full w-full items-center justify-center rounded-input bg-primary font-display font-bold text-white">
                                        M
                                    </span>
                                )}
                            </div>
                            <div className="min-w-0 leading-tight">
                                <div className="flex items-center gap-1.5 font-display text-base font-bold tracking-tight text-white">
                                    PT MAS Supply
                                </div>
                                <div className="text-xs text-slate-400">
                                    Pemasok Pangan RS
                                </div>
                            </div>
                        </AppLink>

                        <button
                            type="button"
                            className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden"
                            onClick={() => setSidebarOpen(false)}
                            aria-label="Tutup menu"
                        >
                            <Icon name="close" className="h-5 w-5" />
                        </button>
                    </div>

                    {/* 2. Menu Navigasi */}
                    <nav className="min-h-0 flex-1 space-y-1 overflow-x-hidden overflow-y-auto overscroll-contain px-3 py-3 pb-10 [scrollbar-color:#334155_transparent] [scrollbar-width:thin]">
                        {navigation.groups.map((group) => (
                            <SidebarGroup
                                key={group.title}
                                group={group}
                                badges={badges}
                                pendingUrl={navState.pendingUrl}
                                onNavigate={() => setSidebarOpen(false)}
                            />
                        ))}
                    </nav>

                    {/* 3. Kartu Profil Bawah */}
                    {user && (
                        <div className="shrink-0 border-t border-slate-800 bg-[#0B132B] p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                            <div className="space-y-2.5 rounded-xl border border-slate-800/90 bg-slate-900/90 p-2.5 shadow-inner">
                                <div className="flex items-start gap-2.5">
                                    <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-600 font-display text-xs font-bold text-white shadow-sm ring-1 ring-blue-400/40">
                                        {user.initial}
                                    </div>
                                    <div className="min-w-0 flex-1 leading-snug">
                                        <div
                                            className="line-clamp-2 break-words text-xs font-bold text-white"
                                            title={user.name}
                                        >
                                            {user.name}
                                        </div>
                                        <div className="mt-0.5 truncate text-[11px] text-slate-400">
                                            {user.roleLabel}
                                        </div>
                                    </div>
                                </div>

                                <div
                                    className={`grid gap-1.5 border-t border-slate-800/80 pt-2 ${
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
                                            className="flex min-h-8 items-center justify-center gap-1.5 rounded-md border border-slate-800 bg-slate-900 px-2 py-1.5 text-xs font-medium text-slate-200 transition hover:bg-slate-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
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
                                        className="flex min-h-8 items-center justify-center gap-1.5 rounded-md border border-rose-900/50 bg-rose-950/30 px-2 py-1.5 text-xs font-medium text-rose-300 transition hover:bg-rose-950/60 hover:text-rose-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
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
                        onClick={() => setSidebarOpen(false)}
                        className="fixed inset-0 z-30 bg-slate-950/60 backdrop-blur-sm lg:hidden"
                    />
                )}

                {/* Konten Utama */}
                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-line bg-white/95 px-4 py-3 shadow-[0_1px_2px_rgba(15,23,42,0.03)] sm:gap-4 sm:px-6">
                        <div className="flex min-w-0 items-center gap-3">
                            <button
                                type="button"
                                className="rounded-lg p-2 text-ink hover:bg-slate-100 lg:hidden"
                                onClick={() => setSidebarOpen(true)}
                                aria-label="Buka menu"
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
                                    type="button"
                                    onClick={() => setPaletteOpen(true)}
                                    aria-label="Buka pencarian cepat (Ctrl+K)"
                                    className="inline-flex h-10 items-center gap-2 rounded-lg border border-line bg-slate-50/80 px-2.5 text-xs font-medium text-muted transition hover:border-primary/40 hover:bg-white hover:text-ink sm:px-3"
                                >
                                    <Icon
                                        name="search"
                                        className="h-4 w-4 shrink-0 text-slate-400"
                                    />
                                    <span className="hidden md:inline">
                                        Cari cepat...
                                    </span>
                                    <kbd className="hidden rounded border border-line bg-white px-1.5 py-0.5 font-mono text-[10px] font-semibold text-slate-500 sm:inline-block">
                                        Ctrl K
                                    </kbd>
                                </button>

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
                                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary font-display text-sm font-bold text-white shadow-sm ring-2 ring-primary/20 transition group-hover:bg-primary-dark">
                                        {user.initial}
                                    </div>
                                </AppLink>
                            </div>
                        )}
                    </header>

                    <main className="min-w-0 flex-1 p-4 sm:p-6">
                        {children}
                    </main>
                </div>
            </div>

            {user && (
                <>
                    <CommandPalette
                        open={paletteOpen}
                        onOpenChange={setPaletteOpen}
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
