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
import PurchaseReceiptUploadFlow from './PurchaseReceiptUploadFlow';

type PurchasePriceTab = 'upload' | 'item' | 'daily';

const PURCHASE_TABS: ReadonlyArray<{ id: PurchasePriceTab; label: string }> = [
    { id: 'upload', label: 'Upload Nota' },
    { id: 'item', label: 'Per bahan' },
    { id: 'daily', label: 'Belanja harian' },
];

export default function Index({
    catalog,
    today,
    initialTab = 'item',
    initialIngredientId = null,
    isOwner,
    geminiEnabled = false,
}: {
    catalog: CatalogItem[];
    today?: string;
    initialTab?: PurchasePriceTab;
    initialIngredientId?: number | null;
    isOwner?: boolean;
    geminiEnabled?: boolean;
}) {
    const { props: pageProps, url: pageUrl } = usePage();
    const { app, auth } = pageProps;
    const todayIso = useMemo(() => {
        if (today && /^\d{4}-\d{2}-\d{2}$/.test(today)) {
            return today;
        }
        if (app.operationalDateIso && /^\d{4}-\d{2}-\d{2}$/.test(app.operationalDateIso)) {
            return app.operationalDateIso;
        }
        return getTodayJakartaIso();
    }, [today, app.operationalDateIso]);
    const hasExplicitIngredientQuery = useMemo(() => {
        const qIndex = pageUrl.indexOf('?');
        if (qIndex === -1) return false;
        return new URLSearchParams(pageUrl.slice(qIndex + 1)).has('ingredient_id');
    }, [pageUrl]);

    const normalizeTab = (tab: string): PurchasePriceTab =>
        tab === 'upload' || tab === 'daily' ? tab : 'item';

    const [activeTab, setActiveTab] = useState<PurchasePriceTab>(() => normalizeTab(initialTab));
    const [selectedIngredientId, setSelectedIngredientId] = useState<number | null>(
        () => (hasExplicitIngredientQuery ? (initialIngredientId ?? null) : null),
    );
    const [externalReloadTick, setExternalReloadTick] = useState(0);
    const [scanBanner, setScanBanner] = useState('');

    const ownerView = Boolean(isOwner ?? auth.permissions['ptmas.margin.view']);
    const canRecordPurchasePrices = Boolean(
        ownerView || auth.permissions['ptmas.market_price.input'],
    );

    const tabRefs = useRef<Partial<Record<PurchasePriceTab, HTMLButtonElement | null>>>({});
    const prevInitialIngredientIdRef = useRef<number | null>(initialIngredientId);

    useEffect(() => {
        setActiveTab(normalizeTab(initialTab));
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
                if (next === 'item') {
                    nextUrl.searchParams.delete('tab');
                } else {
                    nextUrl.searchParams.set('tab', next);
                }
                window.history.replaceState(window.history.state, '', nextUrl.toString());
            } catch {
                // Abaikan bila history API dibatasi
            }
        }
    };

    const handleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
        if (
            event.key === 'ArrowRight' ||
            event.key === 'ArrowLeft' ||
            event.key === 'Home' ||
            event.key === 'End'
        ) {
            event.preventDefault();
            const nextIndex =
                event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? PURCHASE_TABS.length - 1
                      : event.key === 'ArrowRight'
                        ? (index + 1) % PURCHASE_TABS.length
                        : (index - 1 + PURCHASE_TABS.length) % PURCHASE_TABS.length;
            const nextTab = PURCHASE_TABS[nextIndex];
            switchTab(nextTab.id);
            tabRefs.current[nextTab.id]?.focus();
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
                            {activeTab !== 'upload' && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="primary"
                                    onClick={() => switchTab('upload')}
                                >
                                    <Icon name="inbox" className="h-4 w-4" />
                                    <span>Upload Nota Beli</span>
                                </Button>
                            )}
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
                    {PURCHASE_TABS.map((tab, index) => {
                        const selected = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                ref={(el) => {
                                    tabRefs.current[tab.id] = el;
                                }}
                                id={`tab-purchase-${tab.id}`}
                                aria-controls={`panel-purchase-${tab.id}`}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                tabIndex={selected ? 0 : -1}
                                onClick={() => switchTab(tab.id)}
                                onKeyDown={(event) => handleTabKeyDown(event, index)}
                                className={`relative shrink-0 whitespace-nowrap px-4 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                    selected
                                        ? 'text-primary after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px] after:border-primary after:content-[""]'
                                        : 'text-muted hover:text-ink'
                                }`}
                            >
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                <div
                    role="tabpanel"
                    id="panel-purchase-upload"
                    aria-labelledby="tab-purchase-upload"
                    hidden={activeTab !== 'upload'}
                >
                    {activeTab === 'upload' && (
                        <PurchaseReceiptUploadFlow
                            catalog={catalog}
                            todayIso={todayIso}
                            geminiEnabled={geminiEnabled}
                            onSaved={(info) => {
                                setScanBanner(info.message);
                                if (info.ingredientIds.length > 0 && selectedIngredientId === null) {
                                    setSelectedIngredientId(info.ingredientIds[0]);
                                }
                                setExternalReloadTick((t) => t + 1);
                            }}
                        />
                    )}
                </div>

                <div
                    role="tabpanel"
                    id="panel-purchase-item"
                    aria-labelledby="tab-purchase-item"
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
            </section>
        </ErpLayout>
    );
}
