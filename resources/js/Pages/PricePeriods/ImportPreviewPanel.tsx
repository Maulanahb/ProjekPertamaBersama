import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { ChangeEvent, KeyboardEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { getCsrfToken } from '@/lib/navigation';
import { formatRupiah } from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';

export type CatalogItem = {
    id: number;
    name: string;
    unit: string;
    selling_price?: string | null;
};

type ImportPreviewApiRow = {
    row: number;
    name: string;
    unit: string;
    price: number | null;
    ingredient_id: number | null;
    issues: string[];
};

type ImportPreviewApiResponse = {
    sheets: string[];
    sheet: number;
    rows: ImportPreviewApiRow[];
};

type EditablePreviewRow = {
    uid: string;
    row: number;
    name: string;
    unit: string;
    priceText: string;
    ingredientId: number | null;
    originalIssues: string[];
};

type PreviewContext = {
    customer_id: string;
    starts_on: string;
    ends_on: string;
    fileKey: string;
};

type RowFilter = 'all' | 'ready' | 'issues' | 'duplicates' | 'missing_sku' | 'unit_mismatch';

export type ApplyPreviewPayload = {
    customerId: string;
    startsOn: string;
    endsOn: string;
    entries: Array<{ ingredient_id: number; price: string }>;
    replaceUnlisted: boolean;
};

export type ApplyPreviewResult = {
    ok: boolean;
    message: string;
};

export interface ImportPreviewPanelProps {
    catalog: CatalogItem[];
    customerId: string;
    customerName: string;
    startsOn: string;
    endsOn: string;
    onApply: (payload: ApplyPreviewPayload) => ApplyPreviewResult;
}

const PREVIEW_ENDPOINT = '/admin/price-periods/import-preview';
const PREVIEW_PAGE_SIZE = 25;
const SKU_PICKER_LIMIT = 50;
const MAX_PRICE = 999999999999;
const LEGACY_XLS_MESSAGE =
    'Format .xls (Excel lama) belum didukung. Simpan ulang berkas sebagai .xlsx atau .csv di Microsoft Excel / LibreOffice, lalu unggah kembali.';

const FILE_FINGERPRINT_PATTERN = /^fp:[0-9a-f]{16}:\d+:-?\d+$/;
const LEGACY_FILE_KEY_PATTERN = /^(.*):(\d+):(-?\d+)$/;

function normalizeText(value: string): string {
    return value.trim().toLowerCase().replace(/\s+/g, ' ');
}

function hashFileFingerprint(input: string): string {
    let fnv = 0x811c9dc5;
    let djb = 5381;
    for (let i = 0; i < input.length; i += 1) {
        const code = input.charCodeAt(i);
        fnv = Math.imul(fnv ^ code, 0x01000193);
        djb = Math.imul(djb, 33) ^ code;
    }
    return `${(fnv >>> 0).toString(16).padStart(8, '0')}${(djb >>> 0).toString(16).padStart(8, '0')}`;
}

// Sidik jari deterministik agar nama berkas mentah tidak tertulis ke sessionStorage.
function buildFileKey(name: string, size: number | string, lastModified: number | string): string {
    const hashHex = hashFileFingerprint(`${name}\0${size}\0${lastModified}`);
    return `fp:${hashHex}:${size}:${lastModified}`;
}

function getFileKey(file: File): string {
    return buildFileKey(file.name, file.size, file.lastModified);
}

function normalizeSavedPreviewContext(value: unknown): PreviewContext | null {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return null;
    }

    const candidate = value as Record<string, unknown>;
    if (
        typeof candidate.customer_id !== 'string' ||
        typeof candidate.starts_on !== 'string' ||
        typeof candidate.ends_on !== 'string' ||
        typeof candidate.fileKey !== 'string'
    ) {
        return null;
    }

    const rawFileKey = candidate.fileKey;
    let fileKey = rawFileKey;
    if (rawFileKey && !FILE_FINGERPRINT_PATTERN.test(rawFileKey)) {
        const legacyMatch = LEGACY_FILE_KEY_PATTERN.exec(rawFileKey);
        fileKey = legacyMatch
            ? buildFileKey(legacyMatch[1], legacyMatch[2], legacyMatch[3])
            : `fp:${hashFileFingerprint(rawFileKey)}:0:0`;
    }

    return {
        customer_id: candidate.customer_id,
        starts_on: candidate.starts_on,
        ends_on: candidate.ends_on,
        fileKey,
    };
}

function isSupportedFile(file: File): boolean {
    const lower = file.name.toLowerCase();
    return lower.endsWith('.xlsx') || lower.endsWith('.csv');
}

function isLegacyXlsFile(file: File): boolean {
    return file.name.toLowerCase().endsWith('.xls');
}

function isIsoDate(value: string): boolean {
    return /^\d{4}-\d{2}-\d{2}$/.test(value);
}

function parsePriceInput(raw: string): { normalized: string | null; error: string | null } {
    const trimmed = raw.trim();
    if (!trimmed) {
        return { normalized: null, error: 'Harga kosong — isi nominal > Rp0 atau hapus baris.' };
    }

    let candidate = trimmed;
    if (/^\d+,\d{1,2}$/.test(candidate)) {
        candidate = candidate.replace(',', '.');
    }

    if (!/^\d+(?:\.\d{1,2})?$/.test(candidate)) {
        return {
            normalized: null,
            error: 'Gunakan angka polos tanpa pemisah ribuan, maks. 2 desimal.',
        };
    }

    const numeric = Number(candidate);
    if (!Number.isFinite(numeric) || numeric > MAX_PRICE) {
        return { normalized: null, error: 'Harga melebihi batas maksimum (999.999.999.999).' };
    }
    if (numeric === 0) {
        return {
            normalized: null,
            error: 'Harga Rp0 ditahan saat impor — koreksi nominal > Rp0 atau hapus baris (kebijakan Rp0 menunggu keputusan mitra).',
        };
    }
    if (numeric < 0) {
        return { normalized: null, error: 'Harga harus lebih dari 0.' };
    }

    return { normalized: String(numeric), error: null };
}

function extractApiError(status: number, body: unknown): string {
    if (status === 419) {
        return 'Sesi halaman berakhir. Muat ulang halaman lalu coba kembali.';
    }
    if (status === 403) {
        return 'Anda tidak memiliki akses untuk mempratinjau impor harga.';
    }
    if (status === 413) {
        return 'Ukuran berkas melebihi batas unggahan server.';
    }

    if (body && typeof body === 'object') {
        const record = body as { message?: unknown; errors?: unknown };
        if (record.errors && typeof record.errors === 'object') {
            const messages = Object.values(record.errors)
                .flatMap((val) => (Array.isArray(val) ? val : [val]))
                .map((val) => String(val).trim())
                .filter(Boolean);
            if (messages.length > 0) {
                return messages.join(' ');
            }
        }
        if (typeof record.message === 'string' && record.message.trim()) {
            return record.message.trim();
        }
    }

    return 'Gagal membaca pratinjau berkas. Periksa format .xlsx/.csv lalu coba kembali.';
}

