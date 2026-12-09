import { formatWorkDate } from '@/lib/hadir';
import { cn } from '@/lib/utils';
import Chart, { type ChartConfiguration } from 'chart.js/auto';
import { BarChart3, LineChart, PieChart } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';

type TrendChartType = 'bar' | 'line' | 'doughnut';

function readCssColor(variable: string, fallback: string): string {
    if (typeof window === 'undefined') return fallback;
    const value = getComputedStyle(document.documentElement).getPropertyValue(variable).trim();
    return value || fallback;
}

export function BarTrend({
    data,
    className,
    height = 180,
    showLegend = false,
    defaultType = 'bar',
}: {
    data: { date: string; present: number; late: number; absent: number }[];
    className?: string;
    height?: number;
    showLegend?: boolean;
    defaultType?: TrendChartType;
}) {
    const [chartType, setChartType] = useState<TrendChartType>(defaultType);
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const chartRef = useRef<Chart | null>(null);

    const totals = useMemo(
        () =>
            data.reduce(
                (acc, item) => ({
                    present: acc.present + item.present,
                    late: acc.late + item.late,
                    absent: acc.absent + item.absent,
                }),
                { present: 0, late: 0, absent: 0 },
            ),
        [data],
    );

    const hasData = data.length > 0;
    const chartHeight = Math.max(height, 210);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas || !hasData) return;

        if (chartRef.current) {
            chartRef.current.destroy();
            chartRef.current = null;
        }

        const primary = readCssColor('--primary', '#123a2f');
        const warning = readCssColor('--warning', '#d97706');
        const danger = readCssColor('--danger', '#dc2626');
        const mutedForeground = readCssColor('--muted-foreground', '#64748b');
        const border = readCssColor('--border', '#e2e8f0');
        const card = readCssColor('--card', '#ffffff');

        const labels = data.map((item) => formatWorkDate(item.date, { day: 'numeric', month: 'short' }));

        let config: ChartConfiguration;

        if (chartType === 'doughnut') {
            const doughnutConfig: ChartConfiguration<'doughnut'> = {
                type: 'doughnut',
                data: {
                    labels: ['Hadir', 'Telat', 'Absen'],
                    datasets: [
                        {
                            data: [totals.present, totals.late, totals.absent],
                            backgroundColor: [primary, warning, danger],
                            borderColor: card,
                            borderWidth: 2,
                            hoverOffset: 6,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '62%',
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                color: mutedForeground,
                                usePointStyle: true,
                                boxWidth: 8,
                                padding: 14,
                                font: { size: 11 },
                            },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => {
                                    const sum = totals.present + totals.late + totals.absent;
                                    const val = Number(ctx.raw ?? 0);
                                    const pct = sum > 0 ? Math.round((val / sum) * 100) : 0;
                                    return ` ${ctx.label}: ${val} (${pct}%)`;
                                },
                            },
                        },
                    },
                },
            };
            config = doughnutConfig as ChartConfiguration;
        } else if (chartType === 'line') {
            config = {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Hadir',
                            data: data.map((d) => d.present),
                            borderColor: primary,
                            backgroundColor: primary,
                            tension: 0.3,
                            borderWidth: 2,
                            pointRadius: data.length > 20 ? 2 : 3,
                            pointHoverRadius: 5,
                            fill: false,
                        },
                        {
                            label: 'Telat',
                            data: data.map((d) => d.late),
                            borderColor: warning,
                            backgroundColor: warning,
                            tension: 0.3,
                            borderWidth: 2,
                            pointRadius: data.length > 20 ? 2 : 3,
                            pointHoverRadius: 5,
                            fill: false,
                        },
                        {
                            label: 'Absen',
                            data: data.map((d) => d.absent),
                            borderColor: danger,
                            backgroundColor: danger,
                            tension: 0.3,
                            borderWidth: 2,
                            pointRadius: data.length > 20 ? 2 : 3,
                            pointHoverRadius: 5,
                            fill: false,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { color: mutedForeground, maxRotation: 0, autoSkip: true, maxTicksLimit: 8, font: { size: 10 } },
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { color: mutedForeground, precision: 0, font: { size: 10 } },
                            grid: { color: border },
                        },
                    },
                    plugins: {
                        legend: {
                            display: showLegend,
                            position: 'bottom',
                            labels: { color: mutedForeground, usePointStyle: true, boxWidth: 8, padding: 14, font: { size: 11 } },
                        },
                    },
                },
            };
        } else {
            config = {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Hadir',
                            data: data.map((d) => d.present),
                            backgroundColor: primary,
                            borderRadius: 3,
                            maxBarThickness: 22,
                        },
                        {
                            label: 'Telat',
                            data: data.map((d) => d.late),
                            backgroundColor: warning,
                            borderRadius: 3,
                            maxBarThickness: 22,
                        },
                        {
                            label: 'Absen',
                            data: data.map((d) => d.absent),
                            backgroundColor: danger,
                            borderRadius: 3,
                            maxBarThickness: 22,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: {
                        x: {
                            stacked: true,
                            grid: { display: false },
                            ticks: { color: mutedForeground, maxRotation: 0, autoSkip: true, maxTicksLimit: 8, font: { size: 10 } },
                        },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            ticks: { color: mutedForeground, precision: 0, font: { size: 10 } },
                            grid: { color: border },
                        },
                    },
                    plugins: {
                        legend: {
                            display: showLegend,
                            position: 'bottom',
                            labels: { color: mutedForeground, usePointStyle: true, boxWidth: 8, padding: 14, font: { size: 11 } },
                        },
                    },
                },
            };
        }

        chartRef.current = new Chart(canvas, config);

        return () => {
            if (chartRef.current) {
                chartRef.current.destroy();
                chartRef.current = null;
            }
        };
    }, [chartType, data, hasData, showLegend, totals]);

    const options: { id: TrendChartType; label: string; icon: typeof BarChart3 }[] = [
        { id: 'bar', label: 'Batang', icon: BarChart3 },
        { id: 'line', label: 'Garis', icon: LineChart },
        { id: 'doughnut', label: 'Donat', icon: PieChart },
    ];

    return (
        <div className={cn('space-y-3', className)}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="text-muted-foreground flex flex-wrap items-center gap-3 text-[11px]">
                    <span>
                        Total: <strong className="text-foreground tabular-nums">{totals.present}</strong> hadir ·{' '}
                        <strong className="text-foreground tabular-nums">{totals.late}</strong> telat ·{' '}
                        <strong className="text-foreground tabular-nums">{totals.absent}</strong> absen
                    </span>
                </div>
                <div className="bg-muted/60 inline-flex rounded-lg border p-0.5" role="group" aria-label="Pilih jenis grafik">
                    {options.map((opt) => {
                        const Icon = opt.icon;
                        const active = chartType === opt.id;
                        return (
                            <button
                                key={opt.id}
                                type="button"
                                onClick={() => setChartType(opt.id)}
                                aria-pressed={active}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-medium transition-colors',
                                    active ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon className="size-3.5" aria-hidden />
                                {opt.label}
                            </button>
                        );
                    })}
                </div>
            </div>

            {hasData ? (
                <div className="relative w-full" style={{ height: chartHeight }}>
                    <canvas ref={canvasRef} aria-label="Grafik tren kehadiran" />
                </div>
            ) : (
                <div
                    className="text-muted-foreground flex items-center justify-center rounded-lg border border-dashed text-xs"
                    style={{ height: chartHeight }}
                >
                    Belum ada data kehadiran pada rentang ini.
                </div>
            )}
        </div>
    );
}

