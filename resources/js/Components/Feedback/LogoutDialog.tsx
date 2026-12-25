import { useEffect, useState } from 'react';
import Badge from '@/Components/Ui/Badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { performSafeLogout } from '@/lib/navigation';
import type { AuthUser } from '@/types/inertia';

export interface LogoutDialogProps {
    open: boolean;
    user: AuthUser;
    onClose: () => void;
}

export default function LogoutDialog({
    open,
    user,
    onClose,
}: LogoutDialogProps) {
    const [loading, setLoading] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    useEffect(() => {
        if (!open) {
            setLoading(false);
            setErrorMessage(null);
        }
    }, [open]);

    const handleLogout = () => {
        if (loading) {
            return;
        }

        setErrorMessage(null);
        setLoading(true);
        performSafeLogout(route('logout'), {
            onError: (message) => {
                setErrorMessage(message);
                setLoading(false);
            },
            onFinish: () => {
                setLoading(false);
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen && !loading) {
                    onClose();
                }
            }}
        >
            <DialogContent
                className="max-w-md text-center sm:p-7"
                onEscapeKeyDown={(event) => {
                    if (loading) {
                        event.preventDefault();
                    }
                }}
                onPointerDownOutside={(event) => {
                    if (loading) {
                        event.preventDefault();
                    }
                }}
            >
                <button
                    type="button"
                    onClick={onClose}
                    disabled={loading}
                    aria-label="Tutup"
                    className="absolute right-3.5 top-3.5 flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                >
                    <Icon name="close" className="h-4 w-4" />
                </button>

                <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-xl border border-rose-100 bg-rose-50 text-rose-600">
                    <Icon name="logout" className="h-6 w-6" />
                </div>

                <DialogTitle className="mt-4">Keluar dari Sistem?</DialogTitle>
                <DialogDescription className="mt-1.5 text-xs">
                    Sesi akses Anda akan diakhiri. Pastikan semua pencatatan
                    operasional pasokan PT MAS hari ini telah disimpan dengan
                    baik.
                </DialogDescription>

                {errorMessage && (
                    <div
                        role="alert"
                        className="mt-4 rounded-lg border border-danger-border bg-danger-bg px-3.5 py-2.5 text-left text-xs font-medium text-danger-text"
                    >
                        {errorMessage}
                    </div>
                )}

                <div className="mt-4 flex items-center gap-3 rounded-lg border border-line bg-slate-50 p-3 text-left">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-600 font-display text-xs font-bold text-white shadow-sm">
                        {user.initials}
                    </div>
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="break-words text-xs font-bold text-ink">
                                {user.name}
                            </span>
                            <Badge
                                variant="info"
                                className="!px-1.5 !py-0.5 text-[10px]"
                            >
                                {user.roleLabel}
                            </Badge>
                        </div>
                        <div className="mt-0.5 truncate text-xs text-muted">
                            {user.email}
                        </div>
                    </div>
                </div>

                <div className="mt-5 grid grid-cols-2 gap-2.5">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={loading}
                        className="min-h-10 rounded-lg border border-outline bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-60"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        onClick={handleLogout}
                        disabled={loading}
                        className="min-h-10 flex items-center justify-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-60"
                    >
                        <Icon name="power" className="h-3.5 w-3.5" />
                        <span>{loading ? 'Memproses...' : 'Ya, Keluar'}</span>
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
