import { useState } from 'react';

interface FulfillmentRatioChartProps {
    exactCount: number;
    shortCount: number;
    overCount: number;
}

interface SegmentItem {
    key: 'exact' | 'short' | 'over';
    label: string;
    count: number;
    color: string;
    barClass: string;
}

export default function FulfillmentRatioChart({
    exactCount,
    shortCount,
    overCount,
}: FulfillmentRatioChartProps) {
    const [hiddenKeys, setHiddenKeys] = useState<Record<string, boolean>>({});
    const [pinnedKey, setPinnedKey] = useState<string | null>(null);
    const [hoveredKey, setHoveredKey] = useState<string | null>(null);

    const total = exactCount + shortCount + overCount;
    const safeTotal = total > 0 ? total : 1;

    const segments: SegmentItem[] = [
        {
            key: 'exact',
            label: 'Sesuai PO (Tepat)',
            count: exactCount,
            color: '#15803D',
            barClass: 'bg-mas-green hover:brightness-105',
        },
        {
            key: 'over',
            label: 'Lebih Timbang (Segar)',
            count: overCount,
            color: '#D97706',
            barClass: 'bg-amber-500 hover:brightness-105',
        },
        {
            key: 'short',
            label: 'Kurang / Retur',
            count: shortCount,
            color: '#B91C1C',
            barClass: 'bg-mas-red hover:brightness-105',
        },
    ];

    const visibleSegments = segments.filter((s) => !hiddenKeys[s.key] && s.count > 0);
    const visibleTotal = visibleSegments.reduce((sum, s) => sum + s.count, 0);
    const hasHiddenCategory = segments.some((s) => hiddenKeys[s.key]);
    const displayedKey = hoveredKey ?? pinnedKey;
    const activeSegment = segments.find((s) => s.key === displayedKey);

    const toggleSegment = (key: string) => {
        setHiddenKeys((prev) => {
            const nextHidden = !prev[key];
            if (nextHidden) {
                setPinnedKey((curr) => (curr === key ? null : curr));
                setHoveredKey((curr) => (curr === key ? null : curr));
            }
            return { ...prev, [key]: nextHidden };
        });
    };

    return (
        <div className="flex flex-col gap-3.5 py-1">
            {/* Proportional 100% Segmented Stacked Bar */}
            <div className="space-y-1.5">
                <div
                    className="flex h-8 w-full items-stretch gap-0.5 overflow-hidden rounded-lg bg-surface-low p-0.5"
                    role="group"
                    aria-label="Diagram batang proporsional akurasi pengiriman"
                >
                    {visibleTotal === 0 ? (
                        <div className="flex flex-1 items-center justify-center text-xs text-muted">
                            Semua kategori disembunyikan
                        </div>
                    ) : (
                        visibleSegments.map((seg) => {
                            const pctOfAll = Math.round((seg.count / safeTotal) * 100);
                            const widthPct = (seg.count / visibleTotal) * 100;
                            const isPinned = pinnedKey === seg.key;
                            const isDimmed = displayedKey !== null && displayedKey !== seg.key;

                            return (
                                <button
                                    key={seg.key}
                                    type="button"
                                    aria-label={`${seg.label}: ${seg.count} baris (${pctOfAll}%)`}
                                    aria-pressed={isPinned}
                                    onClick={() =>
                                        setPinnedKey((prev) => (prev === seg.key ? null : seg.key))
                                    }
                                    onMouseEnter={() => setHoveredKey(seg.key)}
                                    onMouseLeave={() => setHoveredKey(null)}
                                    onFocus={() => setHoveredKey(seg.key)}
                                    onBlur={() => setHoveredKey((prev) => (prev === seg.key ? null : prev))}
                                    style={{ width: `${widthPct}%` }}
                                    className={`h-full min-w-[6px] rounded-md transition-[width,opacity,filter] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ink focus-visible:ring-offset-1 ${seg.barClass} ${
                                        isDimmed ? 'opacity-35' : 'opacity-100'
                                    }`}
                                />
                            );
                        })
                    )}
                </div>

                {/* Crisp scale ticks */}
                <div
                    aria-hidden="true"
                    className="flex items-center justify-between text-xs text-muted tabular-nums"
                >
                    <span>0%</span>
                    <span>{hasHiddenCategory ? '50% (kategori tampil)' : '50%'}</span>
                    <span>100%</span>
                </div>
            </div>

            {/* Live inspector strip */}
            <div
                aria-live="polite"
                className="flex w-full items-center justify-between gap-2 rounded-lg bg-surface-low px-3 py-2 text-xs tabular-nums transition-colors duration-200"
            >
                {activeSegment ? (
                    <>
                        <span className="flex min-w-0 items-center gap-2 font-medium text-ink">
                            <span
                                className="h-2.5 w-2.5 shrink-0 rounded-full"
                                style={{ backgroundColor: activeSegment.color }}
                            />
                            <span className="truncate">{activeSegment.label}</span>
                        </span>
                        <span className="shrink-0 font-semibold text-ink">
                            {`${activeSegment.count} baris (${Math.round((activeSegment.count / safeTotal) * 100)}%)`}
                        </span>
                    </>
                ) : (
                    <>
                        <span className="text-muted">{`Total ${total} baris item`}</span>
                        <span className="text-muted">Pilih segmen atau legenda</span>
                    </>
                )}
            </div>

            {/* Toggleable legend rows */}
            <div className="flex w-full flex-col gap-1">
                {segments.map((seg) => {
                    const isHidden = Boolean(hiddenKeys[seg.key]);
                    const pct = Math.round((seg.count / safeTotal) * 100);

                    return (
                        <button
                            key={seg.key}
                            type="button"
                            onClick={() => toggleSegment(seg.key)}
                            onMouseEnter={() => {
                                if (!isHidden) {
                                    setHoveredKey(seg.key);
                                }
                            }}
                            onMouseLeave={() => setHoveredKey(null)}
                            onFocus={() => {
                                if (!isHidden) {
                                    setHoveredKey(seg.key);
                                }
                            }}
                            onBlur={() => setHoveredKey((prev) => (prev === seg.key ? null : prev))}
                            aria-pressed={!isHidden}
                            className={`flex min-h-9 w-full items-center justify-between gap-3 rounded-lg px-2.5 py-1.5 text-left text-xs transition-colors duration-150 hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/40 ${
                                isHidden ? 'opacity-45 line-through' : ''
                            }`}
                        >
                            <span className="flex min-w-0 items-center gap-2.5">
                                <span
                                    className="h-2.5 w-2.5 shrink-0 rounded-full"
                                    style={{ backgroundColor: seg.color }}
                                />
                                <span className="truncate text-ink">{seg.label}</span>
                            </span>
                            <span className="shrink-0 font-semibold text-ink tabular-nums">
                                {`${seg.count} · ${pct}%`}
                            </span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