function parsePreviewResponse(body: unknown): ImportPreviewApiResponse | null {
    if (!body || typeof body !== 'object') {
        return null;
    }

    const data = body as Record<string, unknown>;
    if (!Array.isArray(data.sheets) || !Array.isArray(data.rows) || typeof data.sheet !== 'number') {
        return null;
    }

    const sheets = data.sheets.map((s) => String(s));
    const rows: ImportPreviewApiRow[] = data.rows.map((entry, idx) => {
        const item = entry && typeof entry === 'object' ? (entry as Record<string, unknown>) : {};
        return {
            row: typeof item.row === 'number' && Number.isFinite(item.row) ? item.row : idx + 1,
            name: typeof item.name === 'string' ? item.name : '',
            unit: typeof item.unit === 'string' ? item.unit : '',
            price: typeof item.price === 'number' && Number.isFinite(item.price) ? item.price : null,
            ingredient_id:
                typeof item.ingredient_id === 'number' && Number.isFinite(item.ingredient_id)
                    ? item.ingredient_id
                    : null,
            issues: Array.isArray(item.issues) ? item.issues.map((iss) => String(iss)) : [],
        };
    });

    return { sheets, sheet: data.sheet, rows };
}

type EvaluatedRow = EditablePreviewRow & {
    sku: CatalogItem | null;
    normalizedPrice: string | null;
    priceError: string | null;
    unitError: string | null;
    skuError: string | null;
    duplicateRows: number[];
    blockingIssues: string[];
};

