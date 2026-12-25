import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Button from '@/Components/Ui/Button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { useUnsavedChanges } from '@/lib/useFormDraft';

export interface ImportModalProps {
    open: boolean;
    onClose: () => void;
}

export default function ImportModal({ open, onClose }: ImportModalProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm<{ csv: File | null; queue: boolean }>({
            csv: null,
            queue: false,
        });

    useUnsavedChanges(Boolean(open && data.csv));

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route('ingredients.import'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                clearErrors();
                onClose();
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen && !processing) {
                    onClose();
                }
            }}
        >
            <DialogContent
                onEscapeKeyDown={(event) => {
                    if (processing) {
                        event.preventDefault();
                    }
                }}
                onPointerDownOutside={(event) => {
                    if (processing) {
                        event.preventDefault();
                    }
                }}
            >
                <form onSubmit={handleSubmit} noValidate>
                    <DialogTitle className="text-h3 font-semibold text-ink">
                        Import Master Bahan Baku (CSV)
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-small text-muted">
                        Unggah berkas CSV untuk memperbarui atau menambahkan
                        daftar bahan baku secara massal. Proses bersifat{' '}
                        <em>idempotent</em> (aman diulang tanpa data ganda).
                    </DialogDescription>

                    <div className="mt-4">
                        <span className="block text-small font-medium text-ink">
                            Berkas CSV
                        </span>
                        <div className="mt-1.5 flex flex-wrap items-center gap-3 rounded-input border border-dashed border-outline bg-canvas p-2.5">
                            <input
                                id="ingredient_csv_file"
                                type="file"
                                name="csv"
                                accept=".csv,.txt,text/csv"
                                required
                                onChange={(event) =>
                                    setData(
                                        'csv',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                                className="peer sr-only"
                            />
                            <label
                                htmlFor="ingredient_csv_file"
                                className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-dark peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                            >
                                <Icon name="inbox" className="h-3.5 w-3.5" />
                                Pilih Berkas CSV
                            </label>
                            <span role="status" className="min-w-0 break-all text-small text-muted">
                                {data.csv?.name || 'Belum ada berkas dipilih'}
                            </span>
                        </div>
                        {errors.csv && (
                            <p className="mt-1.5 text-small text-danger-text">
                                {errors.csv}
                            </p>
                        )}
                        <p className="mt-2 text-xs text-muted">
                            Batas unggahan: format <strong>.csv / .txt</strong>,
                            ukuran maksimal <strong>5 MB</strong>, maksimal{' '}
                            <strong>1.000 baris</strong> data per unggahan.
                        </p>
                        <p className="mt-1 text-xs text-muted">
                            Format kolom yang didukung:{' '}
                            <code className="rounded bg-primary/5 px-1 py-0.5 text-primary">
                                name, category, unit, minimum_stock,
                                current_stock, price_per_unit
                            </code>{' '}
                            (wajib ada{' '}
                            <code className="rounded bg-primary/5 px-1 py-0.5 text-primary">
                                name
                            </code>{' '}
                            dan{' '}
                            <code className="rounded bg-primary/5 px-1 py-0.5 text-primary">
                                unit
                            </code>
                            ).
                        </p>
                        <div className="mt-2.5">
                            <a
                                href={route('ingredients.import.template')}
                                download
                                className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:text-primary-dark hover:underline"
                            >
                                <Icon name="file" className="h-3.5 w-3.5" />
                                <span>Unduh Template CSV (.csv)</span>
                            </a>
                        </div>
                    </div>

                    <div className="mt-4 flex items-center gap-2">
                        <input
                            type="checkbox"
                            id="queue_import"
                            name="queue"
                            checked={data.queue}
                            onChange={(event) =>
                                setData('queue', event.target.checked)
                            }
                            className="rounded border-line text-primary focus:ring-primary"
                        />
                        <label
                            htmlFor="queue_import"
                            className="text-small text-ink"
                        >
                            Jalankan di latar belakang (Background Queue Worker)
                        </label>
                    </div>

                    <div className="mt-6 flex justify-end gap-3">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={processing}
                            className="rounded-lg border border-outline bg-white px-4 py-2 text-sm font-medium text-ink transition hover:bg-slate-50 disabled:opacity-60"
                        >
                            Batal
                        </button>
                        <Button
                            type="submit"
                            loading={processing}
                            loadingText="Mengimpor..."
                        >
                            Mulai Import
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
