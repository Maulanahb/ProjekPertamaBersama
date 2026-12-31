import { router, useForm, usePage } from "@inertiajs/react";
import { useEffect, useMemo, useState, type FormEvent } from "react";
import { DateInput, RequiredFieldsLegend } from "@/Components/Forms/FormInputs";
import AppLink from "@/Components/Navigation/AppLink";
import Pagination from "@/Components/Tables/Pagination";
import Badge from "@/Components/Ui/Badge";
import Button from "@/Components/Ui/Button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from "@/Components/Ui/Dialog";
import Icon from "@/Components/Ui/Icon";
import ErpLayout from "@/Layouts/ErpLayout";
import { getOrderIntakeStatus } from "@/lib/statuses";
import {
    formatCompactDate,
    formatCompactDateTime,
    formatPurposeCode,
} from "@/lib/units";
import { useFormDraft } from "@/lib/useFormDraft";
import type { Paginated } from "@/types/pagination";
import type { OrderIntakeRow, PtMasCustomerOption } from "@/types/ptmas";

type IntakePagination = Omit<Paginated<OrderIntakeRow>, "data">;

interface Props {
    today?: string;
    intakes: OrderIntakeRow[];
    pagination?: IntakePagination;
    customers: PtMasCustomerOption[];
    geminiEnabled: boolean;
    demoPresetsEnabled?: boolean;
    filters: {
        status: string;
        overdue?: boolean;
        search?: string;
        customer_id?: string;
        sort?: string;
        dir?: string;
        view?: string;
    };
    stats: {
        needs_review: number;
        approved: number;
        rejected: number;
    };
}

const SOURCE_LABELS: Record<string, string> = {
    pdf: "PDF / Surat PO",
    image: "Foto / Gambar",
    text: "Teks WA",
    excel: "Excel (.xlsx)",
    csv: "CSV",
    portal: "Portal RS",
    api: "API RS",
    manual: "Manual",
};

const SORT_OPTIONS = [
    { value: "latest:desc", label: "Terbaru masuk" },
    { value: "latest:asc", label: "Terlama masuk" },
    { value: "delivery_date:asc", label: "Jadwal kirim terdekat" },
    { value: "delivery_date:desc", label: "Jadwal kirim terjauh" },
    { value: "customer:asc", label: "Rumah sakit (A-Z)" },
    { value: "status:asc", label: "Status" },
];

const DEMO_PRESETS = [
    {
        key: "pdf_pasuruan",
        title: "RSUD Bangil Pasuruan",
        badge: "PDF",
        desc: "PO PDF dengan selisih harga lama sawi & gurami",
    },
    {
        key: "image_malang",
        title: "RS Saiful Anwar Malang",
        badge: "FOTO",
        desc: "Foto catatan dapur + auto-alias selada keriting",
    },
    {
        key: "text_kepanjen",
        title: "RS Wava Husada Kepanjen",
        badge: "TEKS WA",
        desc: "Pesan grup WA desimal + item non-katalog",
    },
    {
        key: "excel_bali",
        title: "RS Kasih Ibu Denpasar",
        badge: "EXCEL",
        desc: "Rekap spreadsheet + harga kontrak khusus Bali",
    },
];

