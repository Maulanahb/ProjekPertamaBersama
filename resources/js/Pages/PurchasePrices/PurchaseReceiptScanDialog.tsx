import { useEffect, useId, useMemo, useRef, useState, type ChangeEvent, type FormEvent } from 'react';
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
import { getCsrfToken } from '@/lib/navigation';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { CatalogItem } from '@/Pages/PricePeriods/ImportPreviewPanel';
import {
    extractApiErrorMessage,
    isIsoDate,
    parseIndonesianPrice,
} from '@/Pages/PricePeriods/referenceUtils';

interface InterpretedReceiptRow {
    raw_name: string;
    unit: string | null;
    bought: number | null;
    price: number | null;
    written: number | null;
    unit_price: number | null;
    ingredient_id: number | null;
    matched_name: string | null;
    matched_unit: string | null;
    match_status: 'exact' | 'fuzzy' | 'unmatched';
    confidence: number;
}

interface EditableReceiptRow {
    key: string;
    raw_name: string;
    ingredient_id: string;
    priceText: string;
    bought: number | null;
    written: number | null;
    reason: string;
    match_status: 'exact' | 'fuzzy' | 'unmatched' | 'manual';
}

export interface PurchaseReceiptScanDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    catalog: CatalogItem[];
    todayIso: string;
    onSaved: (info: { date: string; ingredientIds: number[]; message: string }) => void;
}

function makeEmptyRow(seq: number): EditableReceiptRow {
    return {
        key: `manual-${seq}-${Date.now()}`,
        raw_name: '',
        ingredient_id: '',
        priceText: '',
        bought: null,
        written: null,
        reason: '',
        match_status: 'manual',
    };
}

