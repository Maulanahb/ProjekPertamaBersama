import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import Button from '@/Components/Ui/Button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { useFormDraft } from '@/lib/useFormDraft';

export interface ImportModalProps {
    open: boolean;
    onClose: () => void;
}

interface ImportDraftData {
    queue: boolean;
    hadFile: boolean;
}

function ImportModalForm({
    onClose,
    onProcessingChange,
}: {
    onClose: () => void;
    onProcessingChange: (processing: boolean) => void;
}) {
    const { auth } = usePage().props;
    const isSuperAdmin = Boolean(auth.permissions['ptmas.margin.view']);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const [hadFile, setHadFile] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors, setError } =
        useForm<{ csv: File | null; queue: boolean }>({
            csv: null,
            queue: false,
        });

    useEffect(() => {
        onProcessingChange(processing);
        return () => onProcessingChange(false);
    }, [processing, onProcessingChange]);

    const hasFile = Boolean(data.csv) || hadFile;
    const draftData = useMemo<ImportDraftData>(
        () => ({
            queue: data.queue,
            hadFile: hasFile,
        }),
        [data.queue, hasFile],
    );
    const isDraftDirty = data.queue || hasFile;

    const clearFileInput = () => {
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const { clearDraft, notice } = useFormDraft<ImportDraftData>({
        key: 'ingredient:import',
        data: draftData,
        dirty: isDraftDirty,
        hasFiles: hasFile,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            if (typeof saved.queue === 'boolean') {
                setData('queue', saved.queue);
            }
            if (saved.hadFile === true) {
                setHadFile(true);
            }
        },
        onDiscard: () => {
            reset();
            clearErrors();
            setHadFile(false);
            clearFileInput();
        },
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (processing) {
            return;
        }
        if (!data.csv) {
            setError('csv', 'Pilih berkas CSV sebelum memulai impor.');
            fileInputRef.current?.focus();
            return;
        }
        post(route('ingredients.import'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = (page.props as { flash?: { error?: string } })
                    .flash;
                if (flash?.error) {
                    return;
                }
                clearDraft();
                setHadFile(false);
                reset();
                clearErrors();
                clearFileInput();
                onClose();
            },
        });
    };

    return (
        <form onSubmit={handleSubmit} noValidate>
            <DialogTitle className="text-h3 font-semibold text-ink">
                Import Master Bahan Baku (CSV)
            </DialogTitle>
            <DialogDescription className="mt-1 text-small text-muted">
                Unggah berkas CSV untuk memperbarui atau menambahkan daftar
                bahan baku secara massal. Proses bersifat <em>idempotent</em>{' '}
                (aman diulang tanpa data ganda).
            </DialogDescription>

            {notice && <div className="mt-4">{notice}</div>}

            <div className="mt-4">
                <RequiredFieldsLegend />
            </div>

            <div className="mt-3">
                <span id="ingredient_csv_label" className="block text-small font-medium text-ink">
                    Berkas CSV{' '}
                    <span aria-hidden="true" className="text-danger-text">*</span>
                    <span className="sr-only"> (wajib diisi)</span>
                </span>
                <div className="mt-1.5 flex flex-wrap items-center gap-3 rounded-input border border-dashed border-outline bg-canvas p-2.5">
                    <input
                        ref={fileInputRef}
                        id="ingredient_csv_file"
                        type="file"
                        name="csv"
                        accept=".csv,.txt,text/csv"
                        required
                        aria-required="true"
                        aria-labelledby="ingredient_csv_label ingredient_csv_trigger"
                        aria-invalid={Boolean(errors.csv)}
                        aria-describedby={errors.csv ? 'ingredient_csv_error' : undefined}
                        onChange={(event) => {
                            const file = event.target.files?.[0] ?? null;
                            clearErrors('csv');
                            setData('csv', file);
                            if (!file) {
                                setHadFile(false);
                            }
                        }}
                        className="peer sr-only"
                    />
                    <label
                        id="ingredient_csv_trigger"
                        htmlFor="ingredient_csv_file"
                        className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-dark peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                    >
                        <Icon name="inbox" className="h-3.5 w-3.5" />
                        Pilih Berkas CSV
                    </label>
                    <span
                        role="status"
                        className="min-w-0 break-all text-small text-muted"
                    >
                        {data.csv?.name || 'Belum ada berkas dipilih'}
                    </span>
                </div>
                {errors.csv && (
                    <p id="ingredient_csv_error" role="alert" className="mt-1.5 text-small text-danger-text">
                        {errors.csv}
                    </p>
                )}
                <p className="mt-2 text-xs text-muted">
                    Batas unggahan: format <strong>.csv / .txt</strong>, ukuran
                    maksimal <strong>5 MB</strong>, maksimal{' '}
                    <strong>1.000 baris</strong> data per unggahan.
                </p>
                <p className="mt-1 text-xs text-muted">
                    Format kolom yang didukung:{' '}
                    <code className="rounded bg-primary/5 px-1 py-0.5 text-primary">
                        {isSuperAdmin
                            ? 'name, category, unit, minimum_stock, current_stock, price_per_unit'
                            : 'name, category, unit'}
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
                    onChange={(event) => setData('queue', event.target.checked)}
                    className="rounded border-line text-primary focus:ring-primary"
                />
                <label htmlFor="queue_import" className="text-small text-ink">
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
    );
}

export default function ImportModal({ open, onClose }: ImportModalProps) {
    const [processing, setProcessing] = useState(false);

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
                {open && (
                    <ImportModalForm
                        onClose={onClose}
                        onProcessingChange={setProcessing}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