export default function OrderIntakesIndex({
    today,
    intakes,
    pagination,
    customers,
    geminiEnabled,
    demoPresetsEnabled = false,
    filters,
    stats,
}: Props) {
    const { auth } = usePage().props;
    const canAccessWarehouse = Boolean(auth.permissions?.["warehouse.access"]);
    const [loadingPreset, setLoadingPreset] = useState<string | null>(null);
    const [createOpen, setCreateOpen] = useState(() => {
        if (typeof window === 'undefined') {
            return false;
        }
        return new URLSearchParams(window.location.search).get('create') === '1';
    });
    const [manualSubmitting, setManualSubmitting] = useState(false);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const [searchInput, setSearchInput] = useState(filters.search ?? "");

    useEffect(() => {
        setSearchInput(filters.search ?? "");
    }, [filters.search]);

    const currentSortKey = `${filters.sort || "latest"}:${filters.dir || (filters.sort === "customer" ? "asc" : "desc")}`;

    const reviewHref = (intakeId: number): string => {
        const params = new URLSearchParams();
        const allowedStatuses = new Set([
            "all",
            "needs_review",
            "approved",
            "rejected",
        ]);
        const allowedSorts = new Set([
            "latest",
            "delivery_date",
            "customer",
            "status",
        ]);
        const allowedDirs = new Set(["asc", "desc"]);

        if (filters.status && allowedStatuses.has(filters.status)) {
            params.set("status", filters.status);
        }
        if (filters.overdue) {
            params.set("overdue", "1");
        }
        const search = (filters.search ?? "").trim();
        if (search !== "") {
            params.set("search", search.slice(0, 120));
        }
        const customerId = (filters.customer_id ?? "").trim();
        if (/^\d+$/.test(customerId) && Number(customerId) > 0) {
            params.set("customer_id", customerId);
        }
        const sort =
            filters.sort && allowedSorts.has(filters.sort)
                ? filters.sort
                : "latest";
        const defaultDir = sort === "customer" ? "asc" : "desc";
        const dir =
            filters.dir && allowedDirs.has(filters.dir)
                ? filters.dir
                : defaultDir;
        if (sort !== "latest" || dir !== "desc") {
            params.set("sort", sort);
            params.set("dir", dir);
        }
        if (filters.view === "all") {
            params.set("view", "all");
        }
        if (pagination && pagination.current_page > 1) {
            params.set("page", String(pagination.current_page));
        }

        const qs = params.toString();
        return qs
            ? `/order-intakes/${intakeId}/review?${qs}`
            : `/order-intakes/${intakeId}/review`;
    };

    const applyFilters = (
        patch: Partial<{
            status: string;
            overdue: boolean;
            search: string;
            customer_id: string;
            sort: string;
            dir: string;
            view: string;
        }>,
    ) => {
        const nextStatus = patch.status ?? filters.status ?? "needs_review";
        const nextOverdue = patch.overdue ?? Boolean(filters.overdue);
        const nextSearch = (patch.search ?? searchInput).trim();
        const nextCustomer = patch.customer_id ?? filters.customer_id ?? "";
        const nextSort =
            patch.sort ??
            filters.sort ??
            (nextOverdue ? "delivery_date" : "latest");
        const nextDir =
            patch.dir ??
            filters.dir ??
            (nextSort === "customer" ||
            (nextOverdue && nextSort === "delivery_date")
                ? "asc"
                : "desc");
        const nextView = patch.view ?? filters.view ?? "preview";

        const query: Record<string, string> = { status: nextStatus };
        if (nextOverdue) query.overdue = "1";
        if (nextView === "all") query.view = "all";
        if (nextSearch !== "") query.search = nextSearch;
        if (nextCustomer !== "") query.customer_id = nextCustomer;
        if (nextSort !== "latest" || nextDir !== "desc") {
            query.sort = nextSort;
            query.dir = nextDir;
        }

        router.get("/order-intakes", query, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleSearchSubmit = (e: FormEvent) => {
        e.preventDefault();
        applyFilters({ search: searchInput });
    };

    const hasActiveExtraFilters =
        Boolean(filters.overdue) ||
        Boolean((filters.search ?? "").trim()) ||
        Boolean(filters.customer_id) ||
        (filters.sort && filters.sort !== "latest") ||
        (filters.dir && filters.dir !== "desc");

    const form = useForm<{
        customer_id: string;
        source_type: string;
        delivery_date: string;
        nota_category: string;
        raw_text: string;
        file: File | null;
        notes: string;
    }>({
        customer_id: "",
        source_type: "excel",
        delivery_date: "",
        nota_category: "",
        raw_text: "",
        file: null,
        notes: "",
    });

    const manualDraftData = useMemo(
        () => ({
            customer_id: form.data.customer_id,
            source_type: form.data.source_type,
            delivery_date: form.data.delivery_date,
            nota_category: form.data.nota_category,
            raw_text: form.data.raw_text,
            notes: form.data.notes,
        }),
        [
            form.data.customer_id,
            form.data.source_type,
            form.data.delivery_date,
            form.data.nota_category,
            form.data.raw_text,
            form.data.notes,
        ],
    );

    const manualDraftDirty =
        manualDraftData.customer_id !== "" ||
        manualDraftData.source_type !== "excel" ||
        manualDraftData.delivery_date !== "" ||
        manualDraftData.nota_category !== "" ||
        manualDraftData.raw_text !== "" ||
        manualDraftData.notes !== "";

    const {
        clearDraft: clearManualDraft,
        restored: manualDraftRestored,
        notice: manualDraftNotice,
    } = useFormDraft<typeof manualDraftData>({
        key: "order-intake:manual-create",
        data: manualDraftData,
        dirty: manualDraftDirty,
        hasFiles: true,
        restore: (saved) => {
            if (!saved || typeof saved !== "object") {
                return;
            }
            form.setData((prev) => ({
                ...prev,
                customer_id:
                    typeof saved.customer_id === "string"
                        ? saved.customer_id
                        : prev.customer_id,
                source_type:
                    typeof saved.source_type === "string"
                        ? saved.source_type
                        : prev.source_type,
                delivery_date:
                    typeof saved.delivery_date === "string"
                        ? saved.delivery_date
                        : prev.delivery_date,
                nota_category:
                    typeof saved.nota_category === "string"
                        ? saved.nota_category
                        : prev.nota_category,
                raw_text:
                    typeof saved.raw_text === "string"
                        ? saved.raw_text
                        : prev.raw_text,
                notes:
                    typeof saved.notes === "string" ? saved.notes : prev.notes,
                file: prev.file,
            }));
        },
        onDiscard: () => {
            form.reset();
        },
    });

    const hospitalCode = customers.find(
        (customer) => String(customer.id) === form.data.customer_id,
    )?.nota_code;
    const numberPattern =
        hospitalCode && today
            ? `PO-01${today.slice(5, 7)}${today.slice(2, 4)}-${hospitalCode.toUpperCase()}`
            : null;

    const handleFileChange = (file: File | null) => {
        form.setData("file", file);
        if (!file) return;
        const ext = file.name.split(".").pop()?.toLowerCase() ?? "";
        if (ext === "pdf") form.setData("source_type", "pdf");
        else if (["jpg", "jpeg", "png", "webp"].includes(ext))
            form.setData("source_type", "image");
        else if (ext === "csv") form.setData("source_type", "csv");
        else form.setData("source_type", "excel");
    };

    const isSubmitting = form.processing || manualSubmitting;
    const mode = form.data.source_type === "text" ? "text" : "file";
    const manualReason = isSubmitting
        ? "PO sedang diproses."
        : !customers.length
          ? "Belum ada rumah sakit aktif."
          : !form.data.customer_id
            ? "Pilih rumah sakit pengirim terlebih dahulu."
            : "";
    const processReason =
        manualReason ||
        (mode === "file"
            ? !form.data.file && "Pilih berkas PO untuk diproses."
            : !form.data.raw_text.trim() &&
              "Tempel pesan WhatsApp untuk diproses.");

    const formErrorEntries = Object.entries(form.errors).filter(
        (entry): entry is [string, string] =>
            typeof entry[1] === "string" && entry[1].trim() !== "",
    );
    const bannerErrors = Array.from(
        new Set([
            ...(submitError ? [submitError] : []),
            ...formErrorEntries.map(([, msg]) => msg),
        ]),
    );

    const handleHttpException = (response?: { status?: number }) => {
        const status = response?.status ?? 0;
        setSubmitError(
            status === 419
                ? "Sesi halaman kedaluwarsa. Muat ulang halaman lalu coba lagi."
                : `Gagal memproses PO (status ${status || "server"}). Coba lagi atau muat ulang halaman.`,
        );
        return false;
    };

    const handleNetworkError = () => {
        setSubmitError(
            "Koneksi ke server terputus saat membuat PO. Periksa koneksi lalu coba lagi.",
        );
        return false;
    };

    const focusFirstFieldError = (errors: Record<string, string>) => {
        const firstFieldId = errors.customer_id
            ? "po-customer"
            : errors.delivery_date
              ? "po-delivery"
              : errors.nota_category
                ? "po-nota-category"
                : errors.raw_text
                  ? "po-message"
                  : errors.file
                    ? "po-file"
                    : null;
        if (firstFieldId) {
            document.getElementById(firstFieldId)?.focus();
        }
    };

    const handleManualSubmit = () => {
        if (isSubmitting || !customers.length) return;
        if (!form.data.customer_id) {
            form.setError(
                "customer_id",
                "Pilih rumah sakit pengirim terlebih dahulu.",
            );
            document.getElementById("po-customer")?.focus();
            return;
        }
        setSubmitError(null);
        setManualSubmitting(true);
        form.clearErrors();
        router.post(
            "/order-intakes",
            {
                customer_id: form.data.customer_id,
                source_type: "manual",
                delivery_date: form.data.delivery_date || null,
                nota_category: form.data.nota_category.trim() || null,
            },
            {
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } })
                        .flash;
                    if (!flash?.error) {
                        clearManualDraft();
                    } else {
                        setSubmitError(flash.error);
                    }
                },
                onError: (errors) => {
                    Object.entries(errors).forEach(([field, message]) => {
                        form.setError(
                            field as keyof typeof form.data,
                            String(message),
                        );
                    });
                    const firstMsg = Object.values(errors).find(
                        (msg) => typeof msg === "string" && msg.trim() !== "",
                    );
                    if (firstMsg) {
                        setSubmitError(String(firstMsg));
                    } else {
                        setSubmitError(
                            "PO gagal dibuat. Periksa kembali isian formulir.",
                        );
                    }
                    focusFirstFieldError(errors);
                },
                onHttpException: handleHttpException,
                onNetworkError: handleNetworkError,
                onFinish: () => {
                    setManualSubmitting(false);
                },
            },
        );
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (processReason) return;
        setSubmitError(null);
        form.transform((data) => ({
            ...data,
            raw_text: mode === "text" ? data.raw_text : "",
            nota_category: data.nota_category.trim() || null,
        }));
        form.post("/order-intakes", {
            forceFormData: true,
            onSuccess: (page) => {
                const flash = (page.props as { flash?: { error?: string } })
                    .flash;
                if (!flash?.error) {
                    clearManualDraft();
                } else {
                    setSubmitError(flash.error);
                }
            },
            onError: (errors) => {
                const firstMsg = Object.values(errors).find(
                    (msg) => typeof msg === "string" && msg.trim() !== "",
                );
                if (firstMsg) {
                    setSubmitError(String(firstMsg));
                } else {
                    setSubmitError(
                        "PO gagal diproses. Periksa kembali isian formulir.",
                    );
                }
                focusFirstFieldError(errors);
            },
            onHttpException: handleHttpException,
            onNetworkError: handleNetworkError,
        });
    };

    const runDemoPreset = (presetKey: string) => {
        setLoadingPreset(presetKey);
        router.post(
            "/order-intakes/demo-preset",
            { preset: presetKey },
            { onFinish: () => setLoadingPreset(null) },
        );
    };

    const paginatedData: Paginated<OrderIntakeRow> | null = pagination
        ? { ...pagination, data: intakes }
        : null;

    return (
        <ErpLayout title="Antrean Pesanan Masuk">
            {/* Header + 3 Kartu Ringkas di Pojok Kanan Atas */}
            <div className="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div className="min-w-0">
                    <p className="text-[11px] font-bold uppercase tracking-wider text-primary">
                        Pesanan Masuk Rumah Sakit · PT MAS
                    </p>
                    <h1 className="mt-1 text-2xl font-bold tracking-tight text-ink">
                        Antrean Pesanan Masuk
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Tinjau antrean pesanan dari rumah sakit sebelum
                        diproses, atau tambahkan pesanan baru.
                    </p>
                </div>

                <div className="flex flex-wrap items-stretch gap-3 lg:shrink-0 lg:justify-end">
                    <div className="grid w-full grid-cols-3 gap-3.5 sm:w-auto">
                        {[
                            {
                                status: "needs_review",
                                label: "Perlu Tinjau",
                                value: stats.needs_review,
                                note: "menunggu review",
                                color: "text-[#8B5E4A]",
                            },
                            {
                                status: "approved",
                                label: "Pesanan",
                                value: stats.approved,
                                note: "nota dibuat",
                                color: "text-[#1F6F5C]",
                            },
                            {
                                status: "rejected",
                                label: "Ditolak",
                                value: stats.rejected,
                                note: "arsip duplikat",
                                color: "text-ink",
                            },
                        ].map((item) => {
                            const active =
                                filters.status === item.status &&
                                filters.view === "all";
                            return (
                                <button
                                    key={item.label}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() =>
                                        applyFilters({
                                            status: item.status,
                                            view: "all",
                                        })
                                    }
                                    className={`min-w-0 rounded-xl border bg-white px-3 py-3 text-left transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:min-w-[162px] sm:px-[18px] ${
                                        active
                                            ? "border-primary ring-1 ring-primary/25"
                                            : "border-outline hover:border-primary/50"
                                    }`}
                                >
                                    <p className="text-[13px] font-bold uppercase tracking-wide text-muted">
                                        {item.label}
                                    </p>
                                    <div className="mt-1 flex flex-wrap items-baseline gap-x-2.5">
                                        <span
                                            className={`text-2xl font-semibold tabular-nums ${item.color}`}
                                        >
                                            {item.value}
                                        </span>
                                        <span className="text-[13px] text-muted">
                                            {item.note}
                                        </span>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>


            {!createOpen && manualDraftRestored && (
                <div className="mb-4">
                    {manualDraftNotice}
                    <button
                        type="button"
                        onClick={() => setCreateOpen(true)}
                        className="mt-1 inline-flex min-h-8 items-center gap-1.5 rounded-full border border-primary bg-white px-3.5 py-1 text-xs font-semibold text-primary hover:bg-primary-soft/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-1"
                    >
                        <Icon name="plus" className="h-3.5 w-3.5" />
                        <span>Lanjutkan Formulir Pesanan</span>
                    </button>
                </div>
            )}

            {filters.overdue && (
                <div
                    role="status"
                    className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-xs text-danger-text"
                >
                    <span className="font-semibold">
                        Menampilkan PO masuk yang melewati jadwal kirim
                        (diurutkan dari yang paling terlambat).
                    </span>
                    <button
                        type="button"
                        onClick={() =>
                            applyFilters({
                                overdue: false,
                                sort: "latest",
                                dir: "desc",
                            })
                        }
                        className="inline-flex min-h-8 items-center rounded-full border border-danger-text bg-white px-3.5 py-1 font-semibold text-danger-text hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Tampilkan Semua Antrean
                    </button>
                </div>
            )}

            {/* Daftar Antrean Pesanan (Prioritas Utama) */}
            <div className="overflow-hidden rounded-[20px] border border-line bg-white">
                <div className="flex flex-col gap-4 border-b border-line px-4 py-4 sm:px-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h2 className="text-lg font-bold text-ink">
                                Antrean Pesanan
                            </h2>
                            {pagination && (
                                <span className="inline-flex items-center rounded-full bg-lime-pill px-2.5 py-0.5 text-xs font-semibold text-lime-ink tabular-nums">
                                    {`${pagination.total} PO`}
                                </span>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => setCreateOpen(true)}
                                className="h-10! rounded-full! bg-pine-dark! px-5! text-[13px]! text-white! hover:bg-pine-mid! cursor-pointer"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                <span>Unggah / Input PO</span>
                            </Button>
                            {canAccessWarehouse ? (
                                <AppLink
                                    href={
                                        filters.customer_id
                                            ? `/shopping-list?customer_id=${encodeURIComponent(filters.customer_id)}`
                                            : "/shopping-list"
                                    }
                                    routeName="shopping-list.index"
                                    className="inline-flex h-10 items-center gap-2 rounded-full border border-line bg-white px-5 text-[13px] font-semibold text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                >
                                    <span>Lanjut ke Belanja &amp; Packing</span>
                                    <Icon name="arrow-right" className="h-4 w-4" />
                                </AppLink>
                            ) : (
                                <AppLink
                                    href={
                                        filters.customer_id
                                            ? `/supply-orders?tab=nota&customer_id=${encodeURIComponent(filters.customer_id)}`
                                            : "/supply-orders?tab=nota"
                                    }
                                    routeName="supply-orders.index"
                                    className="inline-flex h-10 items-center gap-2 rounded-full border border-line bg-white px-5 text-[13px] font-semibold text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                >
                                    <span>Buka Nota Harian</span>
                                    <Icon name="arrow-right" className="h-4 w-4" />
                                </AppLink>
                            )}
                        </div>
                    </div>

                    <div
                        className="flex flex-wrap items-center gap-2.5"
                        role="group"
                        aria-label="Filter status antrean PO"
                    >
                        {[
                            { value: "all", label: "Semua" },
                            { value: "needs_review", label: "Perlu Ditinjau" },
                            { value: "approved", label: "Masuk Pesanan" },
                            { value: "rejected", label: "Ditolak" },
                        ].map((item) => {
                            const active = filters.status === item.value;

                            return (
                                <button
                                    key={item.value}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() =>
                                        applyFilters({ status: item.value })
                                    }
                                    className={`h-9 rounded-full border px-4 text-[13px] transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50 ${
                                        active
                                            ? "border-pine-dark bg-pine-dark font-semibold text-white"
                                            : "border-line bg-white font-medium text-muted hover:bg-surface-low hover:text-ink"
                                    }`}
                                >
                                    {item.label}
                                </button>
                            );
                        })}
                    </div>

                    <search>
                        <form
                            onSubmit={handleSearchSubmit}
                            className="flex flex-wrap items-center gap-3.5"
                            aria-label="Pencarian dan penyaringan antrean PO"
                        >
                            <div className="relative min-w-[240px] flex-1">
                                <label
                                    htmlFor="intake-search"
                                    className="sr-only"
                                >
                                    Cari nomor PO, rumah sakit, berkas, atau
                                    peruntukan
                                </label>
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                                />
                                <input
                                    id="intake-search"
                                    type="search"
                                    value={searchInput}
                                    onChange={(e) =>
                                        setSearchInput(e.target.value)
                                    }
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    placeholder="Cari No. PO, rumah sakit, nota, atau berkas..."
                                    className="h-11 w-full rounded-full border border-line bg-white pl-12 pr-4 text-[13px] text-ink focus:border-sage-teal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                />
                            </div>

                            <div className="w-full sm:w-[260px]">
                                <label
                                    htmlFor="intake-filter-customer"
                                    className="sr-only"
                                >
                                    Filter rumah sakit
                                </label>
                                <select
                                    id="intake-filter-customer"
                                    value={filters.customer_id ?? ""}
                                    onChange={(e) =>
                                        applyFilters({
                                            customer_id: e.target.value,
                                        })
                                    }
                                    className="h-11 w-full rounded-full border border-line bg-white pl-5 pr-9 text-[13px] text-ink focus:border-sage-teal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                >
                                    <option value="">Semua Rumah Sakit</option>
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.nota_code
                                                ? `${c.nota_code} · ${c.name}`
                                                : c.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="w-full sm:w-[170px]">
                                <label
                                    htmlFor="intake-sort"
                                    className="sr-only"
                                >
                                    Urutkan daftar PO
                                </label>
                                <select
                                    id="intake-sort"
                                    value={currentSortKey}
                                    onChange={(e) => {
                                        const [nextSort, nextDir] =
                                            e.target.value.split(":");
                                        applyFilters({
                                            sort: nextSort,
                                            dir: nextDir,
                                        });
                                    }}
                                    className="h-11 w-full rounded-full border border-line bg-white pl-5 pr-9 text-[13px] text-ink focus:border-sage-teal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                >
                                    {SORT_OPTIONS.map((opt) => (
                                        <option
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="flex items-center gap-2">
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    size="sm"
                                    className="h-11! rounded-full! border-line! bg-surface-low! px-6! text-[13px]! font-semibold! text-pine-dark! hover:bg-surface-dim!"
                                >
                                    Cari
                                </Button>
                                {hasActiveExtraFilters && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="h-11! rounded-full! px-5! text-[13px]!"
                                        onClick={() => {
                                            setSearchInput("");
                                            router.get(
                                                "/order-intakes",
                                                {
                                                    status:
                                                        filters.status ||
                                                        "needs_review",
                                                    ...(filters.view === "all"
                                                        ? { view: "all" }
                                                        : {}),
                                                },
                                                {
                                                    preserveState: true,
                                                    preserveScroll: true,
                                                },
                                            );
                                        }}
                                    >
                                        Reset
                                    </Button>
                                )}
                            </div>
                        </form>
                    </search>
                </div>

                {/* Desktop Table */}
                <div
                    role="region"
                    aria-label="Daftar antrean pesanan masuk"
                    tabIndex={0}
                    className="hidden overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary md:block"
                >
                    <table className="w-full min-w-[780px] text-left text-sm">
                        <thead>
                            <tr>
                                <th scope="col" className="px-4 py-3">
                                    Rumah Sakit
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Format &amp; Sumber
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    No. PO &amp; Peruntukan
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Tgl Kirim
                                </th>
                                <th
                                    scope="col"
                                    className="px-4 py-3 text-right"
                                >
                                    Baris
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Status
                                </th>
                                <th
                                    scope="col"
                                    className="px-4 py-3 text-right"
                                >
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {intakes.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-8 text-center text-sm text-muted"
                                    >
                                        {hasActiveExtraFilters
                                            ? "Tidak ada PO yang cocok dengan pencarian atau filter aktif."
                                            : "Belum ada PO di antrean ini. Unggah berkas PO atau tempel pesan WhatsApp."}
                                    </td>
                                </tr>
                            ) : (
                                intakes.map((row) => {
                                    const meta = getOrderIntakeStatus(
                                        row.status,
                                    );
                                    return (
                                        <tr
                                            key={row.id}
                                            className="hover:bg-slate-50/70"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-semibold text-ink">
                                                    {row.customer_name}
                                                </div>
                                                <div className="text-xs text-muted">
                                                    Diunggah:{" "}
                                                    {formatCompactDateTime(
                                                        row.created_at,
                                                    )}{" "}
                                                    · {row.uploader_name}
                                                </div>
                                                {row.has_review_draft &&
                                                    row.reviewer_name && (
                                                        <div className="mt-0.5 text-[11px] font-medium text-mas-green">
                                                            {`Draf disimpan: ${formatCompactDateTime(row.reviewed_at)} · ${row.reviewer_name}`}
                                                        </div>
                                                    )}
                                                {row.status === "approved" &&
                                                    row.approver_name && (
                                                        <div className="mt-0.5 text-[11px] font-medium text-emerald-700">
                                                            {`Disetujui: ${formatCompactDateTime(row.approved_at)} · ${row.approver_name}`}
                                                        </div>
                                                    )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="info">
                                                    {SOURCE_LABELS[
                                                        row.source_type
                                                    ] ?? row.source_type}
                                                </Badge>
                                                {row.original_filename && (
                                                    <div
                                                        className="mt-1 max-w-[180px] truncate font-mono text-[11px] text-muted"
                                                        title={
                                                            row.original_filename
                                                        }
                                                    >
                                                        {row.original_filename}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-ink">
                                                <div>
                                                    {row.external_po_number ||
                                                        row.po_number ||
                                                        "-"}
                                                </div>
                                                {row.external_po_number &&
                                                    row.po_number &&
                                                    row.po_number !==
                                                        row.external_po_number && (
                                                        <div className="text-[11px] text-muted">
                                                            {row.po_number}
                                                        </div>
                                                    )}
                                                <div className="mt-1 flex flex-wrap gap-1 font-sans">
                                                    {row.nota_category && (
                                                        <Badge variant="neutral">
                                                            {row.nota_category}
                                                        </Badge>
                                                    )}
                                                    {(row.split_orders_count ??
                                                        0) > 1 && (
                                                        <Badge variant="info">{`${row.split_orders_count} nota`}</Badge>
                                                    )}
                                                    {row.is_duplicate && (
                                                        <Badge variant="danger">
                                                            Indikasi Duplikat
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-ink tabular-nums">
                                                <div>
                                                    {formatCompactDate(
                                                        row.delivery_date,
                                                    )}
                                                </div>
                                                {row.document_order_date && (
                                                    <div className="text-[11px] text-muted">
                                                        {`Dok: ${formatCompactDate(row.document_order_date)}`}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold tabular-nums">
                                                {row.items_count}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-1">
                                                    {row.status === "needs_review" ? (
                                                        <span className="inline-flex items-center rounded-full border border-lime-soft/70 bg-lime-pill px-2.5 py-0.5 text-xs font-semibold text-lime-ink">
                                                            {meta.label}
                                                        </span>
                                                    ) : (
                                                        <Badge variant={meta.variant}>
                                                            {meta.label}
                                                        </Badge>
                                                    )}
                                                    {row.status ===
                                                        "needs_review" &&
                                                        row.has_review_draft && (
                                                            <Badge variant="info">{`Draf v${row.review_version ?? 1}`}</Badge>
                                                        )}
                                                </div>
                                                {row.order_number && (
                                                    <div className="mt-1 font-mono text-[11px] text-mas-green">
                                                        {row.order_number}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {row.status === "approved" &&
                                                row.supply_order_id ? (
                                                    <AppLink
                                                        href={`/supply-orders/${row.supply_order_id}`}
                                                        routeName="supply-orders.show"
                                                        className="inline-flex min-h-9 items-center rounded-full border border-line bg-white px-4 py-1.5 text-xs font-semibold text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                                    >
                                                        Lihat Pesanan &amp; Nota
                                                    </AppLink>
                                                ) : (
                                                    <AppLink
                                                        href={reviewHref(
                                                            row.id,
                                                        )}
                                                        routeName="order-intakes.review"
                                                        className="inline-flex min-h-9 items-center rounded-full bg-pine-dark px-5 py-2 text-xs font-semibold text-white transition-colors hover:bg-pine-mid focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                                    >
                                                        Tinjau Pesanan
                                                    </AppLink>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Mobile Stacked List (Direct action without horizontal table scrolling) */}
                <div className="divide-y divide-line md:hidden">
                    {intakes.length === 0 ? (
                        <div className="px-4 py-8 text-center text-sm text-muted">
                            {hasActiveExtraFilters
                                ? "Tidak ada PO yang cocok dengan pencarian atau filter aktif."
                                : "Belum ada PO di antrean ini. Unggah berkas PO atau tempel pesan WhatsApp."}
                        </div>
                    ) : (
                        intakes.map((row) => {
                            const meta = getOrderIntakeStatus(row.status);
                            return (
                                <article
                                    key={row.id}
                                    className="space-y-2.5 p-4"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-semibold text-ink">
                                                {row.customer_name}
                                            </p>
                                            <p className="font-mono text-xs text-muted">
                                                {row.external_po_number ||
                                                    row.po_number ||
                                                    `#${row.id}`}
                                            </p>
                                        </div>
                                        <Badge
                                            variant={meta.variant}
                                            className="shrink-0"
                                        >
                                            {meta.label}
                                        </Badge>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                        <Badge variant="info">
                                            {SOURCE_LABELS[row.source_type] ??
                                                row.source_type}
                                        </Badge>
                                        {row.status === "needs_review" &&
                                            row.has_review_draft && (
                                                <Badge variant="info">{`Draf v${row.review_version ?? 1}`}</Badge>
                                            )}
                                        {row.nota_category && (
                                            <Badge variant="neutral">
                                                {row.nota_category}
                                            </Badge>
                                        )}
                                        {row.is_duplicate && (
                                            <Badge variant="danger">
                                                Indikasi Duplikat
                                            </Badge>
                                        )}
                                        <span className="text-muted tabular-nums">{`${row.items_count} baris`}</span>
                                    </div>
                                    <div className="space-y-0.5 text-xs text-muted tabular-nums">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span>{`Kirim: ${formatCompactDate(row.delivery_date)}`}</span>
                                            <span>{`Diunggah: ${row.uploader_name} · ${formatCompactDateTime(row.created_at)}`}</span>
                                        </div>
                                        {row.has_review_draft &&
                                            row.reviewer_name && (
                                                <p className="text-[11px] font-medium text-mas-green">
                                                    {`Draf disimpan: ${row.reviewer_name} · ${formatCompactDateTime(row.reviewed_at)}`}
                                                </p>
                                            )}
                                        {row.status === "approved" &&
                                            row.approver_name && (
                                                <p className="text-[11px] font-medium text-emerald-700">
                                                    {`Disetujui: ${row.approver_name} · ${formatCompactDateTime(row.approved_at)}`}
                                                </p>
                                            )}
                                    </div>
                                    <div className="pt-1">
                                        {row.status === "approved" &&
                                        row.supply_order_id ? (
                                            <AppLink
                                                href={`/supply-orders/${row.supply_order_id}`}
                                                routeName="supply-orders.show"
                                                className="inline-flex min-h-10 w-full items-center justify-center rounded-full border border-line bg-white px-4 py-2 text-xs font-semibold text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                            >
                                                Lihat Pesanan &amp; Nota
                                            </AppLink>
                                        ) : (
                                            <AppLink
                                                href={reviewHref(row.id)}
                                                routeName="order-intakes.review"
                                                className="inline-flex min-h-10 w-full items-center justify-center rounded-full bg-pine-dark px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-pine-mid focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                            >
                                                Tinjau Pesanan
                                            </AppLink>
                                        )}
                                    </div>
                                </article>
                            );
                        })
                    )}
                </div>

                {filters.view === "all" ? (
                    paginatedData && <Pagination paginated={paginatedData} />
                ) : (
                    pagination &&
                    pagination.total > intakes.length && (
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line px-4 py-3 text-sm sm:px-6">
                            <span className="text-muted tabular-nums">
                                {`Menampilkan ${intakes.length} dari ${pagination.total} PO`}
                            </span>
                            <button
                                type="button"
                                onClick={() => applyFilters({ view: "all" })}
                                className="inline-flex min-h-8 items-center rounded px-1 font-semibold text-primary hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                            >
                                Lihat semua
                            </button>
                        </div>
                    )
                )}
            </div>

            <Dialog
                open={createOpen}
                onOpenChange={(open) => {
                    if (!isSubmitting) {
                        setCreateOpen(open);
                        if (!open) {
                            setSubmitError(null);
                        }
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                    <DialogTitle>Unggah / Input PO</DialogTitle>
                    <DialogDescription className="mt-1">
                        Pilih rumah sakit pengirim terlebih dahulu, lalu unggah berkas PO, tempel pesan WhatsApp, atau lanjutkan input manual.
                    </DialogDescription>

                    <div className="mt-4">{manualDraftNotice}</div>

                    <form onSubmit={handleSubmit} className="mt-4 space-y-5">
                        <RequiredFieldsLegend />

                        <fieldset className="space-y-3 rounded-xl border border-line bg-slate-50/50 p-4">
                            <legend className="px-1 text-xs font-bold uppercase tracking-wide text-primary">
                                Langkah 1: Pilih Rumah Sakit (Wajib)
                            </legend>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label
                                        htmlFor="po-customer"
                                        className="mb-1.5 block text-xs font-semibold text-ink"
                                    >
                                        Rumah Sakit Pengirim{" "}
                                        <span
                                            aria-hidden="true"
                                            className="text-danger-text"
                                        >
                                            *
                                        </span>
                                        <span className="sr-only">
                                            {" "}
                                            (wajib diisi)
                                        </span>
                                    </label>
                                    <select
                                        id="po-customer"
                                        value={form.data.customer_id}
                                        data-error="po-customer-error"
                                        aria-invalid={Boolean(form.errors.customer_id)}
                                        aria-describedby={form.errors.customer_id ? "po-customer-error" : !form.data.customer_id ? "po-customer-hint" : undefined}
                                        onChange={(e) => {
                                            setSubmitError(null);
                                            form.clearErrors("customer_id");
                                            form.setData(
                                                "customer_id",
                                                e.target.value,
                                            );
                                        }}
                                        className="w-full cursor-pointer rounded-[20px] border border-outline bg-white px-4 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary aria-[invalid=true]:border-danger-text"
                                        required
                                        aria-required="true"
                                    >
                                        <option value="">Pilih rumah sakit</option>
                                        {customers.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}{" "}
                                                {c.city ? `(${c.city})` : ""}
                                            </option>
                                        ))}
                                    </select>
                                    {!form.data.customer_id && !form.errors.customer_id && (
                                        <p id="po-customer-hint" className="mt-1 text-xs text-amber-800">
                                            Pilih rumah sakit sebelum memilih sumber PO atau memproses pesanan.
                                        </p>
                                    )}
                                    {form.errors.customer_id && (
                                        <p id="po-customer-error" role="alert" className="mt-1 text-xs font-medium text-red-600">
                                            {form.errors.customer_id}
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label
                                        htmlFor="po-delivery"
                                        className="mb-1.5 block text-xs font-semibold text-ink"
                                    >
                                        Tanggal Pengiriman
                                    </label>
                                    <DateInput
                                        id="po-delivery"
                                        value={form.data.delivery_date}
                                        aria-invalid={Boolean(
                                            form.errors.delivery_date,
                                        )}
                                        aria-describedby={
                                            form.errors.delivery_date
                                                ? "po-delivery-error"
                                                : undefined
                                        }
                                        onChange={(iso) => {
                                            setSubmitError(null);
                                            form.clearErrors("delivery_date");
                                            form.setData("delivery_date", iso);
                                        }}
                                        className="w-full rounded-lg border border-outline bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary aria-[invalid=true]:border-danger-text"
                                    />
                                    {form.errors.delivery_date && (
                                        <p
                                            id="po-delivery-error"
                                            role="alert"
                                            className="mt-1 text-xs font-medium text-red-600"
                                        >
                                            {form.errors.delivery_date}
                                        </p>
                                    )}
                                </div>
                            </div>
                        </fieldset>

                        <fieldset className="space-y-4 rounded-xl border border-line bg-white p-4">
                            <legend className="px-1 text-xs font-bold uppercase tracking-wide text-primary">
                                Langkah 2: Pilih Sumber PO
                            </legend>
                            <div className="grid gap-2 sm:grid-cols-2" role="group" aria-label="Pilih cara input sumber PO">
                                <button
                                    type="button"
                                    aria-pressed={mode === "file"}
                                    onClick={() => {
                                        if (form.data.source_type === "text")
                                            form.setData("source_type", "excel");
                                    }}
                                    className={`flex min-h-11 cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                        mode === "file"
                                            ? "border-primary bg-blue-50/70 ring-1 ring-primary"
                                            : "border-outline bg-white hover:bg-slate-50"
                                    }`}
                                >
                                    <Icon name="inbox" className={`mt-0.5 h-4 w-4 shrink-0 ${mode === "file" ? "text-primary" : "text-muted"}`} />
                                    <span>
                                        <span className="block text-xs font-bold text-ink">Upload File PO</span>
                                        <span className="block text-[11px] text-muted">PDF, Foto, Excel, atau CSV</span>
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={mode === "text"}
                                    onClick={() => {
                                        form.setData({
                                            ...form.data,
                                            source_type: "text",
                                            file: null,
                                        });
                                    }}
                                    className={`flex min-h-11 cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                        mode === "text"
                                            ? "border-primary bg-blue-50/70 ring-1 ring-primary"
                                            : "border-outline bg-white hover:bg-slate-50"
                                    }`}
                                >
                                    <Icon name="file" className={`mt-0.5 h-4 w-4 shrink-0 ${mode === "text" ? "text-primary" : "text-muted"}`} />
                                    <span>
                                        <span className="block text-xs font-bold text-ink">Tempel Teks WA</span>
                                        <span className="block text-[11px] text-muted">Daftar belanja pesan WhatsApp</span>
                                    </span>
                                </button>
                            </div>

                        <div className="grid gap-4">
                            <div>
                                <div className="mb-1 flex flex-wrap items-center gap-2">
                                    <label
                                        htmlFor="po-nota-category"
                                        className="block text-xs font-semibold text-ink"
                                    >
                                        Peruntukan Nota{" "}
                                        <span className="font-normal text-muted">
                                            (opsional)
                                        </span>
                                    </label>
                                    {form.data.nota_category.trim() && (
                                        <Badge variant="info">
                                            {`Kode: ${formatPurposeCode(form.data.nota_category)}`}
                                        </Badge>
                                    )}
                                </div>
                                <input
                                    id="po-nota-category"
                                    type="text"
                                    maxLength={40}
                                    list="intake-create-purposes"
                                    value={form.data.nota_category}
                                    data-error="po-nota-category-error"
                                    aria-invalid={Boolean(
                                        form.errors.nota_category,
                                    )}
                                    aria-describedby={
                                        form.errors.nota_category
                                            ? "po-nota-category-error"
                                            : undefined
                                    }
                                    onChange={(e) => {
                                        setSubmitError(null);
                                        form.clearErrors("nota_category");
                                        form.setData(
                                            "nota_category",
                                            e.target.value,
                                        );
                                    }}
                                    placeholder="Pasien, Dokter, Karyawan, dll."
                                    className="w-full rounded-lg border border-outline bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary aria-[invalid=true]:border-danger-text"
                                />
                                {form.errors.nota_category && (
                                    <p
                                        id="po-nota-category-error"
                                        role="alert"
                                        className="mt-1 text-xs font-medium text-red-600"
                                    >
                                        {form.errors.nota_category}
                                    </p>
                                )}
                                <datalist id="intake-create-purposes">
                                    <option value="Pasien" />
                                    <option value="Dokter" />
                                    <option value="Karyawan" />
                                </datalist>
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label
                                    htmlFor="po-number"
                                    className="mb-1 block text-xs font-semibold text-ink"
                                >
                                    Nomor PO Otomatis
                                </label>
                                <input
                                    id="po-number"
                                    type="text"
                                    readOnly
                                    value={
                                        numberPattern ??
                                        "Otomatis saat RS dipilih"
                                    }
                                    className="w-full cursor-default rounded-lg border border-outline bg-slate-50 px-3 py-2 font-mono text-sm text-muted"
                                />
                                <p className="mt-1 text-xs text-muted">
                                    Nomor PO dibuat otomatis oleh sistem (atau
                                    dibaca otomatis dari dokumen RS).
                                </p>
                            </div>
                            <div>
                                <label
                                    htmlFor="po-source"
                                    className="mb-1 block text-xs font-semibold text-ink"
                                >
                                    Jenis Format Sumber
                                </label>
                                <select
                                    id="po-source"
                                    value={form.data.source_type}
                                    onChange={(e) => {
                                        const source = e.target.value;
                                        form.setData({
                                            ...form.data,
                                            source_type: source,
                                            file:
                                                source === "text"
                                                    ? null
                                                    : form.data.file,
                                        });
                                    }}
                                    className="w-full rounded-lg border border-outline bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    <option value="excel">Excel (.xlsx)</option>
                                    <option value="csv">CSV (.csv)</option>
                                    <option value="pdf">
                                        Dokumen PDF (Surat PO / Scan)
                                    </option>
                                    <option value="image">
                                        Foto Nota / Gambar (JPG/PNG)
                                    </option>
                                    <option value="text">
                                        Teks Pesan WhatsApp
                                    </option>
                                </select>
                            </div>
                        </div>

                        {mode === "file" ? (
                            <div>
                                <div className="flex flex-wrap items-center gap-3 rounded-[16px] border border-dashed border-outline bg-[#F5F7FA]/60 p-4 focus-within:ring-2 focus-within:ring-primary">
                                    <input
                                        id="po-file"
                                        type="file"
                                        className="peer sr-only"
                                        aria-describedby="po-formats"
                                        accept=".pdf,.xlsx,.xls,.csv,.jpg,.jpeg,.png,.webp"
                                        onChange={(event) => {
                                            setSubmitError(null);
                                            form.clearErrors("file");
                                            handleFileChange(
                                                event.target.files?.[0] ?? null,
                                            );
                                        }}
                                    />
                                    <label
                                        htmlFor="po-file"
                                        className="inline-flex min-h-8 cursor-pointer items-center rounded-full border border-outline bg-white px-4 py-1.5 text-xs font-semibold text-ink transition-colors duration-150 hover:bg-[#F0F4F9] peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                                    >
                                        Pilih Berkas PO
                                    </label>
                                    <span
                                        role="status"
                                        className="min-w-0 break-all text-sm text-muted"
                                    >
                                        {form.data.file?.name ||
                                            "Belum ada berkas dipilih"}
                                    </span>
                                </div>
                                <p
                                    id="po-formats"
                                    className="mt-1 text-xs text-muted"
                                >
                                    PDF, Excel, CSV, JPG, PNG, atau WebP.
                                </p>
                                {form.errors.file && (
                                    <p className="mt-1 text-xs text-red-600">
                                        {form.errors.file}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <div>
                                <label
                                    htmlFor="po-message"
                                    className="mb-1 block text-xs font-semibold text-ink"
                                >
                                    Tempel Daftar Belanja / Pesan WA
                                </label>
                                <textarea
                                    id="po-message"
                                    rows={5}
                                    value={form.data.raw_text}
                                    onChange={(e) => {
                                        setSubmitError(null);
                                        form.clearErrors("raw_text");
                                        form.setData("raw_text", e.target.value);
                                    }}
                                    placeholder={
                                        "PO/RSWH/2026/12/205\nKirim besok:\n- Ayam Dada 15 kg\n- Selada Keriting 5 ikat\n- Bawang Merah 3,5 kg\n- Sawi Hijau 4 kg @16500"
                                    }
                                    className="w-full rounded-lg border border-outline bg-white px-3 py-2 font-mono text-xs text-ink focus:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                                />
                                {form.errors.raw_text && (
                                    <p className="mt-1 text-xs text-red-600">
                                        {form.errors.raw_text}
                                    </p>
                                )}
                            </div>
                        )}
                        </fieldset>

                        {bannerErrors.length > 0 && (
                            <div
                                role="alert"
                                className="rounded-lg border border-danger-border bg-danger-bg px-3.5 py-2.5 text-xs font-medium text-danger-text"
                            >
                                {bannerErrors.length === 1 ? (
                                    <p>{bannerErrors[0]}</p>
                                ) : (
                                    <ul className="list-disc space-y-1 pl-4">
                                        {bannerErrors.map((msg) => (
                                            <li key={msg}>{msg}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap justify-end gap-3 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={isSubmitting}
                                onClick={() => {
                                    setSubmitError(null);
                                    setCreateOpen(false);
                                }}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={isSubmitting || !customers.length}
                                aria-describedby={
                                    manualReason ? "po-reason" : undefined
                                }
                                onClick={handleManualSubmit}
                            >
                                {manualSubmitting
                                    ? "Memproses..."
                                    : "Input manual atau pesan WA"}
                            </Button>
                            <Button
                                type="submit"
                                disabled={!!processReason}
                                aria-describedby={
                                    processReason ? "po-reason" : undefined
                                }
                            >
                                <Icon name="send" className="h-4 w-4" />
                                {form.processing
                                    ? "Diproses…"
                                    : "Proses"}
                            </Button>
                        </div>
                        {processReason && (
                            <p
                                id="po-reason"
                                role="status"
                                className="text-sm text-muted sm:text-right"
                            >
                                {processReason}
                            </p>
                        )}
                    </form>

                    {demoPresetsEnabled && (
                        <div className="mt-5 rounded-xl border border-border-subtle bg-mas-green-soft/60/40 p-4">
                            <div className="mb-2 flex items-center gap-2">
                                <Icon
                                    name="clipboard"
                                    className="h-4 w-4 text-mas-green"
                                />
                                <h3 className="text-xs font-bold text-ink">
                                    Simulasi Cepat 4 Format RS (Siap Demo)
                                </h3>
                            </div>
                            <div className="space-y-2">
                                {loadingPreset && (
                                    <p
                                        id="preset-reason"
                                        role="status"
                                        className="text-xs text-muted"
                                    >
                                        Tunggu hingga simulasi PO selesai
                                        diproses.
                                    </p>
                                )}
                                {DEMO_PRESETS.map((preset) => (
                                    <button
                                        key={preset.key}
                                        type="button"
                                        disabled={loadingPreset !== null}
                                        aria-describedby={
                                            loadingPreset
                                                ? "preset-reason"
                                                : undefined
                                        }
                                        onClick={() =>
                                            runDemoPreset(preset.key)
                                        }
                                        className="flex min-h-8 w-full items-center justify-between gap-3 rounded-lg border border-outline bg-white p-2.5 text-left transition hover:border-primary hover:bg-blue-50/50 focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-60"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <span className="rounded bg-mas-green-soft px-1.5 py-0.5 font-mono text-[10px] font-bold text-mas-green">
                                                    {preset.badge}
                                                </span>
                                                <span className="truncate text-xs font-semibold text-ink">
                                                    {preset.title}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 text-[11px] text-muted">
                                                {preset.desc}
                                            </p>
                                        </div>
                                        <Icon
                                            name="arrow"
                                            className="h-4 w-4 shrink-0 text-mas-green"
                                        />
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