export function LegendDot({ className, label }: { className: string; label: string }) {
    return (
        <span className="inline-flex items-center gap-1.5">
            <span className={cn('size-2 rounded-full', className)} aria-hidden />
            {label}
        </span>
    );
}

export function LineTrend({
    values,
    labels,
    className,
    height = 150,
    tone = 'primary',
    valueLabel = (value) => String(value),
}: {
    values: number[];
    labels?: string[];
    className?: string;
    height?: number;
    tone?: 'primary' | 'info' | 'warning';
    valueLabel?: (value: number) => string;
}) {
    const id = useId();
    const max = Math.max(1, ...values);
    const width = 600;
    const innerHeight = height - 18;
    const points = values.map((value, index) => {
        const x = values.length <= 1 ? width / 2 : (index / (values.length - 1)) * width;
        const y = innerHeight - (value / max) * (innerHeight - 12) - 4;
        return { x, y, value };
    });
    const path = points.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x.toFixed(1)} ${point.y.toFixed(1)}`).join(' ');
    const area = `${path} L ${width} ${innerHeight} L 0 ${innerHeight} Z`;
    const stroke = { primary: 'var(--primary)', info: 'var(--info)', warning: 'var(--warning)' }[tone];

    return (
        <div className={cn('w-full', className)}>
            <svg viewBox={`0 0 ${width} ${innerHeight + 18}`} className="w-full" style={{ height }} role="img" aria-label="Grafik tren">
                <defs>
                    <linearGradient id={`area-${id}`} x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor={stroke} stopOpacity="0.22" />
                        <stop offset="100%" stopColor={stroke} stopOpacity="0" />
                    </linearGradient>
                </defs>
                {[0.25, 0.5, 0.75].map((ratio) => (
                    <line
                        key={ratio}
                        x1="0"
                        x2={width}
                        y1={innerHeight * ratio}
                        y2={innerHeight * ratio}
                        stroke="var(--border)"
                        strokeDasharray="3 5"
                        strokeWidth="1"
                    />
                ))}
                <path d={area} fill={`url(#area-${id})`} />
                <path d={path} fill="none" stroke={stroke} strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" />
                {points.map((point, index) => (
                    <circle
                        key={index}
                        cx={point.x}
                        cy={point.y}
                        r={index === points.length - 1 ? 3.5 : 2}
                        fill="var(--card)"
                        stroke={stroke}
                        strokeWidth="2"
                    >
                        <title>{`${labels?.[index] ?? index + 1}: ${valueLabel(point.value)}`}</title>
                    </circle>
                ))}
            </svg>
            {labels && labels.length > 0 && (
                <div className="text-muted-foreground mt-1 flex justify-between text-[10px]">
                    <span>{labels[0]}</span>
                    <span>{labels[labels.length - 1]}</span>
                </div>
            )}
        </div>
    );
}

