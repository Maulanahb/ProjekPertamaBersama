import { useEffect, useId, useMemo, useState, type FormEvent } from 'react';
import { DateInput, FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { formatCompactDate, formatCompactDateTime, formatRupiah } from '@/lib/units';
import type { PurchaseMarketNote } from '@/types/ptmas';
import type { CatalogItem } from './ImportPreviewPanel';
import { isIsoDate, parseIndonesianPrice, postMarketNote } from './referenceUtils';

export interface MarketNoteDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    catalog: CatalogItem[];
    todayIso: string;
    initialDate: string;
    initialIngredientId?: number | null;
    previousNote?: PurchaseMarketNote | null;
    noteHistory?: PurchaseMarketNote[];
    onSaved: (info: { ingredientId: number; date: string; message: string }) => void;
    onRequestReload?: () => void;
}

export default function MarketNoteDialog({
    open,
    onOpenChange,
    catalog,
    todayIso,
    initialDate,
    initialIngredientId = null,
    previousNote = null,
    noteHistory = [],
    onSaved,
    onRequestReload,
}: MarketNoteDialogProps) {
    const formId = useId();
    const dateInputId = useId();
    const ingredientSelectId = useId();
    const priceInputId = useId();
    const reasonInputId = useId();
    const dateErrId = useId();
    const ingErrId = useId();
    const priceErrId = useId();
    const reasonErrId = useId();

    const isCorrection = previousNote !== null;

    const [date, setDate] = useState(initialDate || todayIso);
    const [ingredientId, setIngredientId] = useState<string>(
        initialIngredientId ? String(initialIngredientId) : '',
    );
    const [priceText, setPriceText] = useState('');
    const [reason, setReason] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [isStaleConflict, setIsStaleConflict] = useState(false);
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [touched, setTouched] = useState<Record<string, boolean>>({});
    const [confirmDiscard, setConfirmDiscard] = useState(false);
    const [initialSnapshot, setInitialSnapshot] = useState('');

    useEffect(() => {
        if (!open) {
            return;
        }
        const nextDate = previousNote?.date || initialDate || todayIso;
        const nextIngId = initialIngredientId ? String(initialIngredientId) : '';
        const nextPrice = '';
        const nextReason = '';
        setDate(nextDate);
        setIngredientId(nextIngId);
        setPriceText(nextPrice);
        setReason(nextReason);
        setSubmitting(false);
        setErrorMessage('');
        setIsStaleConflict(false);
        setFieldErrors({});
        setTouched({});
        setConfirmDiscard(false);
        setInitialSnapshot(
            JSON.stringify({
                date: nextDate,
                ingredientId: nextIngId,
                priceText: nextPrice,
                reason: nextReason,
            }),
        );
    }, [open, initialDate, initialIngredientId, previousNote, todayIso]);

    const currentSnapshot = useMemo(
        () => JSON.stringify({ date, ingredientId, priceText, reason }),
        [date, ingredientId, priceText, reason],
    );
    const isDirty = open && initialSnapshot !== '' && currentSnapshot !== initialSnapshot;

    const selectedCatalogItem = useMemo(
        () => catalog.find((c) => String(c.id) === ingredientId) ?? null,
        [catalog, ingredientId],
    );

    const catalogComboboxOptions = useMemo<ComboboxOption[]>(
        () =>
            catalog.map((item) => ({
                value: String(item.id),
                label: `${item.name} (${item.unit})`,
                description: `#${item.id}`,
                keywords: `#${item.id} ${item.name} ${item.unit}`,
            })),
        [catalog],
    );

    const activeUnit = previousNote?.unit || selectedCatalogItem?.unit || '';
    const isPastDate = isIsoDate(date) && date < todayIso;

    const parsedPrice = useMemo(() => parseIndonesianPrice(priceText), [priceText]);

    const clientErrors = useMemo(() => {
        const errs: Record<string, string> = {};
        if (!date || !isIsoDate(date)) {
            errs.date = 'Isi tanggal yang valid.';
        } else if (date > todayIso) {
            errs.date = 'Tanggal tidak boleh di masa depan.';
        }
        if (!ingredientId) {
            errs.ingredient_id = 'Pilih bahan terlebih dahulu.';
        }
        if (parsedPrice.error) {
            errs.price = parsedPrice.error;
        }
        if (isCorrection && !reason.trim()) {
            errs.reason = 'Alasan koreksi wajib diisi.';
        }
        return errs;
    }, [date, todayIso, ingredientId, parsedPrice.error, isCorrection, reason]);

    const getVisibleError = (field: string): string => {
        if (fieldErrors[field]) {
            return fieldErrors[field];
        }
        if (touched[field] && clientErrors[field]) {
            return clientErrors[field];
        }
        return '';
    };

    const submitNote = async () => {
        setTouched({ date: true, ingredient_id: true, price: true, reason: true });
        if (Object.keys(clientErrors).length > 0 || parsedPrice.value === null) {
            setConfirmDiscard(false);
            setErrorMessage('Periksa isian yang ditandai sebelum menyimpan.');
            return;
        }

        const targetIngredientId = Number(ingredientId);

        setSubmitting(true);
        setErrorMessage('');
        setIsStaleConflict(false);
        setFieldErrors({});
        setConfirmDiscard(false);

        const result = await postMarketNote({
            ingredient_id: targetIngredientId,
            date,
            price: parsedPrice.value,
            reason: reason.trim() || null,
            previous_id: previousNote ? previousNote.id : null,
        });

        setSubmitting(false);

        if (!result.ok) {
            setErrorMessage(result.message);
            setIsStaleConflict(result.stale);
            setFieldErrors(result.fieldErrors);
            return;
        }

        onOpenChange(false);
        onSaved({
            ingredientId: targetIngredientId,
            date,
            message: result.message,
        });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void submitNote();
    };

    const requestClose = () => {
        if (submitting) {
            return;
        }
        if (isDirty) {
            setConfirmDiscard(true);
            return;
        }
        onOpenChange(false);
    };

    const submitLabel = isCorrection
        ? isPastDate
            ? `Simpan koreksi ${formatCompactDate(date)}`
            : 'Simpan koreksi'
        : isPastDate
          ? `Simpan untuk ${formatCompactDate(date)}`
          : 'Simpan catatan';

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen) {
                    requestClose();
                } else {
                    onOpenChange(true);
                }
            }}
        >
            <DialogContent
                className="max-h-[90dvh] max-w-lg overflow-y-auto"
                onEscapeKeyDown={(event) => {
                    if (isDirty || submitting) {
                        event.preventDefault();
                        if (!submitting) {
                            setConfirmDiscard(true);
                        }
                    }
                }}
                onPointerDownOutside={(event) => {
                    if (isDirty || submitting) {
                        event.preventDefault();
                        if (!submitting) {
                            setConfirmDiscard(true);
                        }
                    }
                }}
            >
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <DialogTitle>
                            {isCorrection ? 'Koreksi catatan harga pasar' : 'Catat harga pasar'}
                        </DialogTitle>
                        <DialogDescription className="mt-1">
                            Catatan harga beli harian otomatis memperbarui grafik dan analisis risiko di Margin &amp; Analitik tanpa mengubah stok, HPP, nota, invoice, atau Harga Kontrak RS.
                        </DialogDescription>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={submitting}
                        onClick={requestClose}
                    >
                        Tutup
                    </Button>
                </div>

                {isCorrection && previousNote && (
                    <div className="mt-4 rounded-xl border border-warning-border bg-warning-bg p-3.5 text-xs text-warning-text">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="font-semibold text-ink">Nilai aktif saat ini</span>
                            <Badge variant="warning">Akan disimpan ke riwayat</Badge>
                        </div>
                        <p className="mt-1.5 text-sm font-bold text-ink tabular-nums">
                            {`${formatRupiah(previousNote.price)} / ${previousNote.unit}`}
                        </p>
                        <p className="mt-0.5 text-[11px] text-muted">
                            {`Dicatat ${formatCompactDateTime(previousNote.recorded_at)} oleh ${previousNote.changed_by}`}
                            {previousNote.reason ? ` · "${previousNote.reason}"` : ''}
                        </p>
                    </div>
                )}

                {confirmDiscard && (
                    <div
                        role="alertdialog"
                        aria-labelledby={`${formId}-discard-title`}
                        className="mt-4 rounded-xl border border-warning-border bg-warning-bg p-3.5 text-xs text-ink"
                    >
                        <p id={`${formId}-discard-title`} className="font-semibold">
                            Ada perubahan catatan yang belum disimpan.
                        </p>
                        <p className="mt-1 text-muted">
                            Pilih apakah ingin menyimpan, membuang perubahan, atau kembali mengedit.
                        </p>
                        <div className="mt-3 flex flex-wrap justify-end gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="danger"
                                onClick={() => {
                                    setConfirmDiscard(false);
                                    onOpenChange(false);
                                }}
                            >
                                Buang perubahan
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                autoFocus
                                onClick={() => setConfirmDiscard(false)}
                            >
                                Kembali mengedit
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="primary"
                                loading={submitting}
                                loadingText="Menyimpan..."
                                onClick={() => void submitNote()}
                            >
                                Simpan
                            </Button>
                        </div>
                    </div>
                )}

                <form id={formId} onSubmit={handleSubmit} className="mt-4 space-y-3.5" noValidate>
                    {errorMessage && (
                        <div
                            role="alert"
                            className="space-y-2 rounded-xl border border-danger-border bg-danger-bg px-3.5 py-2.5 text-xs text-danger-text"
                        >
                            <div className="flex items-start gap-2">
                                <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                                <span>{errorMessage}</span>
                            </div>
                            <div className="flex flex-wrap gap-2 pl-6">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={submitting}
                                    onClick={() => void submitNote()}
                                >
                                    Coba lagi
                                </Button>
                                {isStaleConflict && onRequestReload && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => {
                                            setConfirmDiscard(false);
                                            onRequestReload();
                                            onOpenChange(false);
                                        }}
                                    >
                                        Muat ulang data terbaru
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label htmlFor={dateInputId} className="mb-1 block text-xs font-semibold text-ink">
                                Tanggal{' '}
                                <span aria-hidden="true" className="text-danger-text">*</span>
                                <span className="sr-only"> (wajib diisi)</span>
                            </label>
                            <DateInput
                                id={dateInputId}
                                required
                                max={todayIso}
                                disabled={isCorrection || submitting}
                                value={date}
                                onChange={(iso) => {
                                    setDate(iso);
                                    setTouched((prev) => ({ ...prev, date: true }));
                                    setFieldErrors((prev) => ({ ...prev, date: '' }));
                                }}
                                aria-invalid={Boolean(getVisibleError('date'))}
                                aria-describedby={getVisibleError('date') ? dateErrId : undefined}
                            />
                            {getVisibleError('date') && (
                                <p id={dateErrId} className="mt-1 text-[11px] text-danger-text">
                                    {getVisibleError('date')}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor={ingredientSelectId} className="mb-1 block text-xs font-semibold text-ink">
                                Bahan{' '}
                                <span aria-hidden="true" className="text-danger-text">*</span>
                                <span className="sr-only"> (wajib diisi)</span>
                            </label>
                            <Combobox
                                id={ingredientSelectId}
                                value={ingredientId}
                                options={catalogComboboxOptions}
                                onValueChange={(nextVal) => {
                                    setIngredientId(nextVal);
                                    setTouched((prev) => ({ ...prev, ingredient_id: true }));
                                    setFieldErrors((prev) => ({ ...prev, ingredient_id: '' }));
                                }}
                                placeholder="Ketik nama bahan..."
                                emptyText="Bahan tidak ditemukan."
                                disabled={isCorrection || submitting}
                                required
                                aria-invalid={Boolean(getVisibleError('ingredient_id'))}
                                aria-describedby={getVisibleError('ingredient_id') ? ingErrId : undefined}
                                className="h-[34px] py-1 text-xs"
                            />
                            {getVisibleError('ingredient_id') && (
                                <p id={ingErrId} className="mt-1 text-[11px] text-danger-text">
                                    {getVisibleError('ingredient_id')}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <label htmlFor={priceInputId} className="mb-1 block text-xs font-semibold text-ink">
                                {isCorrection ? 'Harga baru (Rp)' : 'Harga pasar (Rp)'}{' '}
                                <span aria-hidden="true" className="text-danger-text">*</span>
                                <span className="sr-only"> (wajib diisi)</span>
                            </label>
                            <input
                                id={priceInputId}
                                type="text"
                                inputMode="decimal"
                                autoComplete="off"
                                required
                                autoFocus
                                disabled={submitting}
                                placeholder="Contoh: 29500 atau 29.500"
                                className={`${FORM_INPUT_CLASS} text-right tabular-nums`}
                                value={priceText}
                                onChange={(e) => {
                                    setPriceText(e.target.value);
                                    setFieldErrors((prev) => ({ ...prev, price: '' }));
                                }}
                                onBlur={() => setTouched((prev) => ({ ...prev, price: true }))}
                                aria-invalid={Boolean(getVisibleError('price'))}
                                aria-describedby={getVisibleError('price') ? priceErrId : undefined}
                            />
                            {getVisibleError('price') ? (
                                <p id={priceErrId} className="mt-1 text-[11px] text-danger-text">
                                    {getVisibleError('price')}
                                </p>
                            ) : (
                                parsedPrice.value !== null && (
                                    <p className="mt-1 text-[11px] text-muted tabular-nums">
                                        {`Akan disimpan: ${formatRupiah(parsedPrice.value)}${activeUnit ? ` / ${activeUnit}` : ''}`}
                                    </p>
                                )
                            )}
                        </div>

                        <div>
                            <span className="mb-1 block text-xs font-semibold text-ink">Satuan</span>
                            <div className="flex h-[38px] items-center rounded-input border border-line bg-surface-low px-3 text-xs font-medium text-ink">
                                {activeUnit || '—'}
                            </div>
                        </div>
                    </div>

                    <div>
                        <label htmlFor={reasonInputId} className="mb-1 block text-xs font-semibold text-ink">
                            {isCorrection ? 'Alasan koreksi' : 'Catatan (opsional)'}{' '}
                            {isCorrection && (
                                <>
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
                                </>
                            )}
                        </label>
                        <textarea
                            id={reasonInputId}
                            rows={3}
                            required={isCorrection}
                            disabled={submitting}
                            placeholder={
                                isCorrection
                                    ? 'Jelaskan mengapa catatan sebelumnya dikoreksi...'
                                    : 'Sumber survei pasar, pedagang, atau keterangan tambahan...'
                            }
                            className={`${FORM_INPUT_CLASS} text-xs`}
                            value={reason}
                            onChange={(e) => {
                                setReason(e.target.value);
                                setFieldErrors((prev) => ({ ...prev, reason: '' }));
                            }}
                            onBlur={() => setTouched((prev) => ({ ...prev, reason: true }))}
                            aria-invalid={Boolean(getVisibleError('reason'))}
                            aria-describedby={getVisibleError('reason') ? reasonErrId : undefined}
                        />
                        {getVisibleError('reason') && (
                            <p id={reasonErrId} className="mt-1 text-[11px] text-danger-text">
                                {getVisibleError('reason')}
                            </p>
                        )}
                    </div>

                    {isPastDate && (
                        <p className="rounded-lg border border-info-border bg-info-bg px-3 py-2 text-xs text-info-text">
                            {`Perhatian: Anda menyimpan catatan untuk tanggal lampau (${formatCompactDate(date)}).`}
                        </p>
                    )}

                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-line pt-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={submitting}
                            onClick={requestClose}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={submitting}
                            loadingText="Menyimpan..."
                        >
                            {submitLabel}
                        </Button>
                    </div>
                </form>

                {noteHistory.length > 0 && (
                    <div className="mt-4 border-t border-line pt-3">
                        <h3 className="text-xs font-bold text-ink">
                            {`Jejak perubahan catatan (${noteHistory.length} versi)`}
                        </h3>
                        <ul className="mt-2 max-h-40 space-y-2 overflow-y-auto text-xs">
                            {noteHistory.map((entry, idx) => (
                                <li
                                    key={entry.id}
                                    className="rounded-lg border border-line bg-surface-low/60 px-3 py-2"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-semibold text-ink tabular-nums">
                                            {`${formatRupiah(entry.price)} / ${entry.unit}`}
                                        </span>
                                        <Badge variant={idx === 0 ? 'info' : 'neutral'}>
                                            {idx === 0 ? 'Aktif' : 'Versi lama'}
                                        </Badge>
                                    </div>
                                    <p className="mt-0.5 text-[11px] text-muted">
                                        {`${formatCompactDateTime(entry.recorded_at)} · ${entry.changed_by}`}
                                    </p>
                                    {entry.reason && (
                                        <p className="mt-0.5 text-[11px] text-ink">{entry.reason}</p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
