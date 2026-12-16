import { usePage } from '@inertiajs/react';
import Icon from '@/Components/Ui/Icon';

export default function FlashAlert() {
    const { flash } = usePage().props;

    const successMessage = flash.success ?? flash.status;
    const errorMessage = flash.error;
    const warningMessage = flash.warning;
    const infoMessage = flash.info;

    const isDeleted =
        typeof successMessage === 'string' &&
        (successMessage.toLowerCase().includes('hapus') ||
            successMessage.toLowerCase().includes('delete') ||
            successMessage.toLowerCase().includes('dihapus'));

    if (!successMessage && !errorMessage && !warningMessage && !infoMessage) {
        return null;
    }

    return (
        <div className="space-y-3">
            {isDeleted && successMessage && (
                <div
                    className="no-print flex items-center gap-2 rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text shadow-sm"
                    role="alert"
                >
                    <Icon
                        name="trash"
                        className="h-5 w-5 shrink-0 text-danger-text"
                    />
                    <span>{successMessage}</span>
                </div>
            )}

            {!isDeleted && successMessage && (
                <div
                    className="no-print flex items-center gap-2 rounded-input border border-success-text/20 bg-success-bg p-4 text-body text-success-text shadow-sm"
                    role="status"
                >
                    <Icon
                        name="check"
                        className="h-5 w-5 shrink-0 text-success-text"
                    />
                    <span>{successMessage}</span>
                </div>
            )}

            {errorMessage && (
                <div
                    className="no-print flex items-center gap-2 rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text shadow-sm"
                    role="alert"
                >
                    <Icon
                        name="alert-circle"
                        className="h-5 w-5 shrink-0 text-danger-text"
                    />
                    <span>{errorMessage}</span>
                </div>
            )}

            {warningMessage && (
                <div
                    className="no-print flex items-center gap-2 rounded-input border border-warning-text/20 bg-warning-bg p-4 text-body text-warning-text shadow-sm"
                    role="alert"
                >
                    <Icon
                        name="alert"
                        className="h-5 w-5 shrink-0 text-warning-text"
                    />
                    <span>{warningMessage}</span>
                </div>
            )}

            {infoMessage && (
                <div
                    className="no-print flex items-center gap-2 rounded-input border border-info-text/20 bg-info-bg p-4 text-body text-info-text shadow-sm"
                    role="status"
                >
                    <Icon
                        name="info"
                        className="h-5 w-5 shrink-0 text-info-text"
                    />
                    <span>{infoMessage}</span>
                </div>
            )}
        </div>
    );
}
