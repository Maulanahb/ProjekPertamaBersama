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
    formatYAxis?: (value: number) => string;
    xAxisLabel?: string;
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

function getXAxisTicks(points: SparklinePoint[]): Array<{ key: string; label: string }> {
    if (points.length === 0) {
        return [];
    }
    if (points.length === 1) {
        return [{ key: `start-${points[0].date ?? points[0].label}`, label: points[0].label }];
    }
    const first = points[0];
    const last = points[points.length - 1];
    const ticks: Array<{ key: string; label: string }> = [
        { key: `start-${first.date ?? first.label}`, label: first.label },
    ];
    if (points.length >= 5) {
        const midIdx = Math.floor((points.length - 1) / 2);
        const mid = points[midIdx];
        if (mid && mid.label !== first.label && mid.label !== last.label) {
            ticks.push({ key: `mid-${mid.date ?? mid.label}-${midIdx}`, label: mid.label });
        }
    }
    if (last.label !== first.label) {
        ticks.push({ key: `end-${last.date ?? last.label}`, label: last.label });
    }
    return ticks;
}

export default function MiniSparkline({
    points,
    color = '#93000B',
    ariaLabel,
    formatValue = (v) => formatRupiah(v),
    formatYAxis,
    xAxisLabel = 'Hari',
    emptyText = 'Belum ada pergerakan harian pada periode ini',
    height = 76,
}: MiniSparklineProps) {
    const gradientId = useId().replace(/:/g, '');
    const [activeIndex, setActiveIndex] = useState<number | null>(null);

    const hasActivity = points.some((pt) => pt.value !== 0);
    const width = 300;
    const padX = 6;
    const padTop = 8;
    const padBottom = 8;
    const innerW = width - padX * 2;
    const innerH = height - padTop - padBottom;
    const axisFormatter = formatYAxis ?? formatValue;
    const xTicks = getXAxisTicks(points);

    if (points.length === 0 || !hasActivity) {
        return (
            <div className="surface-well space-y-2 px-3 py-2.5">
                <div className="flex items-stretch gap-2">
                    <div
                        className="flex shrink-0 flex-col justify-end py-0.5 text-right text-xs leading-none text-muted tabular-nums"
                        aria-hidden="true"
                    >
                        <span>{axisFormatter(0)}</span>
                    </div>
                    <div className="min-w-0 flex-1">
                        <svg
                            viewBox={`0 0 ${width} 44`}
                            className="h-11 w-full overflow-visible"
                            role="img"
                            aria-label={`${ariaLabel}: ${emptyText}`}
                        >
                            <line
                                x1={padX}
                                y1={34}
                                x2={width - padX}
                                y2={34}
                                stroke="#CBD5D0"
                                strokeWidth="1.25"
                                strokeDasharray="4 4"
                            />
                        </svg>
                    </div>
                </div>
                {xTicks.length > 0 && (
                    <div className="flex items-center justify-between gap-2 border-t border-ink/[0.06] pt-1.5 text-xs text-muted tabular-nums">
                        {xTicks.map((tick) => (
                            <span key={tick.key}>{tick.label}</span>
                        ))}
                    </div>
                )}
                <p className="text-xs text-muted">{emptyText}</p>
            </div>
        );
    }

    const values = points.map((p) => p.value);
    const minVal = Math.min(...values, 0);
    const maxVal = Math.max(...values);
    const span = maxVal - minVal || 1;
    const zeroY = minVal < 0 && maxVal > 0 ? padTop + innerH - ((0 - minVal) / span) * innerH : null;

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

    const shownIndex = activeIndex !== null && activeIndex < points.length ? activeIndex : points.length - 1;
    const shownPoint = points[shownIndex];
    const shownCoord = coords[shownIndex];

    const handleSvgPointerMove = (event: React.PointerEvent<SVGSVGElement>) => {
        if (points.length <= 1) {
            setActiveIndex(0);
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        if (rect.width <= 0) {
            return;
        }
        const svgX = ((event.clientX - rect.left) / rect.width) * width;
        const clamped = Math.max(0, Math.min(1, (svgX - padX) / innerW));
        const idx = Math.round(clamped * (points.length - 1));
        setActiveIndex(idx);
    };

    return (
        <div className="surface-well space-y-1.5 px-3 py-2.5">
            <div
                className={`flex items-center justify-between gap-2 rounded-md text-xs tabular-nums transition-colors duration-150 ${
                    activeIndex !== null
                        ? 'bg-white px-2 py-1 shadow-[0_1px_2px_rgba(22,32,26,0.06)] ring-1 ring-ink/[0.08]'
                        : 'px-0.5 py-0.5'
                }`}
            >
                <span className="flex min-w-0 items-center gap-1.5 truncate text-muted">
                    <span
                        className="h-2 w-2 shrink-0 rounded-full"
                        style={{ backgroundColor: color }}
                        aria-hidden="true"
                    />
                    <span className="truncate">
                        {shownPoint
                            ? `${xAxisLabel}: ${shownPoint.label}${shownPoint.meta ? ` · ${shownPoint.meta}` : ''}`
                            : ''}
                    </span>
                </span>
                <span className="shrink-0 font-semibold text-ink">
                    {shownPoint ? formatValue(shownPoint.value) : ''}
                </span>
            </div>

            <div className="flex items-stretch gap-2">
                <div
                    className="flex shrink-0 flex-col justify-between py-0.5 text-right text-xs leading-none text-muted tabular-nums"
                    aria-hidden="true"
                >
                    <span>{axisFormatter(maxVal)}</span>
                    <span>{axisFormatter(minVal)}</span>
                </div>
                <div className="min-w-0 flex-1">
                    <svg
                        viewBox={`0 0 ${width} ${height}`}
                        className="h-[72px] w-full cursor-crosshair overflow-visible"
                        role="img"
                        aria-label={ariaLabel}
                        onPointerMove={handleSvgPointerMove}
                        onMouseLeave={() => setActiveIndex(null)}
                    >
                        <defs>
                            <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor={color} stopOpacity="0.22" />
                                <stop offset="100%" stopColor={color} stopOpacity="0.02" />
                            </linearGradient>
                        </defs>
                        <line
                            x1={padX}
                            y1={padTop}
                            x2={width - padX}
                            y2={padTop}
                            stroke="#DCE5DF"
                            strokeWidth="1"
                            strokeDasharray="2 3"
                        />
                        <line
                            x1={padX}
                            y1={padTop + innerH / 2}
                            x2={width - padX}
                            y2={padTop + innerH / 2}
                            stroke="#DCE5DF"
                            strokeWidth="1"
                            strokeDasharray="2 3"
                        />
                        <line
                            x1={padX}
                            y1={height - padBottom}
                            x2={width - padX}
                            y2={height - padBottom}
                            stroke="#CBD5D0"
                            strokeWidth="1"
                        />
                        {zeroY !== null && (
                            <line
                                x1={padX}
                                y1={zeroY}
                                x2={width - padX}
                                y2={zeroY}
                                stroke="#94A3B8"
                                strokeWidth="1"
                                strokeDasharray="3 2"
                            />
                        )}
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
                                    strokeOpacity={activeIndex !== null ? '0.4' : '0.22'}
                                    strokeWidth="1"
                                    strokeDasharray="2 2"
                                />
                                <circle
                                    cx={shownCoord.x}
                                    cy={shownCoord.y}
                                    r={activeIndex !== null ? '7.5' : '5'}
                                    fill={color}
                                    fillOpacity={activeIndex !== null ? '0.18' : '0.1'}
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
                                    key={points[idx].date ?? `${points[idx].label}-${idx}`}
                                    x={Math.max(0, coord.x - slotW / 2)}
                                    y={0}
                                    width={Math.max(slotW, 8)}
                                    height={height}
                                    fill="transparent"
                                    className="cursor-pointer"
                                    onMouseEnter={() => setActiveIndex(idx)}
                                    onClick={() => setActiveIndex(idx)}
                                    onFocus={() => setActiveIndex(idx)}
                                />
                            );
                        })}
                    </svg>
                </div>
            </div>

            {xTicks.length > 0 && (
                <div
                    className="flex items-center justify-between gap-2 border-t border-ink/[0.06] pt-1 text-xs leading-tight text-muted tabular-nums"
                    aria-hidden="true"
                >
                    {xTicks.map((tick) => (
                        <span key={tick.key}>{tick.label}</span>
                    ))}
                </div>
            )}
        </div>
    );
}
