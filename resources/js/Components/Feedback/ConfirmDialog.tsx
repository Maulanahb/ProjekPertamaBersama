import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';

export interface ConfirmDialogProps {
    open: boolean;
    loading?: boolean;
    tone?: 'primary' | 'danger';
    eyebrow?: string;
    title: string;
    subjectLabel?: string;
    subject?: string;
    message: string;
    detail?: string;
    confirmLabel?: string;
    onCancel: () => void;
    onConfirm: () => void;
}

export default function ConfirmDialog({
    open,
    loading = false,
    tone = 'primary',
    eyebrow = '',
    title,
    subjectLabel = '',
    subject = '',
    message,
    detail = '',
    confirmLabel = 'Ya, Lanjutkan',
    onCancel,
    onConfirm,
}: ConfirmDialogProps) {
    const isDanger = tone === 'danger';

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen && !loading) {
                    onCancel();
                }
            }}
        >
            <DialogContent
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
                <div
                    className={`pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full blur-2xl ${
                        isDanger ? 'bg-danger-bg' : 'bg-primary/10'
                    }`}
                />

                <div className="relative flex items-start gap-4">
                    <div
                        className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-lg ${
                            isDanger
                                ? 'bg-danger-bg text-danger-text'
                                : 'bg-primary/10 text-primary'
                        }`}
                    >
                        <Icon
                            name={isDanger ? 'alert' : 'check'}
                            className="h-5 w-5"
                        />
                    </div>
                    <div className="min-w-0">
                        {eyebrow && (
                            <div
                                className={`text-xs font-semibold uppercase tracking-wider ${
                                    isDanger
                                        ? 'text-danger-text'
                                        : 'text-primary'
                                }`}
                            >
                                {eyebrow}
                            </div>
                        )}
                        <DialogTitle className="mt-1">{title}</DialogTitle>
                    </div>
                </div>

                <div className="relative mt-4 rounded-lg border border-line bg-surface-low/70 p-4">
                    <DialogDescription className="text-ink">
                        {message}
                    </DialogDescription>

                    {subject && (
                        <div className="mt-3 rounded-md border border-line bg-white px-3.5 py-2.5">
                            {subjectLabel && (
                                <div className="text-xs font-semibold uppercase tracking-wider text-muted">
                                    {subjectLabel}
                                </div>
                            )}
                            <div className="mt-0.5 font-display text-base font-bold text-ink">
                                {subject}
                            </div>
                        </div>
                    )}

                    {detail && (
                        <p className="mt-2 text-xs text-muted">{detail}</p>
                    )}
                </div>

                <div className="relative mt-5 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        onClick={onCancel}
                        disabled={loading}
                        className="rounded-lg border border-outline bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        onClick={onConfirm}
                        disabled={loading}
                        className={`rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm transition disabled:opacity-60 ${
                            isDanger
                                ? 'bg-danger-text hover:bg-red-700'
                                : 'bg-primary hover:bg-primary-dark'
                        }`}
                    >
                        {loading ? 'Memproses...' : confirmLabel}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
