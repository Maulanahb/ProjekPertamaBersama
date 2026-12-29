import { router, usePage } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import Icon from '@/Components/Ui/Icon';
import type { UserRole } from '@/types/inertia';

const DRAFT_STORAGE_PREFIX = 'ptmas:draft:v1:';
const DEFAULT_TTL_MS = 24 * 60 * 60 * 1000;
const DEFAULT_DEBOUNCE_MS = 500;
const DEFAULT_UNSAVED_MESSAGE =
    'Perubahan pada formulir belum disimpan. Tinggalkan halaman ini? Draf lokal tetap tersimpan selama tab ini terbuka.';

const ALWAYS_STRIP_KEY_PATTERN =
    /(password|passcode|token|secret|two_factor|recovery_code|submission_id|operation_id)/i;
const RESTRICTED_ROLE_STRIP_KEY_PATTERN =
    /(unit_price|standard_price|cost_price|purchase_price|margin|invoice_total)/i;

interface DraftEnvelope<T> {
    v: 1;
    userId: string;
    role: string;
    version: string | null;
    hasFiles: boolean;
    savedAt: number;
    expiresAt: number;
    data: T;
}

export interface UseFormDraftOptions<T> {
    key: string;
    data: T;
    dirty: boolean;
    restore: (saved: T) => void;
    enabled?: boolean;
    hasFiles?: boolean;
    version?: string | number | null;
    debounceMs?: number;
    ttlMs?: number;
    onDiscard?: () => void;
}

export interface UseFormDraftResult {
    clearDraft: () => void;
    discardDraft: () => void;
    restored: boolean;
    notice: ReactNode;
}

type FlushFn = () => void;

const activeDirtyGuards = new Map<symbol, string>();
const activeFlushers = new Map<symbol, FlushFn>();
let globalGuardInstalled = false;
let bypassGuardUntil = 0;
let draftSessionEpoch = 0;

function getSessionStorageSafe(): Storage | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        return window.sessionStorage;
    } catch {
        return null;
    }
}

function flushAllActiveDrafts(): void {
    activeFlushers.forEach((flush) => {
        try {
            flush();
        } catch {
            // Abaikan error storage individual agar navigasi tidak macet
        }
    });
}

function getActiveGuardMessage(): string | null {
    for (const message of activeDirtyGuards.values()) {
        return message;
    }

    return null;
}

function isSameUrlPartialReload(visit: {
    url?: URL | string;
    only?: string[];
    except?: string[];
}): boolean {
    if (typeof window === 'undefined' || !visit.url) {
        return false;
    }

    const hasPartialProps =
        (Array.isArray(visit.only) && visit.only.length > 0) ||
        (Array.isArray(visit.except) && visit.except.length > 0);
    if (!hasPartialProps) {
        return false;
    }

    try {
        const target =
            visit.url instanceof URL
                ? visit.url
                : new URL(visit.url, window.location.origin);
        return (
            target.pathname === window.location.pathname &&
            target.search === window.location.search
        );
    } catch {
        return false;
    }
}

