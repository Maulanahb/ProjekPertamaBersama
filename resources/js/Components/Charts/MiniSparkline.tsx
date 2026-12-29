import { useId, useState } from 'react';
import { formatRupiah } from '@/lib/units';

export interface SparklinePoint {
    label: string;
    value: number;
    date?: string;
    meta?: string;
}

interface MiniSparklineProps {
    points: SparklinePoint[];
    color?: string;
    ariaLabel: string;
    formatValue?: (value: number) => string;
    emptyText?: string;
    height?: number;
}

function buildSmoothPath(coords: Array<{ x: number; y: number }>): string {
    if (coords.length === 0) {
        return '';
    }
    if (coords.length === 1) {
        return `M ${coords[0].x} ${coords[0].y}`;
    }

    let path = `M ${coords[0].x.toFixed(2)} ${coords[0].y.toFixed(2)}`;
    for (let i = 0; i < coords.length - 1; i++) {
        const curr = coords[i];
        const next = coords[i + 1];
        const midX = ((curr.x + next.x) / 2).toFixed(2);
        const midY = ((curr.y + next.y) / 2).toFixed(2);
        path += ` Q ${curr.x.toFixed(2)} ${curr.y.toFixed(2)}, ${midX} ${midY}`;
    }
    const last = coords[coords.length - 1];
    path += ` T ${last.x.toFixed(2)} ${last.y.toFixed(2)}`;

    return path;
}

export default function MiniSparkline({
    points,
    color = '#B91C1C',
    ariaLabel,
    formatValue = (v) => formatRupiah(v),
    emptyText = 'Belum ada pergerakan harian pada periode ini',
    height = 72,
}: MiniSparklineProps) {
    const gradientId = useId().replace(/:/g, '');
    const [activeIndex, setActiveIndex] = useState<number | null>(null);

    const hasActivity = points.some((pt) => pt.value !== 0);
    const width = 320;
    const padX = 6;
    const padTop = 8;
    const padBottom = 8;
    const innerW = width - padX * 2;
    const innerH = height - padTop - padBottom;

    if (points.length === 0 || !hasActivity) {
        return (
            <div className="space-y-1">
                <svg
                    viewBox={`0 0 ${width} ${height}`}
                    className="h-[64px] w-full overflow-visible"
                    role="img"
                    aria-label={`${ariaLabel}: ${emptyText}`}
                >
                    <line
                        x1={padX}
                        y1={height - padBottom - 4}
                        x2={width - padX}
                        y2={height - padBottom - 4}
                        stroke="#CBD5E1"
                        strokeWidth="1.5"
                        strokeDasharray="4 4"
                    />
                </svg>
                <p className="text-[11px] text-muted">{emptyText}</p>
            </div>
        );
    }

    const values = points.map((p) => p.value);
    const minVal = Math.min(...values, 0);
    const maxVal = Math.max(...values);
    const span = maxVal - minVal || 1;

    const coords = points.map((pt, idx) => {
        const x =
            points.length === 1
                ? width / 2
                : padX + (idx / (points.length - 1)) * innerW;
        const normalized = (pt.value - minVal) / span;
        const y = padTop + innerH - normalized * innerH;
        return { x, y };
    });

    const linePath = buildSmoothPath(coords);
    const first = coords[0];
    const last = coords[coords.length - 1];
    const areaPath = `${linePath} L ${last.x.toFixed(2)} ${(height - padBottom).toFixed(2)} L ${first.x.toFixed(2)} ${(height - padBottom).toFixed(2)} Z`;

    const shownIndex = activeIndex !== null ? activeIndex : points.length - 1;
    const shownPoint = points[shownIndex];
    const shownCoord = coords[shownIndex];

    return (
        <div className="space-y-1">
            <div className="relative">
                <svg
                    viewBox={`0 0 ${width} ${height}`}
                    className="h-[68px] w-full overflow-visible"
                    role="img"
                    aria-label={ariaLabel}
                    onMouseLeave={() => setActiveIndex(null)}
                >
                    <defs>
                        <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor={color} stopOpacity="0.22" />
                            <stop offset="100%" stopColor={color} stopOpacity="0.01" />
                        </linearGradient>
                    </defs>
                    <path d={areaPath} fill={`url(#${gradientId})`} />
                    <path
                        d={linePath}
                        fill="none"
                        stroke={color}
                        strokeWidth="2.2"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    />
                    {shownCoord && (
                        <>
                            <line
                                x1={shownCoord.x}
                                y1={padTop}
                                x2={shownCoord.x}
                                y2={height - padBottom}
                                stroke={color}
                                strokeOpacity="0.22"
                                strokeWidth="1"
                                strokeDasharray="2 2"
                            />
                            <circle
                                cx={shownCoord.x}
                                cy={shownCoord.y}
                                r="3.5"
                                fill="#FFFFFF"
                                stroke={color}
                                strokeWidth="2.2"
                            />
                        </>
                    )}
                    {coords.map((coord, idx) => {
                        const slotW = innerW / Math.max(points.length, 1);
                        return (
                            <rect
                                key={points[idx].date ?? idx}
                                x={Math.max(0, coord.x - slotW / 2)}
                                y={0}
                                width={Math.max(slotW, 8)}
                                height={height}
                                fill="transparent"
                                className="cursor-pointer"
                                onMouseEnter={() => setActiveIndex(idx)}
                                onFocus={() => setActiveIndex(idx)}
                            />
                        );
                    })}
                </svg>
            </div>
            <div className="flex items-center justify-between gap-2 text-[11px] tabular-nums text-muted">
                <span>
                    {shownPoint
                        ? `${shownPoint.label}${shownPoint.meta ? ` · ${shownPoint.meta}` : ''}`
                        : ''}
                </span>
                <span className="font-semibold text-ink">
                    {shownPoint ? formatValue(shownPoint.value) : ''}
                </span>
            </div>
        </div>
    );
}