export function Ring({
    value,
    size = 132,
    stroke = 9,
    label,
    sublabel,
    tone = 'primary',
}: {
    value: number;
    size?: number;
    stroke?: number;
    label?: string;
    sublabel?: string;
    tone?: 'primary' | 'success' | 'warning' | 'danger' | 'info';
}) {
    const clamped = Math.min(100, Math.max(0, value));
    const radius = (size - stroke) / 2;
    const circumference = 2 * Math.PI * radius;
    const offset = circumference - (clamped / 100) * circumference;
    const color = {
        primary: 'var(--primary)',
        success: 'var(--success)',
        warning: 'var(--warning)',
        danger: 'var(--danger)',
        info: 'var(--info)',
    }[tone];

    return (
        <div
            className="relative inline-flex items-center justify-center"
            style={{ width: size, height: size }}
            role="img"
            aria-label={`${label ?? 'Progres'}: ${clamped}%`}
        >
            <svg width={size} height={size} className="-rotate-90">
                <circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke="var(--muted)" strokeWidth={stroke} />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={radius}
                    fill="none"
                    stroke={color}
                    strokeWidth={stroke}
                    strokeDasharray={circumference}
                    strokeDashoffset={offset}
                    strokeLinecap="round"
                    className="transition-[stroke-dashoffset] duration-700"
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                <span className="mono tabular text-2xl leading-none font-semibold">{Math.round(clamped)}%</span>
                {label && <span className="text-muted-foreground mt-1 text-[10px] font-semibold tracking-[0.14em] uppercase">{label}</span>}
                {sublabel && <span className="text-muted-foreground mt-0.5 text-[10px]">{sublabel}</span>}
            </div>
        </div>
    );
}

export function MiniGauge({ value, label, tone = 'primary' }: { value: number; label: string; tone?: 'primary' | 'success' | 'warning' | 'danger' }) {
    const clamped = Math.min(100, Math.max(0, value));
    const color = {
        primary: 'bg-primary',
        success: 'bg-success',
        warning: 'bg-warning',
        danger: 'bg-danger',
    }[tone];
    return (
        <div>
            <div className="flex items-center justify-between text-[11px]">
                <span className="text-muted-foreground">{label}</span>
                <span className="mono tabular font-semibold">{Math.round(clamped)}%</span>
            </div>
            <div className="bg-muted mt-1.5 h-1.5 overflow-hidden rounded-full">
                <div className={cn('h-full rounded-full transition-[width] duration-500', color)} style={{ width: `${clamped}%` }} />
            </div>
        </div>
    );
}
