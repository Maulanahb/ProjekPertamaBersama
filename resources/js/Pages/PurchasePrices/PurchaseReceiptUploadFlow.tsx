import { useEffect, useId, useMemo, useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { DateInput, FORM_INPUT_CLASS, RequiredFieldsLegend, RupiahInput } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import { getCsrfToken } from '@/lib/navigation';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { CatalogItem } from '@/Pages/PricePeriods/ImportPreviewPanel';
import {
    extractApiErrorMessage,
    isIsoDate,
    parseIndonesianPrice,
} from '@/Pages/PricePeriods/referenceUtils';

type ReceiptInputMode = 'file' | 'text';
type FlowStep = 'input' | 'review';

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
    priceValue: string;
    bought: number | null;
    written: number | null;
    unitHint: string | null;
    reason: string;
    match_status: 'exact' | 'fuzzy' | 'unmatched' | 'manual';
}

export interface PurchaseReceiptUploadFlowProps {
    catalog: CatalogItem[];
    todayIso: string;
    geminiEnabled?: boolean;
    onSaved: (info: { date: string; ingredientIds: number[]; message: string }) => void;
}

function makeEmptyRow(seq: number): EditableReceiptRow {
    return {
        key: `manual-${seq}-${Date.now()}`,
        raw_name: '',
        ingredient_id: '',
        priceValue: '',
        bought: null,
        written: null,
        unitHint: null,
        reason: '',
        match_status: 'manual',
    };
}

function detectFileKind(file: File | null): 'image' | 'pdf' | 'spreadsheet' | null {
    if (!file) {
        return null;
    }
    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
    if (ext === 'pdf' || file.type === 'application/pdf') {
        return 'pdf';
    }
    if (['xlsx', 'xls', 'csv'].includes(ext)) {
        return 'spreadsheet';
    }
    return 'image';
}

function formatFileSize(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }
    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }
    return `${bytes} B`;
}

