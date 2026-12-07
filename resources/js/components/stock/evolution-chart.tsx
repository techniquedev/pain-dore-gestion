import { formatQuantity } from '@/shared/format';
import { type PointerEvent, useEffect, useRef, useState } from 'react';

export interface EvolutionPoint {
    label: string;
    value: number;
    /** Valeur avec son unité, pour l'infobulle. */
    text: string;
    detail: string;
}

const HEIGHT = 260;
const MARGIN = { top: 16, right: 24, bottom: 30, left: 64 };

/** Pas « rond » (1, 2, 5 × 10ⁿ) donnant environ quatre graduations. */
function niceStep(max: number): number {
    const raw = max / 4;
    const power = 10 ** Math.floor(Math.log10(raw));

    return ([1, 2, 5, 10].find((n) => n * power >= raw) ?? 10) * power;
}

/** Courbe d'une seule série, axe à partir de 0. Le tableau de la page donne les mêmes chiffres. */
export function EvolutionChart({ points }: { points: EvolutionPoint[] }) {
    const box = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(720);
    const [active, setActive] = useState<number | null>(null);

    useEffect(() => {
        if (!box.current) return;
        const observer = new ResizeObserver(([entry]) => setWidth(Math.max(entry.contentRect.width, 260)));
        observer.observe(box.current);

        return () => observer.disconnect();
    }, []);

    const max = Math.max(...points.map((p) => p.value), 0);
    const step = niceStep(max > 0 ? max : 1);
    const top = Math.max(Math.ceil(max / step), 1) * step;
    const ticks = Array.from({ length: Math.round(top / step) + 1 }, (_, i) => i * step);
    const innerWidth = width - MARGIN.left - MARGIN.right;
    const x = (i: number) => MARGIN.left + (points.length === 1 ? innerWidth / 2 : (i * innerWidth) / (points.length - 1));
    const y = (v: number) => MARGIN.top + (HEIGHT - MARGIN.top - MARGIN.bottom) * (1 - v / top);
    // Un mois sur n quand la largeur manque, en gardant toujours le dernier.
    const every = Math.ceil(points.length / Math.max(Math.floor(innerWidth / 76), 1));
    const current = active === null ? undefined : points[active];

    const move = (e: PointerEvent<SVGSVGElement>) => {
        const px = e.clientX - e.currentTarget.getBoundingClientRect().left;
        const i = points.length === 1 ? 0 : Math.round(((px - MARGIN.left) / innerWidth) * (points.length - 1));
        setActive(Math.min(Math.max(i, 0), points.length - 1));
    };

    return (
        <div ref={box} className="relative">
            <svg
                width={width}
                height={HEIGHT}
                role="img"
                aria-label={`Stock en fin de mois : ${points.map((p) => `${p.label}, ${p.text}`).join(' ; ')}`}
                tabIndex={0}
                onPointerMove={move}
                onPointerDown={move}
                onPointerLeave={() => setActive(null)}
                onBlur={() => setActive(null)}
                onFocus={() => setActive((i) => i ?? points.length - 1)}
                onKeyDown={(e) => {
                    const delta = e.key === 'ArrowLeft' ? -1 : e.key === 'ArrowRight' ? 1 : 0;
                    if (delta === 0) return;
                    e.preventDefault();
                    setActive((i) => Math.min(Math.max((i ?? points.length - 1) + delta, 0), points.length - 1));
                }}
                className="focus-visible:ring-pd-accent block max-w-full rounded-md focus-visible:ring-2 focus-visible:outline-none"
            >
                {ticks.map((t) => (
                    <g key={t}>
                        <line x1={MARGIN.left} x2={width - MARGIN.right} y1={y(t)} y2={y(t)} className="stroke-pd-line" />
                        <text x={MARGIN.left - 10} y={y(t)} dy="0.32em" textAnchor="end" className="fill-pd-muted text-xs tabular-nums">
                            {formatQuantity(String(Number(t.toFixed(3))))}
                        </text>
                    </g>
                ))}
                {points.map(
                    (p, i) =>
                        (points.length - 1 - i) % every === 0 && (
                            <text key={p.label} x={x(i)} y={HEIGHT - 8} textAnchor="middle" className="fill-pd-muted text-xs">
                                {p.label}
                            </text>
                        ),
                )}
                {active !== null && (
                    <line
                        x1={x(active)}
                        x2={x(active)}
                        y1={MARGIN.top}
                        y2={HEIGHT - MARGIN.bottom}
                        className="stroke-pd-muted"
                        strokeDasharray="3 3"
                    />
                )}
                <polyline
                    points={points.map((p, i) => `${x(i)},${y(p.value)}`).join(' ')}
                    fill="none"
                    strokeWidth={2}
                    strokeLinejoin="round"
                    strokeLinecap="round"
                    className="stroke-pd-accent-strong"
                />
                {points.map((p, i) => (
                    <circle
                        key={p.label}
                        cx={x(i)}
                        cy={y(p.value)}
                        r={i === active ? 6 : 4}
                        strokeWidth={2}
                        className="fill-pd-accent-strong stroke-white"
                    />
                ))}
            </svg>
            {active !== null && current && (
                <div
                    className="border-pd-line pointer-events-none absolute top-0 z-10 w-max max-w-56 rounded-[10px] border bg-white px-3 py-2 text-xs shadow-md"
                    style={x(active) > width / 2 ? { right: width - x(active) + 12 } : { left: x(active) + 12 }}
                >
                    <p className="text-pd-muted">{current.label}</p>
                    <p className="text-pd-ink text-sm font-semibold tabular-nums">{current.text}</p>
                    <p className="text-pd-muted tabular-nums">{current.detail}</p>
                </div>
            )}
        </div>
    );
}