export default function ImportPreviewPanel({
    catalog,
    customerId,
    customerName,
    startsOn,
    endsOn,
    onApply,
}: ImportPreviewPanelProps) {
    const fileInputId = useId();
    const sheetSelectId = useId();
    const searchInputId = useId();
    const unitDatalistId = useId();
    const tableHeadingId = useId();
    const skuSearchId = useId();
    const fileInputRef = useRef<HTMLInputElement>(null);
    const abortRef = useRef<AbortController | null>(null);
    const requestIdRef = useRef(0);
    const prevCustomerIdRef = useRef(customerId);
    const hasPreviewRef = useRef(false);
    const loadingRef = useRef(false);

    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [sheets, setSheets] = useState<string[]>([]);
    const [selectedSheet, setSelectedSheet] = useState<number | undefined>(undefined);
    const [rows, setRows] = useState<EditablePreviewRow[]>([]);
    const [previewContext, setPreviewContext] = useState<PreviewContext | null>(null);

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [staleNotice, setStaleNotice] = useState('');
    const [applyFeedback, setApplyFeedback] = useState<{ ok: boolean; message: string } | null>(null);
    const [replaceUnlisted, setReplaceUnlisted] = useState(false);

    const [search, setSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState<RowFilter>('all');
    const [page, setPage] = useState(1);

    const [skuPickerUid, setSkuPickerUid] = useState<string | null>(null);
    const [skuQuery, setSkuQuery] = useState('');
    const [confirmClearBad, setConfirmClearBad] = useState(false);

    const clearImportDraftRef = useRef<() => void>(() => {});

    const cancelActiveRequest = () => {
        requestIdRef.current += 1;
        if (abortRef.current) {
            abortRef.current.abort();
            abortRef.current = null;
        }
        loadingRef.current = false;
    };

    const clearPreviewData = (notice = '') => {
        hasPreviewRef.current = false;
        setRows([]);
        setSheets([]);
        setSelectedSheet(undefined);
        setPreviewContext(null);
        setError('');
        setStaleNotice(notice);
        setApplyFeedback(null);
        setSearch('');
        setStatusFilter('all');
        setPage(1);
        setSkuPickerUid(null);
        setConfirmClearBad(false);
    };

    useEffect(() => {
        return () => {
            cancelActiveRequest();
        };
    }, []);

    useEffect(() => {
        if (prevCustomerIdRef.current !== customerId) {
            prevCustomerIdRef.current = customerId;
            const hadPreview = hasPreviewRef.current || loadingRef.current;
            cancelActiveRequest();
            setLoading(false);
            clearImportDraftRef.current();
            clearPreviewData(
                hadPreview
                    ? 'Rumah sakit berubah, sehingga pratinjau sebelumnya dibersihkan untuk mencegah pencampuran data. Klik Muat Pratinjau untuk membaca ulang.'
                    : '',
            );
        }
    }, [customerId]);

    const catalogById = useMemo(() => {
        const map = new Map<number, CatalogItem>();
        for (const item of catalog) {
            map.set(item.id, item);
        }
        return map;
    }, [catalog]);

    const unitSuggestions = useMemo(() => {
        const seen = new Set<string>();
        const units: string[] = [];
        for (const item of catalog) {
            const key = normalizeText(item.unit);
            if (key && !seen.has(key)) {
                seen.add(key);
                units.push(item.unit);
            }
        }
        return units.sort((a, b) => a.localeCompare(b, 'id'));
    }, [catalog]);

    const evaluatedRows = useMemo<EvaluatedRow[]>(() => {
        const entriesBySku = new Map<number, Array<{ uid: string; row: number }>>();
        for (const item of rows) {
            if (item.ingredientId !== null && catalogById.has(item.ingredientId)) {
                const list = entriesBySku.get(item.ingredientId) ?? [];
                list.push({ uid: item.uid, row: item.row });
                entriesBySku.set(item.ingredientId, list);
            }
        }

        return rows.map((item) => {
            const sku = item.ingredientId !== null ? (catalogById.get(item.ingredientId) ?? null) : null;
            const skuError =
                item.ingredientId === null
                    ? 'SKU katalog belum dipilih.'
                    : sku === null
                      ? `SKU #${item.ingredientId} tidak ada di katalog aktif.`
                      : null;

            const duplicateRows =
                sku !== null
                    ? (entriesBySku.get(sku.id) ?? [])
                          .filter((entry) => entry.uid !== item.uid)
                          .map((entry) => entry.row)
                    : [];

            const unitTrimmed = item.unit.trim();
            const unitError = !unitTrimmed
                ? 'Satuan wajib diisi.'
                : sku !== null && normalizeText(unitTrimmed) !== normalizeText(sku.unit)
                  ? `Satuan "${unitTrimmed}" berbeda dari satuan SKU "${sku.unit}".`
                  : null;

            const parsedPrice = parsePriceInput(item.priceText);
            const blockingIssues: string[] = [];
            if (skuError) {
                blockingIssues.push(skuError);
            }
            if (duplicateRows.length > 0) {
                blockingIssues.push(
                    `SKU duplikat dengan baris ${duplicateRows.join(', ')}. Hapus atau ubah SKU.`,
                );
            }
            if (unitError) {
                blockingIssues.push(unitError);
            }
            if (parsedPrice.error) {
                blockingIssues.push(parsedPrice.error);
            }

            return {
                ...item,
                sku,
                normalizedPrice: parsedPrice.normalized,
                priceError: parsedPrice.error,
                unitError,
                skuError,
                duplicateRows,
                blockingIssues,
            };
        });
    }, [rows, catalogById]);

    const skuUsageByRow = useMemo(() => {
        const usage = new Map<number, number[]>();
        for (const item of evaluatedRows) {
            if (item.sku) {
                const list = usage.get(item.sku.id) ?? [];
                list.push(item.row);
                usage.set(item.sku.id, list);
            }
        }
        return usage;
    }, [evaluatedRows]);

    const counts = useMemo(() => {
        let ready = 0;
        let withIssues = 0;
        let duplicates = 0;
        let missingSku = 0;
        let unitMismatch = 0;
        let badPrice = 0;

        for (const item of evaluatedRows) {
            if (item.blockingIssues.length === 0) {
                ready += 1;
            } else {
                withIssues += 1;
            }
            if (item.duplicateRows.length > 0) {
                duplicates += 1;
            }
            if (item.skuError) {
                missingSku += 1;
            }
            if (item.unitError) {
                unitMismatch += 1;
            }
            if (item.priceError) {
                badPrice += 1;
            }
        }

        return {
            total: evaluatedRows.length,
            ready,
            withIssues,
            duplicates,
            missingSku,
            unitMismatch,
            badPrice,
        };
    }, [evaluatedRows]);

    const filteredRows = useMemo(() => {
        const query = normalizeText(search);
        return evaluatedRows.filter((item) => {
            if (statusFilter === 'ready' && item.blockingIssues.length > 0) {
                return false;
            }
            if (statusFilter === 'issues' && item.blockingIssues.length === 0) {
                return false;
            }
            if (statusFilter === 'duplicates' && item.duplicateRows.length === 0) {
                return false;
            }
            if (statusFilter === 'missing_sku' && !item.skuError) {
                return false;
            }
            if (statusFilter === 'unit_mismatch' && !item.unitError) {
                return false;
            }
            if (!query) {
                return true;
            }
            const haystack = normalizeText(
                `baris ${item.row} ${item.name} ${item.unit} ${item.sku ? `#${item.sku.id} ${item.sku.name} ${item.sku.unit}` : ''} ${item.blockingIssues.join(' ')} ${item.originalIssues.join(' ')}`,
            );
            return haystack.includes(query);
        });
    }, [evaluatedRows, search, statusFilter]);

    const totalPages = Math.max(1, Math.ceil(filteredRows.length / PREVIEW_PAGE_SIZE));
    const currentPage = Math.min(page, totalPages);
    const pageRows = useMemo(() => {
        const start = (currentPage - 1) * PREVIEW_PAGE_SIZE;
        return filteredRows.slice(start, start + PREVIEW_PAGE_SIZE);
    }, [filteredRows, currentPage]);

    const pickerRow = useMemo(
        () => (skuPickerUid ? (evaluatedRows.find((r) => r.uid === skuPickerUid) ?? null) : null),
        [skuPickerUid, evaluatedRows],
    );

    const pickerMatches = useMemo(() => {
        const query = normalizeText(skuQuery);
        const matches = query
            ? catalog.filter((item) =>
                  normalizeText(`#${item.id} ${item.name} ${item.unit}`).includes(query),
              )
            : catalog;
        return {
            total: matches.length,
            items: matches.slice(0, SKU_PICKER_LIMIT),
        };
    }, [catalog, skuQuery]);

    const importDraftData = useMemo(
        () => ({
            sheets,
            selectedSheet,
            rows,
            previewContext,
            replaceUnlisted,
            search,
            statusFilter,
        }),
        [sheets, selectedSheet, rows, previewContext, replaceUnlisted, search, statusFilter],
    );

    const importDraftDirty = rows.length > 0 || previewContext !== null;

    const { clearDraft: clearImportDraft, notice: importDraftNotice } = useFormDraft<
        typeof importDraftData
    >({
        key: `price-period:import:${customerId || 'all'}`,
        data: importDraftData,
        dirty: importDraftDirty,
        hasFiles: true,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            if (Array.isArray(saved.sheets)) {
                setSheets(saved.sheets);
            }
            if (typeof saved.selectedSheet === 'number') {
                setSelectedSheet(saved.selectedSheet);
            }
            if (Array.isArray(saved.rows)) {
                setRows(saved.rows);
            }
            const restoredContext = normalizeSavedPreviewContext(saved.previewContext);
            if (restoredContext) {
                setPreviewContext(restoredContext);
                hasPreviewRef.current = true;
            }
            if (typeof saved.replaceUnlisted === 'boolean') {
                setReplaceUnlisted(saved.replaceUnlisted);
            }
            if (typeof saved.search === 'string') {
                setSearch(saved.search);
            }
            if (typeof saved.statusFilter === 'string') {
                setStatusFilter(saved.statusFilter as RowFilter);
            }
        },
        onDiscard: () => {
            cancelActiveRequest();
            setLoading(false);
            setSelectedFile(null);
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
            clearPreviewData('');
        },
    });
    clearImportDraftRef.current = clearImportDraft;

    const currentFileKey = selectedFile ? getFileKey(selectedFile) : '';
    const fileMismatch =
        selectedFile !== null && previewContext !== null && previewContext.fileKey !== currentFileKey;
    const isStale =
        previewContext !== null &&
        (previewContext.customer_id !== customerId ||
            previewContext.starts_on !== startsOn ||
            previewContext.ends_on !== endsOn ||
            fileMismatch);

    const validatePreviewPrerequisites = (file: File | null): string | null => {
        if (!customerId) {
            return 'Pilih rumah sakit tertentu pada kolom Rumah Sakit sebelum memuat pratinjau impor.';
        }
        if (!isIsoDate(startsOn) || !isIsoDate(endsOn)) {
            return 'Lengkapi tanggal Mulai Berlaku dan Sampai Dengan terlebih dahulu.';
        }
        if (endsOn < startsOn) {
            return 'Tanggal Sampai Dengan harus sama atau setelah Mulai Berlaku.';
        }
        if (!file) {
            return 'Pilih berkas Excel (.xlsx) atau CSV (.csv) terlebih dahulu.';
        }
        if (isLegacyXlsFile(file)) {
            return LEGACY_XLS_MESSAGE;
        }
        if (!isSupportedFile(file)) {
            return 'Format berkas tidak didukung. Unggah berkas .xlsx atau .csv.';
        }
        return null;
    };

    const fetchPreview = async (sheetIndex?: number) => {
        const prerequisiteError = validatePreviewPrerequisites(selectedFile);
        if (prerequisiteError || !selectedFile) {
            setError(prerequisiteError ?? 'Pilih berkas terlebih dahulu.');
            return;
        }

        cancelActiveRequest();
        const requestId = requestIdRef.current;
        const controller = new AbortController();
        abortRef.current = controller;

        const snapshot: PreviewContext = {
            customer_id: customerId,
            starts_on: startsOn,
            ends_on: endsOn,
            fileKey: getFileKey(selectedFile),
        };

        const formData = new FormData();
        formData.append('file', selectedFile);
        formData.append('customer_id', snapshot.customer_id);
        formData.append('starts_on', snapshot.starts_on);
        formData.append('ends_on', snapshot.ends_on);
        if (sheetIndex !== undefined) {
            formData.append('sheet', String(sheetIndex));
        }

        loadingRef.current = true;
        if (sheetIndex !== undefined) {
            setSelectedSheet(sheetIndex);
        }
        hasPreviewRef.current = false;
        setLoading(true);
        setError('');
        setStaleNotice('');
        setApplyFeedback(null);
        setRows([]);
        setPreviewContext(null);
        setSkuPickerUid(null);
        setConfirmClearBad(false);

        try {
            const response = await fetch(PREVIEW_ENDPOINT, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: formData,
                signal: controller.signal,
            });

            if (controller.signal.aborted || requestId !== requestIdRef.current) {
                return;
            }

            let body: unknown = null;
            try {
                body = await response.json();
            } catch {
                body = null;
            }

            if (controller.signal.aborted || requestId !== requestIdRef.current) {
                return;
            }

            if (!response.ok) {
                setError(extractApiError(response.status, body));
                return;
            }

            const parsed = parsePreviewResponse(body);
            if (!parsed) {
                setError('Format respons pratinjau dari server tidak valid.');
                return;
            }

            hasPreviewRef.current = true;
            setSheets(parsed.sheets);
            setSelectedSheet(parsed.sheet);
            setRows(
                parsed.rows.map((item, idx) => ({
                    uid: `${requestId}-${parsed.sheet}-${item.row}-${idx}`,
                    row: item.row,
                    name: item.name,
                    unit: item.unit,
                    priceText: item.price !== null ? String(item.price) : '',
                    ingredientId: item.ingredient_id,
                    originalIssues: item.issues,
                })),
            );
            setPreviewContext(snapshot);
            setSearch('');
            setStatusFilter('all');
            setPage(1);
        } catch (err) {
            if (err instanceof DOMException && err.name === 'AbortError') {
                return;
            }
            if (controller.signal.aborted || requestId !== requestIdRef.current) {
                return;
            }
            setError('Gagal terhubung ke server untuk memuat pratinjau berkas. Periksa koneksi lalu coba kembali.');
        } finally {
            if (requestId === requestIdRef.current) {
                abortRef.current = null;
                loadingRef.current = false;
                setLoading(false);
            }
        }
    };

    const handleFileChange = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;
        cancelActiveRequest();
        setLoading(false);
        setSelectedFile(file);
        clearPreviewData('');
        if (file && isLegacyXlsFile(file)) {
            setError(LEGACY_XLS_MESSAGE);
        } else if (file && !isSupportedFile(file)) {
            setError('Format berkas tidak didukung. Unggah berkas .xlsx atau .csv.');
        }
    };

    const handleClearFile = () => {
        cancelActiveRequest();
        setLoading(false);
        setSelectedFile(null);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
        clearImportDraft();
        clearPreviewData('');
    };

    const handleSheetChange = (event: ChangeEvent<HTMLSelectElement>) => {
        const nextSheet = Number(event.target.value);
        if (!Number.isInteger(nextSheet) || nextSheet < 0 || nextSheet >= sheets.length) {
            return;
        }
        void fetchPreview(nextSheet);
    };

    const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    };

    const updateRow = (uid: string, patch: Partial<Pick<EditablePreviewRow, 'unit' | 'priceText' | 'ingredientId'>>) => {
        setApplyFeedback(null);
        setRows((prev) => prev.map((item) => (item.uid === uid ? { ...item, ...patch } : item)));
    };

    const removeRow = (uid: string) => {
        setApplyFeedback(null);
        setRows((prev) => prev.filter((item) => item.uid !== uid));
    };

    const removeAllBadRows = () => {
        const badUids = new Set(
            evaluatedRows.filter((item) => item.blockingIssues.length > 0).map((item) => item.uid),
        );
        if (badUids.size === 0) {
            setConfirmClearBad(false);
            return;
        }
        setRows((prev) => prev.filter((item) => !badUids.has(item.uid)));
        setApplyFeedback(null);
        setStatusFilter('all');
        setPage(1);
        setConfirmClearBad(false);
    };

    const openSkuPicker = (row: EvaluatedRow) => {
        setSkuPickerUid(row.uid);
        setSkuQuery(row.name.trim());
    };

    const handleSelectSku = (sku: CatalogItem | null) => {
        if (!pickerRow) {
            return;
        }
        if (sku === null) {
            updateRow(pickerRow.uid, { ingredientId: null });
        } else {
            updateRow(pickerRow.uid, {
                ingredientId: sku.id,
                unit: pickerRow.unit.trim() ? pickerRow.unit : sku.unit,
            });
        }
        setSkuPickerUid(null);
    };

    const canApply =
        !loading &&
        !isStale &&
        previewContext !== null &&
        previewContext.customer_id === customerId &&
        previewContext.starts_on === startsOn &&
        previewContext.ends_on === endsOn &&
        counts.total > 0 &&
        counts.withIssues === 0;

    const handleApply = () => {
        if (!canApply || !previewContext) {
            return;
        }

        const seen = new Set<number>();
        const entries: Array<{ ingredient_id: number; price: string }> = [];
        for (const item of evaluatedRows) {
            if (!item.sku || item.normalizedPrice === null || item.blockingIssues.length > 0) {
                setApplyFeedback({
                    ok: false,
                    message: 'Masih ada baris bermasalah. Perbaiki atau hapus terlebih dahulu sebelum menerapkan ke draf.',
                });
                return;
            }
            if (seen.has(item.sku.id)) {
                setApplyFeedback({
                    ok: false,
                    message: `SKU #${item.sku.id} (${item.sku.name}) terdeteksi duplikat. Hapus atau ubah salah satu baris.`,
                });
                return;
            }
            seen.add(item.sku.id);
            entries.push({ ingredient_id: item.sku.id, price: item.normalizedPrice });
        }

        const result = onApply({
            customerId: previewContext.customer_id,
            startsOn: previewContext.starts_on,
            endsOn: previewContext.ends_on,
            entries,
            replaceUnlisted,
        });
        if (result.ok) {
            clearImportDraft();
        }
        setApplyFeedback(result);
    };

    const pageStart = filteredRows.length === 0 ? 0 : (currentPage - 1) * PREVIEW_PAGE_SIZE + 1;
    const pageEnd = Math.min(currentPage * PREVIEW_PAGE_SIZE, filteredRows.length);

    return (
        <section
            aria-labelledby={tableHeadingId}
            className="space-y-3 rounded-2xl border border-line bg-canvas/70 p-4"
        >
            <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0">
                    <h3
                        id={tableHeadingId}
                        className="flex items-center gap-2 text-sm font-bold text-ink"
                    >
                        <Icon name="table" className="h-4 w-4 shrink-0 text-primary" />
                        <span>Impor Harga dari Excel / CSV</span>
                    </h3>
                    <p className="mt-0.5 text-xs text-muted">
                        Pratinjau isi berkas terlebih dahulu, perbaiki harga atau pemetaan SKU, lalu terapkan ke draf. Tidak ada penyimpanan atau penerbitan otomatis.
                    </p>
                </div>
                {customerId ? (
                    <Badge variant="info" className="shrink-0 self-start">
                        {`RS tujuan: ${customerName}`}
                    </Badge>
                ) : (
                    <Badge variant="warning" className="shrink-0 self-start">
                        Pilih RS terlebih dahulu
                    </Badge>
                )}
            </div>

            {importDraftNotice}

            <div className="flex flex-col gap-2.5 lg:flex-row lg:items-end">
                <div className="min-w-0 flex-1">
                    <span className="mb-1 block text-xs font-semibold text-ink">
                        Berkas Daftar Harga (.xlsx atau .csv)
                    </span>
                    <div className="flex min-h-10 flex-wrap items-center gap-2 rounded-[14px] border border-dashed border-outline bg-white px-2.5 py-1.5 focus-within:ring-2 focus-within:ring-primary">
                        <input
                            ref={fileInputRef}
                            id={fileInputId}
                            type="file"
                            accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                            onChange={handleFileChange}
                            className="peer sr-only"
                        />
                        <label
                            htmlFor={fileInputId}
                            className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-outline bg-canvas px-3 py-1 text-xs font-semibold text-ink transition-colors hover:bg-surface-low peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                        >
                            <Icon name="inbox" className="h-3.5 w-3.5 shrink-0" />
                            <span>Pilih Berkas</span>
                        </label>
                        <span role="status" className="min-w-0 flex-1 truncate text-xs text-muted" title={selectedFile?.name}>
                            {selectedFile ? selectedFile.name : 'Belum ada berkas dipilih'}
                        </span>
                        {selectedFile && (
                            <button
                                type="button"
                                onClick={handleClearFile}
                                aria-label="Hapus berkas yang dipilih"
                                className="inline-flex min-h-7 min-w-7 items-center justify-center rounded-md text-muted transition-colors hover:bg-surface-low hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            >
                                <Icon name="close" className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                </div>

                {sheets.length > 0 && (
                    <div className="w-full shrink-0 lg:w-56">
                        <label htmlFor={sheetSelectId} className="mb-1 block text-xs font-semibold text-ink">
                            Lembar Kerja (Sheet)
                        </label>
                        <select
                            id={sheetSelectId}
                            className={`${FORM_INPUT_CLASS} h-10 rounded-[14px] py-1.5 text-xs`}
                            value={selectedSheet ?? 0}
                            disabled={loading || !selectedFile}
                            onChange={handleSheetChange}
                        >
                            {sheets.map((sheetName, idx) => (
                                <option key={`${idx}-${sheetName}`} value={idx}>
                                    {`${idx + 1}. ${sheetName}`}
                                </option>
                            ))}
                        </select>
                    </div>
                )}

                <Button
                    type="button"
                    variant="secondary"
                    size="md"
                    className="h-10 shrink-0 whitespace-nowrap"
                    loading={loading}
                    loadingText="Membaca berkas..."
                    disabled={!selectedFile || !customerId || !startsOn || !endsOn}
                    onClick={() => void fetchPreview(sheets.length > 0 ? selectedSheet : undefined)}
                >
                    <Icon name={previewContext ? 'rotate-ccw' : 'file'} className="h-4 w-4" />
                    <span>{previewContext ? 'Muat Ulang Pratinjau' : 'Muat Pratinjau'}</span>
                </Button>
            </div>

            {!customerId && (
                <p className="flex items-center gap-1.5 text-xs text-warning-text">
                    <Icon name="info" className="h-3.5 w-3.5 shrink-0" />
                    <span>Pilih rumah sakit spesifik di atas sebelum memuat pratinjau Excel/CSV.</span>
                </p>
            )}

            {error && (
                <div
                    role="alert"
                    className="flex items-start gap-2 rounded-xl border border-danger-border bg-danger-bg px-3.5 py-2.5 text-xs text-danger-text"
                >
                    <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{error}</span>
                </div>
            )}

            {staleNotice && (
                <div
                    role="alert"
                    className="flex items-start gap-2 rounded-xl border border-warning-border bg-warning-bg px-3.5 py-2.5 text-xs text-warning-text"
                >
                    <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{staleNotice}</span>
                </div>
            )}

            {isStale && previewContext && !loading && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-warning-border bg-warning-bg px-3.5 py-2.5 text-xs text-warning-text"
                >
                    <span className="flex items-start gap-2">
                        <Icon name="warning" className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>Tanggal periode atau berkas berubah sejak pratinjau dimuat. Muat ulang pratinjau sebelum menerapkan ke draf.</span>
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="shrink-0 bg-white"
                        onClick={() => void fetchPreview(selectedSheet)}
                    >
                        Muat Ulang Pratinjau
                    </Button>
                </div>
            )}

            {applyFeedback && (
                <div
                    role={applyFeedback.ok ? 'status' : 'alert'}
                    className={`flex items-start gap-2 rounded-xl border px-3.5 py-2.5 text-xs ${
                        applyFeedback.ok
                            ? 'border-success-border bg-success-bg text-success-text'
                            : 'border-danger-border bg-danger-bg text-danger-text'
                    }`}
                >
                    <Icon
                        name={applyFeedback.ok ? 'check' : 'alert'}
                        className="mt-0.5 h-4 w-4 shrink-0"
                    />
                    <span>{applyFeedback.message}</span>
                </div>
            )}

            {loading && (
                <div
                    role="status"
                    aria-live="polite"
                    className="flex items-center gap-2 rounded-xl border border-line bg-white px-4 py-5 text-xs text-muted"
                >
                    <Icon name="loader" className="h-4 w-4 shrink-0 animate-spin text-primary" />
                    <span>Sedang membaca lembar kerja dan mencocokkan SKU katalog...</span>
                </div>
            )}

            {!loading && previewContext && rows.length === 0 && !error && (
                <div
                    role="status"
                    className="rounded-xl border border-line bg-white px-4 py-6 text-center text-xs text-muted"
                >
                    Tidak ada baris harga tersisa pada pratinjau ini. Pilih lembar kerja lain atau unggah ulang berkas.
                </div>
            )}

            {!loading && previewContext && rows.length > 0 && (
                <div className="space-y-3">
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex flex-wrap items-center gap-2 text-xs"
                    >
                        <Badge variant="neutral">{`Total: ${counts.total}`}</Badge>
                        <Badge variant="success">{`Siap: ${counts.ready}`}</Badge>
                        <Badge variant={counts.withIssues > 0 ? 'danger' : 'neutral'}>
                            {`Perlu perbaikan: ${counts.withIssues}`}
                        </Badge>
                        {counts.duplicates > 0 && (
                            <Badge variant="danger">{`Duplikat SKU: ${counts.duplicates}`}</Badge>
                        )}
                        {counts.missingSku > 0 && (
                            <Badge variant="warning">{`SKU belum cocok: ${counts.missingSku}`}</Badge>
                        )}
                        {counts.unitMismatch > 0 && (
                            <Badge variant="warning">{`Beda satuan: ${counts.unitMismatch}`}</Badge>
                        )}
                        {counts.badPrice > 0 && (
                            <Badge variant="warning">{`Harga tidak valid: ${counts.badPrice}`}</Badge>
                        )}
                    </div>

                    <div className="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter status baris pratinjau">
                            {(
                                [
                                    ['all', `Semua (${counts.total})`],
                                    ['ready', `Siap (${counts.ready})`],
                                    ['issues', `Bermasalah (${counts.withIssues})`],
                                    ['duplicates', `Duplikat (${counts.duplicates})`],
                                    ['missing_sku', `Tanpa Pasangan (${counts.missingSku})`],
                                    ['unit_mismatch', `Beda Satuan (${counts.unitMismatch})`],
                                ] as Array<[RowFilter, string]>
                            ).map(([key, label]) => {
                                const active = statusFilter === key;
                                return (
                                    <button
                                        key={key}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() => {
                                            setStatusFilter(key);
                                            setPage(1);
                                        }}
                                        className={`inline-flex min-h-8 items-center rounded-full px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                            active
                                                ? 'bg-primary text-white'
                                                : 'border border-outline bg-white text-ink hover:bg-surface-low'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                );
                            })}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative min-w-[200px] flex-1 sm:flex-initial">
                                <label htmlFor={searchInputId} className="sr-only">
                                    Cari baris pratinjau
                                </label>
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted"
                                />
                                <input
                                    id={searchInputId}
                                    type="search"
                                    placeholder="Cari baris, nama, SKU..."
                                    value={search}
                                    onKeyDown={handleSearchKeyDown}
                                    onChange={(e) => {
                                        setSearch(e.target.value);
                                        setPage(1);
                                    }}
                                    className={`${FORM_INPUT_CLASS} h-9 w-full rounded-full py-1 pl-8 pr-3 text-xs sm:w-56`}
                                />
                            </div>
                            {counts.withIssues > 0 && (
                                <Button
                                    type="button"
                                    variant="danger"
                                    size="sm"
                                    className="min-h-9 shrink-0 whitespace-nowrap"
                                    onClick={() => setConfirmClearBad(true)}
                                >
                                    <Icon name="trash" className="h-3.5 w-3.5" />
                                    <span>{`Hapus Bermasalah (${counts.withIssues})`}</span>
                                </Button>
                            )}
                        </div>
                    </div>

                    <datalist id={unitDatalistId}>
                        {unitSuggestions.map((unit) => (
                            <option key={unit} value={unit} />
                        ))}
                    </datalist>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Tabel pratinjau impor harga"
                        className="max-h-[440px] overflow-auto rounded-xl border border-line bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        <table className="w-full min-w-[820px] border-separate border-spacing-0 text-left text-xs tabular-nums">
                            <caption className="sr-only">
                                Pratinjau baris impor harga sebelum diterapkan ke draf periode
                            </caption>
                            <thead className="sticky top-0 z-20 bg-surface-low text-[11px] font-semibold uppercase tracking-wide text-muted">
                                <tr>
                                    <th
                                        scope="col"
                                        className="sticky left-0 z-30 border-b border-line bg-surface-low px-3 py-2.5"
                                    >
                                        Baris &amp; Nama Berkas
                                    </th>
                                    <th scope="col" className="border-b border-line px-3 py-2.5">
                                        SKU Katalog
                                    </th>
                                    <th scope="col" className="border-b border-line px-3 py-2.5">
                                        Satuan
                                    </th>
                                    <th scope="col" className="border-b border-line px-3 py-2.5 text-right">
                                        Harga (Rp)
                                    </th>
                                    <th scope="col" className="border-b border-line px-3 py-2.5">
                                        Status / Catatan
                                    </th>
                                    <th scope="col" className="border-b border-line px-3 py-2.5 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {pageRows.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-xs text-muted">
                                            Tidak ada baris pratinjau yang cocok dengan filter ini.
                                        </td>
                                    </tr>
                                ) : (
                                    pageRows.map((item) => {
                                        const hasIssue = item.blockingIssues.length > 0;
                                        const rowBg = hasIssue ? 'bg-danger-bg/35' : 'bg-white';
                                        const stickyBg = hasIssue ? 'bg-[#FDF4F4]' : 'bg-white';
                                        const unitId = `preview-unit-${item.uid}`;
                                        const priceId = `preview-price-${item.uid}`;
                                        const unitErrId = `preview-unit-err-${item.uid}`;
                                        const priceErrId = `preview-price-err-${item.uid}`;
                                        return (
                                            <tr key={item.uid} className={`${rowBg} align-top hover:bg-canvas/70`}>
                                                <th
                                                    scope="row"
                                                    className={`sticky left-0 z-10 max-w-[220px] border-b border-line px-3 py-2.5 font-normal ${stickyBg}`}
                                                >
                                                    <div className="text-[11px] font-semibold text-muted">
                                                        {`Baris ${item.row}`}
                                                    </div>
                                                    <div
                                                        className="mt-0.5 break-words font-semibold text-ink"
                                                        title={item.name}
                                                    >
                                                        {item.name || '(Nama kosong)'}
                                                    </div>
                                                </th>

                                                <td className="min-w-[210px] border-b border-line px-3 py-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => openSkuPicker(item)}
                                                        aria-label={`Pilih SKU untuk baris ${item.row} ${item.name || 'tanpa nama'}`}
                                                        className={`flex min-h-9 w-full items-center justify-between gap-2 rounded-lg border px-2.5 py-1.5 text-left text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                            item.sku && item.duplicateRows.length === 0
                                                                ? 'border-outline bg-white text-ink hover:border-primary'
                                                                : 'border-danger-text bg-white text-danger-text hover:border-danger-text'
                                                        }`}
                                                    >
                                                        <span className="min-w-0 truncate font-medium">
                                                            {item.sku
                                                                ? `#${item.sku.id} ${item.sku.name}`
                                                                : 'Pilih SKU katalog...'}
                                                        </span>
                                                        <Icon
                                                            name="search"
                                                            className="h-3.5 w-3.5 shrink-0 text-muted"
                                                        />
                                                    </button>
                                                    {item.sku && (
                                                        <div className="mt-1 text-[11px] text-muted">
                                                            {`Satuan SKU: ${item.sku.unit}`}
                                                        </div>
                                                    )}
                                                </td>

                                                <td className="min-w-[140px] border-b border-line px-3 py-2">
                                                    <label htmlFor={unitId} className="sr-only">
                                                        {`Satuan baris ${item.row} ${item.name}`}
                                                    </label>
                                                    <input
                                                        id={unitId}
                                                        type="text"
                                                        list={unitDatalistId}
                                                        value={item.unit}
                                                        onKeyDown={handleSearchKeyDown}
                                                        aria-invalid={item.unitError ? true : undefined}
                                                        aria-describedby={item.unitError ? unitErrId : undefined}
                                                        onChange={(e) =>
                                                            updateRow(item.uid, { unit: e.target.value })
                                                        }
                                                        className={`${FORM_INPUT_CLASS} h-9 w-28 rounded-lg px-2.5 py-1 text-xs ${
                                                            item.unitError ? 'border-danger-text' : ''
                                                        }`}
                                                    />
                                                    {item.unitError && (
                                                        <p id={unitErrId} className="mt-1 text-[11px] text-danger-text">
                                                            {item.unitError}
                                                        </p>
                                                    )}
                                                    {item.sku && item.unitError && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                updateRow(item.uid, { unit: item.sku!.unit })
                                                            }
                                                            className="mt-1 inline-flex min-h-7 items-center gap-1 rounded-md border border-primary bg-primary-soft px-2 py-0.5 text-[11px] font-semibold text-primary-dark hover:bg-primary/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                        >
                                                            {`Samakan: ${item.sku.unit}`}
                                                        </button>
                                                    )}
                                                </td>

                                                <td className="min-w-[150px] border-b border-line px-3 py-2 text-right">
                                                    <label htmlFor={priceId} className="sr-only">
                                                        {`Harga baris ${item.row} ${item.name}`}
                                                    </label>
                                                    <input
                                                        id={priceId}
                                                        type="text"
                                                        inputMode="decimal"
                                                        value={item.priceText}
                                                        onKeyDown={handleSearchKeyDown}
                                                        placeholder="0"
                                                        aria-invalid={item.priceError ? true : undefined}
                                                        aria-describedby={item.priceError ? priceErrId : undefined}
                                                        onChange={(e) =>
                                                            updateRow(item.uid, { priceText: e.target.value })
                                                        }
                                                        className={`${FORM_INPUT_CLASS} ml-auto h-9 w-32 rounded-lg px-2.5 py-1 text-right text-xs tabular-nums ${
                                                            item.priceError ? 'border-danger-text' : ''
                                                        }`}
                                                    />
                                                    {item.priceError && (
                                                        <p id={priceErrId} className="mt-1 text-left text-[11px] text-danger-text">
                                                            {item.priceError}
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="min-w-[200px] border-b border-line px-3 py-2">
                                                    {hasIssue ? (
                                                        <div className="space-y-1">
                                                            <Badge variant="danger">Perlu perbaikan</Badge>
                                                            <ul className="space-y-0.5 text-[11px] leading-snug text-danger-text">
                                                                {item.blockingIssues.map((msg, i) => (
                                                                    <li key={i}>{msg}</li>
                                                                ))}
                                                            </ul>
                                                        </div>
                                                    ) : (
                                                        <div className="space-y-1">
                                                            <Badge variant="success">Siap</Badge>
                                                            {item.originalIssues.length > 0 && (
                                                                <p className="text-[11px] leading-snug text-muted">
                                                                    {`Catatan awal: ${item.originalIssues.join('; ')}`}
                                                                </p>
                                                            )}
                                                        </div>
                                                    )}
                                                    {hasIssue && item.originalIssues.length > 0 && (
                                                        <p className="mt-1 text-[11px] leading-snug text-muted">
                                                            {`Info berkas: ${item.originalIssues.join('; ')}`}
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="border-b border-line px-3 py-2 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => removeRow(item.uid)}
                                                        aria-label={`Hapus baris ${item.row} ${item.name || 'tanpa nama'}`}
                                                        className="inline-flex min-h-8 items-center gap-1 rounded-lg border border-danger-text bg-white px-2.5 py-1 text-[11px] font-semibold text-danger-text transition-colors hover:bg-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                    >
                                                        <Icon name="trash" className="h-3.5 w-3.5" />
                                                        <span>Hapus</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex flex-col gap-2 text-xs text-muted sm:flex-row sm:items-center sm:justify-between">
                        <span>{`Menampilkan baris ${pageStart}-${pageEnd} dari ${filteredRows.length} hasil (total ${counts.total} baris pratinjau).`}</span>
                        {totalPages > 1 && (
                            <nav aria-label="Halaman pratinjau impor" className="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    disabled={currentPage <= 1}
                                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    aria-label="Halaman pratinjau sebelumnya"
                                    className="inline-flex min-h-8 items-center gap-1 rounded-lg border border-outline bg-white px-2.5 py-1 text-xs font-medium text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <Icon name="chevron-left" className="h-3.5 w-3.5" />
                                    <span>Sebelumnya</span>
                                </button>
                                <span className="px-2 font-semibold text-ink tabular-nums">
                                    {`${currentPage} / ${totalPages}`}
                                </span>
                                <button
                                    type="button"
                                    disabled={currentPage >= totalPages}
                                    onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                                    aria-label="Halaman pratinjau berikutnya"
                                    className="inline-flex min-h-8 items-center gap-1 rounded-lg border border-outline bg-white px-2.5 py-1 text-xs font-medium text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <span>Berikutnya</span>
                                    <Icon name="chevron-right" className="h-3.5 w-3.5" />
                                </button>
                            </nav>
                        )}
                    </div>

                    <div className="flex flex-col gap-3 rounded-xl border border-line bg-white p-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-ink">
                            <input
                                type="checkbox"
                                className="rounded border-line text-primary focus:ring-primary"
                                checked={replaceUnlisted}
                                onChange={(e) => setReplaceUnlisted(e.target.checked)}
                            />
                            <span>Kosongkan harga SKU lain yang tidak tercantum di berkas</span>
                        </label>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="primary"
                                size="sm"
                                className="min-h-9"
                                disabled={!canApply}
                                onClick={handleApply}
                            >
                                <Icon name="check-plain" className="h-4 w-4" />
                                <span>{`Terapkan ke Draf (${counts.ready} SKU)`}</span>
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            <Dialog
                open={skuPickerUid !== null}
                onOpenChange={(nextOpen) => {
                    if (!nextOpen) {
                        setSkuPickerUid(null);
                    }
                }}
            >
                <DialogContent className="max-w-xl p-5">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <DialogTitle className="text-lg">Pilih SKU Katalog</DialogTitle>
                            <DialogDescription className="mt-1 text-xs">
                                {pickerRow
                                    ? `Baris ${pickerRow.row}: ${pickerRow.name || '(Nama kosong)'}${pickerRow.unit ? ` — satuan berkas: ${pickerRow.unit}` : ''}`
                                    : 'Cari berdasarkan kode, nama barang, atau satuan.'}
                            </DialogDescription>
                        </div>
                        <DialogClose
                            aria-label="Tutup dialog pilih SKU"
                            className="inline-flex min-h-8 min-w-8 shrink-0 items-center justify-center rounded-lg border border-outline bg-white text-muted transition-colors hover:bg-surface-low hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <Icon name="close" className="h-4 w-4" />
                        </DialogClose>
                    </div>

                    <div className="mt-4">
                        <label htmlFor={skuSearchId} className="sr-only">
                            Cari SKU katalog berdasarkan kode, nama, atau satuan
                        </label>
                        <div className="relative">
                            <Icon
                                name="search"
                                className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                            />
                            <input
                                id={skuSearchId}
                                type="search"
                                autoFocus
                                value={skuQuery}
                                onChange={(e) => setSkuQuery(e.target.value)}
                                placeholder="Ketik #kode, nama barang, atau satuan..."
                                className={`${FORM_INPUT_CLASS} h-10 rounded-xl pl-9 pr-3 text-sm`}
                            />
                        </div>
                        <p className="mt-1.5 text-[11px] text-muted">
                            {`Menampilkan ${pickerMatches.items.length} dari ${pickerMatches.total} SKU cocok.`}
                        </p>
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar SKU katalog"
                        className="mt-3 max-h-72 overflow-y-auto overscroll-contain rounded-xl border border-line bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        {pickerMatches.items.length === 0 ? (
                            <div className="space-y-2 px-4 py-6 text-center text-xs text-muted">
                                <p>Tidak ada SKU yang cocok dengan pencarian tersebut.</p>
                                {skuQuery.trim() !== '' && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setSkuQuery('')}
                                    >
                                        Tampilkan semua SKU
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <ul className="divide-y divide-line">
                                {pickerMatches.items.map((sku) => {
                                    const usedRows = (skuUsageByRow.get(sku.id) ?? []).filter(
                                        (num) => num !== pickerRow?.row,
                                    );
                                    const isSelected = pickerRow?.ingredientId === sku.id;
                                    const isDuplicate = usedRows.length > 0;
                                    return (
                                        <li key={sku.id}>
                                            <button
                                                type="button"
                                                onClick={() => handleSelectSku(sku)}
                                                className={`flex w-full items-center justify-between gap-3 px-3.5 py-2.5 text-left text-xs transition-colors hover:bg-primary-soft/50 focus-visible:bg-primary-soft/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary ${
                                                    isSelected ? 'bg-primary-soft/40' : ''
                                                }`}
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <div className="font-semibold text-ink">
                                                        <span className="mr-1.5 text-muted">#{sku.id}</span>
                                                        {sku.name}
                                                    </div>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-muted">
                                                        <span>{`Satuan: ${sku.unit}`}</span>
                                                        {sku.selling_price !== null && Number(sku.selling_price) > 0 && (
                                                            <span>{`Dasar: ${formatRupiah(Number(sku.selling_price))}`}</span>
                                                        )}
                                                        {isDuplicate && (
                                                            <span className="font-semibold text-danger-text">
                                                                {`Sudah dipakai di baris ${usedRows.join(', ')}`}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                                {isSelected && (
                                                    <Icon
                                                        name="check-plain"
                                                        className="h-4 w-4 shrink-0 text-primary"
                                                    />
                                                )}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </div>

                    <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                        {pickerRow?.ingredientId !== null ? (
                            <Button
                                type="button"
                                variant="danger"
                                size="sm"
                                onClick={() => handleSelectSku(null)}
                            >
                                Kosongkan SKU
                            </Button>
                        ) : (
                            <span />
                        )}
                        <DialogClose asChild>
                            <Button type="button" variant="outline" size="sm">
                                Tutup
                            </Button>
                        </DialogClose>
                    </div>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={confirmClearBad}
                tone="danger"
                eyebrow="Konfirmasi Pembersihan"
                title="Hapus semua baris bermasalah?"
                message={`Sebanyak ${counts.withIssues} baris yang belum valid (SKU belum cocok, duplikat, beda satuan, atau harga tidak valid) akan dihapus dari tabel pratinjau.`}
                detail="Baris yang sudah valid tetap dipertahankan dan berkas asli Anda tidak berubah."
                confirmLabel={`Ya, Hapus ${counts.withIssues} Baris`}
                onCancel={() => setConfirmClearBad(false)}
                onConfirm={removeAllBadRows}
            />
        </section>
    );
}