export default function PurchaseReceiptScanDialog({
    open,
    onOpenChange,
    catalog,
    todayIso,
    onSaved,
}: PurchaseReceiptScanDialogProps) {
    const fileInputId = useId();
    const dateInputId = useId();
    const shopInputId = useId();
    const seqRef = useRef(1);

    const [file, setFile] = useState<File | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [reading, setReading] = useState(false);
    const [readMessage, setReadMessage] = useState('');
    const [readError, setReadError] = useState('');

    const [receiptDate, setReceiptDate] = useState(todayIso);
    const [shopName, setShopName] = useState('');
    const [receiptTotal, setReceiptTotal] = useState<number | null>(null);
    const [rows, setRows] = useState<EditableReceiptRow[]>([]);

    const [saving, setSaving] = useState(false);
    const [saveError, setSaveError] = useState('');

    const catalogById = useMemo(() => {
        const map = new Map<string, CatalogItem>();
        for (const item of catalog) {
            map.set(String(item.id), item);
        }
        return map;
    }, [catalog]);

    const comboboxOptions = useMemo<ComboboxOption[]>(
        () =>
            catalog.map((item) => ({
                value: String(item.id),
                label: `${item.name} (${item.unit})`,
                description: `#${item.id}`,
                keywords: `#${item.id} ${item.name} ${item.unit}`,
            })),
        [catalog],
    );

    useEffect(() => {
        if (!open) {
            return;
        }
        setFile(null);
        setReading(false);
        setReadMessage('');
        setReadError('');
        setReceiptDate(todayIso);
        setShopName('');
        setReceiptTotal(null);
        setRows([]);
        setSaving(false);
        setSaveError('');
    }, [open, todayIso]);

    useEffect(() => {
        if (!file) {
            setPreviewUrl(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setPreviewUrl(url);
        return () => {
            URL.revokeObjectURL(url);
        };
    }, [file]);

    const handleFileChange = (event: ChangeEvent<HTMLInputElement>) => {
        const picked = event.target.files?.[0] ?? null;
        setFile(picked);
        setReadMessage('');
        setReadError('');
        setSaveError('');
    };

    const handleInterpret = async () => {
        if (!file || reading) {
            return;
        }
        setReading(true);
        setReadError('');
        setReadMessage('');
        setSaveError('');

        try {
            const formData = new FormData();
            formData.append('document', file);

            const response = await fetch(route('admin.purchase-prices.interpret-receipt'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: formData,
            });

            const payload = await response.json().catch(() => null);

            if (!response.ok || !payload || !Array.isArray(payload.items)) {
                setReadError(
                    extractApiErrorMessage(
                        payload,
                        'Foto nota belum terbaca otomatis. Anda dapat menambahkan baris dan mengisi harga beli secara manual dari pratinjau nota.',
                    ),
                );
                setRows((prev) => (prev.length > 0 ? prev : [makeEmptyRow(++seqRef.current)]));
                return;
            }

            if (typeof payload.date === 'string' && isIsoDate(payload.date) && payload.date <= todayIso) {
                setReceiptDate(payload.date);
            }
            if (typeof payload.shop === 'string') {
                setShopName(payload.shop);
            }
            setReceiptTotal(typeof payload.total === 'number' ? payload.total : null);

            const parsedItems = payload.items as InterpretedReceiptRow[];
            if (parsedItems.length === 0) {
                setReadError('Tidak ada baris barang yang terbaca dari foto nota. Tambahkan baris secara manual.');
                setRows([makeEmptyRow(++seqRef.current)]);
                return;
            }

            const mappedRows: EditableReceiptRow[] = parsedItems.map((item) => ({
                key: `ocr-${++seqRef.current}-${Date.now()}`,
                raw_name: item.raw_name,
                ingredient_id: item.ingredient_id ? String(item.ingredient_id) : '',
                priceText:
                    item.unit_price !== null && item.unit_price > 0
                        ? String(Math.round(item.unit_price * 100) / 100)
                        : '',
                bought: item.bought,
                written: item.written,
                reason:
                    item.bought !== null && item.bought > 0
                        ? `Qty ${formatDecimal(item.bought, 3)}${item.unit ? ` ${item.unit}` : ''}`
                        : '',
                match_status: item.match_status,
            }));

            setRows(mappedRows);
            const matchedCount = mappedRows.filter((r) => r.ingredient_id !== '').length;
            setReadMessage(
                `Berhasil membaca ${mappedRows.length} baris dari nota (${matchedCount} cocok otomatis). Periksa lalu simpan.`,
            );
        } catch {
            setReadError(
                'Koneksi ke server terputus saat membaca foto nota. Anda tetap dapat mengisi baris secara manual.',
            );
            setRows((prev) => (prev.length > 0 ? prev : [makeEmptyRow(++seqRef.current)]));
        } finally {
            setReading(false);
        }
    };

    const updateRow = (key: string, patch: Partial<EditableReceiptRow>) => {
        setRows((prev) => prev.map((row) => (row.key === key ? { ...row, ...patch } : row)));
        setSaveError('');
    };

    const removeRow = (key: string) => {
        setRows((prev) => prev.filter((row) => row.key !== key));
        setSaveError('');
    };

    const addRow = () => {
        setRows((prev) => [...prev, makeEmptyRow(++seqRef.current)]);
    };

    const handleSave = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (saving) {
            return;
        }
        if (!receiptDate || !isIsoDate(receiptDate)) {
            setSaveError('Isi tanggal nota pembelian yang valid.');
            return;
        }
        if (receiptDate > todayIso) {
            setSaveError('Tanggal nota tidak boleh melewati hari ini.');
            return;
        }
        if (rows.length === 0) {
            setSaveError('Tambahkan minimal satu bahan untuk disimpan.');
            return;
        }

        const prepared: Array<{ ingredient_id: number; price: number; reason: string | null }> = [];
        for (let idx = 0; idx < rows.length; idx++) {
            const row = rows[idx];
            if (!row.ingredient_id) {
                setSaveError(`Baris ${idx + 1}: pilih bahan katalog terlebih dahulu.`);
                return;
            }
            const parsed = parseIndonesianPrice(row.priceText);
            if (parsed.error || parsed.value === null) {
                setSaveError(`Baris ${idx + 1}: ${parsed.error || 'isi harga satuan lebih dari nol.'}`);
                return;
            }
            prepared.push({
                ingredient_id: Number(row.ingredient_id),
                price: parsed.value,
                reason: row.reason.trim() || null,
            });
        }

        setSaving(true);
        setSaveError('');

        try {
            const response = await fetch(route('admin.purchase-prices.save-receipt-notes'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    date: receiptDate,
                    shop: shopName.trim() || null,
                    items: prepared,
                }),
            });

            const payload = await response.json().catch(() => null);
            if (!response.ok) {
                setSaveError(
                    extractApiErrorMessage(
                        payload,
                        'Gagal menyimpan harga beli dari foto nota. Periksa isian Anda.',
                    ),
                );
                return;
            }

            onOpenChange(false);
            onSaved({
                date: receiptDate,
                ingredientIds: Array.isArray(payload?.ingredient_ids)
                    ? payload.ingredient_ids.map(Number)
                    : prepared.map((p) => p.ingredient_id),
                message:
                    typeof payload?.message === 'string'
                        ? payload.message
                        : `${prepared.length} harga beli dari nota berhasil disimpan.`,
            });
        } catch {
            setSaveError('Koneksi terputus saat menyimpan harga beli. Coba lagi.');
        } finally {
            setSaving(false);
        }
    };

    const isPdf = Boolean(file && file.type === 'application/pdf');
    const unmappedCount = rows.filter((r) => !r.ingredient_id).length;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (saving || reading) {
                    return;
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="max-h-[92dvh] max-w-6xl overflow-y-auto p-5 sm:p-6">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <DialogTitle>Upload &amp; Baca Foto Nota Pembelian</DialogTitle>
                        <DialogDescription className="mt-1">
                            Unggah foto atau PDF nota belanja pasar/supplier untuk dibaca otomatis, lalu periksa hasil pencocokan bahan dan harga sebelum disimpan ke Harga Beli Harian.
                        </DialogDescription>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={saving || reading}
                        onClick={() => onOpenChange(false)}
                    >
                        Tutup
                    </Button>
                </div>

                <div className="mt-4 grid gap-5 lg:grid-cols-12">
                    {/* Panel Kiri: Upload & Pratinjau Foto Nota */}
                    <div className="space-y-3 lg:col-span-5">
                        <div className="rounded-xl border border-line bg-surface-low/60 p-4">
                            <label
                                htmlFor={fileInputId}
                                className="mb-1.5 block text-xs font-semibold text-ink"
                            >
                                Foto / PDF Nota Pembelian (JPG, PNG, WEBP, PDF · maks. 8 MB)
                            </label>
                            <input
                                id={fileInputId}
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                disabled={reading || saving}
                                onChange={handleFileChange}
                                className="block w-full cursor-pointer rounded-lg border border-line bg-white px-3 py-2 text-xs text-ink file:mr-3 file:rounded-md file:border-0 file:bg-primary/10 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-primary hover:file:bg-primary/20"
                            />

                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    variant="primary"
                                    size="sm"
                                    disabled={!file || reading || saving}
                                    loading={reading}
                                    loadingText="Membaca foto nota..."
                                    onClick={() => void handleInterpret()}
                                >
                                    <Icon name="search" className="h-3.5 w-3.5" />
                                    <span>Baca Foto Nota</span>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={reading || saving}
                                    onClick={addRow}
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    <span>Tambah Baris Manual</span>
                                </Button>
                            </div>
                        </div>

                        {previewUrl ? (
                            <div className="overflow-hidden rounded-xl border border-line bg-slate-50">
                                <div className="flex items-center justify-between border-b border-line bg-white px-3 py-2 text-xs">
                                    <span className="truncate font-semibold text-ink">
                                        {file?.name ?? 'Pratinjau Nota'}
                                    </span>
                                    <a
                                        href={previewUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="shrink-0 font-semibold text-primary hover:underline"
                                    >
                                        Buka penuh
                                    </a>
                                </div>
                                {isPdf ? (
                                    <iframe
                                        src={previewUrl}
                                        title="Pratinjau PDF nota pembelian"
                                        className="h-[380px] w-full bg-white"
                                    />
                                ) : (
                                    <div className="max-h-[420px] overflow-auto p-2 text-center">
                                        <img
                                            src={previewUrl}
                                            alt="Pratinjau foto nota pembelian"
                                            className="mx-auto max-h-[400px] w-auto rounded-lg object-contain"
                                        />
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="flex h-52 flex-col items-center justify-center rounded-xl border border-dashed border-line bg-surface-low/40 px-4 text-center text-xs text-muted">
                                <Icon name="file" className="mb-2 h-7 w-7 text-muted/70" />
                                <p className="font-medium text-ink">Belum ada foto nota dipilih</p>
                                <p className="mt-1">
                                    Pilih foto nota belanja lalu klik <strong>Baca Foto Nota</strong> untuk ekstraksi otomatis.
                                </p>
                            </div>
                        )}
                    </div>

                    {/* Panel Kanan: Verifikasi Hasil Ekstraksi */}
                    <form onSubmit={handleSave} className="space-y-4 lg:col-span-7" noValidate>
                        {readMessage && (
                            <div
                                role="status"
                                className="rounded-xl border border-success-border bg-success-bg px-3.5 py-2.5 text-xs text-success-text"
                            >
                                {readMessage}
                            </div>
                        )}

                        {readError && (
                            <div
                                role="alert"
                                className="flex items-start gap-2 rounded-xl border border-warning-border bg-warning-bg px-3.5 py-2.5 text-xs text-warning-text"
                            >
                                <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                                <span>{readError}</span>
                            </div>
                        )}

                        {saveError && (
                            <div
                                role="alert"
                                className="flex items-start gap-2 rounded-xl border border-danger-border bg-danger-bg px-3.5 py-2.5 text-xs text-danger-text"
                            >
                                <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                                <span>{saveError}</span>
                            </div>
                        )}

                        <div className="grid gap-3 rounded-xl border border-line bg-white p-3.5 sm:grid-cols-2">
                            <div>
                                <label
                                    htmlFor={dateInputId}
                                    className="mb-1 block text-xs font-semibold text-ink"
                                >
                                    Tanggal Beli Nota{' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                </label>
                                <DateInput
                                    id={dateInputId}
                                    required
                                    max={todayIso}
                                    disabled={saving}
                                    value={receiptDate}
                                    onChange={(iso) => setReceiptDate(iso)}
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor={shopInputId}
                                    className="mb-1 block text-xs font-semibold text-ink"
                                >
                                    Nama Toko / Pasar (opsional)
                                </label>
                                <input
                                    id={shopInputId}
                                    type="text"
                                    disabled={saving}
                                    value={shopName}
                                    onChange={(e) => setShopName(e.target.value)}
                                    placeholder="Mis. Pasar Gadang / Toko Sayur Jaya"
                                    className={`${FORM_INPUT_CLASS} h-[34px] py-1 text-xs`}
                                />
                            </div>
                            {receiptTotal !== null && receiptTotal > 0 && (
                                <p className="text-xs text-muted sm:col-span-2 tabular-nums">
                                    {`Total tertulis di nota: ${formatRupiah(receiptTotal)} · Tanggal: ${formatCompactDate(receiptDate)}`}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 className="text-xs font-bold text-ink">
                                        {`Verifikasi Daftar Harga Beli (${rows.length} baris)`}
                                    </h3>
                                    {unmappedCount > 0 && (
                                        <p className="text-[11px] text-warning-text">
                                            {`${unmappedCount} baris perlu dipilih bahan katalognya sebelum disimpan.`}
                                        </p>
                                    )}
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={saving}
                                    onClick={addRow}
                                >
                                    <Icon name="plus" className="h-3.5 w-3.5" />
                                    <span>Tambah Baris</span>
                                </Button>
                            </div>

                            {rows.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-line bg-surface-low/40 px-4 py-8 text-center text-xs text-muted">
                                    Unggah foto nota lalu tekan <strong>Baca Foto Nota</strong>, atau klik <strong>Tambah Baris</strong> untuk mulai mencatat.
                                </div>
                            ) : (
                                <div className="max-h-[45vh] space-y-2.5 overflow-y-auto pr-1">
                                    {rows.map((row, idx) => {
                                        const selectedCatalog = catalogById.get(row.ingredient_id);
                                        const parsedPrice = parseIndonesianPrice(row.priceText);
                                        return (
                                            <div
                                                key={row.key}
                                                className={`rounded-xl border p-3 text-xs ${
                                                    !row.ingredient_id
                                                        ? 'border-warning-border bg-warning-bg/30'
                                                        : 'border-line bg-white'
                                                }`}
                                            >
                                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                    <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                                        <span className="font-semibold text-muted">{`#${idx + 1}`}</span>
                                                        {row.raw_name && (
                                                            <span className="truncate font-semibold text-ink">
                                                                {`Di nota: "${row.raw_name}"`}
                                                            </span>
                                                        )}
                                                        {row.match_status === 'exact' && (
                                                            <Badge variant="success">Cocok</Badge>
                                                        )}
                                                        {row.match_status === 'fuzzy' && (
                                                            <Badge variant="warning">Perlu cek</Badge>
                                                        )}
                                                        {row.match_status === 'unmatched' && (
                                                            <Badge variant="danger">Pilih bahan</Badge>
                                                        )}
                                                    </div>
                                                    <button
                                                        type="button"
                                                        disabled={saving}
                                                        onClick={() => removeRow(row.key)}
                                                        aria-label={`Hapus baris ${idx + 1}`}
                                                        className="inline-flex min-h-7 items-center gap-1 rounded px-2 py-0.5 text-[11px] font-semibold text-danger-text hover:bg-danger-bg"
                                                    >
                                                        <Icon name="trash" className="h-3.5 w-3.5" />
                                                        <span>Hapus</span>
                                                    </button>
                                                </div>

                                                <div className="grid gap-2.5 sm:grid-cols-12">
                                                    <div className="sm:col-span-6">
                                                        <label className="mb-1 block text-[11px] font-semibold text-ink">
                                                            Bahan Katalog *
                                                        </label>
                                                        <Combobox
                                                            value={row.ingredient_id}
                                                            options={comboboxOptions}
                                                            onValueChange={(val) =>
                                                                updateRow(row.key, {
                                                                    ingredient_id: val,
                                                                    match_status: val ? 'exact' : 'unmatched',
                                                                })
                                                            }
                                                            placeholder="Ketik nama bahan..."
                                                            emptyText="Bahan tidak ditemukan."
                                                            disabled={saving}
                                                            className="py-1.5 text-xs"
                                                        />
                                                    </div>
                                                    <div className="sm:col-span-4">
                                                        <label className="mb-1 block text-[11px] font-semibold text-ink">
                                                            {`Harga Beli / ${selectedCatalog?.unit ?? 'satuan'} (Rp) *`}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            inputMode="decimal"
                                                            disabled={saving}
                                                            placeholder="Contoh: 32000"
                                                            value={row.priceText}
                                                            onChange={(e) =>
                                                                updateRow(row.key, { priceText: e.target.value })
                                                            }
                                                            className={`${FORM_INPUT_CLASS} h-[34px] py-1 text-right text-xs tabular-nums`}
                                                        />
                                                        {parsedPrice.value !== null && (
                                                            <p className="mt-0.5 text-right text-[10px] text-muted tabular-nums">
                                                                {`${formatRupiah(parsedPrice.value)}${selectedCatalog ? ` / ${selectedCatalog.unit}` : ''}`}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <div className="sm:col-span-2">
                                                        <label className="mb-1 block text-[11px] font-semibold text-ink">
                                                            Catatan
                                                        </label>
                                                        <input
                                                            type="text"
                                                            disabled={saving}
                                                            placeholder="Opsional"
                                                            value={row.reason}
                                                            onChange={(e) =>
                                                                updateRow(row.key, { reason: e.target.value })
                                                            }
                                                            className={`${FORM_INPUT_CLASS} h-[34px] py-1 text-xs`}
                                                        />
                                                    </div>
                                                </div>

                                                {(row.bought !== null || row.written !== null) && (
                                                    <p className="mt-1.5 text-[11px] text-muted tabular-nums">
                                                        {`Info nota: ${row.bought !== null ? `Qty ${formatDecimal(row.bought, 3)}` : 'Qty —'}${row.written !== null ? ` · Subtotal ${formatRupiah(row.written)}` : ''}`}
                                                    </p>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-2 border-t border-line pt-3">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={saving || reading}
                                onClick={() => onOpenChange(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={rows.length === 0 || reading}
                                loading={saving}
                                loadingText="Menyimpan..."
                            >
                                <Icon name="check-plain" className="h-4 w-4" />
                                <span>{`Simpan ${rows.length > 0 ? `${rows.length} ` : ''}Harga Beli Harian`}</span>
                            </Button>
                        </div>
                    </form>
                </div>
            </DialogContent>
        </Dialog>
    );
}