function ensureGlobalGuardListeners(): void {
    if (globalGuardInstalled || typeof window === 'undefined') {
        return;
    }
    globalGuardInstalled = true;

    window.addEventListener('beforeunload', (event) => {
        flushAllActiveDrafts();
        if (Date.now() < bypassGuardUntil) {
            return;
        }
        if (activeDirtyGuards.size > 0) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    window.addEventListener('pagehide', () => {
        flushAllActiveDrafts();
    });

    window.addEventListener(
        'popstate',
        () => {
            flushAllActiveDrafts();
        },
        true,
    );

    router.on('before', (event) => {
        const visit = event.detail.visit as unknown as {
            url?: URL | string;
            method?: string;
            prefetch?: boolean;
            only?: string[];
            except?: string[];
        };

        if (visit.prefetch) {
            return;
        }

        flushAllActiveDrafts();

        if (Date.now() < bypassGuardUntil) {
            return;
        }

        const method = String(visit.method ?? 'get').toLowerCase();
        if (method !== 'get') {
            return;
        }

        if (isSameUrlPartialReload(visit)) {
            return;
        }

        const message = getActiveGuardMessage();
        if (!message) {
            return;
        }

        if (!window.confirm(message)) {
            return false;
        }
    });
}

function isBinaryObject(value: unknown): boolean {
    if (typeof File !== 'undefined' && value instanceof File) {
        return true;
    }
    if (typeof Blob !== 'undefined' && value instanceof Blob) {
        return true;
    }
    if (typeof FileList !== 'undefined' && value instanceof FileList) {
        return true;
    }

    return false;
}

function sanitizeValue(value: unknown, role: string, depth = 0): unknown {
    if (depth > 8 || value === null || value === undefined) {
        return value;
    }

    if (isBinaryObject(value)) {
        return null;
    }

    if (
        typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
    ) {
        return value;
    }

    if (Array.isArray(value)) {
        return value.map((item) => sanitizeValue(item, role, depth + 1));
    }

    if (typeof value === 'object') {
        const restrictPrices = role === 'gudang' || role === 'customer';
        const output: Record<string, unknown> = {};
        for (const [entryKey, entryValue] of Object.entries(
            value as Record<string, unknown>,
        )) {
            if (ALWAYS_STRIP_KEY_PATTERN.test(entryKey)) {
                continue;
            }
            if (
                restrictPrices &&
                RESTRICTED_ROLE_STRIP_KEY_PATTERN.test(entryKey)
            ) {
                continue;
            }
            if (isBinaryObject(entryValue)) {
                continue;
            }
            output[entryKey] = sanitizeValue(entryValue, role, depth + 1);
        }
        return output;
    }

    return undefined;
}

function cloneSerializable<T>(value: T, role: string): T {
    try {
        const sanitized = sanitizeValue(value, role);
        return JSON.parse(JSON.stringify(sanitized)) as T;
    } catch {
        return value;
    }
}

function safeStringify(value: unknown): string | null {
    try {
        return JSON.stringify(value);
    } catch {
        return null;
    }
}

/**
 * Hapus draf lokal tertentu milik akun & peran saat ini (mis. permintaan yang sudah selesai diproses).
 */
export function clearFormDraftKeys(
    keys: readonly string[],
    userId: string | number | null | undefined,
    role: string | null | undefined,
): void {
    const storage = getSessionStorageSafe();
    if (!storage || userId == null || !role || keys.length === 0) {
        return;
    }

    const prefix = `${DRAFT_STORAGE_PREFIX}${String(userId)}:${role}:`;
    try {
        keys.forEach((key) => storage.removeItem(`${prefix}${key}`));
    } catch {
        // Abaikan jika browser membatasi akses sessionStorage
    }
}

/**
 * Hapus seluruh draf lokal PT MAS dari sessionStorage (dipanggil saat logout).
 */
export function clearAllFormDrafts(): void {
    draftSessionEpoch += 1;
    bypassGuardUntil = Date.now() + 3000;
    activeDirtyGuards.clear();
    activeFlushers.clear();

    const storage = getSessionStorageSafe();
    if (!storage) {
        return;
    }

    try {
        const keysToRemove: string[] = [];
        for (let index = 0; index < storage.length; index += 1) {
            const key = storage.key(index);
            if (key && key.startsWith(DRAFT_STORAGE_PREFIX)) {
                keysToRemove.push(key);
            }
        }
        keysToRemove.forEach((key) => storage.removeItem(key));
    } catch {
        // Abaikan jika browser membatasi akses sessionStorage
    }
}

function useUnsavedChangesWithId(
    guardId: symbol,
    dirty: boolean,
    message = DEFAULT_UNSAVED_MESSAGE,
): void {
    useEffect(() => {
        ensureGlobalGuardListeners();

        if (dirty) {
            activeDirtyGuards.set(guardId, message);
        } else {
            activeDirtyGuards.delete(guardId);
        }

        return () => {
            activeDirtyGuards.delete(guardId);
        };
    }, [guardId, dirty, message]);
}

/**
 * Guard global perubahan belum tersimpan untuk navigasi Inertia GET, refresh,
 * dan tutup tab tanpa memblokir pengiriman form (POST/PUT/PATCH/DELETE).
 */
export function useUnsavedChanges(
    dirty: boolean,
    message = DEFAULT_UNSAVED_MESSAGE,
): void {
    const guardIdRef = useRef<symbol | null>(null);
    if (!guardIdRef.current) {
        guardIdRef.current = Symbol('unsaved-changes-guard');
    }

    useUnsavedChangesWithId(guardIdRef.current, dirty, message);
}

/**
 * Autosave draf formulir ke sessionStorage per akun & peran, pulihkan otomatis
 * saat pengguna kembali/refresh, dan pasang guard perubahan belum disimpan.
 */
export function useFormDraft<T>({
    key,
    data,
    dirty,
    restore,
    enabled = true,
    hasFiles = false,
    version,
    debounceMs = DEFAULT_DEBOUNCE_MS,
    ttlMs = DEFAULT_TTL_MS,
    onDiscard,
}: UseFormDraftOptions<T>): UseFormDraftResult {
    const pageProps = usePage().props as {
        auth?: { user?: { id?: number; role?: UserRole } | null };
    };
    const userId =
        pageProps.auth?.user?.id != null
            ? String(pageProps.auth.user.id)
            : 'guest';
    const role = pageProps.auth?.user?.role ?? 'guest';

    const normalizedVersion =
        version === undefined || version === null ? null : String(version);
    const storageKey = `${DRAFT_STORAGE_PREFIX}${userId}:${role}:${key}`;
    const hydrationSignature = `${storageKey}::${normalizedVersion ?? ''}`;

    const [restored, setRestored] = useState(false);
    const [restoredHasFiles, setRestoredHasFiles] = useState(false);
    const [guardSuppressed, setGuardSuppressed] = useState(false);

    const flusherIdRef = useRef<symbol | null>(null);
    if (!flusherIdRef.current) {
        flusherIdRef.current = Symbol('form-draft-flusher');
    }
    const guardIdRef = useRef<symbol | null>(null);
    if (!guardIdRef.current) {
        guardIdRef.current = Symbol('form-draft-guard');
    }

    const restoreRef = useRef(restore);
    restoreRef.current = restore;

    const onDiscardRef = useRef(onDiscard);
    onDiscardRef.current = onDiscard;

    const hydratedSignatureRef = useRef<string | null>(null);
    const initialSnapshotRef = useRef<T | null>(null);
    const pendingRestoreSyncRef = useRef(false);
    const suppressedByClearRef = useRef(false);
    const lastSerializedRef = useRef<string | null>(null);
    const mountEpochRef = useRef(draftSessionEpoch);

    const latestRef = useRef({
        enabled,
        dirty,
        data,
        storageKey,
        userId,
        role,
        normalizedVersion,
        hasFiles,
        ttlMs,
        hydrationSignature,
    });
    latestRef.current = {
        enabled,
        dirty,
        data,
        storageKey,
        userId,
        role,
        normalizedVersion,
        hasFiles,
        ttlMs,
        hydrationSignature,
    };

    const writeDraftNow = useCallback(() => {
        if (mountEpochRef.current !== draftSessionEpoch) {
            return;
        }
        const current = latestRef.current;
        if (
            !current.enabled ||
            !current.dirty ||
            suppressedByClearRef.current ||
            hydratedSignatureRef.current !== current.hydrationSignature
        ) {
            return;
        }

        const storage = getSessionStorageSafe();
        if (!storage) {
            return;
        }

        const sanitizedData = sanitizeValue(current.data, current.role) as T;
        const envelope: DraftEnvelope<T> = {
            v: 1,
            userId: current.userId,
            role: current.role,
            version: current.normalizedVersion,
            hasFiles: Boolean(current.hasFiles),
            savedAt: Date.now(),
            expiresAt: Date.now() + current.ttlMs,
            data: sanitizedData,
        };

        const serialized = safeStringify(envelope);
        if (!serialized) {
            return;
        }

        try {
            storage.setItem(current.storageKey, serialized);
        } catch {
            // Abaikan QuotaExceededError / private browsing restriction
        }
    }, []);

    const removeDraftFromStorage = useCallback((targetKey: string) => {
        const storage = getSessionStorageSafe();
        if (!storage) {
            return;
        }

        try {
            storage.removeItem(targetKey);
        } catch {
            // Abaikan error storage
        }
    }, []);

    const clearDraft = useCallback(() => {
        suppressedByClearRef.current = true;
        pendingRestoreSyncRef.current = false;
        activeDirtyGuards.delete(guardIdRef.current!);
        setRestored(false);
        setRestoredHasFiles(false);
        setGuardSuppressed(true);
        removeDraftFromStorage(latestRef.current.storageKey);
    }, [removeDraftFromStorage]);

    const discardDraft = useCallback(() => {
        clearDraft();
        if (onDiscardRef.current) {
            onDiscardRef.current();
            return;
        }
        if (initialSnapshotRef.current !== null) {
            restoreRef.current(
                cloneSerializable(
                    initialSnapshotRef.current,
                    latestRef.current.role,
                ),
            );
        }
    }, [clearDraft]);

    // 1. Pulihkan draf saat form dibuka (sekali per key + version)
    useEffect(() => {
        if (!enabled) {
            setRestored(false);
            setRestoredHasFiles(false);
            return;
        }

        if (hydratedSignatureRef.current === hydrationSignature) {
            return;
        }

        initialSnapshotRef.current = cloneSerializable(data, role);
        lastSerializedRef.current = safeStringify(initialSnapshotRef.current);
        suppressedByClearRef.current = false;
        setGuardSuppressed(false);

        const storage = getSessionStorageSafe();
        if (!storage) {
            hydratedSignatureRef.current = hydrationSignature;
            return;
        }

        try {
            const raw = storage.getItem(storageKey);
            if (!raw) {
                hydratedSignatureRef.current = hydrationSignature;
                return;
            }

            const parsed = JSON.parse(raw) as Partial<DraftEnvelope<T>>;
            const isValidEnvelope =
                parsed &&
                parsed.v === 1 &&
                parsed.userId === userId &&
                parsed.role === role &&
                typeof parsed.expiresAt === 'number' &&
                parsed.expiresAt > Date.now() &&
                (parsed.version ?? null) === normalizedVersion &&
                'data' in parsed;

            if (!isValidEnvelope) {
                storage.removeItem(storageKey);
                hydratedSignatureRef.current = hydrationSignature;
                return;
            }

            const sanitizedSaved = sanitizeValue(parsed.data, role) as T;
            hydratedSignatureRef.current = hydrationSignature;
            pendingRestoreSyncRef.current = true;
            setRestored(true);
            setRestoredHasFiles(Boolean(hasFiles || parsed.hasFiles));
            restoreRef.current(sanitizedSaved);
        } catch {
            removeDraftFromStorage(storageKey);
            hydratedSignatureRef.current = hydrationSignature;
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [enabled, hydrationSignature, storageKey, userId, role, normalizedVersion]);

    // 2. Aktifkan kembali autosave/guard setelah pengguna mengedit lagi pasca clearDraft()
    useEffect(() => {
        const serialized = safeStringify(sanitizeValue(data, role));
        if (suppressedByClearRef.current) {
            if (!dirty) {
                suppressedByClearRef.current = false;
                setGuardSuppressed(false);
            } else if (
                serialized !== null &&
                lastSerializedRef.current !== null &&
                serialized !== lastSerializedRef.current
            ) {
                suppressedByClearRef.current = false;
                setGuardSuppressed(false);
            }
        }
        if (serialized !== null) {
            lastSerializedRef.current = serialized;
        }
    }, [data, dirty, role]);

    // 3. Autosave ter-debounce saat dirty + bersihkan saat kembali bersih
    useEffect(() => {
        if (
            !enabled ||
            hydratedSignatureRef.current !== hydrationSignature
        ) {
            return;
        }

        if (dirty) {
            pendingRestoreSyncRef.current = false;
            if (suppressedByClearRef.current) {
                return;
            }

            const timer = window.setTimeout(() => {
                writeDraftNow();
            }, debounceMs);

            return () => window.clearTimeout(timer);
        }

        if (pendingRestoreSyncRef.current) {
            pendingRestoreSyncRef.current = false;
            return;
        }

        removeDraftFromStorage(storageKey);
    }, [
        enabled,
        dirty,
        data,
        debounceMs,
        hydrationSignature,
        storageKey,
        writeDraftNow,
        removeDraftFromStorage,
    ]);

    // 4. Daftarkan flusher sinkron untuk beforeunload / pagehide / popstate / router.before / unmount
    useEffect(() => {
        ensureGlobalGuardListeners();
        const flusherId = flusherIdRef.current!;
        activeFlushers.set(flusherId, writeDraftNow);

        return () => {
            writeDraftNow();
            activeFlushers.delete(flusherId);
        };
    }, [writeDraftNow]);

    // 5. Guard perubahan belum tersimpan
    useUnsavedChangesWithId(
        guardIdRef.current,
        Boolean(enabled && dirty && !guardSuppressed),
    );

    const notice = useMemo<ReactNode>(() => {
        if (!enabled || !restored) {
            return null;
        }

        return (
            <div
                role="status"
                aria-live="polite"
                data-draft-notice={key}
                className="mb-4 flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-info-border bg-info-bg px-4 py-3 text-xs text-info-text"
            >
                <div className="flex min-w-0 items-start gap-2">
                    <Icon
                        name="info"
                        className="mt-0.5 h-4 w-4 shrink-0 text-primary-dark"
                    />
                    <p className="min-w-0 leading-relaxed">
                        <strong className="font-semibold">
                            Draf lokal dipulihkan.
                        </strong>{' '}
                        Isian yang belum sempat disimpan telah dikembalikan dari
                        sesi tab ini.
                        {restoredHasFiles &&
                            ' Jika sebelumnya Anda memilih berkas unggahan, pilih ulang berkas sebelum mengirim.'}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={discardDraft}
                    className="inline-flex min-h-8 shrink-0 items-center rounded-lg border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-1"
                >
                    Buang draf
                </button>
            </div>
        );
    }, [enabled, restored, restoredHasFiles, key, discardDraft]);

    return {
        clearDraft,
        discardDraft,
        restored,
        notice,
    };
}
