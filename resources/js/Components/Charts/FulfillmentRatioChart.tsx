import { useState } from 'react';

interface FulfillmentRatioChartProps {
    exactCount: number;
    shortCount: number;
    overCount: number;
}

interface RingItem {
    key: 'exact' | 'short' | 'over';
    label: string;
    count: number;
    color: string;
    radius: number;
    rotate: number;
}

export default function FulfillmentRatioChart({
    exactCount,
    shortCount,
    overCount,
}: FulfillmentRatioChartProps) {
    const [hiddenKeys, setHiddenKeys] = useState<Record<string, boolean>>({});
    const [hoveredKey, setHoveredKey] = useState<string | null>(null);

    const total = exactCount + shortCount + overCount;
    const safeTotal = total > 0 ? total : 1;

    const rings: RingItem[] = [
        {
            key: 'exact',
            label: 'Sesuai PO (Tepat)',
            count: exactCount,
            color: '#15803D',
            radius: 72,
            rotate: -90,
        },
        {
            key: 'short',
            label: 'Kurang / Retur',
            count: shortCount,
            color: '#B91C1C',
            radius: 54,
            rotate: -45,
        },
        {
            key: 'over',
            label: 'Lebih Timbang (Segar)',
            count: overCount,
            color: '#D97706',
            radius: 36,
            rotate: 0,
        },
    ];

    const toggleRing = (key: string) => {
        setHiddenKeys((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    const hoveredRing = rings.find((r) => r.key === hoveredKey);

    return (
        <div className="flex flex-col items-start gap-4 py-1">
            <div className="relative flex h-44 w-44 self-center items-center justify-center">
                <svg
                    viewBox="0 0 180 180"
                    className="h-44 w-44"
                    role="img"
                    aria-label="Grafik cincin konsentris rasio pengiriman tepat, kurang atau retur, dan lebih timbang"
                >
                    {rings.map((ring) => {
                        const circumference = 2 * Math.PI * ring.radius;
                        const isHidden = Boolean(hiddenKeys[ring.key]);
                        const ratio = isHidden ? 0 : ring.count / safeTotal;
                        const dashLength = ratio * circumference;
                        const isHovered = hoveredKey === ring.key;

                        return (
                            <g
                                key={ring.key}
                                className="cursor-pointer transition-opacity duration-150"
                                style={{ opacity: hoveredKey && !isHovered ? 0.45 : 1 }}
                                onMouseEnter={() => setHoveredKey(ring.key)}
                                onMouseLeave={() => setHoveredKey(null)}
                            >
                                <circle
                                    cx="90"
                                    cy="90"
                                    r={ring.radius}
                                    fill="none"
                                    stroke="#EBF1ED"
                                    strokeWidth="11"
                                />
                                {!isHidden && ring.count > 0 && (
                                    <circle
                                        cx="90"
                                        cy="90"
                                        r={ring.radius}
                                        fill="none"
                                        stroke={ring.color}
                                        strokeWidth="11"
                                        strokeLinecap="round"
                                        strokeDasharray={`${dashLength} ${circumference}`}
                                        transform={`rotate(${ring.rotate} 90 90)`}
                                        className="transition-all duration-150"
                                    />
                                )}
                            </g>
                        );
                    })}
                </svg>
            </div>

            <div
                aria-live="polite"
                className={`flex w-full items-center justify-between gap-2 rounded-xl border px-3 py-2 text-xs tabular-nums transition-colors ${
                    hoveredRing
                        ? 'border-ink/[0.1] bg-surface-low text-ink'
                        : 'border-ink/[0.05] bg-surface-low/65 text-muted'
                }`}
            >
                {hoveredRing ? (
                    <>
                        <span className="flex min-w-0 items-center gap-2 font-medium">
                            <span
                                className="h-2.5 w-2.5 shrink-0 rounded-full"
                                style={{ backgroundColor: hoveredRing.color }}
                            />
                            <span className="truncate">{hoveredRing.label}</span>
                        </span>
                        <span className="shrink-0 font-semibold text-ink">
                            {`${hoveredRing.count} baris (${Math.round((hoveredRing.count / safeTotal) * 100)}%)`}
                        </span>
                    </>
                ) : (
                    <>
                        <span>{`Total ${total} baris item`}</span>
                        <span>Arahkan pointer ke cincin</span>
                    </>
                )}
            </div>

            <div className="flex w-full flex-col items-start gap-1.5">
                {rings.map((ring) => {
                    const isHidden = Boolean(hiddenKeys[ring.key]);
                    const pct = Math.round((ring.count / safeTotal) * 100);

                    return (
                        <button
                            key={ring.key}
                            type="button"
                            onClick={() => toggleRing(ring.key)}
                            onMouseEnter={() => setHoveredKey(ring.key)}
                            onMouseLeave={() => setHoveredKey(null)}
                            aria-pressed={!isHidden}
                            className={`flex w-full items-center justify-between gap-3 rounded-lg px-2 py-1 text-left text-xs transition-opacity duration-150 hover:bg-surface-low ${
                                isHidden ? 'opacity-45 line-through' : ''
                            }`}
                        >
                            <span className="flex items-center gap-2.5">
                                <span
                                    className="h-2.5 w-2.5 shrink-0 rounded-full"
                                    style={{ backgroundColor: ring.color }}
                                />
                                <span className="text-muted">{ring.label}</span>
                            </span>
                            <span className="font-semibold text-ink tabular-nums">{pct}%</span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