export default function PurchaseReceiptUploadFlow({
    catalog,
    todayIso,
    geminiEnabled = false,
    onSaved,
}: PurchaseReceiptUploadFlowProps) {
    const fileInputId = useId();
    const rawTextId = useId();
    const dateInputId = useId();
    const shopInputId = useId();
    const reviewDateId = useId();
    const reviewShopId = useId();
    const tableHeadingId = useId();
    const reviewHeadingRef = useRef<HTMLHeadingElement>(null);
    const rowRefs = useRef<Record<string, HTMLTableRowElement | null>>({});
    const seqRef = useRef(1);

    const [step, setStep] = useState<FlowStep>('input');
    const [mode, setMode] = useState<ReceiptInputMode>('file');
    const [file, setFile] = useState<File | null>(null);
    const [rawText, setRawText] = useState('');
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [reading, setReading] = useState(false);
    const [readMessage, setReadMessage] = useState('');
    const [readError, setReadError] = useState('');
    const [warnings, setWarnings] = useState<string[]>([]);
    const [detectedSourceLabel, setDetectedSourceLabel] = useState('Nota pembelian');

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

    const fileKind = detectFileKind(file);

    useEffect(() => {
        if (!file || fileKind === 'spreadsheet') {
            setPreviewUrl(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setPreviewUrl(url);
        return () => {
            URL.revokeObjectURL(url);
        };
    }, [file, fileKind]);

    const moveToReviewStep = () => {
        setStep('review');
        requestAnimationFrame(() => {
            reviewHeadingRef.current?.focus();
        });
    };

    const resetToInput = () => {
        setStep('input');
        setReadMessage('');
        setReadError('');
        setSaveError('');
        setWarnings([]);
    };

    const fullReset = () => {
        setStep('input');
        setFile(null);
        setRawText('');
        setReadMessage('');
        setReadError('');
        setSaveError('');
        setWarnings([]);
        setReceiptDate(todayIso);
        setShopName('');
        setReceiptTotal(null);
        setRows([]);
        setDetectedSourceLabel('Nota pembelian');
    };

    const handleFileChange = (event: ChangeEvent<HTMLInputElement>) => {
        const picked = event.target.files?.[0] ?? null;
        setFile(picked);
        setReadMessage('');
        setReadError('');
        setSaveError('');
    };

    const hasInputContent = mode === 'file' ? Boolean(file) : Boolean(rawText.trim());
    const isDateValid = Boolean(receiptDate) && isIsoDate(receiptDate) && receiptDate <= todayIso;
    const canSubmitRead = hasInputContent && isDateValid && !reading;

    const handleInterpret = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!canSubmitRead) {
            return;
        }
        setReading(true);
        setReadError('');
        setReadMessage('');
        setSaveError('');
        setWarnings([]);

        try {
            const formData = new FormData();
            formData.append('source_type', mode);
            if (mode === 'file' && file) {
                formData.append('document', file);
            } else {
                formData.append('raw_text', rawText.trim());
            }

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
                        'Nota belum terbaca otomatis. Anda dapat memeriksa pratinjau di kiri dan melengkapi baris harga secara manual.',
                    ),
                );
                setDetectedSourceLabel(
                    mode === 'text'
                        ? 'Teks WA nota pembelian'
                        : fileKind === 'spreadsheet'
                          ? 'Spreadsheet nota pembelian'
                          : 'Foto / PDF nota pembelian',
                );
                setRows((prev) => (prev.length > 0 ? prev : [makeEmptyRow(++seqRef.current)]));
                moveToReviewStep();
                return;
            }

            if (typeof payload.date === 'string' && isIsoDate(payload.date) && payload.date <= todayIso) {
                setReceiptDate(payload.date);
            }
            if (typeof payload.shop === 'string' && payload.shop.trim() !== '') {
                setShopName(payload.shop.trim());
            }
            setReceiptTotal(typeof payload.total === 'number' ? payload.total : null);
            setWarnings(Array.isArray(payload.warnings) ? payload.warnings.map(String) : []);

            const sourceType = typeof payload.source_type === 'string' ? payload.source_type : mode;
            if (sourceType === 'text') {
                setDetectedSourceLabel('Teks WA nota pembelian');
            } else if (sourceType === 'excel' || sourceType === 'csv') {
                setDetectedSourceLabel('Spreadsheet nota pembelian');
            } else {
                setDetectedSourceLabel('Foto / PDF nota pembelian');
            }

            const parsedItems = payload.items as InterpretedReceiptRow[];
            if (parsedItems.length === 0) {
                setReadError('Tidak ada baris barang yang terdeteksi dari nota. Silakan tambahkan baris secara manual.');
                setRows([makeEmptyRow(++seqRef.current)]);
                moveToReviewStep();
                return;
            }

            const mappedRows: EditableReceiptRow[] = parsedItems.map((item) => ({
                key: `ocr-${++seqRef.current}-${Date.now()}`,
                raw_name: item.raw_name,
                ingredient_id: item.ingredient_id ? String(item.ingredient_id) : '',
                priceValue:
                    item.unit_price !== null && item.unit_price > 0
                        ? String(Math.round(item.unit_price * 100) / 100)
                        : '',
                bought: item.bought,
                written: item.written,
                unitHint: item.unit,
                reason:
                    item.bought !== null && item.bought > 0
                        ? `Qty ${formatDecimal(item.bought, 3)}${item.unit ? ` ${item.unit}` : ''}`
                        : '',
                match_status: item.match_status,
            }));

            setRows(mappedRows);
            const matchedCount = mappedRows.filter((r) => r.ingredient_id !== '').length;
            setReadMessage(
                `Berhasil membaca ${mappedRows.length} baris dari nota (${matchedCount} cocok otomatis). Periksa tabel di kanan lalu simpan.`,
            );
            moveToReviewStep();
        } catch {
            setReadError(
                'Koneksi ke server terputus saat membaca nota. Anda tetap dapat mengisi baris harga secara manual.',
            );
            setRows((prev) => (prev.length > 0 ? prev : [makeEmptyRow(++seqRef.current)]));
            moveToReviewStep();
        } finally {
            setReading(false);
        }
    };

    const startManualEntry = () => {
        setReadError('');
        setReadMessage('');
        setSaveError('');
        setWarnings([]);
        setDetectedSourceLabel('Nota pembelian manual');
        setRows((prev) => (prev.length > 0 ? prev : [makeEmptyRow(++seqRef.current)]));
        moveToReviewStep();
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

    const rowIssues = useMemo(
        () =>
            rows.map((row) => {
                const parsed = parseIndonesianPrice(row.priceValue);
                const missingItem = !row.ingredient_id;
                const invalidPrice = Boolean(parsed.error || parsed.value === null);
                return {
                    key: row.key,
                    missingItem,
                    invalidPrice,
                    hasIssue: missingItem || invalidPrice,
                };
            }),
        [rows],
    );

    const problemRows = useMemo(() => rowIssues.filter((item) => item.hasIssue), [rowIssues]);

    const scrollToFirstProblem = () => {
        const first = problemRows[0];
        if (!first) {
            return;
        }
        const tr = rowRefs.current[first.key];
        if (!tr) {
            return;
        }
        tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
        const focusable = tr.querySelector<HTMLElement>('input:not([type="hidden"]), button');
        focusable?.focus({ preventScroll: true });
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
                scrollToFirstProblem();
                return;
            }
            const parsed = parseIndonesianPrice(row.priceValue);
            if (parsed.error || parsed.value === null) {
                setSaveError(`Baris ${idx + 1}: ${parsed.error || 'isi harga satuan lebih dari nol.'}`);
                scrollToFirstProblem();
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
                    source_label: detectedSourceLabel,
                    items: prepared,
                }),
            });

            const payload = await response.json().catch(() => null);
            if (!response.ok) {
                setSaveError(
                    extractApiErrorMessage(
                        payload,
                        'Gagal menyimpan harga beli dari nota. Periksa kembali isian Anda.',
                    ),
                );
                return;
            }

            const savedDate = receiptDate;
            const message =
                typeof payload?.message === 'string'
                    ? payload.message
                    : `${prepared.length} harga beli dari nota berhasil disimpan.`;
            const savedIds = Array.isArray(payload?.ingredient_ids)
                ? payload.ingredient_ids.map(Number)
                : prepared.map((p) => p.ingredient_id);

            fullReset();
            onSaved({
                date: savedDate,
                ingredientIds: savedIds,
                message,
            });
        } catch {
            setSaveError('Koneksi terputus saat menyimpan harga beli. Coba lagi.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="space-y-5">
            {/* Stepper 2 Langkah Persis Gaya Upload PO */}
            <nav aria-label="Tahapan upload dan baca nota pembelian" className="rounded-card border border-line bg-white px-4 py-3 shadow-card">
                <ol className="flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                        <li
                            aria-current={step === 'input' ? 'step' : undefined}
                            className={`inline-flex items-center gap-2 ${
                                step === 'input' ? 'font-semibold text-primary' : 'font-medium text-ink'
                            }`}
                        >
                            <span
                                className={`inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${
                                    step === 'input'
                                        ? 'bg-primary text-white'
                                        : 'bg-success-bg text-success-text'
                                }`}
                            >
                                1
                            </span>
                            <span>Pilih Sumber &amp; Isi Info Nota</span>
                        </li>
                        <li
                            aria-current={step === 'review' ? 'step' : undefined}
                            className={`inline-flex items-center gap-2 ${
                                step === 'review' ? 'font-semibold text-primary' : 'text-muted'
                            }`}
                        >
                            <span
                                className={`inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold ${
                                    step === 'review'
                                        ? 'bg-primary text-white'
                                        : 'border border-line bg-surface-low text-muted'
                                }`}
                            >
                                2
                            </span>
                            <span>Periksa Tabel &amp; Simpan Harga Beli</span>
                        </li>
                    </div>
                    <Badge variant={geminiEnabled ? 'success' : 'info'}>
                        <Icon name="activity" className="h-3.5 w-3.5" />
                        <span>{geminiEnabled ? 'AI Pembaca Nota Aktif' : 'Mode Parser Lokal'}</span>
                    </Badge>
                </ol>
            </nav>

            {step === 'input' ? (
                <div className="space-y-5">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-5">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                            <span className="grid size-7 place-items-center rounded-full bg-primary text-sm font-bold text-white">
                                1
                            </span>
                            <span>Pilih cara masukkan nota pembelian</span>
                        </h2>
                        <div className="flex items-center gap-2.5 rounded-lg bg-blue-50 px-3 py-2 text-blue-950 ring-1 ring-inset ring-blue-200">
                            <Icon name="calendar" className="size-4 shrink-0 text-primary" />
                            <span className="text-xs text-blue-900">Hari ini</span>
                            <time dateTime={todayIso} className="border-l border-blue-200 pl-2.5 text-xs font-bold tabular-nums sm:text-sm">
                                {formatCompactDate(todayIso)}
                            </time>
                        </div>
                    </div>

                    {/* 2 Kartu Pilihan Sumber Persis Upload PO */}
                    <div className="grid gap-3 sm:grid-cols-2">
                        {[
                            {
                                key: 'file' as ReceiptInputMode,
                                label: 'Unggah Berkas Nota',
                                sub: 'Foto (JPG/PNG/WEBP) · PDF · Excel (.xlsx) · CSV',
                                icon: 'inbox',
                            },
                            {
                                key: 'text' as ReceiptInputMode,
                                label: 'Tempel Teks WA',
                                sub: 'Salin & tempel catatan belanja atau harga pasar dari WhatsApp',
                                icon: 'file',
                            },
                        ].map((item) => {
                            const isSelected = mode === item.key;
                            return (
                                <button
                                    key={item.key}
                                    type="button"
                                    aria-pressed={isSelected}
                                    onClick={() => {
                                        setMode(item.key);
                                        setReadError('');
                                    }}
                                    className={`min-h-14 cursor-pointer rounded-card border p-4 text-left shadow-card transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 ${
                                        isSelected
                                            ? 'border-primary/50 bg-primary-soft/45 ring-2 ring-primary/10'
                                            : 'border-line bg-white hover:border-outline'
                                    }`}
                                >
                                    <div className="flex items-center gap-2.5">
                                        <span
                                            className={`inline-flex h-8 w-8 items-center justify-center rounded-lg ${
                                                isSelected ? 'bg-primary text-white' : 'bg-surface-low text-muted'
                                            }`}
                                        >
                                            <Icon name={item.icon} className="h-4 w-4" />
                                        </span>
                                        <span className="text-sm font-semibold text-ink">{item.label}</span>
                                    </div>
                                    <p className="mt-1.5 pl-[42px] text-xs text-muted">{item.sub}</p>
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm font-semibold text-ink">
                            2. Isi Informasi Nota &amp; Sumber Data
                        </p>
                        <RequiredFieldsLegend />
                    </div>

                    <form
                        onSubmit={handleInterpret}
                        className="space-y-4 rounded-card border border-line bg-white p-5 shadow-card sm:p-6"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor={dateInputId} className="mb-1 block text-sm font-semibold text-ink">
                                    Tanggal Beli Nota{' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
                                </label>
                                <DateInput
                                    id={dateInputId}
                                    required
                                    max={todayIso}
                                    disabled={reading}
                                    value={receiptDate}
                                    onChange={(iso) => setReceiptDate(iso)}
                                    className="w-full rounded-lg border border-outline px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label htmlFor={shopInputId} className="mb-1 block text-sm font-semibold text-ink">
                                    Nama Toko / Pasar (opsional)
                                </label>
                                <input
                                    id={shopInputId}
                                    type="text"
                                    disabled={reading}
                                    value={shopName}
                                    onChange={(e) => setShopName(e.target.value)}
                                    placeholder="Mis. Pasar Gadang / Toko Sayur Jaya"
                                    className={`${FORM_INPUT_CLASS} rounded-lg py-2 text-sm`}
                                />
                            </div>
                        </div>

                        {mode === 'file' ? (
                            <div>
                                <span id="nota-file-label" className="mb-1.5 block text-sm font-semibold text-ink">
                                    Unggah Berkas Nota (.jpg, .png, .webp, .pdf, .xlsx, .csv · maks. 8 MB){' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
                                </span>
                                <div className="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-outline bg-slate-50 px-4 py-4 focus-within:ring-2 focus-within:ring-primary">
                                    <input
                                        id={fileInputId}
                                        type="file"
                                        required
                                        aria-required="true"
                                        aria-labelledby="nota-file-label nota-file-trigger"
                                        disabled={reading}
                                        accept=".jpg,.jpeg,.png,.webp,.pdf,.xlsx,.xls,.csv"
                                        onChange={handleFileChange}
                                        className="peer sr-only"
                                    />
                                    <label
                                        id="nota-file-trigger"
                                        htmlFor={fileInputId}
                                        className="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-100 peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                                    >
                                        <Icon name="inbox" className="h-3.5 w-3.5" />
                                        <span>Pilih Berkas Nota</span>
                                    </label>
                                    <span role="status" className="min-w-0 break-all text-xs text-muted">
                                        {file
                                            ? `${file.name} (${formatFileSize(file.size)})`
                                            : 'Belum ada berkas dipilih'}
                                    </span>
                                    {file && (
                                        <button
                                            type="button"
                                            disabled={reading}
                                            onClick={() => setFile(null)}
                                            className="ml-auto text-xs font-semibold text-danger-text hover:underline"
                                        >
                                            Hapus file
                                        </button>
                                    )}
                                </div>
                            </div>
                        ) : (
                            <div>
                                <label htmlFor={rawTextId} className="mb-1.5 block text-sm font-semibold text-ink">
                                    Tempel Daftar Belanja / Harga Beli dari WhatsApp{' '}
                                    <span aria-hidden="true" className="text-danger-text">*</span>
                                    <span className="sr-only"> (wajib diisi)</span>
                                </label>
                                <textarea
                                    id={rawTextId}
                                    rows={6}
                                    required
                                    disabled={reading}
                                    value={rawText}
                                    onChange={(e) => setRawText(e.target.value)}
                                    placeholder={
                                        'Toko: Pasar Gadang\n- Ayam Dada 10 kg @ 36.000\n- Bawang Merah Rp 35.000/kg\n- Telur Ayam 28.000'
                                    }
                                    className="w-full rounded-lg border border-outline p-3 font-mono text-xs placeholder:text-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary"
                                />
                            </div>
                        )}

                        <div className="space-y-2 border-t border-line pt-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                {!canSubmitRead ? (
                                    <p role="status" className="text-xs font-medium text-amber-800">
                                        {!hasInputContent
                                            ? mode === 'file'
                                                ? 'Pilih berkas nota (Foto, PDF, Excel, atau CSV) terlebih dahulu.'
                                                : 'Tempel daftar belanja atau harga beli dari WhatsApp terlebih dahulu.'
                                            : 'Isi Tanggal Beli Nota yang valid (maksimal hari ini).'}
                                    </p>
                                ) : (
                                    <p className="text-xs text-muted">
                                        Setelah dibaca, Anda akan memeriksa pencocokan katalog dan harga beli sebelum disimpan.
                                    </p>
                                )}
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={reading}
                                        onClick={startManualEntry}
                                    >
                                        <Icon name="plus" className="h-4 w-4" />
                                        <span>Isi Baris Manual</span>
                                    </Button>
                                    <Button
                                        type="submit"
                                        variant="primary"
                                        disabled={!canSubmitRead}
                                        loading={reading}
                                        loadingText="Membaca nota..."
                                    >
                                        <Icon name="search" className="h-4 w-4" />
                                        <span>Baca &amp; Periksa Nota</span>
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            ) : (
                /* Langkah 2: Layar Verifikasi Split 2 Kolom Persis Review PO */
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-white px-5 py-3.5 shadow-card">
                        <div>
                            <h2
                                ref={reviewHeadingRef}
                                tabIndex={-1}
                                className="text-base font-bold text-ink focus:outline-none"
                            >
                                Verifikasi Hasil Pembacaan Nota Pembelian
                            </h2>
                            <p className="text-xs text-muted">
                                Cocokkan nama barang dengan katalog dan pastikan harga satuan per unit sesuai sebelum disimpan.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={saving}
                            onClick={resetToInput}
                        >
                            <span>Ganti Berkas / Input Ulang</span>
                        </Button>
                    </div>

                    {readMessage && (
                        <div
                            role="status"
                            className="rounded-xl border border-success-border bg-success-bg px-4 py-2.5 text-xs text-success-text"
                        >
                            {readMessage}
                        </div>
                    )}

                    {readError && (
                        <div
                            role="alert"
                            className="flex items-start gap-2 rounded-xl border border-warning-border bg-warning-bg px-4 py-2.5 text-xs text-warning-text"
                        >
                            <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>{readError}</span>
                        </div>
                    )}

                    {warnings.length > 0 && (
                        <div
                            role="status"
                            className="rounded-xl border border-warning-border bg-warning-bg/70 px-4 py-2.5 text-xs text-warning-text"
                        >
                            <p className="font-semibold">Catatan pembacaan berkas:</p>
                            <ul className="mt-1 list-disc space-y-0.5 pl-4">
                                {warnings.slice(0, 5).map((warn, idx) => (
                                    <li key={idx}>{warn}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {saveError && (
                        <div
                            role="alert"
                            className="flex items-start gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-2.5 text-xs text-danger-text"
                        >
                            <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>{saveError}</span>
                        </div>
                    )}

                    {problemRows.length > 0 && (
                        <div
                            role="status"
                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950"
                        >
                            <div className="flex items-start gap-2">
                                <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
                                <span>
                                    {`Ada ${problemRows.length} baris yang perlu disesuaikan (bahan katalog belum dipilih atau harga beli belum diisi).`}
                                </span>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={scrollToFirstProblem}
                            >
                                <span>Loncat ke Baris Bermasalah</span>
                            </Button>
                        </div>
                    )}

                    <div className="grid gap-5 lg:grid-cols-12">
                        {/* Kiri: Pratinjau Dokumen / Teks Asli */}
                        <div className="lg:col-span-4">
                            <div className="rounded-card border border-line bg-white shadow-card lg:sticky lg:top-4">
                                <div className="flex items-center justify-between gap-2 border-b border-line px-4 py-3">
                                    <span className="truncate text-xs font-bold text-ink">
                                        {mode === 'text'
                                            ? 'Teks Asli WhatsApp'
                                            : file?.name || 'Dokumen Nota Asli'}
                                    </span>
                                    {previewUrl && (
                                        <a
                                            href={previewUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="shrink-0 text-xs font-semibold text-primary hover:underline"
                                        >
                                            Buka Dokumen Asli
                                        </a>
                                    )}
                                </div>

                                {mode === 'text' ? (
                                    <pre className="max-h-[62vh] overflow-auto whitespace-pre-wrap break-words bg-slate-50 p-4 font-mono text-xs text-ink">
                                        {rawText.trim() || 'Mode pengisian manual (tanpa teks WA).'}
                                    </pre>
                                ) : previewUrl && fileKind === 'pdf' ? (
                                    <iframe
                                        src={previewUrl}
                                        title="Pratinjau PDF nota pembelian"
                                        className="h-[62vh] w-full bg-white"
                                    />
                                ) : previewUrl && fileKind === 'image' ? (
                                    <div className="max-h-[62vh] overflow-auto bg-slate-50 p-3 text-center">
                                        <img
                                            src={previewUrl}
                                            alt="Pratinjau foto nota pembelian"
                                            className="mx-auto max-h-[58vh] w-auto rounded-lg object-contain"
                                        />
                                    </div>
                                ) : file && fileKind === 'spreadsheet' ? (
                                    <div className="space-y-2 p-5 text-xs text-muted">
                                        <div className="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-primary-soft text-primary">
                                            <Icon name="file" className="h-5 w-5" />
                                        </div>
                                        <p className="font-semibold text-ink">{file.name}</p>
                                        <p>{`Berkas spreadsheet (${formatFileSize(file.size)}) telah dibaca ke tabel verifikasi di samping.`}</p>
                                    </div>
                                ) : (
                                    <div className="p-5 text-xs text-muted">
                                        Mode pengisian manual tanpa berkas nota.
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Kanan: Form & Tabel Verifikasi Persis Review PO */}
                        <form onSubmit={handleSave} className="space-y-4 lg:col-span-8" noValidate>
                            <div className="grid gap-3 rounded-card border border-line bg-white p-4 shadow-card sm:grid-cols-2">
                                <div>
                                    <label htmlFor={reviewDateId} className="mb-1 block text-xs font-semibold text-ink">
                                        Tanggal Beli Nota <span aria-hidden="true" className="text-danger-text">*</span>
                                    </label>
                                    <DateInput
                                        id={reviewDateId}
                                        required
                                        max={todayIso}
                                        disabled={saving}
                                        value={receiptDate}
                                        onChange={(iso) => setReceiptDate(iso)}
                                    />
                                </div>
                                <div>
                                    <label htmlFor={reviewShopId} className="mb-1 block text-xs font-semibold text-ink">
                                        Nama Toko / Pasar (opsional)
                                    </label>
                                    <input
                                        id={reviewShopId}
                                        type="text"
                                        disabled={saving}
                                        value={shopName}
                                        onChange={(e) => setShopName(e.target.value)}
                                        placeholder="Mis. Pasar Gadang / Toko Sayur Jaya"
                                        className={`${FORM_INPUT_CLASS} h-[38px] rounded-lg py-1.5 text-xs`}
                                    />
                                </div>
                                {receiptTotal !== null && receiptTotal > 0 && (
                                    <p className="text-xs text-muted sm:col-span-2 tabular-nums">
                                        {`Total tertulis di nota: ${formatRupiah(receiptTotal)} · Tanggal: ${formatCompactDate(receiptDate)}`}
                                    </p>
                                )}
                            </div>

                            <div className="rounded-card border border-line bg-white shadow-card">
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
                                    <div>
                                        <h3 id={tableHeadingId} className="text-sm font-bold text-ink">
                                            {`Hasil Ekstraksi & Pencocokan Katalog (${rows.length} baris)`}
                                        </h3>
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

                                <div
                                    role="region"
                                    tabIndex={0}
                                    aria-labelledby={tableHeadingId}
                                    className="max-h-[60vh] overflow-x-auto"
                                >
                                    <table className="w-full min-w-[740px] text-left text-xs text-ink">
                                        <thead className="sticky top-0 z-10 border-b border-line bg-canvas text-[11px] font-semibold uppercase tracking-wide text-muted">
                                            <tr>
                                                <th scope="col" className="w-10 px-3 py-2.5">#</th>
                                                <th scope="col" className="px-3 py-2.5">Nama di Nota &amp; Status</th>
                                                <th scope="col" className="min-w-[230px] px-3 py-2.5">Bahan Katalog *</th>
                                                <th scope="col" className="w-44 px-3 py-2.5 text-right">Harga Beli (Rp) *</th>
                                                <th scope="col" className="w-36 px-3 py-2.5">Catatan</th>
                                                <th scope="col" className="w-16 px-3 py-2.5 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line">
                                            {rows.length === 0 ? (
                                                <tr>
                                                    <td colSpan={6} className="px-4 py-8 text-center text-muted">
                                                        Belum ada baris. Klik <strong>Tambah Baris</strong> untuk mencatat harga beli.
                                                    </td>
                                                </tr>
                                            ) : (
                                                rows.map((row, idx) => {
                                                    const issue = rowIssues[idx];
                                                    const selectedCatalog = catalogById.get(row.ingredient_id);
                                                    const parsedPrice = parseIndonesianPrice(row.priceValue);
                                                    return (
                                                        <tr
                                                            key={row.key}
                                                            ref={(el) => {
                                                                rowRefs.current[row.key] = el;
                                                            }}
                                                            className={issue?.hasIssue ? 'bg-amber-50/60' : undefined}
                                                        >
                                                            <td className="px-3 py-2.5 align-top font-semibold text-muted tabular-nums">
                                                                {idx + 1}
                                                            </td>
                                                            <td className="max-w-[200px] px-3 py-2.5 align-top">
                                                                <p className="break-words font-semibold text-ink">
                                                                    {row.raw_name || 'Input manual'}
                                                                </p>
                                                                <div className="mt-1 flex flex-wrap items-center gap-1">
                                                                    {row.ingredient_id ? (
                                                                        row.match_status === 'fuzzy' ? (
                                                                            <Badge variant="warning">Perlu Cek</Badge>
                                                                        ) : (
                                                                            <Badge variant="success">Cocok</Badge>
                                                                        )
                                                                    ) : (
                                                                        <Badge variant="danger">Sesuaikan Nama Bahan</Badge>
                                                                    )}
                                                                </div>
                                                                {(row.bought !== null || row.written !== null) && (
                                                                    <p className="mt-1 text-[11px] text-muted tabular-nums">
                                                                        {`${row.bought !== null ? `Qty ${formatDecimal(row.bought, 3)}${row.unitHint ? ` ${row.unitHint}` : ''}` : ''}${row.bought !== null && row.written !== null ? ' · ' : ''}${row.written !== null ? `Sub ${formatRupiah(row.written)}` : ''}`}
                                                                    </p>
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-2.5 align-top">
                                                                <Combobox
                                                                    aria-label={`Bahan katalog baris ${idx + 1}`}
                                                                    value={row.ingredient_id}
                                                                    options={comboboxOptions}
                                                                    clearable
                                                                    onValueChange={(val) =>
                                                                        updateRow(row.key, {
                                                                            ingredient_id: val,
                                                                            match_status: val ? 'exact' : 'unmatched',
                                                                        })
                                                                    }
                                                                    placeholder="Cari & pilih bahan..."
                                                                    emptyText="Bahan tidak ditemukan."
                                                                    disabled={saving}
                                                                    className="h-9 rounded-lg py-1 text-xs"
                                                                />
                                                            </td>
                                                            <td className="px-3 py-2.5 align-top text-right">
                                                                <RupiahInput
                                                                    aria-label={`Harga beli baris ${idx + 1}`}
                                                                    allowDecimal
                                                                    disabled={saving}
                                                                    placeholder="Contoh: 35.000"
                                                                    value={row.priceValue}
                                                                    onValueChange={(raw) =>
                                                                        updateRow(row.key, { priceValue: raw })
                                                                    }
                                                                    className={`h-9 rounded-lg px-2.5 py-1 text-right text-xs ${
                                                                        issue?.invalidPrice
                                                                            ? 'border-amber-400 bg-white'
                                                                            : ''
                                                                    }`}
                                                                />
                                                                <p className="mt-1 text-right text-[10px] text-muted tabular-nums">
                                                                    {parsedPrice.value !== null
                                                                        ? `${formatRupiah(parsedPrice.value)}${selectedCatalog ? ` / ${selectedCatalog.unit}` : ''}`
                                                                        : selectedCatalog
                                                                          ? `per ${selectedCatalog.unit}`
                                                                          : 'Isi harga satuan'}
                                                                </p>
                                                            </td>
                                                            <td className="px-3 py-2.5 align-top">
                                                                <input
                                                                    type="text"
                                                                    aria-label={`Catatan baris ${idx + 1}`}
                                                                    disabled={saving}
                                                                    placeholder="Opsional"
                                                                    value={row.reason}
                                                                    onChange={(e) =>
                                                                        updateRow(row.key, { reason: e.target.value })
                                                                    }
                                                                    className={`${FORM_INPUT_CLASS} h-9 rounded-lg px-2.5 py-1 text-xs`}
                                                                />
                                                            </td>
                                                            <td className="px-3 py-2.5 align-top text-right">
                                                                <button
                                                                    type="button"
                                                                    disabled={saving}
                                                                    onClick={() => removeRow(row.key)}
                                                                    aria-label={`Hapus baris ${idx + 1}`}
                                                                    className="inline-flex min-h-8 items-center justify-center rounded-lg px-2 py-1 text-danger-text hover:bg-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                                >
                                                                    <Icon name="trash" className="h-3.5 w-3.5" />
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    );
                                                })
                                            )}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3">
                                    <p className="text-xs text-muted">
                                        {problemRows.length > 0
                                            ? `${problemRows.length} baris perlu dilengkapi sebelum disimpan.`
                                            : `Siap menyimpan ${rows.length} harga beli ke Harga Beli Harian & analitik margin.`}
                                    </p>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={saving}
                                            onClick={resetToInput}
                                        >
                                            Kembali
                                        </Button>
                                        <Button
                                            type="submit"
                                            variant="primary"
                                            disabled={rows.length === 0}
                                            loading={saving}
                                            loadingText="Menyimpan..."
                                        >
                                            <Icon name="check-plain" className="h-4 w-4" />
                                            <span>{`Simpan ${rows.length > 0 ? `${rows.length} ` : ''}Harga Beli Harian`}</span>
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
