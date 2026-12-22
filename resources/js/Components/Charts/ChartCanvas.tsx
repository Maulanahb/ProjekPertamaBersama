import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    DoughnutController,
    Filler,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
    type ChartConfiguration,
    type ChartType,
} from 'chart.js';
import { useEffect, useRef } from 'react';

Chart.register(
    LineController,
    BarController,
    DoughnutController,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    ArcElement,
    Filler,
    Legend,
    Tooltip,
);

export interface ChartCanvasProps<TType extends ChartType = ChartType> {
    config: ChartConfiguration<TType>;
    ariaLabel: string;
    className?: string;
}

export default function ChartCanvas<TType extends ChartType = ChartType>({
    config,
    ariaLabel,
    className = 'h-full w-full',
}: ChartCanvasProps<TType>) {
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const chartRef = useRef<Chart | null>(null);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) {
            return;
        }

        if (chartRef.current) {
            chartRef.current.destroy();
            chartRef.current = null;
        }

        chartRef.current = new Chart(
            canvas,
            config as unknown as ChartConfiguration,
        );

        return () => {
            if (chartRef.current) {
                chartRef.current.destroy();
                chartRef.current = null;
            }
        };
    }, [config]);

    return (
        <canvas
            ref={canvasRef}
            role="img"
            aria-label={ariaLabel}
            className={className}
        />
    );
}
