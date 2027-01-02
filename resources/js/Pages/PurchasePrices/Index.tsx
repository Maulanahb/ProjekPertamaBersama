import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import DailyPurchaseLog from '@/Pages/PricePeriods/DailyPurchaseLog';
import type { CatalogItem } from '@/Pages/PricePeriods/ImportPreviewPanel';
import { getTodayJakartaIso } from '@/Pages/PricePeriods/referenceUtils';
import ItemPurchaseAnalysis from './ItemPurchaseAnalysis';
import PurchaseReceiptScanDialog from './PurchaseReceiptScanDialog';

type PurchasePriceTab = 'item' | 'daily';

export default function Index({
    catalog,
    isOwner,
    today,
    initialTab = 'item',
    initialIngredientId = null,
}: {
    catalog: CatalogItem[];
    isOwner?: boolean;
    today?: string;
    initialTab?: PurchasePriceTab;
    initialIngredientId?: number | null;
}) {
    const { props: pageProps, url: pageUrl } = usePage();
    const { auth } = pageProps;
    const todayIso = useMemo(() => getTodayJakartaIso(today), [today]);
    const hasExplicitIngredientQuery = useMemo(() => {
        const qIndex = pageUrl.indexOf('?');
        if (qIndex === -1) return false;
        return new URLSearchParams(pageUrl.slice(qIndex + 1)).has('ingredient_id');
    }, [pageUrl]);

    const [activeTab, setActiveTab] = useState<PurchasePriceTab>(
        initialTab === 'daily' ? 'daily' : 'item',
    );
    const [selectedIngredientId, setSelectedIngredientId] = useState<number | null>(
        () => (hasExplicitIngredientQuery ? (initialIngredientId ?? null) : null),
    );
    const [scanDialogOpen, setScanDialogOpen] = useState(false);
    const [externalReloadTick, setExternalReloadTick] = useState(0);
    const [scanBanner, setScanBanner] = useState('');

    const ownerView = Boolean(isOwner ?? auth.permissions['ptmas.margin.view']);
    const canRecordPurchasePrices = Boolean(
        ownerView || auth.permissions['ptmas.market_price.input'],
    );

    const tabItemRef = useRef<HTMLButtonElement>(null);
    const tabDailyRef = useRef<HTMLButtonElement>(null);
    const prevInitialIngredientIdRef = useRef<number | null>(initialIngredientId);

    useEffect(() => {
        setActiveTab(initialTab === 'daily' ? 'daily' : 'item');
    }, [initialTab]);

    useEffect(() => {
        if (prevInitialIngredientIdRef.current !== initialIngredientId) {
            prevInitialIngredientIdRef.current = initialIngredientId;
            if (hasExplicitIngredientQuery && initialIngredientId !== null) {
                setSelectedIngredientId(initialIngredientId);
                return;
            }
        }
        setSelectedIngredientId((current) => {
            if (current !== null && catalog.some((c) => c.id === current)) {
                return current;
            }
            return hasExplicitIngredientQuery ? (initialIngredientId ?? null) : null;
        });
    }, [initialIngredientId, hasExplicitIngredientQuery, catalog]);

    const switchTab = (next: PurchasePriceTab) => {
        setActiveTab(next);
        if (typeof window !== 'undefined') {
            try {
                const nextUrl = new URL(window.location.href);
                if (next === 'daily') {
                    nextUrl.searchParams.set('tab', 'daily');
                } else {
                    nextUrl.searchParams.delete('tab');
                }
                window.history.replaceState(window.history.state, '', nextUrl.toString());
            } catch {
                // Abaikan bila history API dibatasi
            }
        }
    };

    const handleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
        if (
            event.key === 'ArrowRight' ||
            event.key === 'ArrowLeft' ||
            event.key === 'Home' ||
            event.key === 'End'
        ) {
            event.preventDefault();
            const isDailyFocused = document.activeElement === tabDailyRef.current;
            const target =
                event.key === 'Home'
                    ? tabItemRef.current
                    : event.key === 'End'
                      ? tabDailyRef.current
                      : isDailyFocused
                        ? tabItemRef.current
                        : tabDailyRef.current;
            target?.focus();
        }
    };

    const handleUseRangeInDraft = (payload: {
        referenceStart: string;
        referenceEnd: string;
        ingredientId: number;
        ingredientName: string;
    }) => {
        router.get(route('admin.price-periods.index'), {
            ref_start: payload.referenceStart,
            ref_end: payload.referenceEnd,
            focus_ingredient_id: payload.ingredientId,
        });
    };

    if (!canRecordPurchasePrices) {
        return (
            <ErpLayout title="Harga Beli">
                <p className="text-sm text-muted">
                    Pencatatan harga beli hanya tersedia untuk Pemilik dan Staf Gudang.
                </p>
            </ErpLayout>
        );
    }

    return (
        <ErpLayout title="Harga Beli">
            <section className="space-y-4 text-ink">
                <PageHeader
                    title="Harga Beli Harian"
                    subtitle={
                        ownerView
                            ? 'Catat harga beli pasar (manual atau scan foto nota), pantau tren per bahan, dan perbarui analitik margin secara otomatis.'
                            : 'Catat harga beli harian dari nota pembelian (manual atau unggah foto nota) dan pantau riwayat belanja harian.'
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="primary"
                                onClick={() => setScanDialogOpen(true)}
                            >
                                <Icon name="inbox" className="h-4 w-4" />
                                <span>Upload Foto Nota Beli</span>
                            </Button>
                            {ownerView && (
                                <AppLink
                                    href={route('admin.price-periods.index')}
                                    routeName="admin.price-periods.index"
                                    className="inline-flex min-h-[38px] items-center gap-2 rounded-btn border border-outline bg-white px-3.5 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    <Icon name="file" className="h-4 w-4 text-muted" />
                                    <span>Buka Harga Kontrak</span>
                                </AppLink>
                            )}
                        </div>
                    }
                />

                {scanBanner && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-success-border bg-success-bg px-4 py-2.5 text-xs text-success-text"
                    >
                        <span>{scanBanner}</span>
                        <button
                            type="button"
                            onClick={() => setScanBanner('')}
                            className="font-semibold underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            Tutup
                        </button>
                    </div>
                )}

                <div
                    role="tablist"
                    aria-label="Tampilan Harga Beli"
                    className="flex overflow-x-auto border-b border-line"
                >
                    <button
                        ref={tabItemRef}
                        id="tab-purchase-per-item"
                        aria-controls="panel-purchase-per-item"
                        type="button"
                        role="tab"
                        aria-selected={activeTab === 'item'}
                        tabIndex={activeTab === 'item' ? 0 : -1}
                        onClick={() => switchTab('item')}
                        onKeyDown={handleTabKeyDown}
                        className={`relative shrink-0 whitespace-nowrap px-4 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            activeTab === 'item'
                                ? 'text-primary after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px] after:border-primary after:content-[""]'
                                : 'text-muted hover:text-ink'
                        }`}
                    >
                        Per bahan
                    </button>
                    <button
                        ref={tabDailyRef}
                        id="tab-purchase-daily"
                        aria-controls="panel-purchase-daily"
                        type="button"
                        role="tab"
                        aria-selected={activeTab === 'daily'}
                        tabIndex={activeTab === 'daily' ? 0 : -1}
                        onClick={() => switchTab('daily')}
                        onKeyDown={handleTabKeyDown}
                        className={`relative shrink-0 whitespace-nowrap px-4 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            activeTab === 'daily'
                                ? 'text-primary after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px] after:border-primary after:content-[""]'
                                : 'text-muted hover:text-ink'
                        }`}
                    >
                        Belanja harian
                    </button>
                </div>

                <div
                    role="tabpanel"
                    id="panel-purchase-per-item"
                    aria-labelledby="tab-purchase-per-item"
                    hidden={activeTab !== 'item'}
                >
                    {activeTab === 'item' && (
                        <ItemPurchaseAnalysis
                            catalog={catalog}
                            todayIso={todayIso}
                            selectedIngredientId={selectedIngredientId}
                            onSelectIngredient={setSelectedIngredientId}
                            onUseRangeInDraft={handleUseRangeInDraft}
                            canUseInContractDraft={ownerView}
                            externalReloadTick={externalReloadTick}
                        />
                    )}
                </div>

                <div
                    role="tabpanel"
                    id="panel-purchase-daily"
                    aria-labelledby="tab-purchase-daily"
                    hidden={activeTab !== 'daily'}
                >
                    {activeTab === 'daily' && (
                        <DailyPurchaseLog
                            catalog={catalog}
                            todayIso={todayIso}
                            activeDraft={{
                                isOpen: false,
                                isEditing: false,
                                customerLabel: '',
                                startsOn: '',
                                endsOn: '',
                            }}
                            onUseRangeInDraft={handleUseRangeInDraft}
                            canUseInContractDraft={ownerView}
                            externalReloadTick={externalReloadTick}
                            onInspectItem={(ingredientId) => {
                                setSelectedIngredientId(ingredientId);
                                switchTab('item');
                            }}
                        />
                    )}
                </div>

                <PurchaseReceiptScanDialog
                    open={scanDialogOpen}
                    onOpenChange={setScanDialogOpen}
                    catalog={catalog}
                    todayIso={todayIso}
                    onSaved={(info) => {
                        setScanBanner(info.message);
                        if (info.ingredientIds.length > 0 && activeTab === 'item') {
                            setSelectedIngredientId(info.ingredientIds[0]);
                        }
                        setExternalReloadTick((t) => t + 1);
                    }}
                />
            </section>
        </ErpLayout>
    );
}
